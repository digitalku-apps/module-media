<?php

declare(strict_types=1);

namespace Digitalku\Modules\Media\Livewire;

use Digitalku\Core\Localization\Locales;
use Digitalku\Modules\Media\MediaFolder;
use Digitalku\Modules\Media\MediaItem;
use Digitalku\Modules\Media\MediaManager;
use Digitalku\Modules\Media\MediaRejected;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Tools → Media. Also used as a picker (mode "pick"): clicking a file
 * dispatches dk-media-picked with its id and URL.
 */
class MediaLibrary extends Component
{
    use WithFileUploads, WithPagination;

    #[Url(as: 'folder')]
    public ?int $folderId = null;

    #[Url]
    public string $search = '';

    #[Url]
    public string $kind = '';

    #[Url]
    public string $view = 'grid';

    public string $mode = 'manage';

    /** @var list<UploadedFile> */
    public array $uploads = [];

    public string $uploadVisibility = 'public';

    public ?int $selectedId = null;

    public string $editName = '';

    /** @var array<string, string> */
    public array $editAlt = [];

    public string $newFolder = '';

    public function mount(string $mode = 'manage'): void
    {
        Gate::authorize('media.files.view');
        $this->mode = $mode === 'pick' ? 'pick' : 'manage';
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedKind(): void
    {
        $this->resetPage();
    }

    public function openFolder(?int $id): void
    {
        $this->folderId = $id !== null && MediaFolder::query()->whereKey($id)->exists() ? $id : null;
        $this->resetPage();
    }

    public function updatedUploads(): void
    {
        Gate::authorize('media.files.upload');
        $manager = app(MediaManager::class);
        $ok = 0;
        $errors = [];

        foreach ($this->uploads as $file) {
            try {
                $manager->upload($file, $this->folderId, $this->uploadVisibility, (int) auth()->id() ?: null);
                $ok++;
            } catch (MediaRejected $e) {
                $errors[] = $e->getMessage();
            }
        }
        $this->uploads = [];

        if ($ok > 0) {
            $this->dispatch('dk-toast', message: __('media::media.messages.uploaded', ['count' => $ok]), type: 'success');
        }
        foreach ($errors as $error) {
            $this->dispatch('dk-toast', message: $error, type: 'danger');
        }
        $this->resetPage();
    }

    public function createFolder(): void
    {
        Gate::authorize('media.files.upload');
        $this->validate(['newFolder' => ['required', 'string', 'max:150']], [], ['newFolder' => __('media::media.folder_name')]);
        app(MediaManager::class)->createFolder($this->newFolder, $this->folderId);
        $this->newFolder = '';
        $this->dispatch('dk-drawer-close', name: 'media-folder');
    }

    public function deleteFolder(int $id): void
    {
        Gate::authorize('media.files.delete');
        $folder = MediaFolder::query()->findOrFail($id);
        $parent = $folder->parent_id;
        app(MediaManager::class)->deleteFolder($folder);
        if ($this->folderId === $id) {
            $this->folderId = $parent;
        }
        $this->dispatch('dk-toast', message: __('media::media.messages.folder_deleted'), type: 'success');
    }

    public function select(int $id): void
    {
        $item = MediaItem::query()->findOrFail($id);
        if ($this->mode === 'pick') {
            if ($item->visibility !== 'public') {
                $this->dispatch('dk-toast', message: __('media::media.messages.private_pick'), type: 'warning');

                return;
            }
            $this->dispatch('dk-media-picked', id: $item->id, url: $item->url(), thumb: $item->url('small'), name: $item->name, alt: $item->altText(), kind: $item->kind);

            return;
        }
        $this->selectedId = $item->id;
        $this->editName = $item->name;
        $this->editAlt = [];
        foreach (Locales::active() as $locale) {
            $this->editAlt[$locale] = (string) $item->getTranslation('alt', $locale, false);
        }
        $this->dispatch('dk-drawer-open', name: 'media-detail');
    }

    public function saveDetails(): void
    {
        $item = $this->selected() ?? abort(404);
        Gate::authorize('media.files.update');
        $this->validate(['editName' => ['required', 'string', 'max:200'], 'editAlt.*' => ['nullable', 'string', 'max:300']]);
        $manager = app(MediaManager::class);
        $manager->rename($item, $this->editName);
        $manager->setAlt($item, $this->editAlt);
        $this->dispatch('dk-toast', message: __('media::media.messages.saved'), type: 'success');
    }

    public function setVisibility(string $visibility): void
    {
        $item = $this->selected() ?? abort(404);
        Gate::authorize('media.files.update');
        app(MediaManager::class)->setVisibility($item, $visibility);
    }

    public function moveTo(?int $folderId): void
    {
        $item = $this->selected() ?? abort(404);
        Gate::authorize('media.files.update');
        app(MediaManager::class)->moveToFolder($item, $folderId !== null && MediaFolder::query()->whereKey($folderId)->exists() ? $folderId : null);
        $this->dispatch('dk-toast', message: __('media::media.messages.moved'), type: 'success');
    }

    /**
     * @param  array{x?: int|float, y?: int|float, width?: int|float, height?: int|float}|null  $crop  fractions (0–1) of the shown image
     */
    public function editImage(int $rotate = 0, ?array $crop = null): void
    {
        $item = $this->selected() ?? abort(404);
        Gate::authorize('media.files.update');
        $box = null;
        if ($crop !== null && isset($crop['width'], $crop['height']) && $crop['width'] > 0 && $crop['height'] > 0) {
            $clamp = fn ($v) => min(1.0, max(0.0, (float) $v));
            $box = ['x' => $clamp($crop['x'] ?? 0), 'y' => $clamp($crop['y'] ?? 0), 'width' => $clamp($crop['width']), 'height' => $clamp($crop['height'])];
        }

        try {
            app(MediaManager::class)->editImage($item, $rotate, cropFraction: $box);
        } catch (MediaRejected $e) {
            $this->dispatch('dk-toast', message: $e->getMessage(), type: 'danger');

            return;
        }
        $this->dispatch('dk-toast', message: __('media::media.messages.edited'), type: 'success');
    }

    public function deleteSelected(): void
    {
        $item = $this->selected() ?? abort(404);
        Gate::authorize('media.files.delete');
        app(MediaManager::class)->delete($item);
        $this->selectedId = null;
        $this->dispatch('dk-drawer-close', name: 'media-detail');
        $this->dispatch('dk-toast', message: __('media::media.messages.deleted'), type: 'success');
    }

    public function selected(): ?MediaItem
    {
        return $this->selectedId !== null ? MediaItem::query()->with(['media', 'usages'])->find($this->selectedId) : null;
    }

    public function render(): View
    {
        $folder = $this->folderId !== null ? MediaFolder::query()->find($this->folderId) : null;
        $searching = trim($this->search) !== '';

        $items = MediaItem::query()->with('media')
            ->when(! $searching, fn (Builder $q) => $q->where('folder_id', $this->folderId))
            ->when($searching, fn (Builder $q) => $q->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->search)).'%'))
            ->when(in_array($this->kind, MediaItem::KINDS, true), fn (Builder $q) => $q->where('kind', $this->kind))
            ->latest('id')
            ->paginate(48);

        $manager = app(MediaManager::class);

        return view('media::livewire.library', [
            'folder' => $folder,
            'breadcrumbs' => $folder?->breadcrumbs() ?? [],
            'folders' => $searching ? collect() : MediaFolder::query()->where('parent_id', $this->folderId)->orderBy('name')->get(),
            'allFolders' => MediaFolder::query()->orderBy('name')->get(),
            'items' => $items,
            'selected' => $this->selected(),
            'accept' => implode(',', array_map(fn ($e) => '.'.$e, $manager->allowedExtensions())),
            'maxMb' => (int) round($manager->largestMaxSize() / 1048576),
            'locales' => Locales::active(),
            'can' => [
                'upload' => Gate::allows('media.files.upload'),
                'update' => Gate::allows('media.files.update'),
                'delete' => Gate::allows('media.files.delete'),
            ],
        ]);
    }
}
