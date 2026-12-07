<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendAssistantMessageRequest;
use App\Models\User;
use App\Services\Assistant\AssistantService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

class AssistantController extends Controller
{
    public function __construct(private AssistantService $assistantService) {}

    /**
     * Affiche l'interface de l'assistant IA.
     */
    public function index(): View
    {
        return view('assistant.index');
    }

    /**
     * Traite un message de l'utilisateur et renvoie la réponse de l'assistant.
     */
    public function store(SendAssistantMessageRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $reply = $this->assistantService->reply(
            $user,
            (string) $request->input('message', ''),
        );

        return response()->json(['reply' => $reply]);
    }
}
