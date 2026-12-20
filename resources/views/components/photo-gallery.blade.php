{{--
    Photo gallery viewer: wraps a thumbnail grid (slot) and adds a native <dialog> lightbox
    slider for the same photos. Thumbnails call open(index) from the slot scope; links keep their
    href so the full image still opens in a tab without JavaScript. Pass thumb-conversion when
    the collection has a thumbnail conversion (e.g. "thumb"); otherwise the full URL is used.
--}}
@props(['photos', 'label' => 'Galerie photos', 'thumbConversion' => null])

@php
    $galleryId = $attributes->get('id', 'photo-gallery-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(8)));
    $gallery = $photos->values()->map(fn ($photo): array => [
        'name' => $photo->name,
        'thumb' => $thumbConversion ? $photo->getUrl($thumbConversion) : $photo->getFullUrl(),
        'full' => $photo->getFullUrl(),
        'size' => $photo->human_readable_size,
    ])->all();
@endphp

<div {{ $attributes->merge(['id' => $galleryId])->class('relative') }}
    data-photo-gallery
    x-data="{
        photos: @js($gallery),
        activeIndex: null,
        touchStartX: null,
        get current() {
            return this.activeIndex === null ? null : (this.photos[this.activeIndex] ?? null);
        },
        get hasMultiple() {
            return this.photos.length > 1;
        },
        open(index) {
            this.activeIndex = index;
            if (this.$refs.lightbox && ! this.$refs.lightbox.open) {
                this.$refs.lightbox.showModal();
            }
        },
        close() {
            if (this.$refs.lightbox && this.$refs.lightbox.open) {
                this.$refs.lightbox.close();
            }
        },
        reset() {
            this.activeIndex = null;
            this.touchStartX = null;
        },
        goTo(index) {
            if (index >= 0 && index < this.photos.length) {
                this.activeIndex = index;
            }
        },
        next() {
            if (this.activeIndex !== null && this.hasMultiple) {
                this.activeIndex = (this.activeIndex + 1) % this.photos.length;
            }
        },
        previous() {
            if (this.activeIndex !== null && this.hasMultiple) {
                this.activeIndex = (this.activeIndex - 1 + this.photos.length) % this.photos.length;
            }
        },
        onTouchStart(event) {
            this.touchStartX = event.touches[0]?.clientX ?? null;
        },
        onTouchEnd(event) {
            if (this.touchStartX === null) {
                return;
            }
            const delta = (event.changedTouches[0]?.clientX ?? this.touchStartX) - this.touchStartX;
            this.touchStartX = null;
            if (Math.abs(delta) >= 50) {
                delta > 0 ? this.previous() : this.next();
            }
        },
    }">
    {{ $slot }}

    @if ($photos->isNotEmpty())
        <dialog x-ref="lightbox"
            class="admin-dialog fixed inset-0 m-0 h-dvh max-h-none w-screen max-w-none overflow-hidden overscroll-contain rounded-none border-0 bg-transparent p-0 shadow-none"
            aria-labelledby="{{ $galleryId }}-caption"
            x-on:close="reset()"
            x-on:click.self="close()"
            x-on:keydown.arrow-left.prevent="previous()"
            x-on:keydown.arrow-right.prevent="next()">
            <div class="flex h-full min-h-0 w-full items-center justify-center p-3 sm:p-6" x-on:click.self="close()">
                <div class="admin-card flex h-full min-h-0 w-full max-w-6xl flex-col overflow-hidden shadow-overlay">
                    <header class="flex shrink-0 items-start justify-between gap-3 border-b border-line px-4 py-3 sm:px-6">
                        <div class="min-w-0">
                            <h2 id="{{ $galleryId }}-caption" class="truncate text-section-title font-semibold text-fg" x-text="current ? current.name : @js($label)"></h2>
                            <p class="mt-0.5 text-caption tabular-nums text-fg-muted" x-text="current ? (activeIndex + 1) + ' / ' + photos.length + ' · ' + current.size : ''"></p>
                        </div>
                        <div class="flex shrink-0 items-center gap-1">
                            <x-admin.button href="#" x-bind:href="current ? current.full : '#'" target="_blank" rel="noopener"
                                variant="ghost" icon="eye" aria-label="Ouvrir l’original dans un nouvel onglet">
                                <span class="hidden sm:inline">Ouvrir l’original</span>
                            </x-admin.button>
                            <x-admin.icon-button icon="close" label="Fermer la galerie" x-on:click="close()" />
                        </div>
                    </header>

                    <div class="relative flex min-h-0 flex-1 items-center justify-center gap-2 bg-surface-muted p-2 sm:gap-4 sm:p-4"
                        x-on:click.self="close()"
                        x-on:touchstart.passive="onTouchStart($event)"
                        x-on:touchend="onTouchEnd($event)">
                        <x-admin.icon-button icon="chevron-left" label="Photo précédente" x-show="hasMultiple" x-on:click="previous()" />
                        <figure class="flex h-full min-w-0 flex-1 items-center justify-center" x-on:click.self="close()">
                            <template x-if="current">
                                <img :src="current.full" :alt="current.name" class="max-h-full max-w-full rounded-control object-contain">
                            </template>
                        </figure>
                        <x-admin.icon-button icon="chevron-right" label="Photo suivante" x-show="hasMultiple" x-on:click="next()" />
                    </div>

                    <footer x-show="hasMultiple" class="shrink-0 border-t border-line px-4 py-3 sm:px-6">
                        <div class="flex gap-2 overflow-x-auto" role="group" aria-label="Miniatures des photos">
                            <template x-for="(photo, index) in photos" :key="index">
                                <button type="button" x-on:click="goTo(index)"
                                    class="relative size-12 shrink-0 overflow-hidden rounded-control border-2 transition-opacity duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                                    :class="activeIndex === index ? 'border-accent opacity-100' : 'border-transparent opacity-60 hover:opacity-100'"
                                    :aria-label="'Afficher la photo ' + (index + 1) + ' : ' + photo.name"
                                    :aria-current="activeIndex === index ? 'true' : null">
                                    <img :src="photo.thumb" alt="" class="size-full object-cover">
                                </button>
                            </template>
                        </div>
                    </footer>
                </div>
            </div>
        </dialog>
    @endif
</div>
