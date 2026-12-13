@extends($area . '.layouts.app')
@push('title')
{{ $title }}
@endpush
@push('style')
    <link rel="stylesheet" href="{{ asset('assets/css/calyx-chat.css') }}?v={{ filemtime(public_path('assets/css/calyx-chat.css')) }}">
@endpush
@section('content')
<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">
            <div class="cx-chat{{ $activeId ? ' is-open' : '' }}" id="cxChat"
                data-thread="{{ route($area . '.chats.single_user_chat') }}"
                data-poll="{{ route($area . '.chats.poll') }}"
                data-send="{{ route($area . '.chats.send_message') }}"
                data-active="{{ $activeId }}"
                data-max-image="{{ $limits['image'] }}" data-max-file="{{ $limits['file'] }}" data-max-audio="{{ $limits['audio'] }}"
                data-tenant="{{ $area === 'tenant' ? 1 : 0 }}">

                {{-- Contacts --}}
                <aside class="cx-chat__side" aria-label="{{ __('Conversations') }}">
                    <header class="cx-chat__side-head">
                        <h1>{{ __('Chats') }}</h1>
                        <span class="cx-chat__total" id="cxChatTotal" hidden></span>
                    </header>
                    <label class="cx-chat__search">
                        <span class="iconify" data-icon="solar:magnifer-linear"></span>
                        <input type="search" id="cxChatSearch" placeholder="{{ $area === 'tenant' ? __('Search') : __('Search tenants or units') }}" autocomplete="off">
                    </label>
                    <div class="cx-chat__filters" role="tablist">
                        <button type="button" class="is-on" data-filter="all" role="tab" aria-selected="true">{{ __('All') }}</button>
                        <button type="button" data-filter="unread" role="tab" aria-selected="false">{{ __('Unread') }}</button>
                    </div>
                    <div class="cx-chat__list" id="cxChatList" role="list">
                        @include('chats.contacts', ['contacts' => $contacts, 'activeId' => $activeId])
                    </div>
                    <p class="cx-chat__nomatch" id="cxChatNoMatch" hidden>{{ __('No chats match.') }}</p>
                </aside>

                {{-- Conversation --}}
                <section class="cx-chat__main" aria-live="polite">
                    <div class="cx-chat__welcome">
                        <div class="cx-chat__welcome-art"><span class="iconify" data-icon="solar:chat-round-dots-bold-duotone"></span></div>
                        <h2>{{ __('Calyx Chats') }}</h2>
                        <p>{{ $area === 'tenant' ? __('Message your landlord, and send photos, documents, voice notes or your location.') : __('Pick a tenant to message. You can send photos, documents, voice notes and locations.') }}</p>
                        <small><span class="iconify" data-icon="solar:lock-keyhole-minimalistic-linear"></span> {{ __('Only you and the person you are talking to can see these messages and files.') }}</small>
                    </div>

                    <div class="cx-chat__conv" id="cxConv">
                        <header class="cx-chat__head">
                            <button type="button" class="cx-chat__icon cx-chat__back" id="cxBack" aria-label="{{ __('Back to chats') }}"><span class="iconify" data-icon="solar:arrow-left-linear"></span></button>
                            <span class="cx-cav" id="cxHeadAvatar"></span>
                            <div class="cx-chat__who">
                                <b id="cxHeadName"></b>
                                <small id="cxHeadStatus"></small>
                            </div>
                            <a class="cx-chat__icon" id="cxHeadProfile" href="#" hidden aria-label="{{ __('Open tenant profile') }}" title="{{ __('Tenant profile') }}"><span class="iconify" data-icon="solar:user-id-linear"></span></a>
                            <button type="button" class="cx-chat__icon" id="cxFindToggle" aria-label="{{ __('Search in chat') }}" title="{{ __('Search in chat') }}"><span class="iconify" data-icon="solar:magnifer-linear"></span></button>
                        </header>
                        <div class="cx-chat__find" id="cxFind" hidden>
                            <span class="iconify" data-icon="solar:magnifer-linear"></span>
                            <input type="search" id="cxFindInput" placeholder="{{ __('Search messages') }}">
                            <span id="cxFindCount"></span>
                            <button type="button" class="cx-chat__icon" id="cxFindUp" aria-label="{{ __('Previous match') }}"><span class="iconify" data-icon="solar:alt-arrow-up-linear"></span></button>
                            <button type="button" class="cx-chat__icon" id="cxFindDown" aria-label="{{ __('Next match') }}"><span class="iconify" data-icon="solar:alt-arrow-down-linear"></span></button>
                            <button type="button" class="cx-chat__icon" id="cxFindClose" aria-label="{{ __('Close search') }}"><span class="iconify" data-icon="solar:close-circle-linear"></span></button>
                        </div>

                        <div class="cx-chat__scroll" id="cxScroll">
                            <div class="cx-chat__older" id="cxOlder" hidden><span class="cx-spin"></span></div>
                            <div class="cx-chat__msgs" id="cxMsgs"></div>
                        </div>
                        <button type="button" class="cx-chat__jump" id="cxJump" hidden aria-label="{{ __('Jump to latest') }}">
                            <span class="iconify" data-icon="solar:alt-arrow-down-linear"></span><span class="cx-chat__jump-n" id="cxJumpN"></span>
                        </button>

                        {{-- Composer --}}
                        <footer class="cx-chat__composer" id="cxComposer">
                            <div class="cx-pop cx-emoji" id="cxEmoji" hidden role="dialog" aria-label="{{ __('Emoji') }}"><div class="cx-emoji__grid" id="cxEmojiGrid"></div></div>
                            <div class="cx-pop cx-attach" id="cxAttach" hidden role="menu">
                                <button type="button" role="menuitem" data-attach="photo"><i style="--c:#8b5cf6"><span class="iconify" data-icon="solar:gallery-wide-bold"></span></i>{{ __('Photos') }}</button>
                                <button type="button" role="menuitem" data-attach="camera"><i style="--c:#ec4899"><span class="iconify" data-icon="solar:camera-bold"></span></i>{{ __('Camera') }}</button>
                                <button type="button" role="menuitem" data-attach="file"><i style="--c:#3b82f6"><span class="iconify" data-icon="solar:document-text-bold"></span></i>{{ __('Document') }}</button>
                                <button type="button" role="menuitem" data-attach="location"><i style="--c:#10b981"><span class="iconify" data-icon="solar:map-point-bold"></span></i>{{ __('Location') }}</button>
                            </div>
                            <input type="file" id="cxPickPhoto" accept="image/jpeg,image/png,image/gif,image/webp" multiple hidden>
                            <input type="file" id="cxPickCamera" accept="image/*" capture="environment" hidden>
                            <input type="file" id="cxPickFile" accept="{{ $limits['fileTypes'] }}" multiple hidden>

                            <div class="cx-chat__bar" id="cxBar">
                                <button type="button" class="cx-chat__icon" id="cxEmojiBtn" aria-label="{{ __('Emoji') }}" aria-expanded="false"><span class="iconify" data-icon="solar:smile-circle-linear"></span></button>
                                <button type="button" class="cx-chat__icon cx-chat__clip" id="cxAttachBtn" aria-label="{{ __('Attach') }}" aria-expanded="false"><span class="iconify" data-icon="solar:paperclip-linear"></span></button>
                                <textarea id="cxInput" rows="1" placeholder="{{ __('Type a message') }}" aria-label="{{ __('Message') }}" maxlength="4000"></textarea>
                            </div>
                            <div class="cx-chat__rec" id="cxRec" hidden>
                                <button type="button" class="cx-chat__icon cx-chat__rec-bin" id="cxRecCancel" aria-label="{{ __('Discard voice note') }}"><span class="iconify" data-icon="solar:trash-bin-trash-linear"></span></button>
                                <span class="cx-chat__rec-dot"></span>
                                <span class="cx-chat__rec-time" id="cxRecTime">0:00</span>
                                <span class="cx-chat__rec-wave" id="cxRecWave"></span>
                            </div>
                            <button type="button" class="cx-chat__send is-mic" id="cxSend" aria-label="{{ __('Record voice note') }}">
                                <span class="iconify i-mic" data-icon="solar:microphone-3-bold"></span>
                                <span class="iconify i-send" data-icon="solar:plain-3-bold"></span>
                            </button>
                        </footer>
                        <div class="cx-chat__drop" id="cxDrop"><span class="iconify" data-icon="solar:upload-minimalistic-bold-duotone"></span>{{ __('Drop to send') }}</div>
                    </div>
                </section>

                {{-- Photo / document preview --}}
                <div class="cx-sheet" id="cxPreview" hidden role="dialog" aria-modal="true" aria-labelledby="cxPreviewTitle">
                    <div class="cx-sheet__card">
                        <header class="cx-sheet__head">
                            <button type="button" class="cx-chat__icon" data-close aria-label="{{ __('Close') }}"><span class="iconify" data-icon="solar:close-circle-linear"></span></button>
                            <h3 id="cxPreviewTitle"></h3>
                        </header>
                        <div class="cx-sheet__stage" id="cxPreviewStage"></div>
                        <div class="cx-sheet__thumbs" id="cxPreviewThumbs"></div>
                        <footer class="cx-sheet__foot">
                            <input type="text" id="cxCaption" maxlength="1000" placeholder="{{ __('Add a caption') }}">
                            <button type="button" class="cx-chat__send" id="cxPreviewSend" aria-label="{{ __('Send') }}"><span class="iconify" data-icon="solar:plain-3-bold"></span></button>
                        </footer>
                    </div>
                </div>

                {{-- Location --}}
                <div class="cx-sheet" id="cxLocation" hidden role="dialog" aria-modal="true" aria-labelledby="cxLocationTitle">
                    <div class="cx-sheet__card is-narrow">
                        <header class="cx-sheet__head">
                            <button type="button" class="cx-chat__icon" data-close aria-label="{{ __('Close') }}"><span class="iconify" data-icon="solar:close-circle-linear"></span></button>
                            <h3 id="cxLocationTitle">{{ __('Send your location') }}</h3>
                        </header>
                        <div class="cx-loc" id="cxLocBody">
                            <div class="cx-loc__map cx-map" id="cxLocMap"><span class="cx-map__pin"></span></div>
                            <p class="cx-loc__state" id="cxLocState"></p>
                            <label class="cx-loc__label">
                                <span>{{ __('Note (optional)') }}</span>
                                <input type="text" id="cxLocLabel" maxlength="120" placeholder="{{ __('e.g. Gate 2, next to the guard house') }}">
                            </label>
                        </div>
                        <footer class="cx-sheet__foot">
                            <button type="button" class="cx-loc__retry" id="cxLocRetry" hidden><span class="iconify" data-icon="solar:refresh-linear"></span> {{ __('Try again') }}</button>
                            <button type="button" class="cx-loc__send" id="cxLocSend" disabled><span class="iconify" data-icon="solar:map-point-bold"></span> {{ __('Send this location') }}</button>
                        </footer>
                        <span class="cx-map__credit">© OpenStreetMap</span>
                    </div>
                </div>

                {{-- Photo viewer --}}
                <div class="cx-viewer" id="cxViewer" hidden role="dialog" aria-modal="true" aria-label="{{ __('Photo') }}">
                    <header>
                        <span id="cxViewerInfo"></span>
                        <a class="cx-chat__icon" id="cxViewerDl" href="#" aria-label="{{ __('Download') }}"><span class="iconify" data-icon="solar:download-minimalistic-linear"></span></a>
                        <button type="button" class="cx-chat__icon" data-close aria-label="{{ __('Close') }}"><span class="iconify" data-icon="solar:close-circle-linear"></span></button>
                    </header>
                    <button type="button" class="cx-viewer__nav is-prev" id="cxViewerPrev" aria-label="{{ __('Previous photo') }}"><span class="iconify" data-icon="solar:alt-arrow-left-linear"></span></button>
                    <img id="cxViewerImg" alt="">
                    <button type="button" class="cx-viewer__nav is-next" id="cxViewerNext" aria-label="{{ __('Next photo') }}"><span class="iconify" data-icon="solar:alt-arrow-right-linear"></span></button>
                    <p id="cxViewerCaption"></p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('script')
    <script src="{{ asset('assets/js/custom/chat.js') }}?v={{ filemtime(public_path('assets/js/custom/chat.js')) }}"></script>
@endpush
