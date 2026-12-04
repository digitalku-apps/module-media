<?php

declare(strict_types=1);

namespace Digitalku\Modules\Media\Livewire;

use Digitalku\Modules\Media\MediaItem;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;

/**
 * The library in "pick" mode, shown in core's dk-media-picker drawer.
 * Same as MediaLibrary but its filters stay out of the page URL.
 */
class MediaPicker extends MediaLibrary
{
    public ?int $folderId = null;

    public string $search = '';

    public string $kind = '';

    public string $view = 'grid';

    public string $mode = 'pick';

    public function mount(string $mode = 'pick'): void
    {
        Gate::authorize('media.files.view');
        $this->mode = 'pick';
    }

    #[On('dk-media-picker-kind')]
    public function setKind(string $kind = ''): void
    {
        $this->kind = in_array($kind, MediaItem::KINDS, true) ? $kind : '';
        $this->resetPage();
    }
}
