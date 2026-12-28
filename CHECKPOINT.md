# Project Checkpoint — Helper Daily Jobdesk & Action Task System

> **Purpose**: Authoritative snapshot of the application state **before** redesigning the full logic and flow of **Daily Jobdesk Management** and **Helper Action Tasks**.
>
> **Development Mode Note**: This project is currently in **active development** (not yet deployed to staging or production). For this redesign cycle, **existing migrations, database schemas, models, Livewire components, views, seeders, exports, and tests may be modified directly in place**.

---

## 1. Checkpoint Metadata

| Field | Value |
| :--- | :--- |
| **Saved At** | 2026-12-28 (WIB / `Asia/Jakarta`) |
| **Git Branch** | `main` |
| **Git Commit** | `9f6766d` (`update composer json`) |
| **Working Tree** | Clean prior to creating this checkpoint |
| **Environment Stage** | Development (not on staging or production) |
| **Stack** | PHP `^8.4`, Laravel `^13.17`, Livewire `^4.1`, Flux UI `^2.13.1`, Tailwind CSS `^4.3.3`, Alpine.js, SweetAlert2 `^11.26.25` |
| **Key Packages** | `laravel/fortify ^1.37.2`, `spatie/laravel-permission ^8.3`, `muhammadyunus1072/track-history ^1.0`, `maatwebsite/excel ^4.0`, `pestphp/pest ^5.1`, `larastan/larastan ^3.9`, `laravel/pint ^1.27` |
| **App Timezone** | `Asia/Jakarta` (`config/app.php`) |
| **Test DB Config** | SQLite `:memory:` (`phpunit.xml`) |

---

## 2. File Inventory (Jobdesk & Helper Action Scope)

### Database Migrations
- `database/migrations/employee/2026_06_30_000009_create_employee_whitelists_table.php`
- `database/migrations/helper-jobdesk/2026_08_18_100000_create_helper_jobdesk_routines_table.php`
- `database/migrations/helper-jobdesk/2026_08_28_100000_add_task_group_to_helper_jobdesk_routines_table.php`
- `database/migrations/helper-jobdesk/2026_08_18_100000_create_helper_jobdesk_requests_table.php`
- `database/migrations/helper-jobdesk/2026_08_18_100000_create_helper_jobdesk_daily_histories_table.php`
- `database/migrations/helper-jobdesk/2026_08_18_100000_create_helper_jobdesk_daily_history_attachments_table.php`
- Registered in `app/Providers/AppServiceProvider.php` via `$this->loadMigrationsFrom([...])`.

### Eloquent Models
- `app/Models/User.php` — Authenticatable user with Spatie `HasRoles`
- `app/Models/EmployeeWhitelist.php` — Employee whitelist (matched to `User` by `email`)
- `app/Models/HelperJobdeskRoutine.php` — Routine templates per `(day, task_group, order)`; overrides `insertHistory()` to double-quote column names for PostgreSQL (`"order"`)
- `app/Models/HelperJobdeskRequest.php` — Ad-hoc helper jobdesk requests
- `app/Models/HelperJobdeskDailyHistory.php` — Polymorphic execution logs (`subject_type`, `subject_id`)
- `app/Models/HelperJobdeskDailyHistoryAttachment.php` — Photo proof attachments linked via `helper_jobdesk_daily_histories`

### Livewire Components & Views
- **Dashboard & Helper Action Tasks**:
  - `app/Livewire/Dashboard.php`
  - `resources/views/livewire/helper-dashboard.blade.php` (Helper mobile-first UI)
  - `resources/views/livewire/default-dashboard.blade.php` (Admin/Staff/Guest monitoring + Export Excel modal)
  - `resources/views/welcome.blade.php` (Public landing page embedding `<livewire:dashboard />`)
- **Daily Jobdesk Management (Routines)**:
  - `app/Livewire/HelperJobdesk/Routine/Index.php`
  - `resources/views/livewire/helper-jobdesk/routine/index.blade.php`
  - *(Unused legacy)* `app/Livewire/HelperJobdesk/Routine/Datatable.php`, `resources/views/livewire/helper-jobdesk/routine/datatable.blade.php`, `app/Repositories/HelperJobdeskRoutine/HelperJobdeskRoutineRepository.php`
