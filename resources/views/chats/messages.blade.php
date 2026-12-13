@php
    use App\Models\Chat;
    use App\Services\ChatService;
    $me = (new ChatService())->meId();
    $day = $lastDay;
@endphp
@foreach ($chats as $chat)
    @php
        $at = ChatService::local($chat->created_at);
        $thisDay = $at->format('Y-m-d');
        $out = (int) $chat->sender_id === $me;
        $text = $chat->plainText();
        $fileUrl = $chat->file_path ? route($area . '.chats.file', $chat->id) : null;
    @endphp
    @if ($thisDay !== $day)
        <div class="cx-day" data-day="{{ $thisDay }}"><span>{{ ChatService::dayLabel($at) }}</span></div>
        @php $day = $thisDay; @endphp
    @endif
    <div class="cx-msg {{ $out ? 'is-out' : 'is-in' }} is-{{ $chat->type ?: 'text' }}" data-id="{{ $chat->id }}" data-day="{{ $thisDay }}" data-from="{{ $chat->sender_id }}">
        <div class="cx-msg__bubble">
            @switch($chat->type)
                @case(Chat::TYPE_IMAGE)
                    <a class="cx-msg__photo" href="{{ $fileUrl }}" data-download="{{ $fileUrl }}?download=1" aria-label="{{ __('Open photo') }}"
                        @if ($chat->file_width && $chat->file_height) style="aspect-ratio: {{ $chat->file_width }} / {{ $chat->file_height }}" @endif>
                        <img src="{{ $fileUrl }}" alt="{{ $text ?: __('Photo') }}" loading="lazy">
                    </a>
                    @break
                @case(Chat::TYPE_FILE)
                    @php $kind = ChatService::fileKind($chat->file_name); @endphp
                    <a class="cx-msg__doc" href="{{ $fileUrl }}?download=1" download>
                        <span class="cx-msg__doc-ic is-{{ $kind }}">{{ strtoupper(pathinfo($chat->file_name, PATHINFO_EXTENSION) ?: 'FILE') }}</span>
                        <span class="cx-msg__doc-body">
                            <b>{{ $chat->file_name }}</b>
                            <small>{{ $chat->sizeLabel() }}</small>
                        </span>
                        <span class="cx-msg__doc-dl iconify" data-icon="solar:download-minimalistic-bold"></span>
                    </a>
                    @break
                @case(Chat::TYPE_AUDIO)
                    <div class="cx-voice" data-src="{{ $fileUrl }}" data-duration="{{ (int) $chat->duration }}">
                        <button type="button" class="cx-voice__play" aria-label="{{ __('Play voice note') }}">
                            <span class="iconify i-play" data-icon="solar:play-bold"></span>
                            <span class="iconify i-pause" data-icon="solar:pause-bold"></span>
                        </button>
                        <span class="cx-voice__track"><span class="cx-voice__bar"></span><span class="cx-voice__knob"></span></span>
                        <span class="cx-voice__time">{{ Chat::clock((int) $chat->duration) }}</span>
                        <span class="cx-voice__mic iconify" data-icon="solar:microphone-3-bold"></span>
                    </div>
                    @break
                @case(Chat::TYPE_LOCATION)
                    <a class="cx-msg__map" href="https://www.google.com/maps/search/?api=1&amp;query={{ $chat->latitude }},{{ $chat->longitude }}" target="_blank" rel="noopener noreferrer" aria-label="{{ __('Open location in maps') }}">
                        <span class="cx-map" aria-hidden="true">
                            @foreach (ChatService::mapTiles($chat->latitude, $chat->longitude) as [$src, $x, $y])
                                <img src="{{ $src }}" style="left: {{ $x }}px; top: {{ $y }}px" alt="" loading="lazy" referrerpolicy="strict-origin-when-cross-origin">
                            @endforeach
                            <span class="cx-map__pin"></span>
                        </span>
                        <span class="cx-msg__place">
                            <b>{{ $chat->location_label ?: __('Shared location') }}</b>
                            <small>{{ number_format($chat->latitude, 5) }}, {{ number_format($chat->longitude, 5) }} · {{ __('Open in Maps') }}</small>
                        </span>
                    </a>
                    <span class="cx-map__credit">© OpenStreetMap</span>
                    @break
            @endswitch
            @if ($text !== '' && $chat->type !== Chat::TYPE_LOCATION)
                <div class="cx-msg__text">{!! ChatService::formatText($text) !!}<span class="cx-msg__spacer"></span></div>
            @endif
            <span class="cx-msg__meta">
                <time datetime="{{ $at->toIso8601String() }}" title="{{ $at->translatedFormat('j F Y, H:i') }}">{{ $at->format('H:i') }}</time>
                @if ($out)
                    <svg class="cx-ticks{{ $chat->is_seen ? ' is-seen' : '' }}" viewBox="0 0 18 12" aria-label="{{ $chat->is_seen ? __('Read') : __('Sent') }}"><path class="t1" d="M1 6.5l3.2 3.2L11 2.5"/><path class="t2" d="M6.6 9.7L7.2 10.3 14 3"/></svg>
                @endif
            </span>
        </div>
    </div>
@endforeach
