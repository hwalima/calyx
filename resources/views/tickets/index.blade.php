@extends($area . '.layouts.app')
@push('style')
    <link rel="stylesheet" href="{{ asset('assets/css/calyx-tickets.css') }}?v={{ filemtime(public_path('assets/css/calyx-tickets.css')) }}">
@endpush
@php
    use App\Services\ChatService;
    use App\Services\TicketService;
    $hasFilters = $search !== '' || request()->filled('property_id') || request()->filled('priority');
@endphp
@section('content')
<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">
            <div class="cx-tk" id="cxTickets">
                <header class="cx-tk__head">
                    <div>
                        <h1>{{ $pageTitle }}</h1>
                        <p>{{ $landlord ? __('Questions and problems raised by your tenants.') : __('Ask your landlord a question or report a problem.') }}</p>
                    </div>
                    @if (!$landlord)
                        <button type="button" class="cx-btn cx-btn--primary" data-bs-toggle="modal" data-bs-target="#cxTkNew">
                            <span class="iconify" data-icon="solar:add-circle-bold"></span>{{ __('New ticket') }}
                        </button>
                    @endif
                </header>

                <nav class="cx-tk__tabs" aria-label="{{ __('Filter tickets') }}">
                    @foreach ($filters as $key => $label)
                        <a href="{{ request()->fullUrlWithQuery(['filter' => $key, 'page' => null]) }}"
                            class="cx-tk__tab{{ $filter === $key ? ' is-on' : '' }}{{ $key === 'waiting' && $counts[$key] ? ' is-alert' : '' }}"
                            @if ($filter === $key) aria-current="page" @endif>
                            {{ $label }}<span>{{ $counts[$key] }}</span>
                        </a>
                    @endforeach
                </nav>

                <form class="cx-tk__tools" method="GET" id="cxTkTools">
                    <input type="hidden" name="filter" value="{{ $filter }}">
                    <label class="cx-tk__search">
                        <span class="iconify" data-icon="solar:magnifer-linear"></span>
                        <input type="search" name="q" value="{{ $search }}" placeholder="{{ $landlord ? __('Search title, tenant or ticket number') : __('Search your tickets') }}" autocomplete="off">
                    </label>
                    @if ($landlord && $properties->count() > 1)
                        <select name="property_id" class="cx-tk__select" aria-label="{{ __('Property') }}">
                            <option value="">{{ __('All properties') }}</option>
                            @foreach ($properties as $property)
                                <option value="{{ $property->id }}" @selected(request('property_id') == $property->id)>{{ $property->name }}</option>
                            @endforeach
                        </select>
                    @endif
                    <select name="priority" class="cx-tk__select" aria-label="{{ __('Priority') }}">
                        <option value="">{{ __('Any priority') }}</option>
                        @foreach (\App\Models\Ticket::priorities() as $value => [$label])
                            <option value="{{ $value }}" @selected(request('priority') == $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @if ($hasFilters)
                        <a class="cx-tk__clear" href="{{ request()->fullUrlWithQuery(['q' => null, 'property_id' => null, 'priority' => null, 'page' => null]) }}">{{ __('Clear') }}</a>
                    @endif
                </form>

                <div class="cx-tk__list">
                    @forelse ($tickets as $ticket)
                        @php
                            $who = $ticket->user?->name ?? __('Former tenant');
                            $waiting = $ticket->awaitingLandlord();
                            $at = ChatService::local($ticket->last_activity_at ?? $ticket->created_at);
                        @endphp
                        <a href="{{ route($area . '.ticket.details', $ticket->id) }}" class="cx-tk__row{{ $waiting && $landlord ? ' is-waiting' : '' }}{{ $ticket->isActive() ? '' : ' is-done' }}">
                            <span class="cx-tk__av cx-tk__av--{{ $ticket->priorityTone() }}" aria-hidden="true">
                                @if ($landlord)
                                    {{ TicketService::initials($who) }}
                                @else
                                    <span class="iconify" data-icon="solar:ticket-bold-duotone"></span>
                                @endif
                            </span>
                            <span class="cx-tk__main">
                                <span class="cx-tk__line">
                                    <span class="cx-tk__no">{{ $ticket->number() }}</span>
                                    <span class="cx-tk__title">{{ $ticket->title }}</span>
                                </span>
                                <span class="cx-tk__sub">
                                    @if ($landlord)<b>{{ $who }}</b> · @endif
                                    {{ $ticket->property?->name }}@if ($ticket->unit) / {{ $ticket->unit->unit_name }}@endif
                                    · {{ $ticket->topic?->name ?? __('General') }}
                                </span>
                                <span class="cx-tk__snippet">{{ \Illuminate\Support\Str::limit($ticket->details, 140) }}</span>
                            </span>
                            <span class="cx-tk__side">
                                <span class="cx-tk__pills">
                                    @if ($ticket->priority >= \App\Models\Ticket::PRIORITY_HIGH)
                                        <span class="cx-tk-pill cx-tk-pill--{{ $ticket->priorityTone() }}"><span class="iconify" data-icon="solar:danger-triangle-bold"></span>{{ $ticket->priorityLabel() }}</span>
                                    @endif
                                    <span class="cx-tk-pill cx-tk-pill--{{ $ticket->statusTone() }}">{{ $ticket->statusLabel() }}</span>
                                </span>
                                <span class="cx-tk__meta">
                                    @if ($waiting)
                                        <span class="cx-tk__flag">{{ $landlord ? __('Needs reply') : __('Waiting for landlord') }}</span>
                                    @endif
                                    @if ($ticket->reply_count)
                                        <span title="{{ __('Replies') }}"><span class="iconify" data-icon="solar:chat-round-line-linear"></span>{{ $ticket->reply_count }}</span>
                                    @endif
                                    @if ($ticket->attachments_count)
                                        <span title="{{ __('Attachments') }}"><span class="iconify" data-icon="solar:paperclip-linear"></span>{{ $ticket->attachments_count }}</span>
                                    @endif
                                    <time datetime="{{ $at->toIso8601String() }}" title="{{ $at->format('j M Y, H:i') }}">{{ TicketService::when($ticket->last_activity_at ?? $ticket->created_at) }}</time>
                                </span>
                            </span>
                        </a>
                    @empty
                        <div class="cx-tk__empty">
                            <span class="iconify" data-icon="solar:ticket-bold-duotone"></span>
                            @if ($hasFilters)
                                <h2>{{ __('No tickets match your search') }}</h2>
                                <p>{{ __('Try another word or clear the filters.') }}</p>
                            @elseif ($filter === 'waiting' && $landlord)
                                <h2>{{ __('All caught up') }}</h2>
                                <p>{{ __('No tenant is waiting for a reply.') }}</p>
                            @elseif ($counts['all'] === 0)
                                <h2>{{ $landlord ? __('No tickets yet') : __('You have not opened a ticket yet') }}</h2>
                                <p>{{ $landlord ? __('When a tenant raises a question or problem it shows up here.') : __('Ask a question or report a problem and your landlord will reply here.') }}</p>
                                @if (!$landlord)
                                    <button type="button" class="cx-btn cx-btn--primary" data-bs-toggle="modal" data-bs-target="#cxTkNew">{{ __('New ticket') }}</button>
                                @endif
                            @else
                                <h2>{{ __('Nothing here') }}</h2>
                                <p>{{ __('No tickets in this list right now.') }}</p>
                            @endif
                        </div>
                    @endforelse
                </div>

                @if ($tickets->hasPages())
                    <div class="cx-tk__pages">{{ $tickets->onEachSide(1)->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>

@if (!$landlord)
    <div class="modal fade cx-tk-modal" id="cxTkNew" tabindex="-1" aria-labelledby="cxTkNewTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <form class="modal-content" id="cxTkNewForm" action="{{ route('tenant.ticket.store') }}" method="POST" enctype="multipart/form-data" novalidate>
                @csrf
                <div class="cx-tk-modal__head">
                    <h2 id="cxTkNewTitle">{{ __('New ticket') }}</h2>
                    <button type="button" class="cx-tk-icon-btn" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"><span class="iconify" data-icon="solar:close-circle-linear"></span></button>
                </div>
                <div class="cx-tk-modal__body">
                    @if ($topics->count())
                        <fieldset class="cx-tk-field">
                            <legend>{{ __('What is it about?') }}</legend>
                            <div class="cx-tk-chips">
                                @foreach ($topics as $topic)
                                    <label class="cx-tk-chip"><input type="radio" name="topic_id" value="{{ $topic->id }}"><span>{{ $topic->name }}</span></label>
                                @endforeach
                                <label class="cx-tk-chip"><input type="radio" name="topic_id" value="" checked><span>{{ __('Something else') }}</span></label>
                            </div>
                        </fieldset>
                    @endif
                    <div class="cx-tk-field">
                        <label for="cxTkTitle">{{ __('Title') }}</label>
                        <input type="text" id="cxTkTitle" name="title" maxlength="150" required placeholder="{{ __('e.g. Kitchen tap is leaking') }}">
                    </div>
                    <div class="cx-tk-field">
                        <label for="cxTkDetails">{{ __('Details') }}</label>
                        <textarea id="cxTkDetails" name="details" rows="5" maxlength="5000" required placeholder="{{ __('What happened, where, and since when?') }}"></textarea>
                    </div>
                    <fieldset class="cx-tk-field">
                        <legend>{{ __('How urgent is it?') }}</legend>
                        <div class="cx-tk-seg">
                            @foreach (\App\Models\Ticket::priorities() as $value => [$label, $tone])
                                <label class="cx-tk-seg__opt cx-tk-seg__opt--{{ $tone }}"><input type="radio" name="priority" value="{{ $value }}" @checked($value === \App\Models\Ticket::PRIORITY_NORMAL)><span>{{ $label }}</span></label>
                            @endforeach
                        </div>
                        <p class="cx-tk-hint">{{ __('For fire, gas leaks, flooding or break-ins, call emergency services first.') }}</p>
                    </fieldset>
                    <div class="cx-tk-field">
                        <span class="cx-tk-label">{{ __('Photos or documents') }} <small>{{ __('(optional, up to 5)') }}</small></span>
                        <div class="cx-tk-files" data-files>
                            <label class="cx-tk-files__add">
                                <input type="file" name="attachments[]" multiple accept="image/jpeg,image/png,image/gif,.pdf,.doc,.docx,.xls,.xlsx" data-file-input>
                                <span class="iconify" data-icon="solar:gallery-add-linear"></span>{{ __('Add files') }}
                            </label>
                        </div>
                    </div>
                    <p class="cx-tk-error" data-error hidden></p>
                </div>
                <div class="cx-tk-modal__foot">
                    <button type="button" class="cx-btn cx-btn--ghost" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="cx-btn cx-btn--primary" data-submit><span class="iconify" data-icon="solar:plain-bold"></span>{{ __('Send ticket') }}</button>
                </div>
            </form>
        </div>
    </div>
@endif
@endsection
@push('script')
    <script src="{{ asset('assets/js/custom/tickets.js') }}?v={{ filemtime(public_path('assets/js/custom/tickets.js')) }}"></script>
@endpush
