<?php

namespace App\Console\Commands;

use App\Domains\Contact\ManageContact\Services\CreateContact;
use App\Domains\Contact\ManageLabels\Services\AssignLabel;
use App\Domains\Contact\ManageLifeEvents\Services\CreateLifeEvent;
use App\Domains\Contact\ManageLifeEvents\Services\CreateTimelineEvent;
use App\Domains\Contact\ManageNotes\Services\CreateNote;
use App\Domains\Contact\ManageNotes\Services\UpdateNote;
use App\Domains\Vault\ManageVaultSettings\Services\CreateLabel;
use App\Domains\Vault\ManageVaultSettings\Services\CreateLifeEventType;
use App\Models\Contact;
use App\Models\Label;
use App\Models\Note;
use App\Models\User;
use App\Models\Vault;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'monica:import-chat-profile')]
class ImportChatProfile extends Command
{
    protected $signature = 'monica:import-chat-profile
                            {path : Absolute path to monica_import.json inside the container}
                            {--vault= : Vault UUID}
                            {--author= : User UUID (defaults to first vault member)}
                            {--dry-run : Parse and report without writing}
                            {--skip-timeline : Do not create life events}
                            {--min-confidence=0.4 : Minimum timeline confidence to import}';

    protected $description = 'Import WhatsApp-derived contact profiles (JSON) into a vault';

    private Vault $vault;

    private User $author;

    private string $accountId;

    private string $batchId = '';

    private ?int $hangoutTypeId = null;

    private int $createdContacts = 0;

    private int $updatedNotes = 0;

    private int $createdNotes = 0;

    private int $createdEvents = 0;

    public function handle(): int
    {
        $path = $this->argument('path');
        if (! is_readable($path)) {
            $this->error("Cannot read JSON file: {$path}");

            return self::FAILURE;
        }

        $payload = json_decode((string) file_get_contents($path), true);
        if (! is_array($payload)) {
            $this->error('Invalid JSON');

            return self::FAILURE;
        }

        $this->batchId = (string) ($payload['batch_id'] ?? Str::uuid());
        $contacts = $payload['contacts'] ?? null;
        if (! is_array($contacts) || $contacts === []) {
            $this->error('JSON has no contacts[]');

            return self::FAILURE;
        }

        $vaultId = $this->option('vault');
        if (! $vaultId) {
            $this->error('Pass --vault=<uuid>');

            return self::FAILURE;
        }

        $this->vault = Vault::query()->findOrFail($vaultId);
        $this->accountId = $this->vault->account_id;

        $authorId = $this->option('author');
        if ($authorId) {
            $this->author = User::query()->findOrFail($authorId);
        } else {
            $this->author = $this->vault->users()->orderBy('users.created_at')->firstOrFail();
        }

        $dry = (bool) $this->option('dry-run');
        $this->info(($dry ? '[dry-run] ' : '').'Import batch '.$this->batchId.' → vault '.$this->vault->id);
        $this->info('Author: '.$this->author->email.' ('.$this->author->id.')');
        $this->info('Contacts in file: '.count($contacts));

        if ($dry) {
            foreach ($contacts as $i => $c) {
                $name = $c['display_name'] ?? '(unnamed)';
                $events = is_array($c['timeline'] ?? null) ? count($c['timeline']) : 0;
                $this->line(sprintf('  #%d %s (%d timeline items)', $i + 1, $name, $events));
            }

            return self::SUCCESS;
        }

        $this->ensureHangoutLifeEventType();
        $importLabel = $this->ensureLabel('whatsapp-import');

        foreach ($contacts as $c) {
            $this->importOne(is_array($c) ? $c : [], $importLabel);
        }

        $this->info(sprintf(
            'Done. contacts_created=%d notes_created=%d notes_updated=%d life_events=%d',
            $this->createdContacts,
            $this->createdNotes,
            $this->updatedNotes,
            $this->createdEvents
        ));

        return self::SUCCESS;
    }

    private function base(): array
    {
        return [
            'account_id' => $this->accountId,
            'vault_id' => $this->vault->id,
            'author_id' => $this->author->id,
        ];
    }

    private function ensureLabel(string $name): Label
    {
        $existing = $this->vault->labels()->where('name', $name)->first();
        if ($existing) {
            return $existing;
        }

        return (new CreateLabel)->execute(array_merge($this->base(), [
            'name' => $name,
            'description' => 'Imported from WhatsApp chat analysis',
            'bg_color' => 'bg-emerald-200',
            'text_color' => 'text-emerald-900',
        ]));
    }

