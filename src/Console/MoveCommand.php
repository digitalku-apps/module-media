<?php

declare(strict_types=1);

namespace Digitalku\Modules\Media\Console;

use Digitalku\Core\System\RemoteStorage;
use Digitalku\Modules\Media\MediaManager;
use Illuminate\Console\Command;

/** Move existing files to another storage, a chunk at a time (spec 09 §9). */
class MoveCommand extends Command
{
    protected $signature = 'dk:media:move
        {disk : local or dk-remote}
        {--chunk=50 : Files per run}
        {--all : Keep going until every file is moved}';

    protected $description = 'Move media files to another disk';

    public function handle(MediaManager $media): int
    {
        $disk = (string) $this->argument('disk');
        if (! in_array($disk, ['local', RemoteStorage::DISK], true) || ($disk === RemoteStorage::DISK && ! RemoteStorage::configured())) {
            $this->components->error(__('media::media.errors.disk', ['disk' => $disk]));

            return self::FAILURE;
        }

        do {
            $result = $media->moveStorage($disk, max(1, (int) $this->option('chunk')));
            $this->components->twoColumnDetail(__('media::media.cli.moved', ['moved' => $result['moved'], 'failed' => $result['failed']]), __('media::media.cli.left', ['left' => $result['left']]));
        } while ($this->option('all') && $result['left'] > 0 && $result['moved'] > 0);

        return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
