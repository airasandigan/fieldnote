(function () {
    "use strict";

    // Lockout countdown on the answer step (same seeded tiers as log-in).
    (function setupLockout() {
        var box = document.getElementById("lockoutBox");
        var ipBox = document.getElementById("ipBlockBox");
        var boxes = [box, ipBox].filter(Boolean);

        if (!boxes.length) {
            return;
        }

        var reloaded = false;

        function pad(seconds) {
            var m = Math.floor(seconds / 60);
            var s = seconds % 60;
            return m + ":" + String(s).padStart(2, "0");
        }

        function done() {
            return boxes.every(function (item) {
                return Number(item.getAttribute("data-remaining") || 0) <= 0;
            });
        }

        boxes.forEach(function (item) {
            var countdown = item.querySelector(".lockout-countdown");
            var remaining = Math.max(0, Number(item.getAttribute("data-remaining") || 0));

            item.setAttribute("data-remaining", String(remaining));

            if (countdown) {
                countdown.textContent = pad(remaining);
            }

            var interval = window.setInterval(function () {
                remaining = Math.max(0, remaining - 1);
                item.setAttribute("data-remaining", String(remaining));

                if (countdown) {
                    countdown.textContent = pad(remaining);
                }

                if (remaining <= 0) {
                    window.clearInterval(interval);
                }
            }, 1000);
        });

        window.setInterval(function () {
            if (!reloaded && done()) {
                reloaded = true;
                window.location.reload();
            }
        }, 1000);
    })();

    // OTP digits
    var otp = document.getElementById("resetOtp");
    if (otp) {
        otp.addEventListener("input", function () {
            otp.value = otp.value.replace(/\D/g, "").slice(0, 6);
        });
    }

    // Confirm that the two answer boxes match before posting.
    var answer = document.getElementById("resetAnswer");
    var confirm = document.getElementById("resetConfirmAnswer");

    if (answer && confirm) {
        var form = answer.closest("form");

        if (form) {
            form.addEventListener("submit", function (event) {
                if (answer.value.trim() !== confirm.value.trim()) {
                    event.preventDefault();
                    confirm.classList.add("input-invalid");

                    var group = confirm.closest(".field-group");
                    if (group && !group.querySelector("[data-match-error]")) {
                        var error = document.createElement("p");
                        error.className = "field-error";
                        error.setAttribute("role", "alert");
                        error.setAttribute("data-match-error", "1");
                        error.textContent = "Answers do not match.";
                        group.appendChild(error);
                    }

                    confirm.focus();
                }
            });
        }

        confirm.addEventListener("input", function () {
            confirm.classList.remove("input-invalid");
            var group = confirm.closest(".field-group");
            var error = group ? group.querySelector("[data-match-error]") : null;
            if (error) {
                error.remove();
            }
        });
    }
})();
