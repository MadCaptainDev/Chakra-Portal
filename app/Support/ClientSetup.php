<?php

namespace App\Support;

use App\Models\Client;
use App\Models\ClientBrief;
use App\Models\ClientSetupCheck;
use App\Models\SetupItem;
use App\Models\SocialAccount;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The mandatory setup for digital-marketing clients: Google Business
 * Profile, Meta ad account, the social accounts, brand and paperwork.
 *
 * A DM client is one switched on as DM (clients.is_dm) and active. Every
 * missing item is a To-do assigned to someone and due in 1-2 days (see
 * sync()); finishing either the To-do or the tick finishes both. Most items are ticked by a
 * person; a few the portal knows itself (Instagram connected, brief
 * submitted, logo uploaded, logins saved) and are never ticked by hand --
 * they become done when the thing is done. Any item can be "not needed".
 */
class ClientSetup
{
    public const MISSING = 'missing';

    /** @return Collection<int, Client> */
    public static function dmClients(): Collection
    {
        return Client::query()->where('is_dm', true)->where('is_active', true)->orderBy('name')->get();
    }

    public static function isDm(Client $client): bool
    {
        return (bool) $client->is_dm && (bool) $client->is_active;
    }

    /**
     * Every active item with this client's state.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function for(Client $client, ?Collection $items = null): Collection
    {
        $items ??= SetupItem::query()->active()->get();
        $checks = ClientSetupCheck::query()->where('client_id', $client->id)->with('checkedBy:id,name')->get()->keyBy('setup_item_id');
        $todos = Todo::query()->where('kind', Todo::KIND_SETUP)->where('client_id', $client->id)->open()->with('user:id,name')->get()->keyBy('setup_item_id');
        $auto = self::autoState($client);
        $manager = $client->teamMembers()->wherePivot('is_account_manager', true)->exists();

        return $items->map(function (SetupItem $item) use ($checks, $auto, $todos, $manager) {
            $check = $checks->get($item->id);
            $status = match (true) {
                $check?->status === ClientSetupCheck::NOT_NEEDED => ClientSetupCheck::NOT_NEEDED,
                $item->isAuto() => ($auto[$item->key] ?? false) ? ClientSetupCheck::DONE : self::MISSING,
                $check?->status === ClientSetupCheck::DONE => ClientSetupCheck::DONE,
                default => self::MISSING,
            };

            return [
                'item' => $item,
                'status' => $status,
                'auto' => $item->isAuto(),
                'note' => $check?->note,
                'link' => $check?->link,
                'by' => $check?->checkedBy?->name,
                'at' => $check?->checked_at,
                'todo' => $todos->get($item->id),
                'unassigned' => $status === self::MISSING && ! $item->owner_id && ! $manager && ! $todos->has($item->id),
            ];
        });
    }

    /** @return array{done: int, total: int, missing: int} items not needed are left out of the total */
    public static function progress(Collection $rows): array
    {
        $counted = $rows->where('status', '!=', ClientSetupCheck::NOT_NEEDED);
        $done = $counted->where('status', ClientSetupCheck::DONE)->count();

        return ['done' => $done, 'total' => $counted->count(), 'missing' => $counted->count() - $done];
    }

    /**
     * Every DM client with its rows and progress, the least set up first.
     *
     * @return Collection<int, array{client: Client, rows: Collection, progress: array}>
     */
    public static function board(): Collection
    {
        $items = SetupItem::query()->active()->get();

        return self::dmClients()
            ->map(function (Client $client) use ($items) {
                $rows = self::for($client, $items);

                return ['client' => $client, 'rows' => $rows, 'progress' => self::progress($rows)];
            })
            ->sortBy([fn ($a, $b) => $b['progress']['missing'] <=> $a['progress']['missing'], fn ($a, $b) => strcmp($a['client']->name, $b['client']->name)])
            ->values();
    }

    /** Each DM client's account manager, keyed by client id. */
    public static function managers(Collection $clients): Collection
    {
        return $clients->mapWithKeys(fn (Client $c) => [$c->id => $c->teamMembers()->wherePivot('is_account_manager', true)->first()]);
    }

    /**
     * Open setup To-dos, per person: who owes what, the late ones first.
     *
     * @return Collection<int, array{user: ?User, todos: Collection, overdue: int, today: int}>
     */
    public static function byPerson(): Collection
    {
        return Todo::query()->where('kind', Todo::KIND_SETUP)->open()->whereNotNull('client_id')
            ->with(['user:id,name,avatar_path', 'client:id,name,display_name', 'setupItem:id,label'])
            ->orderBy('due_on')->get()
            ->groupBy('user_id')
            ->map(fn (Collection $todos) => [
                'user' => $todos->first()->user,
                'todos' => $todos,
                'overdue' => $todos->filter(fn (Todo $t) => $t->due_on && $t->due_on->lt(today()))->count(),
                'today' => $todos->filter(fn (Todo $t) => $t->due_on && $t->due_on->isToday())->count(),
            ])
            ->sortByDesc(fn ($p) => [$p['overdue'], $p['todos']->count()])
            ->values();
    }

    /** DM clients with at least one mandatory item still missing. */
    public static function incompleteCount(): int
    {
        return self::board()->filter(fn (array $r) => $r['progress']['missing'] > 0)->count();
    }


    // ——— The work: every missing item is a To-do for someone ———

