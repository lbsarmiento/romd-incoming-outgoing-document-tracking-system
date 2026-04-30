# ROMD Codebase Refactor — Change Log

This document summarizes the 7-phase refactor applied to the ROMD documents app.
Database: `documents` (mysqli). No URL / framework changes.

---

## Phase 1 — Foundation

**Goal:** centralize configuration, database, auth, helpers; harden via `.htaccess`.

Added files:
- `.env`, `.env.example`, `.gitignore`
- `dashboard/config/config.php` — loads `.env`, exposes `DB_*`, `APP_*`, `SESSION_*`, `UPLOAD_*`, and role constants (`ROLE_USER`, `ROLE_ADMIN`, `ROLE_SUPERVISOR`, `ROLE_SUPERADMIN`).
- `dashboard/includes/bootstrap.php` — single entry point for every request; sets timezone, hardens session (`HttpOnly`, `SameSite=Lax`, `use_strict_mode`), includes `Database`, `Auth`, `Helpers`, `MenuRenderer`, runs idle-timeout sweep.
- `dashboard/includes/Database.php` — singleton mysqli with `run/first/all/execute/lastId` prepared-statement helpers.
- `dashboard/includes/Auth.php` — `check / role / id / hasRole / requireLogin / requireRole / regenerateId / logout / csrfToken / csrfField / csrfVerify / enforceIdleTimeout`.
- `dashboard/includes/Helpers.php` — `e() redirect() json_response() flash_set/get() current_user() role_name() role_badge() client_ip() require_post()`.
- `dashboard/auth/schema.sql` — `login_attempts` table.
- Protective `.htaccess`:
  - Root: deny `.env .sql .zip .txt .md .log composer.* package*.json` + dotfiles, disable indexes, set security headers.
  - `dashboard/`, `dashboard/includes/`, `dashboard/config/`, `backups/`, `assets/images/avatars/` (disable PHP in upload dir).

Converted to shims (backward-compat):
- `dashboard/auth/db.php` (now 3-liner that includes bootstrap + exposes `$conn`).
- `dashboard/auth/role_utils.php` (delegates to `Helpers::role_name/role_badge`).
- `dashboard/auth/check_permission.php` (delegates to `Auth::requireRole`).

---

## Phase 2 — Auth hardening

- `sign-in.php` — CSRF, generic error message, login rate limit (5 fails / 15 min per IP+email via `login_attempts`), `Auth::regenerateId()` on success, `password_needs_rehash` + rehash, force redirect to change password on default flag.
- `sign-up.php` — **Critical bug fix:** role was stored as string `'User'`; now stored as integer `ROLE_USER` (0). Added CSRF, min-password policy (>=8 mixed), email normalization.
- `change_password.php` — CSRF, policy enforcement, force logout + redirect to sign-in with `?changed=1`.
- `logout.php` — Full session destruction via `Auth::logout()` including cookie clear.
- Shared `auth/auth.css`.

---

## Phase 3 — SQL injection & missing-auth fixes

All endpoints now go through `Auth::requireLogin()` or `Auth::requireRole()`,
use prepared statements via `Database::*`, and return consistent JSON where applicable.

- **SQL injection fix** in `delete_user.php`, `delete_event.php` (was `WHERE id = $user_id` via raw string).
- **Admin page injection fix** in `a_action_taken.php`, `a_paps_tag.php`, `a_status.php`, `a_doc_type.php` — removed `$_POST['table']`/`$_POST['column']`, now uses a server-side whitelist keyed on `basename($_SERVER['PHP_SELF'])`.
- **Database name fix** in `fetch_users.php`, `get_event_details.php` — `romd.users` -> `users` (correct DB is `documents`).
- Unified JSON envelope + prepared statements in `fetch_events.php`, `check_routeslip.php`, `search_autocomplete.php`, `search_routeslip.php`, `search_routeslips.php`, `fetch_subjects.php`, `check_subject.php`, `get_next_unassigned.php`, `get_event_details.php`, `api/get_users.php`.
- **File upload hardening** in `upload_profile_picture.php` — replaced client-trusted `$_FILES['...']['type']` with server-side `finfo_file`, added size cap (2 MB), extension whitelist, random filename, and `.htaccess` disabling PHP execution in `assets/images/avatars/`.

