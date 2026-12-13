<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Profit and loss for one owner over a date range.
 *
 * Income is counted when the money came in (cash basis), using the same rules
 * as the dashboard: a paid invoice counts on its payment date for the amount
 * paid. Rent billed and what is still unpaid are shown next to it so the owner
 * can see the gap. Expenses count on the date they were recorded.
 */
class ProfitLossService
{
    private const TOTAL = BillingLedgerService::INVOICE_TOTAL;

    public function build(int $ownerId, Carbon $from, Carbon $to, ?int $propertyId = null): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();

        $months = [];
        for ($m = $from->copy()->startOfMonth(); $m->lte($to); $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }

        $collectedRows = $this->collected($ownerId, $from, $to, $propertyId)
            ->selectRaw("DATE_FORMAT(COALESCE(orders.created_at, invoices.created_at),'%Y-%m') ym, invoices.property_id pid, SUM(COALESCE(orders.total, " . self::TOTAL . ")) total")
            ->groupBy('ym', 'pid')->get();

        $billedRows = $this->invoices($ownerId, $propertyId)
            ->whereBetween('invoices.created_at', [$from, $to])
            ->selectRaw("DATE_FORMAT(invoices.created_at,'%Y-%m') ym, invoices.property_id pid, SUM(" . self::TOTAL . ") total, SUM(CASE WHEN invoices.status != ? THEN " . self::TOTAL . " ELSE 0 END) unpaid", [INVOICE_STATUS_PAID])
            ->groupBy('ym', 'pid')->get();

        $expenseRows = $this->expenses($ownerId, $from, $to, $propertyId)
            ->leftJoin('expense_types', 'expense_types.id', '=', 'expenses.expense_type_id')
            ->selectRaw("DATE_FORMAT(expenses.created_at,'%Y-%m') ym, expenses.property_id pid, COALESCE(expense_types.name, ?) type, SUM(expenses.total_amount) total", [__('Other')])
            ->groupBy('ym', 'pid', 'type')->get();

        // Month by month.
        $series = [];
        foreach ($months as $k) {
            $income = (float) $collectedRows->where('ym', $k)->sum('total');
            $cost = (float) $expenseRows->where('ym', $k)->sum('total');
            $billed = (float) $billedRows->where('ym', $k)->sum('total');
            $unpaid = (float) $billedRows->where('ym', $k)->sum('unpaid');
            $series[] = [
                'month' => $k,
                'label' => Carbon::createFromFormat('Y-m-d', $k . '-01')->format('M Y'),
                'short' => Carbon::createFromFormat('Y-m-d', $k . '-01')->format("M 'y"),
                'billed' => round($billed, 2),
                'unpaid' => round($unpaid, 2),
                'income' => round($income, 2),
                'expenses' => round($cost, 2),
                'net' => round($income - $cost, 2),
                'margin' => $income > 0 ? round(($income - $cost) / $income * 100, 1) : null,
            ];
        }

        // Per property.
        $properties = DB::table('properties')->where('owner_user_id', $ownerId)->whereNull('deleted_at')
            ->when($propertyId, fn ($q) => $q->where('id', $propertyId))
            ->orderBy('name')->pluck('name', 'id');
        $unitCounts = DB::table('property_units')->whereNull('deleted_at')->whereIn('property_id', $properties->keys())
            ->selectRaw('property_id, COUNT(*) n')->groupBy('property_id')->pluck('n', 'property_id');
        $occupied = DB::table('tenants')->where('owner_user_id', $ownerId)->where('status', TENANT_STATUS_ACTIVE)->whereNull('deleted_at')
            ->whereIn('property_id', $properties->keys())
            ->selectRaw('property_id, COUNT(DISTINCT unit_id) n')->groupBy('property_id')->pluck('n', 'property_id');

