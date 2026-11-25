(function () {
    "use strict";

    try {
        if (!sessionStorage.getItem("fieldnote-notebook-intro-v4")) {
            document.documentElement.classList.add("notebook-intro");
            sessionStorage.setItem("fieldnote-notebook-intro-v4", "1");
        }
    } catch (error) {
        // Storage can be unavailable in private modes; the cover simply stays hidden.
    }

    document.addEventListener("DOMContentLoaded", function () {
        var cover = document.getElementById("notebookCover");

        if (!cover) {
            return;
        }

        function removeCover() {
            if (cover && cover.parentNode) {
                cover.remove();
            }
            document.documentElement.classList.remove("notebook-intro");
        }

        cover.addEventListener("animationend", function (event) {
            if (event.target === cover) {
                removeCover();
            }
        });

        window.setTimeout(removeCover, 4000);
    });
})();
