/* Property wizard, Units step: steppers, add/remove, copy first unit, auto-name, photo preview.
 * The step is re-rendered by AJAX, so every handler is delegated from document. */
(function () {
    "use strict";
    var nextKey = 1000;
    var copyFields = ["bedroom", "bath", "kitchen", "square_feet", "parking", "condition", "amenities"];

    function cards() { return Array.prototype.slice.call(document.querySelectorAll("#cxUnits .cx-ucard")); }
    function field(card, name) { return card.querySelector('[name^="multiple[' + name + ']"]'); }

    function renumber() {
        var list = cards();
        list.forEach(function (c, i) {
            var num = c.querySelector(".cx-ucard__num");
            if (num && num.textContent !== String(i + 1)) num.textContent = i + 1;
        });
        var count = document.getElementById("cxUnitCount");
        if (count && count.textContent !== String(list.length)) count.textContent = list.length;
        // Never allow removing the last unit.
        list.forEach(function (c) {
            var btn = c.querySelector(".cx-ucard__remove");
            if (btn && !btn.hasAttribute("data-let")) btn.disabled = list.length < 2;
        });
    }

    function addCard(focus) {
        var tpl = document.getElementById("cxUnitTpl");
        var box = document.getElementById("cxUnits");
        if (!tpl || !box) return null;
        var key = "n" + (nextKey++);
        var html = tpl.innerHTML.replace(/__K__/g, key).replace(/__N__/g, cards().length + 1);
        var wrap = document.createElement("div");
        wrap.innerHTML = html.trim();
        var card = wrap.firstElementChild;
        card.classList.add("is-new");
        box.appendChild(card);
        card.addEventListener("animationend", function () { card.classList.remove("is-new"); }, { once: true });
        renumber();
        if (focus) {
            var input = field(card, "unit_name");
            card.scrollIntoView({ behavior: "smooth", block: "center" });
            if (input) setTimeout(function () { input.focus(); }, 250);
        }
        return card;
    }

    document.addEventListener("click", function (e) {
        var t = e.target;

        var step = t.closest(".cx-step__btn");
        if (step) {
            var input = step.parentNode.querySelector("input");
            var v = (parseInt(input.value, 10) || 0) + parseInt(step.dataset.step, 10);
            var nv = Math.max(0, Math.min(50, v));
            if (String(nv) !== input.value) {
                input.value = nv;
                input.classList.remove("is-bump");
                void input.offsetWidth;
                input.classList.add("is-bump");
            }
            input.dispatchEvent(new Event("change", { bubbles: true }));
            return;
        }

        if (t.closest("#cxUnitsAdd")) {
            addCard(true);
            return;
        }

        var remove = t.closest(".cx-ucard__remove");
        if (remove && !remove.disabled) {
            var card = remove.closest(".cx-ucard");
            var name = (field(card, "unit_name").value || "").trim();
            var existing = card.dataset.existing === "1";
            var go = function () {
                var reduce = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
                if (reduce) { card.remove(); renumber(); return; }
                card.classList.add("is-leaving");
                setTimeout(function () { card.remove(); renumber(); }, 260);
            };
            if (existing && window.Swal) {
                Swal.fire({
                    title: name ? "Remove " + name + "?" : "Remove this unit?",
                    text: "It will be deleted when you save this step.",
                    icon: "warning", showCancelButton: true,
                    confirmButtonText: "Remove", cancelButtonText: "Keep it"
                }).then(function (r) { if (r.value || r.isConfirmed) go(); });
            } else {
                go();
            }
            return;
        }

        if (t.closest("#cxUnitsCopy")) {
            var list = cards();
            if (list.length < 2) return;
            var first = list[0];
            list.slice(1).forEach(function (c) {
                copyFields.forEach(function (f) {
                    var src = field(first, f), dst = field(c, f);
                    if (src && dst) dst.value = src.value;
                });
            });
            if (window.toastr) toastr.success("Copied to " + (list.length - 1) + " unit" + (list.length > 2 ? "s" : "") + ". Names and photos were left as they were.");
            return;
        }

        if (t.closest("#cxUnitsName")) {
            var filled = 0;
            var used = {};
            cards().forEach(function (c) { var v = field(c, "unit_name").value.trim().toLowerCase(); if (v) used[v] = 1; });
            cards().forEach(function (c, i) {
                var input = field(c, "unit_name");
                if (input.value.trim()) return;
                var n = i + 1, name = "Unit " + n;
                while (used[name.toLowerCase()]) { n++; name = "Unit " + n; }
                used[name.toLowerCase()] = 1;
                input.value = name;
                input.classList.remove("is-invalid");
                filled++;
            });
            if (window.toastr) toastr[filled ? "success" : "info"](filled ? "Named " + filled + " unit" + (filled > 1 ? "s" : "") + "." : "Every unit already has a name.");
        }
    });

    // Photo preview.
    document.addEventListener("change", function (e) {
        var input = e.target;
        if (!input.classList || !input.classList.contains("cx-uphoto__input")) return;
        var pick = input.closest(".cx-uphoto__pick");
        var img = pick.querySelector(".cx-uphoto__img");
        var label = pick.querySelector(".cx-uphoto__name");
        var file = input.files && input.files[0];
        if (!file) return;
        label.textContent = file.name;
        if (/^image\//.test(file.type)) {
            img.src = URL.createObjectURL(file);
            img.hidden = false;
        }
    });

    // Name is the only required field: check before the AJAX submit runs.
    document.addEventListener("submit", function (e) {
        var form = e.target;
        if (!form.classList || !form.classList.contains("cx-units-form")) return;
        var firstBad = null, seen = {};
        cards().forEach(function (c) {
            var input = field(c, "unit_name");
            var v = input.value.trim().toLowerCase();
            var bad = !v || seen[v];
            input.classList.toggle("is-invalid", !!bad);
            input.title = !v ? "Give this unit a name" : (seen[v] ? "Two units have this name" : "");
            if (bad && !firstBad) firstBad = input;
            if (v) seen[v] = 1;
        });
        if (firstBad) {
            e.preventDefault();
            e.stopImmediatePropagation();
            firstBad.focus();
            if (window.toastr) toastr.error(firstBad.title + ".");
        }
    }, true);

    document.addEventListener("input", function (e) {
        if (e.target.classList && e.target.classList.contains("cx-ucard__name-input")) e.target.classList.remove("is-invalid");
    });

    // Initial state after each render of the step.
    new MutationObserver(function () { if (document.getElementById("cxUnits")) renumber(); })
        .observe(document.body, { childList: true, subtree: true });
})();

// Leaving for a tenant's page: warn first if this step has unsaved changes.
document.addEventListener("click", function (e) {
    var link = e.target.closest && e.target.closest("a.cx-tenant-link");
    if (!link || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
    if (!window.cxStepDirty || !window.Swal) return;
    e.preventDefault();
    Swal.fire({
        title: "Leave without saving?",
        text: "Your unit changes have not been saved yet.",
        icon: "warning", showCancelButton: true,
        confirmButtonText: "Leave without saving", cancelButtonText: "Stay"
    }).then(function (r) { if (r.value || r.isConfirmed) window.location.href = link.href; });
});