    private function ensureHangoutLifeEventType(): void
    {
        $categories = $this->vault->lifeEventCategories()->with('lifeEventTypes')->get();
        foreach ($categories as $category) {
            foreach ($category->lifeEventTypes as $type) {
                $label = $type->label ?: (string) $type->label_translation_key;
                if (stripos($label, 'WhatsApp hang-out') !== false || stripos($label, 'hang-out') !== false) {
                    $this->hangoutTypeId = $type->id;

                    return;
                }
            }
        }

        $social = $categories->first(function ($cat) {
            $key = (string) ($cat->label_translation_key ?? '');
            $label = (string) ($cat->label ?? '');

            return stripos($key, 'Social') !== false || stripos($label, 'Social') !== false;
        }) ?? $categories->first();

        if (! $social) {
            $this->warn('No life event categories in vault; skipping timeline imports.');
            $this->hangoutTypeId = null;

            return;
        }

        // Prefer an existing "Ate" type as a safe default social activity
        foreach ($social->lifeEventTypes as $type) {
            $label = $type->label ?: (string) $type->label_translation_key;
            if (stripos($label, 'Ate') !== false) {
                $this->hangoutTypeId = $type->id;

                return;
            }
        }

        $created = (new CreateLifeEventType)->execute(array_merge($this->base(), [
            'life_event_category_id' => $social->id,
            'label' => 'WhatsApp hang-out',
            'can_be_deleted' => true,
        ]));
        $this->hangoutTypeId = $created->id;
    }

    private function findContact(array $c): ?Contact
    {
        $name = trim((string) ($c['display_name'] ?? ''));
        if ($name === '') {
            return null;
        }

        $query = $this->vault->contacts()->where('listed', true);
        $parts = preg_split('/\s+/', $name, 2) ?: [$name];
        $first = $parts[0];
        $last = $parts[1] ?? null;

        $match = (clone $query)->where('first_name', $first);
        if ($last) {
            $match->where('last_name', $last);
        } else {
            $match->where(function ($q) {
                $q->whereNull('last_name')->orWhere('last_name', '');
            });
        }
        $found = $match->first();
        if ($found) {
            return $found;
        }

        // Nickname / aliases
        $aliases = $c['aliases'] ?? [];
        if (! is_array($aliases)) {
            $aliases = [];
        }
        $aliases[] = $name;
        foreach ($aliases as $alias) {
            $alias = trim((string) $alias);
            if ($alias === '') {
                continue;
            }
            $byNick = (clone $query)->where('nickname', $alias)->first();
            if ($byNick) {
                return $byNick;
            }
            $byFirst = (clone $query)->where('first_name', $alias)->first();
            if ($byFirst) {
                return $byFirst;
            }
        }

        return null;
    }

    private function importOne(array $c, Label $importLabel): void
    {
        $display = trim((string) ($c['display_name'] ?? ''));
        if ($display === '') {
            $this->warn('Skipping contact without display_name');

            return;
        }

        $parts = preg_split('/\s+/', $display, 2) ?: [$display];
        $first = $parts[0];
        $last = $parts[1] ?? null;

        $contact = $this->findContact($c);
        if (! $contact) {
            $contact = (new CreateContact)->execute(array_merge($this->base(), [
                'first_name' => $first,
                'last_name' => $last,
                'nickname' => $c['aliases'][0] ?? null,
                'listed' => true,
            ]));
            $this->createdContacts++;
            $this->line('  + contact '.$display);
        } else {
            $this->line('  = contact '.$display.' ('.$contact->id.')');
        }

        // Labels
        $tagNames = $c['tags'] ?? ['whatsapp-import'];
        if (! is_array($tagNames)) {
            $tagNames = ['whatsapp-import'];
        }
        $tagNames[] = 'whatsapp-import';
        $tagNames = array_values(array_unique(array_filter(array_map('strval', $tagNames))));
        foreach ($tagNames as $tagName) {
            $label = $tagName === 'whatsapp-import' ? $importLabel : $this->ensureLabel($tagName);
            if (! $contact->labels()->where('labels.id', $label->id)->exists()) {
                (new AssignLabel)->execute(array_merge($this->base(), [
                    'contact_id' => $contact->id,
                    'label_id' => $label->id,
                ]));
            }
        }

        $this->upsertProfileNote($contact, $c);

        if (! $this->option('skip-timeline')) {
            $this->importTimeline($contact, $c);
        }
    }

    private function profileNoteTitle(): string
    {
        return 'WhatsApp profile ['.$this->batchId.']';
    }

