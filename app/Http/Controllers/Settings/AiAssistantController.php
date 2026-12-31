<?php

namespace App\Http\Controllers\Settings;

use App\Helpers\AccountHelper;
use App\Http\Controllers\Controller;
use App\Services\AiAssistant\AiAssistantService;
use App\Services\AiAssistant\GeminiApiKey;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AiAssistantController extends Controller
{
    public function __construct(
        private AiAssistantService $assistant,
        private GeminiApiKey $apiKey,
    ) {
        $this->middleware(function ($request, $next) {
            if (! auth()->user()) {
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

    public function workspace(): View
    {
        return view('assistant.index');
    }

    public function history(): JsonResponse
    {
        return response()->json([
            'data' => $this->assistant->history(auth()->user()),
        ]);
    }

    public function store(): JsonResponse
    {
        return response()->json([
            'data' => $this->assistant->createConversation(auth()->user()),
        ]);
    }

    public function show(string $conversation): JsonResponse
    {
        return response()->json([
            'data' => $this->assistant->show(auth()->user(), $conversation),
        ]);
    }

    public function updateTitle(Request $request, string $conversation): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:60',
        ]);

        try {
            $data = $this->assistant->rename(auth()->user(), $conversation, $validated['title']);
        } catch (ModelNotFoundException $exception) {
            abort(404);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json(['data' => $data]);
    }

    public function destroy(string $conversation): JsonResponse
    {
        try {
            $data = $this->assistant->deleteConversation(auth()->user(), $conversation);
        } catch (ModelNotFoundException $exception) {
            abort(404);
        }

        return response()->json(['data' => $data]);
    }

    public function chat(Request $request): JsonResponse|StreamedResponse
    {
        $validated = $request->validate([
            'conversation_id' => 'required|uuid',
            'message' => 'required|string|max:8000',
            'message_id' => 'nullable|integer',
        ]);

        $messageId = isset($validated['message_id']) ? (int) $validated['message_id'] : null;

        if ($this->wantsStream($request)) {
            return $this->streamChat($validated['conversation_id'], $validated['message'], $messageId);
        }

        try {
            $data = $this->assistant->chat(auth()->user(), $validated['conversation_id'], $validated['message'], null, $messageId);
        } catch (ModelNotFoundException $exception) {
            abort(404);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        } catch (Throwable $exception) {
            return response()->json([
                'message' => trans('app.ai_assistant_failed'),
            ], 422);
        }

        return response()->json(['data' => $data]);
    }

    private function wantsStream(Request $request): bool
    {
        return $request->boolean('stream')
            || str_contains((string) $request->header('Accept'), 'text/event-stream');
    }

    private function streamChat(string $conversationId, string $message, ?int $messageId = null): StreamedResponse
    {
        $user = auth()->user();

        return response()->stream(function () use ($user, $conversationId, $message, $messageId) {
            ignore_user_abort(true);
            $this->prepareStream();

            try {
                $this->assistant->chat($user, $conversationId, $message, function (string $event, array $data) {
                    $this->emitStreamEvent($event, $data);
                }, $messageId);
            } catch (ModelNotFoundException $exception) {
                $this->emitStreamEvent('error', ['message' => trans('app.ai_assistant_failed')]);
            } catch (RuntimeException $exception) {
                $this->emitStreamEvent('error', ['message' => $exception->getMessage()]);
            } catch (Throwable $exception) {
                $this->emitStreamEvent('error', ['message' => trans('app.ai_assistant_failed')]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    private function prepareStream(): void
    {
        @ini_set('zlib.output_compression', '0');

        echo ": stream open\n\n";
        $this->flushStream();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function emitStreamEvent(string $event, array $data): void
    {
        echo 'event: '.$event."\n";
        echo 'data: '.json_encode($data)."\n\n";
        $this->flushStream();
    }

    private function flushStream(): void
    {
        if (ob_get_level() > 0) {
            ob_flush();
        }

        flush();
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
