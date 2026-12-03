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
        $summary = $this->reports->summary($from, $to, $days);
        $months = $this->reports->revenueByMonth($from, $to);
        Response::html(View::render('reports/index', [
            'title' => 'Raportet', 'from' => $from, 'to' => $to, 'summary' => $summary,
            'months' => $months,
            'occupancy' => $summary['room_nights'] > 0 ? min(100, (int) round($summary['occupied_nights'] / $summary['room_nights'] * 100)) : 0,
            'maxRevenue' => max(array_map(static fn (array $month): float => (float) $month['amount'], $months) ?: [0]),
        ]));
    }

    public function exportCsv(): never
    {
        Auth::requirePermission('reports.financial');
        [$from, $to, $days] = $this->period();
        $summary = $this->reports->summary($from, $to, $days);
        $months = $this->reports->revenueByMonth($from, $to);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="hotel-erdi-raporti-' . $from . '-' . $to . '.csv"');
        $stream = fopen('php://output', 'wb');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, ['Raporti Hotel Erdi', 'Nga', $from, 'Deri', $to]);
        fputcsv($stream, ['Rezervime', $summary['reservations'], 'Në pritje', $summary['pending'], 'Anuluara', $summary['cancelled'], 'Mosparaqitje', $summary['no_shows'], 'Përqindja e mosparaqitjeve', $summary['eligible'] > 0 ? round($summary['no_shows'] / $summary['eligible'] * 100, 1) : 0]);
        fputcsv($stream, ['Të ardhura të pranuara (EUR)', $summary['revenue'], 'Netë dhomash të zëna', $summary['occupied_nights'], 'Zënia (%)', $summary['room_nights'] > 0 ? round($summary['occupied_nights'] / $summary['room_nights'] * 100, 1) : 0]);
        fputcsv($stream, []);
        fputcsv($stream, ['Muaji', 'Pagesa të pranuara (EUR)', 'Numri i pagesave']);
        foreach ($months as $month) {
            fputcsv($stream, [$month['month'], $month['amount'], $month['count']]);
        }
        fclose($stream);
        exit;
    }

    public function exportPdf(): never
    {
        Auth::requirePermission('reports.financial');
        [$from, $to, $days] = $this->period();
        $summary = $this->reports->summary($from, $to, $days);
        $lines = [
            'Raporti i hotelit · ' . $from . ' deri ' . $to,
            'Rezervime: ' . $summary['reservations'],
            'Në pritje: ' . $summary['pending'],
            'Të anuluara: ' . $summary['cancelled'],
            'Mosparaqitje: ' . $summary['no_shows'] . ' (' . ($summary['eligible'] > 0 ? round($summary['no_shows'] / $summary['eligible'] * 100, 1) : 0) . '%)',
            'Pagesa të pranuara: ' . $summary['revenue'] . ' EUR',
            'Netë dhomash të zëna: ' . $summary['occupied_nights'] . ' / ' . $summary['room_nights'],
            'Zënia e llogaritur: ' . ($summary['room_nights'] > 0 ? round($summary['occupied_nights'] / $summary['room_nights'] * 100, 1) : 0) . '%',
            '', 'Pagesat sipas muajit:',
        ];
        foreach ($this->reports->revenueByMonth($from, $to) as $month) {
            $lines[] = $month['month'] . ' · ' . $month['amount'] . ' EUR · ' . $month['count'] . ' pagesa';
        }
        SimplePdf::download('hotel-erdi-raporti-' . $from . '-' . $to . '.pdf', $lines);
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
