(function () {
    "use strict";

    function ready() {
        if (!window.Swal) return;

        window.CalyxDialog = {
            envelope: function (options) {
                options = options || {};
                return Swal.fire({
                    customClass: { container: "calyx-swal", popup: "calyx-swal-envelope" },
                    title: options.title || "Email invoice",
                    text: options.text || "",
                    icon: "question",
                    iconHtml: '<svg viewBox="0 0 24 24" width="42" height="42" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><rect x="2.5" y="4.5" width="19" height="15" rx="3" stroke="#17133f" stroke-width="1.8"/><path d="M4 7L12 13L20 7" stroke="#17133f" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
                    showCancelButton: true,
                    confirmButtonText: options.confirmButtonText || "Email",
                    cancelButtonText: options.cancelButtonText || "Cancel",
                    reverseButtons: true,
                    focusCancel: true
                }).then(function (result) {
                    return !!result.isConfirmed;
                });
            },

            confirm: function (options) {
                options = options || {};
                return Swal.fire({
                    customClass: { container: "calyx-swal", popup: "calyx-swal-popup" },
                    title: options.title || "Are you sure?",
                    text: options.text || "",
                    html: options.html,
                    icon: options.icon || "question",
                    showCancelButton: options.showCancelButton !== false,
                    confirmButtonText: options.confirmButtonText || "Continue",
                    cancelButtonText: options.cancelButtonText || "Cancel",
                    confirmButtonColor: options.confirmButtonColor || "#17133f",
                    cancelButtonColor: "#fff",
                    reverseButtons: true,
                    focusCancel: options.focusCancel !== false,
                    allowOutsideClick: options.allowOutsideClick !== false
                }).then(function (result) {
                    return !!result.isConfirmed;
                });
            },

            success: function (title, text) {
                return Swal.fire({
                    customClass: { container: "calyx-swal" },
                    title: title || "Done",
                    text: text || "",
                    icon: "success",
                    timer: 2200,
                    timerProgressBar: true,
                    showConfirmButton: false
                });
            },

            error: function (title, text) {
                return Swal.fire({
                    customClass: { container: "calyx-swal" },
                    title: title || "Something went wrong",
                    text: text || "",
                    icon: "error",
                    confirmButtonText: "OK"
                });
            },

            loading: function (title, text) {
                return Swal.fire({
                    customClass: { container: "calyx-swal" },
                    title: title || "Please wait",
                    text: text || "",
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    showConfirmButton: false,
                    didOpen: function () {
                        Swal.showLoading();
                    }
                });
            },

            close: function () {
                if (Swal.isLoading()) Swal.close();
            }
        };

        function modernizeModal(modal) {
            modal.classList.add("calyx-modern-modal");
        }
        document.querySelectorAll(".modal").forEach(modernizeModal);
        if (window.MutationObserver) {
            new MutationObserver(function (mutations) {
                mutations.forEach(function (mutation) {
                    mutation.addedNodes.forEach(function (node) {
                        if (node.nodeType === 1) {
                            if (node.classList && node.classList.contains("modal")) modernizeModal(node);
                            node.querySelectorAll && node.querySelectorAll(".modal").forEach(modernizeModal);
                        }
                    });
                });
            }).observe(document.documentElement, { childList: true, subtree: true });
        }

        // Modern replacement for native alert() while keeping existing script calls compatible.
        window.alert = function (message) {
            if (window.CalyxDialog) {
                window.CalyxDialog.error("Notice", String(message || ""));
            }
        };
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", ready);
    } else {
        ready();
    }
})();
