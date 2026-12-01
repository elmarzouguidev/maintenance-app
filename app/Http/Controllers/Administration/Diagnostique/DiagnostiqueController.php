<?php

namespace App\Http\Controllers\Administration\Diagnostique;

use App\Constants\Etat;
use App\Constants\Response;
use App\Constants\Status;
use App\Http\Controllers\Controller;
use App\Http\Requests\Application\Report\ReportFormRequest;
use App\Http\Requests\Application\Ticket\EstimateResponseRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Repositories\Client\ClientInterface;
use App\Support\DiagnosticBoard;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class DiagnostiqueController extends Controller
{
    /**
     * The board depends on the permissions, in this order: every technician's tickets
     * (diagnostic.manage_assigned), one's own (diagnostic.assigned.browse), then the admin view
     * (diagnostic.browse). Work permissions are read with checkPermissionTo so that a SuperAdmin
     * gets the admin view, as before.
     */
    public function index(): View
    {
        $user = auth()->user();

        if ($user->checkPermissionTo('diagnostic.manage_assigned')) {
            return $this->board('theme.pages.Diagnostic.index', Ticket::query()->whereNotNull('user_id'), DiagnosticBoard::technicianSteps());
        }

        if ($user->checkPermissionTo('diagnostic.assigned.browse')) {
            return $this->board('theme.pages.Diagnostic.index', $user->tickets()->getQuery(), DiagnosticBoard::technicianSteps());
        }

        if ($user->can('diagnostic.browse')) {
            $tickets = QueryBuilder::for(Ticket::query()->whereIn('etat', [Etat::REPARABLE, Etat::NON_REPARABLE])->whereNotNull('user_id'))
                ->allowedFilters(
                    AllowedFilter::scope('GetClient', 'filters_client'),
                    AllowedFilter::scope('GetEtat', 'filters_etat'),
                    AllowedFilter::scope('GetTechnicien', 'filters_technicien'),
                    AllowedFilter::scope('DateBetween', 'filters_date'),
                )
                ->getEloquentBuilder();

            return $this->board('theme.pages.Diagnostic.__admin.index', $tickets, DiagnosticBoard::adminSteps(), [
                'clients' => app(ClientInterface::class)->getClients(['id', 'uuid', 'entreprise', 'contact']),
                'techniciens' => User::permission('ticket.work')->select(['id', 'uuid', 'nom', 'prenom'])->where('active', true)->get(),
            ]);
        }

        abort(403);
    }

    /**
     * The board for $tickets, narrowed by the search (?q=: number, device, reference or client,
     * Ticket::scopeSearch): the count of every step, and the selected step's tickets (?etape=,
     * else the first step with tickets), paginated.
     *
     * @param  Builder<Ticket>  $tickets
     * @param  list<array{key: string, phase: ?string, label: string, status: int, icon: string, variant: string, url: string, action: ?string, newestFirst: bool}>  $steps
     * @param  array<string, mixed>  $data
     */
    private function board(string $view, Builder $tickets, array $steps, array $data = []): View
    {
        $search = is_string($query = request()->query('q')) ? trim($query) : '';
        $tickets->search($search);
        $counts = (clone $tickets)->toBase()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $steps = collect($steps)->map(fn (array $step): array => [...$step, 'count' => (int) ($counts[$step['status']] ?? 0)]);
        $step = $steps->firstWhere('key', request()->query('etape'))
            ?? $steps->first(fn (array $step): bool => $step['count'] > 0)
            ?? $steps->first();
        $direction = $step['newestFirst'] ? 'desc' : 'asc';

        return view($view, [...$data, 'search' => $search, 'steps' => $steps->all(), 'step' => $step, 'tickets' => $tickets
            ->where('status', $step['status'])
            ->with('client:id,entreprise', 'technicien:id,nom,prenom')
            ->orderBy('created_at', $direction)
            ->orderBy('id', $direction)
            ->paginate(DiagnosticBoard::TICKETS_PER_PAGE)
            ->withQueryString(),
        ]);
    }

    public function diagnose(Ticket $ticket)
    {
        if (auth()->user()->can('diagnostic.confirm')) {
            $ticket->loadCount('estimate');
        }
        if (auth()->user()->worksOnTickets() && $ticket->diagnoseReports()->count() > 0 && $ticket->diagnoseReports->close_report) {
            return redirect()->route('admin:tickets.list');
        }

        $this->authorize('canDiagnose', $ticket);

        if (auth()->user()->worksOnTickets() && $ticket->user_id == null) {
            $ticket->technicien()->associate(auth()->id())->save();

            $ticket->update([
                'status' => Status::EN_COURS_DE_DIAGNOSTIC,
                'started_at' => now(),
            ]);

            $ticket->statuses()->attach(
                Status::EN_COURS_DE_DIAGNOSTIC,
                [
                    'user_id' => auth()->id(),
                    'start_at' => now(),
                    'description' => __('status.history.'.Status::EN_COURS_DE_DIAGNOSTIC, ['user' => auth()->user()->full_name]),
                ]);
        }

        return view('theme.pages.Ticket.__diagnostic.index', compact('ticket'));
    }

    public function storeDiagnose(ReportFormRequest $request, Ticket $ticket)
    {
        // dd($request->all());
        // dd($ticket->diagnoseReports()->count()<= 0);
        $this->authorize('canStoreDiagnose', $ticket);

        if ($ticket->diagnoseReports()->count() <= 0) {
            $ticket->statuses()->attach(
                Status::EN_COURS_DE_DIAGNOSTIC,
                [
                    'user_id' => auth()->id(),
                    'start_at' => now(),
                    'description' => __('status.history.rediger_le_rapport', ['user' => auth()->user()->full_name]),
                ]);
        }

        $ticket->reports()->updateOrCreate(
            [
                'ticket_id' => $ticket->id,
                'type' => $request->type,
            ],
            [
                'content' => $request->content,
                'type' => $request->type,
                'user_id' => auth()->id(),
            ]
        );

        $ticket->update(['etat' => $request->etat]);

        $message = 'Le rapport a éte crée avec success';

        if ($request->has('sendreport') && $request->filled('sendreport') && $request->sendreport == 'yessendit') {
            // dd((int)$request->etat === Etat::REPARABLE,'DD',$request->etat,'--',Etat::REPARABLE);

            if ((int) $request->etat == Etat::REPARABLE) {
                $ticket->update(['status' => Status::EN_ATTENTE_DE_DEVIS]);

                $ticket->statuses()->attach(
                    Status::EN_ATTENTE_DE_DEVIS,
                    [
                        'user_id' => auth()->id(),
                        'start_at' => now(),
                        'description' => __('status.history.'.Status::EN_ATTENTE_DE_DEVIS, ['user' => auth()->user()->full_name]),
                    ]);

                $ticket->diagnoseReports()->update(['close_report' => true]);

                $message = 'Le rapport a éte envoyer  avec success';
            }

            if ((int) $request->etat == Etat::NON_REPARABLE) {
                $ticket->update(['etat' => $request->etat, 'status' => Status::RETOUR_NON_REPARABLE]);

                $ticket->statuses()->attach(
                    Status::RETOUR_NON_REPARABLE,
                    [
                        'user_id' => auth()->id(),
                        'start_at' => now(),
                        'description' => __('status.history.'.Status::RETOUR_NON_REPARABLE, ['user' => auth()->user()->full_name]),
                    ]);

                $ticket->diagnoseReports()->update(['close_report' => true]);
            }
        }

        return redirect()->back()->with('success', $message);
    }

    public function sendConfirm(EstimateResponseRequest $request, Ticket $ticket)
    {
        // dd('Oui',$request->response);
        $this->authorize('canConfirme', $ticket);

        if ((int) $request->response == Response::DEVIS_ACCEPTE) {
            $ticket->statuses()->attach(
                Status::A_REPARER,
                [
                    'user_id' => auth()->id(),
                    'start_at' => now(),
                    'description' => __('status.history.'.Status::A_REPARER, ['user' => auth()->user()->full_name]),
                ]);

            $ticket->update(['status' => Status::A_REPARER]);
            $ticket->estimate()->update(['status' => Response::DEVIS_ACCEPTE]);

            // $ticket->diagnoseReports()->update(['close_report' => true]);
        } elseif ((int) $request->response == Response::DEVIS_NON_ACCEPTE) {
            $ticket->statuses()->attach(
                Status::RETOUR_DEVIS_NON_CONFIRME,
                [
                    'user_id' => auth()->id(),
                    'start_at' => now(),
                    'description' => __('status.history.'.Status::RETOUR_DEVIS_NON_CONFIRME, ['user' => auth()->user()->full_name]),
                ]);

            $ticket->update(['status' => Status::RETOUR_DEVIS_NON_CONFIRME]);
            $ticket->estimate()->update(['status' => Response::DEVIS_NON_ACCEPTE]);

            // $ticket->diagnoseReports()->update(['close_report' => true]);
        }

        return redirect()->back()->with('success', 'Le Ticket a éte Traité  avec success');
    }
}
