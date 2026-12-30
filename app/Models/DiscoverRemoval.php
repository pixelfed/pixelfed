<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $kind
 * @property int $target_id
 * @property int|null $author_id
 * @property int|null $removed_by
 * @property string|null $note
 * @property Carbon|null $created_at
 */
class DiscoverRemoval extends Model
{
    public const string KIND_POST = 'post';

    public const string KIND_ACCOUNT = 'account';

    public const array KINDS = [self::KIND_POST, self::KIND_ACCOUNT];

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'target_id' => 'integer',
            'author_id' => 'integer',
            'removed_by' => 'integer',
        ];
    }
}