    private function buildProfileBody(array $c): string
    {
        $sections = [];
        $sections[] = "## Summary\n".trim((string) ($c['summary'] ?? ''));
        $sections[] = "## Personality\n".trim((string) ($c['personality'] ?? ''));
        $sections[] = "## Habits\n".trim((string) ($c['habits'] ?? ''));
        $sections[] = "## Interests\n".trim((string) ($c['interests'] ?? ''));
        if (! empty($c['food_preferences'])) {
            $sections[] = "## Food\n".trim((string) $c['food_preferences']);
        }
        if (! empty($c['work'])) {
            $sections[] = "## Work\n".trim((string) $c['work']);
        }
        $quotes = $c['quotes'] ?? [];
        if (is_array($quotes) && $quotes !== []) {
            $q = implode("\n", array_map(fn ($x) => '- '.$x, $quotes));
            $sections[] = "## Quotes\n".$q;
        }
        $media = $c['media_notes'] ?? [];
        if (is_array($media) && $media !== []) {
            $lines = [];
            foreach ($media as $m) {
                if (! is_array($m)) {
                    continue;
                }
                $lines[] = '- `'.($m['media_name'] ?? '?').'`: '.($m['caption'] ?? '');
            }
            if ($lines) {
                $sections[] = "## Media notes\n".implode("\n", $lines);
            }
        }
        $gifts = $c['gift_ideas'] ?? [];
        if (is_array($gifts) && $gifts !== []) {
            $lines = [];
            foreach ($gifts as $g) {
                if (! is_array($g)) {
                    continue;
                }
                $lines[] = '- '.($g['name'] ?? '').': '.($g['comment'] ?? '');
            }
            if ($lines) {
                $sections[] = "## Gift ideas\n".implode("\n", $lines);
            }
        }
        $sections[] = "\n_batch: {$this->batchId}_";

        $body = implode("\n\n", $sections);
        if (strlen($body) > 65000) {
            $body = substr($body, 0, 65000)."\n\n…(truncated)";
        }

        return $body;
    }

    private function upsertProfileNote(Contact $contact, array $c): void
    {
        $title = $this->profileNoteTitle();
        $body = $this->buildProfileBody($c);

        /** @var Note|null $existing */
        $existing = $contact->notes()
            ->where('title', 'like', 'WhatsApp profile [%')
            ->orderByDesc('id')
            ->first();

        if ($existing) {
            (new UpdateNote)->execute(array_merge($this->base(), [
                'contact_id' => $contact->id,
                'note_id' => $existing->id,
                'title' => $title,
                'body' => $body,
            ]));
            $this->updatedNotes++;
        } else {
            (new CreateNote)->execute(array_merge($this->base(), [
                'contact_id' => $contact->id,
                'title' => $title,
                'body' => $body,
            ]));
            $this->createdNotes++;
        }
    }

    private function importTimeline(Contact $contact, array $c): void
    {
        if ($this->hangoutTypeId === null) {
            return;
        }

        $min = (float) $this->option('min-confidence');
        $timeline = $c['timeline'] ?? [];
        if (! is_array($timeline)) {
            return;
        }

        foreach ($timeline as $item) {
            if (! is_array($item)) {
                continue;
            }
            $confidence = (float) ($item['confidence'] ?? 0.5);
            if ($confidence < $min) {
                continue;
            }
            $happened = substr((string) ($item['happened_at'] ?? ''), 0, 10);
            $summary = trim((string) ($item['summary'] ?? ''));
            if ($happened === '' || $summary === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $happened)) {
                continue;
            }

            // Idempotency: skip if same day+summary already exists for contact
            $already = $contact->lifeEvents()
                ->whereDate('life_events.happened_at', $happened)
                ->where('life_events.summary', Str::limit($summary, 255, ''))
                ->exists();
            if ($already) {
                continue;
            }

            $timelineEvent = (new CreateTimelineEvent)->execute(array_merge($this->base(), [
                'label' => Str::limit($summary, 255, ''),
                'summary' => Str::limit($summary, 255, ''),
                'started_at' => $happened,
            ]));

            (new CreateLifeEvent)->execute(array_merge($this->base(), [
                'timeline_event_id' => $timelineEvent->id,
                'life_event_type_id' => $this->hangoutTypeId,
                'summary' => Str::limit($summary, 255, ''),
                'description' => (string) ($item['description'] ?? ''),
                'happened_at' => $happened,
                'participant_ids' => [$contact->id],
                'paid_by_contact_id' => null,
                'currency_id' => null,
                'costs' => null,
                'duration_in_minutes' => null,
                'distance' => null,
                'distance_unit' => null,
                'from_place' => null,
                'to_place' => null,
                'place' => null,
            ]));
            $this->createdEvents++;
        }
    }
}