    /** Set while this class moves To-dos itself, so the Todo hook does not echo back. */
    private static bool $syncing = false;

    /**
     * Who does this item for this client: the item's own owner, else the
     * client's account manager. Nobody else: work handed to a shared admin
     * login is not assigned, so the item shows "Nobody assigned" instead.
     */
    public static function ownerFor(Client $client, SetupItem $item): ?User
    {
        return ($item->owner_id ? User::query()->find($item->owner_id) : null)
            ?? $client->teamMembers()->wherePivot('is_account_manager', true)->first();
    }

    /**
     * The To-dos match the checklist: one open To-do per missing item of a
     * DM client, assigned and due in 1-2 days; a done, not-needed or
     * retired item, or a client no longer DM, has none open.
     */
    public static function sync(Client $client, ?User $by = null): void
    {
        $open = Todo::query()->where('kind', Todo::KIND_SETUP)->where('client_id', $client->id)->open()->get()->keyBy('setup_item_id');

        self::$syncing = true;
        try {
            if (! self::isDm($client)) {
                $open->each(fn (Todo $t) => $t->moveTo(Todo::STATUS_CANCELLED, $by, 'No longer a DM client.'));

                return;
            }

            $rows = self::for($client);
            foreach ($rows as $r) {
                $item = $r['item'];
                $todo = $open->pull($item->id);
                if ($r['status'] === self::MISSING) {
                    if (! $todo) {
                        self::createTodo($client, $item, $by);
                    } elseif (($owner = self::ownerFor($client, $item)) && $todo->user_id !== $owner->id) {
                        // A new account manager or item owner takes over what is still open.
                        $todo->forceFill(['user_id' => $owner->id, 'assigned_by_id' => $by?->id ?? $todo->assigned_by_id])->save();
                    }
                } elseif ($todo) {
                    $todo->moveTo($r['status'] === ClientSetupCheck::DONE ? Todo::STATUS_COMPLETED : Todo::STATUS_CANCELLED, $by,
                        $r['status'] === ClientSetupCheck::DONE ? 'Done on the checklist.' : 'Marked not needed.');
                }
            }
            // Items taken off the list.
            $open->each(fn (Todo $t) => $t->moveTo(Todo::STATUS_CANCELLED, $by, 'No longer on the mandatory list.'));
        } finally {
            self::$syncing = false;
        }
    }

    /** Every client that is DM or still has setup To-dos open. */
    public static function syncAll(?User $by = null): void
    {
        $ids = Client::query()->where('is_dm', true)->pluck('id')
            ->merge(Todo::query()->where('kind', Todo::KIND_SETUP)->open()->whereNotNull('client_id')->pluck('client_id'))
            ->unique();
        Client::query()->whereIn('id', $ids)->get()->each(fn (Client $c) => self::sync($c, $by));
    }

    /** A setup To-do finished from the To do list: the item is done (the portal's own items follow their records). */
    public static function todoFinished(Todo $todo): void
    {
        if (self::$syncing || ! $todo->client_id || ! $todo->setup_item_id) {
            return;
        }
        $item = SetupItem::query()->find($todo->setup_item_id);
        if (! $item || $item->isAuto()) {
            return;
        }
        ClientSetupCheck::query()->updateOrCreate(
            ['client_id' => $todo->client_id, 'setup_item_id' => $item->id],
            ['status' => ClientSetupCheck::DONE, 'checked_by_id' => $todo->user_id, 'checked_at' => now()]
                + (filled($todo->post_url) ? ['link' => $todo->post_url] : [])
                // Proof still owed: visible on the checklist until someone adds it.
                + ($item->needs_link && blank($todo->post_url) ? ['note' => 'Done from the To do list. Link not added yet.'] : []),
        );
    }

    private static function createTodo(Client $client, SetupItem $item, ?User $by): ?Todo
    {
        $owner = self::ownerFor($client, $item);
        if (! $owner) {
            return null;
        }
        $todo = new Todo;
        $todo->forceFill([
            'user_id' => $owner->id,
            'assigned_by_id' => $by?->id,
            'title' => ($client->display_name ?: $client->name).' — '.$item->label,
            'notes' => trim(($item->hint ? 'Done means: '.$item->hint."\n" : '')
                .($item->needs_link ? 'Tick it on the client\'s checklist with the link (the profile or account) as proof.' : 'Tick it here or on the client\'s checklist.')),
            'kind' => Todo::KIND_SETUP,
            'client_id' => $client->id,
            'setup_item_id' => $item->id,
            'starts_on' => today()->toDateString(),
            'due_on' => today()->addDays(max(1, min(2, (int) ($item->due_days ?: 1))))->toDateString(),
            'status' => Todo::STATUS_WAITING,
        ])->save();

        return $todo;
    }

    /** @return array<string, bool> what the portal can tell by itself */
    private static function autoState(Client $client): array
    {
        return [
            // Expired or revoked is not connected: the portal cannot read it.
            'instagram' => (bool) SocialAccount::query()->where('client_id', $client->id)
                ->where('platform', SocialAccount::PLATFORM_INSTAGRAM)->get()
                ->first(fn (SocialAccount $a) => ! $a->needsReconnect()),
            'brand_brief' => ClientBrief::query()->where('client_id', $client->id)->where('status', ClientBrief::STATUS_SUBMITTED)->exists(),
            'logo' => filled($client->logo_path),
            'credentials' => $client->credentials()->exists(),
        ];
    }
}
