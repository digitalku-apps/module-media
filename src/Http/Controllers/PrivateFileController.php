<?php

declare(strict_types=1);

namespace Digitalku\Modules\Media\Http\Controllers;

use Digitalku\Modules\Media\MediaItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class PrivateFileController
{
    public function __invoke(Request $request, int $item): Response
    {
        $media = MediaItem::query()->with('media')->findOrFail($item);
        $file = $media->file() ?? abort(404);
        $size = (string) $request->query('size', '');
        $path = $size !== '' && $file->hasGeneratedConversion($size) ? $file->getPathRelativeToRoot($size) : $file->getPathRelativeToRoot();
        $disk = $size !== '' ? ($file->conversions_disk ?: $file->disk) : $file->disk;
        $mime = $size !== '' ? 'image/webp' : (string) $file->mime_type;

        // Images, PDF, audio and video open in the browser; everything else downloads.
        $inline = str_starts_with($mime, 'image/') || in_array($mime, ['application/pdf'], true) || str_starts_with($mime, 'video/') || str_starts_with($mime, 'audio/');

        return Storage::disk($disk)->response($path, $file->file_name, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'",
        ], $inline ? 'inline' : 'attachment');
    }
}
