<?php

namespace App\Domains\Settings\ManageAiAssistant\Services;

use App\Models\Contact;
use App\Models\Vault;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class FindDuplicateContacts
{
    /**
     * @return list<array<string, mixed>>
     */
    public function execute(Vault $vault): array
    {
        $contacts = $vault->contacts()
            ->with('contactInformations.contactInformationType')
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
            foreach ($contact->contactInformations as $info) {
                $type = $info->contactInformationType?->type;
                if (! in_array($type, ['email', 'phone'], true)) {
                    continue;
                }
                $value = Str::lower(trim((string) $info->data));
                if ($value === '') {
                    continue;
                }
                $byValue[$type.':'.$value][] = $contact;
            }
        }

        foreach ($byValue as $key => $matched) {
            $unique = collect($matched)->unique('id')->values();
            if ($unique->count() < 2) {
                continue;
            }
            $groups[] = $this->groupDto('contact_information', (string) $key, $unique);
        }

        return $groups;
    }

    private function normalizedName(Contact $contact): string
    {
        return Str::lower(trim(($contact->first_name ?? '').' '.($contact->last_name ?? '')));
    }

    /**
     * @param  Collection<int, Contact>  $contacts
     * @return array<string, mixed>
     */
    private function groupDto(string $reason, string $key, Collection $contacts): array
    {
        return [
            'reason' => $reason,
            'key' => $key,
            'contacts' => $contacts->map(fn (Contact $contact) => [
                'id' => $contact->id,
                'first_name' => $contact->first_name,
                'last_name' => $contact->last_name,
                'can_be_deleted' => (bool) $contact->can_be_deleted,
            ])->values()->all(),
        ];
    }
}
