<?php

namespace App\Support;

use App\Models\ApplicationMessage;
use App\Models\MessageReport;
use App\Models\RoomApplication;
use App\Models\User;
use App\Notifications\ApplicationNotice;
use Illuminate\Support\Collection;

/**
 * The messages of one application, seen by one of its two people:
 * - "tenant": the person who applied;
 * - "landlord": the owner of the room (landlord or sublessor).
 * Nobody else gets a thread (find() answers null, the controller answers 404).
 *
 * Rules (same idea as the contact details in ApplicantView):
 * - Writing: only while the application is open (Waiting / Verified).
 * - Reading: the tenant always sees their own history. The landlord sees the messages only while the
 *   application is open; after Rejected / Cancelled they are hidden from the landlord.
 */
class MessageThread
{
    /** Most messages sent in one answer (the newest ones). */
    public const PAGE = 200;

    private function __construct(
        public readonly RoomApplication $app,
        public readonly User $me,
        public readonly string $side,
    ) {
    }

    /** The thread of application $id for $me, or null when $me is not one of its two people. */
    public static function find(User $me, mixed $id): ?self
    {
        if (! is_scalar($id) || ! ctype_digit((string) $id)) {
            return null;
        }
        // One query (polling runs this every 10 s against a remote database): the application, its room and
        // both people's name and email, joined; the room and the two users are then set as its relations.
        $row = RoomApplication::query()
            ->join('rooms', 'rooms.room_id', '=', 'applications.room_id')
            ->leftJoin('users as mt_owner', 'mt_owner.user_id', '=', 'rooms.owner_id')
            ->leftJoin('users as mt_tenant', 'mt_tenant.user_id', '=', 'applications.user_id')
            ->where('applications.application_id', (int) $id)
            ->select('applications.*')
            ->addSelect([
                'rooms.room_name as mt_room_name', 'rooms.owner_id as mt_owner_id',
                'mt_owner.user_id as mt_owner_uid', 'mt_owner.name as mt_owner_name', 'mt_owner.email as mt_owner_email',
                'mt_tenant.user_id as mt_tenant_uid', 'mt_tenant.name as mt_tenant_name', 'mt_tenant.email as mt_tenant_email',
            ])
            ->first();
        if (! $row) {
            return null;
        }
        $extra = array_filter($row->getAttributes(), fn ($k) => str_starts_with($k, 'mt_'), ARRAY_FILTER_USE_KEY);
        $app = (new RoomApplication())->newFromBuilder(array_diff_key($row->getAttributes(), $extra));
        $room = (new \App\Models\Room())->newFromBuilder(['room_id' => $app->room_id, 'room_name' => $extra['mt_room_name'], 'owner_id' => $extra['mt_owner_id']]);
        $room->setRelation('owner', $extra['mt_owner_uid'] === null ? null
            : (new User())->newFromBuilder(['user_id' => $extra['mt_owner_uid'], 'name' => $extra['mt_owner_name'], 'email' => $extra['mt_owner_email']]));
        $app->setRelation('room', $room);
        $app->setRelation('user', $extra['mt_tenant_uid'] === null ? null
            : (new User())->newFromBuilder(['user_id' => $extra['mt_tenant_uid'], 'name' => $extra['mt_tenant_name'], 'email' => $extra['mt_tenant_email']]));
        if ((int) $app->user_id === (int) $me->user_id && $me->role === 'tenant') {
            return new self($app, $me, 'tenant');
        }
        if ((int) $app->room->owner_id === (int) $me->user_id && $me->isOwner()) {
            return new self($app, $me, 'landlord');
        }

        return null;
    }

    public function isOpen(): bool
    {
        return $this->app->isActive();
    }

    public function canRead(): bool
    {
        return $this->side === 'tenant' || $this->isOpen();
    }

    public function canWrite(): bool
    {
        return $this->isOpen();
    }

    /** The other person (null if their account is gone). */
    public function other(): ?User
    {
        return $this->side === 'tenant' ? $this->app->room?->owner : $this->app->user;
    }

    public function otherName(): string
    {
        return (string) ($this->other()?->name ?? ($this->side === 'tenant' ? 'The landlord' : 'Former user'));
    }

    public function roomName(): string
    {
        return (string) ($this->app->room?->room_name ?? 'the room');
    }

    /** One plain sentence when the thread is closed, null while it is open. */
    public function closedReason(): ?string
    {
        if ($this->isOpen()) {
            return null;
        }
        $first = strtok($this->otherName(), ' ') ?: $this->otherName();

        return match ([$this->side, $this->app->status]) {
            ['tenant', 'Rejected'] => 'This conversation is closed because the landlord rejected your application. You can still read it.',
            ['tenant', 'Cancelled'] => 'This conversation is closed because you cancelled your application. You can still read it.',
            ['landlord', 'Rejected'] => 'This conversation is closed because you rejected this application. The messages are hidden, like the contact details.',
            ['landlord', 'Cancelled'] => "This conversation is closed because {$first} cancelled the application. The messages are hidden, like the contact details.",
            default => 'This conversation is closed.',
        };
    }

