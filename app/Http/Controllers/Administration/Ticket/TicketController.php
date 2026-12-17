<?php

namespace App\Http\Controllers\Administration\Ticket;

use App\Constants\Etat;
use App\Constants\Status;
use App\Http\Controllers\Controller;
use App\Http\Requests\Application\Ticket\TicketAttachementsFormRequest;
use App\Http\Requests\Application\Ticket\TicketFormRequest;
use App\Http\Requests\Application\Ticket\TicketUpdateFormRequest;
use App\Models\Finance\Estimate;
use App\Models\Finance\Invoice;
use App\Models\Ticket;
use App\Models\User;
use App\Repositories\Client\ClientInterface;
use App\Repositories\Ticket\TicketInterface;
use App\Settings\TicketSettings;
use App\Support\ListSearch;
use App\Support\TicketSla;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\Support\MediaStream;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class TicketController extends Controller
{
    private const TICKETS_PER_PAGE = 30;

    /**
     * The new tickets (not diagnosed, not handled), newest first; with appFilter[...] filters,
     * every ticket the filters match, as before. The search (?q=, Ticket::searchColumns())
     * narrows either list. Paginated.
     */
    public function index(Request $request)
    {
        $search = ListSearch::term();
        $filtered = $request->has('appFilter') && $request->filled('appFilter');

        $tickets = QueryBuilder::for(Ticket::query()
            ->search($search)
            ->when(! $filtered, fn (Builder $query) => $query->whereEtat(Etat::NON_DIAGNOSTIQUER)->whereStatus(Status::NON_TRAITE)))
            ->allowedFilters(
                AllowedFilter::scope('GetStartDate', 'filters_start_date'),
                AllowedFilter::scope('GetEndDate', 'filters_end_date'),
                AllowedFilter::scope('GetStatus', 'filters_status'),
                AllowedFilter::scope('GetClient', 'filters_client'),
                AllowedFilter::scope('GetEtat', 'filters_etat'),
                AllowedFilter::scope('GetRetour', 'filters_retour'),
                AllowedFilter::scope('GetPeriod', 'filters_periods'),
            )
            ->with([
                'client:id,uuid,entreprise',
                'technicien:id,nom,prenom',
                'statuses' => fn ($statuses) => $statuses->orderByPivot('id'),
            ])
            ->withCount('technicien')
            ->latest()
            ->paginate(self::TICKETS_PER_PAGE)
            ->withQueryString();

        $clients = app(ClientInterface::class)->select(['id', 'entreprise', 'uuid'])->get();
        $title = 'Nouveau Tickets';

        return view('theme.pages.Ticket.index', compact('tickets', 'clients', 'title', 'search'));
    }

    /**
     * Every ticket, newest first: the search (?q=, Ticket::searchColumns()) and the
     * appFilter[...] filters, paginated.
     */
    public function oldTow()
    {
        $search = ListSearch::term();

        $tickets = QueryBuilder::for(Ticket::query()->search($search))
            ->allowedFilters(
                AllowedFilter::scope('GetStartDate', 'filters_start_date'),
                AllowedFilter::scope('GetEndDate', 'filters_end_date'),
                AllowedFilter::scope('GetStatus', 'filters_status'),
                AllowedFilter::scope('GetClient', 'filters_client'),
                AllowedFilter::scope('GetEtat', 'filters_etat'),
                AllowedFilter::scope('GetRetour', 'filters_retour'),
                AllowedFilter::scope('GetPeriod', 'filters_periods'),
            )
            ->with([
                'client:id,uuid,entreprise',
                'technicien:id,nom,prenom',
                'statuses' => fn ($statuses) => $statuses->orderByPivot('id'),
            ])
            ->withCount('technicien')
            ->latest()
            ->paginate(self::TICKETS_PER_PAGE)
            ->withQueryString();

        $clients = app(ClientInterface::class)->select(['id', 'entreprise', 'uuid'])->get();
        $title = 'Tous les Tickets';

        return view('theme.pages.Ticket.index', compact('tickets', 'clients', 'title', 'search'));
    }

    public function create()
    {
        $this->authorize('create', Ticket::class);

        $clients = app(ClientInterface::class)->select(['id', 'entreprise'])->get();

        $tickets = app(TicketInterface::class)->__instance()
            ->select(['id', 'uuid', 'code', 'retour_number', 'article', 'client_id'])
            ->where('is_retour', false)
            ->get();
        $title = 'Tickets';

        return view('theme.pages.Ticket.__create.index', compact('clients', 'tickets', 'title'));
    }

    public function store(TicketFormRequest $request)
    {
        // dd($request->all());
        $this->authorize('create', Ticket::class);

        DB::transaction(function () use ($request) {
            $ticket = new Ticket;

            $ticket->article = $request->article;
            $ticket->description = $request->description;

            $ticket->client()->associate($request->client);

            if ($request->hasFile('photo')) {
                $ticket->addMediaFromRequest('photo')->toMediaCollection('tickets-images');
            }

            $ticket->save();

            if ($request->has(['is_retour', 'ticket_retoure']) && $request->filled(['is_retour', 'ticket_retoure'])) {
                $parentTicket = Ticket::find($request->ticket_retoure);

                if ($parentTicket) {
                    if ($parentTicket->estimates()->exists()) {
                        $estimate = Estimate::find($parentTicket->estimates[0]?->id);

                        $estimate->tickets()->syncWithoutDetaching([$ticket->id]);
                    }
                    if ($parentTicket->invoices()->exists()) {
                        $invoice = Invoice::find($parentTicket->invoices[0]?->id);

                        $invoice->tickets()->syncWithoutDetaching([$ticket->id]);
                    }
                    if ($parentTicket->technicien()->exists()) {
                        $user = User::find($parentTicket->technicien?->id);

                        $ticket->technicien()->associate($user);
                    }
                    if ($parentTicket->statuses()->exists()) {
                        foreach ($parentTicket->statuses as $status) {
                            $ticket->statuses()->attach(
                                $status->id,
                                [
                                    'user_id' => $status->pivot->user_id,
                                    'start_at' => $status->pivot->start_at,
                                    'description' => $status->pivot->description,
                                ]
                            );
                        }
                    }
                    $ticket->update(['status' => $parentTicket->status, 'etat' => $parentTicket->etat]);
                }
            }

            if (! $request->has(['is_retour', 'ticket_retoure']) && ! $request->filled(['is_retour', 'ticket_retoure'])) {
                $ticket->statuses()->attach(
                    Status::NON_TRAITE,
                    [
                        'user_id' => auth()->id(),
                        'start_at' => now(),
                        'description' => __('status.history.'.Status::NON_TRAITE, ['user' => auth()->user()->full_name]),
                    ]
                );
            }
        });

        return redirect(route('admin:tickets.list'))->with('success', "L'ajoute a éte effectuer avec success");
    }

    public function show(Ticket $ticket)
    {
        $this->authorize('view', $ticket);

        $ticket->load(['media' => function ($q) {
            $q->take(5);
        }, 'technicien:id,nom,prenom', 'client:id,entreprise', 'statuses']);
        $ticket->load('delivery', 'invoices:id,uuid,full_number', 'estimates:id,uuid,full_number')
            ->loadCount('delivery');

        // dd($ticket->statuses()->first()->name);
        return view('theme.pages.Ticket.__single_v2.index', compact('ticket'));
    }

    public function edit(Ticket $ticket)
    {
        $this->authorize('update', $ticket);

        if ($ticket->isClosed()) {
            return redirect($ticket->url)->with('error', 'Ce ticket est clôturé et ne peut plus être modifié.');
        }

        $ticket->load('statuses');

        // Get all technicians for reassignment (Super Admin only)
        $techniciens = collect();
        if (auth()->user()->can('ticket.reassign')) {
            $techniciens = User::permission('ticket.work')
                ->select('id', 'nom', 'prenom')
                ->orderBy('nom')
                ->orderBy('prenom')
                ->where('active', true)
                ->get();
        }

        // Get all clients for client selection
        $clients = app(ClientInterface::class)->select(['id', 'entreprise', 'uuid'])->get();

        $title = 'Tickets';

        return view('theme.pages.Ticket.__edit.index', compact('ticket', 'title', 'techniciens', 'clients'));
    }

    public function update(TicketUpdateFormRequest $request, Ticket $ticket)
    {
        $this->authorize('update', $ticket);

        if ($ticket->isClosed()) {
            return redirect($ticket->url)->with('error', 'Ce ticket est clôturé et ne peut plus être modifié.');
        }

        $createdAt = Carbon::createFromFormat('Y-m-d H:i:s', $request->date('created_at'))->format('Y-m-d H:i:s');

        // Check if client was changed
        $oldClientId = $ticket->client_id;
        $newClientId = $request->client_id;
        $clientChanged = $oldClientId != $newClientId;

        $ticket->update($request->validated() + ['created_at' => $createdAt]);

        // Add history entry if client was changed
        if ($clientChanged) {
            $oldClient = app(ClientInterface::class)->getClient($oldClientId);
            $newClient = app(ClientInterface::class)->getClient($newClientId);

            $ticket->statuses()->attach(
                $ticket->status,
                [
                    'user_id' => auth()->id(),
                    'start_at' => now(),
                    'description' => "🔄 Changement de client\n".
                        'Ticket #'.$ticket->code."\n".
                        'Modifié par: '.auth()->user()->full_name."\n".
                        'Ancien client: '.($oldClient ? $oldClient->entreprise : 'Non défini')."\n".
                        'Nouveau client: '.$newClient->entreprise."\n",
                ]
            );
        }

        $message = 'La modification a été effectuée avec succès';
        if ($clientChanged) {
            $message .= '. Le client a été changé vers: '.$newClient->entreprise;
        }

        return redirect($ticket->edit)->with('success', $message);
    }

    public function attachements(TicketAttachementsFormRequest $request, Ticket $ticket)
    {
        // $this->authorize('update', $ticket);

        // dd($request->all());
        /*if ($request->hasFile('photos')) {
            $ticket->addMediaFromRequest('photos')->toMediaCollection('tickets-images');
        }*/
        if ($request->file('photos')) {
            foreach ($request->file('photos') as $photo) {
                $ticket->addMedia($photo)->toMediaCollection('tickets-images');
            }
        }

        return redirect()->back()->with('success', 'Les pièces jointes ont été ajoutées avec succès');
    }

    /**
     * Force close the ticket: a terminal status with no SLA/aging indicators, recorded in the
     * status history with who closed it and an optional reason. Requires SuperAdmin or the
     * ticket.close permission (route + policy).
     */
    public function close(Request $request, Ticket $ticket)
    {
        $this->authorize('close', $ticket);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($ticket->isClosed()) {
            return redirect($ticket->url)->with('success', 'Ce ticket est déjà clôturé.');
        }

        $reason = trim((string) ($validated['reason'] ?? ''));

        DB::transaction(function () use ($ticket, $reason): void {
            $ticket->update(['status' => Status::CLOSED]);

            $ticket->statuses()->attach(
                Status::CLOSED,
                [
                    'user_id' => auth()->id(),
                    'start_at' => now(),
                    'description' => __('status.history.'.Status::CLOSED, ['user' => auth()->user()->full_name])
                        .($reason !== '' ? "\n".$reason : ''),
                ]
            );
        });

        return redirect($ticket->url)->with('success', 'Le ticket a été clôturé.');
    }

    /**
     * Reassign ticket to a different technician (Super Admin only)
     */
    public function reassign(Request $request, Ticket $ticket)
    {
        $this->authorize('canReassign', $ticket);

        if ($ticket->isClosed()) {
            return redirect($ticket->url)->with('error', 'Ce ticket est clôturé et ne peut plus être réassigné.');
        }

        $request->validate([
            'technicien_id' => 'required|exists:users,id',
            'reassignment_reason' => 'required|string|max:500',
        ]);

        $oldTechnicien = $ticket->technicien;
        $newTechnicien = User::findOrFail($request->technicien_id);

        // Check if the new user has Technicien role
        if (! $newTechnicien->worksOnTickets()) {
            return redirect()->back()->with('error', 'L\'utilisateur sélectionné doit avoir le rôle Technicien.');
        }

        // Update ticket assignment
        $ticket->update([
            'user_id' => $newTechnicien->id,
        ]);

        // Add status history for reassignment
        $ticket->statuses()->attach(
            $ticket->status,
            [
                'user_id' => auth()->id(),
                'start_at' => now(),
                'description' => 'Réassignation du ticket par '.auth()->user()->full_name.
                    ' de '.($oldTechnicien ? $oldTechnicien->full_name : 'Non assigné').
                    ' vers '.$newTechnicien->full_name.
                    '. Raison: '.$request->reassignment_reason,
            ]
        );

        return redirect()->back()->with('success', 'Le ticket a été réassigné avec succès à '.$newTechnicien->full_name);
    }

    public function downloadFiles(Request $request)
    {
        $request->validate(['ticket' => 'required|uuid']);

        $ticket = Ticket::whereUuid($request->ticket)->firstOrFail();

        $downloads = $ticket->getMedia('tickets-images');

        // Download the files associated with the media in a streamed way.
        // No prob if your files are very large.
        $fileName = 'ticket-'.Str::slug($ticket->article).'-files.zip';

        return MediaStream::create($fileName)->addMedia($downloads);
    }

    public function delete(Request $request)
    {
        $request->validate(['ticket' => 'required|uuid']);

        $ticket = Ticket::whereUuid($request->ticket)->firstOrFail();

        $this->authorize('delete', $ticket);

        if ($ticket) {
            $ticket->statuses()->detach();

            $ticket->estimates()->detach();

            $ticket->invoices()->detach();

            $ticket->warranty()->delete();

            $ticket->delivery()->delete();

            $ticket->reports()->delete();

            /*if (!$ticket->is_retour && $ticket->retour_number > 0) {
                $ticket->decrement('retour_number');
            }*/

            $ticket->delete();

            return redirect(route('admin:tickets.list'))->with('success', 'La supprission a été effectué  avec success');
        }

        return redirect()->back()->with('error', 'Error !!!');
    }

    public function media(Ticket $ticket)
    {
        $ticket->loadCount('media');

        return view('theme.pages.Ticket.__media.index', compact('ticket'));
    }

    public function deleteMedia(Request $request, Ticket $ticket)
    {

        $request->validate(['mediaId' => 'required|integer']);

        if ($ticket) {
            $ticket->deleteMedia($request->mediaId);

            return redirect()->back()->with('success', 'La supprission a été effectué  avec success');
        }

        return redirect()->back()->with('success', 'La supprission Probleùm');

        // $toDeleteIds = $request->mediaId;
        /*if(count($toDeleteIds)) {
                $mediaTodelete = Media::whereIn('id', $toDeleteIds)->delete();
        }*/
    }

    public function historical(Ticket $ticket)
    {
        $ticket->load(['client:id,entreprise', 'statuses' => fn ($statuses) => $statuses->orderByPivot('id')]);
        $durations = TicketSla::durations($ticket);

        return view('theme.pages.Ticket.__historical.index', compact('ticket', 'durations'));
    }

    public function ticketSettings(TicketSettings $setting, Request $request)
    {
        // dd(\ticketApp::ticketSetting()->start_from);
        $setting->start_from = (int) $request->input('start_from');
        $setting->prefix = '#TCK';

        $setting->save();

        return redirect()->back()->with('success', 'La configuration a été effectué  avec success');
    }
}
