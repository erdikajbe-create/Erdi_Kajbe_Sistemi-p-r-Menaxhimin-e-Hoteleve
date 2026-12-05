<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use DateTimeImmutable;
use HotelHub\Core\Auth;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Core\SimplePdf;
use HotelHub\Core\View;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\ReportRepository;

final readonly class ReportController
{
    public function __construct(private ReportRepository $reports)
    {
    }

    public function index(): void
    {
        Auth::requirePermission('reports.financial');
        [$from, $to, $days] = $this->period();
        $data = $this->reportData($from, $to, $days);
        $receivables = $this->reports->receivablesOverview();

        Response::html(View::render('reports/index', [
            'title' => 'Raportet', 'from' => $from, 'to' => $to,
            'generatedAt' => date('Y-m-d H:i:s'),
            ...$data,
            'receivables' => $receivables,
            'occupancy' => $data['summary']['room_nights'] > 0
                ? round($data['summary']['occupied_nights'] / $data['summary']['room_nights'] * 100, 1)
                : 0,
            'maxRevenue' => max(array_map(static fn (array $month): float => (float) $month['amount'], $data['months']) ?: [0]),
        ]));
    }

    public function exportCsv(): never
    {
        Auth::requirePermission('reports.financial');
        [$from, $to, $days] = $this->period();
        $data = $this->reportData($from, $to, $days);
        $summary = $data['summary'];
        $occupancy = $summary['room_nights'] > 0
            ? round($summary['occupied_nights'] / $summary['room_nights'] * 100, 1)
            : 0;
        $generatedAt = date('Y-m-d H:i:s');

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="hotel-erdi-raporti-' . $from . '-' . $to . '.csv"');
        header('Cache-Control: no-store, private');
        $stream = fopen('php://output', 'wb');
        if ($stream === false) {
            throw new \RuntimeException('Raporti CSV nuk mund të krijohet.');
        }
        fwrite($stream, "\xEF\xBB\xBF");
        $this->csvRow($stream, [tr('Raporti Hotel Erdi')]);
        $this->csvRow($stream, [tr('Periudha'), $from, tr('Deri më'), $to]);
        $this->csvRow($stream, [tr('Gjeneruar më'), $generatedAt]);
        $this->csvRow($stream, [tr('Valuta'), 'EUR']);
        $this->csvRow($stream, []);

        $this->csvRow($stream, [tr('Përmbledhja')]);
        $this->csvRow($stream, [tr('Rezervime gjithsej'), $summary['reservations']]);
        $this->csvRow($stream, [tr('Pagesa gjithsej'), $summary['payment_count']]);
        $this->csvRow($stream, [tr('Të ardhura të pranuara'), $this->excelDecimal($summary['revenue']), 'EUR']);
        $this->csvRow($stream, [tr('Netë të zëna'), $summary['occupied_nights']]);
        $this->csvRow($stream, [tr('Netë të mundshme'), $summary['room_nights']]);
        $this->csvRow($stream, [tr('Zënia e dhomave'), number_format($occupancy, 1, ',', ''), '%']);
        $this->csvRow($stream, []);

        $this->csvRow($stream, [tr('Rezervimet sipas statusit')]);
        $this->csvRow($stream, [tr('Statusi'), tr('Numri')]);
        foreach ($data['statuses'] as $row) {
            $this->csvRow($stream, [$this->statusLabel($row['status']), $row['count']]);
        }
        $this->csvRow($stream, []);

        $this->csvRow($stream, [tr('Pagesat sipas mënyrës')]);
        $this->csvRow($stream, [tr('Mënyra e pagesës'), tr('Shuma'), tr('Numri i pagesave'), 'EUR']);
        foreach ($data['paymentMethods'] as $row) {
            $this->csvRow($stream, [$this->paymentMethodLabel($row['method']), $this->excelDecimal($row['amount']), $row['count'], 'EUR']);
        }
        $this->csvRow($stream, []);

        $this->csvRow($stream, [tr('Të ardhurat sipas muajit')]);
        $this->csvRow($stream, [tr('Muaji'), tr('Shuma'), tr('Numri i pagesave'), 'EUR']);
        foreach ($data['months'] as $row) {
            $this->csvRow($stream, [$row['month'], $this->excelDecimal($row['amount']), $row['count'], 'EUR']);
        }
        $this->csvRow($stream, []);

        $this->csvRow($stream, [tr('Shërbimet më të përdorura')]);
        $this->csvRow($stream, [tr('Shërbimi'), tr('Sasia'), tr('Të ardhura'), tr('Rreshta fature'), 'EUR']);
        foreach ($data['services'] as $row) {
            $this->csvRow($stream, [$row['name'], $row['quantity'], $this->excelDecimal($row['revenue']), $row['line_items'], 'EUR']);
        }

        fclose($stream);
        exit;
    }

    public function exportPdf(): never
    {
        Auth::requirePermission('reports.financial');
        [$from, $to, $days] = $this->period();
        $data = $this->reportData($from, $to, $days);
        $summary = $data['summary'];
        $occupancy = $summary['room_nights'] > 0
            ? round($summary['occupied_nights'] / $summary['room_nights'] * 100, 1)
            : 0;
        $lines = [
            tr('Raporti Hotel Erdi'),
            tr('Periudha') . ': ' . $from . ' — ' . $to,
            tr('Gjeneruar më') . ': ' . date('Y-m-d H:i:s'),
            tr('Valuta') . ': EUR',
            '',
            tr('Përmbledhja'),
            tr('Rezervime gjithsej') . ': ' . $summary['reservations'],
            tr('Pagesa gjithsej') . ': ' . $summary['payment_count'],
            tr('Të ardhura të pranuara') . ': ' . money($summary['revenue']) . ' (EUR)',
            tr('Zënia e dhomave') . ': ' . $summary['occupied_nights'] . ' / ' . $summary['room_nights'] . ' netë (' . $occupancy . '%)',
            '',
            tr('Rezervimet sipas statusit'),
        ];
        foreach ($data['statuses'] as $row) {
            $lines[] = $this->statusLabel($row['status']) . ': ' . $row['count'];
        }
        $lines[] = '';
        $lines[] = tr('Pagesat sipas mënyrës');
        foreach ($data['paymentMethods'] as $row) {
            $lines[] = $this->paymentMethodLabel($row['method']) . ': ' . money($row['amount']) . ' EUR · ' . $row['count'] . ' ' . tr('pagesa');
        }
        $lines[] = '';
        $lines[] = tr('Shërbimet më të përdorura') . ' (' . tr('6 të parat') . '):';
        foreach (array_slice($data['services'], 0, 6) as $row) {
            $lines[] = $row['name'] . ': ' . $row['quantity'] . ' · ' . money($row['revenue']) . ' EUR';
        }

        SimplePdf::download('hotel-erdi-raporti-' . $from . '-' . $to . '.pdf', $lines);
    }

    /** @return array{summary:array,statuses:list<array>,paymentMethods:list<array>,months:list<array>,services:list<array>} */
    private function reportData(string $from, string $to, int $days): array
    {
        return [
            'summary' => $this->reports->summary($from, $to, $days),
            'statuses' => $this->reports->reservationsByStatus($from, $to),
            'paymentMethods' => $this->reports->paymentsByMethod($from, $to),
            'months' => $this->reports->revenueByMonth($from, $to),
            'services' => $this->reports->popularServices($from, $to),
        ];
    }

    /** @param resource $stream @param list<mixed> $row */
    private function csvRow($stream, array $row): void
    {
        $safeRow = array_map(static function (mixed $value): mixed {
            if (!is_string($value)) {
                return $value;
            }
            return preg_match('/^[=+\\-@\\t\\r]/u', $value) === 1 ? "'" . $value : $value;
        }, $row);
        fputcsv($stream, $safeRow, ';', '"', '\\');
    }

    private function excelDecimal(string $amount): string
    {
        return str_replace('.', ',', $amount);
    }

    private function statusLabel(string $status): string
    {
        return tr(match ($status) {
            'pending' => 'Në pritje',
            'confirmed' => 'E konfirmuar',
            'checked_in' => 'Në hotel',
            'checked_out' => 'E përfunduar',
            'cancelled' => 'E anuluar',
            'no_show' => 'Nuk u paraqit',
            default => $status,
        });
    }

    private function paymentMethodLabel(string $method): string
    {
        return tr(match ($method) {
            'cash' => 'Para në dorë',
            'card' => 'Kartë',
            'bank_transfer' => 'Transfer bankar',
            'stripe' => 'Stripe',
            'gift_voucher' => 'Kupon dhuratë',
            default => $method,
        });
    }

    /** @return array{string, string, int} */
    private function period(): array
    {
        $today = new DateTimeImmutable('today');
        $defaultFrom = $today->modify('first day of this month')->format('Y-m-d');
        $from = Input::string($_GET, 'from') ?: $defaultFrom;
        $to = Input::string($_GET, 'to') ?: $today->format('Y-m-d');
        $fromDate = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $toDate = DateTimeImmutable::createFromFormat('!Y-m-d', $to);
        if ($fromDate === false || $fromDate->format('Y-m-d') !== $from || $toDate === false || $toDate->format('Y-m-d') !== $to
            || $toDate < $fromDate || (int) $fromDate->diff($toDate)->format('%a') > 365) {
            throw new ValidationException(['period' => 'Zgjidhni periudhë të vlefshme deri në një vit.']);
        }
        return [$from, $to, (int) $fromDate->diff($toDate)->format('%a') + 1];
    }
}