- **Daily Jobdesk History**:
  - `app/Livewire/HelperJobdesk/History/Index.php`
  - `resources/views/livewire/helper-jobdesk/history/index.blade.php`
  - `app/Livewire/HelperJobdesk/History/Datatable.php`
  - `resources/views/livewire/helper-jobdesk/history/datatable.blade.php`
- **Shared Traits & UI**:
  - `app/Traits/Livewire/WithDatatable.php`
  - `resources/views/components/ui/modal.blade.php`
  - `app/Helpers/Alert.php`, `app/Helpers/PermissionHelper.php`, `app/Helpers/MenuHelper.php`

### Exports, Seeders & Tests
- `app/Exports/DailyJobdeskExport.php`
- `app/Exports/Sheets/DailyJobdeskPerDateSheet.php`
- `database/seeders/DatabaseSeeder.php`
- `database/seeders/RoleAndPermissionSeeder.php`
- `database/seeders/HelperJobdeskRoutineSeeder.php`
- `database/seeders/HelperJobdeskHistorySeeder.php`
- `database/seeders/HelperJobdeskDummyHistorySeeder.php`
- `database/seeders/AKTIVITAS.txt`
- `tests/Feature/DashboardTest.php`
- `tests/Feature/DailyJobdeskExportTest.php`

---

## 3. Current Database Schema Snapshot

All 5 domain tables create a twin `_history_<table>` audit table (with an additional `obj_id` column) populated by `Muhammadyunus1072\TrackHistory\HasTrackHistory`, plus `created_by`, `updated_by`, `deleted_by`, `softDeletes()`, and `timestamps()`.

```mermaid
erDiagram
    users ||--o| employee_whitelists : "implicit email match"
    employee_whitelists ||--o{ helper_jobdesk_requests : "employee_whitelists_id"
    employee_whitelists ||--o{ helper_jobdesk_daily_histories : "employee_whitelists_id"
    helper_jobdesk_routines ||--o{ helper_jobdesk_daily_histories : "polymorphic subject"
    helper_jobdesk_requests ||--o{ helper_jobdesk_daily_histories : "polymorphic subject"
    helper_jobdesk_daily_histories ||--o{ helper_jobdesk_daily_history_attachments : "helper_jobdesk_daily_histories"
```

### Table Columns Summary
1. **`employee_whitelists`**: `id`, `employee_id` (unique), `email` (unique), `name`, `division` (nullable)
2. **`helper_jobdesk_routines`**: `id`, `day` (indexed: `senin`..`minggu`), `task_group` (nullable string), `activity_name` (string), `note` (nullable text), `order` (int, default `0`)
3. **`helper_jobdesk_requests`**: `id`, `day` (indexed), `activity_name` (text), `note` (nullable text), `employee_whitelists_id` (indexed, nullable), `employee_whitelists_name` (nullable string)
4. **`helper_jobdesk_daily_histories`**: `id`, `employee_whitelists_id` (indexed, nullable), `employee_whitelists_name` (nullable string), `subject_id` (indexed), `subject_type` (indexed), `start_at` (nullable datetime), `finish_at` (nullable datetime), `note` (nullable text), `amount` (nullable double `20,2` — currently unused)
5. **`helper_jobdesk_daily_history_attachments`**: `id`, `helper_jobdesk_daily_histories` (indexed, nullable — non-standard FK name without `_id`), `disk` (string, `'public'`), `path` (text), `note` (nullable text)

---

## 4. Current Routes, Roles & Permissions

### Routes (`routes/web.php`)
| URI | Route Name | Target | Middleware |
| :--- | :--- | :--- | :--- |
| `/` | `home` | `welcome` view (embeds `<livewire:dashboard />`) | `web` |
| `/dashboard` | `dashboard` | `App\Livewire\Dashboard` | `web` *(currently missing `auth`)* |
| `/daily-jobdesk` | `helper_jobdesk_routine.index` | `App\Livewire\HelperJobdesk\Routine\Index` | `auth`, `verified` |
| `/daily-jobdesk/history` | `helper_jobdesk_daily_history.index` | `App\Livewire\HelperJobdesk\History\Index` | `auth`, `verified` |
| `/account/user*` | `user.*` | `App\Livewire\Account\User\*` | `auth`, `verified` |
| `/account/role*` | `role.*` | `App\Livewire\Account\Role\*` | `auth`, `verified` |
| `/account/permission*` | `permission.*` | `App\Livewire\Account\Permission\*` | `auth`, `verified` |

