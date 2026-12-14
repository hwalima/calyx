/* Calyx maintenance: list filters, new-request form, replies, status, priority, category and cost. */
(function () {
    'use strict';

    var MAX_FILES = 5;
    var MAX_BYTES = 10 * 1024 * 1024;
    var TYPES = /\.(jpe?g|png|gif|pdf|docx?|xlsx?)$/i;
    var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    function toast(type, msg) {
        if (window.toastr) { toastr[type](msg); } else { alert(msg); }
    }

    function post(url, body, method) {
        return fetch(url, {
            method: method || 'POST',
            headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: body,
            credentials: 'same-origin'
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (json) {
                if (res.ok && json.status !== false) { return json; }
                var msg = json.message || 'Something went wrong. Please try again.';
                if (json.errors) {
                    var first = Object.keys(json.errors)[0];
                    if (first) { msg = json.errors[first][0]; }
                }
                if (res.status === 419) { msg = 'Your session expired. Refresh the page and try again.'; }
                throw new Error(msg);
            });
        });
    }

    function sizeLabel(n) {
        return n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB';
    }

    /* ---------- file picker with removable chips ---------- */
    /* scope: the element holding [data-files] and [data-file-input]; its data-picker names the field. */
    function filePicker(form, scope) {
        var box = scope.matches('[data-files]') ? scope : scope.querySelector('[data-files]');
        var input = scope.querySelector('[data-file-input]');
        var errorEl = form.querySelector('[data-error]');
        var field = scope.getAttribute('data-picker') || 'attachments';
        var files = [];
        if (!box || !input) { return { field: field, files: function () { return []; }, reset: function () {} }; }

        function render() {
            box.querySelectorAll('.cx-tk-file').forEach(function (el) { el.remove(); });
            files.forEach(function (file, i) {
                var chip = document.createElement('span');
                chip.className = 'cx-tk-file';
                var isImg = /^image\//.test(file.type);
                if (isImg) {
                    var img = document.createElement('img');
                    img.alt = '';
                    img.src = URL.createObjectURL(file);
                    img.onload = function () { URL.revokeObjectURL(img.src); };
                    chip.appendChild(img);
                } else {
                    var ic = document.createElement('span');
                    ic.className = 'cx-tk-file__ext';
                    ic.textContent = (file.name.split('.').pop() || '').toUpperCase();
                    chip.appendChild(ic);
                }
                var name = document.createElement('span');
                name.className = 'cx-tk-file__name';
                name.textContent = file.name + ' · ' + sizeLabel(file.size);
                chip.appendChild(name);
                var rm = document.createElement('button');
                rm.type = 'button';
                rm.className = 'cx-tk-file__rm';
                rm.setAttribute('aria-label', 'Remove ' + file.name);
                rm.innerHTML = '&times;';
                rm.addEventListener('click', function () { files.splice(i, 1); render(); });
                chip.appendChild(rm);
                box.insertBefore(chip, box.lastElementChild);
            });
            box.classList.toggle('is-full', files.length >= MAX_FILES);
        }

        function add(list) {
            var problems = [];
            Array.prototype.forEach.call(list, function (file) {
                if (files.length >= MAX_FILES) { problems.push('You can attach up to ' + MAX_FILES + ' files.'); return; }
                if (!TYPES.test(file.name)) { problems.push('"' + file.name + '" is not a photo, PDF or Office file.'); return; }
                if (file.size > MAX_BYTES) { problems.push('"' + file.name + '" is larger than 10 MB.'); return; }
                files.push(file);
            });
            render();
            showError(errorEl, problems.length ? problems.filter(function (p, i) { return problems.indexOf(p) === i; }).join(' ') : '');
        }

        input.addEventListener('change', function () { add(input.files); input.value = ''; });
        if (field !== 'attachments') {
            return { field: field, files: function () { return files.slice(); }, reset: function () { files = []; render(); } };
        }
        form.addEventListener('dragover', function (e) { if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') > -1) { e.preventDefault(); form.classList.add('is-drop'); } });
        form.addEventListener('dragleave', function (e) { if (!form.contains(e.relatedTarget)) { form.classList.remove('is-drop'); } });
        form.addEventListener('drop', function (e) {
            if (!e.dataTransfer || !e.dataTransfer.files.length) { return; }
            e.preventDefault(); form.classList.remove('is-drop'); add(e.dataTransfer.files);
        });
        form.addEventListener('paste', function (e) {
            var pasted = e.clipboardData && e.clipboardData.files;
            if (pasted && pasted.length) { e.preventDefault(); add(pasted); }
        });

        return {
            field: field,
            files: function () { return files.slice(); },
            reset: function () { files = []; render(); }
        };
    }

    function pickers(form) {
        return Array.prototype.map.call(form.querySelectorAll('[data-picker]'), function (el) { return filePicker(form, el); });
    }

    function pickedCount(list) {
        return list.reduce(function (n, p) { return n + p.files().length; }, 0);
    }

    function showError(el, msg) {
        if (!el) { return; }
        el.textContent = msg || '';
        el.hidden = !msg;
    }

    function busy(btn, on) {
        if (!btn) { return; }
        btn.disabled = on;
        btn.classList.toggle('is-busy', on);
    }

    function formData(form, list) {
        var data = new FormData();
        Array.prototype.forEach.call(form.elements, function (el) {
            if (!el.name || el.type === 'file' || el.disabled) { return; }
            if (el.type === 'checkbox' && el.name === 'share_tenant') { data.append(el.name, el.checked ? '1' : '0'); return; }
            if ((el.type === 'radio' || el.type === 'checkbox') && !el.checked) { return; }
            data.append(el.name, el.value);
        });
        list.forEach(function (p) {
            p.files().forEach(function (f) { data.append(p.field + '[]', f, f.name); });
        });
        return data;
    }

    /* ---------- list page ---------- */
    var tools = document.getElementById('cxTkTools');
    if (tools) {
        tools.querySelectorAll('select').forEach(function (sel) {
            sel.addEventListener('change', function () { tools.submit(); });
        });
    }

    /* ---------- new request ---------- */
    var newForm = document.getElementById('cxTkNewForm');
    if (newForm) {
        var newPickers = pickers(newForm);
        placePicker(newForm);
        var modal = document.getElementById('cxTkNew');
        if (modal) {
            modal.addEventListener('shown.bs.modal', function () { var t = document.getElementById('cxTkTitle'); if (t) { t.focus(); } });
        }
        newForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var err = newForm.querySelector('[data-error]');
            var title = newForm.elements.title.value.trim();
            var details = newForm.elements.details.value.trim();
            var prop = newForm.elements.property_id;
            if (prop && !prop.value) { showError(err, 'Choose the property.'); prop.focus(); return; }
            if (!title) { showError(err, 'Give the request a short title.'); newForm.elements.title.focus(); return; }
            if (!details) { showError(err, 'Describe the problem.'); newForm.elements.details.focus(); return; }
            showError(err, '');
            var btn = newForm.querySelector('[data-submit]');
            busy(btn, true);
            post(newForm.action, formData(newForm, newPickers)).then(function (json) {
                window.location.href = (json.data && json.data.url) || window.location.href;
            }).catch(function (ex) {
                showError(err, ex.message);
                busy(btn, false);
            });
        });
    }

    /* Property -> unit -> current tenant, from the JSON the page carries. */
    function placePicker(form) {
        var dataEl = document.getElementById('cxTkPlaces');
        var propSel = form.querySelector('[data-place-property]');
        var unitSel = form.querySelector('[data-place-unit]');
        var share = form.querySelector('[data-place-share]');
        var tenantEl = form.querySelector('[data-place-tenant]');
        if (!dataEl || !propSel || !unitSel) { return; }
        var places = [];
        try { places = JSON.parse(dataEl.textContent) || []; } catch (e) { places = []; }
        var blank = unitSel.options[0].textContent;

        function units() {
            var p = places.filter(function (x) { return String(x.id) === propSel.value; })[0];
            return p ? p.units : [];
        }
        function fillUnits() {
            unitSel.innerHTML = '';
            var o = document.createElement('option');
            o.value = ''; o.textContent = blank;
            unitSel.appendChild(o);
            units().forEach(function (u) {
                var opt = document.createElement('option');
                opt.value = u.id;
                opt.textContent = u.name + (u.tenant ? ' · ' + u.tenant : ' · vacant');
                unitSel.appendChild(opt);
            });
            unitSel.disabled = !propSel.value;
            showShare();
        }
        function showShare() {
            if (!share) { return; }
            var u = units().filter(function (x) { return String(x.id) === unitSel.value; })[0];
            share.hidden = !(u && u.tenant);
            if (tenantEl) { tenantEl.textContent = u && u.tenant ? u.tenant : ''; }
        }
        propSel.addEventListener('change', fillUnits);
        unitSel.addEventListener('change', showShare);
        fillUnits();
    }

    /* ---------- request page ---------- */
    var page = document.getElementById('cxTicket');
    if (!page) { return; }
    var id = page.dataset.id;

    var latest = document.getElementById('latest');
    if (latest && window.location.hash === '#latest') {
        latest.scrollIntoView({ block: 'center' });
        latest.classList.add('is-new');
    }

    var replyForm = document.getElementById('cxTkReply');
    if (replyForm) {
        var replyPickers = pickers(replyForm);
        var picker = { files: function () { return replyPickers.length ? replyPickers[0].files() : []; }, reset: function () { replyPickers.forEach(function (p) { p.reset(); }); } };
        var text = replyForm.elements.reply;
        var statusField = replyForm.querySelector('[data-reply-status]');
        var clicked = null;
        var dirty = false;

        text.addEventListener('input', function () {
            dirty = text.value.trim() !== '';
            text.style.height = 'auto';
            text.style.height = Math.min(text.scrollHeight + 2, 360) + 'px';
        });
        text.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                e.preventDefault();
                replyForm.requestSubmit ? replyForm.requestSubmit(replyForm.querySelector('[data-send-status=""]')) : replyForm.dispatchEvent(new Event('submit', { cancelable: true }));
            }
        });
        replyForm.querySelectorAll('[data-send-status]').forEach(function (btn) {
            btn.addEventListener('click', function () { clicked = btn; });
        });
        window.addEventListener('beforeunload', function (e) {
            if (dirty || picker.files().length) { e.preventDefault(); e.returnValue = ''; }
        });

        replyForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var err = replyForm.querySelector('[data-error]');
            var btn = (e.submitter && e.submitter.hasAttribute('data-send-status')) ? e.submitter : (clicked || replyForm.querySelector('[data-send-status=""]'));
            clicked = null;
            if (!text.value.trim() && !picker.files().length) {
                showError(err, 'Write a reply or attach a file.');
                text.focus();
                return;
            }
            showError(err, '');
            statusField.value = btn ? btn.getAttribute('data-send-status') : '';
            replyForm.querySelectorAll('button[type="submit"]').forEach(function (b) { b.disabled = true; });
            busy(btn, true);
            post(replyForm.action, formData(replyForm, replyPickers)).then(function () {
                dirty = false;
                picker.reset();
                window.location.hash = 'latest';
                window.location.reload();
            }).catch(function (ex) {
                showError(err, ex.message);
                replyForm.querySelectorAll('button[type="submit"]').forEach(function (b) { b.disabled = false; });
                busy(btn, false);
            });
        });
    }

    function ask(question) {
        if (!question) { return Promise.resolve(true); }
        if (window.Swal) {
            return Swal.fire({ title: question, icon: 'question', showCancelButton: true, confirmButtonText: 'Yes', cancelButtonText: 'No' })
                .then(function (r) { return !!r.value; });
        }
        return Promise.resolve(window.confirm(question));
    }

    page.querySelectorAll('[data-set-status]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            ask(btn.getAttribute('data-confirm')).then(function (ok) {
                if (!ok) { return; }
                var body = new FormData();
                body.append('id', id);
                body.append('status', btn.getAttribute('data-set-status'));
                busy(btn, true);
                post(page.dataset.statusUrl, body).then(function () {
                    window.location.reload();
                }).catch(function (ex) { toast('error', ex.message); busy(btn, false); });
            });
        });
    });

    var prio = page.querySelector('[data-priority]');
    if (prio) {
        var before = prio.value;
        prio.addEventListener('change', function () {
            var body = new FormData();
            body.append('id', id);
            body.append('priority', prio.value);
            prio.disabled = true;
            post(page.dataset.priorityUrl, body).then(function (json) {
                before = prio.value;
                toast('success', json.message || 'Saved');
                window.location.reload();
            }).catch(function (ex) {
                prio.value = before;
                toast('error', ex.message);
            }).then(function () { prio.disabled = false; });
        });
    }

    var cat = page.querySelector('[data-category]');
    if (cat && page.dataset.categoryUrl) {
        var catBefore = cat.value;
        cat.addEventListener('change', function () {
            var body = new FormData();
            body.append('id', id);
            body.append('topic_id', cat.value);
            cat.disabled = true;
            post(page.dataset.categoryUrl, body).then(function () {
                window.location.reload();
            }).catch(function (ex) {
                cat.value = catBefore;
                toast('error', ex.message);
                cat.disabled = false;
            });
        });
    }

    var costForm = document.getElementById('cxTkCost');
    if (costForm) {
        var costPickers = pickers(costForm);
        var openBtn = costForm.querySelector('[data-cost-open]');
        var toggle = function (on) {
            costForm.querySelectorAll('[data-cost-edit]').forEach(function (el) { el.hidden = !on; });
            costForm.querySelectorAll('[data-cost-view], [data-cost-empty]').forEach(function (el) { if (on) { el.dataset.wasHidden = el.hidden ? '1' : ''; el.hidden = true; } else { el.hidden = el.dataset.wasHidden === '1'; } });
            openBtn.hidden = on;
            if (on) { costForm.elements.cost.focus(); }
        };
        openBtn.addEventListener('click', function () { toggle(true); });
        costForm.querySelector('[data-cost-cancel]').addEventListener('click', function () { toggle(false); });
        costForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var err = costForm.querySelector('[data-error]');
            var amount = costForm.elements.cost.value.trim();
            if (amount !== '' && (isNaN(Number(amount)) || Number(amount) < 0)) { showError(err, 'Enter the amount as a number, or leave it blank.'); return; }
            showError(err, '');
            var btn = costForm.querySelector('[data-submit]');
            busy(btn, true);
            post(costForm.action, formData(costForm, costPickers)).then(function () {
                window.location.reload();
            }).catch(function (ex) { showError(err, ex.message); busy(btn, false); });
        });
    }

    var del = page.querySelector('[data-delete]');
    if (del && page.dataset.deleteUrl) {
        del.addEventListener('click', function () {
            ask(del.textContent.trim() + '? This cannot be undone.').then(function (ok) {
                if (!ok) { return; }
                busy(del, true);
                var body = new FormData();
                body.append('_method', 'DELETE');
                post(page.dataset.deleteUrl, body).then(function (json) {
                    window.location.href = (json.data && json.data.url) || '/';
                }).catch(function (ex) { toast('error', ex.message); busy(del, false); });
            });
        });
    }
})();
