<?php

namespace App\Http\Controllers\Settings;

use App\Helpers\AccountHelper;
use App\Http\Controllers\Controller;
use App\Services\AiAssistant\AiAssistantService;
use App\Services\AiAssistant\GeminiApiKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class AiAssistantController extends Controller
{
    public function __construct(
        private AiAssistantService $assistant,
        private GeminiApiKey $apiKey,
    ) {
        $this->middleware(function ($request, $next) {
            if (! auth()->user() || ! auth()->user()->admin) {
                abort(403);
            }

            return $next($request);
        });
    }

    public function settings(): View
    {
        return view('settings.ai.index', [
            'configured' => $this->apiKey->isConfigured(),
            'hasStoredKey' => $this->apiKey->hasStoredKey(),
            'accountHasLimitations' => AccountHelper::hasLimitations(auth()->user()->account),
        ]);
    }

    public function saveKey(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'gemini_api_key' => 'nullable|string|max:512',
            'clear_gemini_api_key' => 'nullable|boolean',
        ]);

        if ($request->boolean('clear_gemini_api_key')) {
            $this->apiKey->clear();
        } elseif (filled($validated['gemini_api_key'] ?? null)) {
            $this->apiKey->store(trim($validated['gemini_api_key']));
        }

        return redirect()
            ->route('settings.ai.settings')
            ->with('status', trans('settings.ai_assistant_saved'));
    }

    public function history(): JsonResponse
    {
        return response()->json([
            'data' => $this->assistant->history(auth()->user()),
        ]);
    }

    public function chat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => 'required|string|max:8000',
        ]);

        try {
            $data = $this->assistant->chat(auth()->user(), $validated['message']);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        } catch (Throwable $exception) {
            return response()->json([
                'message' => 'The assistant could not complete that request.',
            ], 422);
        }

        return response()->json(['data' => $data]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pending_action_id' => 'required|uuid',
        ]);

        try {
            $data = $this->assistant->confirm(auth()->user(), $validated['pending_action_id']);
        } catch (Throwable $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json(['data' => $data]);
    }

    public function cancel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pending_action_id' => 'required|uuid',
        ]);

        $data = $this->assistant->cancel(auth()->user(), $validated['pending_action_id']);

        return response()->json(['data' => $data]);
    }
}
