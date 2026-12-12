@php
    $cxIsAdmin = $scope === 'admin';
@endphp
<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">
            <div class="page-content-wrapper bg-white p-30 radius-20 cx-ai">
                <header class="cx-ai-head">
                    <div>
                        <h3 class="cx-ai-head__title">
                            <span class="iconify" data-icon="solar:magic-stick-3-bold-duotone"></span>{{ __('AI Insights') }}
                        </h3>
                        <p class="cx-muted mb-0">
                            {{ $cxIsAdmin ? __('A read on the whole platform: owners, subscriptions and how Calyx is used.') : __('A read on your portfolio: rent, vacancies, costs and maintenance.') }}
                        </p>
                    </div>
                    @if ($ready)
                        <span class="cx-ai-model" title="{{ __('Provider and model') }}">
                            <span class="cx-ai-model__dot"></span>{{ $providerName }} · {{ \Illuminate\Support\Str::afterLast($model, '/') }}
                        </span>
                    @endif
                </header>

                @if (!$ready)
                    <div class="cx-empty cx-ai-off">
                        <span class="iconify" data-icon="solar:magic-stick-3-bold-duotone"></span>
                        <h5>{{ __('AI is not set up yet') }}</h5>
                        @if ($cxIsAdmin)
                            <p>{{ __('Choose a provider, model and API key, then turn AI on.') }}</p>
                            <a href="{{ route('admin.setting.ai.setting') }}" class="cx-btn cx-btn--primary">
                                <span class="iconify" data-icon="solar:settings-linear"></span>{{ __('Open AI settings') }}
                            </a>
                        @else
                            <p>{{ __('Your Calyx administrator needs to turn AI on before insights are available.') }}</p>
                        @endif
                    </div>
                @else
                    <div class="cx-ai-grid">
                        <section class="cx-panel cx-ai-report-panel" aria-labelledby="cxAiReportTitle">
                            <div class="cx-panel__head">
                                <div>
                                    <h4 class="cx-panel__title" id="cxAiReportTitle">{{ $cxIsAdmin ? __('Platform report') : __('Portfolio report') }}</h4>
                                    <span class="cx-muted small" id="cxAiStamp">
                                        @if ($report)
                                            {{ __('Updated :t', ['t' => $report['generated_human']]) }}
                                        @else
                                            {{ __('Not generated yet') }}
                                        @endif
                                    </span>
                                </div>
                                <button type="button" class="cx-btn {{ $report ? 'cx-btn--ghost' : 'cx-btn--primary' }}" id="cxAiRefresh">
                                    <span class="iconify" data-icon="solar:refresh-linear"></span>
                                    <span>{{ $report ? __('Refresh') : __('Generate report') }}</span>
                                </button>
                            </div>
                            <div class="cx-ai-report" id="cxAiReport" aria-live="polite">
                                @if ($report)
                                    {!! $report['html'] !!}
                                @else
                                    <div class="cx-ai-placeholder">
                                        <p>{{ __('Generate a report to see what needs your attention, how the money is moving and what to do next.') }}</p>
                                    </div>
                                @endif
                            </div>
                        </section>

                        <section class="cx-panel cx-ai-chat" aria-labelledby="cxAiChatTitle">
                            <div class="cx-panel__head">
                                <h4 class="cx-panel__title" id="cxAiChatTitle">{{ __('Ask a question') }}</h4>
                                <button type="button" class="cx-link small d-none" id="cxAiClear">{{ __('Clear') }}</button>
                            </div>
                            <div class="cx-ai-thread" id="cxAiThread" aria-live="polite">
                                <div class="cx-ai-suggest" id="cxAiSuggest">
                                    @foreach ($suggestions as $s)
                                        <button type="button" class="cx-ai-chipq">{{ $s }}</button>
                                    @endforeach
                                </div>
                            </div>
                            <form class="cx-ai-form" id="cxAiForm">
                                <label for="cxAiQuestion" class="visually-hidden">{{ __('Your question') }}</label>
                                <textarea id="cxAiQuestion" rows="2" maxlength="1000" required
                                    placeholder="{{ $cxIsAdmin ? __('Ask about owners, packages or revenue…') : __('Ask about your properties, rent or costs…') }}"></textarea>
                                <button type="submit" class="cx-btn cx-btn--primary" id="cxAiSend" aria-label="{{ __('Send') }}">
                                    <span class="iconify" data-icon="solar:plain-bold"></span>
                                </button>
                            </form>
                            <p class="cx-ai-note">{{ __('Answers are written by AI from your Calyx figures. Check important numbers before acting on them.') }}</p>
                        </section>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

