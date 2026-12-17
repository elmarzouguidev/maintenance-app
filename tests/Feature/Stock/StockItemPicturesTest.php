<?php

use App\Models\Stock\StockItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

/*
 * Stock item pictures: upload on create/edit, thumbnails on the list/detail pages, and scoped
 * deletion guarded by stock.items.manage.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    useFakeViteServer();
    Storage::fake('public');

    $this->superAdmin = User::factory()->create(['active' => true]);
    $this->superAdmin->assignRole(Role::findOrCreate('SuperAdmin', 'admin'));
    $this->actingAs($this->superAdmin);
});

it('offers a multiple photo upload on the create and edit forms', function () {
    $item = StockItem::factory()->create();

    $this->get(route('admin:stock:items.create'))
        ->assertOk()
        ->assertSee('enctype="multipart/form-data"', false)
        ->assertSee('name="photos[]"', false)
        ->assertSee('multiple', false);

    $this->get(route('admin:stock:items.edit', $item->uuid))
        ->assertOk()
        ->assertSee('enctype="multipart/form-data"', false)
        ->assertSee('name="photos[]"', false)
        ->assertSee('Photos existantes');
});

it('stores the uploaded pictures with a new stock item and shows them', function () {
    $this->post(route('admin:stock:items.store'), [
        'name' => 'Écran OLED',
        'unit' => 'unité',
        'purchase_price' => 1500,
        'active' => 1,
        'photos' => [
            UploadedFile::fake()->image('face.jpg', 800, 600),
            UploadedFile::fake()->image('dos.png', 800, 600),
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $item = StockItem::query()->where('name', 'Écran OLED')->firstOrFail();
    $photos = $item->getMedia(StockItem::PHOTO_COLLECTION);

    expect($photos)->toHaveCount(2);

    foreach ($photos as $photo) {
        Storage::disk('public')->assertExists($photo->id.'/'.$photo->file_name);
        expect($photo->hasGeneratedConversion('thumb'))->toBeTrue();
    }

    $thumb = $photos->first()->getUrl('thumb');

    $this->get(route('admin:stock:items.index'))
        ->assertOk()
        ->assertSee($thumb, false);

    $this->get(route('admin:stock:items.show', $item->uuid))
        ->assertOk()
        ->assertSee('Photos')
        ->assertSee($photos->first()->getFullUrl(), false)
        ->assertSee($thumb, false);
});

it('wires the photo gallery lightbox on the item and edit pages', function () {
    $item = StockItem::factory()->create();
    foreach (['face.jpg', 'dos.jpg'] as $name) {
        $item->addMedia(UploadedFile::fake()->image($name, 300, 300))
            ->toMediaCollection(StockItem::PHOTO_COLLECTION);
    }

    $photos = $item->getMedia(StockItem::PHOTO_COLLECTION);

    foreach ([$item->url, $item->edit_url] as $url) {
        $this->get($url)
            ->assertOk()
            ->assertSee('data-stock-photo-gallery', false)
            ->assertSee('x-ref="lightbox"', false)
            ->assertSee('x-on:click.prevent="open(0)"', false)
            ->assertSee('x-on:click.prevent="open(1)"', false)
            ->assertSee('aria-label="Photo précédente"', false)
            ->assertSee('aria-label="Photo suivante"', false)
            ->assertSee('aria-label="Fermer la galerie"', false)
            ->assertSee('Miniatures des photos', false)
            ->assertSee('x-on:keydown.arrow-left.prevent="previous()"', false)
            ->assertSee($photos[0]->getFullUrl(), false)
            ->assertSee($photos[1]->getFullUrl(), false);
    }
});

it('does not render the gallery viewer when an item has no photos', function () {
    $item = StockItem::factory()->create();

    $this->get($item->url)
        ->assertOk()
        ->assertDontSee('data-stock-photo-gallery', false);

    $this->get($item->edit_url)
        ->assertOk()
        ->assertDontSee('data-stock-photo-gallery', false);
});

it('rejects non-image photos on stock item creation', function () {
    $this->post(route('admin:stock:items.store'), [
        'name' => 'Document',
        'unit' => 'unité',
        'purchase_price' => 10,
        'active' => 1,
        'photos' => [UploadedFile::fake()->create('note.pdf', 100, 'application/pdf')],
    ])->assertSessionHasErrors('photos.0');

    expect(StockItem::query()->where('name', 'Document')->exists())->toBeFalse();
});

it('adds photos to an existing item without touching its counters', function () {
    $item = StockItem::factory()->create(['quantity' => 5]);

    $this->post(route('admin:stock:items.update', $item->uuid), [
        'name' => $item->name,
        'unit' => 'unité',
        'purchase_price' => 10,
        'active' => 1,
        'photos' => [UploadedFile::fake()->image('photo.png', 300, 300)],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $item->refresh();

    expect($item->getMedia(StockItem::PHOTO_COLLECTION))->toHaveCount(1)
        ->and((float) $item->quantity)->toBe(5.0);
});

it('deletes a photo belonging to the item', function () {
    $item = StockItem::factory()->create();
    $item->addMedia(UploadedFile::fake()->image('photo.jpg', 300, 300))
        ->toMediaCollection(StockItem::PHOTO_COLLECTION);

    $photo = $item->getFirstMedia(StockItem::PHOTO_COLLECTION);

    $this->get(route('admin:stock:items.edit', $item->uuid))
        ->assertOk()
        ->assertSee('Photos existantes')
        ->assertSee(route('admin:stock:items.photos.destroy', ['item' => $item->uuid, 'photo' => $photo->id]), false);

    $this->delete(route('admin:stock:items.photos.destroy', ['item' => $item->uuid, 'photo' => $photo->id]))
        ->assertRedirect(route('admin:stock:items.edit', $item->uuid))
        ->assertSessionHas('success');

    expect($item->refresh()->getMedia(StockItem::PHOTO_COLLECTION))->toHaveCount(0);
});

it('forbids deleting a photo without stock.items.manage', function () {
    $item = StockItem::factory()->create();
    $item->addMedia(UploadedFile::fake()->image('photo.jpg', 100, 100))
        ->toMediaCollection(StockItem::PHOTO_COLLECTION);
    $photo = $item->getFirstMedia(StockItem::PHOTO_COLLECTION);

    $this->actingAs(User::factory()->create(['active' => true]))
        ->delete(route('admin:stock:items.photos.destroy', ['item' => $item->uuid, 'photo' => $photo->id]))
        ->assertForbidden();

    expect($item->refresh()->getMedia(StockItem::PHOTO_COLLECTION))->toHaveCount(1);
});

it('refuses to delete a photo through another item', function () {
    $item = StockItem::factory()->create();
    $otherItem = StockItem::factory()->create();
    $item->addMedia(UploadedFile::fake()->image('photo.jpg', 100, 100))
        ->toMediaCollection(StockItem::PHOTO_COLLECTION);
    $photo = $item->getFirstMedia(StockItem::PHOTO_COLLECTION);

    $this->delete(route('admin:stock:items.photos.destroy', ['item' => $otherItem->uuid, 'photo' => $photo->id]))
        ->assertNotFound();

    expect($item->refresh()->getMedia(StockItem::PHOTO_COLLECTION))->toHaveCount(1);
});
