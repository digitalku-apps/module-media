# Module Media

Manajer media app Digitalku, berbasis `spatie/laravel-medialibrary` (tabel `dk_media`). Spec: `docs/spec/09-operasional.md` §9.

- Folder bertingkat, upload banyak file (drag & drop), pencarian, filter jenis, tampilan grid/list.
- Drawer detail: nama, teks alternatif per bahasa, ukuran, akses, folder, tautan, **dipakai di mana**.
- Gambar: potong, putar, thumbnail otomatis `small`/`medium`/`large` dalam WebP (`dk-media.sizes`).
- Batas ekstensi dan ukuran per jenis (gambar, dokumen, video, audio) di Pengaturan → Penyimpanan → Media.
- File berbahaya selalu ditolak (`.php`, `.exe`, `.svg`, `.html`, nama ganda seperti `x.php.jpg`, …).
  Jenis file dicek dari isinya (finfo), bukan hanya ekstensi; gambar harus bisa dibaca sebagai gambar.
- Publik (disk `public` / S3-R2) atau privat (disk `local` / S3-R2): file privat hanya lewat tautan bertanda tangan
  `dk.media.file` (berlaku `dk-media.private_link_minutes`).
- Disk penyimpanan file baru: lokal atau S3/R2. File lama dipindah bertahap: `php artisan dk:media:move dk-remote [--chunk=50] [--all]`.
- Izin `media.files.view|upload|update|delete`; Admin mendapat semuanya secara default.

## Untuk modul/app

```php
$item = app(MediaManager::class)->upload($uploadedFile, folderId: null, visibility: 'private');
$item->url('medium');                                          // URL publik atau tautan bertanda tangan
app(MediaManager::class)->syncUsage($post, 'cover', [$item->id]); // catat "dipakai di mana"
```

Pemilih media: modul ini mendaftarkan `dk-media-picker` ke `Digitalku\Core\UI\MediaPicker`. Hasilnya, semua field
`image`/`file` (termasuk logo di Pengaturan) punya tombol **Pilih dari media**, dan tombol gambar editor Tiptap membuka
pemilih (tanpa modul ini: unggah biasa / isi URL). Nilai yang dipilih disimpan sebagai URL. File privat tidak bisa dipilih.
Matikan per field dengan `->mediaPicker(false)`. Dari JS: `dk.media.pick((m) => ..., { kind: 'image' })`.

## Lisensi
AGPL-3.0-only + syarat atribusi Pasal 7(b). Lihat `LICENSE`.
