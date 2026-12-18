<?php

namespace App\Http\Controllers\Administration\Ticket;

use App\Http\Controllers\Controller;
use App\Support\TicketPlanning;
use Illuminate\Contracts\View\View;

class TicketPlanningController extends Controller
{
    public function index(): View
    {
        abort_unless(auth()->user()->can('ticket.planning.browse'), 403);

        return view('theme.pages.Ticket.__planning.index', [
            'planning' => TicketPlanning::make(),
            'canReassign' => auth()->user()->can('ticket.reassign'),
        ]);
    }
}
