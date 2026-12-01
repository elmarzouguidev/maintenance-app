{{--
    Diagnostics, admin view: diagnostic.index for diagnostic.browse, the diagnosed tickets
    waiting for an estimate, for a purchase order or not repairable (steps from
    App\Support\DiagnosticBoard::adminSteps(), the selected step paginated). One form: the
    search (?q=) and the appFilter[...] filters (client, state, technician, DateBetween); it
    narrows every step and opens the first step with results. The state posts the Etat value: it
    posted "reparable", which never matched the integer column (BL-88).
--}}
@extends('layouts.admin')

@section('title', 'Diagnostics')

@section('content')
    @php
        use App\Constants\Etat;

        $filters = (array) request()->input('appFilter', []);
        [$dateStart, $dateEnd] = array_pad(explode(',', (string) ($filters['DateBetween'] ?? '')), 2, '');
        $hasFilters = $filters !== [] || $search !== '';
        $listUrl = route('admin:diagnostic.index');
    @endphp

    <div class="space-y-6">
        <x-admin.page-header title="Diagnostics" description="Les tickets diagnostiqués : en attente de devis, de bon de commande, ou non réparables." />

        <section aria-labelledby="diagnostic-filters-title" class="admin-card p-5">
            <h2 id="diagnostic-filters-title" class="sr-only">Recherche et filtres</h2>
            <form method="GET" action="{{ $listUrl }}" role="search" class="space-y-4"
                x-on:submit="
                    const start = $el.elements.namedItem('start')?.value;
                    const end = $el.elements.namedItem('end')?.value;
                    $refs.dateBetween.value = start && end ? start + ',' + end : '';
                    for (const field of $el.elements) {
                        if (field.name && (field.value === '' || field.name === 'start' || field.name === 'end')) {
                            field.disabled = true;
                        }
                    }
                ">
                <input type="hidden" name="appFilter[DateBetween]" x-ref="dateBetween">
                <x-admin.form-input name="q" type="search" label="Rechercher un ticket" :value="$search" placeholder="Numéro, appareil, référence ou client" class="sm:w-96" />
                <div class="grid gap-4 md:grid-cols-3 xl:grid-cols-5">
                    <x-admin.form-select2 name="appFilter[GetClient]" label="Client" :options="$clients->pluck('entreprise', 'id')->all()" :value="(string) ($filters['GetClient'] ?? '')" placeholder="Tous les clients" />
                    <x-admin.form-select name="appFilter[GetEtat]" id="filter-etat" label="État" :options="[Etat::REPARABLE => 'Réparable', Etat::NON_REPARABLE => 'Non réparable']" :value="(string) ($filters['GetEtat'] ?? '')" placeholder="Tous les états" />
                    <x-admin.form-select name="appFilter[GetTechnicien]" id="filter-technician" label="Technicien" :options="$techniciens->mapWithKeys(fn ($technicien) => [$technicien->id => $technicien->full_name])->all()" :value="(string) ($filters['GetTechnicien'] ?? '')" placeholder="Tous les techniciens" />
                    <x-admin.date-picker name="start" label="Du" :value="$dateStart" />
                    <x-admin.date-picker name="end" label="Au" :value="$dateEnd" />
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <x-admin.button type="submit" variant="secondary" icon="search">Rechercher</x-admin.button>
                    @if ($hasFilters)
                        <x-admin.button href="{{ route('admin:diagnostic.index', ['etape' => $step['key']]) }}" variant="ghost">Effacer</x-admin.button>
                    @endif
                </div>
            </form>
        </section>

        <x-diagnostic.board :steps="$steps" :step="$step" :tickets="$tickets" technician="column" :filtered="$hasFilters" />
    </div>
@endsection
