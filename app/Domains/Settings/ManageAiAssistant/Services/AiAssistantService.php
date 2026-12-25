<?php

namespace App\Domains\Settings\ManageAiAssistant\Services;

use App\Domains\Settings\ManageAiAssistant\Gemini\GeminiClientInterface;
use App\Domains\Settings\ManageAiAssistant\Gemini\GeminiResponseParser;
use App\Domains\Settings\ManageAiAssistant\Tools\AiToolCatalog;
use App\Domains\Settings\ManageAiAssistant\Tools\AiToolRunner;
use App\Models\AiActionLog;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiPendingAction;
use App\Models\User;
use App\Models\Vault;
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
    ) {}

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
            'body' => 'What can I help you today, administrator?',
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
    public function chat(User $user, string $message, ?string $vaultId): array
    {
        if (! $this->gemini->isConfigured()) {
            throw new RuntimeException('The assistant is not configured.');
        }

        $conversation = $this->conversationFor($user);
        $vault = $this->resolveVault($user, $vaultId, $conversation);
        if ($vault) {
            $conversation->vault_id = (string) $vault->id;
            $conversation->save();
        }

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

        for ($round = 0; $round < 8; $round++) {
            $response = $this->gemini->generate($contents, $this->catalog->declarations(), $this->systemInstruction($user, $vault));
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
                $functionResponses[] = $this->handleFunctionCall($call, $user, $vault, $queued);
            }

            $contents[] = [
                'role' => 'user',
                'parts' => $functionResponses,
            ];

            if ($parsed['text'] !== '') {
                $assistantText = $parsed['text'];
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
                'vault_id' => $vault?->id,
                'status' => AiPendingAction::STATUS_PENDING,
                'plan' => $queued,
                'summaries' => array_map(fn (array $step) => $step['summary'], $queued),
            ]);
        }

        return $this->payload($conversation->fresh(['messages']) ?? $conversation, $pending);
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

        $vault = $pending->vault_id
            ? $user->vaults()->where('vaults.id', $pending->vault_id)->first()
            : null;

        if ($vault === null) {
            throw new RuntimeException('Choose a vault before confirming these changes.');
        }

        $refs = [];
        $results = [];

        try {
            DB::transaction(function () use ($pending, $user, $vault, &$refs, &$results) {
                foreach ($pending->plan as $step) {
                    $tool = (string) ($step['tool'] ?? '');
                    $args = is_array($step['args'] ?? null) ? $step['args'] : [];
                    $result = $this->runner->runWrite($tool, $args, $user, $vault, $refs);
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
     * @param  list<array<string, mixed>>  $queued
     * @return array<string, mixed>
     */
    private function handleFunctionCall(array $call, User $user, ?Vault $vault, array &$queued): array
    {
        $name = $call['name'];
        $args = $call['args'];

        try {
            if ($this->catalog->isWriteTool($name)) {
                if ($vault === null) {
                    $result = ['error' => 'Choose a vault before proposing changes.'];
                } else {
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
                        'message' => 'Queued for administrator confirmation. Nothing has been saved yet.',
                    ];
                }
            } else {
                $result = $this->runner->runRead($name, $args, $user, $vault);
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

    private function resolveVault(User $user, ?string $vaultId, AiConversation $conversation): ?Vault
    {
        $id = $vaultId ?: $conversation->vault_id;
        if (! $id) {
            return null;
        }

        return $user->vaults()
            ->where('vaults.id', $id)
            ->wherePivot('permission', '<=', Vault::PERMISSION_EDIT)
            ->first();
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
            'vault_id' => $conversation->vault_id,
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

    private function systemInstruction(User $user, ?Vault $vault): string
    {
        $vaultLine = $vault
            ? 'The current vault is '.$vault->name.' ('.$vault->id.').'
            : 'No vault is selected. Call list_vaults and ask the administrator which vault to use before proposing writes.';

        return <<<PROMPT
You are Monica's administrator assistant. Speak clearly and briefly.
The administrator is {$user->email}.
{$vaultLine}

Rules:
- Use read tools to inspect vault data before proposing changes.
- Write tools only queue a plan. They never save until the administrator confirms in the UI.
- After queueing writes, tell the administrator exactly what will be created or changed and ask them to confirm.
- If a needed field, label, date type, life event type, or relationship type is missing, queue creating that definition with the same config the admin screens use, then queue writing the value. Use step_id and contact_ref/template_ref/type_ref/label_ref so later steps can point at earlier ones.
- New contact information types must use type IMPP or X-SOCIAL-PROFILE. Email and phone types already exist.
- For duplicates, name both contacts. merge_contacts keeps keep_contact_id and deletes merge_contact_id after copying records.
- Do not invent IDs. Search first.
- Only the vault slice returned by tools is available. Do not claim you can see the whole database.
PROMPT;
    }
}
