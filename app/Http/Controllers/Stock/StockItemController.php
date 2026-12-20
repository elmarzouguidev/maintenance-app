<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StockItemFormRequest;
use App\Models\Finance\Provider;
use App\Models\Stock\StockCategory;
use App\Models\Stock\StockItem;
use App\Services\Stock\StockService;
use App\Support\ListSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Stock items CRUD. Creating an item optionally records an opening balance ("stock initial") as
 * a StockService movement. Editing never touches the counters: those change only through
 * movements, so history stays truthful.
 */
class StockItemController extends Controller
{
    private const PER_PAGE = 30;

    public function index(Request $request): View
    {
        abort_unless(auth()->user()->can('stock.browse'), 403);

        $search = ListSearch::term();

        $request->validate([
            'state' => ['nullable', Rule::in(['out'])],
            'stock_category_id' => ['nullable', 'integer'],
        ]);

        $items = StockItem::query()
            ->listing($search)
            ->when($request->filled('stock_category_id'), fn ($q) => $q->where('stock_category_id', (int) $request->input('stock_category_id')))
            ->when($request->input('state') === 'out', fn ($q) => $q->outOfStock())
            ->with(['category:id,name', 'media'])
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $categories = StockCategory::query()->orderBy('name')->get(['id', 'name']);

        return view('theme.pages.Stock.Items.index', compact('items', 'categories', 'search'));
    }

    public function create(): View
    {
        abort_unless(auth()->user()->can('stock.items.manage'), 403);

        $categories = StockCategory::query()->where('active', true)->orderBy('name')->pluck('name', 'id');
        $providers = Provider::query()->orderBy('entreprise')->pluck('entreprise', 'id');

        return view('theme.pages.Stock.Items.create', compact('categories', 'providers'));
    }

    public function store(StockItemFormRequest $request, StockService $stock): RedirectResponse
    {
        abort_unless(auth()->user()->can('stock.items.manage'), 403);

        $data = collect($request->validated())->except(['photos'])->all();
        $data['active'] = $request->boolean('active');

        $item = new StockItem($data);
        $item->save();

        $initial = (float) $request->input('initial_quantity', 0);

        if ($initial > 0) {
            $stock->initial($item, $initial, ['user' => auth()->user(), 'note' => 'Stock initial à la création']);
        }

        $this->storePhotos($item, $request);

        return redirect($item->url)->with('success', 'L’article de stock a été créé avec succès.');
    }

    public function show(StockItem $item): View
    {
        abort_unless(auth()->user()->can('stock.browse'), 403);

        $item->load('category:id,name', 'provider:id,uuid,entreprise', 'media');

        $movements = $item->movements()
            ->with('user:id,nom,prenom')
            ->limit(50)
            ->get();

        $tickets = $item->tickets()
            ->with(['client:id,entreprise'])
            ->latest('stock_item_ticket.created_at')
            ->limit(20)
            ->get();

        return view('theme.pages.Stock.Items.show', compact('item', 'movements', 'tickets'));
    }

    public function edit(StockItem $item): View
    {
        abort_unless(auth()->user()->can('stock.items.manage'), 403);

        $categories = StockCategory::query()->orderBy('name')->pluck('name', 'id');
        $providers = Provider::query()->orderBy('entreprise')->pluck('entreprise', 'id');
        $item->load('media');

        return view('theme.pages.Stock.Items.edit', compact('item', 'categories', 'providers'));
    }

    public function update(StockItemFormRequest $request, StockItem $item): RedirectResponse
    {
        abort_unless(auth()->user()->can('stock.items.manage'), 403);

        $data = $request->validated();
        $data['active'] = $request->boolean('active');

        // Update only descriptive fields: quantity and reserved_quantity are never mass-assigned.
        $item->fill(collect($data)->except(['photos', 'quantity', 'reserved_quantity'])->all());
        $item->save();

        $this->storePhotos($item, $request);

        return redirect($item->url)->with('success', 'L’article de stock a été modifié avec succès.');
    }

    public function destroy(StockItem $item): RedirectResponse
    {
        abort_unless(auth()->user()->can('stock.items.manage'), 403);

        // Soft delete: the ledger and the historical document lines keep pointing at the item.
        $item->delete();

        return redirect(route('admin:stock:items.index'))->with('success', 'L’article de stock a été supprimé.');
    }

    /**
     * Attach every uploaded photo to the item's media collection. Existing photos are kept;
     * removal goes through the dedicated photo endpoint.
     */
    private function storePhotos(StockItem $item, StockItemFormRequest $request): void
    {
        if (! $request->hasFile('photos')) {
            return;
        }

        foreach ((array) $request->file('photos', []) as $photo) {
            $item->addMedia($photo)->toMediaCollection(StockItem::PHOTO_COLLECTION);
        }
    }
}