---

## Phase 4 — CRUD/action endpoint audit

Applied guard + CSRF + prepared + transactional-integrity pattern to:

- Routeslips: `connect_routeslips.php`, `disconnect_routeslip.php`, `update_routeslip.php`, `save_routeslips.php`, `generate_routeslip.php`, `routeslip_info.php`.
- Events: `add_event.php`, `update_event.php`, `edit_event_form.php`.
- Users: `edit_user.php` (replaced `mysqli_real_escape_string` with prepared stmts; role via constants).
- Assignment: `assigned_focal.php`.
- Notifications / cron: `store_monthly_snapshot.php`, `daily_notifications.php`, `process_notifications.php`, `notification_delivery.php` — CLI-vs-HTTP aware guard.
- Integrations: `sheets_to_db.php`, `main_to_sheet.php` — CLI-vs-HTTP aware guard.
- Admin: `backup-restore.php` (now uses `DB_HOST/DB_USER/DB_PASS/DB_NAME` constants, fixing the hardcoded `romd` DB name), `system-settings.php`, `system-audit.php`, `role-management.php`, `manage_doc_types.php`.

**Access-control bug fix** in `routeslip_info.php`: the original
`if ($role == 1 || strpos(...) || $role == 2 || strpos(...))` had `||`
with truthy LHS, effectively granting access regardless of `$fullname`
membership. Rewritten to `Auth::hasRole([ADMIN, SUPERVISOR, SUPERADMIN]) || in_array($fullname, $assignedList)`.

---

## Phase 5 — Split oversized files

Added:
- `dashboard/includes/layout/head.php`, `header.php`, `sidebar.php`, `footer.php`, `scripts.php` — thin shims that provide a modern include API and currently delegate to the legacy files. New pages should `require __DIR__ . '/includes/layout/head.php'` etc.
- `dashboard/config/menu.php` — data-driven sidebar menu (role-aware).
- `dashboard/includes/MenuRenderer.php` — renderer that emits Hope UI markup filtered by `Auth::hasRole()`.

Extracted inline CSS:
- `dashboard/header.php` had **two near-identical 200+ line `<style>` blocks** — extracted + deduplicated into `assets/css/header.css`.
- `dashboard/routeslip_info.php`'s large timeline/card style block -> `assets/css/routeslip.css`.
- `dashboard/index_subheader.php` card/avatar block -> `assets/css/dashboard-subheader.css`.
- `dashboard/auth/*` shared styles -> `dashboard/auth/auth.css`.

Files that still contain inline JS/CSS (deferred — require deeper refactor to decouple PHP variables embedded in JS):
- `routeslip_info.php` (script blocks consuming PHP-generated data),
- `create_routeslip_modal.php`,
- `header.php` (notification script block depends on `$_SESSION`),
- `sidebar.php` (role-gated markup — replacable incrementally via `MenuRenderer`).

---

## Phase 6 — Error pages and template audit

- Wired `ErrorDocument 404/500/403` to `dashboard/errors/error404.html` and `error500.html` in root `.htaccess`.
- Audit of Hope UI template HTML references:
  - **In use:** `dashboard/extra/privacy-policy.html`, `dashboard/extra/terms-of-service.html` (linked from `footer.php`).
  - **Unreferenced** (safe to delete manually after a final visual confirmation): `dashboard/app/*.html`, `dashboard/form/*.html`, `dashboard/widget/*.html`, `dashboard/maps/*.html`, `dashboard/special-pages/*.html`, `dashboard/pages/*`, `dashboard/table/*`, `dashboard/icons/*`, `dashboard/charts/*`.
  - Not deleted in this refactor — the plan explicitly requested human approval per file before deletion.

---

## Phase 7 — Verification

