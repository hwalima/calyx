@php
    $mine = $author && (int) $author->id === (int) auth()->id();
    $side = $author && (int) $author->role === USER_ROLE_TENANT ? 'tenant' : 'landlord';
    $local = \App\Services\ChatService::local($at);
    $images = $files->filter(fn ($f) => \App\Services\TicketService::isImage($f->file_name));
    $docs = $files->reject(fn ($f) => \App\Services\TicketService::isImage($f->file_name));
@endphp
<li class="cx-tk-post is-{{ $side }}{{ $mine ? ' is-mine' : '' }}{{ $first ? ' is-first' : '' }}" @if (!empty($last)) id="latest" @endif>
    <span class="cx-tk-post__av" aria-hidden="true">{{ \App\Services\TicketService::initials($authorName) }}</span>
    <div class="cx-tk-post__card">
        <div class="cx-tk-post__head">
            <b>{{ $mine ? __('You') : $authorName }}</b>
            @if ($author)<span class="cx-tk-post__role">{{ \App\Services\TicketService::roleLabel($author->role) }}</span>@endif
            <time datetime="{{ $local->toIso8601String() }}" title="{{ $local->translatedFormat('j M Y, H:i') }}">{{ \App\Services\TicketService::when($at) }}{{ $local->isToday() ? '' : ', ' . $local->format('H:i') }}</time>
        </div>
        @if (trim((string) $body) !== '')
            <div class="cx-tk-post__body">{!! \App\Services\ChatService::formatText($body) !!}</div>
        @endif
        @if ($images->count())
            <div class="cx-tk-post__photos">
                @foreach ($images as $file)
                    <a href="{{ $file->FileUrl }}" target="_blank" rel="noopener" class="cx-tk-photo"><img src="{{ $file->FileUrl }}" alt="{{ __('Attached photo') }}" loading="lazy"></a>
                @endforeach
            </div>
        @endif
        @if ($docs->count())
            <div class="cx-tk-post__docs">
                @foreach ($docs as $file)
                    <a href="{{ $file->FileUrl }}" target="_blank" rel="noopener" class="cx-tk-doc" download>
                        <span class="cx-tk-doc__ic">{{ strtoupper(pathinfo($file->file_name, PATHINFO_EXTENSION)) }}</span>
                        <span>{{ __('Download') }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</li>
