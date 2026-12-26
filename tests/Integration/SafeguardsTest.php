<?php
declare(strict_types=1);

namespace HotelHub\Tests\Integration;

use HotelHub\Core\MigrationRunner;
use HotelHub\Exceptions\AppException;
use HotelHub\Repositories\AvailabilityRepository;
use HotelHub\Repositories\GuestRepository;
use HotelHub\Repositories\ReservationRepository;
use HotelHub\Repositories\RoomRepository;
use HotelHub\Repositories\ServiceRepository;
use HotelHub\Repositories\StripePaymentRepository;
use HotelHub\Repositories\UserRepository;
use HotelHub\Repositories\WaitlistRepository;
use HotelHub\Services\AssistantUsage;
use HotelHub\Services\AuthService;
use HotelHub\Services\EmailSender;
use HotelHub\Services\RefundService;
use HotelHub\Services\ReservationService;
use HotelHub\Services\StripeCheckoutService;
use HotelHub\Services\StripeClient;
use HotelHub\Services\WaitlistNotificationService;
use PDO;
use RuntimeException;

final class SafeguardsTest extends DatabaseTestCase
{
    private function book(int $day): int
    {
        return $this->reservations()->create(['room_type_id'=>'2', 'check_in'=>self::day($day),
            'check_out'=>self::day($day + 2), 'adults'=>'1'], self::GUEST);
    }

    private function mailer(): EmailSender
    {
        return new class implements EmailSender {
            public array $sent = [];
            public function send(string $to, string $subject, string $body): void { $this->sent[] = $body; }
        };
    }

    public function testParallelCheckoutRetryHistoryWebhookAndRefund(): void
    {
        $id = $this->book(120);
        $reservation = (new ReservationRepository(self::$pdo))->find($id);
        $invoice = $this->invoice($id);
        $payments = new StripePaymentRepository(self::$pdo);
        $config = ['secret_key'=>'test'];
        $second = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s', getenv('TEST_DB_HOST') ?: '127.0.0.1',
            getenv('TEST_DB_PORT') ?: '3306', getenv('TEST_DB_DATABASE')), getenv('TEST_DB_USERNAME') ?: 'root',
            (string) getenv('TEST_DB_PASSWORD'), [PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
        $second->exec(sprintf("SET time_zone = '%s'", date('P')));
        $keys = [];
        $client = new StripeClient('', function ($path, $fields, $key) use (&$keys, $config, $reservation, $invoice, $second) {
            $keys[] = [$key, $fields];
            if (count($keys) === 1) {
                $other = new StripeCheckoutService($config, 'https://test.local', new StripePaymentRepository($second),
                    new StripeClient('', static fn () => self::fail('Parallel call reached Stripe')));
                try {
                    $other->checkout($reservation, $invoice);
                    self::fail('Concurrent checkout must be blocked');
                } catch (AppException $error) {
                    self::assertSame(409, $error->getStatusCode());
                }
                throw new RuntimeException('timeout');
            }
            return ['url'=>'https://checkout.stripe.com/' . count($keys), 'id'=>'cs_' . count($keys)];
        });
        $service = new StripeCheckoutService($config, 'https://test.local', $payments, $client);
        try {
            $service->checkout($reservation, $invoice);
            self::fail('Expected timeout');
        } catch (RuntimeException $error) {
            self::assertSame('timeout', $error->getMessage());
        }
        $url = $service->checkout($reservation, $invoice);
        self::assertSame($keys[0], $keys[1]);
        self::assertSame($url, $service->checkout($reservation, $invoice));
        $payments->expireSession('cs_2');
        self::assertNotSame($url, $service->checkout($reservation, $invoice));
        self::assertNotSame($keys[1][0], $keys[2][0]);
        self::assertSame(2, (int) self::value('SELECT COUNT(*) FROM stripe_checkout_sessions WHERE reservation_id=?', [$id]));
        $session = ['id'=>'cs_3','metadata'=>['reservation_id'=>$id],'payment_intent'=>'pi_3'];
        $amount = (int) bcmul($invoice['balance'],'100',0);
        self::assertSame($id, $payments->applyWebhook('evt1', 'checkout.session.completed', $session, $amount, 'eur'));
        self::assertNull($payments->applyWebhook('evt1', 'checkout.session.completed', $session, $amount, 'eur'));
        self::assertNull($payments->applyWebhook('evt2', 'checkout.session.completed', $session, $amount, 'eur'));
        $this->reservations()->cancel($id, self::GUEST);
        $refunds = new RefundService(self::$pdo);
        $calls = 0;
        $stripe = new StripeClient('', static function ($path, $fields, $key) use (&$calls, $amount) {
            $calls++;
            self::assertSame('hh-refund-pi_3', $key);
            self::assertSame($amount, (int) $fields['amount']);
            if ($calls === 1) throw new AppException('timeout');
            return ['status'=>'succeeded','payment_intent'=>'pi_3','amount'=>$amount,'id'=>'re_3'];
        });
        self::assertSame(1, $refunds->process($stripe));
        self::assertSame(0, $refunds->process($stripe));
        $refunds->process($stripe);
        self::assertSame(2, $calls);
        self::assertSame('0.00', $this->invoice($id)['paid_total']);
        self::assertCount(1, $this->invoice($id)['payments']);
    }

