{{--
    Warranties: the kit list pattern with a server-side table, search by ticket code (?q=), 30 per
    page, Excel and PDF exports of the same search, expiry alerts, and links to the original
    ticket and its invoices.
--}}
@extends('layouts.admin')

@section('title', 'Garanties')

@section('content')
    @php($exportQuery = $search !== '' ? ['q' => $search] : [])
    @php($alertDays = \App\Models\Utilities\Warranty::EXPIRY_ALERT_DAYS)

    <div class="space-y-6">
        <x-admin.page-header title="Garanties" description="Les garanties des tickets réparés, de la plus récente à la plus ancienne.">
            <x-slot:actions>
                @can('warranty.create')
                    <x-admin.button href="{{ route('admin:warranty.create') }}" icon="plus">Nouvelle garantie</x-admin.button>
                @endcan
                <x-admin.button href="{{ route('admin:warranty.export', ['format' => 'xlsx', ...$exportQuery]) }}" variant="secondary" icon="download">Exporter en Excel</x-admin.button>
                <x-admin.button href="{{ route('admin:warranty.export', ['format' => 'pdf', ...$exportQuery]) }}" variant="secondary" icon="printer">Exporter en PDF</x-admin.button>
            </x-slot:actions>
        </x-admin.page-header>

        @if ($alertCount > 0)
            <x-admin.alert type="warning">
                {{ $alertCount }} {{ $alertCount > 1 ? 'garanties actives arrivent' : 'garantie active arrive' }} à échéance dans les {{ $alertDays }} jours ou {{ $alertCount > 1 ? 'sont expirées' : 'est expirée' }}.
                <a href="{{ route('admin:home') }}#dashboard-warranties" class="font-semibold underline hover:no-underline">Voir les alertes</a>
            </x-admin.alert>
        @endif

        <form method="GET" action="{{ route('admin:warranty.index') }}" role="search" class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <x-admin.form-input name="q" type="search" label="Rechercher un ticket" :value="$search" placeholder="Code du ticket, ex. TCK-0042" class="sm:w-80" />
            <div class="flex gap-3">
                <x-admin.button type="submit" variant="secondary" icon="search">Rechercher</x-admin.button>
                @if ($search !== '')
                    <x-admin.button href="{{ route('admin:warranty.index') }}" variant="ghost">Effacer</x-admin.button>
                @endif
            </div>
        </form>

        <section aria-labelledby="warranties-title" class="space-y-4">
            <h2 id="warranties-title" class="sr-only">Liste des garanties</h2>

            @if ($warranties->isEmpty())
                <div class="admin-card">
                    @if ($search !== '')
                        <x-admin.empty-state icon="filter" title="Aucun résultat" :description="'Aucune garantie ne correspond au ticket « '.$search.' ».'">
                            <x-admin.button href="{{ route('admin:warranty.index') }}" variant="secondary">Effacer la recherche</x-admin.button>
                        </x-admin.empty-state>
                    @else
                        <x-admin.empty-state icon="shield" title="Aucune garantie" description="Aucune garantie n’a encore été enregistrée." />
                    @endif
                </div>
            @else
                <x-admin.table :headers="['Ticket', 'Statut du ticket', 'Date de début', 'Date de fin', 'État', 'Facture', '']">
                    @foreach ($warranties as $warranty)
                        @php($state = $warranty->state())
                        @php($invoices = $warranty->ticket?->invoices ?? collect())
                        <tr @class([
                            'bg-status-warning-soft' => $state === \App\Constants\WarrantyState::ExpiringSoon,
                            'bg-status-danger-soft' => $state === \App\Constants\WarrantyState::Expired,
                        ])>
                            <td>
                                @if ($warranty->ticket)
                                    <a href="{{ $warranty->ticket->url }}" class="font-medium tabular-nums hover:underline">{{ $warranty->ticket->code }}</a>
                                @else
                                    <span class="text-fg-muted">—</span>
                                @endif
                            </td>
                            <td>{{ $warranty->ticket ? __('status.statuses.'.$warranty->ticket->status) : '—' }}</td>
                            <td><x-admin.date :value="$warranty->start_at" /></td>
                            <td><x-admin.date :value="$warranty->end_at" /></td>
                            <td>
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-admin.status-badge :status="$state" />
                                    @if ($state === \App\Constants\WarrantyState::ExpiringSoon)
                                        <span class="text-caption tabular-nums text-fg-muted">{{ max(0, $warranty->daysRemaining()) }} j restants</span>
                                    @endif
                                </div>
                            </td>
                            <td>
                                @if ($invoices->isEmpty())
                                    <span class="text-fg-muted">—</span>
                                @else
                                    <div class="flex flex-wrap gap-x-3 gap-y-1">
                                        @foreach ($invoices as $invoice)
                                            <a href="{{ $invoice->url }}" class="text-small font-medium text-accent hover:underline">{{ $invoice->full_number }}</a>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="flex items-center justify-end gap-2">
                                    @can('warranty.edit')
                                        <x-admin.icon-button icon="pencil" :label="'Modifier la garantie du ticket '.($warranty->ticket?->code ?? '')" href="{{ route('admin:warranty.edit', $warranty->uuid) }}" size="sm" />
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </x-admin.table>

                {{ $warranties->links('pagination::admin') }}
            @endif
        </section>
    </div>
@endsection
