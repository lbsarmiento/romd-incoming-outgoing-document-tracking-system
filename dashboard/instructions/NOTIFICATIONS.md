# Notification System

End-to-end reference for ROMD-DMS notifications. Covers the architecture,
data model, all entry points, the on-screen UX, the operational tooling,
and how to extend the system safely.

The system was rebuilt in seven incremental phases (see _Change log_ at the
bottom). Everything below describes the **current** state.

---

## 1. Architecture at a glance

```
+----------------------+     1) Notifications::send()     +-----------------+
| save_routeslips.php  | --------------------------------> |                 |
| update_routeslip.php |                                   |  notifications  |
| daily_notifications  |                                   |     table       |
| notification_admin   |                                   +--------+--------+
+----------------------+                                            |
                                                                    | 2) read
                                                                    v
                            +---------------------+    SSE  +----------------------+
                            | api/notifications_  | <-----  | header.php (browser) |
                            | stream.php          |         |   - badge            |
                            +---------------------+         |   - panel            |
                                                            |   - sound / desktop  |
                            +---------------------+   poll  |   - snooze           |
                            | api/notifications.  | <-----  |   - preferences      |
                            | php (REST)          |         +----------------------+
                            +---------------------+                  ^
                                                                     |
                            +---------------------+                  | broadcast
                            | tools/notification_ |                  v
                            | digest.php (cron)   | --> mail()    BroadcastChannel
                            +---------------------+               (multi-tab sync)
```

Three creation paths, two delivery paths, one persistence layer.

---

## 2. Data model

### `notifications`

| Column           | Type            | Notes                                              |
|------------------|-----------------|----------------------------------------------------|
| `id`             | INT PK          |                                                    |
| `assigned_focal` | VARCHAR         | `users.fullname` (canonical key — not user_id).    |
| `routeslip_id`   | VARCHAR         | Optional `r_no` for context.                       |
| `message`        | TEXT            | Plain text. HTML is stripped by `Notifications::send`. |
| `type`           | VARCHAR(50)     | One of `Notifications::TYPES`. Migrated from ENUM. |
| `status`         | VARCHAR         | `'unread'` or `'read'`.                            |
| `created_at`     | DATETIME        |                                                    |

A composite index `idx_notif_focal_status_created (assigned_focal, status, created_at DESC)`
is created lazily by `NotificationMaintenance::ensureIndex()`. It serves the
hot path (load latest unread for a user).

### `notification_preferences`

| Column        | Type      | Notes                                                       |
|---------------|-----------|-------------------------------------------------------------|
| `user_id`     | INT       | FK to `users.id`.                                           |
| `preferences` | JSON/TEXT | See _Preferences shape_ below.                              |
| `created_at`  | DATETIME  |                                                             |
| `updated_at`  | DATETIME  | Updated on every `savePreferences()` call.                  |

#### Preferences shape

```jsonc
{
  "types": {
    "mention": { "inapp": true, "sound": true, "desktop": true, "email": false },
    "routeslip_assignment": { ... },
    // ... one entry per type in NotificationMaintenance::TYPES
  },
  "digest":  { "last_sent": "2026-04-27T08:00:00+08:00", "last_count": 12 },
  "updated": "2026-04-27T08:01:11+08:00"
}
```

The four channels are `inapp`, `sound`, `desktop`, `email`. The first three
default to `true`; `email` is opt-in (default `false`).

### `routeslip_history`

The aging notifier (`daily_notifications.php`) joins this to compute
`days_elapsed` per routeslip. Not modified by the notification system.

---

## 3. Notification types

Single source of truth: `NotificationMaintenance::TYPES`.

| Type                    | Emitted from                       | Triggered by                          |
|-------------------------|------------------------------------|---------------------------------------|
| `mention`               | `update_routeslip.php`             | `@[Full Name]` in remarks             |
| `routeslip_assignment`  | `save_routeslips.php`, `update_routeslip.php` | New focal added                |
| `routeslip_update`      | `update_routeslip.php`             | Any field change set                  |
| `routeslip_completed`   | (legacy / future)                  | Routeslip marked completed            |
| `routeslip_endorsed`    | (legacy / future)                  | Routeslip endorsed                    |
| `routeslip_warning`     | `daily_notifications.php`          | Day 2 of no resolution                |
| `routeslip_due`         | `daily_notifications.php`          | Day 3 (due today)                     |
| `routeslip_overdue`     | `daily_notifications.php`          | Day 4+                                |
| `system`                | `notification_admin.php`           | Manual SuperAdmin broadcast           |

---

## 4. Server-side API

### `Notifications::send($focals, $type, $message, $routeslip = null, $sender = null): int`

The **only** sanctioned way to create a notification. Returns the number of
rows actually inserted.

