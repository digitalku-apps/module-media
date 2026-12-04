<?php

use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Core\UI\MediaPicker;
use Digitalku\Modules\Media\Livewire\MediaLibrary;
use Digitalku\Modules\Media\MediaFolder;
use Digitalku\Modules\Media\MediaItem;
use Digitalku\Modules\Media\MediaManager;
use Livewire\Livewire;

it('shows the library to admins and uploads through Livewire', function () {
    $this->actingAs(makeUser('admin', [PermissionRegistry::ADMIN]));
    $this->get(route('dk.media.admin.index'))->assertOk()->assertSee(__('media::media.upload'));

    Livewire::test(MediaLibrary::class)
        ->set('uploads', [pngUpload('satu.png'), fileUpload('jahat.php', '<?php echo 1;')])
        ->assertDispatched('dk-toast', type: 'success')
        ->assertDispatched('dk-toast', type: 'danger')
        ->assertSee('satu');

    expect(MediaItem::query()->pluck('name')->all())->toBe(['satu']);
});

it('edits details, alt text and folders', function () {
    $this->actingAs(makeUser('admin', [PermissionRegistry::ADMIN]));
    $item = app(MediaManager::class)->upload(pngUpload('lama.png'));

    Livewire::test(MediaLibrary::class)
        ->set('newFolder', 'Galeri')->call('createFolder')
        ->call('select', $item->id)->assertDispatched('dk-drawer-open', name: 'media-detail')
        ->set('editName', 'Gedung Rektorat')->set('editAlt.id', 'Foto gedung')->set('editAlt.en', 'Building photo')
        ->call('saveDetails')
        ->call('moveTo', MediaFolder::query()->value('id'))
        ->set('search', 'rektorat')->assertSee('Gedung Rektorat');

    $item->refresh();
    expect($item->name)->toBe('Gedung Rektorat')
        ->and($item->altText('en'))->toBe('Building photo')
        ->and($item->folder?->name)->toBe('Galeri');
});

it('picks a file in picker mode', function () {
    $this->actingAs(makeUser('admin', [PermissionRegistry::ADMIN]));
    $item = app(MediaManager::class)->upload(pngUpload());

    Livewire::test(MediaLibrary::class, ['mode' => 'pick'])->call('select', $item->id)
        ->assertDispatched('dk-media-picked', id: $item->id)->assertNotDispatched('dk-drawer-open');
});

it('needs the media permissions', function () {
    $this->actingAs(makeUser('plain'))->get(route('dk.media.admin.index'))->assertForbidden();

    $viewer = makeUser('viewer');
    app(PermissionRegistry::class)->sync();
    $viewer->givePermissionTo('media.files.view');
    $this->actingAs($viewer);
    Livewire::test(MediaLibrary::class)->set('uploads', [pngUpload()])->assertForbidden();
});

it('offers itself as the core media picker, without private files', function () {
    $this->actingAs(makeUser('admin', [PermissionRegistry::ADMIN]));
    $core = app(MediaPicker::class);
    expect($core->component())->toBe('dk-media-picker')->and($core->available())->toBeTrue();

    $public = app(MediaManager::class)->upload(pngUpload());
    $private = app(MediaManager::class)->upload(pngUpload('rahasia.png'), null, 'private');

    Livewire::test(Digitalku\Modules\Media\Livewire\MediaPicker::class)
        ->dispatch('dk-media-picker-kind', kind: 'document')->assertSet('kind', 'document')
        ->dispatch('dk-media-picker-kind', kind: 'image')->assertSet('kind', 'image')
        ->call('select', $private->id)->assertNotDispatched('dk-media-picked')
        ->call('select', $public->id)->assertDispatched('dk-media-picked', id: $public->id, url: $public->url());

    $this->actingAs(makeUser('guest'));
    expect($core->available())->toBeFalse();
});
