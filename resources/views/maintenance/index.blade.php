@extends($area . '.layouts.app')
@push('style')
    <link rel="stylesheet" href="{{ asset('assets/css/calyx-tickets.css') }}?v={{ filemtime(public_path('assets/css/calyx-tickets.css')) }}">
@endpush
@php
    use App\Services\ChatService;
    use App\Services\TicketService;
    $hasFilters = $search !== '' || request()->filled('property_id') || request()->filled('priority') || request()->filled('topic_id') || $period;
    $exportQuery = request()->only('filter', 'q', 'property_id', 'priority', 'topic_id', 'period') + ['filter' => $filter];
    $canRaise = !$landlord || count($propertyOptions);
@endphp
@section('content')
<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">
            <div class="cx-tk" id="cxTickets">
                <header class="cx-tk__head">
                    <div>
                        <h1>{{ $pageTitle }}</h1>
                        <p>
                            @if ($area === 'maintainer')
                                {{ __('Repairs and problems at the properties you look after.') }}
                            @elseif ($landlord)
                                {{ __('Repairs and problems raised by tenants, your team or maintenance staff.') }}
                            @else
                                {{ __('Report a repair or problem, ask about it and follow its progress.') }}
                            @endif
                        </p>
                    </div>
                    <div class="cx-tk__head-actions">
                        @if ($canExport)
                            <div class="dropdown">
                                <button type="button" class="cx-btn cx-btn--ghost" data-bs-toggle="dropdown" aria-expanded="false">
                                    <span class="iconify" data-icon="solar:download-minimalistic-linear"></span>{{ __('Export') }}
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end cx-tk-menu">
                                    <li><a class="dropdown-item" href="{{ route($area . '.maintenance.export.pdf', $exportQuery) }}" target="_blank" rel="noopener"><span class="iconify" data-icon="solar:file-text-linear"></span>{{ __('PDF (print or save)') }}</a></li>
                                    <li><a class="dropdown-item" href="{{ route($area . '.maintenance.export.excel', $exportQuery) }}"><span class="iconify" data-icon="solar:document-text-linear"></span>{{ __('Excel spreadsheet') }}</a></li>
                                    <li><span class="dropdown-item-text cx-tk-menu__note">{{ __('Exports what this list shows, with its tab and filters.') }}</span></li>
                                </ul>
                            </div>
                        @endif
                        @if ($canRaise)
                            <button type="button" class="cx-btn cx-btn--primary" data-bs-toggle="modal" data-bs-target="#cxTkNew">
                                <span class="iconify" data-icon="solar:add-circle-bold"></span>{{ __('New request') }}
                            </button>
                        @endif
                    </div>
                </header>

                <nav class="cx-tk__tabs" aria-label="{{ __('Filter requests') }}">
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
                        <input type="search" name="q" value="{{ $search }}" placeholder="{{ $landlord ? __('Search title, tenant, property or number') : __('Search your requests') }}" autocomplete="off">
                    </label>
                    @if ($landlord && count($propertyOptions) > 1)
                        <select name="property_id" class="cx-tk__select" aria-label="{{ __('Property') }}">
                            <option value="">{{ __('All properties') }}</option>
                            @foreach ($propertyOptions as $property)
                                <option value="{{ $property['id'] }}" @selected(request('property_id') == $property['id'])>{{ $property['name'] }}</option>
                            @endforeach
                        </select>
                    @endif
                    @if ($topics->count())
                        <select name="topic_id" class="cx-tk__select" aria-label="{{ __('Category') }}">
                            <option value="">{{ __('Any category') }}</option>
                            @foreach ($topics as $topic)
                                <option value="{{ $topic->id }}" @selected(request('topic_id') == $topic->id)>{{ $topic->name }}</option>
                            @endforeach
                            <option value="none" @selected(request('topic_id') === 'none')>{{ __('General') }}</option>
                        </select>
                    @endif
                    <select name="priority" class="cx-tk__select" aria-label="{{ __('Priority') }}">
                        <option value="">{{ __('Any priority') }}</option>
                        @foreach (\App\Models\Ticket::priorities() as $value => [$label])
                            <option value="{{ $value }}" @selected(request('priority') == $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <select name="period" class="cx-tk__select" aria-label="{{ __('Raised') }}">
                        <option value="">{{ __('Any time') }}</option>
                        @foreach ($periods as $key => [$label])
                            <option value="{{ $key }}" @selected($period === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @if ($hasFilters)
                        <a class="cx-tk__clear" href="{{ request()->fullUrlWithQuery(['q' => null, 'property_id' => null, 'priority' => null, 'topic_id' => null, 'period' => null, 'page' => null]) }}">{{ __('Clear') }}</a>
                    @endif
                </form>

                <div class="cx-tk__list">
                    @forelse ($tickets as $ticket)
                        @php
                            $tenantName = $ticket->user?->name;
                            $who = $tenantName ?? $ticket->creator?->name ?? __('Unknown');
                            $waiting = $ticket->awaitingLandlord();
                            $at = ChatService::local($ticket->last_activity_at ?? $ticket->created_at);
                        @endphp
                        <a href="{{ route($area . '.maintenance.details', $ticket->id) }}" class="cx-tk__row{{ $waiting && $landlord ? ' is-waiting' : '' }}{{ $ticket->isActive() ? '' : ' is-done' }}">
                            <span class="cx-tk__av cx-tk__av--{{ $ticket->priorityTone() }}" aria-hidden="true">
                                @if ($landlord)
                                    {{ TicketService::initials($who) }}
                                @else
                                    <span class="iconify" data-icon="solar:home-wifi-bold-duotone"></span>
                                @endif
                            </span>
                            <span class="cx-tk__main">
                                <span class="cx-tk__line">
                                    <span class="cx-tk__no">{{ $ticket->number() }}</span>
                                    <span class="cx-tk__title">{{ $ticket->title }}</span>
                                </span>
                                <span class="cx-tk__sub">
                                    @if ($landlord)
                                        @if ($tenantName)
                                            <b>{{ $tenantName }}</b> ·
                                        @else
                                            <b>{{ __('No tenant') }}</b> ·
                                        @endif
                                    @endif
                                    {{ TicketService::place($ticket) ?: __('No property') }}
                                    · {{ $ticket->topic?->name ?? __('General') }}
                                    @if ((int) $ticket->created_by !== (int) $ticket->user_id && $ticket->creator)
                                        · {{ (int) $ticket->created_by === (int) auth()->id() ? __('raised by you') : __('raised by :name', ['name' => $ticket->creator->name]) }}
                                    @endif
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
                                    @if ($landlord && $ticket->cost !== null)
                                        <span class="cx-tk__cost" title="{{ __('Cost') }}">{{ cxMoney($ticket->cost) }}</span>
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
                            <span class="iconify" data-icon="solar:home-wifi-bold-duotone"></span>
                            @if ($hasFilters)
                                <h2>{{ __('No requests match your search') }}</h2>
                                <p>{{ __('Try another word or clear the filters.') }}</p>
                            @elseif ($filter === 'waiting' && $landlord)
                                <h2>{{ __('All caught up') }}</h2>
                                <p>{{ __('No tenant is waiting for a reply.') }}</p>
                            @elseif ($counts['all'] === 0)
                                <h2>{{ $landlord ? __('No maintenance requests yet') : __('You have not reported anything yet') }}</h2>
                                <p>{{ $landlord ? __('Requests from tenants show up here. You can also raise one yourself.') : __('Report a repair or problem and your landlord will reply here.') }}</p>
                                @if ($canRaise)
                                    <button type="button" class="cx-btn cx-btn--primary" data-bs-toggle="modal" data-bs-target="#cxTkNew">{{ __('New request') }}</button>
                                @endif
                            @else
                                <h2>{{ __('Nothing here') }}</h2>
                                <p>{{ __('No requests in this list right now.') }}</p>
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

@if ($canRaise)
    <div class="modal fade cx-tk-modal" id="cxTkNew" tabindex="-1" aria-labelledby="cxTkNewTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <form class="modal-content" id="cxTkNewForm" action="{{ route($area . '.maintenance.store') }}" method="POST" enctype="multipart/form-data" novalidate
                data-landlord="{{ $landlord ? 1 : 0 }}">
                @csrf
                <div class="cx-tk-modal__head">
                    <h2 id="cxTkNewTitle">{{ __('New maintenance request') }}</h2>
                    <button type="button" class="cx-tk-icon-btn" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"><span class="iconify" data-icon="solar:close-circle-linear"></span></button>
                </div>
                <div class="cx-tk-modal__body">
                    @if ($landlord)
                        <script type="application/json" id="cxTkPlaces">@json($propertyOptions)</script>
                        <div class="cx-tk-row2">
                            <div class="cx-tk-field">
                                <label for="cxTkProperty">{{ __('Property') }}</label>
                                <select id="cxTkProperty" name="property_id" required data-place-property>
                                    @if (count($propertyOptions) > 1)<option value="">{{ __('Choose a property') }}</option>@endif
                                    @foreach ($propertyOptions as $property)
                                        <option value="{{ $property['id'] }}">{{ $property['name'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="cx-tk-field">
                                <label for="cxTkUnit">{{ __('Unit') }}</label>
                                <select id="cxTkUnit" name="unit_id" data-place-unit>
                                    <option value="">{{ __('Whole property / common area') }}</option>
                                </select>
                            </div>
                        </div>
                        <label class="cx-tk-check" data-place-share hidden>
                            <input type="checkbox" name="share_tenant" value="1" checked>
                            <span>{{ __('Share with the tenant') }} <b data-place-tenant></b><small>{{ __('They can see it, reply and follow progress. The cost stays hidden from them.') }}</small></span>
                        </label>
                    @endif
                    @if ($topics->count())
                        <fieldset class="cx-tk-field">
                            <legend>{{ __('Category') }}</legend>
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
                        <textarea id="cxTkDetails" name="details" rows="4" maxlength="5000" required placeholder="{{ __('What happened, where, and since when?') }}"></textarea>
                    </div>
                    <fieldset class="cx-tk-field">
                        <legend>{{ __('How urgent is it?') }}</legend>
                        <div class="cx-tk-seg">
                            @foreach (\App\Models\Ticket::priorities() as $value => [$label, $tone])
                                <label class="cx-tk-seg__opt cx-tk-seg__opt--{{ $tone }}"><input type="radio" name="priority" value="{{ $value }}" @checked($value === \App\Models\Ticket::PRIORITY_NORMAL)><span>{{ $label }}</span></label>
                            @endforeach
                        </div>
                        @if (!$landlord)
                            <p class="cx-tk-hint">{{ __('For fire, gas leaks, flooding or break-ins, call emergency services first.') }}</p>
                        @endif
                    </fieldset>
                    <div class="cx-tk-field" data-picker="attachments">
                        <span class="cx-tk-label">{{ __('Photos or documents') }} <small>{{ __('(optional, up to 5)') }}</small></span>
                        <div class="cx-tk-files" data-files>
                            <label class="cx-tk-files__add">
                                <input type="file" multiple accept="image/jpeg,image/png,image/gif,.pdf,.doc,.docx,.xls,.xlsx" data-file-input>
                                <span class="iconify" data-icon="solar:gallery-add-linear"></span>{{ __('Add files') }}
                            </label>
                        </div>
                    </div>
                    @if ($landlord)
                        <details class="cx-tk-more">
                            <summary><span class="iconify" data-icon="solar:wallet-money-linear"></span>{{ __('Cost') }} <small>{{ __('optional, you can add it later when the quote comes in') }}</small></summary>
                            <div class="cx-tk-row2">
                                <div class="cx-tk-field">
                                    <label for="cxTkCost">{{ __('Amount') }}</label>
                                    <input type="number" id="cxTkCost" name="cost" min="0" step="0.01" inputmode="decimal" placeholder="0.00">
                                </div>
                                <div class="cx-tk-field">
                                    <label for="cxTkCostNote">{{ __('Note') }}</label>
                                    <input type="text" id="cxTkCostNote" name="cost_note" maxlength="191" placeholder="{{ __('e.g. Quote from ABC Plumbing') }}">
                                </div>
                            </div>
                            <div class="cx-tk-field" data-picker="cost_files">
                                <span class="cx-tk-label">{{ __('Quote or invoice') }} <small>{{ __('(optional, up to 5)') }}</small></span>
                                <div class="cx-tk-files" data-files>
                                    <label class="cx-tk-files__add">
                                        <input type="file" multiple accept="image/jpeg,image/png,image/gif,.pdf,.doc,.docx,.xls,.xlsx" data-file-input>
                                        <span class="iconify" data-icon="solar:document-add-linear"></span>{{ __('Add files') }}
                                    </label>
                                </div>
                            </div>
                        </details>
                    @endif
                    <p class="cx-tk-error" data-error hidden></p>
                </div>
                <div class="cx-tk-modal__foot">
                    <button type="button" class="cx-btn cx-btn--ghost" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="cx-btn cx-btn--primary" data-submit><span class="iconify" data-icon="solar:plain-bold"></span>{{ $landlord ? __('Create request') : __('Send request') }}</button>
                </div>
            </form>
        </div>
    </div>
@endif
@endsection
@push('script')
    <script src="{{ asset('assets/js/custom/maintenance.js') }}?v={{ filemtime(public_path('assets/js/custom/maintenance.js')) }}"></script>
@endpush
