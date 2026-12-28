<?php

namespace Tests\Feature;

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
            ->assertJsonPath('data.messages.0.body', 'What can I help you today?');
    }

    public function test_chat_without_a_key_returns_a_configured_error()
    {
        config(['services.gemini.api_key' => null]);
        $this->signIn();
        $fake = new FakeGeminiClient;
        $fake->configured = false;
        $this->app->instance(GeminiClientInterface::class, $fake);

        $this->postJson(route('settings.ai.chat'), ['message' => 'Hello'])
            ->assertStatus(422)
            ->assertJson(['message' => 'The assistant is not configured.']);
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

        $this->getJson(route('settings.ai.history'))
            ->assertOk()
            ->assertJsonPath('data.messages.0.body', 'What can I help you today?');

        $response = $this->postJson(route('settings.ai.chat'), [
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

    public function test_chat_can_stream_the_assistant_reply()
    {
        $this->signIn();
        $this->fakeGemini([
            FakeGeminiClient::modelParts([
                ['text' => 'Hello from the stream.'],
            ]),
        ]);

        $response = $this->post(route('settings.ai.chat'), [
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

        $pendingId = $this->postJson(route('settings.ai.chat'), [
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
