# Project Documentation — Dev A / Dev B

> Classification basis: **business responsibility and implemented behavior**, not file names, route comments, or commit labels alone. Git history is summarized separately in Section 8 as secondary evidence.
>
> Verified against the current working tree on 2026-12-04 with:
> - PHP `8.4.12`
> - Laravel `13.33.0`
> - Application name: `Projects Manager 360`
> - Locale: `fr`
> - Test suite: **195 passed, 804 assertions, 9.492 s** (`php artisan test --compact`)

## Table of Contents

1. [Project Overview](#1-project-overview)
2. [Dev A — Employee and Task Workflow](#2-dev-a--employee-and-task-workflow)
3. [Dev B — Manager, Admin, and Project Operations](#3-dev-b--manager-admin-and-project-operations)
4. [Shared Implementation](#4-shared-implementation)
5. [Security Analysis](#5-security-analysis)
6. [Database and Relationships](#6-database-and-relationships)
7. [Tests and Verification](#7-tests-and-verification)
8. [Complete File Responsibility Table](#8-complete-file-responsibility-table)
9. [Incomplete Features, Risks, and Recommendations](#9-incomplete-features-risks-and-recommendations)
10. [Final Summary](#10-final-summary)

---

## 1. Project Overview

### 1.1 Purpose

The application is a French-language project and task management platform built with Laravel, Blade, Bootstrap, Chart.js, and FullCalendar. It supports three roles:

- **Admin** — organization-wide administration, reporting, employees, departments, and teams.
- **Manager** — project ownership, task creation and assignment, project follow-up, issue resolution, and internal requests to admins.
- **Employee** — assigned tasks, task status updates, comments, blocked-task reporting, internal requests, personal dashboard, and profile management.

The main business flow is:

1. An admin manages the organization structure and employee accounts.
2. A manager creates a project and attaches active employees.
3. The manager creates tasks and assigns them only to active project members.
4. The assigned employee moves the task through `todo`, `in_progress`, `blocked`, and `done`.
5. Blocking a task creates an issue and notifies the project manager.
6. The manager resolves the issue.
7. Comments, task history, notifications, dashboards, and internal requests provide collaboration and reporting.
8. Admins monitor global counts, alerts, managers, departments, teams, requests, issues, and task completion.

### 1.2 Technical Stack

- **Backend:** PHP 8.4, Laravel 13.33, Eloquent ORM, Blade.
- **Authentication:** Laravel Breeze-style session authentication with email verification and password reset routes.
- **Frontend:** Blade templates, Bootstrap 5 conventions, custom `public/css/teamo.css`, Alpine.js entry point, Chart.js and FullCalendar loaded from CDN.
- **Database:** Migrations with SQLite in-memory for tests; production connection is environment-driven.
- **Testing:** PHPUnit 12.5, Laravel feature tests, SQLite `:memory:`, array mail/session/cache drivers.
- **Formatting:** Laravel Pint.
- **AI assistant:** Present as a preview UI and route, but the backend is not implemented.

### 1.3 High-Level Architecture

- `routes/web.php` contains role-prefixed dashboards, resource routes, task/comments/issues/requests/notifications, profile, and the assistant preview.
- `routes/auth.php` contains Breeze authentication routes.
- Controllers coordinate requests, policies, services, notifications, and Blade views.
- Form Requests handle validation and some authorization.
- Policies enforce model-level access.
- `TaskObserver` records task history.
- `DashboardService` computes employee, manager, and admin dashboard data.
- Notifications are database notifications except account-creation and verification emails.
- Middleware enforces authentication, active accounts, roles, and security headers.

### 1.4 Verified Runtime and Test Facts

- `php artisan about --only=environment` reports Laravel `13.33.0`, PHP `8.4.12`, locale `fr`, timezone `UTC`, environment `local`, debug enabled.
- `phpunit.xml` uses `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `MAIL_MAILER=array`, `QUEUE_CONNECTION=sync`, and `SESSION_DRIVER=array`.
- The current test suite reports **195 tests and 804 assertions**, all passing.
- The application registers `SecurityHeaders` globally on the web middleware group.
- `Task::observe(TaskObserver::class)` is registered in `AppServiceProvider`.
- Password defaults are `Password::min(8)`.
- Production forces HTTPS URLs.

### 1.5 Ownership Summary

- **Dev A:** employee task experience, task status workflow, comments, task history, task-related notifications, employee dashboard, profile/account features, and core manager task CRUD.
- **Dev B:** project and member management, manager dashboard, admin dashboard, departments, teams, employee administration, issue management, internal requests, and account-creation email flow.
- **Shared:** authentication, base user model, role enum, middleware, layouts, navigation, route plumbing, database schema, seeders, factories, security headers, notification infrastructure, and general UI components.
- **Incomplete/unclear:** AI assistant backend, task deletion authorization, organization policy consistency, and several cross-cutting edge cases.

---

## 2. Dev A — Employee and Task Workflow

### 2.1 Task Listing and Filtering

Implemented in `TaskController@index`:

- Requires `viewAny` authorization on `Task`.
- Managers see all tasks; employees see only tasks where `assigned_to` equals their user ID.
- Managers can filter by `project_id`, `employee_id`, `status`, `priority`, and `overdue=1`.
- Employees can use status and priority filters but project/employee filters are manager-only.
- Overdue means `due_date < today` and status is not `done`.
- Results are paginated at 10 per page with query string preservation.
- The view receives projects and active employees for filter controls.

Important authorization consequence: `TaskPolicy@viewAny` denies admins, even though the admin dashboard links to task history. See Section 9.

### 2.2 Task Creation and Editing

Implemented in `TaskController@create`, `store`, `edit`, and `update`:

- Creation and general editing are manager-only through `TaskPolicy@create` and `@update`.
- The create/edit forms load projects and active employees grouped by project.
- Managers can see only projects they manage in the member-management action list, but the task form itself loads all projects.
- `StoreTaskRequest` validates:
  - `title` required, string, max 255.
  - `description` nullable string.
  - `priority` required and one of `low`, `medium`, `high`, `urgent`.
  - `due_date` nullable date.
  - `project_id` nullable integer and existing project.
  - `assigned_to` nullable integer and must be an active employee who is already a member of the selected project.
- If `assigned_to` is supplied without a valid project membership, validation fails with the project-member error.
- New tasks are forced to `todo` and `created_by` is forced to the authenticated manager.
- Creating an assigned task sends `TaskAssigned` to the assignee.
- Updating a task notifies the assignee with `TaskUpdated` only when at least one value changed.
- Updating a task validates the same project-member rule, including when moving a task to another project.

### 2.3 Task Viewing

Implemented in `TaskController@show`:

- Requires `TaskPolicy@view`.
- Managers may view all tasks.
- Employees may view only their own assigned tasks.
- Admins are denied because `TaskPolicy@view` does not allow them.
- The view eager-loads project, assignee, creator, histories, issues, resolvers, and comments.
- `TaskHistory::primeNameMaps()` batches project and user name resolution for readable history labels.
- The task view includes status controls, comments, issue history, assignment details, and task history.

### 2.4 Task Status Workflow

Implemented in `TaskController@updateStatus` and `UpdateTaskStatusRequest`:

- Requires `TaskPolicy@updateStatus`.
- Managers may update status only for tasks in projects they manage.
- Employees may update status only for tasks assigned to them.
- Admins are explicitly denied.
- The request validates the status enum and requires `blocked_reason` when status is `blocked`.
- Status updates happen in a database transaction.
- Setting `blocked` stores the reason and, if there is no existing open/pending issue, creates an issue.
- Setting `done` sets `completed_at`; leaving `done` clears it.
- Setting a non-blocked status clears `blocked_reason`.
- The project manager is notified with `TaskBlocked` when an employee blocks a task, unless the manager performed the block.
- Blocking an already blocked task does not create a duplicate open issue.
- There is **no transition graph**: any valid status can transition to any other valid status.

### 2.5 Task Deletion

- `tasks.destroy` route, controller method, and Blade delete forms exist.
- `TaskController@destroy` calls `Gate::authorize('delete', $task)`.
- `TaskPolicy` does **not** define a `delete()` method.
- Therefore task deletion is effectively denied for all users in the current implementation.
- No test currently covers task deletion.

This is a partially implemented feature, documented again in Section 9.

### 2.6 Comments

Implemented in `CommentController`:

- `store` requires `CommentPolicy@create` with the task context.
- A project manager may comment on tasks in projects they manage.
- An employee may comment only on their own assigned task.
- Admins cannot create comments.
- `user_id` is forced to the authenticated user.
- `StoreCommentRequest` enforces a non-empty body and a maximum length.
- `destroy` requires `CommentPolicy@delete`; the author or the owning project manager may delete.
- The comment body is escaped in the Blade view and covered by a test.

### 2.7 Task History

Implemented through `TaskObserver`, `TaskHistory`, and the task view:

- Task creation records a `created` history entry with the initial attributes.
- Updates record one history row per changed field.
- Priority/date/assignee changes are recorded as `reorganized`.
- Status changes to `done` are recorded as `closed`.
- Other status changes are recorded as `status_changed`.
- Other field changes are recorded as `updated`.
- Soft deletion records `deleted`; restoration records `restored`.
- `TaskHistory` formats values with French labels, project names, employee names, and dates.
- `TaskHistory::primeNameMaps()` avoids N+1 queries when rendering multiple histories.
- A minor presentation gap remains: the action-label map only names `created`, `assigned`, `closed`, and `reorganized`; other actions fall back to “a modifié la tâche”.

### 2.8 Task Notifications

Dev A business triggers:

- `TaskAssigned` — sent when a manager creates an assigned task.
- `TaskUpdated` — sent when a task is edited and something changed.
- `TaskBlocked` — sent to the project manager when a task is blocked and an issue is created.

All three use the database notification channel. Notification inbox infrastructure is shared, but these business triggers belong to Dev A.

### 2.9 Employee Dashboard

Implemented in `DashboardController@show` and `DashboardService@employeeDashboard`:

- Employee-only dashboard route.
- Period filter accepts `7`, `30`, or `90` days; invalid values fall back to 30.
- Counts:
  - Todo, in progress, blocked, done.
  - Overdue tasks.
  - Projects.
  - Sent internal requests.
- Productivity:
  - Completed tasks in period.
  - Completion rate.
  - On-time rate.
  - Average completion time in days.
- Distributions:
  - Status distribution.
  - Priority distribution.
  - Completed tasks per day.
- Lists:
  - Upcoming deadlines, limited to 5.
  - Project workload for incomplete tasks.
  - Recent activity from notifications and task history, limited to 8.
- Calendar endpoint:
  - Requires employee role.
  - Requires `start` and `end`, with `end` after `start`.
  - Caps the range at 120 days.
  - Returns only the employee's incomplete tasks with due dates and a project.
  - Uses priority/overdue colors and task URLs.

### 2.10 Profile and Account

Implemented in `ProfileController` and related requests:

- Every active authenticated user can edit their profile.
- Profile update supports name, email, phone, and avatar.
- Changing email clears `email_verified_at`.
- Avatar upload accepts jpg, jpeg, png, webp, max 2048 KB, stores on the public disk, and deletes the previous avatar.
- Password update requires the current password, confirmed new password, defaults to a minimum of 8 characters, and regenerates the session.
- Avatar deletion removes the file and clears `avatar_path`.
- Account deletion requires the current password, deletes the avatar, logs out, deletes the user, and invalidates the session.
- Role, active status, and team cannot be changed through the profile form; a test covers this.
- The profile UI advertises uppercase, digit, and symbol requirements that are not enforced server-side.

### 2.11 Dev A Tests

Primary Dev A coverage:

- `tests/Feature/TaskStatusUpdateTest.php`
- `tests/Feature/TaskAssignmentValidationTest.php`
- `tests/Feature/TaskHistoryDisplayTest.php`
- `tests/Unit/Models/TaskHistoryTest.php`
- `tests/Feature/CommentTest.php`
- `tests/Feature/EmployeeDashboardTest.php`
- `tests/Feature/ProfileTest.php`
- Parts of `tests/Feature/WorkflowTest.php`

Missing Dev A coverage includes full task create/edit/delete authorization, delete functionality, status-transition rules, and manager cross-project task editing boundaries.

---

## 3. Dev B — Manager, Admin, and Project Operations

### 3.1 Project Management

Implemented in `ProjectController`:

- `index` requires `ProjectPolicy@viewAny`.
  - Admins see all projects.
  - Managers see projects they manage.
  - Employees see projects they belong to.
- `create` and `store` are manager-only.
- The creating manager is forced as `manager_id`.
- `show` requires `ProjectPolicy@view`.
  - Admins can view all projects.
  - Managers can view only their own projects.
  - Employees can view only projects they belong to.
  - Employees see only their own tasks inside the project.
- Project progress is calculated from visible tasks.
- Available employees for attachment are active employees not already members.
- Pending task counts per member are shown to the owning manager before member removal.
- `edit` and `destroy` require ownership through the policy.
- `update` authorization is enforced in `UpdateProjectRequest@authorize`, not by an explicit controller Gate call.
- `destroy` performs a soft delete.
- Project name uniqueness is scoped per manager and ignores soft-deleted projects.
- Start/end date validation requires start when end is present and requires end after start.

### 3.2 Project Members

- `attachMember` authorization is enforced in `AttachProjectMemberRequest@authorize` via `manageMembers`.
- Only the project's manager may attach members.
- `AttachProjectMemberRequest` allows only active employees and prevents duplicate project membership.
- `detachMember` explicitly checks `manageMembers` and returns 404 if the user is not a member.
- Detaching a member does not reassign or unassign their existing tasks; this behavior is not tested.

### 3.3 Manager Dashboard and Calendar

Implemented in `DashboardController@show` and `DashboardService@managerDashboard`:

- Manager-only dashboard route.
- Period filter accepts `7`, `30`, or `90`; invalid defaults to 30.
- Counts:
  - Active/managed projects.
  - Overdue tasks.
  - Blocked tasks.
  - Open issues.
  - Open requests received by the manager.
  - Tasks completed in period.
- Indicators:
  - Completion rate.
  - On-time rate.
  - Average completion days.
- Data:
  - Project progress with zero-division protection.
  - Employee workload for employees in managed projects.
  - Status and priority distributions.
  - Completed tasks per day.
  - Open issue list, limited to 5.
  - Pending requests, limited to 5.
- `managerCalendar`:
  - Requires manager role.
  - Validates start/end and caps the range at 120 days.
  - Returns incomplete tasks with due dates from projects managed by the current manager.
- The dashboard is scoped strictly to the current manager's projects.

### 3.4 Admin Dashboard

Implemented in `DashboardService@adminDashboard`:

- Admin-only dashboard route.
- Period filter accepts `7`, `30`, or `90`; invalid defaults to 30.
- Global counts:
  - Active employees.
  - Active managers.
  - Departments.
  - Teams.
  - Projects.
  - Overdue tasks.
  - Open requests.
  - Open issues.
- Account distribution by role with active/inactive/total counts.
- Employees grouped by department, including an “unassigned” group.
- Requests by status.
- Tasks by status.
- Completed tasks per day.
- Manager rows with project count, task count, completion rate, overdue count, open issue count, and pending request count.
- Alerts:
  - Active employees without a team.
  - Active managers without a project.
  - Projects without members.
  - Blocked tasks untouched for over 7 days.
- Recent activity from task history and internal requests.
- The admin dashboard does not make task records themselves viewable; see Section 9.

### 3.5 Departments

Implemented in `Admin\DepartmentController`:

- Admin-only routes through the `role:admin` middleware group.
- Index paginated at 10, with team counts.
- Create/store/update validate a required, unique name.
- Show loads teams.
- Delete is blocked when the department still contains teams.
- No dedicated `DepartmentPolicy` exists; access relies on route role middleware.
- Views live under `resources/views/admin/Departments/` with a capital `D`, which is a deployment risk on case-sensitive file systems.

### 3.6 Teams

Implemented in `Admin\TeamController`:

- Admin-only routes through the `role:admin` middleware group.
- Index paginated at 10, with department and user counts.
- Create/store/update require a unique name and an existing department.
- Show loads department and users.
- Delete is blocked when the team still contains users.
- No dedicated `TeamPolicy` exists; access relies on route role middleware.

### 3.7 Employee Administration

Implemented in `Admin\EmployeeController`:

- Admin-only routes through the `role:admin` middleware group.
- Index paginated at 10 with team and department.
- Create/store only for employees.
- New employee:
  - Forced role `employee`.
  - Active by default.
  - Email must be unique and lowercase.
  - Password uses Laravel password defaults and confirmation.
  - Optional team must exist.
  - Account is marked email-verified immediately.
  - A password-reset token is created.
  - `EmployeeAccountCreatedNotification` is sent by email.
  - If the welcome email fails, the account is kept and a warning is returned.
- Show/edit/update/destroy/activate require `UserPolicy`.
- Only records with role `employee` are accepted by show/edit/update/destroy/activate.
- Update supports optional password reset, email uniqueness, phone, team, and name.
- Destroy deactivates rather than deletes.
- Admin cannot deactivate their own account.
- Deactivation does not unassign the employee from projects or tasks.

### 3.8 Issues

Implemented in `IssueController`, `IssuePolicy`, and `TaskController@updateStatus`:

- Issues are created automatically when a task becomes blocked and no open/pending issue exists.
- The issue records task, reporter, description, and status.
- The project manager receives `TaskBlocked`.
- `IssueController@index` supports open/resolved filtering:
  - Managers see issues in their own projects.
  - Employees see issues they reported.
  - Admins can view all through the policy.
- `IssueController@resolve`:
  - Only the owning project manager may resolve.
  - Only open/pending issues may be resolved.
  - Sets status `resolved`, `resolved_by`, and `resolved_at`.
- Resolving an issue does not automatically unblock the task or clear `blocked_reason`.
- `IssueStatus::openValues()` includes both `open` and legacy `pending`.
- Issue status uses a custom accessor to tolerate legacy string values.

### 3.9 Internal Requests

Implemented in `RequestController`, `RequestPolicy`, and `StoreRequestRequest`:

- Available to employees and managers; admins cannot create.
- Employees may send to managers or admins.
- Managers may send only to admins.
- Recipient must be active, allowed by role, and not the sender.
- Index separates received and sent tabs and supports status filtering.
- Pending received count is displayed.
- `show` requires the user to be sender or recipient.
- `reply`:
  - Recipient may reply while not closed.
  - Sender may reply only after the recipient has replied.
  - Closed requests reject replies.
  - A recipient reply moves status to `answered`.
  - The other participant receives `RequestReplied`.
- `close`:
  - Only the recipient may close.
  - Already closed requests cannot be closed again.
- `StoreRequestRequest` validates subject, message, and recipient.
- Internal requests use soft deletes at the database level, but no delete route is exposed.

### 3.10 Dev B Tests

Primary Dev B coverage:

- `tests/Feature/ProjectTest.php`
- `tests/Feature/ManagerDashboardTest.php`
- `tests/Feature/AdminDashboardTest.php`
- `tests/Feature/IssueTest.php`
- `tests/Feature/RequestTest.php`
- `tests/Feature/EmployeeAccessTest.php`
- `tests/Feature/EmployeeAccountEmailTest.php`
- Parts of `tests/Feature/LayoutTest.php` and `tests/Feature/WorkflowTest.php`

Missing Dev B coverage includes department/team CRUD validation and deletion, employee update/deactivate/reactivate flows, project-delete impact on tasks, detaching members with active tasks, and admin task visibility.

---

## 4. Shared Implementation

### 4.1 Authentication

Shared authentication routes and controllers include:

- Login and logout.
- Registration.
- Forgot password and password reset.
- Email verification notice and verification link.
- Password confirmation.
- Password update from the authenticated account.

Behavior:

- Login requires email and password.
- Inactive users cannot authenticate because `is_active=true` is part of the credential check.
- Login throttling is custom: 5 attempts keyed by lowercase email plus IP, with Laravel lockout handling.
- Registration creates an `employee`, active by default, and ignores attempted role escalation.
- Registration does not send a verification email in the current tests.
- Unverified users can still log in and reach dashboards according to current tests.
- Email verification routes still exist, and `VerifyEmailNotification` exists for explicit verification mail.
- Password reset routes are throttled at 6 requests per minute.
- Password confirmation routes are available.
- `User` implements `MustVerifyEmail`, although current tests assert unverified dashboard access. This policy should be clarified or enforced consistently.

### 4.2 User Model and Roles

`User` contains:

- Name, email, password, phone, avatar path.
- Role string: `admin`, `manager`, `employee`.
- Active flag.
- Optional team.
- Relations to assigned tasks, created tasks, managed projects, project memberships, comments, sent requests, and AI conversations.
- Helpers `isAdmin()`, `isManager()`, `isEmployee()`, and `isActive()`.
- Fillable protection and hidden password/remember token.
- Password hashing cast.
- Avatar URL accessor.

`App\Enums\Role` defines the three valid roles, but the model does not cast `role` to the enum and the original users migration defaults to the legacy value `user`. Seeders and controllers always set a valid role, but the database default and enum are not fully aligned.

### 4.3 Middleware

- `RoleMiddleware`:
  - Redirects guests to login.
  - Logs out inactive users and redirects with an error.
  - Returns 403 when the authenticated role is not allowed.
- `EnsureUserIsActive`:
  - Logs out inactive users, invalidates the session, regenerates the CSRF token, and redirects to login.
- `SecurityHeaders`:
  - Generates a CSP nonce.
  - Shares the nonce with views.
  - Adds CSP, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, COOP, and CORP.
  - Adds HSTS on secure requests.
- `bootstrap/app.php` appends `SecurityHeaders` to the web group and aliases `role` and `active`.

### 4.4 Authorization Policies

| Policy | Main rules |
|---|---|
| `TaskPolicy` | Managers and employees can list. Managers can view all tasks, create tasks, and update general task fields. Employees can view only assigned tasks. Status changes are limited to the owning project manager or assigned employee. Admin denied. No `delete()` method. |
| `ProjectPolicy` | All roles can list. Admins view all. Managers own only their projects. Employees view only member projects. Managers can create; only the owning manager can update/delete/manage members. |
| `IssuePolicy` | All roles can list. Admins view all. Managers view issues in their projects. Employees view their reported issues. Only the owning project manager can resolve an open issue. |
| `RequestPolicy` | All roles can list. Viewing is limited to sender or recipient. Employees and managers can create. Reply/close rules depend on participant, previous reply, and closed status. |
| `CommentPolicy` | Owning project manager or assigned employee can create. Author or owning project manager can delete. |
| `UserPolicy` | Admin can list/create/update/delete users. Users can view/update themselves. Managers can view same-team users. Admin cannot delete themselves. |

Important: `TaskPolicy@update` allows **any manager** to update **any task**, not only tasks in projects they manage. This is broader than the project and status policies and is not covered by tests.

### 4.5 Notifications and Mail

Database notifications:

- `TaskAssigned` — Dev A.
- `TaskUpdated` — Dev A.
- `TaskBlocked` — Dev A.
- `RequestReplied` — Dev B.

Mail notifications:

- `EmployeeAccountCreatedNotification` — Dev B account administration.
- `VerifyEmailNotification` — shared authentication infrastructure.

Shared inbox behavior:

- Users see only their own notifications.
- Unread filter is supported.
- Read marks one notification as read and redirects to the related task/request/issue when accessible.
- Read-all marks only the current user's unread notifications.
- Delete removes only the current user's notification.
- Missing or unauthorized targets redirect back to the inbox with an error.
- Notification forms correctly use POST plus `@method('PATCH')` / `@method('DELETE')`.
- The topbar/navbar view composer provides unread count and the latest five notifications.

One dashboard defect remains: employee recent activity builds notification URLs with `route('notifications.read', ...)`, but that route only accepts PATCH; the dashboard renders the URL as a normal GET anchor.

### 4.6 Layouts, Navigation, and Frontend Assets

Shared UI:
- Admin layout template, navbar, topbar, sidebar, theme toggle, notification bell, AI launcher.
- Auth layout.
- Reusable Blade components for alerts, buttons, inputs, selects, textareas, passwords, avatars, stat cards, status badges, modals, and empty states.
- Bootstrap-based styling.
- `public/js/teamo.js`: theme persistence, system theme sync, password visibility toggles, password strength indicators, and UI behaviors.
- `public/js/dashboard.js`: Chart.js setup, dashboard charts, calendar integration helpers, and chart fallbacks.
- `public/js/assistant.js`: preview-only assistant frontend; the backend endpoint is not implemented.

### 4.7 Routing and Seeding

- `routes/web.php` centralizes role groups and business routes.
- `routes/auth.php` centralizes Breeze auth routes.
- Role groups protect admin, manager, and employee dashboards.
- Business routes generally use `auth`, `verified`, and `active`; role-specific routes add `role`.
- `DatabaseSeeder` calls only `TestUsersSeeder`.
- `TestUsersSeeder` creates verified, active test users:
  - `admin@test.com`
  - `manager@test.com`
  - `employee@test.com`
  - Password: `Password123!`
- `DemoDataSeeder` is empty.
- No demo projects/tasks/departments/teams are seeded by default.

### 4.8 Factories

Factories exist for users, departments, teams, projects, tasks, comments, issues, internal requests, request replies, task histories, AI conversations, and AI messages. They are used heavily by the test suite. Factories are shared test infrastructure even when the model belongs to Dev A or Dev B.

---

## 5. Security Analysis

### 5.1 Authentication and Session Security

- Session-based authentication is used.
- Passwords are hashed via the `hashed` cast and `Hash::make`.
- Login includes active-status enforcement.
- Login throttling is 5 attempts per email/IP key, then lockout.
- Password reset requests and token submissions are throttled.
- Logout invalidates the session and regenerates the CSRF token.
- Account deletion invalidates the session and regenerates the token.
- Password change regenerates the session.
- Email changes clear verification.
- Unverified users are currently allowed into the application according to tests, despite `MustVerifyEmail` and `verified` middleware being present. This is a policy inconsistency rather than a direct exploit.

### 5.2 Authorization Enforcement

Positive controls:

- Role middleware protects admin, manager, and employee route groups.
- Policies cover tasks, projects, issues, requests, comments, and users.
- Form Requests enforce some project-level authorization.
- Inactive users are blocked by middleware and login credentials.
- Employees cannot see other employees' tasks or projects.
- Managers cannot manage other managers' projects.
- Internal request participation is restricted to sender and recipient.
- Admins cannot resolve issues or change task status.

Concerns:

- `TaskPolicy@update` is too broad: any manager may edit any task.
- `TaskPolicy` has no `delete()` method, so task deletion is effectively disabled.
- Admins are denied task viewing, creating a mismatch with admin dashboard links.
- Department/team controllers rely only on route role middleware; they have no model-level policies.
- Manager access to all task records can expose task details across projects.
- No tests cover the broad manager task-update rule or admin task-access mismatch.

### 5.3 Input Validation

- Form Requests and inline validation cover task, project, comment, request, employee, department, team, profile, password, and account deletion inputs.
- Project assignment validates that the assignee is an active member of the selected project.
- Request recipients are validated by role, active status, and sender identity.
- Project names are unique per manager and ignore soft-deleted projects.
- Department/team names are unique.
- Employee email is unique and lowercased.
- Avatar upload validates image type and 2048 KB maximum.
- Blocked status requires a reason.
- Comment and request bodies have maximum lengths.
- No generic mass-assignment exposure was found; models use fillable attributes and controllers force sensitive fields such as role, creator, sender, and user ID.

### 5.4 Output and Injection Safety

- Blade escaped output is used for user content.
- Raw HTML usage for line breaks uses `{!! nl2br(e(...)) !!}` rather than unescaped user input.
- SQL queries use Eloquent, query builder bindings, or static `selectRaw` fragments; no user-controlled raw SQL fragments were found.
- Notification data is handled defensively, including type checks and safe fallbacks.
- Task history display formats values before output.

### 5.5 Security Headers and Transport

`SecurityHeaders` adds:

- Content-Security-Policy with nonce-based scripts.
- `default-src 'self'`.
- `object-src 'none'`.
- `frame-ancestors 'none'`.
- `base-uri 'self'`.
- `form-action 'self'`.
- CDN allowances for Bootstrap Icons, Chart.js, FullCalendar, and Google Fonts.
- `X-Content-Type-Options: nosniff`.
- `X-Frame-Options: DENY`.
- `Referrer-Policy: strict-origin-when-cross-origin`.
- `Permissions-Policy` disabling geolocation, microphone, camera, and payment.
- COOP and CORP.
- HSTS on HTTPS requests.
- `upgrade-insecure-requests` on HTTPS.
- Production forces HTTPS URLs.

### 5.6 File Upload Security

- Avatar uploads are validated as images.
- Allowed MIME extensions are jpg, jpeg, png, and webp.
- Maximum size is 2 MB.
- Files are stored on the public disk under `avatars`.
- Replaced and deleted avatars are removed from storage.
- Account deletion removes the avatar before deleting the account.

### 5.7 Key Security Recommendations

1. Restrict `TaskPolicy@update` to the owning project manager, or explicitly document cross-manager task editing.
2. Add `TaskPolicy@delete` or remove the delete route, controller path, and UI.
3. Decide whether admins may view tasks; if yes, update `TaskPolicy`; if no, remove admin task links.
4. Align the password policy with the UI claims.
5. Add a status-transition policy if the workflow requires controlled progression.
6. Add tests for authorization boundaries, especially cross-manager task editing and admin task access.
7. Normalize `admin/Departments` to lowercase for Linux compatibility.
8. Clarify whether email verification is intentionally optional.

---

## 6. Database and Relationships

### 6.1 Main Tables

| Table | Key columns | Notes |
|---|---|---|
| `users` | `name`, `email`, `password`, `email_verified_at`, `phone`, `avatar_path`, `role`, `is_active`, `team_id` | Role is a string; `user` is the legacy default in the original migration. Team is nullable with `nullOnDelete`. |
| `departments` | `name` | Unique name. |
| `teams` | `name`, `department_id` | Department nullable with `nullOnDelete`; name unique at controller validation level but not database-unique in the final schema. |
| `projects` | `name`, `description`, `manager_id`, `start_date`, `end_date`, `deleted_at` | Soft deletes. Manager nullable with `nullOnDelete`. |
| `tasks` | `title`, `description`, `project_id`, `assigned_to`, `created_by`, `status`, `blocked_reason`, `completed_at`, `priority`, `due_date`, `deleted_at` | Soft deletes. Project and user FKs use `nullOnDelete`. |
| `comments` | `task_id`, `user_id`, `body` | Task/user cascade on delete; body added later. |
| `issues` | `task_id`, `user_id`, `description`, `status`, `resolved_by`, `resolved_at` | Task cascade; reporter/resolver nullable. Legacy `pending` status is supported by enum helpers. |
| `internal_requests` | `sender_id`, `recipient_id`, `subject`, `message`, `status`, `deleted_at` | Soft deletes. Sender/recipient cascade. Status enum `open`, `answered`, `closed`. |
| `request_replies` | `internal_request_id`, `user_id`, `body` | Cascades with request/user. |
| `task_histories` | `task_id`, `user_id`, `action`, `field`, `old_value`, `new_value` | User nullable; task cascade. |
| `notifications` | UUID, type, morphs notifiable, data, read_at | Laravel database notifications. |
| `project_user` | `user_id`, `project_id` | Many-to-many with timestamps and unique pair. |
| `ai_conversations` | id, timestamps only | Skeletal; expected business columns are missing. |
| `ai_messages` | id, timestamps only | Skeletal; expected business columns are missing. |
| `produits` | id, timestamps only | Leftover scaffold table/model, unused by business flows. |

### 6.2 Relationship Map

- Department `hasMany` Team.
- Team `belongsTo` Department.
- Team `hasMany` User.
- User `belongsTo` Team.
- Project `belongsTo` manager (`User`).
- Project `hasMany` Task.
- Project `belongsToMany` User through `project_user`.
- User `belongsToMany` Project.
- User `hasMany` assigned tasks, created tasks, managed projects, comments, and sent requests.
- Task `belongsTo` Project, assignee (`User`), creator (`User`).
- Task `hasMany` comments, issues, histories.
- Comment `belongsTo` Task and author.
- Issue `belongsTo` Task, reporter (`user_id`), resolver (`resolved_by`).
- InternalRequest `belongsTo` sender and recipient; `hasMany` replies.
- RequestReply `belongsTo` InternalRequest and author.
- TaskHistory `belongsTo` Task and user.

### 6.3 Enums and Status Values

- `TaskStatus`: `todo`, `in_progress`, `blocked`, `done`.
- `TaskPriority`: `low`, `medium`, `high`, `urgent`.
- `IssueStatus`: `open`, `resolved`; `openValues()` includes legacy `pending`.
- `RequestStatus`: `open`, `answered`, `closed`.
- `Role`: `admin`, `manager`, `employee`.

`Task` does not cast status/priority to enums, so code frequently normalizes with `instanceof BackedEnum` checks. `InternalRequest` casts status to `RequestStatus`. `Issue` uses a custom status accessor.

### 6.4 Database Integrity Notes

- Project and task soft deletes preserve records.
- Soft-deleting a project does not automatically delete or reassign its tasks.
- Deleting a project can leave tasks whose project relation is hidden by the soft-delete scope.
- Detaching a project member does not change tasks assigned to that member.
- Deactivating an employee does not unassign their tasks.
- Foreign keys use cascade or null-on-delete depending on the table.
- `teams.name` is validated unique in the controller but the final migration does not add a database unique constraint for it.
- `users.role` has a legacy database default of `user`, which is not a valid `Role` enum case.

---

## 7. Tests and Verification

### 7.1 Execution Result

Command:

```bash
php artisan test --compact
```

Current result:

```text
195 passed, 804 assertions, 9.492 s
```

Environment:

- PHP `8.4.12`.
- Laravel `13.33.0`.
- PHPUnit `12.5.36`.
- SQLite `:memory:`.
- Array mail, array session, array cache, sync queue.

### 7.2 Test Suites

Unit tests:

- Encoding/UTF-8 integrity.
- Basic framework sanity.
- Task history formatting and action labels.

Feature tests by area:

| Area | Test files |
|---|---|
| Authentication | `tests/Feature/Auth/AuthenticationTest.php`, `EmailVerificationTest.php`, `PasswordConfirmationTest.php`, `PasswordResetTest.php`, `PasswordUpdateTest.php`, `RegistrationTest.php`, `LoginTest.php`, `DashboardAccessTest.php` |
| Profile/account | `ProfileTest.php` |
| Tasks | `TaskStatusUpdateTest.php`, `TaskAssignmentValidationTest.php`, `TaskHistoryDisplayTest.php` |
| Comments | `CommentTest.php` |
| Employee dashboard | `EmployeeDashboardTest.php` |
| Manager dashboard | `ManagerDashboardTest.php` |
| Admin dashboard | `AdminDashboardTest.php` |
| Projects | `ProjectTest.php` |
| Issues | `IssueTest.php` |
| Requests | `RequestTest.php` |
| Employees/admin | `EmployeeAccessTest.php`, `EmployeeAccountEmailTest.php` |
| Notifications | `NotificationTest.php` |
| Security | `SecurityHeadersTest.php` |
| Layout/components | `LayoutTest.php` |
| Assistant preview/access | `AssistantTest.php` |
| Model relations | `ModelRelationsTest.php` |
| End-to-end workflow | `WorkflowTest.php` |
| Misc | `ExampleTest.php` |

### 7.3 Strongly Covered Behavior

- Login, logout, inactive login rejection, registration, password reset, password confirmation, password update.
- Role dashboard redirects and access control.
- Profile updates, avatar upload/replacement/deletion, account deletion, password verification.
- Project policy matrix, project CRUD basics, member attach/detach validation, employee project visibility.
- Task assignment membership rules.
- Task status permissions, blocked reason validation, `completed_at` lifecycle.
- Blocking creates an issue; duplicate open issues are prevented; manager-only notification and resolution.
- Request sender/recipient rules, reply/close lifecycle, notification behavior.
- Comment authorization, validation, escaping, deletion.
- Employee, manager, and admin dashboard counts, period handling, scoping, chart data shape, zero-division safety.
- Notification inbox isolation, read/read-all/delete behavior, missing targets, badge count.
- Security headers and CSP nonce usage.
- Assistant route access and launcher rendering as a preview feature.
- End-to-end workflow from project creation through task completion and dashboards.

### 7.4 Coverage Gaps

- Task create/edit/delete authorization matrix.
- Task deletion because the policy method is missing.
- Cross-manager task viewing/editing and task creation in another manager's project.
- Admin task viewing and admin dashboard task links.
- Status transition graph and illegal transitions.
- Issue resolution effects on task status/blocked reason.
- Department CRUD validation, uniqueness, and deletion blockers.
- Team CRUD validation, uniqueness, and deletion blockers.
- Employee update, deactivate, reactivate, and project/task impact.
- Project soft-delete impact on tasks and member/task data.
- Detaching a member who still owns incomplete tasks.
- Calendar range clamping and invalid date boundaries beyond current checks.
- Unverified-user policy consistency and verification-email behavior.
- Password UI/server policy mismatch.
- Assistant backend, which does not exist yet.
- Linux case-sensitivity for the `admin/Departments` view directory.

---

## 8. Complete File Responsibility Table

Ownership codes:

- **A** — Dev A business responsibility.
- **B** — Dev B business responsibility.
- **S** — shared infrastructure/convention.
- **A/S** or **B/S** — primarily one owner, with shared infrastructure usage.
- **INC** — incomplete, skeletal, or effectively disabled.

### 8.1 Application PHP Files

| File | Owner | Responsibility |
|---|---|---|
| `app/Enums/Role.php` | S | Defines admin, manager, employee roles. |
| `app/Enums/TaskStatus.php` | A/S | Task status values and French labels. |
| `app/Enums/TaskPriority.php` | A/S | Task priority values and French labels. |
| `app/Enums/IssueStatus.php` | A/B | Issue status values, legacy pending support, open-value helper. |
| `app/Enums/RequestStatus.php` | B/S | Internal request status values and labels. |
| `app/Http/Controllers/Controller.php` | S | Base controller. |
| `app/Http/Controllers/TaskController.php` | A | Task list, create, store, show, edit, update, status update, delete path, history loading. |
| `app/Http/Controllers/CommentController.php` | A | Add/delete task comments. |
| `app/Http/Controllers/ProfileController.php` | A | Profile update, avatar, password, avatar deletion, account deletion. |
| `app/Http/Controllers/DashboardController.php` | A/B | Dispatches role dashboards; employee and manager calendar endpoints. |
| `app/Http/Controllers/ProjectController.php` | B | Project CRUD, scoping, progress, member attach/detach. |
| `app/Http/Controllers/IssueController.php` | B | Issue listing/filtering and resolution. |
| `app/Http/Controllers/RequestController.php` | B | Internal request index/create/store/show/reply/close. |
| `app/Http/Controllers/NotificationController.php` | S | Shared inbox, read, read-all, delete, target resolution. |
| `app/Http/Controllers/AssistantController.php` | INC | Returns preview view; no assistant backend. |
| `app/Http/Controllers/Admin/EmployeeController.php` | B | Employee list/create/store/show/edit/update/deactivate/reactivate and welcome email. |
| `app/Http/Controllers/Admin/DepartmentController.php` | B | Department CRUD with team-delete guard. |
| `app/Http/Controllers/Admin/TeamController.php` | B | Team CRUD with user-delete guard. |
| `app/Http/Controllers/Auth/AuthenticatedSessionController.php` | S | Login/logout. |
| `app/Http/Controllers/Auth/RegisteredUserController.php` | S | Registration as employee. |
| `app/Http/Controllers/Auth/PasswordResetLinkController.php` | S | Password reset request. |
| `app/Http/Controllers/Auth/NewPasswordController.php` | S | Password reset submission. |
| `app/Http/Controllers/Auth/PasswordController.php` | S | Authenticated password update. |
| `app/Http/Controllers/Auth/ConfirmablePasswordController.php` | S | Password confirmation. |
| `app/Http/Controllers/Auth/EmailVerificationPromptController.php` | S | Verification notice. |
| `app/Http/Controllers/Auth/EmailVerificationNotificationController.php` | S | Send verification notification. |
| `app/Http/Controllers/Auth/VerifyEmailController.php` | S | Verify signed email link. |
| `app/Http/Middleware/RoleMiddleware.php` | S | Role gate, guest redirect, inactive logout. |
| `app/Http/Middleware/EnsureUserIsActive.php` | S | Active-user enforcement and session invalidation. |
| `app/Http/Middleware/SecurityHeaders.php` | S | CSP nonce and global security headers. |
| `app/Http/Requests/StoreTaskRequest.php` | A | Task validation and project-member assignment rule. |
| `app/Http/Requests/UpdateTaskStatusRequest.php` | A | Status enum and blocked-reason validation. |
| `app/Http/Requests/StoreCommentRequest.php` | A | Comment body validation. |
| `app/Http/Requests/ProfileUpdateRequest.php` | A | Profile/avatar validation. |
| `app/Http/Requests/UpdatePasswordRequest.php` | A/S | Current-password and new-password validation. |
| `app/Http/Requests/DeleteAccountRequest.php` | A/S | Account-deletion password confirmation. |
| `app/Http/Requests/StoreProjectRequest.php` | B | Project creation authorization and validation. |
| `app/Http/Requests/UpdateProjectRequest.php` | B | Project update authorization and validation. |
| `app/Http/Requests/AttachProjectMemberRequest.php` | B | Member attach authorization and active-employee rule. |
| `app/Http/Requests/StoreRequestRequest.php` | B | Internal request sender/recipient validation. |
| `app/Http/Requests/Auth/LoginRequest.php` | S | Login credentials, active check, rate limiting. |
| `app/Models/User.php` | S | User identity, roles, activity, team, relations, avatar URL. |
| `app/Models/Task.php` | A | Task attributes, casts, project/assignee/creator/history/comment/issue relations. |
| `app/Models/Comment.php` | A | Comment relations and fillable body. |
| `app/Models/TaskHistory.php` | A | History storage, labels, value formatting, name-map priming. |
| `app/Models/Project.php` | B | Project attributes, soft deletes, manager/task/member relations. |
| `app/Models/Department.php` | B | Department name and team relation. |
| `app/Models/Team.php` | B | Team name, department, and user relations. |
| `app/Models/Issue.php` | A/B | Issue storage, status accessor, task/reporter/resolver relations. |
| `app/Models/InternalRequest.php` | B | Request storage, status cast, sender/recipient/replies relations. |
| `app/Models/RequestReply.php` | B | Request reply relation and content. |
| `app/Models/AiConversation.php` | INC | Empty model, no business relation/columns. |
| `app/Models/AiMessage.php` | INC | Empty model, no business relation/columns. |
| `app/Models/Produit.php` | INC | Unused scaffold model. |
| `app/Notifications/TaskAssigned.php` | A | Database notification for task assignment. |
| `app/Notifications/TaskUpdated.php` | A | Database notification for task changes. |
| `app/Notifications/TaskBlocked.php` | A | Database notification for blocked task and issue. |
| `app/Notifications/RequestReplied.php` | B | Database notification for request replies. |
| `app/Notifications/EmployeeAccountCreatedNotification.php` | B/S | Email notification with password-reset link for new employees. |
| `app/Notifications/VerifyEmailNotification.php` | S | Branded email verification notification. |
| `app/Observers/TaskObserver.php` | A | Records task creation, updates, deletion, and restoration history. |
| `app/Policies/TaskPolicy.php` | A | Task view/create/update/status authorization; missing delete. |
| `app/Policies/CommentPolicy.php` | A | Comment create/delete authorization. |
| `app/Policies/ProjectPolicy.php` | B | Project and member authorization. |
| `app/Policies/IssuePolicy.php` | B | Issue view/resolve authorization. |
| `app/Policies/RequestPolicy.php` | B | Request view/create/reply/close authorization. |
| `app/Policies/UserPolicy.php` | B/S | Admin employee administration and self/team viewing. |
| `app/Providers/AppServiceProvider.php` | S | Password defaults, HTTPS, observer, topbar notification composer. |
| `app/Services/DashboardService.php` | A/B/S | Employee, manager, and admin dashboard aggregation. |
| `app/Services/Assistant/AssistantService.php` | INC | Empty file; no assistant logic. |
| `app/Services/Assistant/Tools/GetMyTasksTool.php` | INC | Assistant tool placeholder. |
| `app/Services/Assistant/Tools/GetOpenRequestsTool.php` | INC | Assistant tool placeholder. |
| `app/Services/Assistant/Tools/GetProjectSummaryTool.php` | INC | Assistant tool placeholder. |
| `app/Services/Assistant/Tools/GetTeamWorkloadTool.php` | INC | Assistant tool placeholder. |

### 8.2 Blade Views and Frontend Assets

| File or group | Owner | Responsibility |
|---|---|---|
| `resources/views/layouts/admin/template.blade.php` | S/B | Main authenticated layout, assets, scripts, launcher. |
| `resources/views/layouts/admin/navbar.blade.php` | S/B | Role-aware navigation, unread badge. |
| `resources/views/layouts/admin/topbar.blade.php` | S/B | Topbar, notifications, theme/profile controls. |
| `resources/views/layouts/auth/template.blade.php` | S | Authentication layout. |
| `resources/views/components/*` | S | Shared alerts, buttons, inputs, avatars, badges, cards, modals, empty states. |
| `resources/views/components/form/*` | S | Form input/password/select/textarea/submit components. |
| `resources/views/auth/*` | S | Login, registration, password reset, confirmation, verification screens. |
| `resources/views/profile/edit.blade.php` and partials | A | Profile information, avatar, password, account deletion, preferences. |
| `resources/views/dashboard/employee.blade.php` | A | Employee dashboard and charts/calendar data. |
| `resources/views/dashboard/manager.blade.php` | B | Manager dashboard, project progress, workload, issues/requests. |
| `resources/views/dashboard/admin.blade.php` | B | Admin dashboard, accounts, departments, managers, alerts, activity. |
| `resources/views/dashboard.blade.php` | S | Legacy/general dashboard view. |
| `resources/views/home.blade.php`, `welcome.blade.php` | S | Generic landing views. |
| `resources/views/tasks/index.blade.php` | A | Task list, filters, pagination, delete forms. |
| `resources/views/tasks/create.blade.php` | A | Task creation form. |
| `resources/views/tasks/edit.blade.php` | A | Task edit form. |
| `resources/views/tasks/show.blade.php` | A | Task details, status, comments, history, issues, delete form. |
| `resources/views/projects/index.blade.php` | B | Project list with progress. |
| `resources/views/projects/create.blade.php` | B | Project creation form. |
| `resources/views/projects/edit.blade.php` | B | Project edit form. |
| `resources/views/projects/show.blade.php` | B | Project details, tasks, members, pending counts. |
| `resources/views/projects/_form.blade.php` | B | Shared project form fields. |
| `resources/views/issues/index.blade.php` | B | Issue list and resolution controls. |
| `resources/views/requests/index.blade.php` | B | Received/sent requests, status filter, pending count. |
| `resources/views/requests/create.blade.php` | B | New request form. |
| `resources/views/requests/show.blade.php` | B | Request thread, reply, close. |
| `resources/views/admin/employees/*` | B | Employee list, create, show, edit. |
| `resources/views/admin/teams/*` | B | Team list, create, show, edit. |
| `resources/views/admin/Departments/*` | B | Department list, create, show, edit; capital `D` is a Linux risk. |
| `resources/views/notifications/index.blade.php` | S | Notification inbox, filters, read/delete forms. |
| `resources/views/assistant/index.blade.php` | INC | Assistant preview shell; no backend. |
| `resources/views/emails/employee-account-created.blade.php` | B | Branded new-employee email. |
| `resources/views/emails/verify-email.blade.php` | S | Branded verification email. |
| `resources/views/emails/layout.blade.php` | S | Shared email layout. |
| `public/css/teamo.css` | S | Application theme and component styling. |
| `public/js/teamo.js` | S | Theme persistence, password toggles/strength, UI behavior. |
| `public/js/dashboard.js` | S | Chart.js setup and dashboard/calendar rendering helpers. |
| `public/js/assistant.js` | INC | Preview-only assistant frontend. |
| `resources/js/app.js` | S | Alpine bootstrap. |
| `resources/js/dashboard.js` | S/INC | Legacy/demo dashboard script; not the main public dashboard script. |
| `resources/js/assistant.js` | INC | Empty source file. |
| `public/assets/brand/*` | S | Brand logos and icons. |
| `public/build/*` | S | Generated Vite build output. |

### 8.3 Routes, Database, Seeders, Factories, Configuration, and Tests

| File or group | Owner | Responsibility |
|---|---|---|
| `routes/web.php` | S | Role groups, dashboards, task/project/comment/issue/request/notification/profile/assistant routes. |
| `routes/auth.php` | S | Login, registration, password reset, verification, confirmation routes. |
| `routes/console.php` | S | Artisan console route/command definitions. |
| `bootstrap/app.php` | S | Middleware aliases and web security-header append. |
| `bootstrap/providers.php` | S | Application providers. |
| `config/app.php` | S | App name, locale, timezone, URL, environment config. |
| `config/auth.php` | S | Authentication guards/providers/password broker. |
| `config/database.php` | S | SQLite/MySQL-aware connection config. |
| `config/mail.php` | S | Mail transport configuration. |
| `config/services.php` | S | Third-party service configuration. |
| `config/session.php` | S | Session driver and security settings. |
| `config/filesystems.php` | S | Public/avatar storage disks. |
| `config/logging.php` | S | Log channels. |
| `config/cache.php` | S | Cache stores. |
| `config/queue.php` | S | Queue connections. |
| `phpunit.xml` | S | Test environment: SQLite memory, array mail/session, sync queue. |
| `composer.json` | S | PHP dependencies, Laravel 13, PHPUnit, Pint. |
| `package.json` | S | Vite/Tailwind/Alpine frontend tooling. |
| `vite.config.js` | S | Vite build configuration. |
| `database/migrations/0001_01_01_000000_create_users_table.php` | S | Users, sessions, and password-reset tables. |
| `database/migrations/0001_01_01_000001_create_cache_table.php` | S | Cache and cache locks. |
| `database/migrations/0001_01_01_000002_create_jobs_table.php` | S | Jobs, job batches, failed jobs. |
| `database/migrations/2026_09_29_123346_create_produits_table.php` | INC | Unused scaffold table. |
| `database/migrations/2026_10_13_102049_create_departments_table.php` | B | Initial departments table. |
| `database/migrations/2026_10_13_102051_create_teams_table.php` | B | Initial teams table. |
| `database/migrations/2026_10_13_102052_create_projects_table.php` | B | Initial projects table. |
| `database/migrations/2026_10_13_102053_create_tasks_table.php` | A | Initial tasks table. |
| `database/migrations/2026_10_13_102054_create_comments_table.php` | A | Initial comments table. |
| `database/migrations/2026_10_13_102055_create_issues_table.php` | A/B | Initial issues table. |
| `database/migrations/2026_10_13_102056_create_task_histories_table.php` | A | Initial task histories table. |
| `database/migrations/2026_10_13_102056_create_internal_requests_table.php` | B | Internal requests. |
| `database/migrations/2026_10_13_102058_create_ai_conversations_table.php` | INC | Skeletal AI conversations table. |
| `database/migrations/2026_10_13_102059_create_ai_messages_table.php` | INC | Skeletal AI messages table. |
| `database/migrations/2026_10_13_102101_create_notifications_table.php` | S | Laravel database notifications. |
| `database/migrations/2026_10_13_102102_create_project_user_table.php` | B | Initial project membership pivot. |
| `database/migrations/2026_11_13_192644_add_role_and_is_active_to_users_table.php` | S/B | Role and active fields. |
| `database/migrations/2026_11_14_192836_add_name_to_departments_table.php` | B | Department name. |
| `database/migrations/2026_11_14_192843_add_name_and_department_id_to_teams_table.php` | B | Team name and department FK. |
| `database/migrations/2026_11_14_192847_add_phone_and_team_id_to_users_table.php` | S/B | User phone and team FK. |
| `database/migrations/2026_11_14_192851_add_project_details_to_projects_table.php` | B | Project name/description/manager/soft-delete details. |
| `database/migrations/2026_11_14_192901_add_task_details_to_tasks_table.php` | A | Task project/assignee/creator/title/status/priority/due date details. |
| `database/migrations/2026_11_14_192917_add_user_and_project_ids_to_project_user_table.php` | B | Finalize membership pivot keys. |
| `database/migrations/2026_11_15_100100_create_request_replies_table.php` | B | Request replies. |
| `database/migrations/2026_11_24_142647_add_deleted_at_to_tasks_table.php` | A | Task soft deletes. |
| `database/migrations/2026_11_24_150433_add_history_fields_to_task_histories_table.php` | A | History field/old/new values. |
| `database/migrations/2026_11_24_151903_add_blocked_reason_to_tasks_table.php` | A | Task blocked reason. |
| `database/migrations/2026_11_24_173237_add_avatar_path_to_users_table.php` | A/S | User avatar path. |
| `database/migrations/2026_11_24_184328_add_soft_deletes_to_projects_table.php` | B | Project soft deletes. |
| `database/migrations/2026_11_24_184331_add_dates_to_projects_table.php` | B | Project start/end dates. |
| `database/migrations/2026_11_27_191155_fix_issues_table_columns.php` | A/B | Issue column corrections. |
| `database/migrations/2026_11_28_132938_add_completed_at_to_tasks_table.php` | A | Task completion timestamp. |
| `database/migrations/2026_11_28_135214_add_issue_tracking_columns_to_issues_table.php` | B | Issue resolver/timestamp/status tracking. |
| `database/migrations/2026_11_28_140847_add_body_to_comments_table.php` | A | Comment body. |
| `database/seeders/DatabaseSeeder.php` | S | Calls only `TestUsersSeeder`. |
| `database/seeders/TestUsersSeeder.php` | S | Active, verified admin/manager/employee test accounts. |
| `database/seeders/DemoDataSeeder.php` | INC | Empty; no demo business data. |
| `database/factories/UserFactory.php` | S | User test data and states. |
| `database/factories/DepartmentFactory.php` | B/S | Department test data. |
| `database/factories/TeamFactory.php` | B/S | Team test data. |
| `database/factories/ProjectFactory.php` | B/S | Project test data. |
| `database/factories/TaskFactory.php` | A/S | Task test data and status/priority states. |
| `database/factories/CommentFactory.php` | A/S | Comment test data. |
| `database/factories/IssueFactory.php` | B/S | Issue test data. |
| `database/factories/InternalRequestFactory.php` | B/S | Internal request test data. |
| `database/factories/RequestReplyFactory.php` | B/S | Request reply test data. |
| `database/factories/TaskHistoryFactory.php` | A/S | History test data. |
| `database/factories/AiConversationFactory.php` | INC | Skeletal AI test data. |
| `database/factories/AiMessageFactory.php` | INC | Skeletal AI test data. |
| `tests/Unit/ExampleTest.php` | S | Framework sanity. |
| `tests/Unit/EncodingTest.php` | S | UTF-8/project encoding integrity. |
| `tests/Unit/Models/TaskHistoryTest.php` | A | History formatting and labels. |
| `tests/Feature/ExampleTest.php` | S | Basic application test. |
| `tests/Feature/Auth/AuthenticationTest.php` | S | Login/logout and active-user behavior. |
| `tests/Feature/Auth/EmailVerificationTest.php` | S | Verification behavior and unverified access. |
| `tests/Feature/Auth/PasswordConfirmationTest.php` | S | Password confirmation. |
| `tests/Feature/Auth/PasswordResetTest.php` | S | Reset link/token flow and throttling. |
| `tests/Feature/Auth/PasswordUpdateTest.php` | S | Authenticated password update. |
| `tests/Feature/Auth/RegistrationTest.php` | S | Employee registration and redirect. |
| `tests/Feature/DashboardAccessTest.php` | S | Role dashboard redirects/access. |
| `tests/Feature/LoginTest.php` | S | Login validation/throttling behavior. |
| `tests/Feature/ProfileTest.php` | A | Profile/avatar/password/account deletion/role immutability. |
| `tests/Feature/TaskStatusUpdateTest.php` | A | Status permissions, blocked reason, completion timestamp, issue creation. |
| `tests/Feature/TaskAssignmentValidationTest.php` | A | Project-member assignment rule. |
| `tests/Feature/TaskHistoryDisplayTest.php` | A | Task history display and deletion/restoration visibility. |
| `tests/Feature/CommentTest.php` | A | Comment authorization, validation, escaping, deletion. |
| `tests/Feature/EmployeeDashboardTest.php` | A | Employee dashboard counts, scoping, productivity, calendar. |
| `tests/Feature/ManagerDashboardTest.php` | B | Manager dashboard scoping, counts, issues/requests, calendar. |
| `tests/Feature/AdminDashboardTest.php` | B | Admin dashboard counts, distribution, alerts, activity. |
| `tests/Feature/ProjectTest.php` | B | Project policy matrix, CRUD, members, employee visibility. |
| `tests/Feature/IssueTest.php` | B | Issue visibility/filtering/resolution and task-blocking integration. |
| `tests/Feature/RequestTest.php` | B | Request validation, lifecycle, replies, close, notifications. |
| `tests/Feature/EmployeeAccessTest.php` | B | Admin-only employee administration boundaries. |
| `tests/Feature/EmployeeAccountEmailTest.php` | B | Welcome email success/failure behavior. |
| `tests/Feature/NotificationTest.php` | S | Notification isolation, read/read-all/delete, missing targets, badge. |
| `tests/Feature/SecurityHeadersTest.php` | S | CSP and security headers. |
| `tests/Feature/LayoutTest.php` | S | Shared layout/navigation/components. |
| `tests/Feature/AssistantTest.php` | INC | Assistant preview access and launcher rendering. |
| `tests/Feature/ModelRelationsTest.php` | S | Core Eloquent relationship coverage. |
| `tests/Feature/WorkflowTest.php` | A/B/S | End-to-end project, task, issue, completion, dashboard flow. |
| `tests/TestCase.php` | S | Base test case. |
| `public/index.php`, `artisan` | S | Entry points. |
| `.env`, `.env.example` | S | Runtime environment and documented defaults. |
| `AGENTS.md` | S | Repository working rules for agents. |

### 8.4 Git History and In-Code Ownership Evidence

This subsection is **secondary evidence only**. Commit labels often name one developer while touching cross-cutting behavior, and several labels assign business work to the wrong side of the requested split.

Observed examples from the current `git log`:

- `e5b1cf2 Etape 4 Dev B: updateStatus, signalements, commentaires` — the label says Dev B, but the implemented task status workflow, blocked-issue creation, and comments are classified as Dev A business responsibilities.
- `833e8ae Etape 5 Dev B: dashboard employe avance (Chart.js, FullCalendar)` — the label says Dev B, but the employee dashboard is classified as Dev A. This is the clearest label/ownership mismatch.
- `00af550 Etape 4 Dev B: notifications et cloche` — shared notification infrastructure plus Dev A task-notification triggers; not purely Dev B.
- `449c5c5 Etape 5 Dev B: dashboard admin` — aligns with Dev B admin dashboard.
- `71d95fd Etape 3 Dev B: demandes internes` — aligns with Dev B internal requests.
- `54c9d97 Teamo redesign + etape 2 Dev B (projets)` — mixes shared redesign with Dev B projects.
- `7a1b3a0 Historique de tâche lisible, règle d'assignation aux membres du projet` — aligns with Dev A task history and assignment rules.
- `f15c988 devA part1 done`, `5752e3e part2 A`, `2f82649 part 3 done devA`, `8b9ca73 part4 DevA` — align broadly with Dev A work.
- `27cc162 Dev B step 1: admin layout, components, dashboards, profile, models` — mixes Dev B admin work with shared layout/profile/models.
- `68c21eb assistant ia 1` — AI assistant, classified as incomplete.

Route comments, branch names, and controller placement are also not authoritative. Ownership in this document follows the business behavior described in Sections 2–4.

### 8.5 Shared File Ownership Caveats

- `DashboardService` is shared at the file level but has three distinct method-level owners: employee dashboard (A), manager dashboard (B), and admin dashboard (B).
- `Issue` is a boundary model: creation is triggered from the Dev A task status flow, while issue management/resolution is Dev B.
- `UserPolicy` primarily supports Dev B employee administration but is shared because it also governs self-service user access.
- `NotificationController` is shared infrastructure; the notification classes carry the business ownership.
- Email/account-creation infrastructure is shared technically but is triggered by Dev B employee administration.
- AI models, migrations, service, tools, JS, and views are grouped as incomplete rather than assigned.

---

## 9. Incomplete Features, Risks, and Recommendations

### 9.1 Severity Summary

| Priority | Issue | Impact | Recommendation |
|---|---|---|---|
| High | `TaskPolicy` has no `delete()` method while delete route/UI/controller exist | Task deletion is impossible; misleading UI | Add authorization and tests, or remove the delete path. |
| High | Any manager can update any task through `TaskPolicy@update` | Cross-project task tampering and data exposure | Restrict to the owning project manager or document/justify explicitly. |
| High | Admin has no task view permission but admin dashboard links to tasks | 403s and broken admin drill-down | Allow admin task viewing or remove those links/actions. |
| High | AI assistant backend is absent | The assistant preview appears functional but cannot answer | Finish backend or label/remove the preview clearly. |
| Medium | Dashboard recent-activity URLs use a PATCH route as a GET anchor | Broken notification navigation | Add a dedicated GET redirect route or render a form. |
| Medium | Password UI claims complexity that server does not enforce | Security expectations mismatch | Align validation with UI or simplify UI text. |
| Medium | Email verification is configured but not enforced in tests | Ambiguous account-security policy | Enforce consistently or document optional verification. |
| Medium | Project soft delete leaves tasks/member relationships logically orphaned | Hidden project data and confusing task views | Reassign/close/restrict deletion, or cascade/handle tasks explicitly. |
| Medium | Employee deactivation/detachment leaves assigned tasks untouched | Inactive users retain work; workload data can be stale | Reassign or flag affected tasks. |
| Medium | Resolving an issue does not unblock the task | Task may remain blocked after resolution | Define whether resolution should clear `blocked_reason`/status. |
| Medium | `admin/Departments` capital `D` | Deployment may fail on case-sensitive Linux | Rename to lowercase and update references. |
| Medium | No status transition graph | Tasks can jump between arbitrary statuses | Define allowed transitions if workflow requires them. |
| Low | Task-history action labels omit `status_changed`, `updated`, `deleted`, `restored` | Fallback label reduces readability | Extend `ACTION_LABELS` and tests. |
| Low | Department/team controllers lack model policies | Future routes could bypass route-level role checks | Add policies or document route-only enforcement. |
| Low | Team name uniqueness not enforced at database level | Concurrent requests could create duplicates | Add a unique constraint if required. |
| Low | Legacy `users.role` default is `user` | Direct inserts can create invalid roles | Change default to `employee` or enforce via model/migration. |
| Low | Legacy/duplicate task-history migration exists | Schema confusion for maintainers | Consolidate or document migration history. |
| Low | `DemoDataSeeder` is empty | No ready demo scenario | Add optional demo data or remove the empty seeder. |
| Low | Unused `Produit` scaffold | Dead code | Remove if truly unused. |

### 9.2 Dev A Incomplete Areas

1. **Task deletion:** route, controller, view, and Gate call exist, but the policy ability is missing.
2. **Task update authorization:** too broad across managers.
3. **Status transitions:** no state machine, no guard against reopening or skipping states.
4. **Task history labels:** incomplete mapping for some observer actions.
5. **Dashboard notification links:** recent activity uses notification read URLs as GET anchors.
6. **Manager cross-project task access:** needs explicit policy and tests.
7. **Task form project scoping:** task create/edit forms load all projects even though project policy limits manager visibility; verify this is intentional.
8. **Profile password messaging:** UI/server mismatch.
9. **Calendar boundaries:** current range cap and date checks are good, but boundary tests are limited.

### 9.3 Dev B Incomplete Areas

1. **Admin task drill-down:** dashboard activity links to task history, but admins cannot view tasks.
2. **Project deletion:** soft delete can strand tasks and member expectations.
3. **Member detachment:** active assigned tasks are not handled.
4. **Employee deactivation:** assigned tasks and project memberships remain.
5. **Issue resolution:** does not unblock tasks.
6. **Department/team authorization:** route-middleware only, no policies.
7. **Department/team deletion tests:** behavior exists but coverage is missing.
8. **Employee update/deactivate/reactivate tests:** behavior exists but coverage is missing.
9. **Opening a project by URL when soft-deleted:** relation scoping should be verified end-to-end.
10. **Welcome-email failure path:** account remains usable and warning is shown; confirm UX/security policy.

### 9.4 Shared and Cross-Cutting Risks

1. **Email verification ambiguity:** `MustVerifyEmail`, `verified` middleware, and tests allowing unverified dashboard access conflict.
2. **Password policy mismatch:** `Password::min(8)` versus uppercase/digit/symbol UI.
3. **Linux path case:** capital `Departments` directory.
4. **Legacy role default:** `user` is not a valid enum case.
5. **Team uniqueness:** validation-only uniqueness.
6. **Soft-delete semantics:** project/task/request soft deletes need consistent filtering and UI behavior.
7. **AI assistant:** frontend preview, route, empty service, empty source JS, skeletal models/migrations, and placeholder tools.
8. **Demo data:** empty seeder means fresh environments have only three users and no business scenario.
9. **Notification target accessibility:** links must respect the target policy for the receiving user.
10. **No automated coverage for deployment-specific path casing.**

### 9.5 Recommended Implementation Order

1. Fix high-risk authorization mismatches: task delete policy, manager update scope, admin task view.
2. Fix broken dashboard notification navigation.
3. Decide and enforce email-verification policy.
4. Align password policy with UI.
5. Define project/employee deactivation and task reassignment behavior.
6. Define issue-resolution and task-unblocking behavior.
7. Add missing tests for all authorization and lifecycle gaps.
8. Normalize the `Departments` path and role default.
9. Finish or clearly disable the AI assistant.
10. Add optional demo data if the application is meant to be evaluated without manual setup.

### 9.6 Documentation and Verification Recommendations

- Add regression tests before changing authorization or lifecycle behavior.
- Keep the file-responsibility table updated when routes/controllers move.
- Do not rely on commit labels for ownership; use implemented behavior and method-level responsibility.
- Re-run `php artisan test --compact` and `vendor/bin/pint --dirty --format agent` after any application change.
- Verify UI links against actual route methods, especially PATCH/DELETE actions rendered as anchors.
- Test on a case-sensitive Linux filesystem before deployment.

---

## 10. Final Summary

### 10.1 What Dev A Delivered

Dev A delivered the employee-facing task experience and the core task lifecycle:

- Task listing with role-scoped visibility and filters.
- Task creation, assignment validation, editing, and notification triggers.
- Status updates with blocked-reason handling, issue creation, completion timestamp, and manager notification.
- Comments with authorization, validation, escaping, and deletion.
- Task history with observer-based field tracking and readable formatting.
- Employee dashboard with counts, productivity, distributions, deadlines, workload, calendar, and recent activity.
- Profile/avatar/password/account self-service.
- Significant feature coverage in task, comment, history, dashboard, and profile tests.

The main Dev A gaps are task deletion authorization, over-broad manager task editing, missing status-transition rules, incomplete history labels, and broken dashboard notification links.

### 10.2 What Dev B Delivered

Dev B delivered the management and administration layer:

- Project CRUD with role-aware scoping, ownership rules, progress calculation, and member management.
- Manager dashboard with project/employee workload, issues, requests, completion metrics, and calendar.
- Admin dashboard with global metrics, account distributions, department grouping, manager performance, alerts, and recent activity.
- Department and team CRUD with deletion guards.
- Employee administration with welcome email, password-reset token, activation/deactivation, and self-deactivation protection.
- Issue listing/filtering and manager-only resolution.
- Internal requests with sender/recipient rules, lifecycle, replies, closing, and notifications.
- Strong policy and feature coverage for projects, dashboards, issues, requests, employee access, and account email.

The main Dev B gaps are admin task drill-down, project-deletion impact, member/employee deactivation side effects, issue-resolution/task-unblocking behavior, and missing department/team/employee lifecycle tests.

### 10.3 What Is Shared

Shared work includes authentication, the `User` model, roles, active-account enforcement, security middleware, policies infrastructure, layouts/navigation/components, routing, migrations, seeders/factories, notification inbox, security headers, and test infrastructure.

Shared risks are email-verification ambiguity, password-policy mismatch, Linux path casing, legacy role defaults, and soft-delete semantics.

### 10.4 Current Quality Assessment

Strengths:

- The application has a coherent role model and substantial feature coverage.
- Authorization is generally enforced at route, form-request, and policy layers.
- The task-to-issue-to-notification flow is implemented and tested.
- Dashboards are role-scoped and include zero-division and period validation handling.
- Security headers, CSRF, escaped output, bound SQL, avatar validation, and throttled authentication are present.
- The suite is green with **195 tests and 804 assertions**.

Weaknesses:

- Several authorization and lifecycle edge cases are inconsistent.
- Some implemented UI paths are non-functional or unreachable.
- The AI assistant is visibly present but functionally incomplete.
- Deployment portability issues remain.
- Test coverage does not yet protect several high-risk boundaries.

### 10.5 Bottom Line

The project is a functional Laravel workflow application with a clear A/B split in business behavior:

- **Dev A** owns the employee task journey, comments, history, task notifications, employee dashboard, and account self-service.
- **Dev B** owns projects, management/admin dashboards, departments/teams, employee administration, issues, and internal requests.
- **Shared** infrastructure supports both.

The most important next step is not adding new features but tightening authorization and lifecycle consistency around task deletion, manager task scope, admin task access, notification links, and deactivation/deletion side effects.