        $byProperty = [];
        $pids = $properties->keys()->merge($collectedRows->pluck('pid'))->merge($expenseRows->pluck('pid'))->unique();
        foreach ($pids as $pid) {
            $income = (float) $collectedRows->where('pid', $pid)->sum('total');
            $cost = (float) $expenseRows->where('pid', $pid)->sum('total');
            $billed = (float) $billedRows->where('pid', $pid)->sum('total');
            $unpaid = (float) $billedRows->where('pid', $pid)->sum('unpaid');
            if (!$income && !$cost && !$billed && !$properties->has($pid)) {
                continue;
            }
            $byProperty[] = [
                'id' => $pid,
                'name' => $pid ? ($properties[$pid] ?? __('Removed property')) : __('Not linked to a property'),
                'units' => (int) ($unitCounts[$pid] ?? 0),
                'occupied' => (int) ($occupied[$pid] ?? 0),
                'billed' => round($billed, 2),
                'unpaid' => round($unpaid, 2),
                'income' => round($income, 2),
                'expenses' => round($cost, 2),
                'net' => round($income - $cost, 2),
                'margin' => $income > 0 ? round(($income - $cost) / $income * 100, 1) : null,
            ];
        }
        usort($byProperty, fn ($a, $b) => $b['net'] <=> $a['net']);

        // Expenses by type.
        $expenseTotal = (float) $expenseRows->sum('total');
        $byType = $expenseRows->groupBy('type')->map(fn ($g, $name) => [
            'name' => $name,
            'total' => round((float) $g->sum('total'), 2),
            'share' => $expenseTotal > 0 ? round($g->sum('total') / $expenseTotal * 100, 1) : 0,
        ])->sortByDesc('total')->values()->all();

        // Totals and the same-length period before, for comparison.
        $income = round(array_sum(array_column($series, 'income')), 2);
        $expenses = round($expenseTotal, 2);
        $billed = round(array_sum(array_column($series, 'billed')), 2);
        $unpaid = round(array_sum(array_column($series, 'unpaid')), 2);
        $net = round($income - $expenses, 2);

        // Same dates one year earlier: rent is seasonal, so this is the fair comparison.
        $prevFrom = $from->copy()->subYear()->startOfDay();
        $prevTo = $to->copy()->subYear()->endOfDay();
        $prevIncome = (float) $this->collected($ownerId, $prevFrom, $prevTo, $propertyId)
            ->sum(DB::raw('COALESCE(orders.total, ' . self::TOTAL . ')'));
        $prevExpenses = (float) $this->expenses($ownerId, $prevFrom, $prevTo, $propertyId)->sum('expenses.total_amount');

        $withActivity = array_values(array_filter($series, fn ($r) => $r['income'] || $r['expenses']));
        $best = $withActivity ? collect($withActivity)->sortByDesc('net')->first() : null;
        $worst = $withActivity ? collect($withActivity)->sortBy('net')->first() : null;

        $totals = [
            'billed' => $billed,
            'unpaid' => $unpaid,
            'income' => $income,
            'expenses' => $expenses,
            'net' => $net,
            'margin' => $income > 0 ? round($net / $income * 100, 1) : null,
            'collection_rate' => $billed > 0 ? round(($billed - $unpaid) / $billed * 100, 1) : null,
            'avg_net' => count($series) ? round($net / count($series), 2) : 0,
            'months' => count($series),
            'loss_months' => count(array_filter($series, fn ($r) => $r['net'] < 0)),
            'best' => $best,
            'worst' => $worst,
            'prev' => [
                'from' => $prevFrom, 'to' => $prevTo,
                'income' => round($prevIncome, 2),
                'expenses' => round($prevExpenses, 2),
                'net' => round($prevIncome - $prevExpenses, 2),
            ],
        ];

