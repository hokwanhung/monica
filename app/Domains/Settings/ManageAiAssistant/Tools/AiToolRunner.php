<?php

namespace App\Domains\Settings\ManageAiAssistant\Tools;

use App\Domains\Contact\ManageContact\Services\CreateContact;
use App\Domains\Contact\ManageContact\Services\MergeContacts;
use App\Domains\Contact\ManageContact\Services\UpdateContact;
use App\Domains\Contact\ManageContactImportantDates\Services\CreateContactImportantDate;
use App\Domains\Contact\ManageContactInformation\Services\CreateContactInformation;
use App\Domains\Contact\ManageLabels\Services\AssignLabel;
use App\Domains\Contact\ManageLabels\Services\RemoveLabel;
use App\Domains\Contact\ManageLifeEvents\Services\CreateLifeEvent;
use App\Domains\Contact\ManageLifeEvents\Services\CreateTimelineEvent;
use App\Domains\Contact\ManageNotes\Services\CreateNote;
use App\Domains\Contact\ManageQuickFacts\Services\CreateQuickFact;
use App\Domains\Contact\ManageRelationships\Services\SetRelationship;
use App\Domains\Contact\ManageReminders\Services\CreateContactReminder;
use App\Domains\Contact\ManageTasks\Services\CreateContactTask;
use App\Domains\Settings\ManageAiAssistant\Services\FindDuplicateContacts;
use App\Domains\Settings\ManageContactInformationTypes\Services\CreateContactInformationType;
use App\Domains\Settings\ManageRelationshipTypes\Services\CreateRelationshipType;
use App\Domains\Vault\ManageVaultImportantDateTypes\Services\CreateContactImportantDateType;
use App\Domains\Vault\ManageVaultSettings\Services\CreateLabel;
use App\Domains\Vault\ManageVaultSettings\Services\CreateLifeEventType;
use App\Domains\Vault\ManageVaultSettings\Services\CreateQuickFactTemplate;
use App\Models\Contact;
use App\Models\User;
use App\Models\Vault;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AiToolRunner
{
    public function __construct(
        private AiToolCatalog $catalog,
        private FindDuplicateContacts $findDuplicateContacts,
    ) {}

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    public function runRead(string $name, array $args, User $user, ?Vault $vault): array
    {
        return match ($name) {
            'list_vaults' => $this->listVaults($user),
            'search_contacts' => $this->searchContacts($this->requireVault($vault), (string) ($args['query'] ?? '')),
            'get_contact' => $this->getContact($this->requireVault($vault), (string) ($args['contact_id'] ?? '')),
            'list_schema' => $this->listSchema($user, $this->requireVault($vault)),
            'find_duplicate_contacts' => ['groups' => $this->findDuplicateContacts->execute($this->requireVault($vault))],
            default => throw new InvalidArgumentException('Unknown read tool: '.$name),
        };
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    public function runWrite(string $name, array $args, User $user, Vault $vault, array $refs): array
    {
        if (! $this->catalog->isWriteTool($name)) {
            throw new InvalidArgumentException('Unknown write tool: '.$name);
        }

        $base = [
            'account_id' => $user->account_id,
            'author_id' => $user->id,
            'vault_id' => $vault->id,
        ];

        return match ($name) {
            'create_contact' => $this->createContact($base, $args),
            'update_contact' => $this->updateContact($base, $args, $refs, $vault),
            'create_note' => $this->createNote($base, $args, $refs),
            'create_contact_information_type' => $this->createContactInformationType($user, $args),
            'create_contact_information' => $this->createContactInformation($base, $args, $refs),
            'create_quick_fact_template' => $this->createQuickFactTemplate($base, $args),
            'create_quick_fact' => $this->createQuickFact($base, $args, $refs),
            'create_label' => $this->createLabel($base, $args),
            'assign_label' => $this->assignLabel($base, $args, $refs),
            'remove_label' => $this->removeLabel($base, $args, $refs),
            'create_reminder' => $this->createReminder($base, $args, $refs),
            'create_task' => $this->createTask($base, $args, $refs),
            'create_relationship_type' => $this->createRelationshipType($user, $args),
            'set_relationship' => $this->setRelationship($base, $args, $refs),
            'create_important_date_type' => $this->createImportantDateType($base, $args),
            'create_important_date' => $this->createImportantDate($base, $args, $refs),
            'create_life_event_type' => $this->createLifeEventType($base, $args),
            'create_life_event' => $this->createLifeEvent($base, $args, $refs, $vault),
            'merge_contacts' => $this->mergeContacts($base, $args),
            default => throw new InvalidArgumentException('Unknown write tool: '.$name),
        };
    }

    /**
     * @param  array<string, mixed>  $args
     */
    public function summarize(string $name, array $args): string
    {
        if (isset($args['summary']) && is_string($args['summary']) && trim($args['summary']) !== '') {
            return trim($args['summary']);
        }

        return match ($name) {
            'create_contact' => 'Create contact '.trim(($args['first_name'] ?? '').' '.($args['last_name'] ?? '')),
            'update_contact' => 'Update contact '.($args['contact_id'] ?? $args['contact_ref'] ?? ''),
            'create_note' => 'Add a note',
            'create_contact_information_type' => 'Create contact information type '.($args['name'] ?? '').' ('.($args['type'] ?? '').')',
            'create_contact_information' => 'Add contact information: '.($args['data'] ?? ''),
            'create_quick_fact_template' => 'Create quick fact field '.($args['label'] ?? ''),
            'create_quick_fact' => 'Set quick fact: '.($args['content'] ?? ''),
            'create_label' => 'Create label '.($args['name'] ?? ''),
            'assign_label' => 'Assign a label',
            'remove_label' => 'Remove a label',
            'create_reminder' => 'Create reminder '.($args['label'] ?? ''),
            'create_task' => 'Create task '.($args['label'] ?? ''),
            'create_relationship_type' => 'Create relationship type '.($args['name'] ?? ''),
            'set_relationship' => 'Set a relationship',
            'create_important_date_type' => 'Create important date type '.($args['label'] ?? ''),
            'create_important_date' => 'Add important date '.($args['label'] ?? ''),
            'create_life_event_type' => 'Create life event type '.($args['label'] ?? ''),
            'create_life_event' => 'Add a life event',
            'merge_contacts' => 'Merge contact '.($args['merge_contact_id'] ?? '').' into '.($args['keep_contact_id'] ?? '').' and delete the duplicate',
            default => $name,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function listVaults(User $user): array
    {
        $vaults = $user->vaults()
            ->wherePivot('permission', '<=', Vault::PERMISSION_EDIT)
            ->get()
            ->map(fn (Vault $vault) => [
                'id' => $vault->id,
                'name' => $vault->name,
            ])
            ->values()
            ->all();

        return ['vaults' => $vaults];
    }

    /**
     * @return array<string, mixed>
     */
    private function searchContacts(Vault $vault, string $query): array
    {
        $like = '%'.$query.'%';
        $contacts = $vault->contacts()
            ->where(function ($builder) use ($like) {
                $builder->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('nickname', 'like', $like)
                    ->orWhereHas('contactInformations', function ($info) use ($like) {
                        $info->where('data', 'like', $like);
                    });
            })
            ->limit(20)
            ->get()
            ->map(fn (Contact $contact) => $this->contactSummary($contact))
            ->values()
            ->all();

        return ['contacts' => $contacts];
    }

    /**
     * @return array<string, mixed>
     */
    private function getContact(Vault $vault, string $contactId): array
    {
        $contact = $vault->contacts()
            ->with([
                'notes',
                'labels',
                'contactInformations.contactInformationType',
                'quickFacts',
                'reminders',
                'tasks',
                'importantDates',
            ])
            ->findOrFail($contactId);

        return [
            'contact' => array_merge($this->contactSummary($contact), [
                'notes' => $contact->notes->map(fn ($note) => [
                    'id' => $note->id,
                    'title' => $note->title,
                    'body' => Str::limit((string) $note->body, 400),
                ])->values()->all(),
                'labels' => $contact->labels->map(fn ($label) => [
                    'id' => $label->id,
                    'name' => $label->name,
                ])->values()->all(),
                'contact_information' => $contact->contactInformations->map(fn ($info) => [
                    'id' => $info->id,
                    'type_id' => $info->type_id,
                    'type' => $info->contactInformationType?->name,
                    'data' => $info->data,
                    'kind' => $info->kind,
                ])->values()->all(),
                'quick_facts' => $contact->quickFacts->map(fn ($fact) => [
                    'id' => $fact->id,
                    'template_id' => $fact->vault_quick_facts_template_id,
                    'content' => $fact->content,
                ])->values()->all(),
                'reminders' => $contact->reminders->map(fn ($reminder) => [
                    'id' => $reminder->id,
                    'label' => $reminder->label,
                    'type' => $reminder->type,
                ])->values()->all(),
                'tasks' => $contact->tasks->map(fn ($task) => [
                    'id' => $task->id,
                    'label' => $task->label,
                ])->values()->all(),
                'important_dates' => $contact->importantDates->map(fn ($date) => [
                    'id' => $date->id,
                    'label' => $date->label,
                    'day' => $date->day,
                    'month' => $date->month,
                    'year' => $date->year,
                ])->values()->all(),
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function listSchema(User $user, Vault $vault): array
    {
        $lifeEventTypes = [];
        foreach ($vault->lifeEventCategories()->with('lifeEventTypes')->get() as $category) {
            foreach ($category->lifeEventTypes as $type) {
                $lifeEventTypes[] = [
                    'id' => $type->id,
                    'label' => $type->label ?: (string) $type->label_translation_key,
                    'category_id' => $category->id,
                    'category' => $category->label ?: (string) $category->label_translation_key,
                ];
            }
        }

        $relationshipTypes = [];
        foreach ($user->account->relationshipGroupTypes()->with('types')->get() as $group) {
            foreach ($group->types as $type) {
                $relationshipTypes[] = [
                    'id' => $type->id,
                    'name' => $type->name,
                    'group_id' => $group->id,
                    'group' => $group->name,
                ];
            }
        }

        return [
            'contact_information_types' => $user->account->contactInformationTypes()->get()->map(fn ($type) => [
                'id' => $type->id,
                'name' => $type->name,
                'type' => $type->type,
                'protocol' => $type->protocol,
            ])->values()->all(),
            'quick_fact_templates' => $vault->quickFactsTemplateEntries()->get()->map(fn ($template) => [
                'id' => $template->id,
                'label' => $template->label ?: (string) $template->label_translation_key,
            ])->values()->all(),
            'labels' => $vault->labels()->get()->map(fn ($label) => [
                'id' => $label->id,
                'name' => $label->name,
            ])->values()->all(),
            'relationship_group_types' => $user->account->relationshipGroupTypes()->get()->map(fn ($group) => [
                'id' => $group->id,
                'name' => $group->name,
            ])->values()->all(),
            'relationship_types' => $relationshipTypes,
            'important_date_types' => $vault->contactImportantDateTypes()->get()->map(fn ($type) => [
                'id' => $type->id,
                'label' => $type->label ?: (string) $type->label_translation_key,
            ])->values()->all(),
            'life_event_categories' => $vault->lifeEventCategories()->get()->map(fn ($category) => [
                'id' => $category->id,
                'label' => $category->label ?: (string) $category->label_translation_key,
            ])->values()->all(),
            'life_event_types' => $lifeEventTypes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contactSummary(Contact $contact): array
    {
        return [
            'id' => $contact->id,
            'first_name' => $contact->first_name,
            'last_name' => $contact->last_name,
            'nickname' => $contact->nickname,
            'can_be_deleted' => (bool) $contact->can_be_deleted,
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function createContact(array $base, array $args): array
    {
        $contact = (new CreateContact)->execute(array_merge($base, [
            'first_name' => $args['first_name'] ?? null,
            'last_name' => $args['last_name'] ?? null,
            'middle_name' => $args['middle_name'] ?? null,
            'nickname' => $args['nickname'] ?? null,
            'listed' => true,
        ]));

        return ['id' => $contact->id, 'contact_id' => $contact->id];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function updateContact(array $base, array $args, array $refs, Vault $vault): array
    {
        $contactId = $this->resolveContactId($args, $refs);
        $contact = $vault->contacts()->findOrFail($contactId);

        $updated = (new UpdateContact)->execute(array_merge($base, [
            'contact_id' => $contact->id,
            'first_name' => $args['first_name'] ?? $contact->first_name,
            'last_name' => $args['last_name'] ?? $contact->last_name,
            'middle_name' => $contact->middle_name,
            'nickname' => $args['nickname'] ?? $contact->nickname,
            'maiden_name' => $contact->maiden_name,
            'gender_id' => $contact->gender_id,
            'pronoun_id' => $contact->pronoun_id,
            'prefix' => $contact->prefix,
            'suffix' => $contact->suffix,
        ]));

        return ['id' => $updated->id, 'contact_id' => $updated->id];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function createNote(array $base, array $args, array $refs): array
    {
        $note = (new CreateNote)->execute(array_merge($base, [
            'contact_id' => $this->resolveContactId($args, $refs),
            'title' => $args['title'] ?? null,
            'body' => $args['body'] ?? '',
        ]));

        return ['id' => $note->id];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function createContactInformationType(User $user, array $args): array
    {
        $type = (string) ($args['type'] ?? '');
        if (! in_array($type, ['IMPP', 'X-SOCIAL-PROFILE'], true)) {
            throw new InvalidArgumentException('New contact information types must use type IMPP or X-SOCIAL-PROFILE.');
        }

        $created = (new CreateContactInformationType)->execute([
            'account_id' => $user->account_id,
            'author_id' => $user->id,
            'name' => $args['name'] ?? '',
            'type' => $type,
            'protocol' => $args['protocol'] ?? null,
        ]);

        return ['id' => $created->id];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function createContactInformation(array $base, array $args, array $refs): array
    {
        $info = (new CreateContactInformation)->execute(array_merge($base, [
            'contact_id' => $this->resolveContactId($args, $refs),
            'contact_information_type_id' => $this->resolveInt($args, $refs, 'contact_information_type_id', 'type_ref'),
            'contact_information_kind' => $args['kind'] ?? null,
            'data' => $args['data'] ?? '',
        ]));

        return ['id' => $info->id];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function createQuickFactTemplate(array $base, array $args): array
    {
        $template = (new CreateQuickFactTemplate)->execute(array_merge($base, [
            'label' => $args['label'] ?? '',
        ]));

        return ['id' => $template->id];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function createQuickFact(array $base, array $args, array $refs): array
    {
        $fact = (new CreateQuickFact)->execute(array_merge($base, [
            'contact_id' => $this->resolveContactId($args, $refs),
            'vault_quick_facts_template_id' => $this->resolveInt($args, $refs, 'vault_quick_facts_template_id', 'template_ref'),
            'content' => $args['content'] ?? '',
        ]));

        return ['id' => $fact->id];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function createLabel(array $base, array $args): array
    {
        $label = (new CreateLabel)->execute(array_merge($base, [
            'name' => $args['name'] ?? '',
            'description' => null,
            'bg_color' => 'bg-neutral-200',
            'text_color' => 'text-neutral-800',
        ]));

        return ['id' => $label->id];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function assignLabel(array $base, array $args, array $refs): array
    {
        (new AssignLabel)->execute(array_merge($base, [
            'contact_id' => $this->resolveContactId($args, $refs),
            'label_id' => $this->resolveInt($args, $refs, 'label_id', 'label_ref'),
        ]));

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function removeLabel(array $base, array $args, array $refs): array
    {
        (new RemoveLabel)->execute(array_merge($base, [
            'contact_id' => $this->resolveContactId($args, $refs),
            'label_id' => (int) ($args['label_id'] ?? 0),
        ]));

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function createReminder(array $base, array $args, array $refs): array
    {
        $reminder = (new CreateContactReminder)->execute(array_merge($base, [
            'contact_id' => $this->resolveContactId($args, $refs),
            'label' => $args['label'] ?? '',
            'type' => $args['type'] ?? 'one_time',
            'day' => $args['day'] ?? null,
            'month' => $args['month'] ?? null,
            'year' => $args['year'] ?? null,
            'frequency_number' => $args['frequency_number'] ?? null,
        ]));

        return ['id' => $reminder->id];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function createTask(array $base, array $args, array $refs): array
    {
        $task = (new CreateContactTask)->execute(array_merge($base, [
            'contact_id' => $this->resolveContactId($args, $refs),
            'label' => $args['label'] ?? '',
            'description' => $args['description'] ?? null,
            'due_at' => $args['due_at'] ?? null,
        ]));

        return ['id' => $task->id];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function createRelationshipType(User $user, array $args): array
    {
        $type = (new CreateRelationshipType)->execute([
            'account_id' => $user->account_id,
            'author_id' => $user->id,
            'relationship_group_type_id' => (int) ($args['relationship_group_type_id'] ?? 0),
            'name' => $args['name'] ?? '',
            'name_reverse_relationship' => $args['name_reverse_relationship'] ?? '',
            'can_be_deleted' => true,
        ]);

        return ['id' => $type->id];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function setRelationship(array $base, array $args, array $refs): array
    {
        (new SetRelationship)->execute(array_merge($base, [
            'contact_id' => $this->resolveContactId($args, $refs),
            'other_contact_id' => $this->resolveId($args, $refs, 'other_contact_id', 'other_contact_ref'),
            'relationship_type_id' => $this->resolveInt($args, $refs, 'relationship_type_id', 'relationship_type_ref'),
        ]));

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function createImportantDateType(array $base, array $args): array
    {
        $type = (new CreateContactImportantDateType)->execute(array_merge($base, [
            'label' => $args['label'] ?? '',
            'can_be_deleted' => true,
        ]));

        return ['id' => $type->id];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function createImportantDate(array $base, array $args, array $refs): array
    {
        $date = (new CreateContactImportantDate)->execute(array_merge($base, [
            'contact_id' => $this->resolveContactId($args, $refs),
            'label' => $args['label'] ?? '',
            'contact_important_date_type_id' => $this->optionalInt($args, $refs, 'contact_important_date_type_id', 'date_type_ref'),
            'day' => $args['day'] ?? null,
            'month' => $args['month'] ?? null,
            'year' => $args['year'] ?? null,
        ]));

        return ['id' => $date->id];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function createLifeEventType(array $base, array $args): array
    {
        $type = (new CreateLifeEventType)->execute(array_merge($base, [
            'life_event_category_id' => (int) ($args['life_event_category_id'] ?? 0),
            'label' => $args['label'] ?? '',
            'can_be_deleted' => true,
        ]));

        return ['id' => $type->id];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function createLifeEvent(array $base, array $args, array $refs, Vault $vault): array
    {
        $contactId = $this->resolveContactId($args, $refs);
        $happenedAt = (string) ($args['happened_at'] ?? '');

        $timeline = (new CreateTimelineEvent)->execute(array_merge($base, [
            'label' => $args['summary_text'] ?? null,
            'started_at' => $happenedAt,
        ]));

        $event = (new CreateLifeEvent)->execute(array_merge($base, [
            'timeline_event_id' => $timeline->id,
            'life_event_type_id' => $this->resolveInt($args, $refs, 'life_event_type_id', 'life_event_type_ref'),
            'summary' => $args['summary_text'] ?? null,
            'description' => $args['description'] ?? null,
            'happened_at' => $happenedAt,
            'participant_ids' => [$contactId],
            'paid_by_contact_id' => null,
            'currency_id' => null,
        ]));

        return ['id' => $event->id, 'vault_id' => $vault->id];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function mergeContacts(array $base, array $args): array
    {
        $keep = (new MergeContacts)->execute(array_merge($base, [
            'keep_contact_id' => $args['keep_contact_id'] ?? '',
            'merge_contact_id' => $args['merge_contact_id'] ?? '',
        ]));

        return ['id' => $keep->id, 'contact_id' => $keep->id];
    }

    private function requireVault(?Vault $vault): Vault
    {
        if ($vault === null) {
            throw new InvalidArgumentException('Choose a vault before reading vault data.');
        }

        return $vault;
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     */
    private function resolveContactId(array $args, array $refs): string
    {
        return $this->resolveId($args, $refs, 'contact_id', 'contact_ref');
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     */
    private function resolveId(array $args, array $refs, string $idKey, string $refKey): string
    {
        if (! empty($args[$idKey]) && is_string($args[$idKey])) {
            return $args[$idKey];
        }

        $ref = $args[$refKey] ?? null;
        if (is_string($ref) && isset($refs[$ref])) {
            $value = $refs[$ref];
            if (is_array($value) && isset($value['contact_id'])) {
                return (string) $value['contact_id'];
            }
            if (is_array($value) && isset($value['id'])) {
                return (string) $value['id'];
            }
        }

        throw new InvalidArgumentException('Missing '.$idKey.' or '.$refKey.'.');
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     */
    private function resolveInt(array $args, array $refs, string $idKey, string $refKey): int
    {
        if (isset($args[$idKey]) && $args[$idKey] !== '') {
            return (int) $args[$idKey];
        }

        $ref = $args[$refKey] ?? null;
        if (is_string($ref) && isset($refs[$ref])) {
            $value = $refs[$ref];
            if (is_array($value) && isset($value['id'])) {
                return (int) $value['id'];
            }
        }

        throw new InvalidArgumentException('Missing '.$idKey.' or '.$refKey.'.');
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     */
    private function optionalInt(array $args, array $refs, string $idKey, string $refKey): ?int
    {
        try {
            return $this->resolveInt($args, $refs, $idKey, $refKey);
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
