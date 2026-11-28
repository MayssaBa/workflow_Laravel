<?php

namespace App\Http\Controllers;

use App\Models\InternalRequest;
use App\Models\Issue;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->string('filter')->toString() === 'unread' ? 'unread' : 'all';

        $query = $request->user()->notifications()->latest();

        if ($filter === 'unread') {
            $query->whereNull('read_at');
        }

        $notifications = $query->paginate(15)->withQueryString();

        return view('notifications.index', [
            'notifications' => $notifications,
            'filter' => $filter,
        ]);
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        /** @var DatabaseNotification $databaseNotification */
        $databaseNotification = $request->user()->notifications()->findOrFail($notification);

        if ($databaseNotification->read_at === null) {
            $databaseNotification->markAsRead();
        }

        $url = $this->resolveNotificationUrl($request, $databaseNotification);

        if ($url === null) {
            return redirect()
                ->route('notifications.index')
                ->with('error', 'L’élément lié à cette notification n’est plus accessible.');
        }

        return redirect()->to($url);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'Toutes les notifications ont été marquées comme lues.');
    }

    public function destroy(Request $request, string $notification): RedirectResponse
    {
        $databaseNotification = $request->user()->notifications()->findOrFail($notification);
        $databaseNotification->delete();

        return back()->with('success', 'Notification supprimée.');
    }

    private function resolveNotificationUrl(Request $request, DatabaseNotification $notification): ?string
    {
        $data = is_array($notification->data) ? $notification->data : [];

        if (isset($data['task_id'])) {
            $task = Task::query()->find($data['task_id']);
            if ($task && $request->user()->can('view', $task)) {
                return isset($data['url']) && is_string($data['url']) && $data['url'] !== ''
                    ? $data['url']
                    : route('tasks.show', $task);
            }

            return null;
        }

        if (isset($data['request_id'])) {
            $internalRequest = InternalRequest::query()->find($data['request_id']);
            if ($internalRequest && $request->user()->can('view', $internalRequest)) {
                return route('requests.show', $internalRequest);
            }

            return null;
        }

        if (isset($data['issue_id'])) {
            $issue = Issue::query()->with('task')->find($data['issue_id']);
            if ($issue && $request->user()->can('view', $issue) && $issue->task) {
                return route('tasks.show', $issue->task).'#task-issues';
            }

            return null;
        }

        if (isset($data['url']) && is_string($data['url']) && str_starts_with($data['url'], url('/'))) {
            return $data['url'];
        }

        return null;
    }
}
