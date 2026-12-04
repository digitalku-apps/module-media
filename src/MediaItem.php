<?php

declare(strict_types=1);

namespace Digitalku\Modules\Media;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media as BaseMedia;
use Spatie\Translatable\HasTranslations;

/**
 * A file in the media library. The file is the single spatie media row in the "file" collection.
 *
 * @property int $id
 * @property int|null $folder_id
 * @property string $name
 * @property string $kind
 * @property string $visibility
 * @property int|null $uploaded_by
 * @property Carbon|null $created_at
 */
class MediaItem extends Model implements HasMedia
{
    use HasTranslations, InteractsWithMedia;

    public const COLLECTION = 'file';

    public const KINDS = ['image', 'document', 'video', 'audio', 'other'];

    protected $table = 'dk_media_items';

    protected $guarded = [];

    /** @var list<string> */
    public array $translatable = ['alt'];

    protected static function booted(): void
    {
        static::deleting(fn (MediaItem $item) => $item->usages()->delete());
    }

    /** @return BelongsTo<MediaFolder, $this> */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(MediaFolder::class, 'folder_id');
    }

    /** @return HasMany<MediaUsage, $this> */
    public function usages(): HasMany
    {
        return $this->hasMany(MediaUsage::class, 'media_item_id');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::COLLECTION)->singleFile();
    }

    public function registerMediaConversions(?BaseMedia $media = null): void
    {
        if ($media !== null && ! str_starts_with((string) $media->mime_type, 'image/')) {
            return;
        }
        foreach ((array) config('dk-media.sizes', []) as $name => $width) {
            $conversion = $this->addMediaConversion((string) $name)->performOnCollections(self::COLLECTION);
            $conversion->fit(Fit::Max, (int) $width, (int) $width)->format('webp')->quality(82);
            if (! config('dk-media.queue_conversions', false)) {
                $conversion->nonQueued();
            }
        }
    }

    public function file(): ?Media
    {
        $media = $this->getFirstMedia(self::COLLECTION);

        return $media instanceof Media ? $media : null;
    }

    public function isImage(): bool
    {
        return $this->kind === 'image';
    }

    public function isPrivate(): bool
    {
        return $this->visibility === 'private';
    }

    /**
     * Public URL, or a signed temporary link for private files.
     *
     * @param  string  $size  '' (original) or a size from config('dk-media.sizes')
     */
    public function url(string $size = ''): ?string
    {
        $file = $this->file();
        if ($file === null) {
            return null;
        }
        if ($size !== '' && ! $file->hasGeneratedConversion($size)) {
            $size = '';
        }
        if ($this->isPrivate()) {
            return URL::temporarySignedRoute('dk.media.file', now()->addMinutes((int) config('dk-media.private_link_minutes', 60)), array_filter(['item' => $this->id, 'size' => $size ?: null]));
        }

        return $file->getUrl($size);
    }

    public function altText(?string $locale = null): string
    {
        $alt = $this->getTranslation('alt', $locale ?? app()->getLocale(), true);

        return is_string($alt) && $alt !== '' ? $alt : $this->name;
    }
}
