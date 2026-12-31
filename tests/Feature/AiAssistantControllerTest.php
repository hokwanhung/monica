<?php

namespace Tests\Feature;

use App\Models\Account\AiConversation;
use App\Models\Account\AiMessage;
use App\Services\AiAssistant\Gemini\GeminiClientInterface;
use Tests\FeatureTestCase;
use Tests\Support\FakeGeminiClient;

class AiAssistantControllerTest extends FeatureTestCase
{
    public function test_signed_in_user_can_use_the_assistant()
    {
        $user = $this->signIn();
        $user->admin = false;
        $user->save();

        $this->getJson(route('settings.ai.history'))
            ->assertOk()
            ->assertJsonPath('data.messages', [])
            ->assertJsonPath('data.conversation_id', null)
            ->assertJsonPath('data.conversations', [])
            ->assertJsonPath('data.usage.remaining_percent', 100);
    }

    public function test_it_creates_a_blank_conversation_without_a_greeting()
    {
        $this->signIn();

        $this->postJson(route('settings.ai.store'))
            ->assertOk()
            ->assertJsonPath('data.messages', [])
            ->assertJsonPath('data.usage.remaining_percent', 100);

        $this->assertDatabaseCount('ai_messages', 0);
        $this->assertDatabaseCount('ai_conversations', 1);

        $this->postJson(route('settings.ai.store'))
            ->assertOk()
            ->assertJsonPath('data.conversation_id', AiConversation::query()->value('id'));

        $this->assertDatabaseCount('ai_conversations', 1);
    }

    public function test_it_lists_conversations_and_loads_an_old_one_without_a_greeting()
    {
        $user = $this->signIn();
        $old = AiConversation::query()->create([
            'account_id' => $user->account_id,
            'user_id' => $user->id,
            'title' => 'Earlier chat',
            'gemini_contents' => [],
        ]);
        AiMessage::query()->create([
            'ai_conversation_id' => $old->id,
            'role' => 'assistant',
            'body' => 'What can I help you today?',
        ]);
        AiMessage::query()->create([
            'ai_conversation_id' => $old->id,
            'role' => 'user',
            'body' => 'Hello from before',
        ]);
        $latest = AiConversation::query()->create([
            'account_id' => $user->account_id,
            'user_id' => $user->id,
            'title' => 'Latest chat',
            'gemini_contents' => [],
        ]);
        AiMessage::query()->create([
            'ai_conversation_id' => $latest->id,
            'role' => 'user',
            'body' => 'Latest question',
        ]);
        $old->forceFill(['updated_at' => now()->subMinute()])->save();
        $latest->forceFill(['updated_at' => now()])->save();

        $this->getJson(route('settings.ai.history'))
            ->assertOk()
            ->assertJsonPath('data.conversation_id', $latest->id)
            ->assertJsonPath('data.messages.0.body', 'Latest question')
            ->assertJsonCount(2, 'data.conversations');

        $this->getJson(route('settings.ai.show', ['conversation' => $old->id]))
            ->assertOk()
            ->assertJsonPath('data.conversation_id', $old->id)
            ->assertJsonPath('data.messages.0.body', 'What can I help you today?')
            ->assertJsonPath('data.messages.1.body', 'Hello from before')
            ->assertJsonCount(2, 'data.messages');
    }

    public function test_chat_requires_a_conversation_id()
    {
        $this->signIn();
        $this->fakeGemini([
            FakeGeminiClient::modelParts([
                ['text' => 'Hello'],
            ]),
        ]);

        $this->postJson(route('settings.ai.chat'), ['message' => 'Hello'])
            ->assertStatus(422);
    }

