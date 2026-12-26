<?php

namespace App\Services\AiAssistant;

use App\Models\Account\Account;
use App\Models\Contact\Contact;
use Illuminate\Support\Str;

class FindDuplicateContacts
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function execute(Account $account): array
    {
        $contacts = $account->allContacts()
            ->with('contactFields.contactFieldType')
            ->get();

        $groups = [];

        $byName = $contacts->groupBy(fn (Contact $contact) => $this->normalizedName($contact));
        foreach ($byName as $name => $group) {
            if ($name === '' || $group->count() < 2) {
                continue;
            }
            $groups[] = $this->groupDto('name', (string) $name, $group);
        }

        $byValue = [];
        foreach ($contacts as $contact) {
            foreach ($contact->contactFields as $field) {
                $type = $field->contactFieldType?->type;
                if (! in_array($type, ['email', 'phone'], true)) {
                    continue;
                }
                $value = Str::lower(trim((string) $field->data));
                if ($value === '') {
                    continue;
                }
                $byValue[$type.':'.$value][] = $contact;
            }
        }

        foreach ($byValue as $key => $group) {
            $unique = collect($group)->unique('id');
            if ($unique->count() < 2) {
                continue;
            }
            $groups[] = $this->groupDto('field', (string) $key, $unique);
        }

        return $groups;
    }

    private function normalizedName(Contact $contact): string
    {
        return Str::lower(trim($contact->first_name.' '.$contact->last_name));
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Contact>  $contacts
     * @return array<string, mixed>
     */
    private function groupDto(string $reason, string $value, $contacts): array
    {
        return [
            'reason' => $reason,
            'value' => $value,
            'contacts' => $contacts->map(fn (Contact $contact) => [
                'id' => $contact->id,
                'name' => $contact->name,
            ])->values()->all(),
        ];
    }
}
