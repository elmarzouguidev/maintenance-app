{{--
    Stands in for a ticket photo when the ticket has none, in the same frame as the photo it
    replaces: the caller sets the shape (aspect-square tile, aspect-video card top) and any border.
--}}
<div {{ $attributes->class(['flex flex-col items-center justify-center gap-2 bg-surface-muted text-fg-muted']) }}>
    <x-admin.icon name="photo" class="size-8" />
    <span class="text-small">Aucune photo</span>
</div>
