// Theme toggle respecting system preference by default (localStorage override).
const meta = document.querySelector('meta[name="color-scheme"]');
const themeBtn = document.getElementById("theme-toggle");
const systemDark = window.matchMedia("(prefers-color-scheme: dark)");

function currentScheme() {
  if (meta.content === "light" || meta.content === "dark") return meta.content;
  return systemDark.matches ? "dark" : "light";
}

function setScheme(next) {
  const sys = systemDark.matches ? "dark" : "light";
  try {
    if (next === sys) {
      localStorage.removeItem("color-scheme");
      meta.content = "dark light";
    } else {
      localStorage.setItem("color-scheme", next);
      meta.content = next;
    }
  } catch (_) {
    meta.content = next;
  }
}

themeBtn?.addEventListener("click", () => {
  setScheme(currentScheme() === "dark" ? "light" : "dark");
});

window.addEventListener("storage", (e) => {
  if (e.key !== "color-scheme") return;
  meta.content = e.newValue === "light" || e.newValue === "dark" ? e.newValue : "dark light";
});

// Accessible interactive screenshot tabs with hidden="until-found" sync.
const tablist = document.querySelector(".tablist");
const tabs = [...document.querySelectorAll(".tab-btn")];
const panels = [...document.querySelectorAll(".tab-panel")];

function selectTab(selected, focus = false) {
  tabs.forEach((tab, idx) => {
    const active = tab === selected;
    tab.setAttribute("aria-selected", String(active));
    tab.toggleAttribute("focusgroupstart", active);
    tab.tabIndex = active ? 0 : -1;
    const panel = panels[idx];
    if (panel) {
      if (active) {
        panel.hidden = false;
        panel.tabIndex = 0;
      } else {
        panel.hidden = "until-found";
        panel.removeAttribute("tabindex");
      }
    }
  });
  selected.scrollIntoView({ block: "nearest", inline: "nearest", container: "nearest" });
  if (focus) selected.focus();
}

tabs.forEach((tab, idx) => {
  tab.tabIndex = idx === 0 ? 0 : -1;
  tab.addEventListener("click", () => selectTab(tab));
  tab.addEventListener("keydown", (e) => {
    if (e.key === "ArrowRight") {
      e.preventDefault();
      selectTab(tabs[(idx + 1) % tabs.length], true);
    } else if (e.key === "ArrowLeft") {
      e.preventDefault();
      selectTab(tabs[(idx - 1 + tabs.length) % tabs.length], true);
    }
  });
  panels[idx]?.addEventListener("beforematch", () => selectTab(tab));
});

// Copy install command helper.
const copyBtn = document.getElementById("copy-cmd");
const cmdText = document.getElementById("cmd-text");
copyBtn?.addEventListener("click", async () => {
  if (!cmdText) return;
  try {
    await navigator.clipboard.writeText(cmdText.textContent.trim());
    const prev = copyBtn.textContent;
    copyBtn.textContent = "Copied";
    setTimeout(() => {
      copyBtn.textContent = prev;
    }, 1500);
  } catch (_) {
    copyBtn.textContent = "Select & Copy";
  }
});
