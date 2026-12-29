<div align="center">

# Pulse Route

**WordPress Redirects & 404 Monitor — powered by Blood + Pora.UI**

[![Release](https://img.shields.io/github/v/release/x0pa/pulse-route?style=flat-square&color=e11d48)](https://github.com/x0pa/pulse-route/releases/latest)
[![CI](https://img.shields.io/github/actions/workflow/status/x0pa/pulse-route/ci.yml?style=flat-square&label=CI)](https://github.com/x0pa/pulse-route/actions/workflows/ci.yml)
[![Pages](https://img.shields.io/github/actions/workflow/status/x0pa/pulse-route/pages.yml?style=flat-square&label=Website)](https://x0pa.github.io/pulse-route/)
[![License](https://img.shields.io/badge/license-GPL--2.0--or--later-blue?style=flat-square)](LICENSE)
[![WordPress](https://img.shields.io/badge/WordPress-6.2%2B-21759b?style=flat-square&logo=wordpress&logoColor=white)](https://wordpress.org)
[![PHP](https://img.shields.io/badge/PHP-8.0%2B-777bb4?style=flat-square&logo=php&logoColor=white)](https://www.php.net)
[![Blood](https://img.shields.io/badge/Blood-0.0.25-e11d48?style=flat-square)](https://github.com/anomalyco/blood)
[![Pora.UI](https://img.shields.io/badge/UI-Pora.UI-f43f5e?style=flat-square)](https://porabuild.com/poraui/llms.txt)

[Live Website](https://x0pa.github.io/pulse-route/) · [Download Latest Release](https://github.com/x0pa/pulse-route/releases/latest) · [Report a Bug](https://github.com/x0pa/pulse-route/issues)

<br>

<img src="website/assets/banner.png" alt="Pulse Route — WordPress Redirects & 404 Monitor powered by Blood + Pora.UI" width="900">

</div>

---

## Features

- **Redirect Management (`301` / `302` / `307` / `410`):** Exact paths and prefix wildcards (`/blog/*` → `/articles/$1`), hit tracking, pause/resume, search, and sorting.
- **Auto-Detect Deleted Posts, Pages, Categories & Tags:** Hooks into `wp_trash_post`, `before_delete_post`, and `pre_delete_term` (`category` & `post_tag`) to queue suggested redirect targets automatically for one-click **Approve 301**, **Edit**, or **Dismiss**.
- **Automatic Slug-Change 301s:** Watches `post_updated` on published content and creates permanent redirects when a permalink slug changes.
- **404 Monitor & Broken Image Flagging:** Logs missing paths (referrer, agent, hit count, last seen) and separates missing media files (`.png`, `.jpg`, `.webp`, `.ico`, etc.) from missing pages.
- **Live URL Tester & Loop Guard:** Tests trailing-slash normalization, case-insensitive matching, query-string forwarding, multi-hop chains, and redirect loops before deploying.
- **Server Rule Export:** Generates clean multi-line Apache `.htaccess`, Nginx, and CSV exports.
- **Blood Image Processing:** Renders and analyzes a 96x24 RGB8 coverage health banner (`avg_luminance`, `healthy_ratio`, PPM encoding).

## Screenshots

| Overview | Redirects |
|---|---|
| ![Overview](website/assets/overview.png) | ![Redirects](website/assets/redirects.png) |

| 404 Monitor & Deletion Queue | Live Tester & Export |
|---|---|
| ![404 Monitor](website/assets/logs.png) | ![Tester & Export](website/assets/tester.png) |

| Settings |
|---|
| ![Settings](website/assets/settings.png) |

## Architecture Split

| Responsibility | Language | Location |
|---|---|---|
| Plugin registration, WordPress hooks (`plugins_loaded`, `admin_menu`, `rest_api_init`, `template_redirect`, `wp_trash_post`, `before_delete_post`, `pre_delete_term`, `post_updated`) | **PHP** | [`wp-plugin/wp-redirects-monitor.php`](wp-plugin/wp-redirects-monitor.php) |
| Database access (`$wpdb` tables: `wpr_redirects`, `wpr_404_logs`, `wpr_suggestions`) | **PHP** | [`wp-plugin/includes/class-wpr-db.php`](wp-plugin/includes/class-wpr-db.php) |
| Authentication (`manage_options` capability + `X-WP-Nonce`) & REST API routes | **PHP** | [`wp-plugin/includes/class-wpr-rest.php`](wp-plugin/includes/class-wpr-rest.php) |
| Admin dashboard, Pora.UI components, animated charts, client-side logic | **Blood + Pora.UI** | [`main.blood`](main.blood) |
| Data processing (matching, wildcard `$1`, loop detection, stats, exports) | **Blood** | [`redirect_engine.blood`](redirect_engine.blood) |
| Image processing (RGB8 health banner rendering, luminance/ratio analysis, PPM) | **Blood** | [`media_badge.blood`](media_badge.blood) |
| Browser integration shim (REST API bridge, clipboard, file download) | **JavaScript** | [`wp-plugin/assets/wp-redirects-bridge.js`](wp-plugin/assets/wp-redirects-bridge.js) |

## REST API (`wp-redirects/v1`)

All routes require an authenticated administrator (`manage_options`) and a valid `X-WP-Nonce` header:

- `GET /state` — Returns `rules`, `logs`, `suggestions`, and `settings`
- `POST /rules` — Create or update a redirect rule
- `DELETE /rules/{id}` — Delete a redirect rule
- `DELETE /logs` — Clear the 404 log table
- `PUT /settings` — Update matching, logging, and deletion-detection settings
- `POST /suggestions/{id}/approve` — Convert a queued deletion/rename suggestion into a redirect rule
- `DELETE /suggestions/{id}` — Dismiss a queued suggestion

## Quick Start

### Install the WordPress Plugin
1. Download `pulse-route-plugin-v1.0.0.zip` from the [latest release](https://github.com/x0pa/pulse-route/releases/latest).
2. In WordPress Admin, go to **Plugins → Add New → Upload Plugin**, upload the zip, and activate **Pulse Route**.
3. Open **Tools → Redirects & 404**.

### Run the Blood + Pora.UI Dashboard Locally
Requires [Blood `0.0.25`](https://github.com/anomalyco/blood) (pinned in [`package.blood`](package.blood)):

```bash
blood pkg lock
blood check
blood test --guard
blood build wp_redirects.main -o wp-redirects-app
./wp-redirects-app
```

Capture any section screenshot with `poraui.capture`:

```bash
./wp-redirects-app --scene overview  --theme dark --accent default --snap overview.png
./wp-redirects-app --scene redirects --theme dark --accent default --snap redirects.png
./wp-redirects-app --scene logs      --theme dark --accent default --snap logs.png
./wp-redirects-app --scene tester    --theme dark --accent default --snap tester.png
./wp-redirects-app --scene settings  --theme dark --accent default --snap settings.png
```

## License

Licensed under [GPL-2.0-or-later](LICENSE).
