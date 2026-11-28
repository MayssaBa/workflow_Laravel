<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCommentRequest;
use App\Models\Comment;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class CommentController extends Controller
{
    public function store(StoreCommentRequest $request, Task $task): RedirectResponse
    {
        Gate::authorize('create', [Comment::class, $task]);

        $task->comments()->create([
            'user_id' => $request->user()->id,
            'body' => $request->validated('body'),
        ]);

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', 'Commentaire ajouté avec succès.');
    }

    public function destroy(Comment $comment): RedirectResponse
    {
        Gate::authorize('delete', $comment);

        $task = $comment->task;
        $comment->delete();

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', 'Commentaire supprimé avec succès.');
    }
}
