<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One place that turns invoices and payments into money facts:
 * tenant/unit ledgers with running balances, arrears ageing, and the
 * month-by-month series the owner dashboard charts.
 *
 * Charges are invoices (amount + late fee; Calyx charges no tax) dated by issue date;
 * payments are paid orders dated when they were received. An unpaid
 * invoice is "arrears" once its due date has passed.
 */
class BillingLedgerService
{
    /** Invoice total: the invoice amount plus any late fee. No tax is charged. */
    public const INVOICE_TOTAL = 'invoices.amount + COALESCE(invoices.late_fee,0)';

    public function invoiceRows(array $where): Collection
    {
        $q = DB::table('invoices')
            ->leftJoin('orders', function ($j) {
                $j->on('orders.id', '=', 'invoices.order_id')->whereNull('orders.deleted_at');
            })
            ->leftJoin('gateways', 'gateways.id', '=', 'orders.gateway_id')
            ->whereNull('invoices.deleted_at')
            ->select([
                'invoices.id', 'invoices.invoice_no', 'invoices.name', 'invoices.month', 'invoices.status',
                'invoices.created_at', 'invoices.due_date', 'invoices.tenant_id', 'invoices.property_unit_id',
                DB::raw(self::INVOICE_TOTAL . ' as total'),
                'orders.id as order_id', 'orders.total as paid_amount', 'orders.created_at as paid_at',
                'orders.transaction_id', 'orders.payment_status', 'gateways.title as gateway_title',
            ])
            ->orderBy('invoices.created_at')->orderBy('invoices.id');
        foreach ($where as $col => $val) {
            $q->where($col, $val);
        }
        return $q->get()->map(function ($r) {
            $r->total = round((float) $r->total, 2);
            $r->is_paid = (int) $r->status === INVOICE_STATUS_PAID;
            $r->paid_amount = $r->is_paid ? round((float) ($r->paid_amount ?: $r->total), 2) : 0.0;
            $r->paid_at = $r->is_paid ? ($r->paid_at ?: $r->created_at) : null;
            $r->days_overdue = !$r->is_paid && $r->due_date && Carbon::parse($r->due_date)->lt(Carbon::today())
                ? Carbon::parse($r->due_date)->diffInDays(Carbon::today()) : 0;
            return $r;
        });
    }

    /**
     * Statement lines between two dates with opening and closing balance.
     * A positive balance means the tenant owes money.
     */
    public function statement(Collection $invoices, Carbon $from, Carbon $to): array
    {
        $events = collect();
        foreach ($invoices as $inv) {
            $events->push([
                'date' => Carbon::parse($inv->created_at), 'type' => 'charge', 'ref' => $inv->invoice_no,
                'description' => __('Invoice') . ' · ' . $inv->month . ' ' . Carbon::parse($inv->created_at)->format('Y'),
                'debit' => $inv->total, 'credit' => 0.0, 'invoice_id' => $inv->id, 'order' => 0,
            ]);
            if ($inv->is_paid) {
                $events->push([
                    'date' => Carbon::parse($inv->paid_at), 'type' => 'payment', 'ref' => $this->receiptNo($inv->order_id ?: $inv->id),
                    'description' => __('Payment received') . ($inv->gateway_title ? ' · ' . $inv->gateway_title : '') . ' · ' . $inv->invoice_no,
                    'debit' => 0.0, 'credit' => $inv->paid_amount, 'invoice_id' => $inv->id, 'order' => 1,
                ]);
            }
        }
        $events = $events->sortBy(fn ($e) => $e['date']->format('YmdHis') . $e['order'])->values();

        $opening = $events->filter(fn ($e) => $e['date']->lt($from))->sum(fn ($e) => $e['debit'] - $e['credit']);
        $balance = $opening;
        $lines = [];
        foreach ($events as $e) {
            if ($e['date']->lt($from) || $e['date']->gt($to)) {
                continue;
            }
            $balance += $e['debit'] - $e['credit'];
            $e['balance'] = round($balance, 2);
            $lines[] = $e;
        }
        $period = collect($lines);

        return [
            'opening' => round($opening, 2),
            'lines' => $lines,
            'charged' => round($period->sum('debit'), 2),
            'paid' => round($period->sum('credit'), 2),
            'closing' => round($balance, 2),
            'ageing' => $this->ageing($invoices),
        ];
    }

