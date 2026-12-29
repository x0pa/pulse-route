/**
 * Browser integration layer for WP Redirects & 404 Monitor.
 * Bridges the WordPress REST API (authenticated via X-WP-Nonce), clipboard,
 * and file download APIs to the Blood + Pora.UI dashboard.
 */
(function () {
  "use strict";

  const cfg = window.WPR_CONFIG || {
    restUrl: "/wp-json/wp-redirects/v1/",
    nonce: "",
    siteUrl: window.location.origin + "/",
    canManage: false,
  };

  async function api(path, options = {}) {
    const res = await fetch(cfg.restUrl + path, {
      ...options,
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        "X-WP-Nonce": cfg.nonce,
        ...(options.headers || {}),
      },
    });
    if (!res.ok) {
      const body = await res.json().catch(() => ({}));
      throw new Error(body.message || `HTTP ${res.status}`);
    }
    return res.json();
  }

  function downloadFile(filename, content, mimeType = "text/plain;charset=utf-8") {
    const blob = new Blob([content], { type: mimeType });
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  async function copyText(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      await navigator.clipboard.writeText(text);
      return true;
    }
    const ta = document.createElement("textarea");
    ta.value = text;
    ta.style.position = "fixed";
    ta.style.opacity = "0";
    document.body.appendChild(ta);
    ta.select();
    const ok = document.execCommand("copy");
    ta.remove();
    return ok;
  }

  window.WPRBridge = {
    config: cfg,
    getState: () => api("state"),
    saveRule: (rule) => api("rules", { method: "POST", body: JSON.stringify(rule) }),
    deleteRule: (id) => api(`rules/${encodeURIComponent(id)}`, { method: "DELETE" }),
    clearLogs: () => api("logs", { method: "DELETE" }),
    saveSettings: (settings) => api("settings", { method: "PUT", body: JSON.stringify(settings) }),
    approveSuggestion: (id, targetUrl, statusCode = 301) =>
      api(`suggestions/${encodeURIComponent(id)}/approve`, {
        method: "POST",
        body: JSON.stringify({ target_url: targetUrl, status_code: statusCode }),
      }),
    dismissSuggestion: (id) =>
      api(`suggestions/${encodeURIComponent(id)}`, { method: "DELETE" }),
    downloadFile,
    copyText,
  };
})();
