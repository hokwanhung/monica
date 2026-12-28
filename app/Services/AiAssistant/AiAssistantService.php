<?php

namespace App\Services\AiAssistant;

use App\Models\Account\AiActionLog;
use App\Models\Account\AiConversation;
use App\Models\Account\AiMessage;
use App\Models\Account\AiPendingAction;
use App\Models\User\User;
use App\Services\AiAssistant\Gemini\GeminiClientInterface;
use App\Services\AiAssistant\Gemini\GeminiResponseParser;
use App\Services\AiAssistant\Tools\AiToolCatalog;
use App\Services\AiAssistant\Tools\AiToolRunner;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class AiAssistantService
{
    public function __construct(
        private GeminiClientInterface $gemini,
        private GeminiResponseParser $parser,
        private AiToolCatalog $catalog,
        private AiToolRunner $runner,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->gemini->isConfigured();
    }

    public function conversationFor(User $user): AiConversation
    {
        $conversation = AiConversation::query()
            ->where('user_id', $user->id)
            ->where('account_id', $user->account_id)
            ->latest()
            ->first();

        if ($conversation) {
            return $conversation;
        }

        $conversation = AiConversation::query()->create([
            'account_id' => $user->account_id,
            'user_id' => $user->id,
            'gemini_contents' => [],
        ]);

        AiMessage::query()->create([
            'ai_conversation_id' => $conversation->id,
            'role' => 'assistant',
            'body' => 'What can I help you today?',
        ]);

        return $conversation;
    }

    /**
     * @return array<string, mixed>
     */
    public function history(User $user): array
    {
        $conversation = $this->conversationFor($user);

        return $this->payload($conversation, $this->pendingFor($conversation));
    }

    /**
     * @return array<string, mixed>
     */
    public function chat(User $user, string $message, ?callable $emit = null): array
    {
        if (! $this->gemini->isConfigured()) {
            throw new RuntimeException('The assistant is not configured.');
        }

        $conversation = $this->conversationFor($user);

        AiMessage::query()->create([
            'ai_conversation_id' => $conversation->id,
            'role' => 'user',
            'body' => $message,
        ]);

        $contents = $conversation->gemini_contents ?? [];
        $contents[] = [
            'role' => 'user',
            'parts' => [
                ['text' => $message],
            ],
        ];

        $queued = [];
        $assistantText = '';

        if ($emit) {
            $emit('status', ['message' => trans('app.ai_assistant_thinking')]);
        }

        for ($round = 0; $round < 8; $round++) {
            $response = $this->gemini->generateStream(
                $contents,
                $this->catalog->declarations(),
                $this->systemInstruction($user),
                $emit ? function (string $delta) use ($emit) {
                    $emit('delta', ['text' => $delta]);
                } : null
            );
            $parsed = $this->parser->parse($response);

            if ($parsed['modelContent']) {
                $contents[] = $parsed['modelContent'];
            }

            if ($parsed['functionCalls'] === []) {
                $assistantText = $parsed['text'];
                break;
            }

            $functionResponses = [];
            foreach ($parsed['functionCalls'] as $call) {
                $functionResponses[] = $this->handleFunctionCall($call, $user, $queued);
            }

            $contents[] = [
                'role' => 'user',
                'parts' => $functionResponses,
            ];

            if ($parsed['text'] !== '') {
                $assistantText = $parsed['text'];
            }

            if ($emit) {
                $emit('status', ['message' => trans('app.ai_assistant_working')]);
            }
        }

        if ($assistantText === '') {
            $assistantText = $queued === []
                ? 'I need a bit more information before I can help with that.'
                : 'Please review the proposed changes and confirm if they look right.';
        }

        $conversation->gemini_contents = $contents;
        $conversation->save();

        AiMessage::query()->create([
            'ai_conversation_id' => $conversation->id,
            'role' => 'assistant',
            'body' => $assistantText,
        ]);

        $pending = null;
        if ($queued !== []) {
            $this->cancelPending($conversation);
            $pending = AiPendingAction::query()->create([
                'ai_conversation_id' => $conversation->id,
                'account_id' => $user->account_id,
                'user_id' => $user->id,
                'status' => AiPendingAction::STATUS_PENDING,
                'plan' => $queued,
                'summaries' => array_map(fn (array $step) => $step['summary'], $queued),
            ]);
        }

        $payload = $this->payload($conversation->fresh(['messages']) ?? $conversation, $pending);

        if ($emit) {
            $emit('done', ['data' => $payload]);
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function confirm(User $user, string $pendingActionId): array
    {
        $pending = AiPendingAction::query()
            ->where('id', $pendingActionId)
            ->where('user_id', $user->id)
            ->where('status', AiPendingAction::STATUS_PENDING)
            ->firstOrFail();

        $refs = [];
        $results = [];

        try {
            DB::transaction(function () use ($pending, $user, &$refs, &$results) {
                foreach ($pending->plan as $step) {
                    $tool = (string) ($step['tool'] ?? '');
                    $args = is_array($step['args'] ?? null) ? $step['args'] : [];
                    $result = $this->runner->runWrite($tool, $args, $user, $refs);
                    $stepId = (string) ($step['step_id'] ?? $tool);
                    $refs[$stepId] = $result;
                    $results[] = [
                        'tool' => $tool,
                        'result' => $result,
                    ];

                    AiActionLog::query()->create([
                        'ai_conversation_id' => $pending->ai_conversation_id,
                        'ai_pending_action_id' => $pending->id,
                        'user_id' => $user->id,
                        'tool' => $tool,
                        'arguments' => $args,
                        'result' => $result,
                        'status' => 'ok',
                    ]);
                }

                $pending->status = AiPendingAction::STATUS_CONFIRMED;
                $pending->save();
            });
        } catch (Throwable $exception) {
            $pending->status = AiPendingAction::STATUS_FAILED;
            $pending->save();

            AiActionLog::query()->create([
                'ai_conversation_id' => $pending->ai_conversation_id,
                'ai_pending_action_id' => $pending->id,
                'user_id' => $user->id,
                'tool' => 'confirm',
                'arguments' => ['pending_action_id' => $pending->id],
                'result' => null,
                'status' => 'failed',
                'error' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        $conversation = AiConversation::query()->findOrFail($pending->ai_conversation_id);
        AiMessage::query()->create([
            'ai_conversation_id' => $conversation->id,
            'role' => 'assistant',
            'body' => 'Done. I saved the confirmed changes.',
        ]);

        return array_merge($this->payload($conversation->fresh(['messages']) ?? $conversation, null), [
            'results' => $results,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function cancel(User $user, string $pendingActionId): array
    {
        $pending = AiPendingAction::query()
            ->where('id', $pendingActionId)
            ->where('user_id', $user->id)
            ->where('status', AiPendingAction::STATUS_PENDING)
            ->firstOrFail();

        $pending->status = AiPendingAction::STATUS_CANCELLED;
        $pending->save();

        $conversation = AiConversation::query()->findOrFail($pending->ai_conversation_id);
        AiMessage::query()->create([
            'ai_conversation_id' => $conversation->id,
            'role' => 'assistant',
            'body' => 'Cancelled. Nothing was changed.',
        ]);

        return $this->payload($conversation->fresh(['messages']) ?? $conversation, null);
    }

    /**
     * @param  array{name: string, args: array<string, mixed>, id: string|null}  $call
     * @param  array<int, array<string, mixed>>  $queued
     * @return array<string, mixed>
     */
    private function handleFunctionCall(array $call, User $user, array &$queued): array
    {
        $name = $call['name'];
        $args = $call['args'];

        try {
            if ($this->catalog->isWriteTool($name)) {
                $stepId = isset($args['step_id']) && is_string($args['step_id']) && $args['step_id'] !== ''
                    ? $args['step_id']
                    : 'step'.(count($queued) + 1);
                $queued[] = [
                    'step_id' => $stepId,
                    'tool' => $name,
                    'args' => $args,
                    'summary' => $this->runner->summarize($name, $args),
                ];
                $result = [
                    'queued' => true,
                    'step_id' => $stepId,
                    'message' => 'Queued for confirmation. Nothing has been saved yet.',
                ];
            } else {
                $result = $this->runner->runRead($name, $args, $user);
            }
        } catch (Throwable $exception) {
            $result = ['error' => $exception->getMessage()];
        }

        $functionResponse = [
            'name' => $name,
            'response' => $result,
        ];
        if ($call['id']) {
            $functionResponse['id'] = $call['id'];
        }

        return [
            'functionResponse' => $functionResponse,
        ];
    }

    private function pendingFor(AiConversation $conversation): ?AiPendingAction
    {
        return AiPendingAction::query()
            ->where('ai_conversation_id', $conversation->id)
            ->where('status', AiPendingAction::STATUS_PENDING)
            ->latest()
            ->first();
    }

    private function cancelPending(AiConversation $conversation): void
    {
        $conversation->pendingActions()
            ->where('status', AiPendingAction::STATUS_PENDING)
            ->update(['status' => AiPendingAction::STATUS_CANCELLED]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(AiConversation $conversation, ?AiPendingAction $pending): array
    {
        $conversation->loadMissing('messages');

        return [
            'configured' => $this->gemini->isConfigured(),
            'conversation_id' => $conversation->id,
            'messages' => AiMessage::query()
                ->where('ai_conversation_id', $conversation->id)
                ->orderBy('id')
                ->get()
                ->map(fn (AiMessage $message) => [
                    'id' => $message->id,
                    'role' => $message->role,
                    'body' => $message->body,
                ])->values()->all(),
            'pending_action' => $pending ? [
                'id' => $pending->id,
                'summaries' => $pending->summaries,
            ] : null,
        ];
    }

    private function systemInstruction(User $user): string
    {
        return <<<PROMPT
You are Monica's assistant. Speak clearly and briefly.
The signed-in user is {$user->email}.
This is Monica 4. Contacts belong to the account. There are no vaults.

Rules:
- Use read tools to inspect account data before proposing changes.
- Write tools only queue a plan. They never save until the user confirms in the UI.
- After queueing writes, tell the user exactly what will be created or changed and ask them to confirm.
- If a needed contact field type or tag is missing, queue creating that definition, then queue writing the value. Use step_id and contact_ref/type_ref so later steps can point at earlier ones.
- For duplicates, name both contacts. merge_contacts keeps keep_contact_id and deletes merge_contact_id after copying records.
- Do not invent IDs. Search first.
- Only the account slice returned by tools is available. Do not claim you can see the whole database.
PROMPT;
    }
}
