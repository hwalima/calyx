@extends('owner.layouts.app')

@section('content')
    @php
        $cxNum = fn ($v) => number_format((float) $v, fmod((float) $v, 1) ? 2 : 0, '.', ' ');
        $cxProperty = $properties->firstWhere('id', $propertyId);
        $cxNowYm = now()->format('Y-m');
    @endphp
    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">
                <div class="page-content-wrapper bg-white p-30 radius-20">
                    <div class="row">
                        <div class="col-12">
                            <div class="page-title-box d-sm-flex align-items-center justify-content-between border-bottom mb-20">
                                <div class="page-title-left">
                                    <h3 class="mb-sm-0">{{ __('Rent roll') }}</h3>
                                </div>
                                <div class="page-title-right">
                                    <ol class="breadcrumb mb-0">
                                        <li class="breadcrumb-item"><a href="{{ route('owner.dashboard') }}">{{ __('Dashboard') }}</a></li>
                                        <li class="breadcrumb-item"><a href="{{ route('owner.invoice.index') }}">{{ __('Billing Center') }}</a></li>
                                        <li class="breadcrumb-item active" aria-current="page">{{ __('Rent roll') }}</li>
                                    </ol>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="cx-rr" id="cxRentRoll"
                        data-cell-url="{{ route('owner.rent-roll.cell') }}"
                        data-save-url="{{ route('owner.rent-roll.save') }}"
                        data-year="{{ $year }}">
                        <div class="cx-rr__bar">
                            <form method="get" class="cx-rr__filter">
                                <label class="visually-hidden" for="cxRrProperty">{{ __('Property') }}</label>
                                <select class="form-select" id="cxRrProperty" name="property" onchange="this.form.year.value='';this.form.submit()">
                                    @foreach ($properties as $p)
                                        <option value="{{ $p->id }}" @selected($propertyId === $p->id)>{{ $p->name }}</option>
                                    @endforeach
                                </select>
                                <label class="visually-hidden" for="cxRrYear">{{ __('Year') }}</label>
                                <select class="form-select" id="cxRrYear" name="year" onchange="this.form.submit()">
                                    @foreach ($years as $y)
                                        <option value="{{ $y }}" @selected($year === $y)>{{ $y }}</option>
                                    @endforeach
                                </select>
                            </form>
                            <p class="cx-rr__hint"><span class="iconify" data-icon="solar:pen-new-square-linear"></span>{{ __('Click a month to correct what was charged or paid. Balances, arrears and statements update straight away.') }}</p>
                        </div>

                        @if (!$grid)
                            <div class="cx-rr__empty">{{ __('Add a property first.') }}</div>
                        @else
                            <section class="cx-prop-stats" aria-label="{{ __('Key figures') }}">
                                <div class="cx-stat">
                                    <span class="cx-stat__label">{{ __('Brought forward') }}</span>
                                    <span class="cx-stat__value">{{ cxMoney($grid['totals']['bf']) }}</span>
                                    <span class="cx-stat__note">{{ __('Owing from before :year', ['year' => $year]) }}</span>
                                </div>
                                <div class="cx-stat">
                                    <span class="cx-stat__label">{{ __('Charged in :year', ['year' => $year]) }}</span>
                                    <span class="cx-stat__value">{{ cxMoney($grid['totals']['charged']) }}</span>
                                </div>
                                <div class="cx-stat">
                                    <span class="cx-stat__label">{{ __('Paid') }}</span>
                                    <span class="cx-stat__value">{{ cxMoney($grid['totals']['paid']) }}</span>
                                </div>
                                <div class="cx-stat">
                                    <span class="cx-stat__label">{{ __('Balance owing') }}</span>
                                    <span class="cx-stat__value {{ $grid['totals']['balance'] > 0 ? 'cx-text-critical' : '' }}">{{ cxMoney($grid['totals']['balance']) }}</span>
                                    <span class="cx-stat__note">{{ __('At the end of :year', ['year' => $year]) }}</span>
                                </div>
                            </section>

                            <ul class="cx-rr__legend" aria-label="{{ __('Key') }}">
                                <li><i class="is-paid"></i>{{ __('Paid') }}</li>
                                <li><i class="is-part"></i>{{ __('Part paid (paid of charged)') }}</li>
                                <li><i class="is-unpaid"></i>{{ __('Not paid (amount charged)') }}</li>
                                <li><i class="is-none"></i>{{ __('No charge') }}</li>
                            </ul>

                            @if (empty($grid['rows']))
                                <div class="cx-rr__empty">{{ __('No tenants or invoices for :property in :year.', ['property' => $cxProperty?->name, 'year' => $year]) }}</div>
                            @else
                                <div class="cx-rr__scroll" tabindex="0" aria-label="{{ __('Rent roll table') }}">
                                    <table class="cx-rr__table">
                                        <caption class="visually-hidden">{{ __('Rent charged and paid per tenant for :property, :year', ['property' => $cxProperty?->name, 'year' => $year]) }}</caption>
                                        <thead>
                                            <tr>
                                                <th scope="col" class="cx-rr__who">{{ __('Unit · Tenant') }}</th>
                                                <th scope="col" class="cx-rr__num">{{ __('B/F') }}</th>
                                                @foreach ($grid['months'] as $m => $month)
                                                    <th scope="col" class="cx-rr__num {{ sprintf('%d-%02d', $year, $m) === $cxNowYm ? 'is-now' : '' }}">{{ $month['label'] }}</th>
                                                @endforeach
                                                <th scope="col" class="cx-rr__num cx-rr__tot">{{ __('Charged') }}</th>
                                                <th scope="col" class="cx-rr__num cx-rr__tot">{{ __('Paid') }}</th>
                                                <th scope="col" class="cx-rr__num cx-rr__tot">{{ __('Balance') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($grid['rows'] as $row)
                                                <tr class="{{ $row['active'] ? '' : 'is-former' }}">
                                                    <th scope="row" class="cx-rr__who">
                                                        <span class="cx-rr__unit">{{ $row['unit'] }}</span>
                                                        <span class="cx-rr__name">{{ $row['name'] }}@unless ($row['active'])<small>{{ __('moved out') }}</small>@endunless</span>
                                                        <a class="cx-rr__stmt" href="{{ route('owner.tenant.statement', $row['tenant_id']) }}" target="_blank" rel="noopener">{{ __('Statement') }}</a>
                                                    </th>
                                                    <td class="cx-rr__num cx-rr__bf {{ $row['bf'] > 0 ? 'is-owing' : '' }}">{{ $row['bf'] ? $cxNum($row['bf']) : '—' }}</td>
                                                    @foreach ($row['cells'] as $m => $c)
                                                        @php
                                                            $label = $grid['months'][$m]['label'] . ' ' . $year . ': ' . match ($c['state']) {
                                                                'paid' => __('paid :amount', ['amount' => cxMoney($c['paid'])]),
                                                                'part' => __('paid :paid of :charged', ['paid' => cxMoney($c['paid']), 'charged' => cxMoney($c['charged'])]),
                                                                'unpaid' => __('not paid, :amount charged', ['amount' => cxMoney($c['charged'])]),
                                                                default => __('no charge'),
                                                            };
                                                        @endphp
                                                        <td class="cx-rr__num">
                                                            @if ($c['future'] && $c['state'] === 'none')
                                                                <span class="cx-rr__cell is-future" aria-hidden="true"></span>
                                                            @else
                                                                <button type="button" class="cx-rr__cell is-{{ $c['state'] }}" data-cell data-tenant="{{ $row['tenant_id'] }}" data-month="{{ $m }}"
                                                                    data-who="{{ $row['unit'] }} · {{ $row['name'] }}" data-rent="{{ $row['rent'] }}" aria-label="{{ $row['name'] }}, {{ $label }}. {{ __('Edit') }}">
                                                                    @switch($c['state'])
                                                                        @case('paid') {{ $cxNum($c['paid']) }} @break
                                                                        @case('part') {{ $cxNum($c['paid']) }}<small>{{ __('of') }} {{ $cxNum($c['charged']) }}</small> @break
                                                                        @case('unpaid') {{ $cxNum($c['charged']) }} @break
                                                                        @default <span class="cx-rr__plus" aria-hidden="true">+</span>
                                                                    @endswitch
                                                                    @if ($c['count'] > 1)<span class="cx-rr__multi" title="{{ __(':n charges', ['n' => $c['count']]) }}">{{ $c['count'] }}</span>@endif
                                                                </button>
                                                            @endif
                                                        </td>
                                                    @endforeach
                                                    <td class="cx-rr__num cx-rr__tot">{{ $cxNum($row['charged']) }}</td>
                                                    <td class="cx-rr__num cx-rr__tot">{{ $cxNum($row['paid']) }}</td>
                                                    <td class="cx-rr__num cx-rr__tot cx-rr__bal {{ $row['balance'] > 0 ? 'is-owing' : ($row['balance'] < 0 ? 'is-credit' : '') }}">{{ $cxNum($row['balance']) }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                        <tfoot>
                                            <tr>
                                                <th scope="row" class="cx-rr__who">{{ __('Paid in month') }}</th>
                                                <td class="cx-rr__num">{{ $cxNum($grid['totals']['bf']) }}</td>
                                                @foreach ($grid['months'] as $month)
                                                    <td class="cx-rr__num">{{ $month['paid'] ? $cxNum($month['paid']) : '—' }}</td>
                                                @endforeach
                                                <td class="cx-rr__num cx-rr__tot">{{ $cxNum($grid['totals']['charged']) }}</td>
                                                <td class="cx-rr__num cx-rr__tot">{{ $cxNum($grid['totals']['paid']) }}</td>
                                                <td class="cx-rr__num cx-rr__tot">{{ $cxNum($grid['totals']['balance']) }}</td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                                <p class="cx-rr__foot">{{ __('Amounts in :cur. B/F is what was still owing from invoices before :year. A month counts what was charged in that month and how much of it has been paid.', ['cur' => getCurrencySymbol(), 'year' => $year]) }}</p>
                            @endif
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Month editor --}}
    <div class="modal fade cx-rr-modal" id="cxRrEdit" tabindex="-1" aria-labelledby="cxRrEditTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h4 class="modal-title" id="cxRrEditTitle">{{ __('Edit month') }}</h4>
                        <p class="cx-rr-modal__who" data-who></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"><span class="iconify" data-icon="solar:close-circle-linear"></span></button>
                </div>
                <div class="modal-body">
                    <div class="cx-rr-modal__loading" data-loading>{{ __('Loading…') }}</div>
                    <div data-lines class="cx-rr-lines"></div>
                    <button type="button" class="cx-rr-add" data-add-line><span class="iconify" data-icon="solar:add-circle-linear"></span>{{ __('Add a charge for this month') }}</button>
                    <label class="cx-rr-note">
                        <span>{{ __('Reason for the change') }} <small>{{ __('(optional, kept in the history)') }}</small></span>
                        <input type="text" class="form-control" data-note maxlength="250" placeholder="{{ __('e.g. Import had R4 500, bank statement shows R5 000') }}">
                    </label>
                    <p class="cx-rr-error" data-error role="alert" hidden></p>
                    <details class="cx-rr-history" data-history-wrap hidden>
                        <summary>{{ __('Earlier changes to this month') }}</summary>
                        <ul data-history></ul>
                    </details>
                </div>
                <div class="modal-footer">
                    <button type="button" class="theme-btn-outline" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="button" class="theme-btn" data-save>{{ __('Save changes') }}</button>
                </div>
            </div>
        </div>
    </div>

    <template id="cxRrLine">
        <div class="cx-rr-line">
            <div class="cx-rr-line__head">
                <div class="cx-rr-line__title">
                    <strong data-type></strong>
                    <select class="form-select form-select-sm" data-type-select aria-label="{{ __('Charge type') }}" hidden>
                        @foreach ($types as $type)
                            <option value="{{ $type->id }}">{{ $type->name }}</option>
                        @endforeach
                    </select>
                    <span data-desc></span>
                </div>
                <div class="cx-rr-line__tools">
                    <a data-print target="_blank" rel="noopener" hidden>{{ __('Invoice') }}</a>
                    <button type="button" class="cx-rr-line__remove" data-remove>{{ __('Remove') }}</button>
                </div>
            </div>
            <p class="cx-rr-line__locked" data-locked hidden></p>
            <div class="cx-rr-line__grid" data-fields>
                <label><span>{{ __('Charged') }}</span><input type="number" class="form-control" data-charge min="0" step="0.01" inputmode="decimal"></label>
                <label><span>{{ __('Paid') }}</span><input type="number" class="form-control" data-paid min="0" step="0.01" inputmode="decimal"></label>
                <label data-paid-extra><span>{{ __('Paid on') }}</span><input type="date" class="form-control" data-paid-at max="{{ now()->toDateString() }}"></label>
                <label data-paid-extra><span>{{ __('Method') }}</span>
                    <select class="form-select" data-gateway>
                        @foreach ($gateways as $g)
                            <option value="{{ $g->id }}">{{ $g->slug === 'cash' ? __('Cash') : __('Bank / EFT') }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="cx-rr-line__quick" data-quick>
                <button type="button" data-full>{{ __('Paid in full') }}</button>
                <button type="button" data-none>{{ __('Not paid') }}</button>
                <span class="cx-rr-line__state" data-state></span>
            </div>
            <p class="cx-rr-line__removed" data-removed-note hidden>{{ __('This charge and its payment will be removed when you save.') }} <button type="button" data-undo>{{ __('Undo') }}</button></p>
        </div>
    </template>
@endsection

@push('style')
    <link rel="stylesheet" href="{{ asset('assets/css/calyx-rent-roll.css') }}?v={{ filemtime(public_path('assets/css/calyx-rent-roll.css')) }}">
@endpush

@push('script')
<script>
window.cxRentRollText = {
    failed: @json(__('Something went wrong. Please try again.')),
    newCharge: @json(__('New charge')),
    owing: @json(__(':amount still owing')),
    settled: @json(__('Paid in full')),
    unpaid: @json(__('Not paid')),
    lateFee: @json(__('includes :amount late fee')),
    confirmLeave: @json(__('Discard your changes?')),
    noCharge: @json(__('Nothing charged this month. Add a charge below if there should be one.'))
};
</script>
<script src="{{ asset('assets/js/custom/rent-roll.js') }}?v={{ filemtime(public_path('assets/js/custom/rent-roll.js')) }}"></script>
@endpush
