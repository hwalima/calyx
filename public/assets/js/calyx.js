/* Calyx Properties: theme behaviour.
   Loaded after jQuery, SweetAlert2 and toastr, before the app's own scripts. */
(function () {
    "use strict";

    var root = document.documentElement;
    var reduceMotion = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;

    /* ---------- Light / dark theme ---------- */
    function setTheme(theme) {
        if (theme === "dark") root.setAttribute("data-theme", "dark");
        else root.removeAttribute("data-theme");
        try { localStorage.setItem("cx-theme", theme); } catch (e) {}
        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) meta.setAttribute("content", theme === "dark" ? "#0c0b1f" : "#15123b");
    }

    document.addEventListener("click", function (e) {
        var btn = e.target.closest && e.target.closest("#cxThemeToggle");
        if (!btn) return;
        var next = root.getAttribute("data-theme") === "dark" ? "light" : "dark";

        // Circular reveal from the button, where the browser supports it.
        if (!document.startViewTransition || reduceMotion) { setTheme(next); return; }
        var r = btn.getBoundingClientRect();
        var x = r.left + r.width / 2, y = r.top + r.height / 2;
        var radius = Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y));
        document.startViewTransition(function () { setTheme(next); }).ready.then(function () {
            root.animate(
                { clipPath: ["circle(0 at " + x + "px " + y + "px)", "circle(" + radius + "px at " + x + "px " + y + "px)"] },
                { duration: 520, easing: "cubic-bezier(.2,.8,.2,1)", pseudoElement: "::view-transition-new(root)" }
            );
        });
    });

    /* ---------- Dialogs (SweetAlert2) ---------- */
    if (window.Swal && Swal.mixin) {
        var base = Swal;
        var themed = base.mixin({
            buttonsStyling: false,
            reverseButtons: true,
            focusCancel: true,
            showClass: { popup: "cx-swal-in", backdrop: "swal2-backdrop-show" },
            hideClass: { popup: "cx-swal-out", backdrop: "swal2-backdrop-hide" },
            customClass: {
                popup: "cx-swal",
                title: "cx-swal__title",
                htmlContainer: "cx-swal__text",
                actions: "cx-swal__actions",
                confirmButton: "cx-btn cx-btn--primary",
                denyButton: "cx-btn cx-btn--danger",
                cancelButton: "cx-btn cx-btn--ghost"
            }
        });

        // Make destructive confirmations look destructive, and replace the
        // template's placeholder copy with plain wording.
        window.Swal = new Proxy(themed, {
            get: function (target, prop) {
                if (prop !== "fire") return target[prop];
                return function (opts) {
                    if (typeof opts === "string") {
                        opts = { title: arguments[0], text: arguments[1], icon: arguments[2] };
                    }
                    opts = Object.assign({}, opts);
                    if (opts.title === "Cancelled" && /imaginary file/.test(opts.text || "")) {
                        return Promise.resolve({ isDismissed: true });
                    }
                    if (opts.html && /<span style="color:red">/.test(opts.html)) {
                        opts.text = opts.html.replace(/<[^>]+>/g, "").trim();
                        delete opts.html;
                        opts.showConfirmButton = false;
                        opts.timerProgressBar = true;
                    }
                    var destructive = opts.icon === "warning" && opts.showCancelButton &&
                        /delete|remove|cancel/i.test((opts.title || "") + (opts.confirmButtonText || ""));
                    if (destructive) {
                        opts.customClass = Object.assign({}, opts.customClass, {
                            popup: "cx-swal cx-swal--danger",
                            title: "cx-swal__title",
                            htmlContainer: "cx-swal__text",
                            actions: "cx-swal__actions",
                            confirmButton: "cx-btn cx-btn--danger",
                            cancelButton: "cx-btn cx-btn--ghost"
                        });
                        opts.iconHtml = '<span class="iconify" data-icon="solar:trash-bin-trash-bold-duotone"></span>';
                    }
                    delete opts.confirmButtonColor;
                    delete opts.cancelButtonColor;
                    return target.fire(opts);
                };
            }
        });
    }

    /* ---------- Toasts ---------- */
    if (window.toastr) {
        toastr.options = Object.assign(toastr.options || {}, {
            closeButton: true,
            progressBar: true,
            newestOnTop: true,
            positionClass: "toast-top-right",
            timeOut: 4500,
            extendedTimeOut: 1500,
            showDuration: 0,
            hideDuration: 200,
            showMethod: "show",
            hideMethod: "fadeOut"
        });
    }

    /* ---------- Page entrance and dashboard figures ---------- */
    function countUp(el) {
        var raw = el.textContent.trim();
        var m = raw.match(/^([^\d-]*)(-?[\d,]*\.?\d+)(.*)$/);
        if (!m) return;
        var target = parseFloat(m[2].replace(/,/g, ""));
        if (!isFinite(target) || target === 0) return;
        var decimals = (m[2].split(".")[1] || "").length;
        var commas = m[2].indexOf(",") > -1;
        var start = null, dur = 900;
        function fmt(v) {
            var s = v.toFixed(decimals);
            if (commas) { var p = s.split("."); p[0] = p[0].replace(/\B(?=(\d{3})+(?!\d))/g, ","); s = p.join("."); }
            return m[1] + s + m[3];
        }
        function step(t) {
            if (start === null) start = t;
            var k = Math.min(1, (t - start) / dur);
            el.textContent = fmt(target * (1 - Math.pow(1 - k, 3)));
            if (k < 1) requestAnimationFrame(step); else el.textContent = raw;
        }
        requestAnimationFrame(step);
    }

    document.addEventListener("DOMContentLoaded", function () {
        if (reduceMotion) return;
        document.body.classList.add("cx-enter");
        document.querySelectorAll(".dashboard-feature-item h2").forEach(countUp);
    });
})();
