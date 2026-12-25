<?php

namespace App\Domains\Settings\ManageAiAssistant\Tools;

class AiToolCatalog
{
    /**
     * @return list<string>
     */
    public function writeTools(): array
    {
        return [
            'create_contact',
            'update_contact',
            'create_note',
            'create_contact_information',
            'create_contact_information_type',
            'create_quick_fact_template',
            'create_quick_fact',
            'create_label',
            'assign_label',
            'remove_label',
            'create_reminder',
            'create_task',
            'create_relationship_type',
            'set_relationship',
            'create_important_date_type',
            'create_important_date',
            'create_life_event_type',
            'create_life_event',
            'merge_contacts',
        ];
    }

    public function isWriteTool(string $name): bool
    {
        return in_array($name, $this->writeTools(), true);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function declarations(): array
    {
        return array_merge($this->readDeclarations(), $this->writeDeclarations());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function readDeclarations(): array
    {
        return [
            $this->declaration('list_vaults', 'List vaults the administrator can edit.', []),
            $this->declaration('search_contacts', 'Search contacts in the current vault by name, email, or phone.', [
                'query' => ['type' => 'string', 'description' => 'Name, email, or phone fragment'],
            ], ['query']),
            $this->declaration('get_contact', 'Load one contact and the records attached to it.', [
                'contact_id' => ['type' => 'string', 'description' => 'Contact UUID'],
            ], ['contact_id']),
            $this->declaration('list_schema', 'List field types, labels, relationship types, date types, and life event types for the current vault.', []),
            $this->declaration('find_duplicate_contacts', 'Find likely duplicate contacts in the current vault by name, email, or phone.', []),
        ];
    }

    /**
     * @return list<array<string, mixed>>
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
                'summary' => ['type' => 'string', 'description' => 'Human sentence for the confirmation card'],
            ], ['first_name']),
            $this->declaration('update_contact', 'Queue updating a contact name. Does not save until confirmation.', [
                'contact_id' => ['type' => 'string'],
                'contact_ref' => ['type' => 'string'],
                'first_name' => ['type' => 'string'],
                'last_name' => ['type' => 'string'],
                'nickname' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['first_name']),
            $this->declaration('create_note', 'Queue adding a note to a contact.', [
                'contact_id' => ['type' => 'string'],
                'contact_ref' => ['type' => 'string'],
                'title' => ['type' => 'string'],
                'body' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['body']),
            $this->declaration('create_contact_information_type', 'Queue creating a missing contact information type. Use type IMPP or X-SOCIAL-PROFILE. Email and phone types already exist.', [
                'step_id' => ['type' => 'string'],
                'name' => ['type' => 'string'],
                'type' => ['type' => 'string', 'description' => 'IMPP or X-SOCIAL-PROFILE'],
                'protocol' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['name', 'type']),
            $this->declaration('create_contact_information', 'Queue adding a phone, email, or other contact information value.', [
                'contact_id' => ['type' => 'string'],
                'contact_ref' => ['type' => 'string'],
                'contact_information_type_id' => ['type' => 'integer'],
                'type_ref' => ['type' => 'string'],
                'data' => ['type' => 'string'],
                'kind' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['data']),
            $this->declaration('create_quick_fact_template', 'Queue creating a missing quick-fact label for the vault.', [
                'step_id' => ['type' => 'string'],
                'label' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['label']),
            $this->declaration('create_quick_fact', 'Queue adding a quick-fact value on a contact.', [
                'contact_id' => ['type' => 'string'],
                'contact_ref' => ['type' => 'string'],
                'vault_quick_facts_template_id' => ['type' => 'integer'],
                'template_ref' => ['type' => 'string'],
                'content' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['content']),
            $this->declaration('create_label', 'Queue creating a vault label.', [
                'step_id' => ['type' => 'string'],
                'name' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['name']),
            $this->declaration('assign_label', 'Queue assigning a label to a contact.', [
                'contact_id' => ['type' => 'string'],
                'contact_ref' => ['type' => 'string'],
                'label_id' => ['type' => 'integer'],
                'label_ref' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], []),
            $this->declaration('remove_label', 'Queue removing a label from a contact.', [
                'contact_id' => ['type' => 'string'],
                'contact_ref' => ['type' => 'string'],
                'label_id' => ['type' => 'integer'],
                'summary' => ['type' => 'string'],
            ], ['label_id']),
            $this->declaration('create_reminder', 'Queue creating a contact reminder. type is one_time, recurring_year, recurring_month, or recurring_day.', [
                'contact_id' => ['type' => 'string'],
                'contact_ref' => ['type' => 'string'],
                'label' => ['type' => 'string'],
                'type' => ['type' => 'string'],
                'day' => ['type' => 'integer'],
                'month' => ['type' => 'integer'],
                'year' => ['type' => 'integer'],
                'summary' => ['type' => 'string'],
            ], ['label', 'type']),
            $this->declaration('create_task', 'Queue creating a contact task.', [
                'contact_id' => ['type' => 'string'],
                'contact_ref' => ['type' => 'string'],
                'label' => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'due_at' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                'summary' => ['type' => 'string'],
            ], ['label']),
            $this->declaration('create_relationship_type', 'Queue creating a missing relationship type.', [
                'step_id' => ['type' => 'string'],
                'relationship_group_type_id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'name_reverse_relationship' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['relationship_group_type_id', 'name', 'name_reverse_relationship']),
            $this->declaration('set_relationship', 'Queue a relationship between two contacts.', [
                'contact_id' => ['type' => 'string'],
                'contact_ref' => ['type' => 'string'],
                'other_contact_id' => ['type' => 'string'],
                'other_contact_ref' => ['type' => 'string'],
                'relationship_type_id' => ['type' => 'integer'],
                'relationship_type_ref' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], []),
            $this->declaration('create_important_date_type', 'Queue creating a missing important date type.', [
                'step_id' => ['type' => 'string'],
                'label' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['label']),
            $this->declaration('create_important_date', 'Queue adding an important date to a contact.', [
                'contact_id' => ['type' => 'string'],
                'contact_ref' => ['type' => 'string'],
                'label' => ['type' => 'string'],
                'contact_important_date_type_id' => ['type' => 'integer'],
                'date_type_ref' => ['type' => 'string'],
                'day' => ['type' => 'integer'],
                'month' => ['type' => 'integer'],
                'year' => ['type' => 'integer'],
                'summary' => ['type' => 'string'],
            ], ['label']),
            $this->declaration('create_life_event_type', 'Queue creating a missing life event type in a category.', [
                'step_id' => ['type' => 'string'],
                'life_event_category_id' => ['type' => 'integer'],
                'label' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['life_event_category_id', 'label']),
            $this->declaration('create_life_event', 'Queue adding a life event. happened_at is YYYY-MM-DD.', [
                'contact_id' => ['type' => 'string'],
                'contact_ref' => ['type' => 'string'],
                'life_event_type_id' => ['type' => 'integer'],
                'life_event_type_ref' => ['type' => 'string'],
                'happened_at' => ['type' => 'string'],
                'summary_text' => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['happened_at']),
            $this->declaration('merge_contacts', 'Queue merging two contacts. The duplicate is deleted after its records are copied onto the kept contact.', [
                'keep_contact_id' => ['type' => 'string'],
                'merge_contact_id' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
            ], ['keep_contact_id', 'merge_contact_id']),
        ];
    }

    /**
     * @param  array<string, array<string, string>>  $properties
     * @param  list<string>  $required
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
