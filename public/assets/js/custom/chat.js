/* Calyx Chats: contact list, conversation, composer, attachments, voice notes, location, live updates. */
(function ($) {
    'use strict';

    var $root = $('#cxChat');
    if (!$root.length) return;

    var URLS = { thread: $root.data('thread'), poll: $root.data('poll'), send: $root.data('send') };
    var LIMIT = { image: +$root.data('max-image'), file: +$root.data('max-file'), audio: +$root.data('max-audio') };
    var CSRF = $('meta[name="csrf-token"]').attr('content');
    var TOUCH = window.matchMedia('(pointer: coarse)').matches;
    var REDUCED = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    var $list = $('#cxChatList'), $scroll = $('#cxScroll'), $msgs = $('#cxMsgs'), $input = $('#cxInput'),
        $send = $('#cxSend'), $jump = $('#cxJump');

    var state = {
        id: null, firstId: 0, lastId: 0, hasMore: false, loadingOlder: false, seenUpTo: 0,
        unseenBelow: 0, pollTimer: null, polling: false, threadReq: null, filter: 'all', pendingSeq: 0
    };

    /* ---------- helpers ---------- */

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function t(key) { return (window.cxChatText || {})[key] || key; }
    function toast(msg) { if (window.toastr) toastr.error(msg); else alert(msg); }
    function errorOf(xhr, fallback) {
        return (xhr && xhr.responseJSON && xhr.responseJSON.message) || fallback || 'Something went wrong. Please try again.';
    }
    function hhmm(d) { return ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2); }
    function ymd(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
    function clock(sec) { sec = Math.max(0, Math.round(sec || 0)); return Math.floor(sec / 60) + ':' + ('0' + (sec % 60)).slice(-2); }
    function sizeLabel(n) { return n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB'; }
    function lastDay() { var $d = $msgs.children('.cx-day').last(); return $d.length ? $d.data('day') : ''; }
    function nearBottom() { var el = $scroll[0]; return el.scrollHeight - el.scrollTop - el.clientHeight < 120; }
    function toBottom(smooth) {
        var el = $scroll[0];
        if (smooth && !REDUCED && el.scrollTo) el.scrollTo({ top: el.scrollHeight, behavior: 'smooth' });
        else el.scrollTop = el.scrollHeight;
        state.unseenBelow = 0; $jump.prop('hidden', true);
    }
    var TICKS = '<svg class="cx-ticks" viewBox="0 0 18 12" aria-hidden="true"><path class="t1" d="M1 6.5l3.2 3.2L11 2.5"/><path class="t2" d="M6.6 9.7L7.2 10.3 14 3"/></svg>';

    /* ---------- map tiles (same maths as ChatService::mapTiles) ---------- */

    function mapTiles(lat, lng, w, h, zoom) {
        zoom = zoom || 16;
        var n = Math.pow(2, zoom), x = (lng + 180) / 360 * n,
            rad = Math.max(-85, Math.min(85, lat)) * Math.PI / 180,
            y = (1 - Math.log(Math.tan(rad) + 1 / Math.cos(rad)) / Math.PI) / 2 * n,
            x0 = (x - Math.floor(x)) < 0.5 ? Math.floor(x) - 1 : Math.floor(x),
            y0 = (y - Math.floor(y)) < 0.5 ? Math.floor(y) - 1 : Math.floor(y),
            px = (x - x0) * 256, py = (y - y0) * 256, out = [];
        [0, 1].forEach(function (dx) {
            [0, 1].forEach(function (dy) {
                out.push('<img alt="" src="https://tile.openstreetmap.org/' + zoom + '/' + ((x0 + dx + n) % n) + '/' + (y0 + dy) +
                    '.png" style="left:' + Math.round(w / 2 - px + dx * 256) + 'px;top:' + Math.round(h / 2 - py + dy * 256) + 'px">');
            });
        });
        return out.join('');
    }

    /* ---------- contact list ---------- */

    function applyFilter() {
        var q = $.trim($('#cxChatSearch').val() || '').toLowerCase(), shown = 0;
        $list.children('.cx-chat__item').each(function () {
            var $i = $(this),
                ok = (!q || String($i.data('search')).indexOf(q) !== -1) && (state.filter !== 'unread' || $i.hasClass('has-unread'));
            $i.toggle(ok); if (ok) shown++;
        });
        $('#cxChatNoMatch').prop('hidden', shown > 0 || !$list.children('.cx-chat__item').length);
    }

    function setTotal(n) {
        n = +n || 0;
        $('#cxChatTotal').text(n > 99 ? '99+' : n).prop('hidden', !n);
        $('.cx-nav-chat-count').text(n > 99 ? '99+' : n).prop('hidden', !n);
        document.title = document.title.replace(/^\(\d+\+?\)\s*/, '');
        if (n) document.title = '(' + (n > 99 ? '99+' : n) + ') ' + document.title;
    }

    function renderAvatar($el, d) {
        $el.attr('style', '--av:' + (d.colour || '#6366f1')).empty();
        if (d.image) $el.append($('<img alt="">').attr('src', d.image)); else $el.text(d.initials || '?');
    }

    function setHeaderStatus(presence) {
        var $i = $list.children('[data-id="' + state.id + '"]'), sub = $i.data('subtitle') || '';
        if (presence === undefined) presence = $i.data('presence') || '';
        $('#cxHeadStatus').toggleClass('is-online', presence === t('online') || presence === 'online')
            .text(presence && sub ? presence + ' · ' + sub : (presence || sub));
    }

    /* ---------- messages: insert + tidy ---------- */

    function tidy() {
        var prevDay = null, prev = null;
        $msgs.children().each(function () {
            var $e = $(this);
            if ($e.hasClass('cx-day')) {
                if ($e.data('day') === prevDay) { $e.remove(); return; }
                prevDay = $e.data('day'); prev = null; return;
            }
            var from = String($e.data('from'));
            $e.toggleClass('is-cont', !!prev && prev === from);
            prev = from;
        });
        // A day label left with no messages after it (e.g. after a failed send was deleted).
        $msgs.children('.cx-day').each(function () {
            var $n = $(this).next();
            if (!$n.length || $n.hasClass('cx-day')) $(this).remove();
        });
        applySeen();
    }

    function applySeen() {
        $msgs.children('.cx-msg.is-out[data-id]').each(function () {
            var id = +$(this).data('id');
            if (id && id <= state.seenUpTo) $(this).find('.cx-msg__meta .cx-ticks').addClass('is-seen').attr('aria-label', 'Read');
        });
    }

    function insert(html, where) {
        var $nodes = $($.parseHTML($.trim(html || ''))).filter(function () { return this.nodeType === 1; });
        $nodes = $nodes.filter(function () {
            var id = $(this).data('id');
            return !(id && $(this).hasClass('cx-msg') && $msgs.children('.cx-msg[data-id="' + id + '"]').length);
        });
        if (!$nodes.length) return $();
        if (where === 'prepend') $msgs.prepend($nodes); else $msgs.append($nodes);
        $nodes.filter('.cx-msg').each(function () {
            var id = +$(this).data('id');
            if (id > state.lastId) state.lastId = id;
            if (!state.firstId || id < state.firstId) state.firstId = id;
        });
        if (window.Iconify && Iconify.scan) Iconify.scan($msgs[0]);
        tidy();
        return $nodes;
    }

    /* ---------- opening a conversation ---------- */

    function openChat(id, opts) {
        opts = opts || {};
        var $item = $list.children('[data-id="' + id + '"]');
        if (!$item.length) return;
        if (state.threadReq) state.threadReq.abort();
        closePops();
        stopRecording(true);

        state.id = +id; state.firstId = 0; state.lastId = 0; state.hasMore = false; state.seenUpTo = 0; state.unseenBelow = 0;
        $list.children().removeClass('is-active').attr('aria-current', null);
        $item.addClass('is-active').attr('aria-current', 'true').removeClass('has-unread').find('.cx-chat__count').remove();

        renderAvatar($('#cxHeadAvatar'), {
            colour: $item.data('colour'), image: $item.data('image'), initials: $item.data('initials')
        });
        $('#cxHeadName').text($item.data('name'));
        setHeaderStatus();
        var profile = $item.data('profile');
        $('#cxHeadProfile').prop('hidden', !profile).attr('href', profile || '#');

        $root.addClass('has-chat is-open');
        $msgs.empty(); $('#cxOlder').prop('hidden', true); $jump.prop('hidden', true);
        closeFind();
        $scroll.addClass('is-loading');

        if (!opts.keepUrl && window.history && history.replaceState) {
            var u = new URL(window.location.href); u.searchParams.set('receiver_id', id);
            history.replaceState(null, '', u.toString());
        }

        state.threadReq = $.get(URLS.thread, { receiver_id: id }).done(function (r) {
            if (+id !== state.id) return;
            var d = r.data || {};
            state.hasMore = !!d.has_more; state.seenUpTo = +d.seen_up_to || 0;
            insert(d.html, 'append');
            $('#cxOlder').prop('hidden', !state.hasMore);
            setHeaderStatus(d.presence);
            setTotal(d.total_unread);
            toBottom(false);
            // Photos without stored sizes can grow after load; stay pinned to the bottom.
            $msgs.find('img').one('load', function () { if (nearBottom()) toBottom(false); });
        }).fail(function (xhr) {
            if (xhr.statusText !== 'abort') toast(errorOf(xhr, 'Could not open this chat.'));
        }).always(function () { $scroll.removeClass('is-loading'); state.threadReq = null; });

        if (!TOUCH) setTimeout(function () { $input.trigger('focus'); }, 50);
    }

    function closeChat() {
        $root.removeClass('is-open');
        if (window.history && history.replaceState) {
            var u = new URL(window.location.href); u.searchParams.delete('receiver_id');
            history.replaceState(null, '', u.toString());
        }
    }

    function loadOlder() {
        if (!state.hasMore || state.loadingOlder || !state.id) return;
        state.loadingOlder = true;
        var id = state.id, el = $scroll[0], before = el.scrollHeight;
        $.get(URLS.thread, { receiver_id: id, before_id: state.firstId }).done(function (r) {
            if (id !== state.id) return;
            var d = r.data || {};
            state.hasMore = !!d.has_more;
            insert(d.html, 'prepend');
            el.scrollTop += el.scrollHeight - before;
            $('#cxOlder').prop('hidden', !state.hasMore);
        }).always(function () { state.loadingOlder = false; });
    }

    /* ---------- live updates ---------- */

    function schedulePoll(ms) {
        clearTimeout(state.pollTimer);
        state.pollTimer = setTimeout(poll, ms == null ? (document.hidden ? 20000 : 4000) : ms);
    }

    function poll() {
        if (state.polling) return schedulePoll();
        state.polling = true;
        var id = state.id, params = id ? { receiver_id: id, after_id: state.lastId, last_day: lastDay() } : {};
        $.get(URLS.poll, params).done(function (r) {
            var d = r.data || {};
            if (d.contacts !== undefined && d.contacts !== state.listHtml) {
                state.listHtml = d.contacts;
                var listScroll = $list.scrollTop(),
                    focusId = $(document.activeElement).closest('.cx-chat__item').data('id');
                $list.html(d.contacts);
                $list.scrollTop(listScroll);
                if (focusId) $list.children('[data-id="' + focusId + '"]').trigger('focus');
                if (window.Iconify && Iconify.scan) Iconify.scan($list[0]);
                applyFilter();
            }
            setTotal(d.total_unread);
            if (id && id === state.id) {
                var below = nearBottom();
                var $new = insert(d.html, 'append');
                if (d.seen_up_to) { state.seenUpTo = Math.max(state.seenUpTo, +d.seen_up_to); applySeen(); }
                setHeaderStatus(d.presence);
                var incoming = $new.filter('.cx-msg.is-in').length;
                if ($new.length) {
                    if (below) toBottom(true);
                    else if (incoming) { state.unseenBelow += incoming; $('#cxJumpN').text(state.unseenBelow); $jump.prop('hidden', false); }
                }
            }
        }).always(function () { state.polling = false; schedulePoll(); });
    }

    document.addEventListener('visibilitychange', function () { if (!document.hidden) schedulePoll(300); });

    /* ---------- sending ---------- */

    function pendingBubble(inner, text) {
        var now = new Date(), day = ymd(now), html = '';
        if (lastDay() !== day) html += '<div class="cx-day" data-day="' + day + '"><span>' + esc(t('Today')) + '</span></div>';
        html += '<div class="cx-msg is-out is-pending" data-day="' + day + '" data-from="me" data-pending="' + (++state.pendingSeq) + '">' +
            '<div class="cx-msg__bubble">' + (inner || '') +
            (text ? '<div class="cx-msg__text">' + esc(text).replace(/\n/g, '<br>') + '<span class="cx-msg__spacer"></span></div>' : '') +
            '<span class="cx-msg__meta"><time>' + hhmm(now) + '</time><span class="cx-msg__clock" aria-label="Sending"></span></span>' +
            '<span class="cx-msg__progress" hidden><i></i></span>' +
            '</div></div>';
        $msgs.append(html);
        // The pending bubble's "from" is "me"; give it the real id so grouping still works.
        var $p = $msgs.children('.cx-msg').last();
        var $prevOut = $msgs.children('.cx-msg.is-out[data-id]').last();
        if ($prevOut.length) $p.attr('data-from', $prevOut.data('from')).data('from', $prevOut.data('from'));
        tidy();
        toBottom(true);
        return $p;
    }

    function post(fd, $p) {
        fd.append('receiver_id', state.id);
        fd.append('last_day', $p.prevAll('.cx-day').first().length && $p.prevAll('.cx-day').first().data('day') !== $p.data('day')
            ? $p.prevAll('.cx-day').first().data('day') : $p.data('day'));
        var chatId = state.id;
        $p.data('form', fd);
        return $.ajax({
            url: URLS.send, method: 'POST', data: fd, processData: false, contentType: false,
            headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
            xhr: function () {
                var x = $.ajaxSettings.xhr();
                if (x.upload && fd.has('file')) {
                    x.upload.addEventListener('progress', function (e) {
                        if (!e.lengthComputable) return;
                        $p.find('.cx-msg__progress').prop('hidden', false).find('i').css('width', Math.round(e.loaded / e.total * 100) + '%');
                    });
                }
                return x;
            }
        }).done(function (r) {
            var d = r.data || {};
            if (chatId !== state.id) return;
            if ($msgs.children('.cx-msg[data-id="' + d.id + '"]').length) { $p.remove(); tidy(); return; }
            var $n = $($.parseHTML($.trim(d.html))).filter(function () { return this.nodeType === 1; });
            $p.replaceWith($n);
            if (+d.id > state.lastId) state.lastId = +d.id;
            if (window.Iconify && Iconify.scan) Iconify.scan($msgs[0]);
            tidy();
            if (nearBottom()) toBottom(false);
        }).fail(function (xhr) {
            $p.removeClass('is-pending').addClass('is-failed').attr('title', errorOf(xhr))
                .find('.cx-msg__progress').prop('hidden', true);
            $p.find('.cx-msg__clock').replaceWith('<span class="cx-msg__fail" role="button" tabindex="0" aria-label="Not sent. Tap for options">!</span>');
            toast(errorOf(xhr, 'Your message was not sent.'));
        });
    }

    function sendText() {
        var text = $.trim($input.val());
        if (!text || !state.id) return;
        $input.val('').trigger('input');
        var fd = new FormData(); fd.append('type', 'text'); fd.append('message', text);
        post(fd, pendingBubble('', text));
    }

    function sendFile(file, type, caption, extra) {
        var inner = '';
        if (type === 'image') {
            inner = '<a class="cx-msg__photo"><img src="' + URL.createObjectURL(file) + '" alt=""></a>';
        } else if (type === 'audio') {
            inner = '<div class="cx-voice" data-src="' + URL.createObjectURL(file) + '" data-duration="' + ((extra || {}).duration || 0) + '">' +
                '<button type="button" class="cx-voice__play" aria-label="Play"><span class="iconify i-play" data-icon="solar:play-bold"></span><span class="iconify i-pause" data-icon="solar:pause-bold"></span></button>' +
                '<span class="cx-voice__track"><span class="cx-voice__bar"></span><span class="cx-voice__knob"></span></span>' +
                '<span class="cx-voice__time">' + clock((extra || {}).duration) + '</span>' +
                '<span class="cx-voice__mic iconify" data-icon="solar:microphone-3-bold"></span></div>';
        } else {
            var ext = (file.name.split('.').pop() || 'file').toUpperCase().slice(0, 4);
            inner = '<a class="cx-msg__doc"><span class="cx-msg__doc-ic">' + esc(ext) + '</span><span class="cx-msg__doc-body"><b>' +
                esc(file.name) + '</b><small>' + sizeLabel(file.size) + '</small></span></a>';
        }
        var fd = new FormData();
        fd.append('type', type);
        fd.append('file', file, file.name);
        if (caption) fd.append('message', caption);
        $.each(extra || {}, function (k, v) { fd.append(k, v); });
        var $p = pendingBubble(inner, type === 'audio' ? '' : caption);
        if (window.Iconify && Iconify.scan) Iconify.scan($p[0]);
        return post(fd, $p);
    }

    function sendLocation(lat, lng, label) {
        var inner = '<a class="cx-msg__map"><span class="cx-map">' + mapTiles(lat, lng, 260, 150) + '<span class="cx-map__pin"></span></span>' +
            '<span class="cx-msg__place"><b>' + esc(label || 'Shared location') + '</b><small>' + lat.toFixed(5) + ', ' + lng.toFixed(5) + '</small></span></a>';
        var fd = new FormData();
        fd.append('type', 'location'); fd.append('latitude', lat); fd.append('longitude', lng);
        if (label) fd.append('location_label', label);
        post(fd, pendingBubble(inner, ''));
    }

    // Failed message: retry or delete.
    $msgs.on('click keydown', '.cx-msg.is-failed .cx-msg__fail', function (e) {
        if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
        var $p = $(this).closest('.cx-msg');
        var retry = function () {
            var fd = $p.data('form');
            $p.removeClass('is-failed').addClass('is-pending');
            $p.find('.cx-msg__fail').replaceWith('<span class="cx-msg__clock"></span>');
            var copy = new FormData();
            fd.forEach(function (v, k) { if (k !== 'receiver_id' && k !== 'last_day') copy.append(k, v); });
            post(copy, $p);
        };
        if (!window.Swal) return retry();
        Swal.fire({
            title: 'Message not sent', text: $p.attr('title') || '', icon: 'warning',
            showCancelButton: true, confirmButtonText: 'Try again', cancelButtonText: 'Delete it'
        }).then(function (r) {
            if (r.value) retry();
            else if (r.dismiss === 'cancel') { $p.remove(); tidy(); }
        });
    });

    /* ---------- composer ---------- */

    function syncComposer() {
        var el = $input[0];
        el.style.height = 'auto';
        el.style.height = Math.min(el.scrollHeight, 140) + 'px';
        var has = $.trim($input.val()) !== '';
        $send.toggleClass('is-mic', !has && !rec.active).attr('aria-label', has || rec.active ? 'Send' : 'Record voice note');
    }
    $input.on('input', syncComposer);
    $input.on('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey && !TOUCH && !e.isComposing) { e.preventDefault(); sendText(); }
    });
    $send.on('click', function () {
        if (rec.active) return stopRecording(false);
        if ($.trim($input.val())) return sendText();
        startRecording();
    });

    /* Emoji */
    var EMOJI = '😀 😃 😄 😁 😆 😅 😂 🤣 😊 😇 🙂 😉 😍 🥰 😘 😋 😜 🤪 🤗 🤔 🤐 😐 😑 😶 🙄 😏 😬 😌 😔 😪 😴 😷 🤒 🤕 🥵 🥶 😎 🤓 🧐 😕 😟 🙁 😮 😲 😳 🥺 😢 😭 😱 😤 😡 🤬 👍 👎 👌 ✌️ 🤞 🤝 🙏 👏 🙌 👋 💪 👀 ❤️ 🧡 💛 💚 💙 💜 🖤 💯 ✅ ❌ ⚠️ ❗ ❓ 🔥 ⭐ 🎉 🎂 🎁 🏠 🏡 🏢 🔑 🗝️ 🚪 🛏️ 🛁 🚿 🚽 🧹 🧺 🔧 🔨 🪛 🧰 💡 🔌 🚰 💧 🌊 🔥 🪟 🌳 🚗 🅿️ 📦 📄 📝 📅 📌 📍 📷 💰 💵 💳 🧾 📞 ✉️ ⏰ ☀️ 🌧️ ⚡'.split(' ');
    $('#cxEmojiGrid').html(EMOJI.map(function (e) { return '<button type="button">' + e + '</button>'; }).join(''));
    $('#cxEmojiGrid').on('click', 'button', function () {
        var el = $input[0], e = $(this).text(), s = el.selectionStart || el.value.length, en = el.selectionEnd || s;
        el.value = el.value.slice(0, s) + e + el.value.slice(en);
        el.selectionStart = el.selectionEnd = s + e.length;
        syncComposer();
        if (!TOUCH) el.focus();
    });

    function closePops() {
        $('#cxEmoji, #cxAttach').prop('hidden', true);
        $('#cxEmojiBtn, #cxAttachBtn').attr('aria-expanded', 'false');
    }
    function togglePop($pop, $btn) {
        var open = $pop.prop('hidden');
        closePops();
        $pop.prop('hidden', !open);
        $btn.attr('aria-expanded', open ? 'true' : 'false');
    }
    $('#cxEmojiBtn').on('click', function (e) { e.stopPropagation(); togglePop($('#cxEmoji'), $(this)); });
    $('#cxAttachBtn').on('click', function (e) { e.stopPropagation(); togglePop($('#cxAttach'), $(this)); });
    $(document).on('click', function (e) { if (!$(e.target).closest('.cx-pop').length) closePops(); });

    $('#cxAttach').on('click', '[data-attach]', function () {
        var what = $(this).data('attach');
        closePops();
        if (what === 'photo') $('#cxPickPhoto').trigger('click');
        else if (what === 'camera') $('#cxPickCamera').trigger('click');
        else if (what === 'file') $('#cxPickFile').trigger('click');
        else if (what === 'location') openLocation();
    });

    $('#cxPickPhoto, #cxPickCamera, #cxPickFile').on('change', function () {
        var files = Array.prototype.slice.call(this.files || []);
        this.value = '';
        if (files.length) openPreview(files);
    });

    // Paste a screenshot straight into the message box.
    $input.on('paste', function (e) {
        var items = (e.originalEvent.clipboardData || {}).items || [], files = [];
        for (var i = 0; i < items.length; i++) if (items[i].kind === 'file') { var f = items[i].getAsFile(); if (f) files.push(f); }
        if (files.length) { e.preventDefault(); openPreview(files); }
    });

    // Drag and drop onto the conversation.
    var dragDepth = 0;
    $('#cxConv').on('dragenter', function (e) {
        if (!state.id || !hasFiles(e)) return; e.preventDefault(); dragDepth++; $(this).addClass('is-dropping');
    }).on('dragover', function (e) {
        if (state.id && hasFiles(e)) e.preventDefault();
    }).on('dragleave', function () {
        if (--dragDepth <= 0) { dragDepth = 0; $(this).removeClass('is-dropping'); }
    }).on('drop', function (e) {
        if (!state.id || !hasFiles(e)) return;
        e.preventDefault(); dragDepth = 0; $(this).removeClass('is-dropping');
        openPreview(Array.prototype.slice.call(e.originalEvent.dataTransfer.files));
    });
    function hasFiles(e) { var dt = e.originalEvent && e.originalEvent.dataTransfer; return dt && Array.prototype.indexOf.call(dt.types || [], 'Files') !== -1; }

    /* ---------- photo / document preview ---------- */

    var preview = { items: [], index: 0 };

    function isImage(f) { return /^image\/(jpeg|png|gif|webp)$/i.test(f.type); }

    function openPreview(files) {
        if (!state.id) return;
        preview.items = files.map(function (f) {
            return { file: f, kind: isImage(f) ? 'image' : 'file', url: isImage(f) ? URL.createObjectURL(f) : null };
        });
        preview.index = 0;
        $('#cxCaption').val('');
        drawPreview();
        openSheet($('#cxPreview'));
        if (!TOUCH) setTimeout(function () { $('#cxCaption').trigger('focus'); }, 60);
    }

    function drawPreview() {
        var items = preview.items;
        if (!items.length) return closeSheet($('#cxPreview'));
        preview.index = Math.min(preview.index, items.length - 1);
        var it = items[preview.index], photos = items.filter(function (i) { return i.kind === 'image'; }).length;
        $('#cxPreviewTitle').text(items.length > 1 ? items.length + ' files' : (it.kind === 'image' ? 'Send photo' : 'Send document'));
        $('#cxPreviewStage').html(it.kind === 'image'
            ? '<img src="' + it.url + '" alt="">'
            : '<div class="cx-sheet__doc"><span class="cx-msg__doc-ic">' + esc((it.file.name.split('.').pop() || 'FILE').toUpperCase().slice(0, 4)) +
              '</span><b>' + esc(it.file.name) + '</b><small>' + sizeLabel(it.file.size) + '</small></div>');
        $('#cxPreviewThumbs').html(items.length < 2 ? '' : items.map(function (i, n) {
            return '<button type="button" class="' + (n === preview.index ? 'is-on' : '') + '" data-n="' + n + '">' +
                (i.kind === 'image' ? '<img src="' + i.url + '" alt="">' : '<span>' + esc((i.file.name.split('.').pop() || '').toUpperCase().slice(0, 4)) + '</span>') +
                '<i data-remove="' + n + '" aria-label="Remove">×</i></button>';
        }).join(''));
        $('#cxCaption').attr('placeholder', photos ? 'Add a caption' : 'Add a message');
    }

    $('#cxPreviewThumbs').on('click', 'button', function (e) {
        var rm = $(e.target).closest('[data-remove]');
        if (rm.length) { preview.items.splice(+rm.data('remove'), 1); } else { preview.index = +$(this).data('n'); }
        drawPreview();
    });

    $('#cxCaption').on('keydown', function (e) { if (e.key === 'Enter' && !e.isComposing) { e.preventDefault(); $('#cxPreviewSend').trigger('click'); } });

    $('#cxPreviewSend').on('click', function () {
        var items = preview.items.slice(), caption = $.trim($('#cxCaption').val());
        closeSheet($('#cxPreview'));
        // One at a time, in order, so they arrive as picked.
        var chain = $.Deferred().resolve().promise();
        items.forEach(function (it, n) {
            chain = chain.then(function () {
                return prepare(it).then(function (file) {
                    var max = it.kind === 'image' ? LIMIT.image : LIMIT.file;
                    if (file.size > max) { toast(file.name + ' is too big. The limit is ' + sizeLabel(max) + '.'); return $.Deferred().resolve(); }
                    var d = $.Deferred();
                    sendFile(file, it.kind, n === 0 ? caption : '').always(function () { d.resolve(); });
                    return d.promise();
                });
            });
        });
    });

    // Big phone photos are scaled down to 2048px before upload, like most chat apps.
    function prepare(it) {
        var d = $.Deferred(), f = it.file;
        if (it.kind !== 'image' || /gif/i.test(f.type) || f.size < 1.5 * 1048576 || !window.createImageBitmap) return d.resolve(f).promise();
        createImageBitmap(f).then(function (bmp) {
            var scale = Math.min(1, 2048 / Math.max(bmp.width, bmp.height)),
                c = document.createElement('canvas');
            c.width = Math.round(bmp.width * scale); c.height = Math.round(bmp.height * scale);
            var ctx = c.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
            ctx.drawImage(bmp, 0, 0, c.width, c.height);
            c.toBlob(function (b) {
                if (!b || b.size >= f.size) return d.resolve(f);
                d.resolve(new File([b], f.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }));
            }, 'image/jpeg', 0.85);
        }).catch(function () { d.resolve(f); });
        return d.promise();
    }

    /* ---------- sheets ---------- */

    var lastFocus = null;
    function openSheet($s) { lastFocus = document.activeElement; $s.prop('hidden', false); $('body').addClass('cx-chat-locked'); }
    function closeSheet($s) {
        $s.prop('hidden', true);
        if (!$('.cx-sheet:not([hidden]), .cx-viewer:not([hidden])').length) $('body').removeClass('cx-chat-locked');
        if (lastFocus && lastFocus.focus) lastFocus.focus();
        if ($s.is('#cxLocation')) stopWatch();
    }
    $root.on('click', '.cx-sheet [data-close], .cx-viewer [data-close]', function () { closeSheet($(this).closest('.cx-sheet, .cx-viewer')); });
    $root.on('click', '.cx-sheet', function (e) { if (e.target === this) closeSheet($(this)); });

    /* ---------- location ---------- */

    var loc = { pos: null, watch: null };
    function stopWatch() { if (loc.watch != null && navigator.geolocation) navigator.geolocation.clearWatch(loc.watch); loc.watch = null; }

    function openLocation() {
        if (!state.id) return;
        loc.pos = null;
        $('#cxLocLabel').val('');
        $('#cxLocSend').prop('disabled', true);
        $('#cxLocRetry').prop('hidden', true);
        $('#cxLocMap').removeClass('has-map').find('img').remove();
        openSheet($('#cxLocation'));
        locate();
    }

    function locate() {
        var $s = $('#cxLocState').removeClass('is-error');
        $('#cxLocRetry').prop('hidden', true);
        if (!window.isSecureContext || !navigator.geolocation) {
            $s.addClass('is-error').text('Location needs a secure (https) connection and a browser that supports it.');
            return;
        }
        $s.html('<span class="cx-spin"></span> Finding where you are…');
        stopWatch();
        loc.watch = navigator.geolocation.watchPosition(function (p) {
            var better = !loc.pos || p.coords.accuracy < loc.pos.coords.accuracy;
            if (!better) return;
            loc.pos = p;
            var $m = $('#cxLocMap'), w = $m.innerWidth() || 360, h = $m.innerHeight() || 200;
            $m.find('img').remove();
            $m.prepend(mapTiles(p.coords.latitude, p.coords.longitude, w, h, p.coords.accuracy > 500 ? 14 : 16)).addClass('has-map');
            $s.text('Accurate to about ' + Math.round(p.coords.accuracy) + ' m');
            $('#cxLocSend').prop('disabled', false);
        }, function (err) {
            if (loc.pos) return;
            stopWatch();
            $s.addClass('is-error').text(err.code === 1
                ? 'Location access is blocked. Allow location for this site in your browser settings, then try again.'
                : err.code === 3 ? 'Finding your location took too long. Move closer to a window, then try again.'
                : 'Your location is not available right now.');
            $('#cxLocRetry').prop('hidden', false);
        }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 15000 });
    }
    $('#cxLocRetry').on('click', locate);
    $('#cxLocSend').on('click', function () {
        if (!loc.pos) return;
        var c = loc.pos.coords, label = $.trim($('#cxLocLabel').val());
        closeSheet($('#cxLocation'));
        sendLocation(c.latitude, c.longitude, label);
    });

    /* ---------- voice notes ---------- */

    var rec = { active: false, recorder: null, stream: null, chunks: [], start: 0, timer: null, cancel: false, ctx: null, analyser: null, raf: null };

    function pickAudioType() {
        var types = ['audio/webm;codecs=opus', 'audio/ogg;codecs=opus', 'audio/mp4', 'audio/webm'];
        for (var i = 0; i < types.length; i++) if (window.MediaRecorder && MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(types[i])) return types[i];
        return '';
    }

    function startRecording() {
        if (!state.id || rec.active) return;
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !window.MediaRecorder) {
            return toast('Voice notes are not supported in this browser.');
        }
        navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
            var type = pickAudioType();
            rec.stream = stream; rec.chunks = []; rec.cancel = false;
            rec.recorder = new MediaRecorder(stream, type ? { mimeType: type } : undefined);
            rec.recorder.ondataavailable = function (e) { if (e.data && e.data.size) rec.chunks.push(e.data); };
            rec.recorder.onstop = finishRecording;
            rec.recorder.start(250);
            rec.active = true; rec.start = Date.now();
            $root.addClass('is-recording');
            $('#cxBar').prop('hidden', true); $('#cxRec').prop('hidden', false);
            syncComposer();
            rec.timer = setInterval(function () {
                var s = (Date.now() - rec.start) / 1000;
                $('#cxRecTime').text(clock(s));
                if (s >= 300) stopRecording(false);
            }, 250);
            drawWave(stream);
        }).catch(function (err) {
            toast(err && err.name === 'NotAllowedError'
                ? 'Microphone access is blocked. Allow it for this site in your browser settings.'
                : 'No microphone was found.');
        });
    }

    function drawWave(stream) {
        var $w = $('#cxRecWave').empty(), bars = [];
        for (var i = 0; i < 28; i++) bars.push($('<i>').appendTo($w)[0]);
        try {
            rec.ctx = new (window.AudioContext || window.webkitAudioContext)();
            rec.analyser = rec.ctx.createAnalyser(); rec.analyser.fftSize = 256;
            rec.ctx.createMediaStreamSource(stream).connect(rec.analyser);
        } catch (e) { return; }
        var data = new Uint8Array(rec.analyser.frequencyBinCount), levels = bars.map(function () { return 0.1; }), tick = 0;
        (function loop() {
            if (!rec.active) return;
            rec.analyser.getByteTimeDomainData(data);
            var peak = 0;
            for (var j = 0; j < data.length; j++) peak = Math.max(peak, Math.abs(data[j] - 128) / 128);
            if (++tick % 4 === 0) { levels.shift(); levels.push(Math.max(0.1, Math.min(1, peak * 2.2))); }
            bars.forEach(function (b, k) { b.style.transform = 'scaleY(' + levels[k] + ')'; });
            rec.raf = requestAnimationFrame(loop);
        })();
    }

    function stopRecording(cancel) {
        if (!rec.active) return;
        rec.cancel = !!cancel;
        rec.active = false;
        clearInterval(rec.timer); cancelAnimationFrame(rec.raf);
        if (rec.ctx) { rec.ctx.close().catch(function () {}); rec.ctx = null; }
        try { rec.recorder.stop(); } catch (e) { finishRecording(); }
        $root.removeClass('is-recording');
        $('#cxRec').prop('hidden', true); $('#cxBar').prop('hidden', false);
        syncComposer();
    }

    function finishRecording() {
        if (rec.stream) rec.stream.getTracks().forEach(function (tr) { tr.stop(); });
        var secs = Math.round((Date.now() - rec.start) / 1000);
        if (rec.cancel || !rec.chunks.length) return;
        if (secs < 1) return toast('Hold on a little longer to record a voice note.');
        var type = (rec.recorder && rec.recorder.mimeType) || 'audio/webm',
            ext = /ogg/.test(type) ? 'ogg' : /mp4/.test(type) ? 'm4a' : 'webm',
            blob = new Blob(rec.chunks, { type: type.split(';')[0] });
        if (blob.size > LIMIT.audio) return toast('That voice note is too long to send.');
        sendFile(new File([blob], 'voice-note.' + ext, { type: blob.type }), 'audio', '', { duration: secs });
    }
    $('#cxRecCancel').on('click', function () { stopRecording(true); });

    // Playback.
    var playing = null;
    $msgs.on('click', '.cx-voice__play', function () {
        var $v = $(this).closest('.cx-voice'), a = $v.data('audio');
        if (!a) {
            a = new Audio($v.data('src')); a.preload = 'metadata';
            $v.data('audio', a);
            var dur = function () { return isFinite(a.duration) && a.duration > 0 ? a.duration : (+$v.data('duration') || 0); };
            a.addEventListener('timeupdate', function () {
                var d = dur(), p = d ? Math.min(1, a.currentTime / d) : 0;
                $v.find('.cx-voice__bar').css('width', p * 100 + '%');
                $v.find('.cx-voice__knob').css('left', p * 100 + '%');
                $v.find('.cx-voice__time').text(clock(a.currentTime));
            });
            a.addEventListener('ended', function () {
                $v.removeClass('is-playing');
                $v.find('.cx-voice__bar').css('width', 0); $v.find('.cx-voice__knob').css('left', 0);
                $v.find('.cx-voice__time').text(clock(dur()));
            });
            a.addEventListener('pause', function () { $v.removeClass('is-playing'); });
            a.addEventListener('play', function () { $v.addClass('is-playing'); });
        }
        if (a.paused) {
            if (playing && playing !== a) playing.pause();
            playing = a; a.play().catch(function () { toast('This voice note could not be played.'); });
        } else a.pause();
    });
    $msgs.on('click', '.cx-voice__track', function (e) {
        var $v = $(this).closest('.cx-voice'), a = $v.data('audio');
        if (!a) return;
        var d = isFinite(a.duration) && a.duration > 0 ? a.duration : (+$v.data('duration') || 0),
            r = this.getBoundingClientRect();
        if (d) a.currentTime = Math.max(0, Math.min(1, (e.clientX - r.left) / r.width)) * d;
    });

    /* ---------- photo viewer ---------- */

    var viewer = { list: [], i: 0 };
    $msgs.on('click', '.cx-msg__photo[href]', function (e) {
        e.preventDefault();
        viewer.list = $msgs.find('.cx-msg__photo[href]').toArray();
        viewer.i = viewer.list.indexOf(this);
        showPhoto();
        openSheet($('#cxViewer'));
    });
    function showPhoto() {
        var a = viewer.list[viewer.i]; if (!a) return;
        var $m = $(a).closest('.cx-msg');
        $('#cxViewerImg').attr('src', a.href);
        $('#cxViewerDl').attr('href', $(a).data('download'));
        $('#cxViewerCaption').text($m.find('.cx-msg__text').text());
        $('#cxViewerInfo').text(($m.hasClass('is-out') ? 'You' : $('#cxHeadName').text()) + ' · ' + $m.find('time').attr('title'));
        $('#cxViewerPrev').prop('hidden', viewer.i <= 0);
        $('#cxViewerNext').prop('hidden', viewer.i >= viewer.list.length - 1);
    }
    $('#cxViewerPrev').on('click', function () { viewer.i--; showPhoto(); });
    $('#cxViewerNext').on('click', function () { viewer.i++; showPhoto(); });

    /* ---------- search inside the chat ---------- */

    var find = { hits: [], i: -1 };
    function closeFind() {
        $('#cxFind').prop('hidden', true); $('#cxFindInput').val('');
        $msgs.find('.is-match, .is-hit').removeClass('is-match is-hit'); find.hits = []; $('#cxFindCount').text('');
    }
    $('#cxFindToggle').on('click', function () {
        if ($('#cxFind').prop('hidden')) { $('#cxFind').prop('hidden', false); $('#cxFindInput').trigger('focus'); } else closeFind();
    });
    $('#cxFindClose').on('click', closeFind);
    $('#cxFindInput').on('input', function () {
        var q = $.trim(this.value).toLowerCase();
        $msgs.find('.is-match, .is-hit').removeClass('is-match is-hit');
        find.hits = !q ? [] : $msgs.children('.cx-msg').filter(function () {
            return $(this).find('.cx-msg__text, .cx-msg__doc-body b, .cx-msg__place b').text().toLowerCase().indexOf(q) !== -1;
        }).addClass('is-match').toArray();
        find.i = find.hits.length;
        stepFind(-1);
    }).on('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); stepFind(e.shiftKey ? 1 : -1); }
        if (e.key === 'Escape') closeFind();
    });
    function stepFind(dir) {
        if (!find.hits.length) { $('#cxFindCount').text($('#cxFindInput').val() ? '0' : ''); return; }
        find.i = (find.i + dir + find.hits.length) % find.hits.length;
        $msgs.find('.is-hit').removeClass('is-hit');
        var el = $(find.hits[find.i]).addClass('is-hit')[0];
        el.scrollIntoView({ block: 'center', behavior: REDUCED ? 'auto' : 'smooth' });
        $('#cxFindCount').text((find.i + 1) + ' / ' + find.hits.length);
    }
    $('#cxFindUp').on('click', function () { stepFind(-1); });
    $('#cxFindDown').on('click', function () { stepFind(1); });

    /* ---------- wiring ---------- */

    $list.on('click', '.cx-chat__item', function () { openChat($(this).data('id')); });
    $('#cxBack').on('click', closeChat);
    $('#cxChatSearch').on('input', applyFilter);
    $('.cx-chat__filters').on('click', 'button', function () {
        state.filter = $(this).data('filter');
        $(this).addClass('is-on').attr('aria-selected', 'true').siblings().removeClass('is-on').attr('aria-selected', 'false');
        applyFilter();
    });
    $scroll.on('scroll', function () {
        if (this.scrollTop < 80) loadOlder();
        if (nearBottom()) { state.unseenBelow = 0; $jump.prop('hidden', true); }
        else if (!state.unseenBelow) { $('#cxJumpN').text(''); $jump.prop('hidden', this.scrollHeight - this.scrollTop - this.clientHeight < 600); }
    });
    $jump.on('click', function () { toBottom(true); });

    $(document).on('keydown', function (e) {
        if (e.key !== 'Escape' && e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
        var $v = $('#cxViewer');
        if (!$v.prop('hidden')) {
            if (e.key === 'Escape') closeSheet($v);
            else if (e.key === 'ArrowLeft' && viewer.i > 0) { viewer.i--; showPhoto(); }
            else if (e.key === 'ArrowRight' && viewer.i < viewer.list.length - 1) { viewer.i++; showPhoto(); }
            return;
        }
        if (e.key !== 'Escape') return;
        var $open = $('.cx-sheet:not([hidden])');
        if ($open.length) return closeSheet($open.last());
        if (!$('#cxEmoji').prop('hidden') || !$('#cxAttach').prop('hidden')) return closePops();
        if (rec.active) return stopRecording(true);
    });

    window.addEventListener('beforeunload', function (e) {
        if ($msgs.children('.is-pending').length) { e.preventDefault(); e.returnValue = ''; }
    });

    syncComposer();
    applyFilter();
    setTotal(+$('.cx-nav-chat-count').first().text() || 0);
    var start = $root.data('active') || (!TOUCH && window.innerWidth > 991 ? $list.children('.cx-chat__item').first().data('id') : null);
    if (start) openChat(start, { keepUrl: !$root.data('active') });
    schedulePoll();
})(jQuery);
