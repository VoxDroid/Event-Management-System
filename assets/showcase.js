(function () {
      const icons = [
        "home", "calendar", "plus", "list", "shield", "search",
        "user", "login", "logout", "check", "close", "clock",
        "building", "comment", "thumb-up", "thumb-down", "database", "theme"
      ];
      const grid = document.getElementById("icon-grid");
      icons.forEach((name) => {
        const tile = document.createElement("div");
        tile.className = "icon-tile";
        const ic = document.createElement("span"); ic.className = `ems-icon ico-${name}`; ic.setAttribute("aria-hidden", "true"); const lbl = document.createElement("span"); lbl.className = "icon-name"; lbl.textContent = name; tile.append(ic, lbl);
        grid.appendChild(tile);
      });

      let timer = null;
      function setTheme(theme, animate) {
        if (animate) {
          document.documentElement.classList.add("theme-switching");
          clearTimeout(timer);
          timer = setTimeout(() => document.documentElement.classList.remove("theme-switching"), 340);
        }
        document.documentElement.setAttribute("data-theme", theme);
        document.querySelectorAll("[data-theme-pick]").forEach((b) => {
          b.classList.toggle("active", b.getAttribute("data-theme-pick") === theme);
        });
      }
      document.querySelectorAll("[data-theme-pick]").forEach((btn) => {
        btn.addEventListener("click", () => setTheme(btn.getAttribute("data-theme-pick"), true));
      });

      const previewImg = document.getElementById("preview-img");
      document.querySelectorAll("[data-shot]").forEach((btn) => {
        btn.addEventListener("click", () => {
          document.querySelectorAll("[data-shot]").forEach((b) => b.classList.remove("active"));
          btn.classList.add("active");
          previewImg.style.opacity = "0.25";
          setTimeout(() => {
            previewImg.src = btn.getAttribute("data-shot");
            previewImg.style.opacity = "1";
          }, 120);
        });
      });

      const topbar = document.querySelector(".topbar");
      const syncScroll = () => topbar.classList.toggle("is-scrolled", window.scrollY > 8);
      syncScroll();
      window.addEventListener("scroll", syncScroll, { passive: true });
    })();