    public function test_chat_without_a_key_returns_a_configured_error()
    {
        config(['services.gemini.api_key' => null]);
        $this->signIn();
        $fake = new FakeGeminiClient;
        $fake->configured = false;
        $this->app->instance(GeminiClientInterface::class, $fake);

        $conversationId = $this->postJson(route('settings.ai.store'))->json('data.conversation_id');

        $this->postJson(route('settings.ai.chat'), [
            'conversation_id' => $conversationId,
            'message' => 'Hello',
        ])
            ->assertStatus(422)
            ->assertJson(['message' => 'The assistant is not configured.']);
    }

    public function test_chat_renders_assistant_markdown_and_usage()
    {
        $this->signIn();
        $this->fakeGemini([
            FakeGeminiClient::modelParts([
                ['text' => 'The answer is **bold**.'],
            ], [
                'promptTokenCount' => 100000,
                'candidatesTokenCount' => 20000,
                'thoughtsTokenCount' => 16115,
                'totalTokenCount' => 136115,
            ]),
        ]);

        $conversationId = $this->postJson(route('settings.ai.store'))->json('data.conversation_id');

        $response = $this->postJson(route('settings.ai.chat'), [
            'conversation_id' => $conversationId,
            'message' => 'Please add Jane Doe',
        ])->assertOk();

        $this->assertSame('Please add Jane Doe', $response->json('data.messages.0.body'));
        $this->assertSame('The answer is **bold**.', $response->json('data.messages.1.body'));
        $this->assertStringContainsString('<strong>bold</strong>', (string) $response->json('data.messages.1.body_html'));
        $this->assertNull($response->json('data.messages.0.body_html'));
        $this->assertSame(136115, $response->json('data.usage.used'));
        $this->assertSame(1048576, $response->json('data.usage.limit'));
        $this->assertSame(87, $response->json('data.usage.remaining_percent'));
        $this->assertSame('Please add Jane Doe', $response->json('data.conversations.0.title'));
    }

    public function test_confirm_is_required_before_a_contact_is_created()
    {
        $user = $this->signIn();
        $this->fakeGemini([
            FakeGeminiClient::modelParts([
                [
                    'functionCall' => [
                        'name' => 'create_contact',
                        'args' => [
                            'step_id' => 'c1',
                            'first_name' => 'Jane',
                            'last_name' => 'Doe',
                            'summary' => 'Create contact Jane Doe',
                        ],
                    ],
                ],
            ]),
            FakeGeminiClient::modelParts([
                ['text' => 'I can create Jane Doe. Please confirm.'],
            ]),
        ]);

        $conversationId = $this->postJson(route('settings.ai.store'))
            ->assertOk()
            ->assertJsonPath('data.messages', [])
            ->json('data.conversation_id');

        $response = $this->postJson(route('settings.ai.chat'), [
            'conversation_id' => $conversationId,
            'message' => 'Please add Jane Doe',
        ])->assertOk();

        $this->assertDatabaseMissing('contacts', [
            'account_id' => $user->account_id,
            'first_name' => 'Jane',
            'last_name' => 'Doe',
        ]);

        $pendingId = $response->json('data.pending_action.id');
        $this->assertNotEmpty($pendingId);

        $this->postJson(route('settings.ai.confirm'), [
            'pending_action_id' => $pendingId,
        ])->assertOk();

        $this->assertDatabaseHas('contacts', [
            'account_id' => $user->account_id,
            'first_name' => 'Jane',
            'last_name' => 'Doe',
        ]);
    }

    public function test_signed_in_user_can_save_a_masked_gemini_key()
    {
        $this->signIn();

        $this->get(route('settings.ai.settings'))
            ->assertOk()
            ->assertSee('type="password"', false)
            ->assertDontSee('secret-gemini-key');

        $this->post(route('settings.ai.key'), [
            'gemini_api_key' => 'secret-gemini-key',
        ])->assertRedirect(route('settings.ai.settings'));

        $this->get(route('settings.ai.settings'))
            ->assertOk()
            ->assertDontSee('secret-gemini-key');

        $this->assertTrue(app(\App\Services\AiAssistant\GeminiApiKey::class)->isConfigured());
        $this->assertSame('secret-gemini-key', app(\App\Services\AiAssistant\GeminiApiKey::class)->get());
    }

