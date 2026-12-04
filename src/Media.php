<?php

declare(strict_types=1);

namespace Digitalku\Modules\Media;

use Spatie\MediaLibrary\MediaCollections\Models\Media as BaseMedia;

/** spatie media row, stored in dk_media. */
class Media extends BaseMedia
{
    protected $table = 'dk_media';
}
