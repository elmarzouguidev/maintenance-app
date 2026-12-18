<?php

namespace App\Http\Controllers\Administration\Ticket;

use App\Http\Controllers\Controller;
use App\Models\TechnicianCapacity;
use App\Models\User;
use App\Support\TicketPlanning;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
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
            'canManageCapacity' => auth()->user()->can('ticket.planning.capacity'),
        ]);
    }

    public function updateCapacity(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->can('ticket.planning.capacity'), 403);

        $validated = $request->validate([
            'technician_id' => ['required', 'integer'],
            'weekly_hours' => ['required', 'numeric', 'min:0', 'max:168'],
        ]);

        $technician = User::permission('ticket.work')
            ->where('active', true)
            ->whereKey($validated['technician_id'])
            ->firstOrFail();

        $minutes = (int) round((float) $validated['weekly_hours'] * 60);

        if ($minutes === TicketPlanning::DEFAULT_WEEKLY_MINUTES) {
            TechnicianCapacity::query()->where('user_id', $technician->id)->delete();
        } else {
            TechnicianCapacity::query()->updateOrCreate(
                ['user_id' => $technician->id],
                ['weekly_minutes' => $minutes],
            );
        }

        return redirect()->back()->with('success', 'Capacité de '.$technician->full_name.' enregistrée.');
    }
}
