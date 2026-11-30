<?php

namespace App\Providers;

use App\Models\Task;
use App\Observers\TaskObserver;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Password::defaults(fn () => Password::min(8));

        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        Task::observe(TaskObserver::class);

        View::composer(['layouts.admin.topbar', 'layouts.admin.navbar'], function ($view): void {
            $user = Auth::user();

            if (! $user) {
                $view->with([
                    'unreadNotificationsCount' => 0,
                    'topbarNotifications' => collect(),
                ]);

                return;
            }

            $notifications = $user->notifications()
                ->latest()
                ->limit(5)
                ->get(['id', 'type', 'data', 'read_at', 'created_at']);

            $view->with([
                'unreadNotificationsCount' => $user->unreadNotifications()->count(),
                'topbarNotifications' => $notifications,
            ]);
        });
    }
}
