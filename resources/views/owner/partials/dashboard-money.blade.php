{{-- Owner dashboard: money overview, charts and insights. Data: $dash, $quickInsights, $aiReport. --}}
@php($k = $dash['kpis'])
<section class="cx-dash" id="cxDash" aria-label="{{ __('Money overview') }}">
    <div class="cx-dash-filters">
        <div class="cx-seg" role="group" aria-label="{{ __('Period') }}" id="cxDashPeriod">
            @foreach ([3 => __('3M'), 6 => __('6M'), 12 => __('12M'), 24 => __('24M')] as $m => $label)
                <button type="button" data-months="{{ $m }}" class="{{ $m === 12 ? 'is-on' : '' }}" aria-pressed="{{ $m === 12 ? 'true' : 'false' }}"
                    title="{{ __('Last :n months', ['n' => $m]) }}">{{ $label }}</button>
            @endforeach
        </div>
        <label class="cx-select">
            <span class="visually-hidden">{{ __('Property') }}</span>
            <span class="iconify" data-icon="solar:buildings-2-linear"></span>
            <select id="cxDashProperty">
                <option value="">{{ __('All properties') }}</option>
                @foreach ($propertyOptions as $pid => $pname)
                    <option value="{{ $pid }}">{{ $pname }}</option>
                @endforeach
            </select>
        </label>
        <span class="cx-dash-filters__status" id="cxDashStatus" aria-live="polite"></span>
    </div>

    <div class="cx-kpis" id="cxKpis">
        <div class="cx-kpi">
            <span class="cx-kpi__label">{{ __('Collected this month') }}</span>
            <strong class="cx-kpi__value" data-kpi="collected_this_month">{{ cxMoney($k['collected_this_month']) }}</strong>
            <span class="cx-kpi__note" data-kpi-note="delta"></span>
        </div>
        <div class="cx-kpi">
            <span class="cx-kpi__label">{{ __('Collection rate') }}</span>
            <strong class="cx-kpi__value" data-kpi="collection_rate">{{ $k['collection_rate'] !== null ? $k['collection_rate'] . '%' : '—' }}</strong>
            <span class="cx-kpi__bar"><span data-kpi-bar="collection_rate" style="width: {{ $k['collection_rate'] ?? 0 }}%"></span></span>
        </div>
        <a class="cx-kpi cx-kpi--link" href="#cxDebtors">
            <span class="cx-kpi__label">{{ __('Overdue now') }}</span>
            <strong class="cx-kpi__value" data-kpi="arrears">{{ cxMoney($k['arrears']) }}</strong>
            <span class="cx-kpi__note" data-kpi-note="arrears_tenants">{{ $k['arrears_tenants'] }} {{ __('tenants') }}</span>
        </a>
        <div class="cx-kpi">
            <span class="cx-kpi__label">{{ __('Occupancy') }}</span>
            <strong class="cx-kpi__value" data-kpi="occupancy">{{ $k['occupancy'] }}%</strong>
            <span class="cx-kpi__note" data-kpi-note="occupied">{{ $k['occupied'] }}/{{ $k['units'] }} {{ __('units let') }}</span>
        </div>
        <div class="cx-kpi">
            <span class="cx-kpi__label">{{ __('Net income') }} <small data-kpi-note="period">({{ $dash['months'] }}M)</small></span>
            <strong class="cx-kpi__value" data-kpi="net_period">{{ cxMoney($k['net_period']) }}</strong>
            <span class="cx-kpi__note">{{ __('Collected minus expenses') }}</span>
        </div>
    </div>

    <div class="cx-dash-grid">
        <section class="cx-panel cx-dash-wide">
            <div class="cx-panel__head">
                <div>
                    <h3 class="cx-panel__title">{{ __('Rent billed and how much came in') }}</h3>
                    <p class="cx-panel__sub">{{ __('Each bar is one month of invoices. The top part is what is still unpaid.') }}</p>
                </div>
                <button type="button" class="cx-link cx-link--btn" data-table-toggle="billedTable">{{ __('Show as table') }}</button>
            </div>
            <div id="chartBilled" class="cx-chart" role="img" aria-label="{{ __('Monthly rent billed, split into paid and still unpaid') }}"></div>
            <div class="cx-table-wrap" id="billedTable" hidden></div>
        </section>

        <section class="cx-panel">
            <div class="cx-panel__head">
                <div>
                    <h3 class="cx-panel__title">{{ __('Money in and money out') }}</h3>
                    <p class="cx-panel__sub">{{ __('Payments received against expenses, by month.') }}</p>
                </div>
            </div>
            <div id="chartCash" class="cx-chart" role="img" aria-label="{{ __('Payments received and expenses by month') }}"></div>
        </section>

        <section class="cx-panel">
            <div class="cx-panel__head">
                <div>
                    <h3 class="cx-panel__title">{{ __('Overdue by property') }}</h3>
                    <p class="cx-panel__sub">{{ __('Click a bar to open the property.') }}</p>
                </div>
            </div>
            <div id="chartArrears" class="cx-chart" role="img" aria-label="{{ __('Overdue rent by property') }}"></div>
        </section>

        <section class="cx-panel">
            <div class="cx-panel__head">
                <div>
                    <h3 class="cx-panel__title">{{ __('How old is the overdue rent?') }}</h3>
                    <p class="cx-panel__sub">{{ __('Older debt is harder to recover.') }}</p>
                </div>
            </div>
            <div id="chartAgeing" class="cx-chart" role="img" aria-label="{{ __('Overdue rent grouped by days late') }}"></div>
        </section>

        <section class="cx-panel">
            <div class="cx-panel__head">
                <div>
                    <h3 class="cx-panel__title">{{ __('Where the money goes') }}</h3>
                    <p class="cx-panel__sub">{{ __('Expenses by type for the period.') }}</p>
                </div>
                <a class="cx-link" href="{{ route('owner.expense.index') }}">{{ __('Expenses') }}<span class="iconify" data-icon="solar:arrow-right-linear"></span></a>
            </div>
            <div id="chartExpenses" class="cx-chart" role="img" aria-label="{{ __('Expenses by type') }}"></div>
        </section>

        <section class="cx-panel cx-dash-wide" id="cxDebtors">
            <div class="cx-panel__head">
                <div>
                    <h3 class="cx-panel__title">{{ __('Who is behind') }}</h3>
                    <p class="cx-panel__sub">{{ __('Tenants with overdue invoices, largest first.') }}</p>
                </div>
                <a class="cx-link" href="{{ route('owner.invoice.pending') }}">{{ __('Unpaid invoices') }}<span class="iconify" data-icon="solar:arrow-right-linear"></span></a>
            </div>
            <div class="cx-table-wrap">
                <table class="cx-table">
                    <thead><tr>
                        <th>{{ __('Tenant') }}</th><th>{{ __('Where') }}</th><th class="text-end">{{ __('Overdue') }}</th>
                        <th>{{ __('Months') }}</th><th>{{ __('Oldest') }}</th><th class="text-end"><span class="visually-hidden">{{ __('Actions') }}</span></th>
                    </tr></thead>
                    <tbody id="cxDebtorRows"></tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- Insights --}}
    <section class="cx-panel cx-insights" aria-labelledby="cxInsightsTitle">
        <div class="cx-panel__head">
            <h3 class="cx-panel__title" id="cxInsightsTitle"><span class="iconify" data-icon="solar:stars-linear"></span>{{ __('Insights') }}</h3>
            <a class="cx-link" href="{{ route('owner.ai.index') }}">{{ __('Ask Tilly') }}<span class="iconify" data-icon="solar:arrow-right-linear"></span></a>
        </div>
        <div class="cx-insights__grid">
            <div>
                <h4 class="cx-insights__h">{{ __('At a glance') }}</h4>
                <ul class="cx-insight-list" id="cxQuickInsights">
                    @foreach ($quickInsights as $qi)
                        <li class="cx-insight cx-insight--{{ $qi['tone'] }}">
                            <span class="iconify" data-icon="{{ $qi['icon'] }}"></span>
                            <span>{{ $qi['text'] }}@if (!empty($qi['link'])) <a class="cx-link" href="{{ $qi['link'] }}">{{ $qi['link_text'] }}</a>@endif</span>
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="cx-insights__ai">
                <div class="cx-insights__ai-head">
                    <h4 class="cx-insights__h">{{ __('AI review') }}</h4>
                    @if ($aiReady)
                        <button type="button" class="cx-btn cx-btn--ghost cx-btn--sm" id="cxAiRun" data-refresh="{{ $aiReport ? 1 : 0 }}">
                            <span class="iconify" data-icon="solar:magic-stick-3-linear"></span><span>{{ $aiReport ? __('Refresh') : __('Generate') }}</span>
                        </button>
                    @endif
                </div>
                <div class="cx-ai-report" id="cxAiReport" aria-live="polite">
                    @if ($aiReport)
                        <p class="cx-muted small mb-2">{{ __('Generated :d', ['d' => $aiReport['generated_human'] ?? '']) }}</p>
                        <div class="cx-ai-report__body">{!! $aiReport['html'] !!}</div>
                    @elseif ($aiReady)
                        <p class="cx-muted">{{ __('Get a written review of your rent, arrears and costs, with suggested next steps.') }}</p>
                    @else
                        <p class="cx-muted">{{ __('AI is not set up yet. An admin can add a key in Settings > AI.') }}</p>
                    @endif
                </div>
            </div>
        </div>
    </section>
</section>
