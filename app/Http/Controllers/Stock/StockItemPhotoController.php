<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Stock\StockItem;
use Illuminate\Http\RedirectResponse;

/**
 * Stock item photo deletion. Uploads happen with the item create/edit forms; this endpoint only
 * removes a photo that belongs to the item and its dedicated collection.
 */
class StockItemPhotoController extends Controller
{
    public function destroy(StockItem $item, int $photo): RedirectResponse
    {
        abort_unless(auth()->user()->can('stock.items.manage'), 403);

        $media = $item->media()
            ->where('collection_name', StockItem::PHOTO_COLLECTION)
            ->whereKey($photo)
            ->firstOrFail();

        $media->delete();

        return redirect($item->edit_url)->with('success', 'La photo a été supprimée avec succès.');
    }
}
