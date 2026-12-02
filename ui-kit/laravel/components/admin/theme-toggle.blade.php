{{--
    Theme switch for the topbar: Clair / Sombre / Système. The button shows the current
    choice; the choice is kept in the browser and applied before the first paint by the
    layouts' head script (layouts/partials/theme-head.blade.php). Alpine data: adminTheme.
--}}
@php
    $themeChoices = [
        'light' => ['label' => 'Clair', 'icon' => 'sun'],
        'dark' => ['label' => 'Sombre', 'icon' => 'moon'],
        'system' => ['label' => 'Système', 'icon' => 'computer-desktop'],
    ];
    $themeLabels = array_map(fn (array $themeChoice): string => $themeChoice['label'], $themeChoices);
@endphp

<div x-data="adminTheme" {{ $attributes->class('relative') }} @keydown.escape="if (open) { open = false; $refs.themeButton.focus() }">
    <button type="button" x-ref="themeButton" class="admin-icon-button"
        x-on:click="open = ! open" aria-haspopup="true" :aria-expanded="open.toString()"
        aria-label="Thème" :aria-label="'Thème : ' + @js($themeLabels)[choice]" title="Thème">
        @foreach ($themeChoices as $value => $themeChoice)
            <x-admin.icon :name="$themeChoice['icon']" x-show="choice === '{{ $value }}'" :x-cloak="$value !== 'system'" />
        @endforeach
    </button>

    <div x-show="open" x-cloak @click.outside="open = false"
        x-transition:enter="admin-popover-enter" x-transition:enter-start="opacity-0 motion-safe:scale-96" x-transition:enter-end="opacity-100 scale-100"
        x-transition:leave="transition-opacity duration-100 ease-out" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
        class="admin-popover absolute end-0 top-full z-40 mt-2 w-48 origin-top-right p-1">
        <p class="px-3 pt-2 pb-1 text-caption font-semibold text-fg-muted">Thème</p>
        @foreach ($themeChoices as $value => $themeChoice)
            <button type="button" class="admin-menu-item" :aria-current="choice === '{{ $value }}' ? 'true' : false" x-on:click="choose('{{ $value }}')">
                <x-admin.icon :name="$themeChoice['icon']" class="size-4 text-fg-muted" />
                <span class="flex-1 text-start">{{ $themeChoice['label'] }}</span>
                <x-admin.icon name="check" class="size-4 text-accent" x-show="choice === '{{ $value }}'" x-cloak />
            </button>
        @endforeach
    </div>
</div>