    public function test_signed_in_user_can_open_assistant_settings()
    {
        $user = $this->signIn();
        $user->admin = false;
        $user->save();

        $this->get(route('settings.ai.settings'))
            ->assertOk()
            ->assertSee('type="password"', false);
    }

    public function test_signed_in_user_can_open_the_assistant_workspace()
    {
        $this->signIn();

        $this->get(route('assistant.index'))
            ->assertOk()
            ->assertSee(trans('app.ai_assistant_new_conversation'));
    }

    public function test_chat_can_stream_the_assistant_reply()
    {
        $this->signIn();
        $this->fakeGemini([
            FakeGeminiClient::modelParts([
                ['text' => 'Hello from the stream.'],
            ]),
        ]);

        $conversationId = $this->postJson(route('settings.ai.store'))->json('data.conversation_id');

        $response = $this->post(route('settings.ai.chat'), [
            'conversation_id' => $conversationId,
            'message' => 'Hello',
            'stream' => true,
        ], [
            'Accept' => 'text/event-stream',
        ]);

        $response->assertOk();
        $this->assertStringContainsString('text/event-stream', (string) $response->headers->get('content-type'));
        $stream = $response->streamedContent();
        $this->assertStringContainsString('event: delta', $stream);
        $this->assertStringContainsString('Hello from the stream.', $stream);
        $this->assertStringContainsString('event: done', $stream);
    }

    public function test_it_renames_a_conversation()
    {
        $this->signIn();
        $conversationId = $this->postJson(route('settings.ai.store'))->json('data.conversation_id');

        $this->patchJson(route('settings.ai.update', ['conversation' => $conversationId]), [
            'title' => 'Weekend plans',
        ])
            ->assertOk()
            ->assertJsonPath('data.conversations.0.title', 'Weekend plans');

        $this->assertDatabaseHas('ai_conversations', [
            'id' => $conversationId,
            'title' => 'Weekend plans',
        ]);
    }

    public function test_it_deletes_a_conversation_and_returns_remaining_history()
    {
        $user = $this->signIn();
        $keep = AiConversation::query()->create([
            'account_id' => $user->account_id,
            'user_id' => $user->id,
            'title' => 'Keep me',
            'gemini_contents' => [],
        ]);
        AiMessage::query()->create([
            'ai_conversation_id' => $keep->id,
            'role' => 'user',
            'body' => 'Still here',
        ]);
        $remove = AiConversation::query()->create([
            'account_id' => $user->account_id,
            'user_id' => $user->id,
            'title' => 'Remove me',
            'gemini_contents' => [],
        ]);
        AiMessage::query()->create([
            'ai_conversation_id' => $remove->id,
            'role' => 'user',
            'body' => 'Gone soon',
        ]);

        $this->deleteJson(route('settings.ai.destroy', ['conversation' => $remove->id]))
            ->assertOk()
            ->assertJsonPath('data.conversation_id', $keep->id)
            ->assertJsonCount(1, 'data.conversations');

        $this->assertDatabaseMissing('ai_conversations', ['id' => $remove->id]);
        $this->assertDatabaseMissing('ai_messages', ['ai_conversation_id' => $remove->id]);
    }

