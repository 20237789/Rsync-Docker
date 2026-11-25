<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One message in the thread of an application (between the tenant who applied and the room's landlord).
 * Plain text only; read_at = when the other person saw it. Access rules: App\Support\MessageThread.
 */
class ApplicationMessage extends Model
{
    protected $table = 'application_messages';

    /** Longest message, in characters. */
    public const MAX = 1000;

    protected $fillable = ['application_id', 'sender_id', 'body'];

    protected function casts(): array
    {
        return [
            'application_id' => 'integer',
            'sender_id' => 'integer',
            'read_at' => 'datetime',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(RoomApplication::class, 'application_id', 'application_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id', 'user_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(MessageReport::class, 'message_id');
    }

    /**
     * Plain text: line breaks kept, other control/format characters (e.g. right-to-left overrides) and outer
     * spaces removed. The zero-width joiner / non-joiner stay: emoji like 👨‍👩‍👧 and some scripts need them.
     */
    public static function clean(mixed $body): ?string
    {
        if (! is_string($body)) {
            return null;
        }

        $text = trim(preg_replace('/[^\P{C}\n\t\x{200C}\x{200D}]/u', '', str_replace(["\r\n", "\r"], "\n", $body)) ?? '');

        // Nothing but joiners and spaces counts as empty.
        return preg_match('/^[\s\x{200C}\x{200D}]*$/u', $text) ? '' : $text;
    }
}
