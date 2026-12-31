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
        private AiMarkdown $markdown,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->gemini->isConfigured();
    }

    /**
     * @return array<string, mixed>
     */
    public function history(User $user): array
    {
        $conversation = AiConversation::query()
            ->where('user_id', $user->id)
            ->where('account_id', $user->account_id)
            ->latest('updated_at')
            ->first();

        if (! $conversation) {
            return $this->emptyPayload($user);
        }

        return $this->payload($user, $conversation, $this->pendingFor($conversation));
    }

    /**
     * @return array<string, mixed>
     */
    public function createConversation(User $user): array
    {
        $conversation = $this->blankConversation($user) ?? AiConversation::query()->create([
            'account_id' => $user->account_id,
            'user_id' => $user->id,
            'title' => null,
            'gemini_contents' => [],
        ]);

        return $this->payload($user, $conversation, $this->pendingFor($conversation));
    }

    private function blankConversation(User $user): ?AiConversation
    {
        return AiConversation::query()
            ->where('user_id', $user->id)
            ->where('account_id', $user->account_id)
            ->whereDoesntHave('messages')
            ->latest('updated_at')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function show(User $user, string $conversationId): array
    {
        $conversation = $this->ownedConversation($user, $conversationId);

        return $this->payload($user, $conversation, $this->pendingFor($conversation));
    }

    /**
     * @return array<string, mixed>
     */
    public function rename(User $user, string $conversationId, string $title): array
    {
        $conversation = $this->ownedConversation($user, $conversationId);
        $title = trim($title);
        if ($title === '') {
            throw new RuntimeException('The conversation name cannot be empty.');
        }

        $conversation->title = $this->titleFrom($title);
        $conversation->save();

        return $this->payload($user, $conversation, $this->pendingFor($conversation));
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteConversation(User $user, string $conversationId): array
    {
        $conversation = $this->ownedConversation($user, $conversationId);
        $conversation->delete();

        return $this->history($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function chat(User $user, string $conversationId, string $message, ?callable $emit = null, ?int $messageId = null): array
    {
        if (! $this->gemini->isConfigured()) {
            throw new RuntimeException('The assistant is not configured.');
        }

        $conversation = $this->ownedConversation($user, $conversationId);

        if ($messageId) {
            $this->replaceUserMessage($conversation, $messageId, $message);
        } else {
            AiMessage::query()->create([
                'ai_conversation_id' => $conversation->id,
                'role' => 'user',
                'body' => $message,
            ]);
        }

        if (! filled($conversation->title)) {
            $conversation->title = $this->titleFrom($message);
        }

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
            $this->applyUsage($conversation, $parsed['usage']);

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

        $payload = $this->payload($user, $conversation->fresh(['messages']) ?? $conversation, $pending);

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

        return array_merge($this->payload($user, $conversation->fresh(['messages']) ?? $conversation, null), [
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

        return $this->payload($user, $conversation->fresh(['messages']) ?? $conversation, null);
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

    private function replaceUserMessage(AiConversation $conversation, int $messageId, string $message): void
    {
        $edited = AiMessage::query()
            ->where('id', $messageId)
            ->where('ai_conversation_id', $conversation->id)
            ->firstOrFail();

        if ($edited->role !== 'user') {
            throw new RuntimeException('Only user messages can be edited.');
        }

        AiMessage::query()
            ->where('ai_conversation_id', $conversation->id)
            ->where('id', '>', $edited->id)
            ->delete();

        $edited->body = $message;
        $edited->save();

        $this->cancelPending($conversation);
        $conversation->gemini_contents = $this->contentsFromMessages($conversation, $edited->id);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function contentsFromMessages(AiConversation $conversation, int $excludeMessageId): array
    {
        $contents = [];
        AiMessage::query()
            ->where('ai_conversation_id', $conversation->id)
            ->where('id', '!=', $excludeMessageId)
            ->orderBy('id')
            ->get()
            ->each(function (AiMessage $row) use (&$contents) {
                $contents[] = [
                    'role' => $row->role === 'assistant' ? 'model' : 'user',
                    'parts' => [
                        ['text' => $row->body],
                    ],
                ];
            });

        return $contents;
    }

    private function ownedConversation(User $user, string $conversationId): AiConversation
    {
        return AiConversation::query()
            ->where('id', $conversationId)
            ->where('user_id', $user->id)
            ->where('account_id', $user->account_id)
            ->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyPayload(User $user): array
    {
        return [
            'configured' => $this->gemini->isConfigured(),
            'conversations' => $this->conversationList($user),
            'conversation_id' => null,
            'messages' => [],
            'pending_action' => null,
            'usage' => $this->usagePayload(null),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(User $user, AiConversation $conversation, ?AiPendingAction $pending): array
    {
        $conversation->loadMissing('messages');

        return [
            'configured' => $this->gemini->isConfigured(),
            'conversations' => $this->conversationList($user),
            'conversation_id' => $conversation->id,
            'messages' => AiMessage::query()
                ->where('ai_conversation_id', $conversation->id)
                ->orderBy('id')
                ->get()
                ->map(fn (AiMessage $message) => [
                    'id' => $message->id,
                    'role' => $message->role,
                    'body' => $message->body,
                    'body_html' => $message->role === 'assistant' ? $this->markdown->toHtml($message->body) : null,
                ])->values()->all(),
            'pending_action' => $pending ? [
                'id' => $pending->id,
                'summaries' => $pending->summaries,
            ] : null,
            'usage' => $this->usagePayload($conversation),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function conversationList(User $user): array
    {
        return AiConversation::query()
            ->where('user_id', $user->id)
            ->where('account_id', $user->account_id)
            ->latest('updated_at')
            ->get(['id', 'title', 'updated_at'])
            ->map(fn (AiConversation $conversation) => [
                'id' => $conversation->id,
                'title' => $conversation->title,
                'updated_at' => optional($conversation->updated_at)->toIso8601String(),
            ])->values()->all();
    }

    /**
     * @param  array{prompt_token_count: int, candidates_token_count: int, thoughts_token_count: int, total_token_count: int}|null  $usage
     */
    private function applyUsage(AiConversation $conversation, ?array $usage): void
    {
        if ($usage === null) {
            return;
        }

        $conversation->prompt_token_count = $usage['prompt_token_count'];
        $conversation->candidates_token_count = $usage['candidates_token_count'];
        $conversation->thoughts_token_count = $usage['thoughts_token_count'];
        $conversation->total_token_count = $usage['total_token_count'];
    }

    /**
     * @return array{used: int, limit: int, remaining: int, remaining_percent: int}
     */
    private function usagePayload(?AiConversation $conversation): array
    {
        $limit = (int) config('services.gemini.context_window', 1048576);
        $used = $conversation ? (int) $conversation->total_token_count : 0;
        $remaining = max(0, $limit - $used);
        $percent = $limit > 0 ? (int) round(($remaining / $limit) * 100) : 100;

        return [
            'used' => $used,
            'limit' => $limit,
            'remaining' => $remaining,
            'remaining_percent' => $percent,
        ];
    }

    private function titleFrom(string $message): string
    {
        $line = trim((string) preg_replace('/\s+/u', ' ', $message));
        if (mb_strlen($line) <= 60) {
            return $line;
        }

        return rtrim(mb_substr($line, 0, 57)).'...';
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
