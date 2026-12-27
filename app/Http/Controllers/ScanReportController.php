<?php

namespace App\Http\Controllers;

use App\Models\Scan;
use App\Services\AuditLogger;
use App\Services\ScanReport;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ScanReportController extends Controller
{
    public function __construct(private ScanReport $report, private AuditLogger $auditLogger) {}

    /**
     * Printable report; the browser's print dialog saves it as PDF.
     */
    public function html(Scan $scan): View
    {
        $this->recordExport($scan, 'html');

        return view('scans.report', ['scan' => $scan, 'findings' => $this->report->findings($scan)]);
    }

    public function json(Scan $scan): JsonResponse
    {
        $this->recordExport($scan, 'json');

        return response()->json(
            $this->report->toArray($scan),
            headers: ['Content-Disposition' => "attachment; filename=\"scan-{$scan->id}.json\""],
            options: JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    public function csv(Scan $scan): StreamedResponse
    {
        $this->recordExport($scan, 'csv');

        return response()->streamDownload(function () use ($scan): void {
            $output = fopen('php://output', 'w');

            foreach ($this->report->csvRows($scan) as $row) {
                fputcsv($output, $row, escape: '');
            }

            fclose($output);
        }, "scan-{$scan->id}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function recordExport(Scan $scan, string $format): void
    {
        $this->auditLogger->record('scan.exported', $scan->target, ['scan_id' => $scan->id, 'format' => $format]);
    }
}
