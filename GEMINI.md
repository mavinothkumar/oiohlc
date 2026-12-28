# Project Rules & Instructions for OIOHLC

## 1. Asset Compilation (Mandatory)
- **Always run `npm run build` after editing any Blade template** (`resources/views/**/*.blade.php`), CSS, JavaScript, or Tailwind configuration.
- Never leave compilation to the user—execute `npm run build` directly and ensure Vite outputs updated production bundles (`public/build/`).

## 2. Centralized Alert & Event Persistence (Mandatory)
- **Never show an ephemeral alert/toast or signal popup without persisting it to the database.**
- Always record alerts, popups, and investigation/backtestable events into the centralized `unified_alert_logs` table:
  - Backend (PHP): use `\App\Models\UnifiedAlertLog::record([...])` with a deterministic `alert_key` to prevent duplicates.
  - Frontend (JS): call `window.UnifiedAlertLog?.record({...})` (backed by `POST /api/alerts/logs`) whenever a toast/alert fires.
- Do not rely solely on `localStorage`, sessionStorage, or in-memory JS arrays for alert history or research data that must survive page reloads or cache clears.
