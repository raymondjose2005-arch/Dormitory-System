(() => {
  const byId = (id) => document.getElementById(id);

  const toastEl = byId("toast");
  const backdropEl = byId("backdrop");
  const sidebarEl = byId("sidebar");
  const menuToggleEl = byId("menuToggle");
  const config =
    window.DMS_CONFIG && typeof window.DMS_CONFIG === "object"
      ? window.DMS_CONFIG
      : {};

  const showToast = (message) => {
    if (!toastEl) return;
    toastEl.textContent = message;
    toastEl.hidden = false;
    window.clearTimeout(showToast._t);
    showToast._t = window.setTimeout(() => {
      toastEl.hidden = true;
    }, 2600);
  };

  const setYear = () => {
    const el = byId("year");
    if (el) el.textContent = String(new Date().getFullYear());
  };

  const setGreeting = () => {
    const greetingEl = byId("greeting");
    const userNameEl = byId("userName");
    const todayEl = byId("todayPill");
    if (!greetingEl || !userNameEl || !todayEl) return;

    const hour = new Date().getHours();
    const base =
      hour < 12 ? "Good morning" : hour < 18 ? "Good afternoon" : "Good evening";
    greetingEl.textContent = `${base}, ${userNameEl.textContent}`;
    todayEl.textContent = new Date().toLocaleDateString(undefined, {
      weekday: "short",
      year: "numeric",
      month: "short",
      day: "2-digit",
    });
  };

  const setTheme = (theme) => {
    document.documentElement.setAttribute("data-theme", theme);
    try {
      localStorage.setItem("dms-theme", theme);
    } catch {}
  };

  const initTheme = () => {
    let preferred = "dark";
    try {
      preferred =
        localStorage.getItem("dms-theme") ||
        (window.matchMedia &&
        window.matchMedia("(prefers-color-scheme: light)").matches
          ? "light"
          : "dark");
    } catch {
      preferred = "dark";
    }

    setTheme(preferred);

    const toggle = byId("themeToggle");
    if (!toggle) return;

    toggle.addEventListener("click", () => {
      const current = document.documentElement.getAttribute("data-theme") || "dark";
      const next = current === "dark" ? "light" : "dark";
      setTheme(next);
      showToast(`Theme: ${next}`);
    });
  };

  const setMobileMenuOpen = (open) => {
    if (!sidebarEl || !menuToggleEl || !backdropEl) return;
    sidebarEl.classList.toggle("is-open", open);
    backdropEl.hidden = !open;
    menuToggleEl.setAttribute("aria-expanded", open ? "true" : "false");
  };

  const initMobileMenu = () => {
    if (!sidebarEl || !menuToggleEl || !backdropEl) return;

    menuToggleEl.addEventListener("click", () => {
      const open = !sidebarEl.classList.contains("is-open");
      setMobileMenuOpen(open);
    });
    backdropEl.addEventListener("click", () => setMobileMenuOpen(false));
    window.addEventListener("keydown", (e) => {
      if (e.key === "Escape") setMobileMenuOpen(false);
    });
  };

  const initActions = () => {
    byId("addResidentBtn")?.addEventListener("click", () => {
      window.location.href = "resident_form.php";
    });
    byId("assignRoomBtn")?.addEventListener("click", () => {
      window.location.href = "rooms.php";
    });
    byId("recordPaymentBtn")?.addEventListener("click", () => {
      window.location.href = "payment_form.php";
    });
    byId("notificationsBtn")?.addEventListener("click", () => {
      showToast("Notifications: demo only.");
    });
  };

  setYear();
  setGreeting();
  initTheme();
  initMobileMenu();
  initActions();

  if (window.DMS_FLASH && typeof window.DMS_FLASH === "object") {
    const msg = String(window.DMS_FLASH.message || "").trim();
    if (msg) showToast(msg);
  }

  if (config && typeof config.currency === "string" && config.currency.trim()) {
    document.documentElement.setAttribute("data-currency", config.currency.trim());
  }
})();

