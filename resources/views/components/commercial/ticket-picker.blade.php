{{--
    The tickets of a document (invoice, estimate): the chosen tickets as removable chips, and a
    search field that adds one of the candidates (number or device). Posts tickets[]; an empty
    "tickets" field is always sent first, so removing every ticket unlinks them all.

    Candidates and chosen tickets are lists of ['id' => int, 'code' => string, 'article' => string].
    $options gives the candidates; with $optionsFrom they come instead from that property of the
    parent Alpine component (the create pages load them when the client changes), and the ids
    in the parent's selectedTickets are chosen as soon as they arrive.
--}}
@props([
    'name' => 'tickets',
    'label' => 'Tickets',
    'options' => [],
    'selected' => [],
    'optionsFrom' => null,
    'help' => null,
    'emptyText' => 'Aucun ticket à ajouter.',
])

@php
    $fieldId = str($name)->slug('_')->append('_picker')->toString();
@endphp

<fieldset class="space-y-3 border-t border-line pt-5"
    x-data="{
        own: @js(array_values($options)),
        picked: @js(array_values($selected)),
        query: '',
        open: false,
        highlighted: 0,
        optionsFrom: @js($optionsFrom),
        get candidates() {
            return this.optionsFrom ? (this[this.optionsFrom] ?? []) : this.own;
        },
        get matches() {
            const query = this.query.trim().toLowerCase();

            return this.candidates
                .filter((ticket) => ! this.picked.some((chosen) => String(chosen.id) === String(ticket.id)))
                .filter((ticket) => query === '' || String(ticket.code).toLowerCase().includes(query) || String(ticket.article ?? '').toLowerCase().includes(query))
                .slice(0, 50);
        },
        init() {
            if (! this.optionsFrom) {
                return;
            }

            this.$watch(this.optionsFrom, (list) => {
                const ids = (list ?? []).map((ticket) => String(ticket.id));
                const preselected = (this.selectedTickets ?? []).map(String);

                this.picked = this.picked.filter((ticket) => ids.includes(String(ticket.id)));
                (list ?? []).filter((ticket) => preselected.includes(String(ticket.id)) && ! this.picked.some((chosen) => String(chosen.id) === String(ticket.id)))
                    .forEach((ticket) => this.picked.push(ticket));
            });
        },
        add(ticket) {
            if (! ticket) {
                return;
            }

            this.picked.push(ticket);
            this.query = '';
            this.highlighted = 0;
            this.$refs.search.focus();
        },
        remove(id) {
            this.picked = this.picked.filter((ticket) => String(ticket.id) !== String(id));
        },
        move(step) {
            const count = this.matches.length;
            this.open = true;
            this.highlighted = count ? (this.highlighted + step + count) % count : 0;
        },
    }"
    @click.outside="open = false">
    <legend class="admin-form-label">{{ $label }}</legend>

    <input type="hidden" name="{{ $name }}" value="">
    <template x-for="ticket in picked" :key="ticket.id">
        <input type="hidden" name="{{ $name }}[]" :value="ticket.id">
    </template>

    <ul class="flex flex-wrap gap-2" aria-label="Tickets choisis" x-show="picked.length > 0" x-cloak>
        <template x-for="ticket in picked" :key="ticket.id">
            <li class="inline-flex max-w-full items-center gap-2 rounded-control border border-line bg-surface-muted py-1 pr-1 pl-3 text-small">
                <span class="font-medium text-fg tabular-nums" x-text="ticket.code"></span>
                <span class="truncate text-fg-muted" x-text="ticket.article" x-show="ticket.article"></span>
                <button type="button" class="admin-icon-button admin-icon-button-sm" :aria-label="'Retirer le ticket ' + ticket.code" :title="'Retirer le ticket ' + ticket.code" @click="remove(ticket.id)">
                    <x-admin.icon name="close" class="size-4" />
                </button>
            </li>
        </template>
    </ul>
    <p class="text-small text-fg-muted" x-show="picked.length === 0">Aucun ticket choisi.</p>

    <div class="relative sm:w-96">
        <label for="{{ $fieldId }}" class="sr-only">Ajouter un ticket</label>
        <input id="{{ $fieldId }}" x-ref="search" type="search" class="admin-form-input" autocomplete="off"
            placeholder="Ajouter un ticket : numéro ou appareil"
            role="combobox" aria-autocomplete="list" aria-controls="{{ $fieldId }}-listbox" :aria-expanded="open.toString()"
            :aria-activedescendant="open && matches.length ? @js($fieldId.'-option-') + highlighted : null"
            x-model="query"
            @focus="open = true"
            @input="open = true; highlighted = 0"
            @keydown.arrow-down.prevent="move(1)"
            @keydown.arrow-up.prevent="move(-1)"
            @keydown.enter.prevent="open && add(matches[highlighted])"
            @keydown.escape="open = false">

        <div class="admin-select2-dropdown origin-top" x-show="open" x-cloak>
            <ul id="{{ $fieldId }}-listbox" role="listbox" aria-label="Tickets à ajouter" class="max-h-64 overflow-y-auto overscroll-contain p-1.5">
                <template x-for="(ticket, index) in matches" :key="ticket.id">
                    <li :id="@js($fieldId.'-option-') + index" role="option" :aria-selected="(index === highlighted).toString()"
                        class="admin-select2-option" :class="{ 'is-highlighted': index === highlighted }"
                        @mousemove="highlighted = index" @click="add(ticket)">
                        <span class="font-medium tabular-nums" x-text="ticket.code"></span>
                        <span class="truncate text-fg-muted" x-text="ticket.article"></span>
                    </li>
                </template>
            </ul>
            <p x-show="matches.length === 0" class="px-3 pb-3 pt-2 text-body text-fg-muted" role="status">{{ $emptyText }}</p>
        </div>
    </div>

    @if ($help)
        <p class="admin-form-help">{{ $help }}</p>
    @endif

    @error($name)
        <p class="admin-form-error" role="alert"><x-admin.icon name="exclamation-circle" class="size-4" /><span>{{ $message }}</span></p>
    @enderror
</fieldset>
