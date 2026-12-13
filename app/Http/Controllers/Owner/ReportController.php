<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Services\ProfitLossService;
use App\Services\PropertyService;
use App\Services\ReportService;
use App\Support\SimpleXlsx;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public $reportService, $propertyService;

    public function __construct()
    {
        $this->reportService =  new ReportService;
        $this->propertyService = new PropertyService;
    }

    public function earning(Request $request)
    {
        $data['pageTitle'] = __('Earning Report');
        if ($request->ajax()) {
            return $this->reportService->earning();
        }
        $data['properties'] = $this->propertyService->getAll();
        return view('owner.report.earning', $data);
    }

    public function lossProfitByMonth(Request $request)
    {
        $data = $this->profitLossData($request);
        $data['pageTitle'] = __('Profit & Loss');
        return view('owner.report.profit-loss', $data);
    }

    /** Printable, branded version: the browser's "Save as PDF" makes the PDF. */
    public function lossProfitPrint(Request $request)
    {
        $data = $this->profitLossData($request);
        $data['doc'] = 'report';
        $data['owner'] = $this->ownerInfo(getOwnerUserId());
        $data['backUrl'] = route('owner.reports.loss-profit.by.month', $request->only('period', 'from', 'to', 'property_id'));
        return view('owner.report.profit-loss-print', $data);
    }

    public function lossProfitExcel(Request $request)
    {
        $d = $this->profitLossData($request);
        $r = $d['report'];
        $t = $r['totals'];
        $period = $r['from']->format('d M Y') . ' – ' . $r['to']->format('d M Y');
        $scope = $r['property_name'] ?: __('All properties');
        $m = fn ($v) => ['v' => (float) $v, 's' => 'money'];
        $mb = fn ($v) => ['v' => (float) $v, 's' => 'money_bold'];
        $pct = fn ($v) => $v === null ? null : ['v' => (float) $v, 's' => 'pct'];
        $h = fn (...$cols) => array_map(fn ($c) => ['v' => $c, 's' => 'bold'], $cols);

        $summary = [
            [['v' => __('Profit & Loss'), 's' => 'title']],
            [['v' => $period . ' · ' . $scope, 's' => 'muted']],
            [['v' => __('Income is rent received in the period; expenses are recorded costs.'), 's' => 'muted']],
            [],
            $h(__('Item'), __('This period'), __('Same period last year')),
            [__('Rent received'), $m($t['income']), $m($t['prev']['income'])],
            [__('Expenses'), $m($t['expenses']), $m($t['prev']['expenses'])],
            [['v' => __('Net profit'), 's' => 'bold'], $mb($t['net']), $mb($t['prev']['net'])],
            [__('Profit margin'), $pct($t['margin'])],
            [],
            [__('Rent billed'), $m($t['billed'])],
            [__('Still unpaid from that'), $m($t['unpaid'])],
            [__('Collection rate'), $pct($t['collection_rate'])],
            [__('Average net per month'), $m($t['avg_net'])],
            [],
            [['v' => __('Notes'), 's' => 'bold']],
        ];
        foreach ($r['insights'] as $line) {
            $summary[] = [$line['text']];
        }

        $months = [$h(__('Month'), __('Rent billed'), __('Still unpaid'), __('Rent received'), __('Expenses'), __('Net'), __('Margin'))];
        foreach ($r['series'] as $row) {
            $months[] = [$row['label'], $m($row['billed']), $m($row['unpaid']), $m($row['income']), $m($row['expenses']), $m($row['net']), $pct($row['margin'])];
        }
        $months[] = [['v' => __('Total'), 's' => 'bold'], $mb($t['billed']), $mb($t['unpaid']), $mb($t['income']), $mb($t['expenses']), $mb($t['net']), $pct($t['margin'])];

        $props = [$h(__('Property'), __('Units'), __('Let'), __('Rent billed'), __('Still unpaid'), __('Rent received'), __('Expenses'), __('Net'), __('Margin'))];
        foreach ($r['by_property'] as $row) {
            $props[] = [$row['name'], $row['units'], $row['occupied'], $m($row['billed']), $m($row['unpaid']), $m($row['income']), $m($row['expenses']), $m($row['net']), $pct($row['margin'])];
        }

        $types = [$h(__('Expense type'), __('Amount'), __('Share'))];
        foreach ($r['by_type'] as $row) {
            $types[] = [$row['name'], $m($row['total']), $pct($row['share'])];
        }
        $types[] = [['v' => __('Total'), 's' => 'bold'], $mb($t['expenses'])];

        $file = tempnam(sys_get_temp_dir(), 'pl');
        (new SimpleXlsx())
            ->addSheet(__('Summary'), $summary, [34, 18, 24])
            ->addSheet(__('By month'), $months, [14, 16, 16, 16, 16, 16, 10], 1)
            ->addSheet(__('By property'), $props, [28, 8, 8, 16, 16, 16, 16, 16, 10], 1)
            ->addSheet(__('Expenses by type'), $types, [28, 16, 10], 1)
            ->save($file);

        $name = 'profit-loss-' . $r['from']->format('Y-m-d') . '-to-' . $r['to']->format('Y-m-d') . '.xlsx';
        return response()->download($file, $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /** Period, property filter and report, shared by the page and its exports. */
    private function profitLossData(Request $request): array
    {
        $ownerId = getOwnerUserId();
        $today = Carbon::today();
        $presets = [
            'this_month' => [__('This month'), $today->copy()->startOfMonth(), $today->copy()],
            'last_month' => [__('Last month'), $today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
            'last_3' => [__('Last 3 months'), $today->copy()->startOfMonth()->subMonths(2), $today->copy()],
            'this_year' => [__('This year'), $today->copy()->startOfYear(), $today->copy()],
            'last_12' => [__('Last 12 months'), $today->copy()->startOfMonth()->subMonths(11), $today->copy()],
            'last_year' => [__('Last year'), $today->copy()->subYear()->startOfYear(), $today->copy()->subYear()->endOfYear()],
        ];

        $period = $request->input('period', 'this_year');
        if ($period === 'custom') {
            try {
                $from = Carbon::parse($request->input('from'));
                $to = Carbon::parse($request->input('to'));
            } catch (\Exception $e) {
                $period = 'this_year';
            }
        }
        if ($period !== 'custom') {
            $period = isset($presets[$period]) ? $period : 'this_year';
            [, $from, $to] = $presets[$period];
        }
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        // Keep the monthly table readable: at most 5 years.
        if ($from->diffInMonths($to) > 60) {
            $from = $to->copy()->subMonths(60)->startOfMonth();
        }

        $properties = DB::table('properties')->where('owner_user_id', $ownerId)->whereNull('deleted_at')
            ->orderBy('name')->pluck('name', 'id');
        $propertyId = (int) $request->input('property_id') ?: null;
        if ($propertyId && !$properties->has($propertyId)) {
            $propertyId = null;
        }

        return [
            'report' => app(ProfitLossService::class)->build($ownerId, $from, $to, $propertyId),
            'presets' => $presets,
            'period' => $period,
            'properties' => $properties,
            'query' => array_filter([
                'period' => $period,
                'from' => $period === 'custom' ? $from->toDateString() : null,
                'to' => $period === 'custom' ? $to->toDateString() : null,
                'property_id' => $propertyId,
            ]),
        ];
    }

    private function ownerInfo(int $ownerUserId): object
    {
        $o = DB::table('owners')
            ->leftJoin('file_managers', 'owners.logo_id', '=', 'file_managers.id')
            ->leftJoin('users', 'users.id', '=', 'owners.user_id')
            ->where('owners.user_id', $ownerUserId)
            ->select(['owners.print_name', 'owners.print_address', 'owners.print_contact', 'file_managers.folder_name',
                'file_managers.file_name', 'users.email'])
            ->first();
        return (object) [
            'name' => $o->print_name ?? null ?: getOption('app_name'),
            'address' => $o->print_address ?? null ?: getOption('app_location'),
            'contact' => $o->print_contact ?? null ?: getOption('app_contact_number'),
            'email' => $o->email ?? null,
            'logo' => !empty($o->file_name) ? assetUrl($o->folder_name . '/' . $o->file_name) : getSettingImage('app_logo'),
        ];
    }

    public function expenses(Request $request)
    {
        $data['pageTitle'] = __('Expenses Report');
        if ($request->ajax()) {
            return $this->reportService->expenses();
        }
        $data['properties'] = $this->propertyService->getAll();
        return view('owner.report.expenses', $data);
    }

    public function lease(Request $request)
    {
        $data['pageTitle'] = __('Lease Report');
        if ($request->ajax()) {
            return $this->reportService->leases();
        }
        return view('owner.report.lease', $data);
    }

    public function occupancy(Request $request)
    {
        $data['pageTitle'] = __('Occupancy Report');
        if ($request->ajax()) {
            return $this->reportService->occupancy();
        }
        return view('owner.report.occupancy', $data);
    }

    public function maintenance(Request $request)
    {
        $data['pageTitle'] = __('Maintenance Report');
        if ($request->ajax()) {
            return $this->reportService->maintenance();
        }
        return view('owner.report.maintenance', $data);
    }

    public function tenant(Request $request)
    {
        $data['pageTitle'] = __('Tenant Report');
        if ($request->ajax()) {
            return $this->reportService->tenant();
        }
        return view('owner.report.tenant', $data);
    }
}
