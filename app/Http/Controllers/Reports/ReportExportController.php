<?php

namespace App\Http\Controllers\Reports;

use App\Enums\ReportSection;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReportFilterRequest;
use App\Services\Reports\Charts\ReportCharts;
use App\Services\Reports\Exports\ReportPdf;
use App\Services\Reports\Exports\ReportSpreadsheet;
use App\Services\Reports\ReportAnalytics;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads the filtered report as a PDF or an .xlsx workbook.
 */
class ReportExportController extends Controller
{
    public function __invoke(string $format, ReportFilterRequest $request, ReportAnalytics $analytics): StreamedResponse
    {
        $period = $request->period();
        $limit = $request->limit() ?? ReportFilterRequest::MAX_LIMIT;

        $blocks = array_map(function (ReportSection $section) use ($analytics, $period, $limit, $request): array {
            $data = $analytics->section($section, $period, $section->supportsLimit() ? $limit : null, $request->expiringDays());

            return ['section' => $section, 'data' => $data, 'chart' => ReportCharts::for($section, $data)];
        }, $request->sections());

        $filename = sprintf('inventory-report-%s_%s.%s', $period->start->toDateString(), $period->end->toDateString(), $format);
        $user = (string) $request->user()?->name;

        return $format === 'pdf'
            ? app(ReportPdf::class)->download($period, $blocks, $user, $filename)
            : app(ReportSpreadsheet::class)->download($period, $blocks, $request, $user, $filename);
    }
}
