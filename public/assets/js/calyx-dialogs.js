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
                    showCancelButton: true,
                    confirmButtonText: options.confirmButtonText || "Email",
                    cancelButtonText: options.cancelButtonText || "Cancel",
                    reverseButtons: true,
                    focusCancel: true,
                    didOpen: function () {
                        var icon = Swal.getPopup().querySelector(".swal2-icon");
                        if (icon) {
                            icon.innerHTML =
                                '<span class="iconify" data-icon="solar:letter-bold-duotone" style="width:42px;height:42px;color:#17133f;"></span>';
                            icon.style.display = "flex";
                            icon.style.alignItems = "center";
                            icon.style.justifyContent = "center";
                            icon.style.border = "2px solid #aeb6c8";
                            icon.style.borderRadius = "50%";
                            icon.style.background = "#f7f8fc";
                            if (window.Iconify && window.Iconify.scan) window.Iconify.scan(icon);
                        }
                    }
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