    public function test_editing_a_user_message_truncates_later_turns_and_replies()
    {
        $this->signIn();
        $this->fakeGemini([
            FakeGeminiClient::modelParts([
                ['text' => 'First reply'],
            ]),
            FakeGeminiClient::modelParts([
                ['text' => 'Second reply'],
            ]),
            FakeGeminiClient::modelParts([
                ['text' => 'Regenerated reply'],
            ]),
        ]);

        $conversationId = $this->postJson(route('settings.ai.store'))->json('data.conversation_id');
        $first = $this->postJson(route('settings.ai.chat'), [
            'conversation_id' => $conversationId,
            'message' => 'First question',
        ])->assertOk();
        $this->postJson(route('settings.ai.chat'), [
            'conversation_id' => $conversationId,
            'message' => 'Second question',
        ])->assertOk();

        $messageId = $first->json('data.messages.0.id');

        $response = $this->postJson(route('settings.ai.chat'), [
            'conversation_id' => $conversationId,
            'message' => 'Edited first question',
            'message_id' => $messageId,
        ])->assertOk();

        $this->assertSame('Edited first question', $response->json('data.messages.0.body'));
        $this->assertSame('Regenerated reply', $response->json('data.messages.1.body'));
        $this->assertCount(2, $response->json('data.messages'));
        $this->assertDatabaseMissing('ai_messages', ['body' => 'Second question']);
        $this->assertDatabaseMissing('ai_messages', ['body' => 'First reply']);
    }

    public function test_editing_an_assistant_message_is_rejected()
    {
        $this->signIn();
        $this->fakeGemini([
            FakeGeminiClient::modelParts([
                ['text' => 'Hello'],
            ]),
        ]);

        $conversationId = $this->postJson(route('settings.ai.store'))->json('data.conversation_id');
        $assistantId = $this->postJson(route('settings.ai.chat'), [
            'conversation_id' => $conversationId,
            'message' => 'Hi',
        ])->json('data.messages.1.id');

        $this->postJson(route('settings.ai.chat'), [
            'conversation_id' => $conversationId,
            'message' => 'Nope',
            'message_id' => $assistantId,
        ])->assertStatus(422);
    }

    public function test_editing_a_foreign_message_is_not_found()
    {
        $user = $this->signIn();
        $this->fakeGemini([
            FakeGeminiClient::modelParts([
                ['text' => 'Hello'],
            ]),
        ]);
        $conversationId = $this->postJson(route('settings.ai.store'))->json('data.conversation_id');
        $other = AiConversation::query()->create([
            'account_id' => $user->account_id,
            'user_id' => $user->id,
            'title' => 'Other',
            'gemini_contents' => [],
        ]);
        $foreign = AiMessage::query()->create([
            'ai_conversation_id' => $other->id,
            'role' => 'user',
            'body' => 'Not yours in this thread',
        ]);

        $this->postJson(route('settings.ai.chat'), [
            'conversation_id' => $conversationId,
            'message' => 'Nope',
            'message_id' => $foreign->id,
        ])->assertNotFound();
    }

    public function test_cancel_writes_nothing()
    {
        $user = $this->signIn();
        $this->fakeGemini([
            FakeGeminiClient::modelParts([
                [
                    'functionCall' => [
                        'name' => 'create_contact',
                        'args' => [
                            'first_name' => 'Paul',
                            'last_name' => 'Cancel',
                            'summary' => 'Create contact Paul Cancel',
                        ],
                    ],
                ],
            ]),
            FakeGeminiClient::modelParts([
                ['text' => 'Please confirm creating Paul Cancel.'],
            ]),
        ]);

        $conversationId = $this->postJson(route('settings.ai.store'))->json('data.conversation_id');

        $pendingId = $this->postJson(route('settings.ai.chat'), [
            'conversation_id' => $conversationId,
            'message' => 'Add Paul Cancel',
        ])->json('data.pending_action.id');

        $this->postJson(route('settings.ai.cancel'), [
            'pending_action_id' => $pendingId,
        ])->assertOk();

        $this->assertDatabaseMissing('contacts', [
            'account_id' => $user->account_id,
            'first_name' => 'Paul',
            'last_name' => 'Cancel',
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $responses
     */
    private function fakeGemini(array $responses): FakeGeminiClient
    {
        config(['services.gemini.api_key' => 'test-key']);
        $fake = new FakeGeminiClient;
        $fake->responses = $responses;
        $this->app->instance(GeminiClientInterface::class, $fake);

        return $fake;
    }
}