### Roles & Permissions (`RoleAndPermissionSeeder` + `PermissionHelper`)
- **Super Admin / Admin**: All permissions (`PermissionHelper::isRoutePermitted()` also bypasses permission checks for these two roles).
- **Staff**: `employee_whitelist.read`, full CRUD on `helper_jobdesk_daily_history`, `helper_jobdesk_daily_history_attachment`, `helper_jobdesk_request`.
- **Helper**: `helper_jobdesk_request.{create,read}`, `helper_jobdesk_daily_history.{create,read,update}`, `helper_jobdesk_daily_history_attachment.{create,read,delete}`.
- **Note**: `PermissionHelper::isRoutePermitted()` is currently only used to filter sidebar navigation items in `MenuHelper::getValidatedMenu()`, not enforced via middleware or Livewire authorization guards.

---

## 5. Current Functional Flows

### A. Daily Jobdesk Management (`HelperJobdesk\Routine\Index`)
- Selects a day of the week (`senin`–`minggu`, defaulting to today in Indonesian locale).
- Loads routines for `$this->day` ordered by `order` and grouped by `task_group`.
- Displays 3 stat cards (`Total Grup`, `Total Aktivitas`, `Jadwal Aktif`) and one card per `task_group`.
- Modal form (`task_group` with `<datalist>`, `activity_name`, `note`, `order`) handles create/update.
- On save/delete (`saveRoutine`, `deleteRoutine`, `deleteGroup`), all routines on `$this->day` are re-sequenced consecutively (`1..N`).

### B. Helper Action Task (`Dashboard` → `helper-dashboard.blade.php`)
- Triggered when `auth()->user()->hasRole('Helper')`.
- Resolves helper identity via `EmployeeWhitelist::where('email', $user->email)->first()`.
- **Tab 1 — Rutinitas**:
  - Loads today's routines grouped by `task_group`.
  - **Anchoring rule**: Each group's execution status is tracked by a single `HelperJobdeskDailyHistory` whose `subject_id = $activities->first()->id` (lowest `order` in that group) and `created_at` date = `today()`.
  - Actions:
    - `selectGroup(string $groupName)` — selects active group card, clears `$note` & `$attachments`.
    - `startTask(int $firstActivityId)` — inserts history with `start_at = now()`, `finish_at = null`.
    - `completeTask(int $firstActivityId, bool $direct = false)` — if `$direct = true` ("Langsung Selesai ✓"), creates history with `start_at = finish_at = now()` without showing note/photo inputs; if `$direct = false` ("Selesai Kerja ✓"), updates the open history with `finish_at = now()`, `note`, and stores `attachments` (`image|max:5120`) on disk `public` under `daily-history-attachments`, then calls `selectNextIncomplete()`.
- **Tab 2 — Request (Ad-hoc)**:
  - Enforces max 1 active (`finish_at === null`) request at a time.
  - Actions:
    - `startRequest()` — validates `requestActivityName` (`min:3|max:1000`), creates `HelperJobdeskRequest` + `HelperJobdeskDailyHistory` (`start_at = now()`, `finish_at = null`).
    - `completeRequest()` — validates `requestNote` & `requestAttachments.*`, updates `finish_at = now()` and `note`, saves attachments.
    - `cancelRequest()` — SweetAlert2 confirmation, soft-deletes both active `HelperJobdeskDailyHistory` and `HelperJobdeskRequest`.
  - Renders "Riwayat Request Hari Ini" below the active/creation card.

### C. Monitoring, Daily History & Excel Export
- `default-dashboard.blade.php` (shown on `/` and on `/dashboard` for non-Helper users) and `helper-jobdesk/history/index.blade.php` both embed `<livewire:helper-jobdesk.history.datatable :petugasId :tanggal />`.
- `History\Datatable::getQuery()` runs a `UNION ALL` combining:
  1. Grouped routines for the day-of-week of `$tanggal` (`LEFT JOIN` histories on `subject_id = r.id`, grouped by `r.task_group`, aggregating `MAX(h.*)` and `GROUP_CONCAT` / `STRING_AGG` on `r.activity_name` with `'|||'`).
  2. Ad-hoc requests for that helper on `$tanggal` (`LEFT JOIN` histories on `subject_id = req.id`).
