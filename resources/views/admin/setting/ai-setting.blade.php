@extends('admin.layouts.app')

@section('content')
    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">
                <div class="page-content-wrapper bg-white p-30 radius-20">
                    <div class="row">
                        <div class="col-12">
                            <div
                                class="page-title-box d-sm-flex align-items-center justify-content-between border-bottom mb-20">
                                <div class="page-title-left">
                                    <h3 class="mb-sm-0">{{ __('Settings') }}</h3>
                                </div>
                                <div class="page-title-right">
                                    <ol class="breadcrumb mb-0">
                                        <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ __('Dashboard') }}</a></li>
                                        <li class="breadcrumb-item"><a href="#">{{ __('Settings') }}</a></li>
                                        <li class="breadcrumb-item active" aria-current="page">{{ $pageTitle }}</li>
                                    </ol>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="settings-page-layout-wrap position-relative">
                        <div class="row">
                            @include('admin.setting.sidebar')
                            <div class="col-md-12 col-lg-8 col-xxl-9">
                                <div class="account-settings-rightside bg-off-white theme-border radius-4 p-25">
                                    <div class="account-settings-title border-bottom mb-20 pb-20 d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                        <div>
                                            <h4 class="mb-1">{{ __('AI') }}</h4>
                                            <p class="cx-muted mb-0">{{ __('Choose the AI provider and model that power insights for owners and admins, and language translation.') }}</p>
                                        </div>
                                        <span class="cx-chip {{ $enabled && $maskedKey ? 'cx-chip--green' : 'cx-chip--red' }}">
                                            {{ $enabled && $maskedKey ? __('On') : __('Off') }}
                                        </span>
                                    </div>

                                    @if ($errors->any())
                                        <div class="alert alert-danger">
                                            @foreach ($errors->all() as $error)
                                                <div>{{ $error }}</div>
                                            @endforeach
                                        </div>
                                    @endif

                                    <form action="{{ route('admin.setting.ai.update') }}" method="post" id="cxAiForm" autocomplete="off">
                                        @csrf
                                        <div class="settings-inner-box bg-white theme-border radius-4 mb-25">
                                            <div class="settings-inner-box-fields p-20 pb-0">
                                                <div class="row">
                                                    <div class="col-12 mb-25">
                                                        <div class="form-check form-switch cx-switch">
                                                            <input class="form-check-input" type="checkbox" role="switch" id="ai_enabled"
                                                                name="ai_enabled" value="1" @checked(old('ai_enabled', $enabled))>
                                                            <label class="form-check-label color-heading font-medium" for="ai_enabled">
                                                                {{ __('Turn on AI features') }}
                                                            </label>
                                                        </div>
                                                    </div>

                                                    <div class="col-xl-6 mb-25">
                                                        <label class="label-text-title color-heading font-medium mb-2" for="ai_provider">{{ __('Provider') }}</label>
                                                        <select name="ai_provider" id="ai_provider" class="form-select">
                                                            @foreach ($providers as $key => $p)
                                                                <option value="{{ $key }}" data-model="{{ $p['default_model'] }}"
                                                                    data-hint="{{ $p['key_hint'] }}" @selected(old('ai_provider', $provider) === $key)>
                                                                    {{ $p['name'] }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </div>

                                                    <div class="col-xl-6 mb-25" id="cxAiBaseUrlWrap">
                                                        <label class="label-text-title color-heading font-medium mb-2" for="ai_base_url">{{ __('API address') }}</label>
                                                        <input type="url" name="ai_base_url" id="ai_base_url" class="form-control"
                                                            value="{{ old('ai_base_url', $baseUrl) }}" placeholder="https://example.com/v1">
                                                        <small class="cx-muted">{{ __('The address that ends in /v1. It must accept OpenAI-style requests.') }}</small>
                                                    </div>

                                                    <div class="col-xl-6 mb-25">
                                                        <label class="label-text-title color-heading font-medium mb-2" for="ai_api_key">{{ __('API key') }}</label>
                                                        <input type="password" name="ai_api_key" id="ai_api_key" class="form-control"
                                                            autocomplete="new-password" spellcheck="false"
                                                            placeholder="{{ $maskedKey ? __('Saved key :k — type to replace', ['k' => $maskedKey]) : __('Paste your key') }}">
                                                        @if ($maskedKey)
                                                            <div class="form-check mt-2">
                                                                <input class="form-check-input" type="checkbox" value="1" id="ai_remove_key" name="ai_remove_key">
                                                                <label class="form-check-label cx-muted" for="ai_remove_key">{{ __('Remove the saved key') }}</label>
                                                            </div>
                                                        @else
                                                            <small class="cx-muted">{{ __('Stored encrypted. It is never shown again after saving.') }}</small>
                                                        @endif
                                                    </div>

                                                    <div class="col-xl-6 mb-25">
                                                        <label class="label-text-title color-heading font-medium mb-2" for="ai_model">{{ __('Model') }}</label>
                                                        <div class="input-group">
                                                            <input type="text" name="ai_model" id="ai_model" class="form-control" list="cxAiModels"
                                                                value="{{ old('ai_model', $model) }}" spellcheck="false" required>
                                                            <button type="button" class="cx-btn cx-btn--ghost" id="cxAiLoadModels">
                                                                <span class="iconify" data-icon="solar:refresh-linear"></span>{{ __('Load models') }}
                                                            </button>
                                                        </div>
                                                        <datalist id="cxAiModels"></datalist>
                                                        <small class="cx-muted" id="cxAiModelsNote">{{ __('Type a model id, or load the list from the provider and pick one.') }}</small>
                                                    </div>

                                                    <div class="col-xl-6 mb-25">
                                                        <label class="label-text-title color-heading font-medium mb-2" for="ai_max_tokens">{{ __('Longest answer (tokens)') }}</label>
                                                        <input type="number" name="ai_max_tokens" id="ai_max_tokens" class="form-control"
                                                            min="200" max="8000" step="100" value="{{ old('ai_max_tokens', $maxTokens) }}">
                                                        <small class="cx-muted">{{ __('Higher allows fuller reports but costs more and takes longer.') }}</small>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="d-flex gap-2 flex-wrap align-items-center">
                                            <button type="submit" class="cx-btn cx-btn--primary">
                                                <span class="iconify" data-icon="solar:diskette-linear"></span>{{ __('Save settings') }}
                                            </button>
                                            <button type="button" class="cx-btn cx-btn--ghost" id="cxAiTest" @disabled(!$maskedKey)>
                                                <span class="iconify" data-icon="solar:plug-circle-linear"></span>{{ __('Test connection') }}
                                            </button>
                                            <span class="cx-muted small">{{ __('Testing uses the saved settings.') }}</span>
                                        </div>
                                        <div class="cx-ai-test mt-3 d-none" id="cxAiTestResult" role="status"></div>
                                    </form>

                                    <div class="cx-ai-privacy mt-4">
                                        <span class="iconify" data-icon="solar:shield-check-linear"></span>
                                        <p class="mb-0">{{ __('Only totals are sent to the provider: counts, sums and dates. Names, emails and phone numbers of tenants and owners are not sent.') }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        (function () {
            const provider = document.getElementById('ai_provider');
            const baseWrap = document.getElementById('cxAiBaseUrlWrap');
            const model = document.getElementById('ai_model');
            const keyInput = document.getElementById('ai_api_key');
            const list = document.getElementById('cxAiModels');
            const note = document.getElementById('cxAiModelsNote');
            const token = document.querySelector('#cxAiForm input[name=_token]').value;
            let lastProvider = provider.value;

            function syncProvider() {
                const opt = provider.selectedOptions[0];
                baseWrap.classList.toggle('d-none', provider.value !== 'custom');
                if (provider.value !== lastProvider) {
                    model.value = opt.dataset.model || '';
                    list.innerHTML = '';
                    lastProvider = provider.value;
                }
                if (!keyInput.placeholder.includes('••••') && opt.dataset.hint) {
                    keyInput.placeholder = opt.dataset.hint;
                }
            }
            provider.addEventListener('change', syncProvider);
            syncProvider();

            async function post(url, body) {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'Content-Type': 'application/json'},
                    body: JSON.stringify(body || {})
                });
                let json = {};
                try { json = await res.json(); } catch (e) { json = {message: '{{ __('The server did not answer in time.') }}'}; }
                if (!res.ok || json.status === false || json.status === undefined && !res.ok) {
                    throw new Error(json.message || '{{ __('Something went wrong') }}');
                }
                return json;
            }

            function busy(btn, on) {
                btn.disabled = on;
                btn.classList.toggle('is-busy', on);
            }

            document.getElementById('cxAiLoadModels').addEventListener('click', async function () {
                busy(this, true);
                try {
                    const json = await post('{{ route('admin.setting.ai.models') }}', {
                        provider: provider.value,
                        base_url: document.getElementById('ai_base_url').value || null,
                        api_key: keyInput.value || null
                    });
                    list.innerHTML = '';
                    json.data.models.forEach(id => {
                        const o = document.createElement('option');
                        o.value = id;
                        list.appendChild(o);
                    });
                    note.textContent = json.message + ' — {{ __('click the model box to choose') }}';
                    toastr.success(json.message);
                } catch (e) {
                    toastr.error(e.message);
                } finally {
                    busy(this, false);
                }
            });

            const out = document.getElementById('cxAiTestResult');
            document.getElementById('cxAiTest').addEventListener('click', async function () {
                busy(this, true);
                out.className = 'cx-ai-test mt-3';
                out.textContent = '{{ __('Asking the model… large models can take up to a minute.') }}';
                try {
                    const json = await post('{{ route('admin.setting.ai.test') }}');
                    out.classList.add('is-ok');
                    out.textContent = json.message + ': “' + json.data.reply + '”';
                } catch (e) {
                    out.classList.add('is-error');
                    out.textContent = e.message;
                } finally {
                    busy(this, false);
                }
            });
        })();
    </script>
@endpush
