<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\LoginSlips;
use App\Support\Reports\KioskReport;
use App\Support\Reports\KioskReportWorkbook;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Reports & Analytics: how the kiosk is used, what people search for and
 * ask the chatbot, announcement activity and visitor feedback.
 */
class ReportController extends Controller
{
    public function index(Request $request): Response
    {
        $report = KioskReport::fromRequest($request);
        $days = (int) $request->query('days');

        return Inertia::render('admin/reports/index', [
            'report' => $report->toArray(),
            'presets' => KioskReport::PRESETS,
            // Which preset button is lit; none for a custom range.
            'selectedDays' => $request->filled('from') && $request->filled('to')
                ? null
                : (in_array($days, KioskReport::PRESETS, true) ? $days : 30),
        ]);
    }

    public function export(Request $request, string $format): HttpResponse
    {
        $report = KioskReport::fromRequest($request);

        if ($format === 'xlsx') {
            return KioskReportWorkbook::download($report);
        }

        $data = $report->toArray();
        $data['feedback'] = $report->feedback(100);

        return Pdf::loadView('pdf.kiosk-report', [
            'report' => $data,
            'school' => config('school'),
            'logo' => LoginSlips::logo(),
            'generatedAt' => now((string) config('kiosk.report_timezone'))->format('M j, Y g:i A'),
            'generatedBy' => $request->user()->name,
        ])->setPaper('a4')->download($report->filename('pdf'));
    }
}
