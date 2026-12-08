<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\EventSpaceOperationsRepository;
use HotelHub\Services\EventSpaceOperationsService;
use Throwable;

final readonly class EventSpaceOperationsController
{
    public function __construct(
        private EventSpaceOperationsService $service,
        private EventSpaceOperationsRepository $operations,
    ) {
    }

    public function updateHousekeeping(string $id): void
    {
        $user = Auth::requirePermission('housekeeping.manage');
        Csrf::verifyRequest();
        $this->run(fn () => $this->service->changeHousekeeping(
            (int) $id,
            Input::string($_POST, 'status'),
            (int) $user['id'],
            Input::string($_POST, 'reason'),
        ), 'Statusi i pastrimit të sallës u përditësua.');
        Response::redirect('/operations#event-space-housekeeping');
    }

    public function createDefect(): void
    {
        $user = Auth::requirePermission('maintenance.report');
        Csrf::verifyRequest();
        $this->run(fn () => $this->service->createDefect(
            $_POST,
            (int) $user['id'],
            $user['role'] === 'admin',
            $user['role'] === 'maintenance' ? (int) $user['id'] : null,
        ), 'Defekti i sallës u regjistrua.');
        Response::redirect('/operations#event-space-defects');
    }

    public function updateDefect(string $id): void
    {
        $user = Auth::requirePermission('maintenance.manage');
        Csrf::verifyRequest();
        $this->run(fn () => $this->service->updateDefect(
            (int) $id,
            Input::string($_POST, 'status'),
            Input::string($_POST, 'assigned_to'),
            (int) $user['id'],
            $user['role'] === 'maintenance' ? (int) $user['id'] : null,
        ), 'Defekti i sallës u përditësua.');
        Response::redirect('/operations#event-space-defects');
    }

    public function exportDefects(): never
    {
        Auth::requirePermission('maintenance.view');
        $rows = $this->operations->defects([
            'space_id' => ($id = filter_var(Input::string($_GET, 'space_id'), FILTER_VALIDATE_INT)) !== false && $id > 0 ? $id : null,
            'status' => in_array(Input::string($_GET, 'status'), ['open','in_progress','resolved','cancelled'], true) ? Input::string($_GET, 'status') : null,
            'priority' => in_array(Input::string($_GET, 'priority'), ['low','normal','high','urgent'], true) ? Input::string($_GET, 'priority') : null,
            'category' => in_array(Input::string($_GET, 'category'), ['audio_visual','electrical','hvac','plumbing','furniture','structural','cleaning_damage','other'], true) ? Input::string($_GET, 'category') : null,
            'over_sla' => Input::string($_GET, 'over_sla') === '1' ? '1' : '',
        ], 10000);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="hotelhub-defektet-e-sallave-' . date('Y-m-d') . '.csv"');
        header('Cache-Control: no-store, private');
        $stream = fopen('php://output', 'wb');
        if ($stream === false) throw new \RuntimeException('CSV nuk mund të hapet.');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, ['Salla','Eventi','Kategoria','Prioriteti','Statusi','Përshkrimi','Raportoi','Caktuar te','Krijuar','Zgjidhur','Mbi SLA'], ';', '"', '\\');
        foreach ($rows as $row) {
            $values = [$row['space_name'], $row['event_code'] ?? '', tr((string) $row['category']), tr((string) $row['priority']), tr((string) $row['status']), $row['description'], $row['reporter_name'] ?? '', $row['assignee_name'] ?? '', $row['created_at'], $row['resolved_at'] ?? '', (int) $row['is_over_sla'] ? 'Po' : 'Jo'];
            $safe = array_map(static fn (mixed $value): string => is_string($value) && preg_match('/^[=+\-@\t\r]/u', $value) === 1 ? "'" . $value : (string) $value, $values);
            fputcsv($stream, $safe, ';', '"', '\\');
        }
        fclose($stream);
        exit;
    }

    private function run(callable $action, string $success): void
    {
        try {
            $action();
            Flash::add('success', $success);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            Flash::add('error', (string) reset($errors));
        } catch (AppException $exception) {
            Flash::add('error', $exception->getMessage());
        } catch (Throwable) {
            Flash::add('error', 'Veprimi nuk mund të ruhej. Kontrolloni të dhënat dhe provoni përsëri.');
        }
    }
}
