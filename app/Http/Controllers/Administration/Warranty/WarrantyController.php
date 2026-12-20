<?php

namespace App\Http\Controllers\Administration\Warranty;

use App\Exports\WarrantiesExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Application\Warranty\WarrantyFormRequest;
use App\Models\Ticket;
use App\Models\Utilities\Warranty;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WarrantyController extends Controller
{
    private const WARRANTIES_PER_PAGE = 30;

    /**
     * The warranties list (UI kit): search by ticket code in the query string ("q"), 30 per page.
     */
    public function index(Request $request): View
    {
        abort_unless(auth()->user()->can('warranty.browse'), 403);

        $search = $this->search($request);

        $warranties = Warranty::query()
            ->listing($search)
            ->paginate(self::WARRANTIES_PER_PAGE)
            ->withQueryString();

        $alertCount = Warranty::query()->needingAttention()->count();

        return view('theme.pages.Warranty.index', compact('warranties', 'search', 'alertCount'));
    }

    /**
     * The listed warranties, with the same search, as an Excel file (xlsx) or a PDF.
     * mPDF writes the PDF: it is the PDF library the app installs (config/excel.php names Dompdf).
     */
    public function export(Request $request, string $format): BinaryFileResponse
    {
        abort_unless(auth()->user()->can('warranty.browse'), 403);

        $export = new WarrantiesExport($this->search($request));

        return $format === 'pdf'
            ? Excel::download($export, 'garanties.pdf', ExcelWriter::MPDF)
            : Excel::download($export, 'garanties.xlsx', ExcelWriter::XLSX);
    }

    /**
     * Create form: a warranty for a ticket that does not have one yet.
     */
    public function create(): View
    {
        abort_unless(auth()->user()->can('warranty.create'), 403);

        $tickets = Ticket::query()
            ->whereDoesntHave('warranty')
            ->orderByDesc('id')
            ->get(['id', 'uuid', 'code', 'code_retour', 'is_retour', 'article'])
            ->mapWithKeys(fn (Ticket $ticket): array => [$ticket->uuid => trim($ticket->code.' — '.$ticket->article)])
            ->all();

        return view('theme.pages.Warranty.create', compact('tickets'));
    }

    public function store(WarrantyFormRequest $request): RedirectResponse
    {
        abort_unless(auth()->user()->can('warranty.create'), 403);

        $validated = $request->validated();

        $ticket = Ticket::query()->where('uuid', $validated['ticket'])->firstOrFail();

        if ($ticket->warranty()->exists()) {
            throw ValidationException::withMessages([
                'ticket' => 'Ce ticket possède déjà une garantie.',
            ]);
        }

        $ticket->warranty()->create($this->attributes($request, $validated, [
            'active' => true,
            'notify_admin' => true,
            'notify_client' => false,
        ]));

        return redirect(route('admin:warranty.index'))->with('success', 'La garantie a été créée avec succès.');
    }

    /**
     * Edit form: period, description and notification flags, plus the links to the original
     * ticket and its invoices.
     */
    public function edit(Warranty $warranty): View
    {
        abort_unless(auth()->user()->can('warranty.edit'), 403);

        $warranty->load(['ticket.client', 'ticket.invoices:id,uuid,full_number']);

        return view('theme.pages.Warranty.edit', compact('warranty'));
    }

    public function update(WarrantyFormRequest $request, Warranty $warranty): RedirectResponse
    {
        abort_unless(auth()->user()->can('warranty.edit'), 403);

        $warranty->update($this->attributes($request, $request->validated(), [
            'active' => $warranty->active,
            'notify_admin' => $warranty->notify_admin,
            'notify_client' => $warranty->notify_client,
        ]));

        return redirect(route('admin:warranty.index'))->with('success', 'La garantie a été modifiée avec succès.');
    }

    public function destroy(Warranty $warranty): RedirectResponse
    {
        abort_unless(auth()->user()->can('warranty.delete'), 403);

        $warranty->delete();

        return redirect(route('admin:warranty.index'))->with('success', 'La garantie a été supprimée.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  array{active: bool, notify_admin: bool, notify_client: bool}  $booleanDefaults
     * @return array<string, mixed>
     */
    private function attributes(WarrantyFormRequest $request, array $validated, array $booleanDefaults): array
    {
        return [
            'start_at' => Carbon::parse($validated['start_at'])->startOfDay(),
            'end_at' => Carbon::parse($validated['end_at'])->startOfDay(),
            'description' => $validated['description'] ?? null,
            'active' => $request->has('active') ? $request->boolean('active') : $booleanDefaults['active'],
            'notify_admin' => $request->has('notify_admin') ? $request->boolean('notify_admin') : $booleanDefaults['notify_admin'],
            'notify_client' => $request->has('notify_client') ? $request->boolean('notify_client') : $booleanDefaults['notify_client'],
        ];
    }

    private function search(Request $request): string
    {
        return trim((string) $request->query('q', ''));
    }
}