@if ($ready)
    @push('script')
        <script>
            (function () {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';
                const T = {
                    thinking: @json(__('Thinking… large models can take up to a minute.')),
                    writing: @json(__('Writing your report… this can take up to a minute.')),
                    updated: @json(__('Updated :t')),
                    refresh: @json(__('Refresh')),
                    failed: @json(__('Something went wrong')),
                    timeout: @json(__('The AI took too long to answer. Try again.')),
                    you: @json(__('You')),
                    ai: @json(__('Calyx AI')),
                };

                async function post(url, body) {
                    const ctrl = new AbortController();
                    const timer = setTimeout(() => ctrl.abort(), 170000);
                    try {
                        const res = await fetch(url, {
                            method: 'POST', signal: ctrl.signal,
                            headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json'},
                            body: JSON.stringify(body || {})
                        });
                        let json = {};
                        try { json = await res.json(); } catch (e) { throw new Error(T.timeout); }
                        if (!res.ok || json.status === false) {
                            const first = json.errors ? Object.values(json.errors)[0][0] : null;
                            throw new Error(first || json.message || T.failed);
                        }
                        return json;
                    } catch (e) {
                        if (e.name === 'AbortError') throw new Error(T.timeout);
                        throw e;
                    } finally {
                        clearTimeout(timer);
                    }
                }

                /* Report */
                const reportBtn = document.getElementById('cxAiRefresh');
                const reportBox = document.getElementById('cxAiReport');
                const stamp = document.getElementById('cxAiStamp');
                reportBtn.addEventListener('click', async () => {
                    const before = reportBox.innerHTML;
                    reportBtn.disabled = true;
                    reportBtn.classList.add('is-busy');
                    reportBox.innerHTML = '<div class="cx-ai-loading"><span></span><span></span><span></span><p>' + T.writing + '</p></div>';
                    try {
                        const json = await post(@json($routes['report']), {refresh: true});
                        reportBox.innerHTML = json.data.html;
                        stamp.textContent = T.updated.replace(':t', json.data.generated_human);
                        reportBtn.classList.remove('cx-btn--primary');
                        reportBtn.classList.add('cx-btn--ghost');
                        reportBtn.querySelector('span:last-child').textContent = T.refresh;
                    } catch (e) {
                        reportBox.innerHTML = before;
                        toastr.error(e.message);
                    } finally {
                        reportBtn.disabled = false;
                        reportBtn.classList.remove('is-busy');
                    }
                });

                /* Chat */
                const thread = document.getElementById('cxAiThread');
                const form = document.getElementById('cxAiForm');
                const input = document.getElementById('cxAiQuestion');
                const send = document.getElementById('cxAiSend');
                const suggest = document.getElementById('cxAiSuggest');
                const clear = document.getElementById('cxAiClear');
                let history = [];

                function bubble(role, html, isText) {
                    const el = document.createElement('div');
                    el.className = 'cx-ai-msg cx-ai-msg--' + role;
                    const who = document.createElement('span');
                    who.className = 'cx-ai-msg__who';
                    who.textContent = role === 'user' ? T.you : T.ai;
                    const body = document.createElement('div');
                    body.className = 'cx-ai-msg__body';
                    if (isText) body.textContent = html; else body.innerHTML = html;
                    el.append(who, body);
                    thread.appendChild(el);
                    thread.scrollTop = thread.scrollHeight;
                    return body;
                }

                async function ask(question) {
                    question = question.trim();
                    if (!question) return;
                    suggest.classList.add('d-none');
                    clear.classList.remove('d-none');
                    bubble('user', question, true);
                    const pending = bubble('ai', '<div class="cx-ai-loading cx-ai-loading--sm"><span></span><span></span><span></span><p>' + T.thinking + '</p></div>');
                    input.value = '';
                    send.disabled = true;
                    try {
                        const json = await post(@json($routes['ask']), {question, history: history.slice(-8)});
                        pending.innerHTML = json.data.html;
                        history.push({role: 'user', content: question}, {role: 'assistant', content: json.data.text.slice(0, 4000)});
                    } catch (e) {
                        pending.closest('.cx-ai-msg').classList.add('is-error');
                        pending.textContent = e.message;
                    } finally {
                        send.disabled = false;
                        input.focus();
                        thread.scrollTop = thread.scrollHeight;
                    }
                }

                form.addEventListener('submit', e => { e.preventDefault(); ask(input.value); });
                input.addEventListener('keydown', e => {
                    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); }
                });
                suggest.querySelectorAll('.cx-ai-chipq').forEach(b => b.addEventListener('click', () => ask(b.textContent)));
                clear.addEventListener('click', () => {
                    history = [];
                    thread.querySelectorAll('.cx-ai-msg').forEach(m => m.remove());
                    suggest.classList.remove('d-none');
                    clear.classList.add('d-none');
                });
            })();
        </script>
    @endpush
@endif
