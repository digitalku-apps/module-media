<?php

declare(strict_types=1);

namespace Digitalku\Modules\Media;

use Digitalku\Core\Audit\Audit;
use Digitalku\Core\System\RemoteStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Image\Enums\Orientation;
use Spatie\Image\Image;
use Symfony\Component\Mime\MimeTypes;
use Throwable;

/** Media library operations (spec 09 §9). */
class MediaManager
{
    public const CATEGORIES = ['image', 'document', 'video', 'audio'];

    /** @var array<string, array{extensions: string, max: int}> defaults per category (max in MB) */
    public const DEFAULTS = [
        'image' => ['extensions' => 'jpg, jpeg, png, gif, webp, avif', 'max' => 5],
        'document' => ['extensions' => 'pdf, doc, docx, xls, xlsx, ppt, pptx, odt, ods, odp, txt, csv, rtf, zip', 'max' => 20],
        'video' => ['extensions' => 'mp4, webm, mov', 'max' => 100],
        'audio' => ['extensions' => 'mp3, wav, ogg, m4a', 'max' => 20],
    ];

    /** Office files are zip containers; finfo may report them as zip or octet-stream. */
    private const CONTAINER_MIMES = ['application/zip', 'application/octet-stream', 'application/x-zip-compressed', 'application/encrypted'];

    private const CONTAINER_EXTENSIONS = ['docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp', 'doc', 'xls', 'ppt'];

    // ------------------------------------------------------------- settings

    /** Destination for new uploads: local | dk-remote. */
    public function storage(): string
    {
        $choice = (string) setting('storage.media.disk', 'local');

        return $choice === RemoteStorage::DISK && RemoteStorage::configured() ? RemoteStorage::DISK : 'local';
    }

    /** Laravel disk name for a storage + visibility. */
    public function diskFor(string $visibility, ?string $storage = null): string
    {
        $storage ??= $this->storage();
        if ($storage === RemoteStorage::DISK) {
            RemoteStorage::register();

            return RemoteStorage::DISK;
        }

        return $visibility === 'private' ? 'local' : 'public';
    }

    /** @return list<string> */
    public function extensions(string $category): array
    {
        $value = (string) setting('storage.media.'.$category.'_extensions', self::DEFAULTS[$category]['extensions'] ?? '');
        $blocked = $this->blockedExtensions();

        return array_values(array_diff(array_filter(array_map(fn ($e) => strtolower(trim($e, " .\t")), explode(',', $value))), $blocked));
    }

    /** Max size in bytes. */
    public function maxSize(string $category): int
    {
        return max(1, (int) setting('storage.media.'.$category.'_max', self::DEFAULTS[$category]['max'] ?? 10)) * 1024 * 1024;
    }

    /** @return list<string> every allowed extension, for the file input */
    public function allowedExtensions(): array
    {
        return array_values(array_unique(array_merge(...array_map($this->extensions(...), self::CATEGORIES))));
    }

    public function largestMaxSize(): int
    {
        return max(array_map($this->maxSize(...), self::CATEGORIES));
    }

    /** @return list<string> */
    private function blockedExtensions(): array
    {
        return array_map('strtolower', (array) config('dk-media.blocked_extensions', []));
    }

    // ------------------------------------------------------------ uploads

    /**
     * Check a file: extension allowed for its category, size, and the type detected from the content.
     *
     * @return string category
     *
     * @throws MediaRejected
     */
    public function validate(UploadedFile $file): string
    {
        $original = $file->getClientOriginalName();
        $extension = strtolower($file->getClientOriginalExtension());
        $parts = array_map('strtolower', explode('.', $original));
        // "shell.php.jpg": any blocked extension in the name is refused.
        if ($extension === '' || array_intersect(array_slice($parts, 1), $this->blockedExtensions()) !== []) {
            throw new MediaRejected(__('media::media.errors.blocked', ['name' => $original]));
        }

        $category = null;
        foreach (self::CATEGORIES as $c) {
            if (in_array($extension, $this->extensions($c), true)) {
                $category = $c;
                break;
            }
        }
        if ($category === null) {
            throw new MediaRejected(__('media::media.errors.type', ['name' => $original, 'ext' => $extension]));
        }
        if ((int) $file->getSize() > $this->maxSize($category)) {
            throw new MediaRejected(__('media::media.errors.size', ['name' => $original, 'max' => $this->maxSize($category) / 1048576]));
        }

        $mime = $this->detectMime((string) $file->getRealPath());
        if ($mime === '' || in_array($mime, (array) config('dk-media.blocked_mimes', []), true)) {
            throw new MediaRejected(__('media::media.errors.blocked', ['name' => $original]));
        }
        if (! $this->mimeMatches($mime, $extension, $category)) {
            throw new MediaRejected(__('media::media.errors.mismatch', ['name' => $original, 'mime' => $mime]));
        }
        if ($category === 'image' && @getimagesize((string) $file->getRealPath()) === false) {
            throw new MediaRejected(__('media::media.errors.mismatch', ['name' => $original, 'mime' => $mime]));
        }

        return $category;
    }