`php -l` passes on every file touched by the refactor, including:

Core: `config/config.php`, `config/menu.php`, `includes/bootstrap.php`, `Database.php`, `Auth.php`, `Helpers.php`, `MenuRenderer.php`, all `includes/layout/*.php`.

Auth: `auth/db.php`, `role_utils.php`, `check_permission.php`, `sign-in.php`, `sign-up.php`, `change_password.php`, `logout.php`.

Endpoints: `a_action_taken.php`, `a_paps_tag.php`, `a_status.php`, `a_doc_type.php`, `delete_user.php`, `delete_event.php`, `fetch_users.php`, `fetch_events.php`, `fetch_subjects.php`, `check_routeslip.php`, `check_subject.php`, `search_autocomplete.php`, `search_routeslip.php`, `search_routeslips.php`, `get_next_unassigned.php`, `get_event_details.php`, `upload_profile_picture.php`, `connect_routeslips.php`, `disconnect_routeslip.php`, `add_event.php`, `update_event.php`, `edit_user.php`, `edit_event_form.php`, `update_routeslip.php`, `save_routeslips.php`, `routeslip_info.php`, `generate_routeslip.php`, `assigned_focal.php`, `backup-restore.php`, `system-settings.php`, `role-management.php`, `system-audit.php`, `manage_doc_types.php`, `store_monthly_snapshot.php`, `daily_notifications.php`, `process_notifications.php`, `notification_delivery.php`, `sheets_to_db.php`, `main_to_sheet.php`, `header.php`, `index_subheader.php`, `api/get_users.php`.

### Smoke-test checklist

Run through these manually in a browser to confirm no regressions:

1. **Auth**
   - [ ] Sign in with valid credentials (role stored as integer; session regenerated).
   - [ ] Sign in with wrong password 5 times -> rate-limited with generic message.
   - [ ] Sign up -> new user stored with `role = 0`.
   - [ ] Default-password user -> redirected to `change_password.php`.
   - [ ] Change password -> logs out + redirects to `sign-in.php?changed=1`.
   - [ ] Logout -> session + cookie cleared.
2. **Routeslips**
   - [ ] Create routeslip (admin/supervisor).
   - [ ] View routeslip (assigned focal only sees assigned).
   - [ ] Connect / disconnect routeslips.
   - [ ] Update routeslip status.
3. **Calendar / events**
   - [ ] Create / edit / delete event.
4. **Admin tables**
   - [ ] Add / edit / delete in `a_doc_type.php`, `a_action_taken.php`, `a_paps_tag.php`, `a_status.php`.
   - [ ] Confirm hidden `table`/`column` inputs are gone and submission still works.
5. **Users**
   - [ ] Create / edit / delete user (self-delete blocked).
   - [ ] Profile picture upload — rejects non-image file, rejects > 2 MB, stores under random filename in `assets/images/avatars/`.
6. **System**
   - [ ] Backup / restore (superadmin only).
   - [ ] System settings / role management / system audit — superadmin only.
7. **Notifications**
   - [ ] Unread count renders.
   - [ ] Mark-all-read works.
8. **Search / autocomplete** — all search endpoints return JSON and handle empty queries.
9. **Error pages** — hit a random URL -> 404 page; trigger 500 -> 500 page.

### Known follow-ups (not in this refactor)

- `save_routeslips.php` still builds an `IN (…)` clause via string concatenation for `$group_id_list`. Values come from a server-side-assigned list, so there's no direct user injection vector, but migrating to dynamic `?`-placeholders would be cleaner.
- `credentials.json` (Google API) lives in the webroot but is now blocked by `.htaccess`. Long-term it should move outside the webroot.
- `dashboard/app|form|widget|maps|special-pages|pages|table|icons|charts/*.html` — Hope UI template leftovers; delete after visual confirmation.
- `routeslip_info.php`, `header.php`, `create_routeslip_modal.php`, `index_subheader.php` — still contain inline JS that consumes PHP-rendered data. These can be decomposed per-partial in a follow-up pass.
