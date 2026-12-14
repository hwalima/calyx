@extends('common.documents.layout')

@php
    use App\Services\ChatService;
    use App\Services\TicketService;
@endphp

@section('title', __('Maintenance'))
@section('heading', __('Maintenance'))

@section('meta')
    <dl class="doc-meta">
        <div><dt>{{ __('Showing') }}</dt><dd>{{ $scope }}</dd></div>
        <div><dt>{{ __('Requests') }}</dt><dd>{{ $totals['count'] }}</dd></div>
    </dl>
@endsection

@section('toolbar')
    <a class="doc-tb-btn" href="{{ $excelUrl }}">
        <span class="iconify" data-icon="solar:file-download-linear"></span>{{ __('Excel') }}
    </a>
@endsection

@section('body')
    {{-- A wide list reads better across the page --}}
    <style>
        @page { size: A4 landscape; margin: 12mm 10mm; }
        .doc-body--report .doc-sheet { max-width: 1120px; }
        .mt-table td, .mt-table th { padding: 8px 7px; font-size: 12.5px; }
        .mt-table td small { font-size: 11.5px; }
        .mt-status { display: inline-block; padding: 1px 8px; border-radius: 99px; font-size: 11.5px; font-weight: 700; white-space: nowrap; background: #eeedf6; color: #3d3a66; }
        .mt-status.is-done { background: #e3f4ea; color: #1d7a45; }
        .mt-status.is-closed { background: #f0f0f2; color: #6b6a78; }
        .mt-status.is-progress { background: #fff3dc; color: #9a5b00; }
        .mt-urgent { color: #b42318; font-weight: 700; }
        @media print { .mt-status { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>

    <section class="doc-figures" aria-label="{{ __('Summary') }}">
        <div><span>{{ __('Requests') }}</span><strong>{{ $totals['count'] }}</strong></div>
        <div><span>{{ __('Still open') }}</span><strong>{{ $totals['open'] }}</strong></div>
        <div><span>{{ __('Completed') }}</span><strong>{{ $totals['done'] }}</strong></div>
        <div class="doc-figures__due is-owing"><span>{{ __('Cost recorded') }}</span><strong>{{ cxMoney($totals['cost']) }}</strong></div>
    </section>

    @if ($limited)
        <p class="doc-note">{{ __('Only the first :n requests are included. Narrow the filters to export the rest.', ['n' => number_format(TicketService::EXPORT_LIMIT)]) }}</p>
    @endif

    @if ($rows->isEmpty())
        <p>{{ __('No maintenance requests match these filters.') }}</p>
    @else
        <table class="doc-table mt-table">
            <thead>
                <tr>
                    <th>{{ __('No.') }}</th>
                    <th>{{ __('Raised') }}</th>
                    <th>{{ __('Request') }}</th>
                    <th>{{ __('Where') }}</th>
                    <th>{{ __('Tenant / raised by') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Done') }}</th>
                    <th class="num">{{ __('Cost') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $r)
                    @php
                        $status = (int) $r->status;
                        $tone = match ($status) {
                            TICKET_STATUS_RESOLVED => 'is-done',
                            TICKET_STATUS_CLOSE => 'is-closed',
                            TICKET_STATUS_INPROGRESS => 'is-progress',
                            default => '',
                        };
                    @endphp
                    <tr>
                        <td class="nowrap">{{ $r->number() }}</td>
                        <td class="nowrap">{{ ChatService::local($r->created_at)->format('d M Y') }}</td>
                        <td>
                            <strong>{{ $r->title }}</strong>
                            <small>{{ $r->topic?->name ?? __('General') }}@if ($r->priority >= \App\Models\Ticket::PRIORITY_HIGH) · <span class="mt-urgent">{{ $r->priorityLabel() }}</span>@endif</small>
                        </td>
                        <td>{{ $r->property?->name ?? '—' }}@if ($r->unit)<small>{{ $r->unit->unit_name }}</small>@endif</td>
                        <td>
                            {{ $r->user?->name ?? __('No tenant') }}
                            @if ($r->creator && (int) $r->created_by !== (int) $r->user_id)<small>{{ __('by :name', ['name' => $r->creator->name]) }}</small>@endif
                        </td>
                        <td><span class="mt-status {{ $tone }}">{{ $r->statusLabel() }}</span></td>
                        <td class="nowrap">{{ $r->resolved_at ? ChatService::local($r->resolved_at)->format('d M Y') : '—' }}</td>
                        <td class="num">{{ $r->cost !== null ? cxMoney($r->cost) : '—' }}@if ($r->cost_note)<small>{{ \Illuminate\Support\Str::limit($r->cost_note, 40) }}</small>@endif</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="7">{{ __('Total cost recorded (:n of :total requests have a cost)', ['n' => $totals['priced'], 'total' => $totals['count']]) }}</th>
                    <th class="num">{{ cxMoney($totals['cost']) }}</th>
                </tr>
            </tfoot>
        </table>
    @endif
@endsection