    public function testPaymentAfterCancellationIsRefundedWithoutReopeningBooking(): void
    {
        $id = $this->book(123);
        $db = self::$pdo;
        $payments = new StripePaymentRepository($db);
        $invoice = $this->invoice($id);
        $reservation = (new ReservationRepository($db))->find($id);
        $client = new StripeClient('', static fn () => ['url'=>'https://checkout.stripe.com/late','id'=>'cs_late']);
        (new StripeCheckoutService(['secret_key'=>'test'], 'https://test.local', $payments, $client))->checkout($reservation, $invoice);
        $this->reservations()->cancel($id, self::GUEST);
        $session = ['id'=>'cs_late','metadata'=>['reservation_id'=>$id],'payment_intent'=>'pi_late'];
        $amount = (int) bcmul($invoice['balance'],'100',0);
        self::assertNull($payments->applyWebhook('evt_late','checkout.session.completed',$session,$amount,'eur'));
        self::assertSame('cancelled', self::value('SELECT status FROM reservations WHERE id=?', [$id]));
        self::assertSame('queued', $this->invoice($id)['payments'][0]['refund_status']);
        $refund = new RefundService($db);
        $client = new StripeClient('', static function ($path) use ($amount) {
            return ['status'=>$path === 'refunds' ? 'pending' : 'succeeded', 'id'=>'re_late','amount'=>$amount,'payment_intent'=>'pi_late'];
        });
        $refund->process($client);
        self::assertSame('pending', $this->invoice($id)['payments'][0]['refund_status']);
        $refund->process($client);
        self::assertSame('succeeded', $this->invoice($id)['payments'][0]['refund_status']);
    }

    public function testVoucherBalanceIsRestoredExactlyOnce(): void
    {
        $id = $this->book(125);
        $db = self::$pdo;
        $vouchers = new \HotelHub\Repositories\GiftVoucherRepository($db);
        $code = $vouchers->create(str_repeat('F',32), '20.00', null, 1);
        $service = new ReservationService($db, new ReservationRepository($db), new RoomRepository($db),
            new GuestRepository($db), new ServiceRepository($db), giftVouchers:$vouchers);
        $service->redeemGiftVoucher($id, $code, self::GUEST);
        self::assertSame('0.00', self::value('SELECT balance FROM gift_vouchers WHERE code=?', [$code]));
        $service->cancel($id, self::GUEST);
        (new RefundService($db))->enqueue($id);
        self::assertSame('20.00', self::value('SELECT balance FROM gift_vouchers WHERE code=?', [$code]));
        self::assertSame('succeeded', $this->invoice($id)['payments'][0]['refund_status']);
    }

    public function testCashRefundNeedsExplicitConfirmation(): void
    {
        $id = $this->book(128);
        $service = $this->reservations();
        $service->confirm($id, self::STAFF);
        $payment = $service->addPayment($id, ['amount'=>'10','method'=>'cash'], self::STAFF);
        $service->cancel($id, self::STAFF);
        self::assertSame('manual', $this->invoice($id)['payments'][0]['refund_status']);
        $service->confirmRefund($id, $payment, self::STAFF);
        self::assertSame('0.00', $this->invoice($id)['paid_total']);
        $this->expectException(AppException::class);
        $service->confirmRefund($id, $payment, self::STAFF);
    }

    public function testMigrationResumesAfterFailureAndProtectsCompletedPrefix(): void
    {
        $db = self::$pdo;
        $db->exec('CREATE TABLE hotelhub_schema_migrations (version INT PRIMARY KEY)');
        $runner = new MigrationRunner($db);
        $prefix = 'CREATE TABLE hh_attempts (id INT PRIMARY KEY); INSERT INTO hh_attempts VALUES (1); ';
        foreach ([$prefix . 'ALTER TABLE missing ADD x INT;', str_replace('(1)', '(9)', $prefix)] as $sql) {
            try {
                $runner->apply(900, $sql);
                self::fail('Unexpected migration success');
            } catch (RuntimeException $error) {
                self::assertStringContainsString('900', $error->getMessage());
            }
        }
        $db->exec("UPDATE hotelhub_migration_steps SET state='running' WHERE version=900 AND step_no=3");
        try {
            $runner->apply(900, $prefix . 'ALTER TABLE hh_attempts ADD x INT;');
            self::fail('An interrupted step needs reconciliation');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('ndërpre', $error->getMessage());
        }
        $db->exec("UPDATE hotelhub_migration_steps SET state='failed' WHERE version=900 AND step_no=3");
        $runner->apply(900, $prefix . 'ALTER TABLE hh_attempts ADD x INT;');
        self::assertSame(1, (int) self::value('SELECT COUNT(*) FROM hh_attempts'));
        self::assertSame(900, (int) self::value('SELECT version FROM hotelhub_schema_migrations'));
    }

