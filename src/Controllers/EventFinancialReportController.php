<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use DateTimeImmutable;
use HotelHub\Core\Auth;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\EventFinancialRepository;
use HotelHub\Repositories\EventManagementRepository;

final readonly class EventFinancialReportController
{
    private const STATUSES = ['inquiry','offered','pending','confirmed','in_progress','completed','cancelled'];

    public function __construct(
        private EventFinancialRepository $reports,
        private EventManagementRepository $events,
    ) {
    }

    public function index(): void
    {
        Auth::requirePermission('events.financial');
        $filters = $this->filters($_GET);
        $report = $this->reports->report($filters);
        $maxMonthRevenue = max(array_map(static fn (array $row): float => (float) $row['revenue'], $report['months']) ?: [0]);
        Response::html(View::render('finance/event-report', [
            'title' => 'Raporti financiar i eventeve',
            'filters' => $filters,
            'report' => $report,
            'spaces' => $this->events->spaces(),
            'eventTypes' => $this->reports->eventTypes(),
            'statuses' => self::STATUSES,
            'maxMonthRevenue' => $maxMonthRevenue,
            'generatedAt' => date('Y-m-d H:i:s'),
        ]));
    }

    public function exportCsv(): never
    {
        Auth::requirePermission('events.financial');
        $filters = $this->filters($_GET);
        $report = $this->reports->report($filters);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="hotelhub-raporti-eventeve-' . $filters['from'] . '-' . $filters['to'] . '.csv"');
        header('Cache-Control: no-store, private');
        $stream = fopen('php://output', 'wb');
        if ($stream === false) throw new \RuntimeException('Raporti CSV nuk mund të krijohet.');
        fwrite($stream, "\xEF\xBB\xBF");
        $this->csvRow($stream, [tr('Raporti financiar i eventeve')]);
        $this->csvRow($stream, [tr('Periudha'), $filters['from'], tr('Deri më'), $filters['to']]);
        $this->csvRow($stream, [tr('Valuta'), 'EUR']);
        $this->csvRow($stream, []);
        $this->csvRow($stream, [tr('Përmbledhja')]);
        foreach ([
            'event_count' => 'Evente gjithsej', 'revenue' => 'Të ardhura totale', 'collected' => 'Të arkëtuara',
            'open_balance' => 'Të papaguara', 'advance_amount' => 'Avanse',
            'overdue_installment_amount' => 'Këste të vonuara', 'cost_total' => 'Kosto', 'net_profit' => 'Fitimi neto',
            'cancellations' => 'Anulime', 'occupancy_percent' => 'Zënia e sallave (%)',
        ] as $key => $label) $this->csvRow($stream, [tr($label), $report['summary'][$key], in_array($key, ['event_count','cancellations','occupancy_percent'], true) ? '' : 'EUR']);
        $this->csvRow($stream, []);
        $this->csvRow($stream, [tr('Të ardhurat sipas sallës')]);
        $this->csvRow($stream, [tr('Salla'), tr('Evente'), tr('Të ardhura'), tr('Të arkëtuara'), 'EUR']);
        foreach ($report['spaces'] as $row) $this->csvRow($stream, [$row['space_name'], $row['event_count'], $row['revenue'], $row['collected'], 'EUR']);
        $this->csvRow($stream, []);
        $this->csvRow($stream, [tr('Të ardhurat sipas muajit')]);
        $this->csvRow($stream, [tr('Muaji'), tr('Evente'), tr('Të ardhura'), 'EUR']);
        foreach ($report['months'] as $row) $this->csvRow($stream, [$row['month'], $row['event_count'], $row['revenue'], 'EUR']);
        $this->csvRow($stream, []);
        $this->csvRow($stream, [tr('Eventet me bilanc të hapur')]);
        $this->csvRow($stream, [tr('Kodi'), tr('Titulli'), tr('Salla'), tr('Statusi'), tr('Gjithsej'), tr('Të arkëtuara'), tr('Bilanci'), 'EUR']);
        foreach ($report['open_balances'] as $row) $this->csvRow($stream, [$row['code'], $row['title'], $row['space_name'], tr((string) $row['status']), $row['total_amount'], $row['collected'], $row['balance'], 'EUR']);
        fclose($stream);
        exit;
    }

    public function printable(): void
    {
        Auth::requirePermission('events.financial');
        $filters = $this->filters($_GET);
        Response::html(View::render('finance/event-report-print', [
            'filters' => $filters,
            'report' => $this->reports->report($filters),
        ], false));
    }

    private function filters(array $query): array
    {
        $today = new DateTimeImmutable('today');
        $fromDefault = $today->modify('first day of this month')->format('Y-m-d');
        $from = Input::string($query, 'from') ?: $fromDefault;
        $to = Input::string($query, 'to') ?: $today->format('Y-m-d');
        $fromDate = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $toDate = DateTimeImmutable::createFromFormat('!Y-m-d', $to);
        if ($fromDate === false || $fromDate->format('Y-m-d') !== $from || $toDate === false || $toDate->format('Y-m-d') !== $to
            || $toDate < $fromDate || (int) $fromDate->diff($toDate)->format('%a') > 365) {
            throw new ValidationException(['period' => 'Zgjidhni një periudhë të vlefshme deri në një vit.']);
        }
        $spaceRaw = Input::string($query, 'space_id');
        $spaceId = $spaceRaw === '' ? null : filter_var($spaceRaw, FILTER_VALIDATE_INT);
        if ($spaceRaw !== '' && ($spaceId === false || $spaceId < 1)) $spaceId = null;
        $status = Input::string($query, 'status');
        $eventType = Input::string($query, 'event_type');
        $eventTypes = $this->reports->eventTypes();
        return [
            'from' => $from,
            'to' => $to,
            'space_id' => $spaceId === false ? null : $spaceId,
            'status' => in_array($status, self::STATUSES, true) ? $status : null,
            'event_type' => in_array($eventType, $eventTypes, true) ? $eventType : null,
        ];
    }

    /** @param resource $stream */
    private function csvRow($stream, array $row): void
    {
        $safe = array_map(static fn (mixed $value): string => is_string($value) && preg_match('/^[=+\-@\t\r]/u', $value) === 1 ? "'" . $value : (string) $value, $row);
        fputcsv($stream, $safe, ';', '"', '\\');
    }
}
