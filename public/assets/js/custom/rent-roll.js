/* Rent roll: click a month, correct what was charged and paid, save. */
(function () {
    'use strict';
    var root = document.getElementById('cxRentRoll');
    var modalEl = document.getElementById('cxRrEdit');
    if (!root || !modalEl) return;

    var t = window.cxRentRollText || {};
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;
    var tpl = document.getElementById('cxRrLine');
    var linesBox = modalEl.querySelector('[data-lines]');
    var loading = modalEl.querySelector('[data-loading]');
    var errorBox = modalEl.querySelector('[data-error]');
    var noteInput = modalEl.querySelector('[data-note]');
    var saveBtn = modalEl.querySelector('[data-save]');
    var addBtn = modalEl.querySelector('[data-add-line]');
    var histWrap = modalEl.querySelector('[data-history-wrap]');
    var histList = modalEl.querySelector('[data-history]');
    var modal = window.bootstrap ? bootstrap.Modal.getOrCreateInstance(modalEl) : null;
    var ctx = null; // { tenant, month, rent, period }
    var dirty = false;

    function money(n) {
        n = Math.round((Number(n) || 0) * 100) / 100;
        return 'R' + n.toLocaleString('en-ZA', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function notify(ok, msg) {
        if (window.toastr) { ok ? toastr.success(msg) : toastr.error(msg); } else { alert(msg); }
    }
    function showError(msg) {
        errorBox.textContent = msg || '';
        errorBox.hidden = !msg;
    }
    function lastDayOf(period) {
        var p = period.split('-').map(Number);
        var d = new Date(p[0], p[1], 0);
        var today = new Date();
        if (d > today) d = today;
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }

    function refresh(el) {
        var charge = parseFloat(el.querySelector('[data-charge]').value) || 0;
        var paidIn = el.querySelector('[data-paid]');
        var paid = parseFloat(paidIn.value) || 0;
        var paidAt = el.querySelector('[data-paid-at]');
        el.querySelectorAll('[data-paid-extra]').forEach(function (x) { x.hidden = paid <= 0; });
        if (paid > 0 && !paidAt.value) paidAt.value = lastDayOf(ctx.period);
        var state = el.querySelector('[data-state]');
        el.classList.remove('is-paid', 'is-part', 'is-unpaid', 'is-bad');
        if (paid > charge) {
            el.classList.add('is-bad');
            state.textContent = '';
        } else if (charge > 0 && paid >= charge) {
            el.classList.add('is-paid'); state.textContent = t.settled;
        } else if (paid > 0) {
            el.classList.add('is-part'); state.textContent = (t.owing || '').replace(':amount', money(charge - paid));
        } else {
            el.classList.add('is-unpaid'); state.textContent = t.unpaid;
        }
    }

    function addLine(line) {
        var el = tpl.content.firstElementChild.cloneNode(true);
        var isNew = !line.invoice_id;
        el.dataset.invoice = line.invoice_id || '';
        el.querySelector('[data-type]').textContent = isNew ? t.newCharge : line.type;
        var sel = el.querySelector('[data-type-select]');
        sel.hidden = !isNew;
        if (isNew && line.type_id) sel.value = line.type_id;
        var desc = [line.description || '', line.invoice_no ? '· ' + line.invoice_no : ''].join(' ').trim();
        if (line.late_fee > 0) desc += ' · ' + (t.lateFee || '').replace(':amount', money(line.late_fee));
        el.querySelector('[data-desc]').textContent = isNew ? '' : desc;
        if (line.print_url) { var a = el.querySelector('[data-print]'); a.href = line.print_url; a.hidden = false; }
        el.querySelector('[data-charge]').value = line.charge || '';
        el.querySelector('[data-paid]').value = line.paid || '';
        el.querySelector('[data-paid-at]').value = line.paid_at || '';
        if (line.gateway_id) el.querySelector('[data-gateway]').value = line.gateway_id;
        if (line.locked) {
            var lk = el.querySelector('[data-locked]');
            lk.textContent = line.locked; lk.hidden = false;
            el.classList.add('is-locked');
            el.querySelectorAll('input,select,[data-remove],[data-quick] button').forEach(function (x) { x.disabled = true; });
        }
        linesBox.appendChild(el);
        refresh(el);
        return el;
    }

    function open(btn) {
        ctx = { tenant: btn.dataset.tenant, month: btn.dataset.month, rent: parseFloat(btn.dataset.rent) || 0, period: root.dataset.year + '-' + String(btn.dataset.month).padStart(2, '0') };
        dirty = false;
        linesBox.innerHTML = '';
        noteInput.value = '';
        showError('');
        histWrap.hidden = true;
        addBtn.hidden = true;
        saveBtn.disabled = true;
        loading.hidden = false;
        modalEl.querySelector('[data-who]').textContent = btn.dataset.who;
        modalEl.querySelector('#cxRrEditTitle').textContent = '…';
        modal && modal.show();

        var url = root.dataset.cellUrl + '?tenant_id=' + encodeURIComponent(ctx.tenant) + '&year=' + root.dataset.year + '&month=' + ctx.month;
        fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.status !== false, j: j }; }); })
            .then(function (res) {
                loading.hidden = true;
                if (!res.ok) { showError(res.j.message || t.failed); return; }
                var d = res.j.data;
                modalEl.querySelector('#cxRrEditTitle').textContent = d.label;
                d.lines.forEach(addLine);
                if (!d.lines.length) {
                    var p = document.createElement('p');
                    p.className = 'cx-rr-lines__empty';
                    p.textContent = t.noCharge;
                    linesBox.appendChild(p);
                }
                addBtn.hidden = false;
                saveBtn.disabled = false;
                if (d.history && d.history.length) {
                    histList.innerHTML = '';
                    d.history.forEach(function (h) {
                        var li = document.createElement('li');
                        var strong = document.createElement('strong');
                        strong.textContent = h.text;
                        var meta = document.createElement('span');
                        meta.textContent = h.when + (h.who ? ' · ' + h.who : '') + (h.note ? ' · “' + h.note + '”' : '');
                        li.appendChild(strong); li.appendChild(meta);
                        histList.appendChild(li);
                    });
                    histWrap.hidden = false;
                }
            })
            .catch(function () { loading.hidden = true; showError(t.failed); });
    }

    root.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-cell]');
        if (btn) open(btn);
    });

    addBtn.addEventListener('click', function () {
        var empty = linesBox.querySelector('.cx-rr-lines__empty');
        if (empty) empty.remove();
        var el = addLine({ charge: ctx.rent || '', paid: '' });
        el.querySelector('[data-charge]').focus();
        dirty = true;
    });

    linesBox.addEventListener('input', function (e) {
        var el = e.target.closest('.cx-rr-line');
        if (el) { refresh(el); dirty = true; showError(''); }
    });
    linesBox.addEventListener('change', function () { dirty = true; });
    linesBox.addEventListener('click', function (e) {
        var el = e.target.closest('.cx-rr-line');
        if (!el) return;
        if (e.target.closest('[data-full]')) {
            el.querySelector('[data-paid]').value = el.querySelector('[data-charge]').value;
        } else if (e.target.closest('[data-none]')) {
            el.querySelector('[data-paid]').value = '';
        } else if (e.target.closest('[data-remove]')) {
            if (!el.dataset.invoice) { el.remove(); return; }
            el.classList.add('is-removed');
            el.dataset.remove = '1';
            el.querySelector('[data-removed-note]').hidden = false;
        } else if (e.target.closest('[data-undo]')) {
            el.classList.remove('is-removed');
            el.dataset.remove = '';
            el.querySelector('[data-removed-note]').hidden = true;
        } else {
            return;
        }
        refresh(el); dirty = true;
    });

    saveBtn.addEventListener('click', function () {
        var body = new FormData();
        body.append('tenant_id', ctx.tenant);
        body.append('year', root.dataset.year);
        body.append('month', ctx.month);
        body.append('note', noteInput.value.trim());
        var i = 0, bad = null;
        linesBox.querySelectorAll('.cx-rr-line:not(.is-locked)').forEach(function (el) {
            var charge = parseFloat(el.querySelector('[data-charge]').value) || 0;
            var paid = parseFloat(el.querySelector('[data-paid]').value) || 0;
            var remove = el.dataset.remove === '1';
            if (!remove && !bad) {
                if (charge <= 0) bad = el.querySelector('[data-charge]');
                else if (paid > charge) bad = el.querySelector('[data-paid]');
            }
            var p = 'lines[' + i + ']';
            body.append(p + '[invoice_id]', el.dataset.invoice || '');
            body.append(p + '[type_id]', el.querySelector('[data-type-select]').value || '');
            body.append(p + '[charge]', charge);
            body.append(p + '[paid]', paid);
            body.append(p + '[paid_at]', paid > 0 ? el.querySelector('[data-paid-at]').value : '');
            body.append(p + '[gateway_id]', el.querySelector('[data-gateway]').value || '');
            body.append(p + '[remove]', remove ? 1 : 0);
            i++;
        });
        if (bad) {
            showError(bad.hasAttribute('data-paid') ? 'The amount paid cannot be more than the charge.' : 'Enter a charge above zero, or press Remove.');
            bad.focus();
            return;
        }
        if (!i) { dirty = false; modal && modal.hide(); return; }
        saveBtn.disabled = true;
        fetch(root.dataset.saveUrl, { method: 'POST', body: body, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.status !== false, status: r.status, j: j }; }); })
            .then(function (res) {
                saveBtn.disabled = false;
                if (!res.ok) {
                    var msg = res.j.message || t.failed;
                    if (res.j.errors) { var k = Object.keys(res.j.errors)[0]; msg = res.j.errors[k][0]; }
                    showError(msg);
                    return;
                }
                dirty = false;
                notify(true, res.j.message);
                if (res.j.data && res.j.data.changed) {
                    sessionStorage.setItem('cxRrScroll', JSON.stringify({ x: root.querySelector('.cx-rr__scroll').scrollLeft, y: window.scrollY }));
                    window.location.reload();
                } else {
                    modal && modal.hide();
                }
            })
            .catch(function () { saveBtn.disabled = false; showError(t.failed); });
    });

    modalEl.addEventListener('hide.bs.modal', function (e) {
        if (dirty && !confirm(t.confirmLeave)) e.preventDefault();
    });

    // Put the table back where it was after a save.
    try {
        var pos = JSON.parse(sessionStorage.getItem('cxRrScroll') || 'null');
        sessionStorage.removeItem('cxRrScroll');
        var sc = root.querySelector('.cx-rr__scroll');
        if (pos && sc) { sc.scrollLeft = pos.x; window.scrollTo(0, pos.y); }
        else if (sc) {
            var now = sc.querySelector('th.is-now');
            if (now) sc.scrollLeft = Math.max(0, now.offsetLeft - sc.clientWidth + now.offsetWidth * 4);
        }
    } catch (err) { /* ignore */ }
})();
