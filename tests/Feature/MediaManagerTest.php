<?php

use Digitalku\Modules\Media\Media;
use Digitalku\Modules\Media\MediaFolder;
use Digitalku\Modules\Media\MediaItem;
use Digitalku\Modules\Media\MediaManager;
use Digitalku\Modules\Media\MediaRejected;
use Digitalku\Modules\Media\MediaUsage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function media(): MediaManager
{
    return app(MediaManager::class);
}

it('uploads an image with WebP thumbnails', function () {
    $item = media()->upload(pngUpload('Foto Wisuda (1).PNG', 2000, 1000));
    $file = $item->file();

    expect($item->kind)->toBe('image')
        ->and($item->name)->toBe('Foto Wisuda (1)')
        ->and($file->disk)->toBe('public')
        ->and($file->file_name)->toBe('foto-wisuda-1.png')
        ->and($file->hasGeneratedConversion('small'))->toBeTrue()
        ->and($file->hasGeneratedConversion('large'))->toBeTrue();
    Storage::disk('public')->assertExists($file->getPathRelativeToRoot('medium'));
    expect(getimagesizefromstring(Storage::disk('public')->get($file->getPathRelativeToRoot('medium')))[0])->toBe(800)
        ->and($item->url('small'))->toEndWith('.webp');
});

it('refuses dangerous or mismatched files', function (UploadedFile $file, string $error) {
    $phrase = explode(':', strtr(__('media::media.errors.'.$error), ['":name" ' => '']))[0];
    expect(fn () => media()->upload($file))->toThrow(MediaRejected::class, '"'.$file->getClientOriginalName().'" '.$phrase);
    expect(MediaItem::query()->count())->toBe(0);
})->with([
    'php as jpg' => fn () => [fileUpload('foto.jpg', '<?php system($_GET["c"]);'), 'blocked'],
    'html as png' => fn () => [fileUpload('foto.png', '<html><script>alert(1)</script></html>'), 'blocked'],
    'double extension' => fn () => [pngUpload('shell.php.png'), 'blocked'],
    'exe' => fn () => [fileUpload('setup.exe', "MZ\x90\x00"), 'blocked'],
    'svg' => fn () => [fileUpload('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'), 'blocked'],
    'unknown extension' => fn () => [fileUpload('data.xyz', 'abc'), 'type'],
    'text as pdf' => fn () => [fileUpload('laporan.pdf', 'just text'), 'mismatch'],
]);

it('checks the size limit per category', function () {
    settings()->set('storage.media.document_max', 1);
    expect(fn () => media()->upload(UploadedFile::fake()->create('besar.pdf', 2048, 'application/pdf')))
        ->toThrow(MediaRejected::class, '1 MB');
});

it('accepts documents, including office files', function () {
    $zip = tempnam(sys_get_temp_dir(), 'dkdocx');
    $archive = new ZipArchive;
    $archive->open($zip, ZipArchive::OVERWRITE);
    $archive->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
    $archive->addFromString('word/document.xml', '<w:document/>');
    $archive->close();

    $docx = media()->upload(new UploadedFile($zip, 'surat.docx', null, null, true));
    $pdf = media()->upload(fileUpload('panduan.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"));
    $csv = media()->upload(fileUpload('nilai.csv', "nim,nilai\n1,A\n"));

    expect([$docx->kind, $pdf->kind, $csv->kind])->toBe(['document', 'document', 'document'])
        ->and($pdf->file()->hasGeneratedConversion('small'))->toBeFalse();
});

it('serves private files only through signed links', function () {
    $item = media()->upload(fileUpload('ijazah.pdf', "%PDF-1.4\n%%EOF"), visibility: 'private');

    expect($item->file()->disk)->toBe('local');
    Storage::disk('local')->assertExists($item->file()->getPathRelativeToRoot());

    $url = $item->url();
    expect($url)->toContain('signature=');
    $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get(route('dk.media.file', ['item' => $item->id]))->assertForbidden();
    $this->travel(2)->hours();
    $this->get($url)->assertForbidden();
});

it('moves files between public and private', function () {
    $item = media()->upload(pngUpload());
    media()->setVisibility($item, 'private');
    $item->refresh();

    expect($item->visibility)->toBe('private')
        ->and($item->file()->disk)->toBe('local')
        ->and($item->file()->hasGeneratedConversion('small'))->toBeTrue()
        ->and(MediaItem::query()->count())->toBe(1);
    $this->get($item->url('small'))->assertOk()->assertHeader('Content-Type', 'image/webp');
});

it('rotates and crops images', function () {
    $item = media()->upload(pngUpload('x.png', 400, 200));

    media()->editImage($item, 90);
    $size = getimagesizefromstring(Storage::disk('public')->get($item->refresh()->file()->getPathRelativeToRoot()));
    expect([$size[0], $size[1]])->toBe([200, 400]);

    media()->editImage($item, 0, ['x' => 10, 'y' => 20, 'width' => 100, 'height' => 50]);
    $file = $item->refresh()->file();
    $size = getimagesizefromstring(Storage::disk('public')->get($file->getPathRelativeToRoot()));
    expect([$size[0], $size[1]])->toBe([100, 50])
        ->and($file->hasGeneratedConversion('small'))->toBeTrue()
        ->and(Media::query()->count())->toBe(1);
});

it('organises files in folders', function () {
    $root = media()->createFolder('Dokumen');
    $child = media()->createFolder('2026', $root->id);
    $item = media()->upload(pngUpload(), $child->id);

    expect($child->breadcrumbs())->toHaveCount(2)
        ->and($root->descendantIds())->toBe([$root->id, $child->id]);

    media()->deleteFolder($root);

    expect(MediaFolder::query()->count())->toBe(0)
        ->and($item->refresh()->folder_id)->toBeNull();
});

it('tracks where files are used', function () {
    $user = makeUser('alice');
    $a = media()->upload(pngUpload('a.png'));
    $b = media()->upload(pngUpload('b.png'));

    media()->syncUsage($user, 'avatar', [$a->id, $b->id]);
    media()->syncUsage($user, 'avatar', [$b->id]);

    expect($a->usages()->count())->toBe(0)
        ->and(media()->usageLabels($b))->toBe(['User #'.$user->id.' · avatar']);

    media()->delete($b);
    expect(MediaUsage::query()->count())->toBe(0);
    Storage::disk('public')->assertMissing($b->id.'/b.png');
});

it('moves old files to the chosen storage in chunks', function () {
    $item = media()->upload(pngUpload());
    // Simulate a file left on the wrong disk.
    $item->file()->move($item, MediaItem::COLLECTION, 'local');

    $result = media()->moveStorage('local');

    expect($result)->toBe(['moved' => 1, 'failed' => 0, 'left' => 0])
        ->and($item->refresh()->file()->disk)->toBe('public');
    $this->artisan('dk:media:move', ['disk' => 'dk-remote'])->assertFailed();
    $this->artisan('dk:media:move', ['disk' => 'local'])->assertSuccessful();
});
