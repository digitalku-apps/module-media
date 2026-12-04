<?php

declare(strict_types=1);

namespace Digitalku\Modules\Media;

use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Core\Health\HealthRegistry;
use Digitalku\Core\Health\Result;
use Digitalku\Core\Menu\MenuRegistry;
use Digitalku\Core\Modules\ModuleServiceProvider;
use Digitalku\Core\Settings\Card;
use Digitalku\Core\Settings\SettingsRegistry;
use Digitalku\Core\System\RemoteStorage;
use Digitalku\Core\UI\MediaPicker as CorePicker;
use Digitalku\Modules\Media\Livewire\MediaLibrary;
use Digitalku\Modules\Media\Livewire\MediaPicker;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

class MediaServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'media';
    }

    public function register(): void
    {
        parent::register();

        $this->app->singleton(MediaManager::class);

        // spatie/laravel-medialibrary: our table, no image optimizer binaries (shared hosting), no queue by default.
        config([
            'media-library.media_model' => Media::class,
            'media-library.image_optimizers' => [],
            'media-library.queue_conversions_by_default' => false,
            'media-library.prefix' => 'media',
            'media-library.max_file_size' => 1024 * 1024 * 1024,
        ]);
    }

    public function boot(): void
    {
        parent::boot();

        Livewire::component('dk-media-library', MediaLibrary::class);
        Livewire::component('dk-media-picker', MediaPicker::class);

        // "Choose from media" in core image/file fields and the editor (not on the media page itself).
        $this->app->make(CorePicker::class)->register('dk-media-picker', fn () => Gate::allows('media.files.view') && ! request()->routeIs('dk.media.admin.*'));

        // Livewire's temporary upload limit follows the largest category limit.
        $this->app->booted(function () {
            try {
                $kb = (int) ceil(app(MediaManager::class)->largestMaxSize() / 1024);
                config(['livewire.temporary_file_upload.rules' => ['required', 'file', 'max:'.$kb]]);
            } catch (\Throwable) {
                // settings table not ready (installing)
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([Console\MoveCommand::class]);
        }
    }

    public function permissions(PermissionRegistry $permissions): void
    {
        $permissions->group('media', 'media::media.permissions.group')
            ->resource('files', ['view', 'upload', 'update', 'delete'], 'media::media.permissions.files');
        $permissions->grant(PermissionRegistry::ADMIN, 'media.*');
    }

    public function menus(MenuRegistry $menu): void
    {
        $menu->item('media')->label('media::media.menu')->icon('images')->route('dk.media.admin.index')
            ->can('media.files.view')->group('main')->order(50);
    }

    public function settings(SettingsRegistry $settings): void
    {
        $settings->category('storage', 'dk::storage.label')->card('media', 'media::media.settings.label', function (Card $c) {
            $l = fn (string $key) => "media::media.settings.{$key}";
            $c->description($l('description'));
            $c->select('disk')->label($l('disk'))->help($l('disk_help'))->default('local')
                ->options(fn () => RemoteStorage::diskOptions())->rules('required|in:local,'.RemoteStorage::DISK);
            foreach (MediaManager::CATEGORIES as $category) {
                $c->text($category.'_extensions')->label(__('media::media.settings.extensions', ['kind' => __('media::media.kinds.'.$category)]))
                    ->default(MediaManager::DEFAULTS[$category]['extensions'])->rules('required|string|max:500');
                $c->number($category.'_max')->label(__('media::media.settings.max', ['kind' => __('media::media.kinds.'.$category)]))
                    ->default(MediaManager::DEFAULTS[$category]['max'])->rules('required|integer|min:1|max:2048');
            }
            $c->keywords(['media', 'upload', 'gambar', 'file', 'ukuran', 'ekstensi']);
        });
    }

    public function health(HealthRegistry $health): void
    {
        $health->check('storage_link', 'folders', 'media::media.health.link', function (): Result {
            return is_link(public_path('storage')) || is_dir(public_path('storage'))
                ? Result::ok(__('media::media.health.link_ok'))
                : Result::failed(__('media::media.health.link_missing'), 'php artisan storage:link');
        }, 30);
    }
}
