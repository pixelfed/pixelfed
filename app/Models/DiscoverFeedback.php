<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $profile_id
 * @property string $kind
 * @property int $target_id
 * @property int|null $author_id
 * @property Carbon|null $created_at
 */
class DiscoverFeedback extends Model
{
    public const string KIND_POST = 'post';

    public const string KIND_AUTHOR = 'author';

    public const array KINDS = [self::KIND_POST, self::KIND_AUTHOR];

    public const UPDATED_AT = null;

    protected $table = 'discover_feedback';

    protected $guarded = [];
}
