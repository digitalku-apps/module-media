# Module Media

The media manager of Digitalku apps, based on `spatie/laravel-medialibrary` (table `dk_media`). Spec: `docs/spec/09-operasional.md` §9.

- Nested folders, multi-file upload (drag & drop), search, type filter, grid/list view.
- A detail drawer: name, alt text per language, size, access, folder, link, **where it is used**.
- Images: crop, rotate, automatic `small`/`medium`/`large` thumbnails in WebP (`dk-media.sizes`).
- Extension and size limits per type (image, document, video, audio) in Settings → Storage → Media.
- Dangerous files are always rejected (`.php`, `.exe`, `.svg`, `.html`, double names such as `x.php.jpg`, …).
  The file type is checked from its contents (finfo), not just the extension; an image must be readable as an image.
- Public (disk `public` / S3-R2) or private (disk `local` / S3-R2): a private file is only reachable through the signed link
  `dk.media.file` (valid for `dk-media.private_link_minutes`).
- The disk for new files: local or S3/R2. Old files are moved in stages: `php artisan dk:media:move dk-remote [--chunk=50] [--all]`.
- Permissions `media.files.view|upload|update|delete`; the Admin gets all of them by default.

## For modules/apps

```php
$item = app(MediaManager::class)->upload($uploadedFile, folderId: null, visibility: 'private');
$item->url('medium');                                          // a public URL or a signed link
app(MediaManager::class)->syncUsage($post, 'cover', [$item->id]); // record "where it is used"
```

The media picker: this module registers `dk-media-picker` with `Digitalku\Core\UI\MediaPicker`. As a result, all `image`/`file`
fields (including the logo in Settings) get a **Choose from media** button, and the Tiptap editor's image button opens the
picker (without this module: a normal upload / enter a URL). The chosen value is stored as a URL. A private file cannot be chosen.
Turn it off per field with `->mediaPicker(false)`. From JS: `dk.media.pick((m) => ..., { kind: 'image' })`.

## License
AGPL-3.0-only. See `LICENSE`.
