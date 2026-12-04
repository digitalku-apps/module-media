@php
    $t = fn (string $key, array $r = []) => __('media::media.'.$key, $r);
    $icons = ['image' => 'image', 'document' => 'file-text', 'video' => 'film', 'audio' => 'music', 'other' => 'file'];
@endphp
<div class="space-y-4"
     x-data="{ dragging: false, progress: null }"
     @if ($mode === 'pick') x-init="if ((window.dk?.media?.kind ?? '') !== $wire.kind) $wire.setKind(window.dk?.media?.kind ?? '')" @endif
     @dragover.prevent="dragging = {{ $can['upload'] ? 'true' : 'false' }}"
     @dragleave.prevent="if (! $el.contains($event.relatedTarget)) dragging = false"
     @drop.prevent="dragging = false; if ({{ $can['upload'] ? 'true' : 'false' }} && $event.dataTransfer.files.length && dk.upload.check($event.dataTransfer.files)) { progress = 0; $wire.uploadMultiple('uploads', $event.dataTransfer.files, () => progress = null, () => { progress = null; dk.upload.failed() }, (e) => progress = e.detail.progress) }">

    {{-- Toolbar --}}
    <div class="flex flex-wrap items-center gap-2">
        <nav class="me-auto flex flex-wrap items-center gap-1 text-sm" aria-label="{{ $t('folders') }}">
            <button type="button" wire:click="openFolder(null)" class="rounded px-1.5 py-0.5 font-medium text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800">{{ $t('all_files') }}</button>
            @foreach ($breadcrumbs as $crumb)
                <x-dk::icon name="chevron-right" class="size-4 text-gray-400 rtl:-scale-x-100" />
                <button type="button" wire:click="openFolder({{ $crumb->id }})" class="rounded px-1.5 py-0.5 text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800">{{ $crumb->name }}</button>
            @endforeach
        </nav>
        <input type="search" wire:model.live.debounce.400ms="search" placeholder="{{ $t('search') }}" class="dk-input h-9 w-48" aria-label="{{ $t('search') }}">
        <select wire:model.live="kind" class="dk-input h-9 w-auto" aria-label="{{ $t('kind') }}">
            <option value="">{{ $t('all_kinds') }}</option>
            @foreach (\Digitalku\Modules\Media\MediaItem::KINDS as $k)
                <option value="{{ $k }}">{{ $t('kinds.'.$k) }}</option>
            @endforeach
        </select>
        <div class="inline-flex rounded-md border border-gray-300 dark:border-gray-700" role="group">
            <button type="button" wire:click="$set('view', 'grid')" @class(['p-2', 'bg-gray-100 dark:bg-gray-800' => $view === 'grid']) aria-label="{{ $t('grid') }}"><x-dk::icon name="layout-grid" class="size-4" /></button>
            <button type="button" wire:click="$set('view', 'list')" @class(['p-2', 'bg-gray-100 dark:bg-gray-800' => $view === 'list']) aria-label="{{ $t('list') }}"><x-dk::icon name="list" class="size-4" /></button>
        </div>
        @if ($can['upload'])
            <x-dk::button variant="outline" size="sm" icon="folder-plus" @click="dk.drawer.open('media-folder')">{{ $t('new_folder') }}</x-dk::button>
            <select wire:model="uploadVisibility" class="dk-input h-9 w-auto" aria-label="{{ $t('visibility') }}">
                <option value="public">{{ $t('public') }}</option>
                <option value="private">{{ $t('private') }}</option>
            </select>
            <label class="inline-flex h-8 cursor-pointer items-center gap-2 rounded-md bg-primary-600 px-3 text-xs font-medium text-white hover:bg-primary-700">
                <x-dk::icon name="upload" class="size-4" /> {{ $t('upload') }}
                <input type="file" multiple class="sr-only" accept="{{ $accept }}" wire:model="uploads"
                       x-on:livewire-upload-start="progress = 0" x-on:livewire-upload-finish="progress = null"
                       x-on:livewire-upload-error="progress = null" x-on:livewire-upload-progress="progress = $event.detail.progress">
            </label>
        @endif
    </div>

    @if ($can['upload'])
        <div x-show="dragging || progress !== null" x-cloak
             class="flex items-center justify-center rounded-lg border-2 border-dashed border-primary-400 bg-primary-50 p-6 text-sm text-primary-700 dark:bg-primary-950 dark:text-primary-300">
            <span x-show="progress === null">{{ $t('drop_here', ['max' => $maxMb]) }}</span>
            <span x-show="progress !== null" x-text="@js($t('uploading')) + ' ' + progress + '%'"></span>
        </div>
    @endif
    @error('uploads.*')<p class="text-sm text-danger-600">{{ $message }}</p>@enderror

    {{-- Folders --}}
    @if ($folders->isNotEmpty())
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
            @foreach ($folders as $f)
                <div wire:key="folder-{{ $f->id }}" class="group relative flex items-center gap-2 rounded-lg border border-gray-200 bg-white p-3 hover:border-primary-400 dark:border-gray-800 dark:bg-gray-900">
                    <button type="button" wire:click="openFolder({{ $f->id }})" class="flex min-w-0 flex-1 items-center gap-2 text-start">
                        <x-dk::icon name="folder" class="size-5 shrink-0 text-warning-500" />
                        <span class="truncate text-sm font-medium">{{ $f->name }}</span>
                    </button>
                    @if ($can['delete'] && $mode === 'manage')
                        <button type="button" class="hidden text-gray-400 hover:text-danger-600 group-hover:block" aria-label="{{ $t('delete_folder') }}"
                                @click="dk.confirm({ message: @js($t('delete_folder_confirm')), danger: true }).then(ok => ok && $wire.deleteFolder({{ $f->id }}))">
                            <x-dk::icon name="trash-2" class="size-4" />
                        </button>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    {{-- Files --}}
    @if ($items->isEmpty())
        <x-dk::empty-state icon="images" :title="$t('empty')" :description="$can['upload'] ? $t('empty_help') : null" />
    @elseif ($view === 'grid')
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
            @foreach ($items as $item)
                <button type="button" wire:key="item-{{ $item->id }}" wire:click="select({{ $item->id }})"
                        class="group overflow-hidden rounded-lg border border-gray-200 bg-white text-start hover:border-primary-400 focus-visible:outline-2 focus-visible:outline-primary-500 dark:border-gray-800 dark:bg-gray-900">
                    <div class="flex aspect-square items-center justify-center bg-gray-50 dark:bg-gray-800">
                        @if ($item->isImage() && ($thumb = $item->url('small')))
                            <img src="{{ $thumb }}" alt="{{ $item->altText() }}" loading="lazy" class="size-full object-cover">
                        @else
                            <x-dk::icon :name="$icons[$item->kind] ?? 'file'" class="size-10 text-gray-400" />
                        @endif
                    </div>
                    <div class="flex items-center gap-1 p-2">
                        @if ($item->isPrivate())<x-dk::icon name="lock" class="size-3.5 shrink-0 text-gray-400" />@endif
                        <span class="truncate text-xs">{{ $item->name }}</span>
                    </div>
                </button>
            @endforeach
        </div>
    @else
        <div class="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-800">
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                    @foreach ($items as $item)
                        @php $file = $item->file(); @endphp
                        <tr wire:key="row-{{ $item->id }}" wire:click="select({{ $item->id }})" class="cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800">
                            <td class="w-12 p-2">
                                @if ($item->isImage() && ($thumb = $item->url('small')))
                                    <img src="{{ $thumb }}" alt="" class="size-10 rounded object-cover">
                                @else
                                    <x-dk::icon :name="$icons[$item->kind] ?? 'file'" class="size-6 text-gray-400" />
                                @endif
                            </td>
                            <td class="p-2 font-medium">{{ $item->name }} @if ($item->isPrivate())<x-dk::icon name="lock" class="inline size-3.5 text-gray-400" />@endif</td>
                            <td class="hidden p-2 text-gray-500 sm:table-cell">{{ $t('kinds.'.$item->kind) }}</td>
                            <td class="hidden p-2 text-gray-500 md:table-cell" dir="ltr">{{ $file ? \Illuminate\Support\Number::fileSize($file->size, 1) : '—' }}</td>
                            <td class="hidden p-2 text-gray-500 md:table-cell">{{ $item->created_at?->isoFormat('LL') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    {{ $items->links() }}

    {{-- New folder --}}
    <x-dk::drawer name="media-folder" :title="$t('new_folder')" size="sm" :confirm-dirty="false">
        <form id="dk-media-folder" wire:submit="createFolder" class="space-y-4">
            <x-dk::field :label="$t('folder_name')" for="dk-media-folder-name" :error="$errors->first('newFolder')" required>
                <input id="dk-media-folder-name" type="text" wire:model="newFolder" maxlength="150" class="dk-input">
            </x-dk::field>
        </form>
        <x-slot:footer>
            <x-dk::button type="submit" form="dk-media-folder" icon="folder-plus">{{ $t('create') }}</x-dk::button>
        </x-slot:footer>
    </x-dk::drawer>

    {{-- Details --}}
    <x-dk::drawer name="media-detail" :title="$t('details')" size="lg" :confirm-dirty="false">
        @if ($selected)
            @php $file = $selected->file(); @endphp
            <div class="space-y-5" wire:key="detail-{{ $selected->id }}-{{ $file?->id }}">
                @if ($selected->isImage() && $file)
                    <div x-data="{
                            cropping: false, start: null, box: null,
                            point(e) { const r = this.$refs.img.getBoundingClientRect(); return { x: Math.min(Math.max(e.clientX - r.left, 0), r.width), y: Math.min(Math.max(e.clientY - r.top, 0), r.height) } },
                            down(e) { if (! this.cropping) return; this.start = this.point(e); this.box = { x: this.start.x, y: this.start.y, w: 0, h: 0 } },
                            move(e) { if (! this.start) return; const p = this.point(e); this.box = { x: Math.min(p.x, this.start.x), y: Math.min(p.y, this.start.y), w: Math.abs(p.x - this.start.x), h: Math.abs(p.y - this.start.y) } },
                            up() { this.start = null },
                            apply() { const w = this.$refs.img.clientWidth, h = this.$refs.img.clientHeight; $wire.editImage(0, { x: this.box.x / w, y: this.box.y / h, width: this.box.w / w, height: this.box.h / h }); this.cropping = false; this.box = null }
                         }" class="space-y-2">
                        <div class="relative inline-block max-w-full select-none" @pointerdown="down($event)" @pointermove="move($event)" @pointerup="up()" @pointerleave="up()" :class="cropping && 'cursor-crosshair'">
                            <img x-ref="img" src="{{ $selected->url('large') ?? $selected->url() }}?v={{ $file->updated_at?->timestamp }}" alt="{{ $selected->altText() }}" class="max-h-80 max-w-full rounded-md" draggable="false">
                            <div x-show="box" x-cloak class="pointer-events-none absolute border-2 border-primary-500 bg-primary-500/20"
                                 :style="box && `left:${box.x}px;top:${box.y}px;width:${box.w}px;height:${box.h}px`"></div>
                        </div>
                        @if ($can['update'] && $mode === 'manage')
                            <div class="flex flex-wrap gap-2">
                                <x-dk::button size="sm" variant="outline" icon="rotate-ccw" wire:click="editImage(270)" wire:loading.attr="disabled">{{ $t('rotate_left') }}</x-dk::button>
                                <x-dk::button size="sm" variant="outline" icon="rotate-cw" wire:click="editImage(90)" wire:loading.attr="disabled">{{ $t('rotate_right') }}</x-dk::button>
                                <x-dk::button size="sm" variant="outline" icon="crop" x-show="! cropping" @click="cropping = true">{{ $t('crop') }}</x-dk::button>
                                <x-dk::button size="sm" icon="check" x-show="cropping" x-cloak x-bind:disabled="! box || box.w < 5 || box.h < 5" @click="apply()">{{ $t('crop_apply') }}</x-dk::button>
                                <x-dk::button size="sm" variant="ghost" x-show="cropping" x-cloak @click="cropping = false; box = null">{{ __('dk::ui.cancel') }}</x-dk::button>
                            </div>
                            <p x-show="cropping" x-cloak class="text-xs text-gray-500">{{ $t('crop_help') }}</p>
                        @endif
                    </div>
                @endif

                <form id="dk-media-detail" wire:submit="saveDetails" class="space-y-4">
                    <x-dk::field :label="$t('name')" for="dk-media-name" :error="$errors->first('editName')" required>
                        <input id="dk-media-name" type="text" wire:model="editName" maxlength="200" class="dk-input" @disabled(! $can['update'])>
                    </x-dk::field>
                    @if ($selected->isImage())
                        @foreach ($locales as $locale)
                            <x-dk::field :label="$t('alt').' ('.\Digitalku\Core\Localization\Locales::native($locale).')'" :for="'dk-media-alt-'.$locale" :help="$loop->first ? $t('alt_help') : null">
                                <input id="dk-media-alt-{{ $locale }}" type="text" wire:model="editAlt.{{ $locale }}" maxlength="300" class="dk-input" dir="{{ \Digitalku\Core\Localization\Locales::isRtl($locale) ? 'rtl' : 'ltr' }}" @disabled(! $can['update'])>
                            </x-dk::field>
                        @endforeach
                    @endif
                </form>

                <dl class="grid grid-cols-3 gap-x-4 gap-y-2 text-sm">
                    <dt class="text-gray-500">{{ $t('kind') }}</dt><dd class="col-span-2">{{ $t('kinds.'.$selected->kind) }} <span class="text-gray-500" dir="ltr">({{ $file?->mime_type }})</span></dd>
                    <dt class="text-gray-500">{{ $t('size') }}</dt><dd class="col-span-2" dir="ltr">{{ $file ? \Illuminate\Support\Number::fileSize($file->size, 1) : '—' }}</dd>
                    <dt class="text-gray-500">{{ $t('uploaded') }}</dt><dd class="col-span-2">{{ $selected->created_at?->isoFormat('LLL') }}</dd>
                    <dt class="text-gray-500">{{ $t('visibility') }}</dt>
                    <dd class="col-span-2">
                        @if ($can['update'] && $mode === 'manage')
                            <select class="dk-input w-auto" wire:change="setVisibility($event.target.value)">
                                <option value="public" @selected(! $selected->isPrivate())>{{ $t('public') }}</option>
                                <option value="private" @selected($selected->isPrivate())>{{ $t('private') }}</option>
                            </select>
                        @else
                            {{ $selected->isPrivate() ? $t('private') : $t('public') }}
                        @endif
                    </dd>
                    <dt class="text-gray-500">{{ $t('folder') }}</dt>
                    <dd class="col-span-2">
                        @if ($can['update'] && $mode === 'manage')
                            <select class="dk-input w-auto" wire:change="moveTo($event.target.value === '' ? null : Number($event.target.value))">
                                <option value="">{{ $t('all_files') }}</option>
                                @foreach ($allFolders as $f)
                                    <option value="{{ $f->id }}" @selected($selected->folder_id === $f->id)>{{ $f->name }}</option>
                                @endforeach
                            </select>
                        @else
                            {{ $selected->folder?->name ?? $t('all_files') }}
                        @endif
                    </dd>
                    <dt class="text-gray-500">{{ $t('link') }}</dt>
                    <dd class="col-span-2 flex items-center gap-2">
                        <input type="text" readonly value="{{ $selected->url() }}" class="dk-input h-8 text-xs" dir="ltr" onclick="this.select()">
                        <a href="{{ $selected->url() }}" target="_blank" rel="noopener" class="text-primary-600" aria-label="{{ $t('open') }}"><x-dk::icon name="external-link" class="size-4" /></a>
                    </dd>
                    @if ($selected->isPrivate())
                        <dd class="col-span-3 text-xs text-gray-500">{{ $t('private_help', ['minutes' => config('dk-media.private_link_minutes', 60)]) }}</dd>
                    @endif
                </dl>

                <div>
                    <h3 class="mb-1 text-sm font-semibold">{{ $t('used_in') }}</h3>
                    @php $usages = app(\Digitalku\Modules\Media\MediaManager::class)->usageLabels($selected); @endphp
                    @forelse ($usages as $usage)
                        <p class="text-sm text-gray-600 dark:text-gray-400">{{ $usage }}</p>
                    @empty
                        <p class="text-sm text-gray-500">{{ $t('not_used') }}</p>
                    @endforelse
                </div>
            </div>
            <x-slot:footer>
                <div class="flex w-full items-center gap-2">
                    @if ($can['delete'] && $mode === 'manage')
                        <x-dk::button variant="danger" size="sm" icon="trash-2" class="me-auto"
                                      x-on:click="dk.confirm({ message: {{ \Illuminate\Support\Js::from(count($usages) ? $t('delete_used_confirm', ['count' => count($usages)]) : $t('delete_confirm')) }}, danger: true }).then(ok => ok && $wire.deleteSelected())">{{ $t('delete') }}</x-dk::button>
                    @endif
                    @if ($can['update'])
                        <x-dk::button type="submit" form="dk-media-detail" icon="save">{{ __('dk::ui.save') }}</x-dk::button>
                    @endif
                </div>
            </x-slot:footer>
        @endif
    </x-dk::drawer>
</div>
