(function () {
    const STORAGE_KEY = "ems_theme";
    const THEMES = ["graphite", "paper", "nordic"];
    let switchTimer = null;

    function applyTheme(theme, animate) {
        const chosen = THEMES.includes(theme) ? theme : "graphite";
        if (animate) {
            document.documentElement.classList.add("theme-switching");
            if (switchTimer) clearTimeout(switchTimer);
            switchTimer = setTimeout(() => {
                document.documentElement.classList.remove("theme-switching");
            }, 340);
        }
        document.documentElement.setAttribute("data-theme", chosen);
        try {
            localStorage.setItem(STORAGE_KEY, chosen);
        } catch (_) {}
        document.querySelectorAll("[data-theme-pick]").forEach((btn) => {
            btn.classList.toggle("active", btn.getAttribute("data-theme-pick") === chosen);
        });
    }

    const params = new URLSearchParams(window.location.search);
    const queryTheme = params.get("theme");
    let saved = "graphite";
    try {
        saved = localStorage.getItem(STORAGE_KEY) || "graphite";
    } catch (_) {}
    applyTheme(queryTheme || saved, false);

    document.querySelectorAll("[data-theme-pick]").forEach((btn) => {
        btn.addEventListener("click", () => applyTheme(btn.getAttribute("data-theme-pick"), true));
    });

    // Subtle scroll-elevated frosted glass topbar
    const topbar = document.querySelector(".topbar");
    if (topbar) {
        const syncScroll = () => {
            topbar.classList.toggle("is-scrolled", window.scrollY > 8);
        };
        syncScroll();
        window.addEventListener("scroll", syncScroll, { passive: true });
    }

    // Live facility conflict check on /request
    const conflictForm = document.querySelector("[data-conflict-form]");
    const conflictOut = document.querySelector("[data-conflict-status]");
    if (conflictForm && conflictOut) {
        const facEl = conflictForm.querySelector('[name="facility"]');
        const startEl = conflictForm.querySelector('[name="event_start"]');
        const endEl = conflictForm.querySelector('[name="event_end"]');

        async function checkConflict() {
            if (!facEl.value || !startEl.value || !endEl.value) {
                conflictOut.textContent = "Select a facility and time window to check availability.";
                conflictOut.className = "alert alert-info";
                return;
            }
            try {
                const qs = new URLSearchParams({
                    facility: facEl.value,
                    start: startEl.value,
                    end: endEl.value,
                });
                const res = await fetch("/api/conflict?" + qs.toString());
                const data = await res.json();
                if (!res.ok) {
                    conflictOut.textContent = data.error || "Invalid time window.";
                    conflictOut.className = "alert alert-error";
                } else if (data.conflict) {
                    conflictOut.textContent = "Conflict detected: this facility already has a scheduled event in that window.";
                    conflictOut.className = "alert alert-error";
                } else {
                    conflictOut.textContent = "Facility window is available.";
                    conflictOut.className = "alert alert-success";
                }
            } catch (_) {}
        }

        [facEl, startEl, endEl].forEach((el) => {
            if (el) el.addEventListener("change", checkConflict);
        });
    }
})();
