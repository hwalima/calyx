{{-- Change against the same period last year. Needs $c (null or [pct, good]) and $before. --}}
<span class="cx-kpi__note">
    @if ($c)
        <span class="cx-pl-change {{ $c['good'] ? 'is-good' : 'is-bad' }}">
            <span class="iconify" data-icon="{{ $c['pct'] >= 0 ? 'solar:arrow-right-up-linear' : 'solar:arrow-right-down-linear' }}"></span>{{ abs($c['pct']) }}%
        </span>
        {{ __('vs :amount last year', ['amount' => cxMoney($before)]) }}
    @else
        {{ __('Nothing to compare with last year') }}
    @endif
</span>
