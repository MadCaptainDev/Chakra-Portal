<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One WhatsApp automation's switch, recipients and wording, as an admin set
 * them on /whatsapp-automations.
 *
 * Every automation the code knows is in DEFINITIONS. A key with no row in
 * the table runs on its defaults there, so a fresh install behaves exactly
 * as the code did before this screen existed -- for() never returns null.
 *
 * Placeholders in `message` and `reply` are {words} in braces; each
 * definition lists which ones it fills (and sample values for the preview
 * and the "send test to me" button).
 *
 * The 24-hour rule shapes every one of these: inside the window the edited
 * text goes out as written; outside it only the approved `template` can,
 * with Meta's fixed wording. The screen says so on every card.
 */
class WhatsappAutomation extends Model
{
    public const SHOOT_BOOKED = 'shoot_booked_client';

    public const SHOOT_REACHED = 'shoot_reached';

    public const SHOOT_LATE = 'shoot_late';

    public const SHOOT_REMINDER = 'shoot_reminder';

    public const SHOOT_CONTENT_MISSING = 'shoot_content_missing';

    public const NEW_INBOUND = 'new_inbound';

    public const DM_INSTAGRAM = 'dm_instagram';

    /** Generic staff alert, used outside the 24h window when an automation has no template of its own. */
    public const TEMPLATE_PORTAL_ALERT = 'portal_alert_v1';

    /** The client's shoot announcement with Confirm / Reschedule / Call me quick replies. */
    public const TEMPLATE_SHOOT_BOOKED = 'shoot_booked_v1';

    /** Recipient kinds, in the order the screen shows them. */
    public const RECIPIENT_KINDS = [
        'admins' => 'All admins',
        'account_manager' => "Client's account manager",
        'crew' => "Shoot's crew",
        'users' => 'Specific people',
    ];

