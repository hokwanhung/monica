<?php

namespace App\Services\AiAssistant\Tools;

class AiToolCatalog
{
    /**
     * @return array<int, string>
     */
    public function writeTools(): array
    {
        return [
            'create_contact',
            'update_contact',
            'create_note',
            'create_contact_field_type',
            'create_contact_field',
            'create_tag',
            'assign_tag',
            'create_reminder',
            'create_task',
            'set_relationship',
            'create_life_event',
            'merge_contacts',
        ];
    }

    public function isWriteTool(string $name): bool
    {
        return in_array($name, $this->writeTools(), true);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function declarations(): array
    {
        return array_merge($this->readDeclarations(), $this->writeDeclarations());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function readDeclarations(): array
    {
        return [
            $this->declaration('search_contacts', 'Search contacts in this account by name, email, or phone.', [
                'query' => ['type' => 'string', 'description' => 'Name, email, or phone fragment'],
            ], ['query']),
            $this->declaration('get_contact', 'Load one contact and the records attached to it.', [
                'contact_id' => ['type' => 'integer', 'description' => 'Contact id'],
            ], ['contact_id']),
            $this->declaration('list_schema', 'List contact field types, tags, relationship types, and life event types for this account.', []),
            $this->declaration('find_duplicate_contacts', 'Find likely duplicate contacts in this account by name, email, or phone.', []),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function writeDeclarations(): array
    {
        return [
            $this->declaration('create_contact', 'Queue creating a contact. Does not save until the administrator confirms.', [
                'step_id' => ['type' => 'string', 'description' => 'Short id used by later steps, for example c1'],
                'first_name' => ['type' => 'string'],
                'last_name' => ['type' => 'string'],
                'middle_name' => ['type' => 'string'],
                'nickname' => ['type' => 'string'],
                'email' => ['type' => 'string'],
                'summary' => ['type' => 'string', 'description' => 'Human sentence for the confirmation card'],
            ], ['first_name']),
            $this->declaration('update_contact', 'Queue updating a contact name. Does not save until confirmation.', [
                'contact_id' => ['type' => 'integer'],
                'contact_ref' => ['type' => 'string'],
                'first_name' => ['type' => 'string'],
                'last_name' => ['type' => 'string'],
                'nickname' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['first_name']),
            $this->declaration('create_note', 'Queue adding a note to a contact.', [
                'contact_id' => ['type' => 'integer'],
                'contact_ref' => ['type' => 'string'],
                'body' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['body']),
            $this->declaration('create_contact_field_type', 'Queue creating a missing contact field type, such as a social profile.', [
                'step_id' => ['type' => 'string'],
                'name' => ['type' => 'string'],
                'protocol' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['name']),
            $this->declaration('create_contact_field', 'Queue adding a phone, email, or other contact field value.', [
                'contact_id' => ['type' => 'integer'],
                'contact_ref' => ['type' => 'string'],
                'contact_field_type_id' => ['type' => 'integer'],
                'type_ref' => ['type' => 'string'],
                'data' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['data']),
            $this->declaration('create_tag', 'Queue creating a tag.', [
                'step_id' => ['type' => 'string'],
                'name' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['name']),
            $this->declaration('assign_tag', 'Queue assigning a tag to a contact. Creates the tag if it does not exist.', [
                'contact_id' => ['type' => 'integer'],
                'contact_ref' => ['type' => 'string'],
                'name' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['name']),
            $this->declaration('create_reminder', 'Queue creating a reminder. initial_date is YYYY-MM-DD. frequency_type is one_time, week, month, or year.', [
                'contact_id' => ['type' => 'integer'],
                'contact_ref' => ['type' => 'string'],
                'title' => ['type' => 'string'],
                'initial_date' => ['type' => 'string'],
                'frequency_type' => ['type' => 'string'],
                'frequency_number' => ['type' => 'integer'],
                'summary' => ['type' => 'string'],
            ], ['title', 'initial_date']),
            $this->declaration('create_task', 'Queue creating a task, optionally on a contact.', [
                'contact_id' => ['type' => 'integer'],
                'contact_ref' => ['type' => 'string'],
                'title' => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['title']),
            $this->declaration('set_relationship', 'Queue a relationship between two contacts using an existing relationship type.', [
                'contact_id' => ['type' => 'integer'],
                'contact_ref' => ['type' => 'string'],
                'other_contact_id' => ['type' => 'integer'],
                'other_contact_ref' => ['type' => 'string'],
                'relationship_type_id' => ['type' => 'integer'],
                'summary' => ['type' => 'string'],
            ], ['relationship_type_id']),
            $this->declaration('create_life_event', 'Queue adding a life event. happened_at is YYYY-MM-DD.', [
                'contact_id' => ['type' => 'integer'],
                'contact_ref' => ['type' => 'string'],
                'life_event_type_id' => ['type' => 'integer'],
                'happened_at' => ['type' => 'string'],
                'name' => ['type' => 'string'],
                'note' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['happened_at', 'life_event_type_id']),
            $this->declaration('merge_contacts', 'Queue merging two contacts. The duplicate is deleted after its records are copied onto the kept contact.', [
                'keep_contact_id' => ['type' => 'integer'],
                'merge_contact_id' => ['type' => 'integer'],
                'summary' => ['type' => 'string'],
            ], ['keep_contact_id', 'merge_contact_id']),
        ];
    }

    /**
     * @param  array<string, array<string, string>>  $properties
     * @param  array<int, string>  $required
     * @return array<string, mixed>
     */
    private function declaration(string $name, string $description, array $properties, array $required = []): array
    {
        $schema = [
            'type' => 'object',
            'properties' => $properties === [] ? new \stdClass : $properties,
        ];

        if ($required !== []) {
            $schema['required'] = $required;
        }

        return [
            'name' => $name,
            'description' => $description,
            'parameters' => $schema,
        ];
    }
}