    public function detectMime(string $path): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? (string) finfo_file($finfo, $path) : '';
        if ($finfo !== false) {
            finfo_close($finfo);
        }

        return strtolower($mime);
    }

    private function mimeMatches(string $mime, string $extension, string $category): bool
    {
        if (in_array($extension, MimeTypes::getDefault()->getExtensions($mime), true)) {
            return true;
        }
        if (in_array($category, ['image', 'video', 'audio'], true)) {
            return str_starts_with($mime, $category.'/') || ($category === 'video' && $mime === 'application/octet-stream' && $extension === 'mov');
        }
        if (in_array($extension, self::CONTAINER_EXTENSIONS, true)) {
            return in_array($mime, self::CONTAINER_MIMES, true) || str_starts_with($mime, 'application/vnd.') || $mime === 'application/msword' || $mime === 'application/cdfv2';
        }

        return in_array($extension, ['txt', 'csv'], true) && str_starts_with($mime, 'text/');
    }

    /** @throws MediaRejected */
    public function upload(UploadedFile $file, ?int $folderId = null, string $visibility = 'public', ?int $userId = null): MediaItem
    {
        $category = $this->validate($file);
        $extension = strtolower($file->getClientOriginalExtension());
        $name = Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 200, '');
        $visibility = $visibility === 'private' ? 'private' : 'public';

        return DB::transaction(function () use ($file, $folderId, $visibility, $userId, $category, $extension, $name) {
            $item = MediaItem::create([
                'folder_id' => $folderId,
                'name' => $name !== '' ? $name : 'file',
                'kind' => $category,
                'visibility' => $visibility,
                'uploaded_by' => $userId,
            ]);
            $item->addMedia($file)
                ->usingName($item->name)
                ->usingFileName($this->safeFileName($item->name, $extension))
                ->toMediaCollection(MediaItem::COLLECTION, $this->diskFor($visibility));

            return $item;
        });
    }

    /** "Laporan Akhir (v2).PDF" → "laporan-akhir-v2.pdf": one dot, no path tricks. */
    public function safeFileName(string $name, string $extension): string
    {
        return (Str::slug($name) ?: 'file').'.'.strtolower($extension);
    }

    // -------------------------------------------------------------- edits

    public function rename(MediaItem $item, string $name): void
    {
        $item->update(['name' => Str::limit(trim($name), 200, '') ?: $item->name]);
    }

    /** @param  array<string, string|null>  $alt  locale → text */
    public function setAlt(MediaItem $item, array $alt): void
    {
        $item->setTranslations('alt', array_filter($alt, fn ($v) => is_string($v) && trim($v) !== ''));
        $item->save();
    }

    public function moveToFolder(MediaItem $item, ?int $folderId): void
    {
        $item->update(['folder_id' => $folderId]);
    }

    public function setVisibility(MediaItem $item, string $visibility): void
    {
        $visibility = $visibility === 'private' ? 'private' : 'public';
        $file = $item->file();
        if ($file === null || $item->visibility === $visibility) {
            return;
        }
        $target = $this->diskFor($visibility, $file->disk === RemoteStorage::DISK ? RemoteStorage::DISK : 'local');
        if ($file->disk !== $target) {
            $file->move($item, MediaItem::COLLECTION, $target);
        }
        $item->update(['visibility' => $visibility]);
        Audit::record('media.visibility', log: 'media', subject: $item, properties: ['visibility' => $visibility]);
    }

    /**
     * Rotate (degrees, multiple of 90) and/or crop (pixels on the original) an image; thumbnails are rebuilt.
     *
     * @param  array{x: int, y: int, width: int, height: int}|null  $crop  pixels on the original
     * @param  array{x: float, y: float, width: float, height: float}|null  $cropFraction  0–1 of the image (from the editor)
     */
    public function editImage(MediaItem $item, int $rotate = 0, ?array $crop = null, ?array $cropFraction = null): void
    {
        $file = $item->file();
        if (! $item->isImage() || $file === null) {
            throw new MediaRejected(__('media::media.errors.not_image'));
        }
        $tmpDir = storage_path('framework/dk-media/'.Str::random(8));
        File::ensureDirectoryExists($tmpDir);
        $tmp = $tmpDir.'/'.$file->file_name;

        try {
            $stream = Storage::disk($file->disk)->readStream($file->getPathRelativeToRoot());
            file_put_contents($tmp, $stream);
            $image = Image::load($tmp);
            if ($cropFraction !== null) {
                $w = $image->getWidth();
                $h = $image->getHeight();
                $crop = [
                    'x' => (int) round($cropFraction['x'] * $w), 'y' => (int) round($cropFraction['y'] * $h),
                    'width' => max(1, (int) round(min($cropFraction['width'], 1 - $cropFraction['x']) * $w)),
                    'height' => max(1, (int) round(min($cropFraction['height'], 1 - $cropFraction['y']) * $h)),
                ];
            }
            if ($crop !== null && $crop['width'] > 0 && $crop['height'] > 0) {
                $image->manualCrop($crop['width'], $crop['height'], max(0, $crop['x']), max(0, $crop['y']));
            }
            $rotate = (($rotate % 360) + 360) % 360;
            if ($rotate !== 0) {
                // Orientation rotates counter-clockwise; the UI speaks clockwise.
                $image->orientation(match ($rotate) {
                    90 => Orientation::Rotate270, 180 => Orientation::Rotate180, default => Orientation::Rotate90,
                });
            }
            $image->save();

            $item->addMedia($tmp)
                ->usingName($item->name)
                ->usingFileName($file->file_name)
                ->toMediaCollection(MediaItem::COLLECTION, $file->disk);
        } finally {
            File::deleteDirectory($tmpDir);
        }
        Audit::record('media.edited', log: 'media', subject: $item, properties: ['rotate' => $rotate, 'crop' => $crop]);
    }

    public function delete(MediaItem $item): void
    {
        Audit::record('media.deleted', log: 'media', subject: $item, properties: ['name' => $item->name]);
        $item->delete();
    }

    // ------------------------------------------------------------- folders

    public function createFolder(string $name, ?int $parentId = null): MediaFolder
    {
        return MediaFolder::create(['name' => Str::limit(trim($name), 150, '') ?: 'Folder', 'parent_id' => $parentId]);
    }

    /** Delete a folder; its files move to the parent folder. */
    public function deleteFolder(MediaFolder $folder): void
    {
        DB::transaction(function () use ($folder) {
            $ids = $folder->descendantIds();
            MediaItem::query()->whereIn('folder_id', $ids)->update(['folder_id' => $folder->parent_id]);
            // Deepest first, without relying on database cascades.
            MediaFolder::query()->whereIn('id', array_reverse($ids))->get()->sortByDesc(fn (MediaFolder $f) => array_search($f->id, $ids, true))->each->delete();
        });
    }

    // -------------------------------------------------------------- usages

    /**
     * Remember that $model uses these files in $field (replaces the previous list).
     *
     * @param  array<int|string|null>  $itemIds
     */
    public function syncUsage(Model $model, string $field, array $itemIds): void
    {
        $type = $model->getMorphClass();
        $id = (string) $model->getKey();
        $itemIds = array_values(array_unique(array_map('intval', array_filter($itemIds))));

        DB::transaction(function () use ($type, $id, $field, $itemIds) {
            MediaUsage::query()->where(['usable_type' => $type, 'usable_id' => $id, 'field' => $field])->whereNotIn('media_item_id', $itemIds)->delete();
            foreach ($itemIds as $itemId) {
                if (MediaItem::query()->whereKey($itemId)->exists()) {
                    MediaUsage::query()->firstOrCreate(['media_item_id' => $itemId, 'usable_type' => $type, 'usable_id' => $id, 'field' => $field]);
                }
            }
        });
    }

    public function forgetUsages(Model $model): void
    {
        MediaUsage::query()->where(['usable_type' => $model->getMorphClass(), 'usable_id' => (string) $model->getKey()])->delete();
    }

    /** @return list<string> readable "where is this used" lines */
    public function usageLabels(MediaItem $item): array
    {
        return $item->usages()->get()->map(function (MediaUsage $u) {
            $type = class_exists($u->usable_type) ? class_basename($u->usable_type) : $u->usable_type;

            return "{$type} #{$u->usable_id} · {$u->field}";
        })->all();
    }

    // ---------------------------------------------------------- disk moves

    /**
     * Move files to another storage (local | dk-remote), a chunk at a time.
     *
     * @return array{moved: int, failed: int, left: int}
     */
    public function moveStorage(string $storage, int $chunk = 50): array
    {
        $moved = 0;
        $failed = 0;
        $items = MediaItem::query()->with('media')->orderBy('id')->get()
            ->filter(fn (MediaItem $i) => ($f = $i->file()) !== null && $f->disk !== $this->diskFor($i->visibility, $storage))
            ->values();

        foreach ($items->take($chunk) as $item) {
            try {
                $item->file()?->move($item, MediaItem::COLLECTION, $this->diskFor($item->visibility, $storage));
                $moved++;
            } catch (Throwable $e) {
                report($e);
                $failed++;
            }
        }

        return ['moved' => $moved, 'failed' => $failed, 'left' => max(0, $items->count() - $moved)];
    }
}
