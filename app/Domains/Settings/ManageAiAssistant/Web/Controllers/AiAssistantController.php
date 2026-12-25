<?php

namespace App\Domains\Settings\ManageAiAssistant\Web\Controllers;

use App\Domains\Settings\ManageAiAssistant\Services\AiAssistantService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;
use Throwable;

class AiAssistantController extends Controller
{
    public function __construct(private AiAssistantService $assistant) {}

    public function history(): JsonResponse
    {
        return response()->json([
            'data' => $this->assistant->history(Auth::user()),
        ]);
    }

    public function chat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => 'required|string|max:8000',
            'vault_id' => 'nullable|uuid',
        ]);

        try {
            $data = $this->assistant->chat(
                Auth::user(),
                $validated['message'],
                $validated['vault_id'] ?? null,
            );
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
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
            $data = $this->assistant->confirm(Auth::user(), $validated['pending_action_id']);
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

        $data = $this->assistant->cancel(Auth::user(), $validated['pending_action_id']);

        return response()->json(['data' => $data]);
    }
}
