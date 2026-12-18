(function () {
    const STORAGE_KEY = "ems_theme";
    const THEMES = ["graphite", "paper", "nordic"];
    const reduceMotion = () => window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    let switchTimer = null;

    function applyTheme(theme, animate, persist) {
        const chosen = THEMES.includes(theme) ? theme : "graphite";
        if (animate && !reduceMotion()) {
            document.documentElement.classList.add("theme-switching");
            if (switchTimer) clearTimeout(switchTimer);
            switchTimer = setTimeout(() => {
                document.documentElement.classList.remove("theme-switching");
            }, 300);
        }
        document.documentElement.setAttribute("data-theme", chosen);
        if (persist) {
            try {
                localStorage.setItem(STORAGE_KEY, chosen);
            } catch (_) {}
        }
        document.querySelectorAll("[data-theme-pick]").forEach((btn) => {
            const isActive = btn.getAttribute("data-theme-pick") === chosen;
            btn.classList.toggle("active", isActive);
            btn.setAttribute("aria-pressed", String(isActive));
        });
    }

    const params = new URLSearchParams(window.location.search);
    const queryTheme = params.get("theme");
    let saved = "graphite";
    try {
        saved = localStorage.getItem(STORAGE_KEY) || "graphite";
    } catch (_) {}
    applyTheme(queryTheme || saved, false, false);

    document.querySelectorAll("[data-theme-pick]").forEach((btn) => {
        btn.addEventListener("click", () => applyTheme(btn.getAttribute("data-theme-pick"), true, true));
    });

    // Subtle scroll-elevated frosted glass topbar (guarded state change)
    const topbar = document.querySelector(".topbar");
    if (topbar) {
        let scrolled = false;
        const syncScroll = () => {
            const next = window.scrollY > 8;
            if (next !== scrolled) {
                scrolled = next;
                topbar.classList.toggle("is-scrolled", scrolled);
            }
        };
        syncScroll();
        window.addEventListener("scroll", syncScroll, { passive: true });
    }

    // Live facility conflict check on /request with AbortController & error reporting
    const conflictForm = document.querySelector("[data-conflict-form]");
    const conflictOut = document.querySelector("[data-conflict-status]");
    if (conflictForm && conflictOut) {
        const facEl = conflictForm.querySelector('[name="facility"]');
        const startEl = conflictForm.querySelector('[name="event_start"]');
        const endEl = conflictForm.querySelector('[name="event_end"]');
        if (facEl && startEl && endEl) {
            let controller = null;

            async function checkConflict() {
                if (controller) controller.abort();
                if (!facEl.value || !startEl.value || !endEl.value) {
                    conflictOut.textContent = "Select a facility and time window to check availability.";
                    conflictOut.className = "alert alert-info";
                    return;
                }
                controller = new AbortController();
                try {
                    const qs = new URLSearchParams({
                        facility: facEl.value,
                        start: startEl.value,
                        end: endEl.value,
                    });
                    const res = await fetch("/api/conflict?" + qs.toString(), { signal: controller.signal });
                    const ct = res.headers.get("content-type") || "";
                    if (!ct.includes("application/json")) {
                        throw new Error("Unexpected response format");
                    }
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
                } catch (err) {
                    if (err && err.name === "AbortError") return;
                    conflictOut.textContent = "Unable to check facility availability right now. Try again.";
                    conflictOut.className = "alert alert-error";
                }
            }

            [facEl, startEl, endEl].forEach((el) => el.addEventListener("change", checkConflict));
        }
    }
})();
