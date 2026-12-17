<?php

namespace App\Policies;

use App\Constants\Status;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Auth\Access\Response;

class TicketPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     *
     * @return Response|bool
     */
    public function viewAny(User $user)
    {
        //
    }

    /**
     * Determine whether the user can view the model.
     *
     * @return Response|bool
     */
    public function view(User $user, Ticket $ticket)
    {
        return $user->checkPermissionTo('ticket.read')
            ? Response::allow()
            : Response::deny("désolé vous n'avez pas l'autorisation de voir ce ticket .");
    }

    public function create(User $user)
    {
        return $user->checkPermissionTo('ticket.create')
            ? Response::allow()
            : Response::deny("désolé vous n'avez pas l'autorisation de crée un ticket .");
    }

    public function update(User $user, Ticket $ticket)
    {
        if ($ticket->isClosed()) {
            return Response::deny('désolé ce ticket est clôturé et ne peut plus être modifié .');
        }

        return $user->checkPermissionTo('ticket.edit')
            ? Response::allow()
            : Response::deny("désolé vous n'avez pas l'autorisation de modifier ce ticket .");
    }

    public function delete(User $user, Ticket $ticket)
    {
        return $user->checkPermissionTo('ticket.delete')
            ? Response::allow()
            : Response::deny("désolé vous n'avez pas l'autorisation de supprimer ce ticket .");
    }

    public function restore(User $user, Ticket $ticket)
    {
        //
    }

    public function forceDelete(User $user, Ticket $ticket)
    {
        return $user->checkPermissionTo('ticket.delete')
            ? Response::allow()
            : Response::deny("désolé vous n'avez pas l'autorisation de supprimer ce ticket .");
    }

    /**
     * Open the processing page: technicians (ticket.work), those who manage every technician's
     * diagnostics, and those who answer for the customer (diagnostic.confirm).
     */
    public function canDiagnose(User $user, Ticket $ticket)
    {
        return $user->worksOnTickets() || $user->checkPermissionTo('diagnostic.manage_assigned') || $user->checkPermissionTo('diagnostic.confirm')
            ? Response::allow()
            : Response::deny("désolé vous n'avez pas l'autorisation de diagnostiquer ce ticket .");
    }

    public function canStoreDiagnose(User $user, Ticket $ticket)
    {
        return ! $ticket->isClosed() && $user->writesDiagnosticOf($ticket)
            ? Response::allow()
            : Response::deny("désolé vous n'avez pas l'autorisation de diagnostiquer ce ticket .");
    }

    public function canConfirme(User $user, Ticket $ticket)
    {
        return $user->checkPermissionTo('diagnostic.confirm')
            && $ticket->user_id !== null
            && $ticket->status == Status::EN_ATTENTE_DE_BON_DE_COMMAND
            ? Response::allow()
            : Response::deny("désolé vous n'avez pas l'autorisation de confirmer  ce ticket il faut crée le devis avant confirmé .");
    }

    public function canRepear(User $user, Ticket $ticket)
    {
        return $user->repairs($ticket)
            ? Response::allow()
            : Response::deny("désolé vous n'avez pas l'autorisation de Réparer  ce ticket .");
    }

    public function canRepearStore(User $user, Ticket $ticket)
    {
        return $user->repairs($ticket) && $ticket->status == Status::EN_COURS_DE_REPARATION
            ? Response::allow()
            : Response::deny("désolé vous n'avez pas l'autorisation de Réparer  ce ticket .");
    }

    public function close(User $user, Ticket $ticket)
    {
        return $user->checkPermissionTo('ticket.close')
            ? Response::allow()
            : Response::deny("désolé vous n'avez pas l'autorisation de clôturer ce ticket .");
    }

    public function canReassign(User $user, Ticket $ticket)
    {
        if ($ticket->isClosed()) {
            return Response::deny('désolé ce ticket est clôturé et ne peut plus être réassigné .');
        }

        return $user->checkPermissionTo('ticket.reassign')
            ? Response::allow()
            : Response::deny("désolé vous n'avez pas l'autorisation de réassigner ce ticket .");
    }

    /**
     * Manage the stock parts of this ticket (request / reserve / consume / return / release).
     *
     * Requires BOTH the stock permission and, like every other work action on a ticket, a ticket
     * relation: the assigned technician (reparations.edit on their own ticket, mirroring
     * canRepear), or someone who manages every technician's work (reparations.manage_assigned /
     * diagnostic.manage_assigned). `stock.parts.manage` alone is not enough to touch another
     * technician's ticket. Uses checkPermissionTo (not can()) so a SuperAdmin is treated like any
     * other user for the work relation, exactly as User::repairs()/writesDiagnosticOf() do.
     */
    public function manageStockParts(User $user, Ticket $ticket)
    {
        $allowed = $user->checkPermissionTo('stock.parts.manage')
            && ($user->repairs($ticket)
                || $user->checkPermissionTo('reparations.manage_assigned')
                || $user->checkPermissionTo('diagnostic.manage_assigned'));

        return $allowed
            ? Response::allow()
            : Response::deny("désolé vous n'avez pas l'autorisation de gérer les pièces de ce ticket .");
    }
}
