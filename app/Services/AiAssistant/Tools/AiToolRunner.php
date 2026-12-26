<?php

namespace App\Services\AiAssistant\Tools;

use App\Models\Account\Account;
use App\Models\Contact\Contact;
use App\Models\Contact\ContactFieldType;
use App\Models\User\User;
use App\Services\AiAssistant\FindDuplicateContacts;
use App\Services\AiAssistant\MergeContacts;
use App\Services\Contact\Contact\CreateContact;
use App\Services\Contact\Contact\UpdateContact;
use App\Services\Contact\ContactField\CreateContactField;
use App\Services\Contact\LifeEvent\CreateLifeEvent;
use App\Services\Contact\Relationship\CreateRelationship;
use App\Services\Contact\Reminder\CreateReminder;
use App\Services\Contact\Tag\AssociateTag;
use App\Services\Contact\Tag\CreateTag;
use App\Services\Task\CreateTask;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AiToolRunner
{
    public function __construct(
        private AiToolCatalog $catalog,
        private FindDuplicateContacts $findDuplicateContacts,
    ) {
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    public function runRead(string $name, array $args, User $user): array
    {
        return match ($name) {
            'search_contacts' => $this->searchContacts($user->account, (string) ($args['query'] ?? '')),
            'get_contact' => $this->getContact($user->account, (int) ($args['contact_id'] ?? 0)),
            'list_schema' => $this->listSchema($user->account),
            'find_duplicate_contacts' => ['groups' => $this->findDuplicateContacts->execute($user->account)],
            default => throw new InvalidArgumentException('Unknown read tool: '.$name),
        };
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    public function runWrite(string $name, array $args, User $user, array $refs): array
    {
        if (! $this->catalog->isWriteTool($name)) {
            throw new InvalidArgumentException('Unknown write tool: '.$name);
        }

        return match ($name) {
            'create_contact' => $this->createContact($user, $args),
            'update_contact' => $this->updateContact($user, $args, $refs),
            'create_note' => $this->createNote($user, $args, $refs),
            'create_contact_field_type' => $this->createContactFieldType($user, $args),
            'create_contact_field' => $this->createContactField($user, $args, $refs),
            'create_tag' => $this->createTag($user, $args),
            'assign_tag' => $this->assignTag($user, $args, $refs),
            'create_reminder' => $this->createReminder($user, $args, $refs),
            'create_task' => $this->createTask($user, $args, $refs),
            'set_relationship' => $this->setRelationship($user, $args, $refs),
            'create_life_event' => $this->createLifeEvent($user, $args, $refs),
            'merge_contacts' => $this->mergeContacts($user, $args),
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
            'create_contact_field_type' => 'Create contact field type '.($args['name'] ?? ''),
            'create_contact_field' => 'Add contact field: '.($args['data'] ?? ''),
            'create_tag' => 'Create tag '.($args['name'] ?? ''),
            'assign_tag' => 'Assign tag '.($args['name'] ?? ''),
            'create_reminder' => 'Create reminder '.($args['title'] ?? ''),
            'create_task' => 'Create task '.($args['title'] ?? ''),
            'set_relationship' => 'Set a relationship',
            'create_life_event' => 'Add a life event',
            'merge_contacts' => 'Merge contact '.($args['merge_contact_id'] ?? '').' into '.($args['keep_contact_id'] ?? '').' and delete the duplicate',
            default => $name,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function searchContacts(Account $account, string $query): array
    {
        $like = '%'.$query.'%';
        $contacts = $account->allContacts()
            ->where(function ($builder) use ($like) {
                $builder->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('nickname', 'like', $like)
                    ->orWhereHas('contactFields', function ($field) use ($like) {
                        $field->where('data', 'like', $like);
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
    private function getContact(Account $account, int $contactId): array
    {
        $contact = $account->allContacts()
            ->with([
                'notes',
                'tags',
                'contactFields.contactFieldType',
                'reminders',
                'tasks',
                'lifeEvents',
            ])
            ->findOrFail($contactId);

        return [
            'contact' => array_merge($this->contactSummary($contact), [
                'notes' => $contact->notes->map(fn ($note) => [
                    'id' => $note->id,
                    'body' => Str::limit((string) $note->body, 400),
                ])->values()->all(),
                'tags' => $contact->tags->map(fn ($tag) => [
                    'id' => $tag->id,
                    'name' => $tag->name,
                ])->values()->all(),
                'contact_fields' => $contact->contactFields->map(fn ($field) => [
                    'id' => $field->id,
                    'type' => $field->contactFieldType?->name,
                    'data' => $field->data,
                ])->values()->all(),
                'reminders' => $contact->reminders->map(fn ($reminder) => [
                    'id' => $reminder->id,
                    'title' => $reminder->title,
                    'initial_date' => optional($reminder->initial_date)->format('Y-m-d'),
                ])->values()->all(),
                'tasks' => $contact->tasks->map(fn ($task) => [
                    'id' => $task->id,
                    'title' => $task->title,
                ])->values()->all(),
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function listSchema(Account $account): array
    {
        return [
            'contact_field_types' => $account->contactFieldTypes()->get(['id', 'name', 'type', 'protocol'])->toArray(),
            'tags' => $account->tags()->get(['id', 'name'])->toArray(),
            'relationship_types' => $account->relationshipTypes()->get(['id', 'name', 'name_reverse_relationship'])->toArray(),
            'life_event_types' => $account->lifeEventTypes()->get(['id', 'name', 'life_event_category_id'])->toArray(),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function createContact(User $user, array $args): array
    {
        $contact = app(CreateContact::class)->execute([
            'account_id' => $user->account_id,
            'author_id' => $user->id,
            'first_name' => (string) ($args['first_name'] ?? ''),
            'middle_name' => $args['middle_name'] ?? null,
            'last_name' => $args['last_name'] ?? null,
            'nickname' => $args['nickname'] ?? null,
            'email' => $args['email'] ?? null,
            'is_birthdate_known' => false,
            'is_deceased' => false,
            'is_deceased_date_known' => false,
        ]);

        return $this->contactSummary($contact);
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function updateContact(User $user, array $args, array $refs): array
    {
        $contact = $this->resolveContact($user, $args, $refs);
        $updated = app(UpdateContact::class)->execute([
            'account_id' => $user->account_id,
            'author_id' => $user->id,
            'contact_id' => $contact->id,
            'first_name' => (string) ($args['first_name'] ?? $contact->first_name),
            'last_name' => $args['last_name'] ?? $contact->last_name,
            'nickname' => $args['nickname'] ?? $contact->nickname,
            'is_birthdate_known' => false,
            'is_deceased' => (bool) $contact->is_dead,
            'is_deceased_date_known' => false,
        ]);

        return $this->contactSummary($updated);
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function createNote(User $user, array $args, array $refs): array
    {
        $contact = $this->resolveContact($user, $args, $refs);
        $note = $contact->notes()->create([
            'account_id' => $user->account_id,
            'body' => (string) ($args['body'] ?? ''),
        ]);

        return ['id' => $note->id, 'contact_id' => $contact->id];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function createContactFieldType(User $user, array $args): array
    {
        $type = $user->account->contactFieldTypes()->create([
            'name' => (string) ($args['name'] ?? ''),
            'protocol' => $args['protocol'] ?? null,
            'account_id' => $user->account_id,
        ]);

        return ['id' => $type->id, 'name' => $type->name];
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function createContactField(User $user, array $args, array $refs): array
    {
        $contact = $this->resolveContact($user, $args, $refs);
        $typeId = $this->resolveId($args, $refs, 'contact_field_type_id', 'type_ref');
        ContactFieldType::where('account_id', $user->account_id)->findOrFail($typeId);

        $field = app(CreateContactField::class)->execute([
            'account_id' => $user->account_id,
            'contact_id' => $contact->id,
            'contact_field_type_id' => $typeId,
            'data' => (string) ($args['data'] ?? ''),
        ]);

        return ['id' => $field->id, 'contact_id' => $contact->id];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function createTag(User $user, array $args): array
    {
        $tag = app(CreateTag::class)->execute([
            'account_id' => $user->account_id,
            'name' => (string) ($args['name'] ?? ''),
        ]);

        return ['id' => $tag->id, 'name' => $tag->name];
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function assignTag(User $user, array $args, array $refs): array
    {
        $contact = $this->resolveContact($user, $args, $refs);
        $tag = app(AssociateTag::class)->execute([
            'account_id' => $user->account_id,
            'contact_id' => $contact->id,
            'name' => (string) ($args['name'] ?? ''),
        ]);

        return ['id' => $tag->id, 'name' => $tag->name, 'contact_id' => $contact->id];
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function createReminder(User $user, array $args, array $refs): array
    {
        $contact = $this->resolveContact($user, $args, $refs);
        $reminder = app(CreateReminder::class)->execute([
            'account_id' => $user->account_id,
            'contact_id' => $contact->id,
            'title' => (string) ($args['title'] ?? ''),
            'initial_date' => (string) ($args['initial_date'] ?? ''),
            'frequency_type' => (string) ($args['frequency_type'] ?? 'one_time'),
            'frequency_number' => (int) ($args['frequency_number'] ?? 1),
        ]);

        return ['id' => $reminder->id, 'contact_id' => $contact->id];
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function createTask(User $user, array $args, array $refs): array
    {
        $contactId = null;
        if (! empty($args['contact_id']) || ! empty($args['contact_ref'])) {
            $contactId = $this->resolveContact($user, $args, $refs)->id;
        }

        $task = app(CreateTask::class)->execute([
            'account_id' => $user->account_id,
            'contact_id' => $contactId,
            'title' => (string) ($args['title'] ?? ''),
            'description' => $args['description'] ?? null,
        ]);

        return ['id' => $task->id, 'contact_id' => $contactId];
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function setRelationship(User $user, array $args, array $refs): array
    {
        $contact = $this->resolveContact($user, $args, $refs);
        $other = $this->resolveContact($user, [
            'contact_id' => $args['other_contact_id'] ?? null,
            'contact_ref' => $args['other_contact_ref'] ?? null,
        ], $refs);

        $relationship = app(CreateRelationship::class)->execute([
            'account_id' => $user->account_id,
            'contact_is' => $contact->id,
            'of_contact' => $other->id,
            'relationship_type_id' => (int) ($args['relationship_type_id'] ?? 0),
        ]);

        return ['id' => $relationship->id];
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     * @return array<string, mixed>
     */
    private function createLifeEvent(User $user, array $args, array $refs): array
    {
        $contact = $this->resolveContact($user, $args, $refs);
        $event = app(CreateLifeEvent::class)->execute([
            'account_id' => $user->account_id,
            'contact_id' => $contact->id,
            'life_event_type_id' => (int) ($args['life_event_type_id'] ?? 0),
            'happened_at' => (string) ($args['happened_at'] ?? ''),
            'name' => $args['name'] ?? null,
            'note' => $args['note'] ?? null,
            'has_reminder' => false,
            'happened_at_month_unknown' => false,
            'happened_at_day_unknown' => false,
        ]);

        return ['id' => $event->id, 'contact_id' => $contact->id];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function mergeContacts(User $user, array $args): array
    {
        $keep = app(MergeContacts::class)->execute([
            'account_id' => $user->account_id,
            'author_id' => $user->id,
            'keep_contact_id' => (int) ($args['keep_contact_id'] ?? 0),
            'merge_contact_id' => (int) ($args['merge_contact_id'] ?? 0),
        ]);

        return $this->contactSummary($keep);
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     */
    private function resolveContact(User $user, array $args, array $refs): Contact
    {
        $id = $this->resolveId($args, $refs, 'contact_id', 'contact_ref');

        return Contact::where('account_id', $user->account_id)->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $refs
     */
    private function resolveId(array $args, array $refs, string $idKey, string $refKey): int
    {
        if (! empty($args[$idKey])) {
            return (int) $args[$idKey];
        }

        $ref = $args[$refKey] ?? null;
        if (is_string($ref) && isset($refs[$ref]['id'])) {
            return (int) $refs[$ref]['id'];
        }

        throw new InvalidArgumentException('Missing '.$idKey.' or '.$refKey.'.');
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
            'name' => $contact->name,
        ];
    }
}
