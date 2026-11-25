(function () {
    "use strict";

    var form = document.getElementById("registerForm");

    if (!form) {
        return;
    }

    function field(name) {
        return form.querySelector('[name="' + name + '"]');
    }

    function value(name) {
        var input = field(name);
        return input ? input.value : "";
    }

    function setError(name, message) {
        var input = field(name);

        if (!input) {
            return;
        }

        var group = input.closest(".field-group") || input.parentElement;
        var error = group ? group.querySelector('[data-client-error="' + name + '"]') : null;

        if (!error) {
            error = document.createElement("p");
            error.className = "field-error client-error";
            error.setAttribute("role", "alert");
            error.setAttribute("data-client-error", name);
            if (group) {
                group.appendChild(error);
            }
        }

        error.textContent = message;
        input.classList.add("input-invalid");
    }

    function clearError(name) {
        var input = field(name);

        if (!input) {
            return;
        }

        var group = input.closest(".field-group") || input.parentElement;
        var error = group ? group.querySelector('[data-client-error="' + name + '"]') : null;

        if (error) {
            error.remove();
        }

        input.classList.remove("input-invalid");
    }

    function clearAllErrors() {
        form.querySelectorAll("[data-client-error]").forEach(function (node) {
            node.remove();
        });
        form.querySelectorAll(".input-invalid").forEach(function (node) {
            node.classList.remove("input-invalid");
        });
    }

    function validAnswer(raw) {
        var v = raw.trim();

        if (!v) {
            return "Security answer is required.";
        }
        if (v.length < 2 || v.length > 50) {
            return "Security answers must be 2 to 50 characters.";
        }
        if (/[^\p{L} ]/u.test(v)) {
            return "Security answers may contain letters and spaces only.";
        }
        if (v.indexOf("  ") !== -1) {
            return "Double space is not allowed in security answers.";
        }

        return "";
    }

    function validPersonName(raw, label) {
        var v = raw.trim();

        if (!v) {
            return label + " is required.";
        }

        var max = Number(field("first_name") ? field("first_name").maxLength : 50) || 50;

        if (v.length < 2) {
            return label + " must be at least 2 characters.";
        }
        if (v.length > max) {
            return label + " must be at most " + max + " characters.";
        }
        if (/\d/.test(v)) {
            return "Numbers are not allowed in " + label + ".";
        }
        if (/[^\p{L} ]/u.test(v)) {
            return "Special characters are not allowed in " + label + ".";
        }
        if (v.indexOf("  ") !== -1) {
            return "Double space is not allowed.";
        }
        if (/(\p{L})\1{2}/iu.test(v)) {
            return "Three consecutive identical letters are not allowed.";
        }
        if (/\p{Lu}/u.test(v) && v === v.toUpperCase()) {
            return "Do not use all capital letters.";
        }

        var words = v.split(" ");

        for (var i = 0; i < words.length; i += 1) {
            var first = words[i].charAt(0);
            var rest = words[i].slice(1);

            if (first !== first.toUpperCase() || rest !== rest.toLowerCase()) {
                return "First letter of your name must be capital.";
            }
        }

        return "";
    }

    // ---------------------------------------------------------------------
    // Birthdate and automatic age
    // ---------------------------------------------------------------------
    var birthdate = field("birthdate");
    var age = document.getElementById("age");

    function updateAge() {
        if (!birthdate || !age) {
            return;
        }

        if (!birthdate.value) {
            age.value = "";
            return;
        }

        var dob = new Date(birthdate.value + "T00:00:00");

        if (isNaN(dob.getTime())) {
            age.value = "";
            return;
        }

        var today = new Date();
        var years = today.getFullYear() - dob.getFullYear();
        var monthDiff = today.getMonth() - dob.getMonth();

        if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < dob.getDate())) {
            years -= 1;
        }

        age.value = years >= 0 ? String(years) : "0";
    }

    if (birthdate) {
        birthdate.addEventListener("change", updateAge);
        birthdate.addEventListener("input", updateAge);
        updateAge();
    }

    // ---------------------------------------------------------------------
    // Password strength
    // ---------------------------------------------------------------------
    var password = field("password");
    var confirmPassword = field("confirm_password");
    var meter = form.querySelector("[data-strength]");
    var meterLabel = form.querySelector("[data-strength-label]");
    var minimum = password ? Number(password.minLength) || 8 : 8;

    function updatePasswordMeter() {
        if (password) {
            window.fieldnoteRenderStrength(password, meter, meterLabel, minimum);
        }
    }

    if (password) {
        password.addEventListener("input", function () {
            updatePasswordMeter();
            clearError("password");

            if (confirmPassword && confirmPassword.value && confirmPassword.value !== password.value) {
                setError("confirm_password", "Passwords do not match.");
            } else if (confirmPassword && confirmPassword.value) {
                clearError("confirm_password");
            }
        });
        updatePasswordMeter();
    }

    if (confirmPassword) {
        confirmPassword.addEventListener("input", function () {
            if (confirmPassword.value && password && confirmPassword.value !== password.value) {
                setError("confirm_password", "Passwords do not match.");
            } else {
                clearError("confirm_password");
            }
        });
    }

    // ---------------------------------------------------------------------
    // Live username availability
    // ---------------------------------------------------------------------
    var username = field("username");
    var usernameStatus = document.getElementById("usernameStatus");
    var usernameAvailable = null;
    var usernameTimer = null;

    function checkUsername() {
        if (!username || !usernameStatus) {
            return;
        }

        var typed = username.value.trim();
        usernameAvailable = null;

        if (!typed) {
            usernameStatus.textContent = "";
            usernameStatus.className = "field-hint";
            return;
        }

        window.clearTimeout(usernameTimer);
        usernameTimer = window.setTimeout(function () {
            fetch("check_username.php?username=" + encodeURIComponent(typed), { cache: "no-store" })
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    if (!username || username.value.trim() !== typed) {
                        return;
                    }

                    usernameAvailable = Boolean(data.available);
                    usernameStatus.textContent = data.message || "";
                    usernameStatus.className = "field-hint " + (usernameAvailable ? "field-ok" : "field-error");

                    if (usernameAvailable) {
                        clearError("username");
                    }
                })
                .catch(function () {
                    usernameStatus.textContent = "";
                    usernameStatus.className = "field-hint";
                });
        }, 350);
    }

    if (username) {
        username.addEventListener("input", function () {
            clearError("username");
            checkUsername();
        });
        username.addEventListener("blur", checkUsername);
        if (username.value.trim() !== "") {
            checkUsername();
        }
    }

    [["first_name", "First Name"], ["last_name", "Last Name"]].forEach(function (entry) {
        var input = field(entry[0]);

        if (input) {
            input.addEventListener("blur", function () {
                var message = validPersonName(input.value, entry[1]);
                if (message) {
                    setError(entry[0], message);
                } else {
                    clearError(entry[0]);
                }
            });
            input.addEventListener("input", function () { clearError(entry[0]); });
        }
    });

    if (birthdate) {
        birthdate.addEventListener("blur", function () {
            if (!birthdate.value) {
                setError("birthdate", "Birthdate is required.");
            } else {
                clearError("birthdate");
            }
        });
    }

    var email = field("email");
    if (email) {
        email.addEventListener("blur", function () {
            var v = email.value.trim();
            var message = "";

            if (!v) {
                message = "Email is required.";
            } else if (v.length > 100 || /\s/.test(v) || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) {
                message = "Please enter a valid email address.";
            }

            if (message) {
                setError("email", message);
            } else {
                clearError("email");
            }
        });
        email.addEventListener("input", function () { clearError("email"); });
    }

    // ---------------------------------------------------------------------
    // Field validators, shared by the step buttons and the final submit
    // ---------------------------------------------------------------------
    function checkPersonal(fail) {
        clearError("first_name");
        clearError("last_name");
        clearError("birthdate");

        var firstNameError = validPersonName(value("first_name"), "First Name");
        if (firstNameError) {
            fail("first_name", firstNameError);
        }

        var lastNameError = validPersonName(value("last_name"), "Last Name");
        if (lastNameError) {
            fail("last_name", lastNameError);
        }

        var birthValue = value("birthdate").trim();
        if (!birthValue) {
            fail("birthdate", "Birthdate is required.");
        } else {
            var dob = new Date(birthValue + "T00:00:00");
            var today = new Date();
            var years = today.getFullYear() - dob.getFullYear();
            var monthDiff = today.getMonth() - dob.getMonth();
            if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < dob.getDate())) {
                years -= 1;
            }

            if (isNaN(dob.getTime())) {
                fail("birthdate", "Please enter a valid birthdate.");
            } else if (dob > today) {
                fail("birthdate", "Birthdate cannot be in the future.");
            } else if (years < 18) {
                fail("birthdate", "You must be at least 18 years old to register.");
            }
        }
    }

    function checkAccount(fail) {
        clearError("email");
        clearError("username");
        clearError("password");
        clearError("confirm_password");

        var emailValue = value("email").trim();
        if (!emailValue) {
            fail("email", "Email is required.");
        } else if (emailValue.length > 100 || /\s/.test(emailValue) || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailValue)) {
            fail("email", "Please enter a valid email address.");
        }

        var usernameValue = value("username").trim();
        var minUser = Number(field("username") ? field("username").minLength : 6) || 6;
        var maxUser = Number(field("username") ? field("username").maxLength : 20) || 20;

        if (!usernameValue) {
            fail("username", "Username is required.");
        } else if (!/^[A-Za-z]/.test(usernameValue)) {
            fail("username", "Username must start with a letter.");
        } else if (!/^[A-Za-z][A-Za-z0-9]*$/.test(usernameValue)) {
            fail("username", "Username may contain letters and digits only.");
        } else if (usernameValue.length < minUser) {
            fail("username", "Username must be at least " + minUser + " characters.");
        } else if (usernameValue.length > maxUser) {
            fail("username", "Username must be at most " + maxUser + " characters.");
        } else if (usernameAvailable === false) {
            fail("username", "This username is already taken.");
        }

        if (!password || !password.value) {
            fail("password", "Password is required.");
        } else if (password.value.length < minimum) {
            fail("password", "Password must be at least " + minimum + " characters.");
        } else if (password.value.length > 64) {
            fail("password", "Password must be at most 64 characters.");
        } else if (!/[^A-Za-z0-9]/.test(password.value)) {
            fail("password", "Password must include at least one special character.");
        } else if (window.fieldnotePasswordStrength(password.value, minimum).level === "weak") {
            fail("password", "Password is too weak. Use a longer password with uppercase, lowercase, numbers and special characters.");
        }

        if (!confirmPassword || confirmPassword.value !== (password ? password.value : "")) {
            fail("confirm_password", "Passwords do not match.");
        }
    }

    function checkSecurity(fail) {
        ["question_A", "question_B", "question_C", "answer_A", "answer_B", "answer_C"].forEach(clearError);

        var questionA = value("question_A");
        var questionB = value("question_B");
        var questionC = value("question_C");

        if (!questionA) {
            fail("question_A", "Please choose a security question.");
        }
        if (!questionB) {
            fail("question_B", "Please choose a security question.");
        }
        if (!questionC) {
            fail("question_C", "Please choose a security question.");
        }
        if (questionA && questionB && questionA === questionB) {
            fail("question_B", "Choose three different security questions.");
        }
        if (questionA && questionC && questionA === questionC) {
            fail("question_C", "Choose three different security questions.");
        }
        if (questionB && questionC && questionB === questionC) {
            fail("question_C", "Choose three different security questions.");
        }

        ["A", "B", "C"].forEach(function (slot) {
            var message = validAnswer(value("answer_" + slot));
            if (message) {
                fail("answer_" + slot, message);
            }
        });
    }

    function checkFinal(fail) {
        clearError("privacy_consent");
        clearError("captcha");

        var consent = field("privacy_consent");
        if (!consent || !consent.checked) {
            fail("privacy_consent", "You must agree to the Privacy Notice to register.");
        }

        if (value("captcha").trim().length !== 6) {
            fail("captcha", "Enter the 6 characters shown in the CAPTCHA image.");
        }
    }

    // ---------------------------------------------------------------------
    // Submit validation
    // ---------------------------------------------------------------------
    form.addEventListener("submit", function (event) {
        clearAllErrors();

        var ok = true;

        function fail(name, message) {
            setError(name, message);
            ok = false;
        }

        checkPersonal(fail);
        checkAccount(fail);
        checkSecurity(fail);
        checkFinal(fail);

        if (!ok) {
            event.preventDefault();
            var firstInvalid = form.querySelector(".input-invalid");
            if (firstInvalid) {
                if (wizardForm) {
                    showStep(stepForField(firstInvalid.name), false);
                }
                firstInvalid.focus();
            }
        }
    });

    // ---------------------------------------------------------------------
    // Wizard navigation: Personal -> Account -> Security -> Finish
    // ---------------------------------------------------------------------
    var wizardForm = form.hasAttribute("data-register-wizard");
    var wizardSteps = Array.prototype.slice.call(form.querySelectorAll(".reg-step[data-step]"));
    var wizardIndicators = Array.prototype.slice.call(form.querySelectorAll("[data-step-label]"));
    var currentStep = 1;

    var stepFields = {
        1: ["first_name", "last_name", "birthdate"],
        2: ["email", "username", "password", "confirm_password"],
        3: ["question_A", "question_B", "question_C", "answer_A", "answer_B", "answer_C"],
        4: ["captcha", "privacy_consent"]
    };

    function stepForField(name) {
        if (name) {
            for (var step in stepFields) {
                if (stepFields[step].indexOf(name) !== -1) {
                    return Number(step);
                }
            }
        }
        return 1;
    }

    function showStep(number, moveFocus) {
        if (!wizardSteps.length) {
            return;
        }

        currentStep = Math.max(1, Math.min(wizardSteps.length, number));

        wizardSteps.forEach(function (step, index) {
            var active = index + 1 === currentStep;
            step.classList.toggle("is-active", active);
            step.hidden = !active;

            var back = step.querySelector("[data-step-back]");
            if (back) {
                back.hidden = currentStep === 1;
            }
        });

        wizardIndicators.forEach(function (item, index) {
            var stepNumber = index + 1;
            item.classList.toggle("active", stepNumber === currentStep);
            item.classList.toggle("done", stepNumber < currentStep);

            if (stepNumber === currentStep) {
                item.setAttribute("aria-current", "step");
            } else {
                item.removeAttribute("aria-current");
            }
        });

        form.setAttribute("data-current-step", String(currentStep));

        if (moveFocus) {
            var heading = wizardSteps[currentStep - 1].querySelector("h2");
            if (heading) {
                heading.focus();
            }
        }
    }

    function validateStep(number, fail) {
        if (number === 1) {
            checkPersonal(fail);
        } else if (number === 2) {
            checkAccount(fail);
        } else if (number === 3) {
            checkSecurity(fail);
        } else {
            checkFinal(fail);
        }
    }

    if (wizardForm && wizardSteps.length > 1) {
        form.classList.add("reg-wizard-active");

        wizardSteps.forEach(function (step) {
            var number = Number(step.getAttribute("data-step"));
            var next = step.querySelector("[data-step-next]");
            var back = step.querySelector("[data-step-back]");

            if (next) {
                next.addEventListener("click", function () {
                    var ok = true;

                    validateStep(number, function (name, message) {
                        setError(name, message);
                        ok = false;
                    });

                    if (!ok) {
                        var invalid = step.querySelector(".input-invalid");
                        if (invalid) {
                            invalid.focus();
                        }
                        return;
                    }

                    showStep(number + 1, true);
                });
            }

            if (back) {
                back.addEventListener("click", function () {
                    showStep(currentStep - 1, true);
                });
            }
        });

        form.addEventListener("keydown", function (event) {
            if (event.key !== "Enter" || event.target.closest("button")) {
                return;
            }
            if (currentStep >= wizardSteps.length) {
                return;
            }

            event.preventDefault();
            var next = wizardSteps[currentStep - 1].querySelector("[data-step-next]");
            if (next) {
                next.click();
            }
        });

        showStep(Number(form.getAttribute("data-initial-step") || 1), false);
    }
})();
