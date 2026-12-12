{{-- Language picker: shows the current language code instead of an uploaded flag image. --}}
@php
    $cxLang = selectedLanguage();
    $cxLangs = languages();
    $cxLangEnd = ($cxLang->rtl ?? 0) == 1 ? 'dropdown-menu-start' : 'dropdown-menu-end';
@endphp
<div class="dropdown d-inline-block cx-lang">
    <button type="button" class="header-item cx-lang__btn" id="page-header-languages-dropdown"
        data-bs-toggle="dropdown" aria-expanded="false" title="{{ __('Language') }}">
        <span class="iconify" data-icon="solar:global-linear"></span>
        <span class="cx-lang__code">{{ strtoupper($cxLang->code ?? 'en') }}</span>
    </button>
    <div class="dropdown-menu {{ $cxLangEnd }} cx-menu cx-lang__menu" aria-labelledby="page-header-languages-dropdown">
        <div class="cx-menu__title">{{ __('Language') }}</div>
        <div class="cx-lang__list">
            @foreach ($cxLangs as $language)
                @php $cxIsCurrent = ($cxLang->code ?? 'en') === $language->code; @endphp
                <a href="{{ route('local', $language->code) }}"
                    class="cx-menu__item {{ $cxIsCurrent ? 'is-current' : '' }}" lang="{{ $language->code }}"
                    @if ($cxIsCurrent) aria-current="true" @endif>
                    <span class="cx-lang__tag">{{ strtoupper($language->code) }}</span>
                    <span class="flex-grow-1">{{ $language->name }}</span>
                    @if ($cxIsCurrent)
                        <span class="iconify cx-lang__tick" data-icon="solar:check-circle-bold"></span>
                    @endif
                </a>
            @endforeach
        </div>
    </div>
</div>
