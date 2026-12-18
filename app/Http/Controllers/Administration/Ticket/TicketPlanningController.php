<?php

namespace App\Http\Controllers\Administration\Ticket;

use App\Http\Controllers\Controller;
use App\Support\TicketPlanning;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class TicketPlanningController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(auth()->user()->can('ticket.planning.browse'), 403);

        $technicianId = $request->integer('technicien');
        $page = max(1, $request->integer('page', 1));

        return view('theme.pages.Ticket.__planning.index', [
            'planning' => TicketPlanning::make(
                technicianId: $technicianId > 0 ? $technicianId : null,
                page: $page,
            ),
            'canReassign' => auth()->user()->can('ticket.reassign'),
        ]);
    }
}