        return [
            'from' => $from,
            'to' => $to,
            'property_id' => $propertyId,
            'property_name' => $propertyId ? ($properties[$propertyId] ?? null) : null,
            'series' => $series,
            'by_property' => $byProperty,
            'by_type' => $byType,
            'totals' => $totals,
            'insights' => $this->insights($totals, $byProperty, $byType),
        ];
    }

    /** Plain-language points a landlord can act on: [tone, icon, text]. */
    private function insights(array $t, array $props, array $types): array
    {
        $out = [];
        $add = function ($tone, $icon, $text) use (&$out) {
            $out[] = ['tone' => $tone, 'icon' => $icon, 'text' => $text];
        };
        if ($t['income'] <= 0 && $t['expenses'] <= 0) {
            $add('warning', 'solar:info-circle-linear', __('Nothing was collected or spent in this period.'));
            return $out;
        }

        if ($t['net'] >= 0) {
            $add('good', 'solar:wallet-money-linear', __('You kept :net of the :income collected (:margin% after expenses).', [
                'net' => cxMoney($t['net']), 'income' => cxMoney($t['income']), 'margin' => $t['margin'] ?? 0,
            ]));
        } else {
            $add('critical', 'solar:danger-triangle-linear', __('Expenses were :over more than the rent collected in this period.', ['over' => cxMoney(abs($t['net']))]));
        }

        $p = $t['prev'];
        if ($p['income'] > 0 || $p['expenses'] > 0) {
            $diff = $t['net'] - $p['net'];
            if (abs($diff) >= 0.01) {
                $add($diff > 0 ? 'good' : 'warning', $diff > 0 ? 'solar:graph-up-linear' : 'solar:graph-down-linear',
                    __('Net is :diff :dir than the same period last year (:prev).', [
                        'diff' => cxMoney(abs($diff)), 'dir' => $diff > 0 ? __('better') : __('worse'), 'prev' => cxMoney($p['net']),
                    ]));
            }
        }

        if ($t['unpaid'] > 0) {
            $add('warning', 'solar:bill-cross-linear', __(':unpaid of the rent billed in this period is still unpaid. Collecting it would lift net to :net.', [
                'unpaid' => cxMoney($t['unpaid']), 'net' => cxMoney($t['net'] + $t['unpaid']),
            ]));
        }

        $losing = array_values(array_filter($props, fn ($r) => $r['net'] < 0));
        if ($losing) {
            $names = implode(', ', array_map(fn ($r) => $r['name'], array_slice($losing, 0, 3)));
            $add('serious', 'solar:buildings-2-linear', trans_choice('{1} :names cost more than it brought in.|[2,*] :names cost more than they brought in.', count($losing), ['names' => $names]));
        }

        if ($types && $types[0]['share'] >= 40 && count($types) > 1) {
            $add('warning', 'solar:pie-chart-2-linear', __(':type is the biggest cost at :share% of all expenses (:amount).', [
                'type' => $types[0]['name'], 'share' => $types[0]['share'], 'amount' => cxMoney($types[0]['total']),
            ]));
        }

        if ($t['loss_months'] > 0) {
            $add('serious', 'solar:calendar-mark-linear', trans_choice('{1} One month ran at a loss.|[2,*] :n months ran at a loss.', $t['loss_months'], ['n' => $t['loss_months']]));
        }

        return $out;
    }

    private function invoices(int $ownerId, ?int $propertyId)
    {
        return DB::table('invoices')->where('invoices.owner_user_id', $ownerId)->whereNull('invoices.deleted_at')
            ->when($propertyId, fn ($q) => $q->where('invoices.property_id', $propertyId));
    }

    private function collected(int $ownerId, Carbon $from, Carbon $to, ?int $propertyId)
    {
        return $this->invoices($ownerId, $propertyId)->where('invoices.status', INVOICE_STATUS_PAID)
            ->leftJoin('orders', 'orders.id', '=', 'invoices.order_id')
            ->whereRaw('COALESCE(orders.created_at, invoices.created_at) BETWEEN ? AND ?', [$from, $to]);
    }

    private function expenses(int $ownerId, Carbon $from, Carbon $to, ?int $propertyId)
    {
        return DB::table('expenses')->where('expenses.owner_user_id', $ownerId)->whereNull('expenses.deleted_at')
            ->when($propertyId, fn ($q) => $q->where('expenses.property_id', $propertyId))
            ->whereBetween('expenses.created_at', [$from, $to]);
    }
}