- `$focals` may be a single fullname, a comma-separated list, or an array.
- `$type` MUST be a member of `NotificationMaintenance::TYPES`.
- `$message` is `strip_tags`'d before storage.
- `$sender` (defaults to the current `$_SESSION['fullname']`) is excluded
  from the recipient list — no one should be notified about their own action.
- A 60-second dedupe window prevents identical notifications from being
  duplicated when actions are double-submitted.

### `Notifications::broadcast(array $focals, string $message, ?string $sender = null): int`

Convenience wrapper that forces `type = 'system'`. Used by the SuperAdmin
broadcast tool.

### `NotificationMaintenance`

Lazy / idempotent maintenance routine, run at most once per session on
read paths. Owns:

- `ensureIndex()` – creates the composite index if missing.
- `ensureTypeColumn()` – migrates `type ENUM(...)` → `VARCHAR(50)`.
- `backfillTypes()` – assigns a `type` to legacy rows that have an empty one,
  by pattern-matching their messages.
- `purgeOld()` – deletes read items > 90 days, all items > 365 days.
- `loadPreferences()` / `savePreferences()` / `defaultPreferences()`.
- `inAppTypeWhitelist()` – returns the set of types this user wants to see
  in the panel.
- `extractRouteslipLink()` / `shapeRow()` – payload shaping helpers shared
  by both REST and SSE endpoints.

`NotificationMaintenance::forceRun()` re-runs the routine on demand
(used by the admin page).

---

## 5. HTTP endpoints

All under `dashboard/api/`, all gated by `Auth::requireLogin()`.
Mutating endpoints additionally enforce CSRF via `Auth::csrfVerify()` and
require `POST`.

| Method | Endpoint                       | Action                         | Notes                                              |
|--------|--------------------------------|--------------------------------|----------------------------------------------------|
| GET    | `notifications.php`            | _(default)_ list               | `filter=all\|unread\|read`, `type`, `page`         |
| GET    | `notifications.php?action=poll`| poll                           | Returns since-id payload + counts                  |
| GET    | `notifications.php?action=get_unread_count` | counters          | `count` + `counts` (per type)                       |
| POST   | `notifications.php?action=mark_read`   | mark items read        | `ids[]`                                             |
| POST   | `notifications.php?action=mark_unread` | mark items unread      | `ids[]`                                             |
| POST   | `notifications.php?action=mark_all_read`| mark all read         |                                                     |
| POST   | `notifications.php?action=delete`      | delete                 | `ids[]` or single `id`                              |
| GET    | `notifications.php?action=get_preferences` | load prefs         |                                                     |
| POST   | `notifications.php?action=save_preferences`| save prefs         | JSON body in `preferences`                          |
| GET    | `notifications_stream.php`     | Server-Sent Events stream      | Hold-open ≤60s, 1s polling tick, 15s heartbeat     |
| GET    | `users_search.php?q=...`       | mention autocomplete           | Up to 8 hits, prefix-first ranking                  |

Server-Sent Events emit three event types: `hello`, `notification`,
`heartbeat`, plus a final `bye` on stream close.

---

## 6. Browser UX

Implemented in `dashboard/header.php` + `assets/css/header.css`.

- **Bell trigger** — `aria-label`, opens with `Alt+N`, closes with `Esc`.
  Badge has `aria-live="polite"`.
- **Panel** — list of items with tabs (All / Unread / Read), type filter
  pills, bulk select, mark-all-read button. Items are focusable
  (`tabindex="0"`) and Enter activates the routeslip link.
- **Audible / visual cues** — chime, bell shake, toast, native desktop
  notification. All four are respected via the user's per-type preferences
  and silenced when snooze is active.
- **Snooze** — `localStorage`-persisted (per device), with options for
  15m / 1h / 8h / until 8 AM tomorrow.
- **Multi-tab sync** — `BroadcastChannel('notifications-sync')`. Read,
  unread, delete, mark-all-read, snooze and preferences all propagate to
  peer tabs of the same browser without extra HTTP round trips.
- **Mention autocomplete** — fires on `@` in any routeslip remark
  textarea, keyboard-navigable, inserts as `@[Full Name]`.

### Real-time delivery

The bootstrap order is intentional:

1. `loadPreferences()` — pull per-user channel whitelist.
2. `pollUnread(silent=true)` — establish baseline count + `lastSeenId` so
   we don't burst chime on items that already existed.
3. `startSseTransport()` — open the SSE stream. After 3 consecutive errors
   (network, server idle close, etc.) the client downgrades to
   30-second polling automatically.

---

## 7. Operational tasks

### Daily aging notifications

```powershell
# Once per day; safe to re-run (per-day idempotency guard inside).
php c:\xampp\htdocs\docs\dashboard\daily_notifications.php
```

