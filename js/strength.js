(function () {
    "use strict";

    /**
     * Mirrors security.php password_strength().
     *
     * weak   = below the minimum length, no special character, or no useful variety
     * medium = at least one special character + 3 categories, or 16+ chars + 2 categories
     * strong = at least one special character + 14+ chars + all four categories
     */
    window.fieldnotePasswordStrength = function (password, minimum) {
        var length = password.length;
        var categories = 0;
        var hasSpecial = /[^A-Za-z0-9]/.test(password);

        if (/[a-z]/.test(password)) {
            categories += 1;
        }
        if (/[A-Z]/.test(password)) {
            categories += 1;
        }
        if (/[0-9]/.test(password)) {
            categories += 1;
        }
        if (hasSpecial) {
            categories += 1;
        }

        var level = "weak";
        var score = 1;

        if (hasSpecial && length >= 14 && categories === 4) {
            level = "strong";
            score = 3;
        } else if (hasSpecial && ((length >= minimum && categories >= 3) || (length >= 16 && categories >= 2))) {
            level = "medium";
            score = 2;
        }

        return {
            level: level,
            score: score,
            categories: categories,
            length: length,
            has_special: hasSpecial
        };
    };

    window.fieldnoteRenderStrength = function (input, meter, label, minimum) {
        if (!input || !meter) {
            return { level: "weak", score: 1 };
        }

        var result = window.fieldnotePasswordStrength(input.value, minimum);
        var bars = meter.querySelectorAll(".strength-bars span");

        meter.setAttribute("data-level", input.value ? result.level : "");

        bars.forEach(function (bar, index) {
            if (index < result.score && input.value) {
                bar.classList.add("active");
            } else {
                bar.classList.remove("active");
            }
        });

        if (label) {
            if (!input.value) {
                label.textContent = "Use at least " + minimum + " characters with uppercase, lowercase, a number and a special character.";
            } else if (!result.has_special) {
                label.textContent = "Weak — include at least one special character, such as ! @ # $ %.";
            } else if (result.level === "weak") {
                label.textContent = "Weak — use at least " + minimum + " characters with uppercase, lowercase, a number and a special character.";
            } else if (result.level === "medium") {
                label.textContent = "Medium — acceptable. Stronger passwords mix all four character types.";
            } else {
                label.textContent = "Strong.";
            }
        }

        return result;
    };
})();
