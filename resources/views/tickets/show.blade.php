@extends($area . '.layouts.app')
@push('style')
    <link rel="stylesheet" href="{{ asset('assets/css/calyx-tickets.css') }}?v={{ filemtime(public_path('assets/css/calyx-tickets.css')) }}">
@endpush
@php
    use App\Services\ChatService;
    use App\Services\TicketService;
    $owner = $ticket->user;
    $ownerName = $owner?->name ?? __('Former tenant');
    $opened = ChatService::local($ticket->created_at);
    $active = $ticket->isActive();
    $statusVerbs = [
        TICKET_STATUS_INPROGRESS => [__('Mark in progress'), 'solar:play-circle-linear'],
        TICKET_STATUS_RESOLVED => [__('Mark resolved'), 'solar:check-circle-linear'],
        TICKET_STATUS_CLOSE => [__('Close ticket'), 'solar:close-circle-linear'],
        TICKET_STATUS_REOPEN => [__('Reopen ticket'), 'solar:restart-linear'],
    ];
@endphp
@section('content')
<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">
            <div class="cx-tk-show" id="cxTicket"
                data-status-url="{{ route($area . '.ticket.status.change') }}"
                @if ($landlord) data-priority-url="{{ route($area . '.ticket.priority') }}" @endif
                @if ($canDelete && $area !== 'maintainer') data-delete-url="{{ route($area . '.ticket.delete', $ticket->id) }}" @endif
                data-id="{{ $ticket->id }}">

                <a class="cx-tk-back" href="{{ route($area . '.ticket.index') }}"><span class="iconify" data-icon="solar:arrow-left-linear"></span>{{ $landlord ? __('All tickets') : __('My tickets') }}</a>

                <header class="cx-tk-show__head">
                    <div class="cx-tk-show__pills">
                        <span class="cx-tk-pill cx-tk-pill--{{ $ticket->statusTone() }}">{{ $ticket->statusLabel() }}</span>
                        <span class="cx-tk-pill cx-tk-pill--{{ $ticket->priorityTone() }} is-soft">{{ __(':p priority', ['p' => $ticket->priorityLabel()]) }}</span>
                        <span class="cx-tk-pill cx-tk-pill--grey is-soft">{{ $ticket->topic?->name ?? __('General') }}</span>
                    </div>
                    <h1>{{ $ticket->title }}</h1>
                    <p>{{ $ticket->number() }} · {{ __('Opened by :name on :date', ['name' => $ownerName, 'date' => $opened->translatedFormat('j M Y \a\t H:i')]) }}</p>
                </header>

                <div class="cx-tk-show__grid">
                    <section class="cx-tk-show__main" aria-label="{{ __('Conversation') }}">
                        <ol class="cx-tk-thread">
                            @include('tickets.post', [
                                'author' => $owner,
                                'authorName' => $ownerName,
                                'body' => $ticket->details,
                                'at' => $ticket->created_at,
                                'files' => $ticket->attachments,
                                'first' => true,
                            ])
                            @foreach ($replies as $reply)
                                @include('tickets.post', [
                                    'author' => $reply->user,
                                    'authorName' => $reply->user?->name ?? __('Deleted user'),
                                    'body' => $reply->reply,
                                    'at' => $reply->created_at,
                                    'files' => $reply->attachments,
                                    'first' => false,
                                    'last' => $loop->last,
                                ])
                            @endforeach
                        </ol>

                        <form class="cx-tk-reply" id="cxTkReply" action="{{ route($area . '.ticket.reply') }}" method="POST" enctype="multipart/form-data" novalidate>
                            @csrf
                            <input type="hidden" name="ticket_id" value="{{ $ticket->id }}">
                            <input type="hidden" name="status" value="" data-reply-status>
                            <label class="visually-hidden" for="cxTkReplyText">{{ __('Your reply') }}</label>
                            @if (!$active)
                                <p class="cx-tk-reply__note"><span class="iconify" data-icon="solar:info-circle-linear"></span>
                                    {{ $landlord ? __('This ticket is :status. Your reply will not reopen it; use Reopen if needed.', ['status' => mb_strtolower($ticket->statusLabel())]) : __('This ticket is :status. Replying will reopen it.', ['status' => mb_strtolower($ticket->statusLabel())]) }}
                                </p>
                            @endif
                            <textarea id="cxTkReplyText" name="reply" rows="3" maxlength="5000" placeholder="{{ $landlord ? __('Write a reply to :name…', ['name' => $owner?->first_name ?? __('the tenant')]) : __('Write a reply…') }}"></textarea>
                            <div class="cx-tk-files" data-files>
                                <label class="cx-tk-files__add">
                                    <input type="file" name="attachments[]" multiple accept="image/jpeg,image/png,image/gif,.pdf,.doc,.docx,.xls,.xlsx" data-file-input>
                                    <span class="iconify" data-icon="solar:paperclip-linear"></span>{{ __('Attach') }}
                                </label>
                            </div>
                            <p class="cx-tk-error" data-error hidden></p>
                            <div class="cx-tk-reply__bar">
                                <span class="cx-tk-hint">{{ __('Ctrl + Enter to send') }}</span>
                                @if ($landlord && $active)
                                    <button type="submit" class="cx-btn cx-btn--ghost" data-send-status="{{ TICKET_STATUS_RESOLVED }}">
                                        <span class="iconify" data-icon="solar:check-circle-linear"></span>{{ __('Send & resolve') }}
                                    </button>
                                @endif
                                <button type="submit" class="cx-btn cx-btn--primary" data-send-status="">
                                    <span class="iconify" data-icon="solar:plain-bold"></span>{{ __('Send reply') }}
                                </button>
                            </div>
                        </form>
                    </section>

                    <aside class="cx-tk-show__side">
                        <div class="cx-tk-card">
                            <h2>{{ __('Status') }}</h2>
                            <div class="cx-tk-steps" aria-label="{{ __('Progress') }}">
                                @php
                                    $step = match ((int) $ticket->status) {
                                        TICKET_STATUS_INPROGRESS => 2,
                                        TICKET_STATUS_RESOLVED, TICKET_STATUS_CLOSE => 3,
                                        default => 1,
                                    };
                                @endphp
                                @foreach ([__('Received'), __('In progress'), $ticket->status == TICKET_STATUS_CLOSE ? __('Closed') : __('Resolved')] as $i => $label)
                                    <span class="cx-tk-steps__item{{ $i + 1 <= $step ? ' is-done' : '' }}{{ $i + 1 === $step ? ' is-now' : '' }}">{{ $label }}</span>
                                @endforeach
                            </div>
                            @if (count($allowed))
                                <div class="cx-tk-actions">
                                    @foreach ($allowed as $status)
                                        <button type="button" class="cx-tk-action" data-set-status="{{ $status }}"
                                            data-confirm="{{ in_array($status, [TICKET_STATUS_CLOSE]) ? __('Close this ticket?') : '' }}">
                                            <span class="iconify" data-icon="{{ $statusVerbs[$status][1] }}"></span>{{ $statusVerbs[$status][0] }}
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                            @if ($landlord)
                                <label class="cx-tk-prio">
                                    <span>{{ __('Priority') }}</span>
                                    <select data-priority class="cx-tk__select">
                                        @foreach ($priorities as $value => [$label])
                                            <option value="{{ $value }}" @selected((int) $ticket->priority === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endif
                        </div>

                        <div class="cx-tk-card">
                            <h2>{{ __('Details') }}</h2>
                            <dl class="cx-tk-dl">
                                @if ($landlord)
                                    <dt>{{ __('Tenant') }}</dt>
                                    <dd>{{ $ownerName }}</dd>
                                    @if ($tenantInfo?->contact_number)
                                        <dt>{{ __('Phone') }}</dt>
                                        <dd><a href="tel:{{ preg_replace('/[^0-9+]/', '', $tenantInfo->contact_number) }}">{{ $tenantInfo->contact_number }}</a></dd>
                                    @endif
                                    @if ($tenantInfo?->email)
                                        <dt>{{ __('Email') }}</dt>
                                        <dd><a href="mailto:{{ $tenantInfo->email }}">{{ $tenantInfo->email }}</a></dd>
                                    @endif
                                @endif
                                <dt>{{ __('Property') }}</dt>
                                <dd>{{ $ticket->property?->name ?? '—' }}</dd>
                                <dt>{{ __('Unit') }}</dt>
                                <dd>{{ $ticket->unit?->unit_name ?? '—' }}</dd>
                                <dt>{{ __('Topic') }}</dt>
                                <dd>{{ $ticket->topic?->name ?? __('General') }}</dd>
                                <dt>{{ __('Ticket') }}</dt>
                                <dd>{{ $ticket->number() }}</dd>
                                <dt>{{ __('Opened') }}</dt>
                                <dd>{{ $opened->translatedFormat('j M Y, H:i') }}</dd>
                                @if ($ticket->resolved_at)
                                    <dt>{{ $ticket->status == TICKET_STATUS_CLOSE ? __('Closed') : __('Resolved') }}</dt>
                                    <dd>{{ ChatService::local($ticket->resolved_at)->translatedFormat('j M Y, H:i') }}</dd>
                                @endif
                            </dl>
                            <div class="cx-tk-links">
                                @if ($area === 'owner' && $owner)
                                    <a href="{{ route('owner.chats.index', ['receiver_id' => $owner->id]) }}" class="cx-tk-link"><span class="iconify" data-icon="solar:chat-round-dots-linear"></span>{{ __('Message in Chats') }}</a>
                                    @if ($owner->role == USER_ROLE_TENANT && $owner->tenant)
                                        <a href="{{ route('owner.tenant.details', [$owner->tenant->id, 'tab' => 'profile']) }}" class="cx-tk-link"><span class="iconify" data-icon="solar:user-id-linear"></span>{{ __('Tenant profile') }}</a>
                                    @endif
                                @endif
                                @if ($area === 'tenant')
                                    <a href="{{ route('tenant.chats.index') }}" class="cx-tk-link"><span class="iconify" data-icon="solar:chat-round-dots-linear"></span>{{ __('Message your landlord') }}</a>
                                @endif
                            </div>
                        </div>

                        @if ($canDelete && $area !== 'maintainer')
                            <button type="button" class="cx-tk-delete" data-delete>
                                <span class="iconify" data-icon="solar:trash-bin-trash-linear"></span>{{ $landlord ? __('Delete ticket') : __('Withdraw ticket') }}
                            </button>
                        @endif
                    </aside>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
@push('script')
    <script src="{{ asset('assets/js/custom/tickets.js') }}?v={{ filemtime(public_path('assets/js/custom/tickets.js')) }}"></script>
@endpush
