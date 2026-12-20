<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StockCategoryFormRequest;
use App\Models\Stock\StockCategory;
use App\Support\ListSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Stock categories CRUD. A category with items is not hard-deleted; items keep the reference.
 */
class StockCategoryController extends Controller
{
    private const PER_PAGE = 50;

    public function index(): View
    {
        abort_unless(auth()->user()->can('stock.browse'), 403);

        $search = ListSearch::term();

        $categories = StockCategory::query()
            ->listing($search)
            ->withCount('items')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('theme.pages.Stock.Categories.index', compact('categories', 'search'));
    }

    public function create(): View
    {
        abort_unless(auth()->user()->can('stock.categories.manage'), 403);

        return view('theme.pages.Stock.Categories.create');
    }

    public function store(StockCategoryFormRequest $request): RedirectResponse
    {
        abort_unless(auth()->user()->can('stock.categories.manage'), 403);

        $category = StockCategory::query()->create([
            'name' => $request->validated('name'),
            'description' => $request->validated('description'),
            'active' => $request->boolean('active', true),
        ]);

        return redirect(route('admin:stock:categories.index'))->with('success', 'La catégorie a été créée avec succès.');
    }

    public function edit(StockCategory $category): View
    {
        abort_unless(auth()->user()->can('stock.categories.manage'), 403);

        return view('theme.pages.Stock.Categories.edit', compact('category'));
    }

    public function update(StockCategoryFormRequest $request, StockCategory $category): RedirectResponse
    {
        abort_unless(auth()->user()->can('stock.categories.manage'), 403);

        $category->update([
            'name' => $request->validated('name'),
            'description' => $request->validated('description'),
            'active' => $request->boolean('active'),
        ]);

        return redirect(route('admin:stock:categories.index'))->with('success', 'La catégorie a été modifiée avec succès.');
    }

    public function destroy(StockCategory $category): RedirectResponse
    {
        abort_unless(auth()->user()->can('stock.categories.manage'), 403);

        $category->delete();

        return redirect(route('admin:stock:categories.index'))->with('success', 'La catégorie a été supprimée.');
    }
}
