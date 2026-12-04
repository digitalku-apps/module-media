<?php

declare(strict_types=1);

namespace Digitalku\Modules\Media;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $media_item_id
 * @property string $usable_type
 * @property string $usable_id
 * @property string $field
 */
class MediaUsage extends Model
{
    protected $table = 'dk_media_usages';

    protected $guarded = [];

    /** @return BelongsTo<MediaItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(MediaItem::class, 'media_item_id');
    }
}
