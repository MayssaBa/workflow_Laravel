<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class AssistantController extends Controller
{
    /**
     * Display the AI assistant interface.
     *
     * The conversational backend (AssistantService + tools + Ollama) is not
     * wired yet. The view exposes a dedicated data endpoint attribute so the
     * frontend can be connected without further markup changes.
     */
    public function index(): View
    {
        return view('assistant.index');
    }
}
