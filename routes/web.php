<?php

use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Controllers\Admin\UserRoleController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IssueController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;

// ==========================================
// ADMINISTRATION
// ==========================================

Route::middleware(['auth', 'active', 'verified', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {

        Route::get('/dashboard', [DashboardController::class, 'show'])
            ->name('dashboard');

        // USER ROLE MANAGEMENT
        Route::get('/roles', [UserRoleController::class, 'index'])
            ->name('roles.index');

        Route::patch('/roles/{user}', [UserRoleController::class, 'update'])
            ->name('roles.update');

        Route::post('/employees/{employee}/activate', [EmployeeController::class, 'activate'])
            ->name('employees.activate');

        Route::delete('/employees/{employee}/permanent', [EmployeeController::class, 'permanentlyDelete'])
            ->name('employees.permanentlyDelete');

        Route::resource('employees', EmployeeController::class);

        Route::resource('departments', DepartmentController::class);

        Route::resource('teams', TeamController::class);
    });

// ==========================================
// MANAGER
// ==========================================

Route::middleware(['auth', 'active', 'verified', 'role:manager'])
    ->prefix('manager')
    ->name('manager.')
    ->group(function () {

        Route::get('/dashboard', [DashboardController::class, 'show'])
            ->name('dashboard');

        Route::get('/dashboard/calendar', [DashboardController::class, 'managerCalendar'])
            ->name('dashboard.calendar');
    });

// ==========================================
// EMPLOYEE
// ==========================================

Route::middleware(['auth', 'active', 'verified', 'role:employee'])
    ->prefix('employee')
    ->name('employee.')
    ->group(function () {

        Route::get('/dashboard', [DashboardController::class, 'show'])
            ->name('dashboard');
    });

// ==========================================
// PROJECTS
// ==========================================

Route::middleware(['auth', 'active', 'verified', 'role:manager'])->group(function () {

    Route::get('/projects/create', [ProjectController::class, 'create'])
        ->name('projects.create');

    Route::post('/projects', [ProjectController::class, 'store'])
        ->name('projects.store');

    Route::get('/projects/{project}/edit', [ProjectController::class, 'edit'])
        ->name('projects.edit');

    Route::put('/projects/{project}', [ProjectController::class, 'update'])
        ->name('projects.update');

    Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])
        ->name('projects.destroy');

    Route::post('/projects/{project}/members', [ProjectController::class, 'attachMember'])
        ->name('projects.members.store');

    Route::delete('/projects/{project}/members/{user}', [ProjectController::class, 'detachMember'])
        ->name('projects.members.destroy');
});

Route::middleware(['auth', 'active', 'verified', 'role:admin,manager,employee'])->group(function () {

    Route::get('/projects', [ProjectController::class, 'index'])
        ->name('projects.index');

    Route::get('/projects/{project}', [ProjectController::class, 'show'])
        ->name('projects.show');
});

// ==========================================
// HOME
// ==========================================

Route::get('/', function () {
    return redirect()->route('login');
});

// ==========================================
// DASHBOARD REDIRECTION
// ==========================================

Route::middleware(['auth', 'active', 'verified'])
    ->get('/dashboard', function () {

        $user = auth()->user();

        if ($user->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        if ($user->isManager()) {
            return redirect()->route('manager.dashboard');
        }

        return redirect()->route('employee.dashboard');

    })->name('dashboard');

// ==========================================
// TASKS
// ==========================================

Route::middleware(['auth', 'active', 'verified'])->group(function () {

    Route::resource('tasks', TaskController::class)
        ->only([
            'index',
            'create',
            'store',
            'show',
            'edit',
            'update',
            'destroy',
        ]);

    Route::patch('/tasks/{task}/status', [TaskController::class, 'updateStatus'])
        ->name('tasks.status.update');
});

// ==========================================
// USER PROFILE
// ==========================================

Route::middleware(['auth', 'active', 'verified'])->group(function () {

    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::patch('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])
        ->name('profile.password.update');

    Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar'])
        ->name('profile.avatar.destroy');

    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');
});

// ==========================================
// ISSUES
// ==========================================

Route::middleware(['auth', 'active', 'verified'])->group(function () {

    Route::get('/issues', [IssueController::class, 'index'])
        ->name('issues.index');

    Route::patch('/issues/{issue}/resolve', [IssueController::class, 'resolve'])
        ->name('issues.resolve');
});

// ==========================================
// COMMENTS
// ==========================================

Route::middleware(['auth', 'active', 'verified'])->group(function () {

    Route::post('/tasks/{task}/comments', [CommentController::class, 'store'])
        ->name('comments.store');

    Route::delete('/tasks/comments/{comment}', [CommentController::class, 'destroy'])
        ->name('comments.destroy');
});

// ==========================================
// NOTIFICATIONS
// ==========================================

Route::middleware(['auth', 'active', 'verified'])->group(function () {

    Route::get('/notifications', [NotificationController::class, 'index'])
        ->name('notifications.index');

    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'read'])
        ->name('notifications.read');

    Route::patch('/notifications/read-all', [NotificationController::class, 'readAll'])
        ->name('notifications.readAll');

    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])
        ->name('notifications.destroy');
});

// ==========================================
// EMPLOYEE CALENDAR
// ==========================================

Route::middleware(['auth', 'active', 'verified', 'role:employee'])->group(function () {

    Route::get('/dashboard/calendar', [DashboardController::class, 'employeeCalendar'])
        ->name('dashboard.calendar');
});

// ==========================================
// REQUESTS
// ==========================================

Route::middleware(['auth', 'active', 'verified'])->group(function () {

    Route::get('/requests', [RequestController::class, 'index'])
        ->name('requests.index');

    Route::get('/requests/create', [RequestController::class, 'create'])
        ->name('requests.create');

    Route::post('/requests', [RequestController::class, 'store'])
        ->name('requests.store');

    Route::get('/requests/{internal_request}/attachment', [RequestController::class, 'downloadAttachment'])
        ->name('requests.attachment');

    Route::get('/requests/{internal_request}', [RequestController::class, 'show'])
        ->name('requests.show');

    Route::post('/requests/{internal_request}/replies', [RequestController::class, 'reply'])
        ->name('requests.reply');

    Route::patch('/requests/{internal_request}/close', [RequestController::class, 'close'])
        ->name('requests.close');
});

// ==========================================
// AI ASSISTANT
// ==========================================

Route::middleware(['auth', 'active', 'verified'])->group(function () {

    Route::get('/assistant', [AssistantController::class, 'index'])
        ->name('assistant.index');

    Route::post('/assistant/messages', [AssistantController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('assistant.messages.store');
});

// ==========================================
// AUTHENTICATION ROUTES
// ==========================================

require __DIR__.'/auth.php';
