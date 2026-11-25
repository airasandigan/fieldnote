(function () {
    "use strict";

    // ---------------------------------------------------------------------
    // Lockout / IP-block countdown
    // ---------------------------------------------------------------------
    (function setupLockoutCountdowns() {
        var boxes = [
            document.getElementById("lockoutBox"),
            document.getElementById("ipBlockBox")
        ].filter(Boolean);

        if (!boxes.length) {
            return;
        }

        var loginButton = document.getElementById("loginButton");
        var registerLink = document.getElementById("registerLink");
        var reloaded = false;

        function format(seconds) {
            var minutes = Math.floor(seconds / 60);
            var rest = seconds % 60;
            return minutes + ":" + String(rest).padStart(2, "0");
        }

        function allDone() {
            return boxes.every(function (box) {
                return Number(box.getAttribute("data-remaining") || 0) <= 0;
            });
        }

        boxes.forEach(function (box) {
            var countdown = box.querySelector(".lockout-countdown");
            var remaining = Math.max(0, Number(box.getAttribute("data-remaining") || 0));

            box.setAttribute("data-remaining", String(remaining));

            if (countdown) {
                countdown.textContent = format(remaining);
            }

            var interval = window.setInterval(function () {
                remaining = Math.max(0, remaining - 1);
                box.setAttribute("data-remaining", String(remaining));

                if (countdown) {
                    countdown.textContent = format(remaining);
                }

                if (remaining <= 0) {
                    window.clearInterval(interval);
                }
            }, 1000);
        });

        if (loginButton) {
            loginButton.disabled = true;
        }

        if (registerLink) {
            registerLink.setAttribute("aria-disabled", "true");
            registerLink.setAttribute("tabindex", "-1");
            registerLink.classList.add("disabled-link");
        }

        window.setInterval(function () {
            if (!reloaded && allDone()) {
                reloaded = true;
                window.location.reload();
            }
        }, 1000);
    })();

    // ---------------------------------------------------------------------
    // Lightweight client checks. The server remains authoritative.
    // ---------------------------------------------------------------------
    var loginForm = document.getElementById("loginForm");

    if (loginForm) {
        loginForm.addEventListener("submit", function (event) {
            var username = document.getElementById("loginUsername");
            var password = document.getElementById("loginPassword");
            var captcha = document.getElementById("loginCaptcha");
            var invalid = null;

            if (username && !username.value.trim()) {
                username.classList.add("input-invalid");
                invalid = username;
            }
            if (password && !password.value) {
                password.classList.add("input-invalid");
                invalid = invalid || password;
            }
            if (captcha && captcha.value.trim().length !== 6) {
                captcha.classList.add("input-invalid");
                invalid = invalid || captcha;
            }

            if (invalid) {
                event.preventDefault();
                invalid.focus();
            }
        });
    }

    var otpInput = document.getElementById("otp");
    if (otpInput) {
        otpInput.addEventListener("input", function () {
            otpInput.value = otpInput.value.replace(/\D/g, "").slice(0, 6);
        });
    }
})();
