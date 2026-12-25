<?php

namespace Tests\Unit\Domains\Contact\ManageContact\Services;

use App\Domains\Contact\ManageContact\Services\MergeContacts;
use App\Models\Contact;
use App\Models\Note;
use App\Models\Vault;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MergeContactsTest extends TestCase
{
    use DatabaseTransactions;

    /** @test */
    public function it_copies_notes_and_deletes_the_duplicate(): void
    {
        $admin = $this->createAdministrator();
        $vault = $this->createVaultUser($admin, Vault::PERMISSION_EDIT);

        $keep = Contact::factory()->create([
            'vault_id' => $vault->id,
            'first_name' => 'Alex',
            'last_name' => 'Keep',
            'can_be_deleted' => true,
        ]);
        $duplicate = Contact::factory()->create([
            'vault_id' => $vault->id,
            'first_name' => 'Alex',
            'last_name' => 'Keep',
            'can_be_deleted' => true,
        ]);

        Note::factory()->create([
            'contact_id' => $duplicate->id,
            'vault_id' => $vault->id,
            'body' => 'Met at the library',
        ]);

        (new MergeContacts)->execute([
            'account_id' => $admin->account_id,
            'vault_id' => $vault->id,
            'author_id' => $admin->id,
            'keep_contact_id' => $keep->id,
            'merge_contact_id' => $duplicate->id,
        ]);

        $this->assertDatabaseHas('notes', [
            'contact_id' => $keep->id,
            'body' => 'Met at the library',
        ]);
        $this->assertSoftDeleted('contacts', [
            'id' => $duplicate->id,
        ]);
    }
}
