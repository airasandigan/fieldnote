(function () {
    "use strict";

    var otp = document.getElementById("otp");

    if (otp) {
        otp.addEventListener("input", function () {
            otp.value = otp.value.replace(/\D/g, "").slice(0, 6);
        });
    }
})();
