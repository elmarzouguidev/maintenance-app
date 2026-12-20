<?php

namespace App\Services\Stock;

use App\Constants\StockMovementType;
use App\Models\Stock\StockItem;
use App\Models\Stock\StockMovement;
use App\Models\User;
use App\Support\Stock\Quantity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The single writer of stock quantities. Every change goes through apply(), which:
 *
 *  1. opens a DB transaction,
 *  2. re-reads the item row with SELECT ... FOR UPDATE (serialises concurrent writers) — this
 *     requires the stock tables to be InnoDB; see App\Support\Stock\SchemaGuard and `stock:check`,
 *  3. applies the signed delta to quantity (physical) or reserved_quantity (hold),
 *  4. refuses to go negative or to reserve more than is physically present,
 *  5. saves the counter and appends one immutable stock_movements row.
 *
 * Quantity arithmetic uses exact fixed-point decimals (bcmath via App\Support\Stock\Quantity),
 * matching the DECIMAL(12,2) storage — no float drift. A wrong movement is never edited: write an
 * opposite correction.
 *
 * Lock order: when several locks are needed, always take the item row FIRST and the ticket pivot
 * SECOND (see TicketPartService), to avoid deadlocks between consumers.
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
        float|int|string $quantity,
        bool $isReservation = false,
        array $options = [],
    ): StockMovement {
        $qty = Quantity::of($quantity);

        if (! Quantity::isPositive($qty)) {
            throw new \InvalidArgumentException('La quantité d’un mouvement doit être strictement positive.');
        }

        return DB::transaction(function () use ($item, $type, $direction, $qty, $isReservation, $options): StockMovement {
            /** @var StockItem $locked */
            $locked = StockItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();

            $name = $locked->name;

            if ($isReservation) {
                $newReserved = Quantity::add($locked->reserved_quantity, $direction === StockMovement::IN ? $qty : Quantity::sub(0, $qty));

                if (Quantity::lt($newReserved, '0')) {
                    throw InsufficientStockException::forItem($name, (float) $locked->reserved_quantity, (float) $qty);
                }

                if (Quantity::gt($newReserved, $locked->quantity)) {
                    throw InsufficientStockException::forItem($name, $locked->availableQuantity() + (float) $locked->reserved_quantity, (float) $qty);
                }

                $locked->reserved_quantity = $newReserved;
            } else {
                $newQuantity = Quantity::add($locked->quantity, $direction === StockMovement::IN ? $qty : Quantity::sub(0, $qty));
                $allowNegative = (bool) ($options['allow_negative'] ?? false);

                if (Quantity::lt($newQuantity, '0') && ! $allowNegative) {
                    throw InsufficientStockException::forItem($name, (float) $locked->quantity, (float) $qty);
                }

                // Never leave more held than physically present after a physical decrease.
                if (Quantity::lt($newQuantity, $locked->reserved_quantity)) {
                    throw InsufficientStockException::forItem($name, (float) $locked->quantity - (float) $locked->reserved_quantity, (float) $qty);
                }

                $locked->quantity = $newQuantity;
            }

            $locked->save();

            $source = $options['source'] ?? null;

            return $locked->movements()->create([
                'type' => $type,
                'direction' => $direction,
                'quantity' => $qty,
                'is_reservation' => $isReservation,
                'source_type' => $source ? $source->getMorphClass() : null,
                'source_id' => $source?->getKey(),
                'note' => $options['note'] ?? null,
                'user_id' => ($options['user'] ?? auth()->user())?->getKey(),
                'occurred_at' => $options['occurred_at'] ?? now(),
            ]);
        });
    }

    public function initial(StockItem $item, float|int|string $quantity, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::Initial, StockMovement::IN, $quantity, false, $options);
    }

    /**
     * Goods received against a purchase order. Only called at the confirmed receipt stage.
     */
    public function receive(StockItem $item, float|int|string $quantity, Model $source, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::Receipt, StockMovement::IN, $quantity, false, ['source' => $source, ...$options]);
    }

    public function increase(StockItem $item, float|int|string $quantity, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::ManualIn, StockMovement::IN, $quantity, false, $options);
    }

    public function decrease(StockItem $item, float|int|string $quantity, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::ManualOut, StockMovement::OUT, $quantity, false, $options);
    }

    public function correction(StockItem $item, string $direction, float|int|string $quantity, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::Correction, $direction, $quantity, false, $options);
    }

    /**
     * Physical consumption (a part actually used). Reduces physical stock.
     */
    public function consume(StockItem $item, float|int|string $quantity, Model $source, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::Consumption, StockMovement::OUT, $quantity, false, ['source' => $source, ...$options]);
    }

    /**
     * Return of a consumed part to stock (unused, repairs cancelled).
     */
    public function returnToStock(StockItem $item, float|int|string $quantity, Model $source, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::Return, StockMovement::IN, $quantity, false, ['source' => $source, ...$options]);
    }

    /**
     * Hold quantity for a ticket (reserved increases; physical stock unchanged).
     */
    public function reserve(StockItem $item, float|int|string $quantity, Model $source, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::Reservation, StockMovement::IN, $quantity, true, ['source' => $source, ...$options]);
    }

    /**
     * Release a hold without consuming it (reserved decreases; physical stock unchanged).
     */
    public function release(StockItem $item, float|int|string $quantity, Model $source, array $options = []): StockMovement
    {
        return $this->apply($item, StockMovementType::ReservationRelease, StockMovement::OUT, $quantity, true, ['source' => $source, ...$options]);
    }

    /**
     * Reserve as much of $quantity as is available (physical minus other holds), computed *inside*
     * the row lock so two concurrent reservations cannot over-hold. Returns the amount reserved
     * (scale-2 string, possibly "0.00", never more than $quantity). Writes one Reservation
     * movement when it reserves.
     */
    public function reserveUpTo(StockItem $item, float|int|string $quantity, Model $source, array $options = []): string
    {
        $qty = Quantity::of($quantity);

        if (! Quantity::isPositive($qty)) {
            return Quantity::of(0);
        }

        return DB::transaction(function () use ($item, $qty, $source, $options): string {
            /** @var StockItem $locked */
            $locked = StockItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();

            $toReserve = Quantity::min($qty, Quantity::max($locked->availableQuantity(), '0'));

            if (! Quantity::isPositive($toReserve)) {
                return Quantity::of(0);
            }

            $locked->reserved_quantity = Quantity::add($locked->reserved_quantity, $toReserve);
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
     * Rebuild the item counters from its ledger (maintenance tool, run inside a lock). The ledger
     * is authoritative; this never deletes movements.
     */
    public function recalculate(StockItem $item): void
    {
        DB::transaction(function () use ($item): void {
            /** @var StockItem $locked */
            $locked = StockItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();

            $quantity = '0';
            $reserved = '0';

            foreach ($locked->movements()->get() as $movement) {
                $quantity = Quantity::add($quantity, $movement->physicalDelta());
                $reserved = Quantity::add($reserved, $movement->reservedDelta());
            }

            $locked->quantity = Quantity::of($quantity);
            $locked->reserved_quantity = Quantity::max($reserved, '0');
            $locked->save();
        });
    }
}