    /** Unpaid, past-due amounts grouped by how late they are. */
    public function ageing(Collection $invoices): array
    {
        $buckets = ['current' => 0.0, 'd30' => 0.0, 'd60' => 0.0, 'd90' => 0.0, 'd90plus' => 0.0];
        foreach ($invoices->where('is_paid', false) as $inv) {
            $d = $inv->days_overdue;
            $key = $d <= 0 ? 'current' : ($d <= 30 ? 'd30' : ($d <= 60 ? 'd60' : ($d <= 90 ? 'd90' : 'd90plus')));
            $buckets[$key] += $inv->total;
        }
        return array_map(fn ($v) => round($v, 2), $buckets);
    }

    public function receiptNo(int $orderId): string
    {
        return 'RCT-' . sprintf('%08d', $orderId);
    }

    /**
     * Everything the owner dashboard draws, for the last $months months,
     * optionally limited to one property.
     */
    public function dashboard(int $ownerId, int $months, ?int $propertyId = null): array
    {
        $today = Carbon::today();
        $from = $today->copy()->startOfMonth()->subMonths($months - 1);
        $keys = [];
        for ($m = $from->copy(); $m->lte($today); $m->addMonth()) {
            $keys[] = $m->format('Y-m');
        }

        $inv = DB::table('invoices')->where('invoices.owner_user_id', $ownerId)->whereNull('invoices.deleted_at')
            ->when($propertyId, fn ($q) => $q->where('invoices.property_id', $propertyId));

        $billed = (clone $inv)->where('invoices.created_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(invoices.created_at,'%Y-%m') ym, SUM(" . self::INVOICE_TOTAL . ") total")
            ->groupBy('ym')->pluck('total', 'ym');

        $collected = (clone $inv)->where('invoices.status', INVOICE_STATUS_PAID)
            ->leftJoin('orders', 'orders.id', '=', 'invoices.order_id')
            ->whereRaw('COALESCE(orders.created_at, invoices.created_at) >= ?', [$from])
            ->selectRaw("DATE_FORMAT(COALESCE(orders.created_at, invoices.created_at),'%Y-%m') ym, SUM(COALESCE(orders.total, " . self::INVOICE_TOTAL . ")) total")
            ->groupBy('ym')->pluck('total', 'ym');

        // Of what was billed each month, how much is still unpaid.
        $unpaidByMonth = (clone $inv)->where('invoices.created_at', '>=', $from)->where('invoices.status', '!=', INVOICE_STATUS_PAID)
            ->selectRaw("DATE_FORMAT(invoices.created_at,'%Y-%m') ym, SUM(" . self::INVOICE_TOTAL . ") total")
            ->groupBy('ym')->pluck('total', 'ym');

        $expenses = DB::table('expenses')->where('owner_user_id', $ownerId)->whereNull('deleted_at')
            ->when($propertyId, fn ($q) => $q->where('property_id', $propertyId))
            ->where('created_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(created_at,'%Y-%m') ym, SUM(total_amount) total")
            ->groupBy('ym')->pluck('total', 'ym');

        $series = array_map(function ($k) use ($billed, $collected, $expenses, $unpaidByMonth) {
            $b = round((float) ($billed[$k] ?? 0), 2);
            $u = round((float) ($unpaidByMonth[$k] ?? 0), 2);
            return [
                'month' => $k,
                'label' => Carbon::createFromFormat('Y-m', $k)->format('M Y'),
                'short' => Carbon::createFromFormat('Y-m', $k)->format("M 'y"),
                'billed' => $b,
                'collected' => round((float) ($collected[$k] ?? 0), 2),
                'expenses' => round((float) ($expenses[$k] ?? 0), 2),
                'unpaid' => $u,
                'collection_rate' => $b > 0 ? round(($b - $u) / $b * 100, 1) : null,
            ];
        }, $keys);

        // Arrears now (unpaid and past due), by property and by tenant.
        $arrearsRows = (clone $inv)->where('invoices.status', '!=', INVOICE_STATUS_PAID)
            ->whereDate('invoices.due_date', '<', $today)
            ->join('properties', 'properties.id', '=', 'invoices.property_id')
            ->leftJoin('tenants', 'tenants.id', '=', 'invoices.tenant_id')
            ->leftJoin('users', 'users.id', '=', 'tenants.user_id')
            ->leftJoin('property_units', 'property_units.id', '=', 'invoices.property_unit_id')
            ->select([
                'invoices.property_id', 'properties.name as property', 'invoices.tenant_id', 'invoices.due_date',
                'users.first_name', 'users.last_name', 'property_units.unit_name', 'invoices.property_unit_id',
                DB::raw(self::INVOICE_TOTAL . ' as total'),
            ])->get();

        $ageing = ['d30' => 0.0, 'd60' => 0.0, 'd90' => 0.0, 'd90plus' => 0.0];
        foreach ($arrearsRows as $r) {
            $d = Carbon::parse($r->due_date)->diffInDays($today);
            $ageing[$d <= 30 ? 'd30' : ($d <= 60 ? 'd60' : ($d <= 90 ? 'd90' : 'd90plus'))] += (float) $r->total;
        }

        $byProperty = $arrearsRows->groupBy('property_id')->map(fn ($g) => [
            'id' => $g->first()->property_id, 'name' => $g->first()->property,
            'amount' => round($g->sum('total'), 2), 'invoices' => $g->count(),
            'url' => route('owner.property.show', $g->first()->property_id),
        ])->sortByDesc('amount')->values()->all();

        $debtors = $arrearsRows->groupBy('tenant_id')->map(fn ($g) => [
            'tenant_id' => $g->first()->tenant_id,
            'name' => trim($g->first()->first_name . ' ' . $g->first()->last_name),
            'where' => $g->first()->property . ' · ' . $g->first()->unit_name,
            'amount' => round($g->sum('total'), 2),
            'months' => $g->count(),
            'oldest' => Carbon::parse($g->min('due_date'))->format('M Y'),
            'statement_url' => route('owner.tenant.statement', $g->first()->tenant_id),
            'tenant_url' => route('owner.tenant.details', [$g->first()->tenant_id, 'tab' => 'payment']),
        ])->sortByDesc('amount')->values()->take(8)->all();

        // Occupancy.
        $units = DB::table('property_units')
            ->join('properties', 'properties.id', '=', 'property_units.property_id')
            ->where('properties.owner_user_id', $ownerId)->whereNull('properties.deleted_at')->whereNull('property_units.deleted_at')
            ->when($propertyId, fn ($q) => $q->where('properties.id', $propertyId))
            ->pluck('property_units.id');
        $occupied = DB::table('tenants')->where('owner_user_id', $ownerId)->where('status', TENANT_STATUS_ACTIVE)
            ->whereNull('deleted_at')->whereIn('unit_id', $units)->distinct()->count('unit_id');

        $expenseTypes = DB::table('expenses')
            ->leftJoin('expense_types', 'expense_types.id', '=', 'expenses.expense_type_id')
            ->where('expenses.owner_user_id', $ownerId)->whereNull('expenses.deleted_at')
            ->when($propertyId, fn ($q) => $q->where('expenses.property_id', $propertyId))
            ->where('expenses.created_at', '>=', $from)
            ->selectRaw("COALESCE(expense_types.name, 'Other') name, SUM(expenses.total_amount) total")
            ->groupBy('name')->orderByDesc('total')->get()
            ->map(fn ($r) => ['name' => $r->name, 'total' => round((float) $r->total, 2)])->all();

        $monthNow = end($series);
        $monthPrev = count($series) > 1 ? $series[count($series) - 2] : null;
        $sum = fn ($k) => round(array_sum(array_column($series, $k)), 2);
        $billedTotal = $sum('billed');
        $unpaidTotal = $sum('unpaid');

        return [
            'months' => $months,
            'property_id' => $propertyId,
            'series' => $series,
            'kpis' => [
                'collected_this_month' => $monthNow['collected'],
                'collected_last_month' => $monthPrev['collected'] ?? null,
                'collected_period' => $sum('collected'),
                'billed_period' => $billedTotal,
                'expenses_period' => $sum('expenses'),
                'net_period' => round($sum('collected') - $sum('expenses'), 2),
                'collection_rate' => $billedTotal > 0 ? round(($billedTotal - $unpaidTotal) / $billedTotal * 100, 1) : null,
                'arrears' => round($arrearsRows->sum('total'), 2),
                'arrears_tenants' => $arrearsRows->pluck('tenant_id')->unique()->count(),
                'units' => $units->count(),
                'occupied' => $occupied,
                'occupancy' => $units->count() ? round($occupied / $units->count() * 100, 1) : 0,
            ],
            'ageing' => array_map(fn ($v) => round($v, 2), $ageing),
            'arrears_by_property' => $byProperty,
            'debtors' => $debtors,
            'expense_types' => $expenseTypes,
        ];
    }

    /** Plain-language observations computed from the dashboard numbers (no AI call needed). */
    public function quickInsights(array $d, string $currency): array
    {
        $k = $d['kpis'];
        $fmt = function ($v) {
            $n = number_format(round((float) $v), 0);
            return getCurrencyPlacement() == 'after' ? $n . ' ' . getCurrencySymbol() : getCurrencySymbol() . $n;
        };
        $out = [];

        if ($k['arrears'] > 0) {
            $top = $d['debtors'][0] ?? null;
            $out[] = ['tone' => 'critical', 'icon' => 'solar:danger-triangle-linear',
                'text' => __(':amount is overdue across :n tenants.', ['amount' => $fmt($k['arrears']), 'n' => $k['arrears_tenants']])
                    . ($top ? ' ' . __(':name owes the most (:amount, since :since).', ['name' => $top['name'], 'amount' => $fmt($top['amount']), 'since' => $top['oldest']]) : ''),
                'link' => $top['statement_url'] ?? null, 'link_text' => __('Open statement')];
        }
        $old = $d['ageing']['d90plus'] ?? 0;
        if ($k['arrears'] > 0 && $old / max($k['arrears'], 1) > 0.5) {
            $out[] = ['tone' => 'serious', 'icon' => 'solar:hourglass-line-linear',
                'text' => __(':pct% of arrears is more than 90 days old. Consider payment plans or closing tenancies that have ended.', ['pct' => round($old / $k['arrears'] * 100)])];
        }
        if ($k['collection_rate'] !== null) {
            $tone = $k['collection_rate'] >= 90 ? 'good' : ($k['collection_rate'] >= 75 ? 'warning' : 'critical');
            $out[] = ['tone' => $tone, 'icon' => 'solar:chart-2-linear',
                'text' => __('You collected :pct% of what you billed over the last :m months.', ['pct' => $k['collection_rate'], 'm' => $d['months']])];
        }
        // Compare the last two complete months; the current month is still running.
        $n = count($d['series']);
        if ($n >= 3 && $d['series'][$n - 3]['collected'] > 0) {
            $a = $d['series'][$n - 2];
            $b = $d['series'][$n - 3];
            $chg = ($a['collected'] - $b['collected']) / $b['collected'] * 100;
            if (abs($chg) >= 10) {
                $out[] = ['tone' => $chg > 0 ? 'good' : 'warning', 'icon' => $chg > 0 ? 'solar:arrow-right-up-linear' : 'solar:arrow-right-down-linear',
                    'text' => __(':month collections were :dir :pct% on :prev (:amount).', ['month' => $a['label'], 'dir' => $chg > 0 ? __('up') : __('down'), 'pct' => round(abs($chg)), 'prev' => $b['label'], 'amount' => $fmt($a['collected'])])];
            }
        }
        $vacant = $k['units'] - $k['occupied'];
        if ($vacant > 0) {
            $out[] = ['tone' => 'warning', 'icon' => 'solar:home-2-linear',
                'text' => __(':n of :total units are vacant (:pct% occupancy).', ['n' => $vacant, 'total' => $k['units'], 'pct' => $k['occupancy']]),
                'link' => route('owner.property.allUnit'), 'link_text' => __('See units')];
        }
        if ($k['collected_period'] > 0 && $k['expenses_period'] > 0) {
            $ratio = round($k['expenses_period'] / $k['collected_period'] * 100);
            $top = $d['expense_types'][0] ?? null;
            $out[] = ['tone' => $ratio > 40 ? 'warning' : 'good', 'icon' => 'solar:wallet-money-linear',
                'text' => __('Expenses used :pct% of rent collected.', ['pct' => $ratio])
                    . ($top ? ' ' . __('Biggest cost: :name (:amount).', ['name' => $top['name'], 'amount' => $fmt($top['total'])]) : '')];
        }
        return $out;
    }
}
