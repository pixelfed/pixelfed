<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $group_id
 * @property int $profile_id
 * @property string|null $type
 * @property string|null $item_type
 * @property string|null $item_id
 * @property string|null $metadata
 * @property bool $open
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupReport newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupReport newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupReport query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupReport whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupReport whereGroupId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupReport whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupReport whereItemId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupReport whereItemType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupReport whereMetadata($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupReport whereOpen($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupReport whereProfileId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupReport whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GroupReport whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
class GroupReport extends Model
{
    use HasFactory;

    const NOTE_LENGTH = 500;

    const REASONS = [
        'spam' => 'Spam',
        'abusive' => 'Harassment or abuse',
        'sensitive' => 'Sensitive content',
        'violence' => 'Violence',
        'impersonation' => 'Impersonation',
        'scam' => 'Scam or fraud',
        'copyright' => 'Copyright',
        'underage' => 'Underage user',
        'terrorism' => 'Terrorism or extremism',
    ];

    public static function summary(string $type, ?string $note): string
    {
        $label = self::REASONS[$type] ?? ucfirst($type);

        return $note !== null && $note !== '' ? $label.': '.$note : $label;
    }

    /**
     * @return array{type: string, note: string|null}
     */
    public static function fromSummary(string $summary): array
    {
        foreach (self::REASONS as $type => $label) {
            if (strcasecmp($summary, $label) === 0) {
                return ['type' => $type, 'note' => null];
            }

            if (stripos($summary, $label.':') === 0) {
                $note = trim(mb_substr($summary, mb_strlen($label) + 1));

                return ['type' => $type, 'note' => $note !== '' ? $note : null];
            }
        }

        return [
            'type' => preg_match('/\bspam\b/i', $summary) ? 'spam' : 'other',
            'note' => $summary !== '' ? $summary : null,
        ];
    }
}
