@php
    $tillyUser = auth()->user();
    $tillyOn = $tillyUser && \App\Services\TillyService::availableFor($tillyUser);
@endphp
@if ($tillyOn)
    @php $tilly = app(\App\Services\TillyService::class); @endphp
    <div class="cx-tilly" id="cxTilly" data-url="{{ route('tilly.ask') }}" data-key="cx-tilly-{{ $tillyUser->id }}-{{ $tillyUser->role }}">
        <section class="cx-tilly__panel" id="cxTillyPanel" role="dialog" aria-modal="false" aria-labelledby="cxTillyTitle" hidden>
            <header class="cx-tilly__head">
                <span class="cx-tilly__mark" aria-hidden="true">@include('common.layouts.tilly-mark')</span>
                <div class="cx-tilly__who">
                    <h2 id="cxTillyTitle">Tilly</h2>
                    <p>{{ __('Your Calyx assistant') }}</p>
                </div>
                <button type="button" class="cx-tilly__icon" id="cxTillyClear" title="{{ __('Start a new conversation') }}" aria-label="{{ __('Start a new conversation') }}">
                    <span class="iconify" data-icon="solar:refresh-linear"></span>
                </button>
                <button type="button" class="cx-tilly__icon" id="cxTillyClose" title="{{ __('Close') }}" aria-label="{{ __('Close') }}">
                    <span class="iconify" data-icon="solar:close-circle-linear"></span>
                </button>
            </header>

            <div class="cx-tilly__thread" id="cxTillyThread" aria-live="polite">
                <div class="cx-tilly__msg cx-tilly__msg--ai">
                    <div class="cx-tilly__bubble">{{ $tilly->greeting($tillyUser) }}</div>
                </div>
                <div class="cx-tilly__chips" id="cxTillyChips">
                    @foreach ($tilly->suggestions($tillyUser) as $q)
                        <button type="button" class="cx-tilly__chip">{{ $q }}</button>
                    @endforeach
                </div>
            </div>

            <form class="cx-tilly__form" id="cxTillyForm">
                <label for="cxTillyInput" class="visually-hidden">{{ __('Message Tilly') }}</label>
                <textarea id="cxTillyInput" rows="1" maxlength="1000" placeholder="{{ __('Ask Tilly anything…') }}"></textarea>
                <button type="submit" class="cx-tilly__send" aria-label="{{ __('Send') }}">
                    <span class="iconify" data-icon="solar:plain-bold"></span>
                </button>
            </form>
            <p class="cx-tilly__note">{{ __('Tilly can make mistakes. Check important details.') }}</p>
        </section>

        <button type="button" class="cx-tilly__launcher" id="cxTillyLauncher" aria-controls="cxTillyPanel" aria-expanded="false">
            <span class="cx-tilly__mark" aria-hidden="true">@include('common.layouts.tilly-mark')</span>
            <span class="cx-tilly__label">{{ __('Ask Tilly') }}</span>
        </button>
    </div>

    <script>
        (function () {
            var root = document.getElementById('cxTilly');
            var panel = document.getElementById('cxTillyPanel');
            var launcher = document.getElementById('cxTillyLauncher');
            var thread = document.getElementById('cxTillyThread');
            var chips = document.getElementById('cxTillyChips');
            var form = document.getElementById('cxTillyForm');
            var input = document.getElementById('cxTillyInput');
            var storeKey = root.dataset.key;
            var token = document.querySelector('meta[name="csrf-token"]').content;
            var busy = false;
            var state = { open: false, turns: [] };
            var thinkingText = @json(__('Tilly is thinking'));
            var failText = @json(__('Tilly could not answer just now. Please try again.'));

            try { state = Object.assign(state, JSON.parse(sessionStorage.getItem(storeKey) || '{}')); } catch (e) {}
            function save() { try { sessionStorage.setItem(storeKey, JSON.stringify(state)); } catch (e) {} }

            function scrollDown() { thread.scrollTop = thread.scrollHeight; }

            function addMessage(role, html, isText) {
                var msg = document.createElement('div');
                msg.className = 'cx-tilly__msg cx-tilly__msg--' + (role === 'user' ? 'user' : 'ai');
                var bubble = document.createElement('div');
                bubble.className = 'cx-tilly__bubble';
                if (isText) { bubble.textContent = html; } else { bubble.innerHTML = html; }
                msg.appendChild(bubble);
                thread.appendChild(msg);
                return msg;
            }

            function render() {
                state.turns.forEach(function (t) { addMessage(t.role, t.role === 'user' ? t.content : t.html, t.role === 'user'); });
                chips.hidden = state.turns.length > 0;
                scrollDown();
            }

            function setOpen(open, focus) {
                state.open = open;
                panel.hidden = !open;
                root.classList.toggle('is-open', open);
                launcher.setAttribute('aria-expanded', open ? 'true' : 'false');
                save();
                if (open) { scrollDown(); if (focus) input.focus(); }
                else if (focus) { launcher.focus(); }
            }

            function ask(question) {
                question = (question || '').trim();
                if (!question || busy) return;
                busy = true;
                chips.hidden = true;
                addMessage('user', question, true);
                var waiting = addMessage('ai', '<span class="cx-tilly__dots" role="status"><i></i><i></i><i></i><em class="visually-hidden">' + thinkingText + '</em></span>');
                scrollDown();
                input.value = '';
                input.style.height = '';

                var history = state.turns.map(function (t) { return { role: t.role, content: t.content }; });
                var controller = new AbortController();
                var timer = setTimeout(function () { controller.abort(); }, 170000);

                fetch(root.dataset.url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ question: question, history: history }),
                    signal: controller.signal
                }).then(function (r) {
                    return r.json().catch(function () { return { status: false }; });
                }).then(function (res) {
                    if (!res.status) throw new Error(res.message || failText);
                    waiting.querySelector('.cx-tilly__bubble').innerHTML = res.html;
                    state.turns.push({ role: 'user', content: question });
                    state.turns.push({ role: 'assistant', content: res.text, html: res.html });
                    state.turns = state.turns.slice(-20);
                    save();
                }).catch(function (err) {
                    waiting.classList.add('is-error');
                    waiting.querySelector('.cx-tilly__bubble').textContent = (err && err.name !== 'AbortError' && err.message) ? err.message : failText;
                }).finally(function () {
                    clearTimeout(timer);
                    busy = false;
                    scrollDown();
                });
            }

            launcher.addEventListener('click', function () { setOpen(!state.open, true); });
            document.getElementById('cxTillyClose').addEventListener('click', function () { setOpen(false, true); });
            document.getElementById('cxTillyClear').addEventListener('click', function () {
                state.turns = [];
                save();
                thread.querySelectorAll('.cx-tilly__msg').forEach(function (m, i) { if (i > 0) m.remove(); });
                chips.hidden = false;
                input.focus();
            });
            chips.addEventListener('click', function (e) {
                var chip = e.target.closest('.cx-tilly__chip');
                if (chip) ask(chip.textContent);
            });
            form.addEventListener('submit', function (e) { e.preventDefault(); ask(input.value); });
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); ask(input.value); }
            });
            input.addEventListener('input', function () {
                input.style.height = '';
                input.style.height = Math.min(input.scrollHeight, 120) + 'px';
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && state.open && root.contains(document.activeElement)) setOpen(false, true);
            });

            render();
            if (state.open && window.innerWidth >= 576) setOpen(true, false);
        })();
    </script>
@endif