### Email digest

```powershell
# Default: last 24h, send if not sent in the last 20h.
php c:\xampp\htdocs\docs\dashboard\tools\notification_digest.php

# Weekly digest preview, no actual mail sent:
php c:\xampp\htdocs\docs\dashboard\tools\notification_digest.php --hours=168 --dry-run

# Force (ignore min-interval), one specific user:
php c:\xampp\htdocs\docs\dashboard\tools\notification_digest.php --force --user=42
```

Schedule both via Windows Task Scheduler. They are CLI-safe and write
their own progress log to stdout.

### Manual maintenance

Open `dashboard/notification_admin.php` as a SuperAdmin to:

- See live counters, breakdown by type, top recipients.
- Trigger maintenance (index + backfill + purge) on demand.
- One-shot purge read items older than _N_ days.
- Broadcast a `system` notification to one user or everyone.

---

## 8. How to add a new notification type

1. Add the slug to `NotificationMaintenance::TYPES`.
2. (Optional) Add a backfill rule to `backfillTypes()` if legacy rows need
   to be re-typed.
3. Add a row to the preferences panel in `header.php` so users can configure
   the new type's channels.
4. Pick or extend an icon mapping in `getNotificationIcon()` (header.php).
5. Decide on a digest label in `humanizeType()` inside
   `tools/notification_digest.php`.
6. Call `Notifications::send($focals, '<your_new_type>', $message, $r_no)`
   from wherever the event originates. The dedupe + self-skip + fan-out
   are handled for you.

---

## 9. Security considerations

- **XSS** — server returns plain text (no HTML), client builds DOM with
  `textContent` + `createElement`. There is no `innerHTML` of user data
  anywhere in the notification path.
- **CSRF** — every mutating endpoint calls `Auth::csrfVerify()`. The
  client sends `X-CSRF-Token` on every POST in `notifPost()`.
- **Authorization** — every API endpoint runs `Auth::requireLogin()`.
  Mutating endpoints additionally scope every UPDATE / DELETE by
  `assigned_focal = <current user fullname>` so a user can only act on
  notifications addressed to them.
- **Self-notify guard** — `Notifications::send()` skips any focal whose
  fullname matches the sender. Belt-and-suspenders for the regex-based
  mention detection.

---

## 10. Change log

| Phase | Theme                                             |
|-------|---------------------------------------------------|
| 1     | Quick wins: auto-poll, sound, toast, bell shake, native desktop notifications, sound toggle. |
| 2     | Critical fixes: XSS sanitization, CSRF on every mutating endpoint, lazy index, retention purge. |
| 3     | UX & power features: per-user preferences, type-aware filtering, bulk actions, schema migration of `type` ENUM → VARCHAR + backfill. |
| 4     | Real-time push via SSE (with polling fallback), snooze, `@`-mention autocomplete with full-name bracket syntax. |
| 5     | Centralized `Notifications::send()` (type validation + self-skip + 60s dedupe), multi-tab sync via `BroadcastChannel`, accessibility (aria-live, Alt+N, focusable items). |
| 6     | Daily email digest CLI, mark-as-unread action, SuperAdmin notification health dashboard. |
| 7     | Deprecation of legacy Ratchet stub, retiring of unused delivery class, this document. |

---

## 11. File reference

| Path                                                  | Role                                            |
|-------------------------------------------------------|-------------------------------------------------|
| `dashboard/includes/Notifications.php`                | Centralized creation helper.                    |
| `dashboard/includes/NotificationMaintenance.php`      | Lazy migrations, retention, prefs, shaping.     |
| `dashboard/api/notifications.php`                     | REST API.                                       |
| `dashboard/api/notifications_stream.php`              | Server-Sent Events stream.                      |
| `dashboard/api/users_search.php`                      | Mention autocomplete backend.                   |
| `dashboard/daily_notifications.php`                   | Aging notifier (run daily).                     |
| `dashboard/tools/notification_digest.php`             | Email digest CLI (run daily / weekly).          |
| `dashboard/notification_admin.php`                    | SuperAdmin health + broadcast page.             |
| `dashboard/header.php`                                | Bell, panel, snooze, preferences UI + JS.       |
| `dashboard/routeslip_info.php`                        | Mention autocomplete frontend.                  |
| `dashboard/save_routeslips.php`                       | Emits `routeslip_assignment` on creation.       |
| `dashboard/update_routeslip.php`                      | Emits `mention`, `routeslip_assignment`, `routeslip_update`. |
| `dashboard/notification_server.php`                   | Deprecated stub (replaced by SSE).              |
| `dashboard/notification_delivery.php`                 | Deprecated stub (replaced by Notifications + Maintenance). |
| `assets/css/header.css`                               | Notification UI styles.                         |
