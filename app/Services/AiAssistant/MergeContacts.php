<?php

namespace App\Services\AiAssistant;

use App\Models\Contact\Contact;
use App\Models\User\User;
use App\Services\BaseService;
use App\Services\Contact\Contact\DestroyContact;
use App\Services\Contact\ContactField\CreateContactField;
use App\Services\Contact\LifeEvent\CreateLifeEvent;
use App\Services\Contact\Relationship\CreateRelationship;
use App\Services\Contact\Reminder\CreateReminder;
use App\Services\Contact\Tag\AssociateTag;
use App\Services\Task\CreateTask;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MergeContacts extends BaseService
{
    /**
     * @return array<string, string>
     */
    public function rules()
    {
        return [
            'account_id' => 'required|integer|exists:accounts,id',
            'author_id' => 'required|integer|exists:users,id',
            'keep_contact_id' => 'required|integer|exists:contacts,id',
            'merge_contact_id' => 'required|integer|exists:contacts,id',
        ];
    }

    /**
     * Copy related records from the duplicate onto the kept contact, then delete the duplicate.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): Contact
    {
        $this->validate($data);

        if ((int) $data['keep_contact_id'] === (int) $data['merge_contact_id']) {
            throw ValidationException::withMessages([
                'merge_contact_id' => 'Choose two different contacts to merge.',
            ]);
        }

        $keep = Contact::where('account_id', $data['account_id'])->findOrFail($data['keep_contact_id']);
        $source = Contact::where('account_id', $data['account_id'])->findOrFail($data['merge_contact_id']);
        $user = User::findOrFail($data['author_id']);

        DB::transaction(function () use ($keep, $source, $data, $user) {
            $this->copyNotes($keep, $source);
            $this->copyContactFields($keep, $source);
            $this->copyTags($keep, $source, $user);
            $this->copyReminders($keep, $source);
            $this->copyTasks($keep, $source);
            $this->copyLifeEvents($keep, $source);
            $this->copyRelationships($keep, $source);

            app(DestroyContact::class)->handle([
                'account_id' => $data['account_id'],
                'contact_id' => $source->id,
            ]);
        });

        return $keep->fresh() ?? $keep;
    }

    private function copyNotes(Contact $keep, Contact $source): void
    {
        foreach ($source->notes as $note) {
            $exists = $keep->notes()->where('body', $note->body)->exists();
            if ($exists) {
                continue;
            }

            $keep->notes()->create([
                'account_id' => $keep->account_id,
                'body' => $note->body,
                'is_favorited' => $note->is_favorited,
            ]);
        }
    }

    private function copyContactFields(Contact $keep, Contact $source): void
    {
        foreach ($source->contactFields as $field) {
            $exists = $keep->contactFields()
                ->where('contact_field_type_id', $field->contact_field_type_id)
                ->where('data', $field->data)
                ->exists();
            if ($exists) {
                continue;
            }

            app(CreateContactField::class)->execute([
                'account_id' => $keep->account_id,
                'contact_id' => $keep->id,
                'contact_field_type_id' => $field->contact_field_type_id,
                'data' => $field->data,
            ]);
        }
    }

    private function copyTags(Contact $keep, Contact $source, User $user): void
    {
        foreach ($source->tags as $tag) {
            app(AssociateTag::class)->execute([
                'account_id' => $user->account_id,
                'contact_id' => $keep->id,
                'name' => $tag->name,
            ]);
        }
    }

    private function copyReminders(Contact $keep, Contact $source): void
    {
        foreach ($source->reminders as $reminder) {
            $exists = $keep->reminders()
                ->where('title', $reminder->title)
                ->where('initial_date', $reminder->initial_date)
                ->exists();
            if ($exists) {
                continue;
            }

            app(CreateReminder::class)->execute([
                'account_id' => $keep->account_id,
                'contact_id' => $keep->id,
                'title' => $reminder->title,
                'description' => $reminder->description,
                'initial_date' => optional($reminder->initial_date)->format('Y-m-d') ?? (string) $reminder->initial_date,
                'frequency_type' => $reminder->frequency_type,
                'frequency_number' => $reminder->frequency_number ?: 1,
            ]);
        }
    }

    private function copyTasks(Contact $keep, Contact $source): void
    {
        foreach ($source->tasks as $task) {
            app(CreateTask::class)->execute([
                'account_id' => $keep->account_id,
                'contact_id' => $keep->id,
                'title' => $task->title,
                'description' => $task->description,
            ]);
        }
    }

    private function copyLifeEvents(Contact $keep, Contact $source): void
    {
        foreach ($source->lifeEvents as $event) {
            app(CreateLifeEvent::class)->execute([
                'account_id' => $keep->account_id,
                'contact_id' => $keep->id,
                'life_event_type_id' => $event->life_event_type_id,
                'happened_at' => optional($event->happened_at)->format('Y-m-d') ?? (string) $event->happened_at,
                'name' => $event->name,
                'note' => $event->note,
                'has_reminder' => false,
                'happened_at_month_unknown' => (bool) $event->happened_at_month_unknown,
                'happened_at_day_unknown' => (bool) $event->happened_at_day_unknown,
            ]);
        }
    }

    private function copyRelationships(Contact $keep, Contact $source): void
    {
        foreach ($source->relationships as $relationship) {
            if ((int) $relationship->of_contact === (int) $keep->id) {
                continue;
            }

            $exists = $keep->relationships()
                ->where('of_contact', $relationship->of_contact)
                ->where('relationship_type_id', $relationship->relationship_type_id)
                ->exists();
            if ($exists) {
                continue;
            }

            app(CreateRelationship::class)->execute([
                'account_id' => $keep->account_id,
                'contact_is' => $keep->id,
                'of_contact' => $relationship->of_contact,
                'relationship_type_id' => $relationship->relationship_type_id,
            ]);
        }
    }
}