    /** Messages newer than $afterId (all when 0), oldest first; none when this person may not read them. */
    public function messages(int $afterId = 0): Collection
    {
        if (! $this->canRead()) {
            return collect();
        }

        return ApplicationMessage::where('application_id', $this->app->application_id)
            ->when($afterId > 0, fn ($q) => $q->where('id', '>', $afterId))
            ->orderByDesc('id')
            ->limit(self::PAGE)
            ->get()
            ->reverse()
            ->values();
    }

    /**
     * The other person's messages count as seen now. The "new message" notices for this thread are read too.
     * Only for someone who may read the thread.
     */
    public function markRead(): void
    {
        if (! $this->canRead()) {
            return;
        }
        $marked = ApplicationMessage::where('application_id', $this->app->application_id)
            ->where('sender_id', '!=', $this->me->user_id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
        // A "new message" notice only exists while one of its messages is unread, so when nothing was
        // marked now there is no notice to mark either (saves a query on every quiet poll).
        if ($marked === 0) {
            return;
        }

        $this->me->unreadNotifications()
            ->where('type', ApplicationNotice::class)
            ->where('data', 'like', '%"kind":"' . ApplicationNotice::MESSAGE . '"%')
            ->get()
            ->filter(fn ($n) => (int) ($n->data['application_id'] ?? 0) === (int) $this->app->application_id)
            ->each(fn ($n) => $n->markAsRead());
    }

    /** Id of my newest message the other person has seen ("Seen" under it), or null. */
    public function seenId(): ?int
    {
        if (! $this->canRead()) {
            return null;
        }
        $id = ApplicationMessage::where('application_id', $this->app->application_id)
            ->where('sender_id', $this->me->user_id)
            ->whereNotNull('read_at')
            ->max('id');

        return $id ? (int) $id : null;
    }

    /** Ids of messages in this thread I already reported (only among $messageIds when given; none asked = no query). */
    public function reportedIds(?array $messageIds = null): array
    {
        if (! $this->canRead() || $messageIds === []) {
            return [];
        }

        return MessageReport::where('reporter_id', $this->me->user_id)
            ->when($messageIds !== null,
                fn ($q) => $q->whereIn('message_id', $messageIds),
                fn ($q) => $q->whereHas('message', fn ($m) => $m->where('application_id', $this->app->application_id)))
            ->pluck('message_id')->map(fn ($id) => (int) $id)->all();
    }

    /** One message for the browser. The body stays plain text: the page puts it in with textContent. */
    public function present(ApplicationMessage $m, array $reported = []): array
    {
        $at = $m->created_at;

        return [
            'id' => (int) $m->id,
            'mine' => (int) $m->sender_id === (int) $this->me->user_id,
            'body' => $m->body,
            'at' => $at?->toIso8601String(),
            'time' => $at ? $at->format($at->year === now()->year ? 'M j, g:i A' : 'M j, Y, g:i A') : '',
            'reported' => in_array((int) $m->id, $reported, true),
        ];
    }

    /** What the thread looks like now (for the panel header, the closed line and the form). */
    public function summary(): array
    {
        return [
            'application_id' => (int) $this->app->application_id,
            'side' => $this->side,
            'open' => $this->isOpen(),
            'can_read' => $this->canRead(),
            'can_write' => $this->canWrite(),
            'closed_reason' => $this->closedReason(),
            'other_name' => $this->otherName(),
            'room_name' => $this->roomName(),
            'max' => ApplicationMessage::MAX,
        ];
    }

    // ── Unread counts for the badges (page load only) ──

    /**
     * Unread messages per application for $me, as [application_id => n] (only those above 0).
     * A landlord's closed applications never count (they can't read them).
     */
    public static function unreadCounts(User $me, iterable $applicationIds, bool $asLandlord): array
    {
        $ids = collect($applicationIds)->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        return ApplicationMessage::query()
            ->join('applications', 'applications.application_id', '=', 'application_messages.application_id')
            ->whereIn('application_messages.application_id', $ids)
            ->where('application_messages.sender_id', '!=', $me->user_id)
            ->whereNull('application_messages.read_at')
            ->when($asLandlord, fn ($q) => $q->whereIn('applications.status', RoomApplication::ACTIVE))
            ->groupBy('application_messages.application_id')
            ->selectRaw('application_messages.application_id as app_id, count(*) as n')
            ->pluck('n', 'app_id')
            ->map(fn ($n) => (int) $n)
            ->filter()
            ->mapWithKeys(fn ($n, $id) => [(int) $id => $n])
            ->all();
    }

    /** A landlord's unread messages per room, as [room_id => n] (open applications only). */
    public static function unreadByRoom(User $landlord): array
    {
        return ApplicationMessage::query()
            ->join('applications', 'applications.application_id', '=', 'application_messages.application_id')
            ->join('rooms', 'rooms.room_id', '=', 'applications.room_id')
            ->where('rooms.owner_id', $landlord->user_id)
            ->whereIn('applications.status', RoomApplication::ACTIVE)
            ->where('application_messages.sender_id', '!=', $landlord->user_id)
            ->whereNull('application_messages.read_at')
            ->groupBy('applications.room_id')
            ->selectRaw('applications.room_id as rid, count(*) as n')
            ->pluck('n', 'rid')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => (int) $n])
            ->all();
    }
}
