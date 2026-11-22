<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\User;
use App\Services\PortfolioService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function __construct(private PortfolioService $portfolio) {}

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        return $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'type' => ['nullable', 'in:all,individual,group'],
            'investment_id' => ['nullable', 'integer'],
            'fiscal_year' => ['nullable', 'integer', 'between:2000,2100'],
        ]);
    }

    public function dashboard(Request $request): JsonResponse
    {
        $d = $this->portfolio->build($request->user());

        return response()->json([
            'total_invested' => $d['totals']['total_invested'],
            'outstanding_principal' => $d['totals']['outstanding_principal'],
            'total_profit' => $d['totals']['total_profit'],
            'profit_this_month' => $d['totals']['profit_this_month'],
            'roi_percent' => $d['totals']['roi_percent'],
            'xirr_percent' => $d['totals']['xirr_percent'],
            'project_count' => count($d['projects']),
            'upcoming' => array_slice($d['upcoming'], 0, 5),
            'overdue' => array_slice($d['overdue'], 0, 5),
            'overdue_count' => count($d['overdue']),
            'risk_exposure' => $d['risk_exposure'],
            'unread_notifications' => $request->user()->id ? AppNotification::where('user_id', $request->user()->id)->whereNull('read_at')->count() : 0,
        ]);
    }

    public function portfolio(Request $request): JsonResponse
    {
        return response()->json($this->portfolio->build($request->user(), $this->filters($request)));
    }

    /** A 10-minute signed link the phone can open in the browser / viewer without sending the API token. */
    public function exportLink(Request $request): JsonResponse
    {
        $query = $request->validate(['format' => ['required', 'in:pdf,xlsx']]) + $this->filters($request);
        $url = URL::temporarySignedRoute('files.export', now()->addMinutes(10), ['user' => $request->user()->id] + $query);

        return response()->json(['url' => $url]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        return $this->makeExport($request->user(), $request->validate(['format' => ['required', 'in:pdf,xlsx']])['format'], $this->filters($request));
    }

    public function exportSigned(Request $request, User $user): BinaryFileResponse
    {
        return $this->makeExport($user, $request->validate(['format' => ['required', 'in:pdf,xlsx']])['format'], $this->filters($request));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function makeExport(User $user, string $format, array $filters): BinaryFileResponse
    {
        $data = $this->portfolio->build($user, $filters);
        $name = 'portfolio-report-'.now()->format('Ymd-His');

        if ($format === 'pdf') {
            $path = storage_path("app/private/exports/$name.pdf");
            @mkdir(dirname($path), 0775, true);
            Pdf::loadView('reports.portfolio', ['data' => $data, 'user' => $user])->setPaper('a4', 'landscape')->save($path);

            return response()->download($path, "$name.pdf")->deleteFileAfterSend();
        }

        $path = storage_path("app/private/exports/$name.xlsx");
        @mkdir(dirname($path), 0775, true);
        $w = new Writer;
        $w->openToFile($path);
        $w->addRow(Row::fromValues(['Portfolio report', $user->name]));
        $w->addRow(Row::fromValues([]));
        $w->addRow(Row::fromValues(['Project', 'Type', 'Business', 'Share %', 'Invested', 'Profit', 'Principal returned', 'Outstanding', 'ROI %', 'XIRR %', 'Expected profit', 'Shortfall']));
        foreach ($data['projects'] as $p) {
            $m = $p['metrics'];
            $w->addRow(Row::fromValues([
                $p['title'], $p['kind'], $p['business']['name'] ?? '', (float) $p['share_percent'], (float) $m['total_invested'], (float) $m['total_profit'],
                (float) $m['principal_returned'], (float) $m['outstanding_principal'], (float) $m['roi_percent'], $m['xirr_percent'], (float) $m['expected_profit'], (float) $m['shortfall'],
            ]));
        }
        $t = $data['totals'];
        $w->addRow(Row::fromValues(['TOTAL', '', '', '', (float) $t['total_invested'], (float) $t['total_profit'], (float) $t['principal_returned'], (float) $t['outstanding_principal'], (float) $t['roi_percent'], $t['xirr_percent'], (float) $t['expected_profit'], (float) $t['shortfall']]));
        $w->addRow(Row::fromValues([]));
        $w->addRow(Row::fromValues(['Month', 'Actual profit', 'Expected profit']));
        foreach ($data['monthly'] as $m) {
            $w->addRow(Row::fromValues([$m['month'], (float) $m['actual'], (float) $m['expected']]));
        }
        $w->addRow(Row::fromValues([]));
        $w->addRow(Row::fromValues(['Overdue project', 'Due date', 'Expected', 'Received', 'Status']));
        foreach ($data['overdue'] as $o) {
            $w->addRow(Row::fromValues([$o['title'], $o['due_date'], (float) $o['expected_amount'], (float) $o['received_amount'], $o['status']]));
        }
        $w->close();

        return response()->download($path, "$name.xlsx")->deleteFileAfterSend();
    }
}
