@extends($area . '.layouts.app')
@push('style')
    <link rel="stylesheet" href="{{ asset('assets/css/calyx-tickets.css') }}?v={{ filemtime(public_path('assets/css/calyx-tickets.css')) }}">
@endpush
@php
    use App\Services\ChatService;
    use App\Services\TicketService;
    $owner = $ticket->user; // the tenant concerned, if any
    $ownerName = $owner?->name ?? __('No tenant');
    $creator = $ticket->creator;
    $creatorName = $creator?->name ?? $ownerName;
    $opened = ChatService::local($ticket->created_at);
    $active = $ticket->isActive();
    $statusVerbs = [
        TICKET_STATUS_INPROGRESS => [__('Mark in progress'), 'solar:play-circle-linear'],
        TICKET_STATUS_RESOLVED => [__('Mark completed'), 'solar:check-circle-linear'],
        TICKET_STATUS_CLOSE => [$landlord ? __('Close request') : __('Close, no longer needed'), 'solar:close-circle-linear'],
        TICKET_STATUS_REOPEN => [__('Reopen request'), 'solar:restart-linear'],
    ];
@endphp
@section('content')
<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">
            <div class="cx-tk-show" id="cxTicket"
                data-status-url="{{ route($area . '.maintenance.status.change') }}"
                @if ($landlord) data-priority-url="{{ route($area . '.maintenance.priority') }}" data-category-url="{{ route($area . '.maintenance.category') }}" @endif
                @if ($canDelete) data-delete-url="{{ route($area . '.maintenance.delete', $ticket->id) }}" @endif
                data-id="{{ $ticket->id }}">

                <a class="cx-tk-back" href="{{ route($area . '.maintenance.index') }}"><span class="iconify" data-icon="solar:arrow-left-linear"></span>{{ $landlord ? __('All maintenance') : __('My maintenance') }}</a>

                <header class="cx-tk-show__head">
                    <div class="cx-tk-show__pills">
                        <span class="cx-tk-pill cx-tk-pill--{{ $ticket->statusTone() }}">{{ $ticket->statusLabel() }}</span>
                        <span class="cx-tk-pill cx-tk-pill--{{ $ticket->priorityTone() }} is-soft">{{ __(':p priority', ['p' => $ticket->priorityLabel()]) }}</span>
                        <span class="cx-tk-pill cx-tk-pill--grey is-soft">{{ $ticket->topic?->name ?? __('General') }}</span>
                    </div>
                    <h1>{{ $ticket->title }}</h1>
                    <p>{{ $ticket->number() }} · {{ __('Raised by :name on :date', ['name' => $creatorName, 'date' => $opened->translatedFormat('j M Y \a\t H:i')]) }}@if ($ticket->property) · {{ TicketService::place($ticket) }}@endif</p>
                </header>

                <div class="cx-tk-show__grid">
                    <section class="cx-tk-show__main" aria-label="{{ __('Conversation') }}">
                        <ol class="cx-tk-thread">
                            @include('maintenance.post', [
                                'author' => $creator ?? $owner,
                                'authorName' => $creatorName,
                                'body' => $ticket->details,
                                'at' => $ticket->created_at,
                                'files' => $ticket->attachments,
                                'first' => true,
                            ])
                            @foreach ($replies as $reply)
                                @include('maintenance.post', [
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

                        <form class="cx-tk-reply" id="cxTkReply" action="{{ route($area . '.maintenance.reply') }}" method="POST" enctype="multipart/form-data" novalidate>
                            @csrf
                            <input type="hidden" name="ticket_id" value="{{ $ticket->id }}">
                            <input type="hidden" name="status" value="" data-reply-status>
                            <label class="visually-hidden" for="cxTkReplyText">{{ __('Your reply') }}</label>
                            @if (!$active)
                                <p class="cx-tk-reply__note"><span class="iconify" data-icon="solar:info-circle-linear"></span>
                                    {{ $landlord ? __('This request is :status. Your reply will not reopen it; use Reopen if needed.', ['status' => mb_strtolower($ticket->statusLabel())]) : __('This request is :status. Replying will reopen it.', ['status' => mb_strtolower($ticket->statusLabel())]) }}
                                </p>
                            @endif
                            <textarea id="cxTkReplyText" name="reply" rows="3" maxlength="5000" placeholder="{{ $landlord ? ($owner ? __('Write a reply to :name…', ['name' => $owner->first_name]) : __('Add a note or update…')) : __('Write a reply…') }}"></textarea>
                            <div class="cx-tk-files" data-files data-picker="attachments">
                                <label class="cx-tk-files__add">
                                    <input type="file" multiple accept="image/jpeg,image/png,image/gif,.pdf,.doc,.docx,.xls,.xlsx" data-file-input>
                                    <span class="iconify" data-icon="solar:paperclip-linear"></span>{{ __('Attach') }}
                                </label>
                            </div>
                            <p class="cx-tk-error" data-error hidden></p>
                            <div class="cx-tk-reply__bar">
                                <span class="cx-tk-hint">{{ __('Ctrl + Enter to send') }}</span>
                                @if ($landlord && $active)
                                    <button type="submit" class="cx-btn cx-btn--ghost" data-send-status="{{ TICKET_STATUS_RESOLVED }}">
                                        <span class="iconify" data-icon="solar:check-circle-linear"></span>{{ __('Send & complete') }}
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
                                @foreach ([__('Received'), __('In progress'), $ticket->status == TICKET_STATUS_CLOSE ? __('Closed') : __('Completed')] as $i => $label)
                                    <span class="cx-tk-steps__item{{ $i + 1 <= $step ? ' is-done' : '' }}{{ $i + 1 === $step ? ' is-now' : '' }}">{{ $label }}</span>
                                @endforeach
                            </div>
                            @if (count($allowed))
                                <div class="cx-tk-actions">
                                    @foreach ($allowed as $status)
                                        <button type="button" class="cx-tk-action" data-set-status="{{ $status }}"
                                            data-confirm="{{ in_array($status, [TICKET_STATUS_CLOSE]) ? __('Close this request?') : '' }}">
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
                                <label class="cx-tk-prio">
                                    <span>{{ __('Category') }}</span>
                                    <select data-category class="cx-tk__select">
                                        <option value="">{{ __('General') }}</option>
                                        @foreach ($topics as $topic)
                                            <option value="{{ $topic->id }}" @selected((int) $ticket->topic_id === (int) $topic->id)>{{ $topic->name }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endif
                        </div>

                        @if ($landlord)
                            <form class="cx-tk-card cx-tk-cost" id="cxTkCost" action="{{ route($area . '.maintenance.cost') }}" method="POST" enctype="multipart/form-data" novalidate>
                                @csrf
                                <input type="hidden" name="id" value="{{ $ticket->id }}">
                                <h2>{{ __('Cost') }} <small>{{ __('not shown to the tenant') }}</small></h2>
                                <div class="cx-tk-cost__view" data-cost-view @if ($ticket->cost === null && !$ticket->costFiles->count()) hidden @endif>
                                    <p class="cx-tk-cost__amount">{{ $ticket->cost !== null ? cxMoney($ticket->cost) : __('No amount yet') }}</p>
                                    @if ($ticket->cost_note)<p class="cx-tk-cost__note">{{ $ticket->cost_note }}</p>@endif
                                </div>
                                @if ($ticket->cost === null && !$ticket->costFiles->count())
                                    <p class="cx-tk-hint" data-cost-empty>{{ __('No cost yet. Add it when the quote or invoice comes in.') }}</p>
                                @endif
                                @if ($ticket->costFiles->count())
                                    <ul class="cx-tk-cost__files">
                                        @foreach ($ticket->costFiles as $file)
                                            <li>
                                                <a href="{{ $file->FileUrl }}" target="_blank" rel="noopener"><span class="cx-tk-doc__ic">{{ strtoupper(pathinfo($file->file_name, PATHINFO_EXTENSION)) }}</span>{{ __('Quote or invoice') . ' ' . $loop->iteration }}</a>
                                                <label class="cx-tk-cost__rm" data-cost-edit hidden title="{{ __('Remove this file') }}"><input type="checkbox" name="remove_files[]" value="{{ $file->id }}">{{ __('Remove') }}</label>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                                <div class="cx-tk-cost__edit" data-cost-edit hidden>
                                    <div class="cx-tk-field">
                                        <label for="cxTkCostAmount">{{ __('Amount') }}</label>
                                        <input type="number" id="cxTkCostAmount" name="cost" min="0" step="0.01" inputmode="decimal" value="{{ $ticket->cost }}" placeholder="{{ __('Leave blank if not known yet') }}">
                                    </div>
                                    <div class="cx-tk-field">
                                        <label for="cxTkCostNote">{{ __('Note') }}</label>
                                        <input type="text" id="cxTkCostNote" name="cost_note" maxlength="191" value="{{ $ticket->cost_note }}" placeholder="{{ __('e.g. Quote from ABC Plumbing') }}">
                                    </div>
                                    <div class="cx-tk-files" data-files data-picker="cost_files">
                                        <label class="cx-tk-files__add">
                                            <input type="file" multiple accept="image/jpeg,image/png,image/gif,.pdf,.doc,.docx,.xls,.xlsx" data-file-input>
                                            <span class="iconify" data-icon="solar:document-add-linear"></span>{{ __('Add quote or invoice') }}
                                        </label>
                                    </div>
                                    <p class="cx-tk-error" data-error hidden></p>
                                    <div class="cx-tk-cost__bar">
                                        <button type="button" class="cx-btn cx-btn--ghost" data-cost-cancel>{{ __('Cancel') }}</button>
                                        <button type="submit" class="cx-btn cx-btn--primary" data-submit>{{ __('Save cost') }}</button>
                                    </div>
                                </div>
                                <button type="button" class="cx-tk-action" data-cost-open><span class="iconify" data-icon="solar:pen-linear"></span>{{ $ticket->cost === null && !$ticket->costFiles->count() ? __('Add cost') : __('Change cost') }}</button>
                            </form>
                        @endif

                        <div class="cx-tk-card">
                            <h2>{{ __('Details') }}</h2>
                            <dl class="cx-tk-dl">
                                @if ($landlord)
                                    <dt>{{ __('Tenant') }}</dt>
                                    <dd>{{ $owner ? $ownerName : __('Not shared with a tenant') }}</dd>
                                    @if ($creator && (int) $creator->id !== (int) $ticket->user_id)
                                        <dt>{{ __('Raised by') }}</dt>
                                        <dd>{{ $creatorName }} <small>({{ TicketService::roleLabel($creator->role) }})</small></dd>
                                    @endif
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
                                <dt>{{ __('Category') }}</dt>
                                <dd>{{ $ticket->topic?->name ?? __('General') }}</dd>
                                <dt>{{ __('Number') }}</dt>
                                <dd>{{ $ticket->number() }}</dd>
                                <dt>{{ __('Raised') }}</dt>
                                <dd>{{ $opened->translatedFormat('j M Y, H:i') }}</dd>
                                @if ($ticket->resolved_at)
                                    <dt>{{ $ticket->status == TICKET_STATUS_CLOSE ? __('Closed') : __('Completed') }}</dt>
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

                        @if ($canDelete)
                            <button type="button" class="cx-tk-delete" data-delete>
                                <span class="iconify" data-icon="solar:trash-bin-trash-linear"></span>{{ $area === 'owner' ? __('Delete request') : __('Withdraw request') }}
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
    <script src="{{ asset('assets/js/custom/maintenance.js') }}?v={{ filemtime(public_path('assets/js/custom/maintenance.js')) }}"></script>
@endpush