    /**
     * @var array<string, array{
     *     label: string, description: string, audience: string, enabled: bool,
     *     recipients: array<string, mixed>, kinds: list<string>, recipients_label: string,
     *     message: ?string, placeholders: array<string, string>, template: ?string,
     *     options?: list<string>, reply?: ?string, reply_enabled?: bool, reply_label?: string,
     *     editable: bool, sample: array<string, string>
     * }>
     */
    public const DEFINITIONS = [
        self::SHOOT_BOOKED => [
            'label' => 'Shoot planned / confirmed → client',
            'description' => 'When a shoot is booked as Planned or becomes Confirmed, the client gets the date, time, location and scripts, with reply buttons. Their tap is logged on the shoot timeline and the people below are told.',
            'audience' => 'client',
            // Client-facing: off until an admin has read the wording.
            'enabled' => false,
            'recipients' => ['account_manager' => true, 'admins' => false, 'users' => []],
            'kinds' => ['account_manager', 'admins', 'users'],
            'recipients_label' => "Who hears the client's reply",
            'message' => "Hi {client}, your shoot with Chakra Groups is {status}.\n\n📅 {date}\n⏰ {time}\n📍 {location}\n📝 Scripts: {scripts}\n\nPlease tap an option below.",
            'placeholders' => [
                'client' => 'Client name', 'status' => 'planned / confirmed', 'shoot' => 'Shoot title',
                'date' => 'Date', 'time' => 'Start time', 'location' => 'Location', 'scripts' => 'Script titles',
            ],
            'template' => self::TEMPLATE_SHOOT_BOOKED,
            'options' => ['Confirm', 'Reschedule', 'Call me'],
            'reply' => 'Thanks {client}! We have noted "{choice}". Our team will get back to you shortly.',
            'reply_enabled' => true,
            'reply_label' => 'Thank-you sent back after they tap',
            'editable' => true,
            'sample' => [
                'client' => 'SVA Silks', 'status' => 'confirmed', 'shoot' => 'SVA Silks reels',
                'date' => 'Fri 12 Dec', 'time' => '10:30 AM', 'location' => 'Anna Nagar', 'scripts' => 'Wedding saree launch, Festive offer',
                'choice' => 'Confirm',
            ],
        ],
        self::SHOOT_REACHED => [
            'label' => 'Crew reached location',
            'description' => 'When the crew tap Reached on a shoot. Only the people chosen here are told; the person who tapped never is.',
            'audience' => 'staff',
            'enabled' => true,
            'recipients' => ['admins' => true, 'account_manager' => false, 'crew' => false, 'users' => []],
            'kinds' => ['admins', 'account_manager', 'crew', 'users'],
            'recipients_label' => 'Send to',
            'message' => '📍 {crew} has reached {location} for {shoot} at {time}.',
            'placeholders' => ['crew' => 'Who tapped', 'shoot' => 'Shoot title', 'client' => 'Client', 'location' => 'Location', 'time' => 'Time reached'],
            'template' => Shoot::WHATSAPP_TEMPLATE_REACHED,
            'editable' => true,
            'sample' => ['crew' => 'Sanjai', 'shoot' => 'SVA Silks reels', 'client' => 'SVA Silks', 'location' => 'Anna Nagar', 'time' => '10:42 AM'],
        ],
        self::SHOOT_LATE => [
            'label' => 'Shoot running late',
            'description' => 'Not started on time, overrunning, footage not on a drive, kit not returned. Checked every five minutes; each kind is sent once per shoot. Push to the bell as well as WhatsApp.',
            'audience' => 'staff',
            'enabled' => true,
            'recipients' => ['admins' => true, 'account_manager' => false, 'crew' => false, 'users' => []],
            'kinds' => ['admins', 'account_manager', 'crew', 'users'],
            'recipients_label' => 'Send to',
            'message' => "⚠️ {alert}\n{link}",
            'placeholders' => ['alert' => 'What is late', 'shoot' => 'Shoot title', 'client' => 'Client', 'link' => 'Link to the shoot'],
            'template' => self::TEMPLATE_PORTAL_ALERT,
            'editable' => true,
            'sample' => [
                'alert' => 'SVA Silks reels has not started. Booked 10:00 AM, 25 min late (crew on location). Crew: Sanjai.',
                'shoot' => 'SVA Silks reels', 'client' => 'SVA Silks', 'link' => 'https://chakragroups.in/shoots/1',
            ],
        ],
        self::SHOOT_REMINDER => [
            'label' => "Tomorrow's call sheet → crew",
            'description' => "The evening before, each crew member gets tomorrow's shoot (approved template shoot_reminder_v1). Always goes to that shoot's crew.",
            'audience' => 'crew',
            'enabled' => true,
            'recipients' => [],
            'kinds' => [],
            'recipients_label' => "The shoot's crew",
            'message' => null,
            'placeholders' => [],
            'template' => Shoot::WHATSAPP_TEMPLATE_REMINDER,
            'editable' => false,
            'sample' => [],
        ],
        self::SHOOT_CONTENT_MISSING => [
            'label' => 'Shoot done, content missing',
            'description' => 'A completed shoot with no videos added to the Reel Planner. Goes to the client\'s account manager, or everyone who can see shoots if none is set (approved template shoot_content_missing_v1).',
            'audience' => 'staff',
            'enabled' => true,
            'recipients' => [],
            'kinds' => [],
            'recipients_label' => 'Account manager, else everyone on Shoots',
            'message' => null,
            'placeholders' => [],
            'template' => Shoot::WHATSAPP_TEMPLATE_MISSING_CONTENT,
            'editable' => false,
            'sample' => [],
        ],
        self::NEW_INBOUND => [
            'label' => 'New contact messages us',
            'description' => 'The first message from a number that is not a client, a teammate or a saved contact. It is logged below with what happened to it, the people chosen here are told, and (if switched on) the sender gets an automatic reply.',
            'audience' => 'staff',
            'enabled' => true,
            'recipients' => ['admins' => true, 'users' => []],
            'kinds' => ['admins', 'users'],
            'recipients_label' => 'Tell',
            'message' => '💬 New WhatsApp contact {name} (+{phone}): "{text}"',
            'placeholders' => ['name' => 'Their WhatsApp name', 'phone' => 'Their number', 'text' => 'What they said'],
            'template' => self::TEMPLATE_PORTAL_ALERT,
            'reply' => "Hi {name}, thanks for messaging Chakra Groups! Someone from our team will reply shortly. For anything urgent, call us on +91 78455 54933.",
            'reply_enabled' => false,
            'reply_label' => 'Automatic reply to the new contact',
            'editable' => true,
            'sample' => ['name' => 'Priya', 'phone' => '919876543210', 'text' => 'Hi, do you shoot reels for restaurants?'],
        ],
        self::DM_INSTAGRAM => [
            'label' => 'DM client Instagram not connected',
            'description' => 'Every day from 10 AM: each DM client whose Instagram is not connected, or has expired, with the one-use link to send them. Each account manager hears about their own clients; admins (if ticked) about all. Bell + WhatsApp. Stops by itself once every DM client is connected.',
            'audience' => 'staff',
            'enabled' => true,
            'recipients' => ['account_manager' => true, 'admins' => true, 'users' => []],
            'kinds' => ['account_manager', 'admins', 'users'],
            'recipients_label' => 'Send to',
            'message' => "📸 Instagram not connected for {count} DM client(s). Send them their link:\n{list}",
            'placeholders' => ['count' => 'How many clients', 'list' => 'One line per client with its link'],
            'template' => self::TEMPLATE_PORTAL_ALERT,
            'editable' => true,
            'sample' => ['count' => '2', 'list' => "• SVA Gold (expired): https://chakragroups.in/ig/…\n• Vinu Priya (never connected): https://chakragroups.in/ig/…"],
        ],
    ];

