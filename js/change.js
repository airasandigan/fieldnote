(function () {
    "use strict";

    var form = document.getElementById("changeForm");

    if (!form) {
        return;
    }

    var password = document.getElementById("newPassword");
    var confirm = document.getElementById("confirmNewPassword");
    var meter = form.querySelector("[data-strength]");
    var label = form.querySelector("[data-strength-label]");
    var minimum = password ? Number(password.minLength) || 11 : 11;

    function render() {
        if (password) {
            window.fieldnoteRenderStrength(password, meter, label, minimum);
        }
    }

    if (password) {
        password.addEventListener("input", render);
        render();
    }

    function setError(input, message) {
        if (!input) {
            return;
        }

        input.classList.add("input-invalid");
        var group = input.closest(".field-group");
        var error = group ? group.querySelector("[data-change-error]") : null;

        if (!error && group) {
            error = document.createElement("p");
            error.className = "field-error";
            error.setAttribute("role", "alert");
            error.setAttribute("data-change-error", "1");
            group.appendChild(error);
        }

        if (error) {
            error.textContent = message;
        }
    }

    if (confirm) {
        confirm.addEventListener("input", function () {
            confirm.classList.remove("input-invalid");
            var group = confirm.closest(".field-group");
            var error = group ? group.querySelector("[data-change-error]") : null;
            if (error) {
                error.remove();
            }
        });
    }

    form.addEventListener("submit", function (event) {
        if (!password || !password.value) {
            event.preventDefault();
            setError(password, "Password is required.");
            return;
        }

        if (password.value.length < minimum) {
            event.preventDefault();
            setError(password, "Password must be at least " + minimum + " characters.");
            return;
        }

        if (!/[^A-Za-z0-9]/.test(password.value)) {
            event.preventDefault();
            setError(password, "Password must include at least one special character.");
            return;
        }

        if (window.fieldnotePasswordStrength(password.value, minimum).level === "weak") {
            event.preventDefault();
            setError(password, "Password is too weak. Use a longer password with uppercase, lowercase, numbers and special characters.");
            return;
        }

        if (confirm && confirm.value !== password.value) {
            event.preventDefault();
            setError(confirm, "Mismatch Password.");
            confirm.focus();
        }
    });
})();
