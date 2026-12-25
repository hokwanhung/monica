<?php

namespace Tests\Feature\Controllers\Settings;

use App\Domains\Settings\ManageAiAssistant\Gemini\GeminiClientInterface;
use App\Models\Contact;
use App\Models\Vault;
use App\Models\VaultQuickFactsTemplate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\FakeGeminiClient;
use Tests\TestCase;

class AiAssistantControllerTest extends TestCase
{
    use DatabaseTransactions;

    /** @test */
    public function non_admin_cannot_use_the_assistant(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)
            ->postJson(route('settings.ai.chat'), ['message' => 'Hello'])
            ->assertForbidden();
    }

    /** @test */
    public function chat_without_a_key_returns_a_configured_error(): void
    {
        config(['services.gemini.api_key' => null]);
        $admin = $this->createAdministrator();

        $this->actingAs($admin)
            ->postJson(route('settings.ai.chat'), ['message' => 'Hello'])
            ->assertStatus(422)
            ->assertJson(['message' => 'The assistant is not configured.']);
    }

    /** @test */
    public function confirm_is_required_before_a_contact_is_created(): void
    {
        $admin = $this->createAdministrator();
        $vault = $this->createVaultUser($admin, Vault::PERMISSION_EDIT);
        $fake = $this->fakeGemini([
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

        $this->actingAs($admin)
            ->getJson(route('settings.ai.history'))
            ->assertOk()
            ->assertJsonPath('data.messages.0.body', 'What can I help you today, administrator?');

        $response = $this->actingAs($admin)
            ->postJson(route('settings.ai.chat'), [
                'message' => 'Please add Jane Doe',
                'vault_id' => $vault->id,
            ])
            ->assertOk();

        $this->assertDatabaseMissing('contacts', [
            'vault_id' => $vault->id,
            'first_name' => 'Jane',
            'last_name' => 'Doe',
        ]);

        $pendingId = $response->json('data.pending_action.id');
        $this->assertNotEmpty($pendingId);

        $this->actingAs($admin)
            ->postJson(route('settings.ai.confirm'), [
                'pending_action_id' => $pendingId,
            ])
            ->assertOk();

        $this->assertDatabaseHas('contacts', [
            'vault_id' => $vault->id,
            'first_name' => 'Jane',
            'last_name' => 'Doe',
        ]);

        $this->assertTrue($fake->configured);
    }

    /** @test */
    public function cancel_writes_nothing(): void
    {
        $admin = $this->createAdministrator();
        $vault = $this->createVaultUser($admin, Vault::PERMISSION_EDIT);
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

        $pendingId = $this->actingAs($admin)
            ->postJson(route('settings.ai.chat'), [
                'message' => 'Add Paul Cancel',
                'vault_id' => $vault->id,
            ])
            ->json('data.pending_action.id');

        $this->actingAs($admin)
            ->postJson(route('settings.ai.cancel'), [
                'pending_action_id' => $pendingId,
            ])
            ->assertOk();

        $this->assertDatabaseMissing('contacts', [
            'vault_id' => $vault->id,
            'first_name' => 'Paul',
            'last_name' => 'Cancel',
        ]);
    }

    /** @test */
    public function missing_quick_fact_template_is_created_only_after_confirm(): void
    {
        $admin = $this->createAdministrator();
        $vault = $this->createVaultUser($admin, Vault::PERMISSION_EDIT);
        $contact = Contact::factory()->create([
            'vault_id' => $vault->id,
            'first_name' => 'Mina',
        ]);

        $this->fakeGemini([
            FakeGeminiClient::modelParts([
                [
                    'functionCall' => [
                        'name' => 'create_quick_fact_template',
                        'args' => [
                            'step_id' => 't1',
                            'label' => 'Favorite tea',
                            'summary' => 'Create quick fact field Favorite tea',
                        ],
                    ],
                ],
                [
                    'functionCall' => [
                        'name' => 'create_quick_fact',
                        'args' => [
                            'contact_id' => $contact->id,
                            'template_ref' => 't1',
                            'content' => 'Oolong',
                            'summary' => 'Set Favorite tea to Oolong',
                        ],
                    ],
                ],
            ]),
            FakeGeminiClient::modelParts([
                ['text' => 'Please confirm the new field and value.'],
            ]),
        ]);

        $pendingId = $this->actingAs($admin)
            ->postJson(route('settings.ai.chat'), [
                'message' => 'Mina likes oolong. Store that as favorite tea.',
                'vault_id' => $vault->id,
            ])
            ->json('data.pending_action.id');

        $this->assertDatabaseMissing('vault_quick_facts_templates', [
            'vault_id' => $vault->id,
            'label' => 'Favorite tea',
        ]);

        $this->actingAs($admin)
            ->postJson(route('settings.ai.confirm'), [
                'pending_action_id' => $pendingId,
            ])
            ->assertOk();

        $template = VaultQuickFactsTemplate::query()
            ->where('vault_id', $vault->id)
            ->where('label', 'Favorite tea')
            ->first();

        $this->assertNotNull($template);
        $this->assertDatabaseHas('quick_facts', [
            'contact_id' => $contact->id,
            'vault_quick_facts_template_id' => $template->id,
            'content' => 'Oolong',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $responses
     */
    private function fakeGemini(array $responses): FakeGeminiClient
    {
        $fake = new FakeGeminiClient;
        $fake->responses = $responses;
        $this->app->instance(GeminiClientInterface::class, $fake);

        return $fake;
    }
}