- Renders an 8-column desktop table (`>= md`) and a mobile card feed (`< md`), batch-loading attachments in `datatableGetData()`.
- `default-dashboard.blade.php` exposes an Export Excel modal (`@auth`) backed by `DailyJobdeskExport` + `DailyJobdeskPerDateSheet` (1 sheet per date in range, 7 columns without photos, duplicating the `UNION ALL` SQL).

### D. Seeders & Baseline Data
- `DatabaseSeeder` seeds:
  1. `RoleAndPermissionSeeder`
  2. `HelperJobdeskRoutineSeeder` — 19 task groups (`Grup 1`–`Grup 19`, 36 activities/day) seeded identically across all 7 days (`senin`–`minggu`)
  3. `HelperJobdeskHistorySeeder` — creates `Pak Musa` (`musa@exata-indonesia.id`, `EMP-001`, role `Helper` + `EmployeeWhitelist`)
  4. Default Super Admin `admin@gmail.com` (`123exata`)
- `HelperJobdeskDummyHistorySeeder` (commented out in `DatabaseSeeder`) generates 60 days of dummy past/today/future histories and requests.

---

## 6. Known Issues & Technical Debt at This Checkpoint

These issues were verified during codebase inspection and should be addressed or superseded by the upcoming redesign:

1. **Fragile First-Activity Anchor**: Tying an entire `task_group`'s daily history to `$activities->first()->id` causes silent progress loss if the first activity is reordered or deleted, and causes historical completions to vanish from reports because `WHERE r.deleted_at IS NULL` filters out deleted routines.
2. **Retroactive Mutation of History**: Because routines are a single live template without snapshotting, editing/deleting routines retroactively alters past history views and Excel exports.
3. **Authorization Gaps**:
   - `/dashboard` lacks `auth` middleware (breaks `DashboardTest::test('guests are redirected to the login page')` and exposes helper data publicly).
   - `/daily-jobdesk` and `/daily-jobdesk/history` lack route/component permission enforcement (`PermissionHelper` is only checked in the sidebar menu).
   - `Dashboard::exportExcel()` only checks `auth()->check()`.
   - `startTask()` / `completeTask()` do not verify `$firstActivityId` validity.
4. **Helper ↔ `EmployeeWhitelist` Coupling**: Creating a Helper in `Account\User\Detail` does not create an `EmployeeWhitelist` entry (and `Account\User\Detail` references undefined constants `User::UPOD_TYPE_GOOGLE` and `User::ROLE_SALES`). Missing whitelist causes silent no-ops on the Helper Dashboard.
5. **Routine Ordering & Escaping Bugs**: `openAddModal($group)` defaults `order` to day-wide `maxOrder + 1` instead of grouping within `$group`; `STRING_AGG` lacks `ORDER BY`; `wire:click="selectGroup('{{ $groupName }}')"` and `openAddModal('{{ $groupName }}')` break on apostrophes.
6. **Dead Code & Wasted Queries**: `Dashboard::$adminRoutines` / `loadAdminRoutines()` runs N+1 queries on mount and filter change despite never being used in `default-dashboard.blade.php`. `HelperJobdesk\Routine\Datatable` is unused dead code referencing a missing `TemplatePostingRepository`.
7. **Helper UX Gaps**: No cancel/undo for started routines; no note/photo fields for "Langsung Selesai"; no live elapsed timer; no way to remove individual uploaded photo previews; concurrent routines allowed without guard; unfinished tasks from previous days disappear at midnight.
8. **History & Export Inconsistencies**: Desktop `History\Datatable` omits `setTimezone('Asia/Jakarta')`; mobile duration drops seconds; search does not match `category` or status; `STRING_AGG` breaks on MySQL; `UNION ALL` query is duplicated between `History\Datatable` and `DailyJobdeskPerDateSheet`; `/daily-jobdesk/history` lacks Export Excel.
9. **Test Gaps**: No automated tests exist for `Routine\Index`, `Dashboard` helper actions, or `History\Datatable`.

---

## 7. Next Steps — Ready for Full Flow & Feature Redesign

This checkpoint is saved. When you provide the new specifications/requirements for the redesigned **Daily Jobdesk Management** and **Helper Action Task** flows, we are cleared to:
- Update existing migrations directly (and reset via `migrate:fresh --seed` in development).
- Redesign models, Livewire components, Blade views, history/monitoring, and Excel exports cleanly to match the new flow.
- Update seeders and add full Pest test coverage, Laravel Pint formatting, and PHPStan validation.