    public function testExpiryReleasesRoomAndOffersExactlyOnce(): void
    {
        $id = $this->book(130);
        $db = self::$pdo;
        $mail = $this->mailer();
        $queue = new WaitlistRepository($db);
        $queue->create(6, 2, self::day(130), self::day(132), 1);
        $service = new ReservationService($db, new ReservationRepository($db), new RoomRepository($db),
            new GuestRepository($db), new ServiceRepository($db),
            waitlistNotifications: new WaitlistNotificationService($queue, $mail, new AvailabilityRepository($db)));
        $db->prepare('UPDATE reservations SET confirm_by=NOW()-INTERVAL 1 SECOND WHERE id=?')->execute([$id]);
        self::assertSame(1, $service->expirePending());
        self::assertSame(0, $service->expirePending());
        self::assertSame('cancelled', self::value('SELECT status FROM reservations WHERE id=?', [$id]));
        self::assertCount(1, $mail->sent);
    }

    public function testNoShowAtArrivalCutoffAllowsRebookingSameRoom(): void
    {
        $id = $this->book(140);
        $this->reservations()->confirm($id, self::STAFF);
        $deadline = $this->reservations()->noShowDeadline(self::day(140));
        try {
            $this->reservations($deadline->modify('-1 second')->format('c'))->markNoShow($id, self::STAFF);
            self::fail('Too early');
        } catch (AppException $e) {
            self::assertSame('NO_SHOW_NOT_ALLOWED', $e->getErrorCode());
        }
        $this->reservations($deadline->format('c'))->markNoShow($id, self::STAFF);
        $room = self::value('SELECT room_id FROM reservations WHERE id=?', [$id]);
        $next = $this->book(140);
        self::assertSame($room, self::value('SELECT room_id FROM reservations WHERE id=?', [$next]));
    }

    public function testVerificationIsSingleUseAndStaffSessionsAreRevoked(): void
    {
        $db = self::$pdo;
        $mail = $this->mailer();
        $users = new UserRepository($db);
        $auth = new AuthService($db, $users, new GuestRepository($db), mailer:$mail, appUrl:'https://test.local');
        $auth->registerGuest(['name'=>'Test User','email'=>'verify@example.test','password'=>'test-pass','password_confirmation'=>'test-pass']);
        $token = explode('token=', $mail->sent[0])[1];
        self::assertNull($users->findByEmail('verify@example.test')['email_verified_at']);
        self::assertTrue($auth->verifyEmail($token));
        self::assertFalse($auth->verifyEmail($token));
        $auth->registerGuest(['name'=>'Expired User','email'=>'expired@example.test','password'=>'test-pass','password_confirmation'=>'test-pass']);
        $db->exec("UPDATE users SET verification_expires=NOW()-INTERVAL 1 SECOND WHERE email='expired@example.test'");
        self::assertFalse($auth->verifyEmail(explode('token=', $mail->sent[1])[1]));
        $user = $users->findById(3);
        $auth->updateStaff(3, ['name'=>'New User','email'=>'staff@example.test','role'=>'finance','active'=>'0'], 1);
        self::assertSame(0, (int) $users->findById(3)['is_active']);
        self::assertSame('finance', $users->findById(3)['role']);
        self::assertGreaterThan($user['session_version'], $users->findById(3)['session_version']);
    }

    public function testSharedUsageIsEnforcedAcrossSessions(): void
    {
        $usage = new AssistantUsage(self::$pdo);
        $_ENV['AI_ACCOUNT_LIMIT'] = '1';
        $_ENV['AI_IP_LIMIT'] = '1';
        $_ENV['AI_DAILY_TOKENS'] = '1500';
        try {
            $usage->message('127.0.0.1', 1);
            $usage->settle($usage->reserve(100,900), 100);
            $usage->reserve(100,900);
            foreach ([fn ()=>$usage->message('127.0.0.2',1), fn ()=>$usage->message('127.0.0.1',2), fn ()=>$usage->reserve(100,900)] as $call) {
                try {
                    $call();
                    self::fail('Budget not enforced');
                } catch (AppException $error) {
                    self::assertSame(429, $error->getStatusCode());
                }
            }
        } finally {
            unset($_ENV['AI_ACCOUNT_LIMIT'], $_ENV['AI_IP_LIMIT'], $_ENV['AI_DAILY_TOKENS']);
        }
    }

    public function testPaginationAndAccountTotalsBeyondTwoHundred(): void
    {
        $db = self::$pdo;
        $sql = $db->prepare("INSERT INTO reservations (code,guest_id,room_id,check_in,check_out,status,total_amount) VALUES (?,1,1,?,?,'cancelled',10)");
        $db->beginTransaction();
        try {
            $before = $this->reservations()->accountStats(6);
            for ($i=0; $i<505; $i++) $sql->execute([sprintf('ZZ%06d',$i),self::day(250),self::day(251)]);
            $service = $this->reservations();
            self::assertSame(505, iterator_count($service->exportFor(['q'=>'ZZ0'],self::STAFF)));
            self::assertSame(5, count($service->pageFor(['q'=>'ZZ0','page'=>21], self::GUEST)['reservations']));
            self::assertSame(505+(int) $before['total'],(int) $service->accountStats(6)['total']);
        } finally {
            $db->rollBack();
        }
    }
}
