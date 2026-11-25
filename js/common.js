(function () {
    "use strict";

    // ---------------------------------------------------------------------
    // Show / hide password
    // ---------------------------------------------------------------------
    document.querySelectorAll("[data-toggle-password]").forEach(function (button) {
        button.addEventListener("click", function () {
            var targetId = button.getAttribute("data-toggle-password");
            var input = document.getElementById(targetId);

            if (!input) {
                return;
            }

            if (input.type === "password") {
                input.type = "text";
                button.textContent = "Hide Password";
                button.setAttribute("aria-pressed", "true");
            } else {
                input.type = "password";
                button.textContent = "Show Password";
                button.setAttribute("aria-pressed", "false");
            }
        });
    });

    // ---------------------------------------------------------------------
    // Resend OTP cooldown (registration, login and reset)
    // ---------------------------------------------------------------------
    (function setupResendCountdown() {
        var button = document.getElementById("resendButton");
        var timer = document.getElementById("resendTimer");

        if (!button || !timer || timer.textContent.indexOf("Limit reached") !== -1) {
            return;
        }

        var remaining = Number(document.body.getAttribute("data-resend-cooldown") || 0);

        function render() {
            if (remaining > 0) {
                button.disabled = true;
                timer.textContent = "Available in " + remaining + "s";
            } else {
                button.disabled = false;
                timer.textContent = "You can request a new code now.";
            }
        }

        render();

        if (remaining > 0) {
            var interval = window.setInterval(function () {
                remaining -= 1;

                if (remaining <= 0) {
                    remaining = 0;
                    window.clearInterval(interval);
                }

                render();
            }, 1000);
        }
    })();

    // ---------------------------------------------------------------------
    // Idle timeout: warning shortly before, then automatic logout.
    // The server enforces the same timeout even if JavaScript is disabled.
    // ---------------------------------------------------------------------
    (function setupIdleTimeout() {
        var idleSeconds = Number(document.body.getAttribute("data-idle-seconds") || 0);

        if (!idleSeconds) {
            return;
        }

        var warning = document.getElementById("idleWarning");
        var countdown = document.getElementById("idleCountdown");
        var stayButton = document.getElementById("idleStay");
        var timeoutMs = idleSeconds * 1000;
        var warningThreshold = Math.min(60000, Math.max(3000, Math.floor(timeoutMs / 2)));
        var pingInterval = Math.max(2000, Math.min(30000, Math.floor(timeoutMs / 2)));
        var lastActivity = Number(document.body.getAttribute("data-last-activity") || Math.floor(Date.now() / 1000)) * 1000;
        var lastPing = 0;
        var warningShown = false;
        var finished = false;

        function remaining() {
            return Math.max(0, timeoutMs - (Date.now() - lastActivity));
        }

        function showWarning(value) {
            if (!warning) {
                return;
            }

            warning.classList.add("show");
            warningShown = true;

            if (countdown) {
                countdown.textContent = String(Math.max(0, Math.ceil(value / 1000)));
            }
        }

        function hideWarning() {
            if (warning) {
                warning.classList.remove("show");
            }
            warningShown = false;
        }

        function tick() {
            if (finished) {
                return;
            }

            var left = remaining();

            if (left <= 0) {
                finished = true;
                var logoutUrl = document.body.getAttribute("data-logout-url") || "logout.php";
                window.location.href = logoutUrl + (logoutUrl.indexOf("?") === -1 ? "?" : "&") + "timeout=1";
                return;
            }

            if (left <= warningThreshold) {
                showWarning(left);
            } else if (warningShown) {
                hideWarning();
            }
        }

        function ping() {
            var url = document.body.getAttribute("data-ping-url");

            if (!url) {
                return;
            }

            fetch(url, {
                method: "GET",
                cache: "no-store",
                headers: { "X-Requested-With": "XMLHttpRequest" }
            }).then(function (response) {
                if (response.status === 401) {
                    window.location.href = document.body.getAttribute("data-login-url") || "login.php";
                }
            }).catch(function () {
                // A failed keep-alive does not interrupt the current page.
            });
        }

        function markActivity() {
            var now = Date.now();
            lastActivity = now;

            if (now - lastPing > pingInterval) {
                lastPing = now;
                ping();
            }

            if (remaining() > warningThreshold) {
                hideWarning();
            }
        }

        ["mousemove", "keydown", "click", "scroll", "touchstart"].forEach(function (eventName) {
            document.addEventListener(eventName, markActivity, { passive: true });
        });

        if (stayButton) {
            stayButton.addEventListener("click", function () {
                lastActivity = Date.now();
                lastPing = lastActivity;
                hideWarning();
                ping();
            });
        }

        window.setInterval(tick, 1000);
        tick();

        // If the browser restores a protected page from its back/forward
        // cache, revalidate against the server instead of trusting the cache.
        window.addEventListener("pageshow", function (event) {
            if (event.persisted) {
                window.location.reload();
            }
        });
    })();

    // ---------------------------------------------------------------------
    // CAPTCHA refresh helper (shared by all three protected forms)
    // ---------------------------------------------------------------------
    (function setupCaptchaRefresh() {
        var button = document.getElementById("captchaRefresh");
        var image = document.getElementById("captchaImage");

        if (!button || !image) {
            return;
        }

        button.addEventListener("click", function () {
            var base = image.getAttribute("src").split("?")[0];
            image.setAttribute("src", base + "?t=" + Date.now());
        });
    })();
})();