    protected $fillable = ['key', 'enabled', 'recipients', 'message', 'options', 'reply', 'reply_enabled', 'updated_by_id'];

    protected $casts = [
        'enabled' => 'boolean',
        'reply_enabled' => 'boolean',
        'recipients' => 'array',
        'options' => 'array',
    ];

    /** The automation's current settings, its coded defaults filling whatever was never saved. */
    public static function for(string $key): self
    {
        $definition = self::DEFINITIONS[$key] ?? throw new \InvalidArgumentException("Unknown WhatsApp automation [{$key}].");

        $row = static::query()->where('key', $key)->first() ?? new static(['key' => $key]);

        if (! $row->exists) {
            $row->enabled = $definition['enabled'];
            $row->recipients = $definition['recipients'];
            $row->message = $definition['message'];
            $row->options = $definition['options'] ?? null;
            $row->reply = $definition['reply'] ?? null;
            $row->reply_enabled = $definition['reply_enabled'] ?? false;
        }

        return $row;
    }

    public static function isOn(string $key): bool
    {
        return self::for($key)->enabled;
    }

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return self::DEFINITIONS[$this->key];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_id');
    }

    /** @return list<string> button labels, at most 3, each within WhatsApp's 20 characters. */
    public function buttonLabels(): array
    {
        return collect($this->options ?: ($this->definition()['options'] ?? []))
            ->map(fn ($o) => mb_substr(trim((string) $o), 0, 20))
            ->filter()
            ->take(3)
            ->values()
            ->all();
    }

    public function messageText(): string
    {
        return (string) ($this->message ?: $this->definition()['message']);
    }

    /** @param  array<string, string|null>  $values */
    public static function render(string $text, array $values): string
    {
        return preg_replace_callback('/\{(\w+)\}/', function ($m) use ($values) {
            return array_key_exists($m[1], $values) ? (string) $values[$m[1]] : $m[0];
        }, $text) ?? $text;
    }

    public function wants(string $kind): bool
    {
        return (bool) ($this->recipients[$kind] ?? false);
    }

    /** @return list<int> */
    public function userIds(): array
    {
        return array_values(array_map('intval', (array) ($this->recipients['users'] ?? [])));
    }
}
