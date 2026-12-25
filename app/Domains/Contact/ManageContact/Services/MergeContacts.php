<?php

namespace App\Domains\Contact\ManageContact\Services;

use App\Domains\Contact\ManageContactImportantDates\Services\CreateContactImportantDate;
use App\Domains\Contact\ManageContactInformation\Services\CreateContactInformation;
use App\Domains\Contact\ManageLabels\Services\AssignLabel;
use App\Domains\Contact\ManageNotes\Services\CreateNote;
use App\Domains\Contact\ManageQuickFacts\Services\CreateQuickFact;
use App\Domains\Contact\ManageRelationships\Services\SetRelationship;
use App\Domains\Contact\ManageReminders\Services\CreateContactReminder;
use App\Domains\Contact\ManageTasks\Services\CreateContactTask;
use App\Exceptions\CantBeDeletedException;
use App\Interfaces\ServiceInterface;
use App\Models\Contact;
use App\Services\BaseService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MergeContacts extends BaseService implements ServiceInterface
{
    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return [
            'account_id' => 'required|uuid|exists:accounts,id',
            'vault_id' => 'required|uuid|exists:vaults,id',
            'author_id' => 'required|uuid|exists:users,id',
            'keep_contact_id' => 'required|uuid|exists:contacts,id',
            'merge_contact_id' => 'required|uuid|exists:contacts,id',
        ];
    }

    /**
     * @return list<string>
     */
    public function permissions(): array
    {
        return [
            'author_must_belong_to_account',
            'vault_must_belong_to_account',
            'author_must_be_vault_editor',
        ];
    }

    /**
     * Copy related records from the duplicate onto the kept contact, then delete the duplicate.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): Contact
    {
        $this->validateRules($data);

        if ($data['keep_contact_id'] === $data['merge_contact_id']) {
            throw ValidationException::withMessages([
                'merge_contact_id' => 'Choose two different contacts to merge.',
            ]);
        }

        $keep = $this->vault->contacts()->findOrFail($data['keep_contact_id']);
        $source = $this->vault->contacts()->findOrFail($data['merge_contact_id']);

        if (! $source->can_be_deleted) {
            throw new CantBeDeletedException;
        }

        $base = [
            'account_id' => $data['account_id'],
            'vault_id' => $data['vault_id'],
            'author_id' => $data['author_id'],
            'contact_id' => $keep->id,
        ];

        DB::transaction(function () use ($keep, $source, $base, $data) {
            $this->copyNotes($keep, $source, $base);
            $this->copyContactInformation($keep, $source, $base);
            $this->copyLabels($keep, $source, $base);
            $this->copyQuickFacts($keep, $source, $base);
            $this->copyReminders($keep, $source, $base);
            $this->copyTasks($keep, $source, $base);
            $this->copyImportantDates($keep, $source, $base);
            $this->copyLifeEvents($keep, $source);
            $this->copyRelationships($keep, $source, $data);

            DestroyContact::dispatchSync([
                'account_id' => $data['account_id'],
                'vault_id' => $data['vault_id'],
                'author_id' => $data['author_id'],
                'contact_id' => $source->id,
            ]);
        });

        return $keep->fresh() ?? $keep;
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private function copyNotes(Contact $keep, Contact $source, array $base): void
    {
        foreach ($source->notes as $note) {
            $exists = $keep->notes()
                ->where('title', $note->title)
                ->where('body', $note->body)
                ->exists();
            if ($exists) {
                continue;
            }

            (new CreateNote)->execute(array_merge($base, [
                'title' => $note->title,
                'body' => $note->body,
                'emotion_id' => $note->emotion_id,
            ]));
        }
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private function copyContactInformation(Contact $keep, Contact $source, array $base): void
    {
        foreach ($source->contactInformations as $info) {
            $exists = $keep->contactInformations()
                ->where('type_id', $info->type_id)
                ->where('data', $info->data)
                ->exists();
            if ($exists) {
                continue;
            }

            (new CreateContactInformation)->execute(array_merge($base, [
                'contact_information_type_id' => $info->type_id,
                'contact_information_kind' => $info->kind,
                'data' => $info->data,
            ]));
        }
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private function copyLabels(Contact $keep, Contact $source, array $base): void
    {
        $keepLabelIds = $keep->labels()->pluck('labels.id')->all();
        foreach ($source->labels as $label) {
            if (in_array($label->id, $keepLabelIds, true)) {
                continue;
            }

            (new AssignLabel)->execute(array_merge($base, [
                'label_id' => $label->id,
            ]));
        }
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private function copyQuickFacts(Contact $keep, Contact $source, array $base): void
    {
        foreach ($source->quickFacts as $fact) {
            $exists = $keep->quickFacts()
                ->where('vault_quick_facts_template_id', $fact->vault_quick_facts_template_id)
                ->exists();
            if ($exists) {
                continue;
            }

            (new CreateQuickFact)->execute(array_merge($base, [
                'vault_quick_facts_template_id' => $fact->vault_quick_facts_template_id,
                'content' => $fact->content,
            ]));
        }
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private function copyReminders(Contact $keep, Contact $source, array $base): void
    {
        foreach ($source->reminders as $reminder) {
            $exists = $keep->reminders()
                ->where('label', $reminder->label)
                ->where('type', $reminder->type)
                ->where('day', $reminder->day)
                ->where('month', $reminder->month)
                ->where('year', $reminder->year)
                ->exists();
            if ($exists) {
                continue;
            }

            (new CreateContactReminder)->execute(array_merge($base, [
                'label' => $reminder->label,
                'day' => $reminder->day,
                'month' => $reminder->month,
                'year' => $reminder->year,
                'type' => $reminder->type,
                'frequency_number' => $reminder->frequency_number,
            ]));
        }
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private function copyTasks(Contact $keep, Contact $source, array $base): void
    {
        foreach ($source->tasks as $task) {
            $exists = $keep->tasks()
                ->where('label', $task->label)
                ->where('description', $task->description)
                ->exists();
            if ($exists) {
                continue;
            }

            (new CreateContactTask)->execute(array_merge($base, [
                'label' => $task->label,
                'description' => $task->description,
                'due_at' => optional($task->due_at)?->toDateString(),
            ]));
        }
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private function copyImportantDates(Contact $keep, Contact $source, array $base): void
    {
        foreach ($source->importantDates as $date) {
            $exists = $keep->importantDates()
                ->where('label', $date->label)
                ->where('day', $date->day)
                ->where('month', $date->month)
                ->where('year', $date->year)
                ->exists();
            if ($exists) {
                continue;
            }

            (new CreateContactImportantDate)->execute(array_merge($base, [
                'contact_important_date_type_id' => $date->contact_important_date_type_id,
                'label' => $date->label,
                'day' => $date->day,
                'month' => $date->month,
                'year' => $date->year,
            ]));
        }
    }

    private function copyLifeEvents(Contact $keep, Contact $source): void
    {
        foreach ($source->lifeEvents as $event) {
            $keep->lifeEvents()->syncWithoutDetaching([$event->id]);
        }

        foreach ($source->timelineEvents as $timelineEvent) {
            $keep->timelineEvents()->syncWithoutDetaching([$timelineEvent->id]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function copyRelationships(Contact $keep, Contact $source, array $data): void
    {
        $rows = DB::table('relationships')
            ->where('contact_id', $source->id)
            ->orWhere('related_contact_id', $source->id)
            ->get();

        foreach ($rows as $row) {
            $otherId = $row->contact_id === $source->id ? $row->related_contact_id : $row->contact_id;
            if ($otherId === $keep->id) {
                continue;
            }

            (new SetRelationship)->execute([
                'account_id' => $data['account_id'],
                'vault_id' => $data['vault_id'],
                'author_id' => $data['author_id'],
                'contact_id' => $keep->id,
                'other_contact_id' => $otherId,
                'relationship_type_id' => $row->relationship_type_id,
            ]);
        }
    }
}
