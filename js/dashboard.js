(function () {
    "use strict";

    var dataNode = document.getElementById("notesData");
    var listNode = document.getElementById("noteList");

    if (!dataNode || !listNode) {
        return;
    }

    var notes = [];

    try {
        notes = JSON.parse(dataNode.getAttribute("data-notes") || "[]");
    } catch (error) {
        notes = [];
    }

    var csrf = document.body.getAttribute("data-csrf") || "";
    var TAGS = ["General", "Daily", "Reflection", "Gratitude"];
    var ICONS = {
        pin: '<svg viewBox="0 0 24 24"><path d="M12 17v5"/><path d="M9 3h6l-1 6 3 4H7l3-4z"/></svg>',
        edit: '<svg viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>',
        del: '<svg viewBox="0 0 24 24"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M6 6l1 14h10l1-14"/></svg>'
    };
    var state = {
        tag: "All",
        query: "",
        sort: "updated",
        editingId: null,
        deletingId: null
    };

    function byId(id) {
        return document.getElementById(id);
    }

    function make(tag, className, text) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        return node;
    }

    function plural(n, word) {
        return n + " " + word + (n === 1 ? "" : "s");
    }

    function wordCount(text) {
        var trimmed = (text || "").trim();
        return trimmed ? trimmed.split(/\s+/).length : 0;
    }

    function formatDate(timestamp) {
        var date = new Date(timestamp * 1000);
        var now = new Date();
        var options = { month: "short", day: "numeric" };

        if (date.getFullYear() !== now.getFullYear()) {
            options.year = "numeric";
        }

        return date.toLocaleDateString(undefined, options);
    }

    function dayKey(date) {
        return date.getFullYear() + "-" + date.getMonth() + "-" + date.getDate();
    }

    var toastTimer = null;

    function toast(message) {
        var node = byId("toast");

        if (!node) {
            return;
        }

        node.textContent = message;
        node.classList.add("show");
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(function () {
            node.classList.remove("show");
        }, 2400);
    }

    async function api(payload) {
        var response = await fetch("dashboard.php", {
            method: "POST",
            cache: "no-store",
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-Token": csrf
            },
            body: JSON.stringify(payload)
        });

        if (response.status === 401) {
            window.location.href = "login.php";
            throw new Error("Please log in again.");
        }

        var data;

        try {
            data = await response.json();
        } catch (error) {
            throw new Error("Something went wrong. Please try again.");
        }

        if (!data.success) {
            throw new Error(data.message || "Something went wrong.");
        }

        return data;
    }

    // ---------------------------------------------------------------------
    // Stats
    // ---------------------------------------------------------------------
    function renderStats() {
        var now = Date.now() / 1000;
        var weekAgo = now - (7 * 86400);
        var week = 0;
        var words = 0;
        var days = {};

        notes.forEach(function (note) {
            if (note.created_ts >= weekAgo) {
                week += 1;
            }

            words += wordCount(note.body);
            days[dayKey(new Date(note.created_ts * 1000))] = true;
        });

        var streak = 0;
        var cursor = new Date();

        if (!days[dayKey(cursor)]) {
            cursor.setDate(cursor.getDate() - 1);
        }

        while (days[dayKey(cursor)]) {
            streak += 1;
            cursor.setDate(cursor.getDate() - 1);
        }

        byId("statTotal").textContent = String(notes.length);
        byId("statWeek").textContent = String(week);
        byId("statWords").textContent = words.toLocaleString();
        byId("statStreak").textContent = String(streak);

        byId("dashboardLede").textContent = notes.length === 0
            ? "Your notebook is open and ready. Start a fresh entry whenever a thought is worth keeping."
            : "Pick up where you left off, or start a fresh entry whenever a thought is worth keeping.";
    }

    // ---------------------------------------------------------------------
    // Sidebar filters
    // ---------------------------------------------------------------------
    function renderFilters() {
        var box = byId("filterList");
        box.textContent = "";

        ["All"].concat(TAGS).forEach(function (name) {
            var count = name === "All"
                ? notes.length
                : notes.filter(function (note) { return note.tag === name; }).length;

            var button = make("button", "filter-button" + (state.tag === name ? " active" : ""));
            button.type = "button";
            button.setAttribute("data-filter", name);

            var left = make("span", "filter-name");
            var dot = make("span", "dot dot-" + (name === "All" ? "all" : name.toLowerCase()));
            left.appendChild(dot);
            left.appendChild(document.createTextNode(name === "All" ? "All entries" : name));

            button.appendChild(left);
            button.appendChild(make("span", "count", String(count)));

            button.addEventListener("click", function () {
                state.tag = name;
                render();
            });

            box.appendChild(button);
        });
    }

    // ---------------------------------------------------------------------
    // Note list
    // ---------------------------------------------------------------------
    function visibleNotes() {
        var query = state.query.trim().toLowerCase();

        var list = notes.filter(function (note) {
            if (state.tag !== "All" && note.tag !== state.tag) {
                return false;
            }

            if (!query) {
                return true;
            }

            return (note.title + " " + note.body).toLowerCase().indexOf(query) !== -1;
        });

        list.sort(function (a, b) {
            if (a.is_pinned !== b.is_pinned) {
                return a.is_pinned ? -1 : 1;
            }
            if (state.sort === "created") {
                return b.created_ts - a.created_ts;
            }
            if (state.sort === "oldest") {
                return a.created_ts - b.created_ts;
            }
            if (state.sort === "title") {
                return (a.title || "Untitled").localeCompare(b.title || "Untitled");
            }
            return b.updated_ts - a.updated_ts;
        });

        return list;
    }

    function iconButton(kind, label, extraClass) {
        var button = make("button", "icon-button " + (extraClass || ""));
        button.type = "button";
        button.setAttribute("aria-label", label);
        button.title = label;
        button.innerHTML = ICONS[kind];
        return button;
    }

    function buildCard(note) {
        var card = make("article", "note-card" + (note.is_pinned ? " pinned" : ""));
        card.setAttribute("data-note-id", String(note.id));

        card.appendChild(make("div", "note-top")).appendChild(
            (function () {
                var tag = make("span", "tag");
                tag.appendChild(make("span", "dot dot-" + String(note.tag).toLowerCase()));
                tag.appendChild(document.createTextNode(note.tag));
                return tag;
            })()
        );

        card.appendChild(make("h3", "note-title", note.title || "Untitled"));

        if (note.body) {
            card.appendChild(make("p", "note-body", note.body));
        }

        var foot = make("div", "note-foot");
        foot.appendChild(make("span", "", formatDate(note.updated_ts) + " · " + plural(wordCount(note.body), "word")));

        var buttons = make("span", "icon-buttons");
        buttons.setAttribute("aria-hidden", "true");

        var pin = iconButton("pin", note.is_pinned ? "Unpin" : "Pin to top", note.is_pinned ? "on" : "");
        pin.addEventListener("click", function (event) {
            event.stopPropagation();
            togglePin(note.id);
        });

        var edit = iconButton("edit", "Edit entry");
        edit.addEventListener("click", function (event) {
            event.stopPropagation();
            openEditor(note.id);
        });

        var del = iconButton("del", "Delete entry", "danger");
        del.addEventListener("click", function (event) {
            event.stopPropagation();
            openDelete(note.id);
        });

        buttons.appendChild(pin);
        buttons.appendChild(edit);
        buttons.appendChild(del);
        foot.appendChild(buttons);
        card.appendChild(foot);

        card.addEventListener("click", function () {
            openEditor(note.id);
        });

        return card;
    }

    function renderList() {
        listNode.textContent = "";

        var list = visibleNotes();
        var searching = state.query.trim() !== "";
        var title = state.tag === "All" ? "All entries" : state.tag;

        if (searching) {
            title += " · " + plural(list.length, "result");
        }

        byId("sectionTitle").textContent = title;

        if (list.length === 0) {
            var empty = make("div", "empty-state");

            if (notes.length === 0) {
                empty.appendChild(make("h3", "", "A blank page, ready when you are"));
                empty.appendChild(make("p", "", "Write your first entry — what happened today, a thought, or something you want to remember."));
                var first = make("button", "button", "+ Write your first entry");
                first.type = "button";
                first.setAttribute("data-new-note", "1");
                first.addEventListener("click", function () { openEditor(null); });
                empty.appendChild(first);
            } else {
                empty.appendChild(make("h3", "", "Nothing found"));
                empty.appendChild(make("p", "", "Try a different search word or pick another journal section."));
            }

            listNode.appendChild(empty);
            return;
        }

        var grid = make("div", "note-grid");

        list.forEach(function (note) {
            grid.appendChild(buildCard(note));
        });

        listNode.appendChild(grid);
    }

    function render() {
        renderStats();
        renderFilters();
        renderList();
    }

    // ---------------------------------------------------------------------
    // Editor
    // ---------------------------------------------------------------------
    function openEditor(id) {
        state.editingId = id;
        byId("editorError").textContent = "";

        var note = id ? notes.filter(function (item) { return item.id === id; })[0] : null;

        byId("editorHeading").textContent = note ? "Edit entry" : "New entry";
        byId("editorTitle").value = note ? note.title : "";
        byId("editorBody").value = note ? note.body : "";
        byId("editorTag").value = note ? note.tag : (state.tag !== "All" ? state.tag : "General");
        byId("editorSave").textContent = note ? "Save changes" : "Save entry";

        updateWordCount();
        byId("editorOverlay").classList.add("open");
        window.setTimeout(function () { byId("editorTitle").focus(); }, 30);
    }

    function closeEditor() {
        byId("editorOverlay").classList.remove("open");
        state.editingId = null;
    }

    function updateWordCount() {
        byId("editorWordCount").textContent = plural(wordCount(byId("editorBody").value), "word");
    }

    async function saveEntry() {
        var button = byId("editorSave");
        var editing = state.editingId;

        button.disabled = true;
        byId("editorError").textContent = "";

        try {
            var data = await api({
                action: editing ? "update" : "create",
                id: editing,
                title: byId("editorTitle").value,
                body: byId("editorBody").value,
                tag: byId("editorTag").value
            });

            if (editing) {
                notes = notes.map(function (note) {
                    return note.id === editing ? data.note : note;
                });
            } else {
                notes.unshift(data.note);
            }

            closeEditor();
            render();
            toast(editing ? "Changes saved" : "Entry saved");
        } catch (error) {
            byId("editorError").textContent = error.message;
        } finally {
            button.disabled = false;
        }
    }

    async function togglePin(id) {
        try {
            var data = await api({ action: "pin", id: id });
            notes = notes.map(function (note) {
                return note.id === id ? data.note : note;
            });
            render();
            toast(data.note.is_pinned ? "Pinned to top" : "Unpinned");
        } catch (error) {
            toast(error.message);
        }
    }

    function openDelete(id) {
        state.deletingId = id;
        byId("deleteOverlay").classList.add("open");
    }

    function closeDelete() {
        byId("deleteOverlay").classList.remove("open");
        state.deletingId = null;
    }

    async function confirmDelete() {
        var id = state.deletingId;
        var button = byId("deleteConfirm");
        button.disabled = true;

        try {
            await api({ action: "delete", id: id });
            notes = notes.filter(function (note) { return note.id !== id; });
            closeDelete();
            render();
            toast("Entry deleted");
        } catch (error) {
            closeDelete();
            toast(error.message);
        } finally {
            button.disabled = false;
        }
    }

    // ---------------------------------------------------------------------
    // Events
    // ---------------------------------------------------------------------
    byId("newNoteButton").addEventListener("click", function () { openEditor(null); });
    byId("editorCancel").addEventListener("click", closeEditor);
    byId("editorSave").addEventListener("click", saveEntry);
    byId("deleteCancel").addEventListener("click", closeDelete);
    byId("deleteConfirm").addEventListener("click", confirmDelete);
    byId("editorBody").addEventListener("input", updateWordCount);

    byId("noteSearch").addEventListener("input", function (event) {
        state.query = event.target.value;
        renderList();
    });

    byId("noteSort").addEventListener("change", function (event) {
        state.sort = event.target.value;
        renderList();
    });

    byId("editorOverlay").addEventListener("mousedown", function (event) {
        if (event.target === this) {
            closeEditor();
        }
    });

    byId("deleteOverlay").addEventListener("mousedown", function (event) {
        if (event.target === this) {
            closeDelete();
        }
    });

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
            closeEditor();
            closeDelete();
        }

        if ((event.ctrlKey || event.metaKey) && event.key === "Enter" &&
            byId("editorOverlay").classList.contains("open")) {
            saveEntry();
        }
    });

    document.addEventListener("click", function (event) {
        var trigger = event.target.closest("[data-new-note]");
        if (trigger) {
            event.preventDefault();
            openEditor(null);
        }
    });

    render();
})();
