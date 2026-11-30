<?php

namespace App\Http\Controllers;

use App\Enums\IssueStatus;
use App\Models\Issue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class IssueController extends Controller
{
    /**
     * Display a listing of issues.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Issue::class);

        $user = auth()->user();
        $status = $request->string('status')->toString() === 'resolved' ? 'resolved' : 'open';

        $query = Issue::query()
            ->with([
                'task.project.manager',
                'task.assignee',
                'reporter',
                'resolver',
            ])
            ->whereHas('task.project')
            ->latest();

        if ($user->isManager()) {
            $query->whereHas('task.project', function ($projectQuery) use ($user): void {
                $projectQuery->where('manager_id', $user->id);
            });
        } elseif ($user->isEmployee()) {
            $query->where('user_id', $user->id);
        }

        if ($status === 'resolved') {
            $query->where('status', IssueStatus::RESOLVED->value);
        } else {
            $query->whereIn('status', IssueStatus::openValues());
        }

        $issues = $query->paginate(10)->withQueryString();

        return view('issues.index', compact('issues', 'status'));
    }

    public function resolve(Issue $issue): RedirectResponse
    {
        Gate::authorize('resolve', $issue);

        $issue->update([
            'status' => IssueStatus::RESOLVED,
            'resolved_by' => auth()->id(),
            'resolved_at' => now(),
        ]);

        return back()->with('success', 'Le signalement a été marqué comme résolu.');
    }
}
