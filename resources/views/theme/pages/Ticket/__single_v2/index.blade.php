{{--
    Ticket overview (K2): the kit detail pattern, replacing the Bootstrap pill gallery and the
    jQuery lightbox; photos open in the shared Alpine lightbox gallery. Same content and role
    rules as before: edit and full report for SuperAdmin/Admin, photos for SuperAdmin/Reception,
    documents (estimate, invoice, full report) for SuperAdmin/Admin.
--}}
@extends('layouts.admin')

@section('title', 'Ticket '.$ticket->code)

@section('content')
    @php
        $user = auth()->user();
        $seesReports = $user->can('report.read');
        $photos = $ticket->getMedia('tickets-images');
    @endphp

    <div class="mx-auto w-full max-w-7xl space-y-6">
        <x-admin.page-header :title="'Ticket '.$ticket->code" :eyebrow="optional($ticket->client)->entreprise"
            :breadcrumbs="[['label' => 'Tickets', 'href' => route('admin:tickets.list')], ['label' => $ticket->code]]">
            <x-slot:actions>
                <x-tickets.status-badge :ticket="$ticket" />
                @can('ticket.photos.manage')
                    <x-admin.button href="{{ $ticket->media_url }}" variant="secondary" icon="photo">Photos</x-admin.button>
                @endcan
                @if ($seesReports)
                    <x-admin.button href="{{ route('admin:tickets.report.generate', $ticket->uuid) }}" target="_blank" rel="noopener" variant="secondary" icon="document">Rapport complet</x-admin.button>
                @endif
                @if (! $ticket->isClosed())
                    @can('ticket.edit')
                        <x-admin.button href="{{ $ticket->edit }}" icon="pencil">Modifier</x-admin.button>
                    @endcan
                @endif
                @can('ticket.close')
                    @if (! $ticket->isClosed())
                        <x-admin.button variant="danger" icon="x-circle" onclick="document.getElementById('close-ticket').showModal()">Clôturer le ticket</x-admin.button>
                    @endif
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.detail-page>
            <div class="admin-card p-5 sm:p-6">
                <x-admin.detail-section :title="$ticket->article">
                    @if ($photos->isNotEmpty())
                        <x-photo-gallery :photos="$photos" :label="'Photos du ticket '.$ticket->code">
                            <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3" aria-label="Photos">
                                @foreach ($photos as $index => $photo)
                                    <li>
                                        <a href="{{ $photo->getFullUrl() }}" target="_blank" rel="noopener"
                                            x-on:click.prevent="open({{ $index }})"
                                            aria-label="Ouvrir la photo {{ $loop->iteration }} sur {{ $loop->count }} : {{ $ticket->article }}"
                                            class="group block overflow-hidden rounded-control border border-line hover:border-line-strong focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus">
                                            <img src="{{ $photo->getFullUrl() }}" alt="Photo {{ $loop->iteration }} : {{ $ticket->article }}" class="aspect-square w-full object-cover transition-opacity duration-150 group-hover:opacity-90" loading="lazy">
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </x-photo-gallery>
                    @else
                        <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3" aria-label="Photos">
                            <li><x-tickets.photo-placeholder class="aspect-square rounded-control border border-dashed border-line-strong" /></li>
                        </ul>
                    @endif
                    <div class="space-y-1">
                        <h3 class="admin-form-label">Description</h3>
                        <div class="text-body text-fg">{!! sanitize_html($ticket->description) !!}</div>
                    </div>
                </x-admin.detail-section>

                <x-admin.detail-section title="Informations">
                    <dl class="grid gap-4 sm:grid-cols-2">
                        <x-admin.detail-item label="Numéro"><span class="tabular-nums">{{ $ticket->code }}</span></x-admin.detail-item>
                        <x-admin.detail-item label="Client">{{ optional($ticket->client)->entreprise }}</x-admin.detail-item>
                        <x-admin.detail-item label="Technicien">{{ optional($ticket->technicien)->full_name ?: 'Non assigné' }}</x-admin.detail-item>
                        <x-admin.detail-item label="Entrée"><x-admin.date :value="$ticket->created_at" /></x-admin.detail-item>
                        @if (! $ticket->isClosed())
                            <x-admin.detail-item label="Temps dans cette étape"><x-tickets.sla :ticket="$ticket" /></x-admin.detail-item>
                        @endif
                        @if ($ticket->started_at)
                            <x-admin.detail-item label="Début de réparation"><x-admin.date :value="$ticket->started_at" /></x-admin.detail-item>
                        @endif
                        @if ($ticket->finished_at)
                            <x-admin.detail-item label="Fin de réparation"><x-admin.date :value="$ticket->finished_at" /></x-admin.detail-item>
                        @endif
                        @if ($ticket->delivery_count)
                            <x-admin.detail-item label="Sortie"><x-admin.date :value="optional($ticket->delivery)->date_end" /></x-admin.detail-item>
                            <x-admin.detail-item label="Sortie par">
                                {{ optional($ticket->delivery->reception)->full_name }}
                                @if (optional($ticket->delivery)->notes)
                                    <span class="block text-small text-fg-muted">{{ $ticket->delivery->notes }}</span>
                                @endif
                            </x-admin.detail-item>
                        @endif
                    </dl>
                </x-admin.detail-section>

                @can('stock.browse')
                    <x-tickets.stock-parts :ticket="$ticket" :items="\App\Models\Stock\StockItem::query()->where('active', true)->orderBy('name')->get(['id', 'reference', 'name', 'quantity', 'reserved_quantity'])" :manage="auth()->user()->can('manageStockParts', $ticket)" />
                @endcan
            </div>

            @if ($seesReports)
                <x-slot:aside>
                    <section aria-labelledby="ticket-documents-title" class="admin-card">
                        <div class="admin-card-header">
                            <h2 id="ticket-documents-title" class="admin-section-title">Documents</h2>
                        </div>
                        <ul class="admin-card-body space-y-2">
                            @foreach ($ticket->estimates as $estimate)
                                <li><a href="{{ route('public.show.estimate', [$estimate->uuid, 'has_header' => true]) }}" target="_blank" rel="noopener" class="text-small font-medium text-accent hover:underline">Devis {{ $estimate->full_number }}</a></li>
                            @endforeach
                            @foreach ($ticket->invoices as $invoice)
                                <li><a href="{{ route('public.show.invoice', [$invoice->uuid, 'has_header' => true]) }}" target="_blank" rel="noopener" class="text-small font-medium text-accent hover:underline">Facture {{ $invoice->full_number }}</a></li>
                            @endforeach
                            <li><a href="{{ route('admin:tickets.report.generate', $ticket->uuid) }}" target="_blank" rel="noopener" class="text-small font-medium text-accent hover:underline">Rapport complet</a></li>
                            <li><a href="{{ $ticket->historical_url }}" class="text-small font-medium text-accent hover:underline">Historique</a></li>
                        </ul>
                    </section>
                </x-slot:aside>
            @endif
        </x-admin.detail-page>

        @can('ticket.close')
            @if (! $ticket->isClosed())
                <x-admin.modal id="close-ticket" title="Clôturer le ticket ?" :description="'Le ticket '.$ticket->code.' passera au statut « Clôturé » et ne sera plus suivi par les délais SLA. L’historique est conservé.'">
                    <form id="close-ticket-form" method="POST" action="{{ route('admin:tickets.close', $ticket->uuid) }}" class="grid gap-4">
                        @csrf
                        <x-admin.textarea name="reason" label="Motif (facultatif)" rows="2" placeholder="Pourquoi ce ticket est-il clôturé ?" />
                    </form>
                    <x-slot:footer>
                        <x-admin.button variant="secondary" onclick="this.closest('dialog').close()">Annuler</x-admin.button>
                        <x-admin.button type="submit" form="close-ticket-form" variant="danger" icon="x-circle">Clôturer le ticket</x-admin.button>
                    </x-slot:footer>
                </x-admin.modal>
            @endif
        @endcan
    </div>
@endsection
