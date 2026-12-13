@extends('common.documents.layout')

@php
    $r = $report;
    $t = $r['totals'];
    $p = $t['prev'];
    $pct = fn ($v) => $v === null ? '—' : $v . '%';
@endphp

@section('title', __('Profit & Loss'))
@section('heading', __('Profit & Loss'))

@section('meta')
    <dl class="doc-meta">
        <div><dt>{{ __('Period') }}</dt><dd>{{ $r['from']->format('d M Y') }} – {{ $r['to']->format('d M Y') }}</dd></div>
        <div><dt>{{ __('Properties') }}</dt><dd>{{ $r['property_name'] ?: __('All properties') }}</dd></div>
    </dl>
@endsection

@section('toolbar')
    <a class="doc-tb-btn" href="{{ route('owner.reports.loss-profit.excel', $query) }}">
        <span class="iconify" data-icon="solar:file-download-linear"></span>{{ __('Excel') }}
    </a>
@endsection

@section('body')
    <section class="doc-figures" aria-label="{{ __('Summary') }}">
        <div><span>{{ __('Rent received') }}</span><strong>{{ cxMoney($t['income']) }}</strong></div>
        <div><span>{{ __('Expenses') }}</span><strong>{{ cxMoney($t['expenses']) }}</strong></div>
        <div class="doc-figures__due {{ $t['net'] < 0 ? 'is-loss' : 'is-owing' }}">
            <span>{{ $t['net'] < 0 ? __('Net loss') : __('Net profit') }}</span><strong>{{ cxMoney($t['net']) }}</strong>
        </div>
        <div><span>{{ __('Profit margin') }}</span><strong>{{ $pct($t['margin']) }}</strong></div>
    </section>

    <div class="doc-split">
        <section>
            <h2 class="doc-h2">{{ __('Compared with last year') }}</h2>
            <table class="doc-table">
                <thead><tr><th></th><th class="num">{{ __('This period') }}</th><th class="num">{{ __('Same period last year') }}</th></tr></thead>
                <tbody>
                    <tr><td>{{ __('Rent received') }}</td><td class="num">{{ cxMoney($t['income']) }}</td><td class="num">{{ cxMoney($p['income']) }}</td></tr>
                    <tr><td>{{ __('Expenses') }}</td><td class="num">{{ cxMoney($t['expenses']) }}</td><td class="num">{{ cxMoney($p['expenses']) }}</td></tr>
                </tbody>
                <tfoot><tr><th>{{ __('Net') }}</th><th class="num">{{ cxMoney($t['net']) }}</th><th class="num">{{ cxMoney($p['net']) }}</th></tr></tfoot>
            </table>
        </section>
        <section>
            <h2 class="doc-h2">{{ __('Rent collection') }}</h2>
            <table class="doc-table">
                <tbody>
                    <tr><td>{{ __('Rent billed') }}</td><td class="num">{{ cxMoney($t['billed']) }}</td></tr>
                    <tr><td>{{ __('Still unpaid from that') }}</td><td class="num">{{ cxMoney($t['unpaid']) }}</td></tr>
                    <tr><td>{{ __('Collection rate') }}</td><td class="num">{{ $pct($t['collection_rate']) }}</td></tr>
                    <tr><td>{{ __('Average net per month') }}</td><td class="num">{{ cxMoney($t['avg_net']) }}</td></tr>
                </tbody>
            </table>
        </section>
    </div>

    @if ($r['insights'])
        <h2 class="doc-h2">{{ __('Notes') }}</h2>
        <ul class="doc-notes">
            @foreach ($r['insights'] as $in)
                <li class="is-{{ $in['tone'] }}">{{ $in['text'] }}</li>
            @endforeach
        </ul>
    @endif

    <h2 class="doc-h2">{{ __('Monthly statement') }}</h2>
    <table class="doc-table">
        <thead>
            <tr>
                <th>{{ __('Month') }}</th><th class="num">{{ __('Billed') }}</th><th class="num">{{ __('Unpaid') }}</th>
                <th class="num">{{ __('Received') }}</th><th class="num">{{ __('Expenses') }}</th><th class="num">{{ __('Net') }}</th><th class="num">{{ __('Margin') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($r['series'] as $row)
                <tr>
                    <td class="nowrap">{{ $row['label'] }}</td>
                    <td class="num">{{ cxMoney($row['billed']) }}</td>
                    <td class="num">{{ cxMoney($row['unpaid']) }}</td>
                    <td class="num">{{ cxMoney($row['income']) }}</td>
                    <td class="num">{{ cxMoney($row['expenses']) }}</td>
                    <td class="num {{ $row['net'] < 0 ? 'doc-loss' : '' }}"><strong>{{ cxMoney($row['net']) }}</strong></td>
                    <td class="num">{{ $pct($row['margin']) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <th>{{ __('Total') }}</th><th class="num">{{ cxMoney($t['billed']) }}</th><th class="num">{{ cxMoney($t['unpaid']) }}</th>
                <th class="num">{{ cxMoney($t['income']) }}</th><th class="num">{{ cxMoney($t['expenses']) }}</th>
                <th class="num {{ $t['net'] < 0 ? 'doc-loss' : '' }}">{{ cxMoney($t['net']) }}</th><th class="num">{{ $pct($t['margin']) }}</th>
            </tr>
        </tfoot>
    </table>

    @if ($r['by_property'])
        <h2 class="doc-h2 doc-break">{{ __('By property') }}</h2>
        <table class="doc-table">
            <thead>
                <tr>
                    <th>{{ __('Property') }}</th><th class="num">{{ __('Units let') }}</th><th class="num">{{ __('Received') }}</th>
                    <th class="num">{{ __('Expenses') }}</th><th class="num">{{ __('Net') }}</th><th class="num">{{ __('Unpaid') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($r['by_property'] as $row)
                    <tr>
                        <td>{{ $row['name'] }}</td>
                        <td class="num">{{ $row['units'] ? $row['occupied'] . ' / ' . $row['units'] : '—' }}</td>
                        <td class="num">{{ cxMoney($row['income']) }}</td>
                        <td class="num">{{ cxMoney($row['expenses']) }}</td>
                        <td class="num {{ $row['net'] < 0 ? 'doc-loss' : '' }}"><strong>{{ cxMoney($row['net']) }}</strong></td>
                        <td class="num">{{ cxMoney($row['unpaid']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($r['by_type'])
        <h2 class="doc-h2">{{ __('Expenses by type') }}</h2>
        <table class="doc-table">
            <thead><tr><th>{{ __('Type') }}</th><th class="num">{{ __('Amount') }}</th><th class="num">{{ __('Share') }}</th></tr></thead>
            <tbody>
                @foreach ($r['by_type'] as $row)
                    <tr><td>{{ $row['name'] }}</td><td class="num">{{ cxMoney($row['total']) }}</td><td class="num">{{ $row['share'] }}%</td></tr>
                @endforeach
            </tbody>
            <tfoot><tr><th>{{ __('Total') }}</th><th class="num">{{ cxMoney($t['expenses']) }}</th><th></th></tr></tfoot>
        </table>
    @endif

    <p class="doc-fine">{{ __('Income is rent actually received in the period (cash basis). Expenses are the costs recorded under Expenses. Rent billed but not yet paid is not counted as income.') }}</p>
@endsection
