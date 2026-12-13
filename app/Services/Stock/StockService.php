<?php

namespace App\Services\Stock;

use App\Constants\StockMovementType;
use App\Models\Stock\StockItem;
use App\Models\Stock\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The single writer of stock quantities. Every change goes through apply(), which:
 *
 *  1. opens a DB transaction,
 *  2. re-reads the item row with SELECT ... FOR UPDATE (serialises concurrent writers),
 *  3. applies the signed delta to quantity (physical) or reserved_quantity (hold),
 *  4. refuses to go negative or to reserve more than is physically present,
 *  5. saves the counter and appends one immutable stock_movements row.
 *
 * Counters are stored as decimals; the ledger row is the authoritative history.
 * A wrong movement is never edited: write an opposite correction.
 */
class StockService
{
    /**
     * Low-level primitive. Prefer the named helpers below.
     *
     * @param  array{note?: ?string, source?: ?Model, user?: ?User, occurred_at?: mixed, allow_negative?: bool}  $options
     */
    public function apply(
        StockItem $item,
        StockMovementType $type,
        string $direction,
        float $quantity,
        bool $isReservation = false,
        array $options = [],
    ): StockMovement {
        $quantity = round($quantity, 2);

        if ($quantity <= 0) {
            throw new \InvalidArgumentException('La quantité d’un mouvement doit être strictement positive.');
        }

        return DB::transaction(function () use ($item, $type, $direction, $quantity, $isReservation, $options): StockMovement {
            /** @var StockItem $locked */
            $locked = StockItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();

            $allowNegative = (bool) ($options['allow_negative'] ?? false);
            $signed = $direction === StockMovement::IN ? $quantity : -1 * $quantity;
            $name = $locked->name;

            if ($isReservation) {
                $newReserved = round((float) $locked->reserved_quantity + $signed, 2);

                if ($newReserved < 0) {
                    throw InsufficientStockException::forItem($name, (float) $locked->reserved_quantity, abs($signed));
                }

                if ($newReserved > (float) $locked->quantity) {
                    throw InsufficientStockException::forItem($name, $locked->availableQuantity() + (float) $locked->reserved_quantity, abs($signed));
                }

                $locked->reserved_quantity = $newReserved;
            } else {
                $newQuantity = round((float) $locked->quantity + $signed, 2);

                if ($newQuantity < 0 && ! $allowNegative) {
                    throw InsufficientStockException::forItem($name, (float) $locked->quantity, abs($signed));
                }

                // Never leave more held than physically present after a physical decrease.
                if ($newQuantity < (float) $locked->reserved_quantity) {
                    throw InsufficientStockException::forItem($name, (float) $locked->quantity - (float) $locked->reserved_quantity, abs($signed));
                }

                $locked->quantity = $newQuantity;
            }

            $locked->save();

            $source = $options['source'] ?? null;

            return $locked->movements()->create([
                'type' => $type,
                'direction' => $direction,
                'quantity' => $quantity,
                'is_reservation' => $isReservation,
                'source_type' => $source ? $source->getMorphClass() : null,
                'source_id' => $source?->getKey(),
                'note' => $options['note'] ?? null,
                'user_id' => ($options['user'] ?? auth()->user())?->getKey(),
                'occurred_at' => $options['occurred_at'] ?? now(),
            ]);
        });
    }

    /**
     * Opening balance entered when an item is first stocked.
     */
    public function initial(StockItem $item, float $quantity, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::Initial, StockMovement::IN, $quantity, false, $options);
    }

    /**
     * Goods received against a purchase order. Only called at the confirmed receipt stage.
     */
    public function receive(StockItem $item, float $quantity, Model $source, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::Receipt, StockMovement::IN, $quantity, false, ['source' => $source, ...$options]);
    }

    public function increase(StockItem $item, float $quantity, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::ManualIn, StockMovement::IN, $quantity, false, $options);
    }

    public function decrease(StockItem $item, float $quantity, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::ManualOut, StockMovement::OUT, $quantity, false, $options);
    }

    public function correction(StockItem $item, string $direction, float $quantity, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::Correction, $direction, $quantity, false, $options);
    }

    /**
     * Physical consumption (a part actually used). Reduces physical stock.
     */
    public function consume(StockItem $item, float $quantity, Model $source, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::Consumption, StockMovement::OUT, $quantity, false, ['source' => $source, ...$options]);
    }

    /**
     * Return of a consumed part to stock (unused, repairs cancelled).
     */
    public function returnToStock(StockItem $item, float $quantity, Model $source, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::Return, StockMovement::IN, $quantity, false, ['source' => $source, ...$options]);
    }

    /**
     * Hold quantity for a ticket (reserved increases; physical stock unchanged).
     */
    public function reserve(StockItem $item, float $quantity, Model $source, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::Reservation, StockMovement::IN, $quantity, true, ['source' => $source, ...$options]);
    }

    /**
     * Release a hold without consuming it (reserved decreases; physical stock unchanged).
     */
    public function release(StockItem $item, float $quantity, Model $source, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::ReservationRelease, StockMovement::OUT, $quantity, true, ['source' => $source, ...$options]);
    }

    /**
     * Reserve as much of $quantity as is available (physical minus other holds), computed *inside*
     * the row lock so two concurrent reservations cannot over-hold. Returns the amount reserved
     * (possibly 0, never more than $quantity). Writes one Reservation movement when it reserves.
     */
    public function reserveUpTo(StockItem $item, float $quantity, Model $source, array $options = []): float
    {
        $quantity = round($quantity, 2);

        if ($quantity <= 0) {
            return 0.0;
        }

        return DB::transaction(function () use ($item, $quantity, $source, $options): float {
            /** @var StockItem $locked */
            $locked = StockItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();

            $toReserve = round(min($quantity, max($locked->availableQuantity(), 0)), 2);

            if ($toReserve <= 0) {
                return 0.0;
            }

            $locked->reserved_quantity = round((float) $locked->reserved_quantity + $toReserve, 2);
            $locked->save();

            $locked->movements()->create([
                'type' => StockMovementType::Reservation,
                'direction' => StockMovement::IN,
                'quantity' => $toReserve,
                'is_reservation' => true,
                'source_type' => $source->getMorphClass(),
                'source_id' => $source->getKey(),
                'note' => $options['note'] ?? null,
                'user_id' => ($options['user'] ?? auth()->user())?->getKey(),
                'occurred_at' => $options['occurred_at'] ?? now(),
            ]);

            return $toReserve;
        });
    }

    /**
     * Rebuild the item counters from its ledger (maintenance tool, run inside a lock). The
     * ledger is authoritative; this never deletes movements.
     */
    public function recalculate(StockItem $item): void
    {
        DB::transaction(function () use ($item): void {
            /** @var StockItem $locked */
            $locked = StockItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();

            $quantity = 0.0;
            $reserved = 0.0;

            foreach ($locked->movements()->get() as $movement) {
                $quantity += $movement->physicalDelta();
                $reserved += $movement->reservedDelta();
            }

            $locked->quantity = round($quantity, 2);
            $locked->reserved_quantity = round(max($reserved, 0), 2);
            $locked->save();
        });
    }
}
