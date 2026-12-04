<?php

use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Modules\Media\Tests\Fixtures\User;
use Digitalku\Modules\Media\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
})->in('Feature');

function makeUser(string $username, array $roles = []): User
{
    $user = User::create(['name' => ucfirst($username), 'username' => $username, 'email' => "{$username}@example.test", 'password' => 'Secret123']);
    if ($roles !== []) {
        app(PermissionRegistry::class)->sync();
        $user->assignRole($roles);
        $user->enableTwoFactor('totp', ['aaaaa-bbbbb'], 'JBSWY3DPEHPK3PXP');
    }

    return $user;
}

/** A real PNG (GD) — fake images from UploadedFile::fake() are fine too, this one has known pixels. */
function pngUpload(string $name = 'foto.png', int $width = 400, int $height = 200): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'dkimg').'.png';
    $img = imagecreatetruecolor($width, $height);
    imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
    imagepng($img, $path);

    return UploadedFile::fake()->createWithContent($name, (string) file_get_contents($path));
}

function fileUpload(string $name, string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}
