<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Core\Input;
use HotelHub\Core\Money;
use HotelHub\Core\StayRules;
use HotelHub\Enums\RolePermissions;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\PricingRuleRepository;
use HotelHub\Repositories\RoomTypeRepository;
use PDO;
use Throwable;

final readonly class PricingRuleService
{
    public function __construct(
        private PDO $pdo,
        private PricingRuleRepository $rules,
        private RoomTypeRepository $roomTypes,
        private AuditLogRepository $auditLogs,
    ) {}

    public function create(array $input, array $user): int
    {
        $this->authorize($user);
        $data = $this->validate($input);
        return $this->transaction(function () use ($data, $user): int {
            $id = $this->rules->create($data, (int) $user['id']);
            $this->auditLogs->record((int) $user['id'], 'pricing_rule.created', 'pricing_rule', $id, null, $data);
            return $id;
        });
    }

    public function update(int $id, array $input, array $user): void
    {
        $this->authorize($user);
        $data = $this->validate($input);
        $this->transaction(function () use ($id, $data, $user): void {
            $before = $this->rules->find($id);
            if ($before === null) throw new AppException('Rregulli i çmimit nuk u gjet.', 404);
            $this->rules->update($id, $data, (int) $user['id']);
            $this->auditLogs->record((int) $user['id'], 'pricing_rule.updated', 'pricing_rule', $id, $this->auditData($before), $data);
        });
    }

    public function toggle(int $id, array $user): void
    {
        $this->authorize($user);
        $this->transaction(function () use ($id, $user): void {
            $before = $this->rules->find($id);
            if ($before === null) throw new AppException('Rregulli i çmimit nuk u gjet.', 404);
            $this->rules->toggle($id, (int) $user['id']);
            $this->auditLogs->record((int) $user['id'], 'pricing_rule.status_changed', 'pricing_rule', $id, [
                'active' => (int) $before['active'],
            ], ['active' => (int) !(bool) $before['active']]);
        });
    }

    private function authorize(array $user): void
    {
        if (!RolePermissions::allows((string) ($user['role'] ?? ''), 'pricing.manage')) {
            throw new AppException('Nuk keni leje për të menaxhuar çmimet.', 403, null, 'FORBIDDEN');
        }
    }

    /** @return array<string, mixed> */
    private function validate(array $input): array
    {
        $errors = [];
        $name = trim(Input::string($input, 'name'));
        $from = Input::string($input, 'starts_on');
        $to = Input::string($input, 'ends_on');
        $mode = Input::string($input, 'pricing_mode');
        $value = trim(Input::string($input, 'price_value'));
        $priority = Input::string($input, 'priority');
        $roomTypeInput = trim(Input::string($input, 'room_type_id'));
        $roomTypeId = null;

        if ($name === '' || mb_strlen($name) > 120) $errors['name'] = 'Emri është i detyrueshëm (maksimumi 120 karaktere).';
        if (!StayRules::isValidDate($from) || !StayRules::isValidDate($to) || $to < $from) $errors['starts_on'] = 'Zgjidh një periudhë të vlefshme.';
        if (!in_array($mode, ['fixed', 'increase_percent', 'decrease_percent'], true)) $errors['pricing_mode'] = 'Zgjidh mënyrën e çmimit.';
        if (!Money::isValid($value)) {
            $errors['price_value'] = 'Shkruaj çmim të vlefshëm me maksimum dy shifra dhjetore.';
        } elseif (($mode === 'fixed' && Money::compare($value, '0') < 0)
            || ($mode !== 'fixed' && (Money::compare($value, '0') <= 0 || Money::compare($value, '500') > 0))
            || ($mode === 'decrease_percent' && Money::compare($value, '100') > 0)) {
            $errors['price_value'] = $mode === 'decrease_percent'
                ? 'Ulja duhet të jetë mbi 0% dhe jo më shumë se 100%.'
                : ($mode === 'increase_percent' ? 'Rritja duhet të jetë mbi 0% dhe jo më shumë se 500%.' : 'Çmimi fiks nuk mund të jetë negativ.');
        }
        if (filter_var($priority, FILTER_VALIDATE_INT) === false || (int) $priority < 0 || (int) $priority > 1000) {
            $errors['priority'] = 'Përparësia duhet të jetë numër nga 0 deri në 1000.';
        }

        if ($roomTypeInput !== '') {
            if (filter_var($roomTypeInput, FILTER_VALIDATE_INT) === false || (int) $roomTypeInput < 1
                || $this->roomTypes->find((int) $roomTypeInput) === null) {
                $errors['room_type_id'] = 'Lloji i dhomës nuk është i vlefshëm.';
            } else {
                $roomTypeId = (int) $roomTypeInput;
            }
        }

        $days = $input['weekdays'] ?? [];
        if (!is_array($days)) $days = [];
        $days = array_values(array_unique(array_filter($days, static fn (mixed $day): bool => is_string($day) && in_array($day, ['1','2','3','4','5','6','7'], true))));
        $mask = 0;
        foreach ($days as $day) $mask |= 1 << ((int) $day - 1);
        if ($mask === 0) $errors['weekdays'] = 'Zgjidh të paktën një ditë të javës.';
        if ($errors !== []) throw new ValidationException($errors);

        return [
            'name' => $name,
            'room_type_id' => $roomTypeId,
            'starts_on' => $from,
            'ends_on' => $to,
            'weekdays_mask' => $mask,
            'pricing_mode' => $mode,
            'price_value' => Money::normalize($value),
            'priority' => (int) $priority,
        ];
    }

    /** @param array<string, mixed> $rule @return array<string, mixed> */
    private function auditData(array $rule): array
    {
        return array_intersect_key($rule, array_flip(['name','room_type_id','starts_on','ends_on','weekdays_mask','pricing_mode','price_value','priority','active']));
    }

    private function transaction(callable $callback): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $callback();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }
    }
}
