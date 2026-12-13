<?php

namespace App\Console\Commands;

use App\Support\Stock\SchemaGuard;
use Illuminate\Console\Command;

/**
 * Read-only deployment check for the stock module (audit finding M-2).
 *
 * Verifies that every stock-critical table is InnoDB, because the module's concurrency safety
 * depends on row-level locking and transactions. Exits non-zero when a table is missing or not
 * InnoDB, so a deploy pipeline can fail safely instead of shipping a silently unprotected module.
 *
 * It never alters anything: it only reads information_schema.
 *
 *     php artisan stock:check
 */
class StockCheckCommand extends Command
{
    protected $signature = 'stock:check';

    protected $description = 'Vérifie que les tables de stock sont InnoDB (pré-requis des verrous transactionnels).';

    public function handle(): int
    {
        $engines = SchemaGuard::engines();

        $rows = [];
        $broken = [];

        foreach ($engines as $table => $engine) {
            $ok = $engine !== null && strcasecmp((string) $engine, 'InnoDB') === 0;
            $rows[] = [$table, $engine ?? '(absent)', $ok ? 'OK' : 'ERREUR'];

            if (! $ok) {
                $broken[] = $table;
            }
        }

        $this->table(['Table', 'Moteur', 'État'], $rows);

        if ($broken !== []) {
            $this->error('Tables de stock non transactionnelles (InnoDB attendu) : '.implode(', ', $broken));
            $this->line('Sans InnoDB, SELECT ... FOR UPDATE ne protège pas contre les écritures concurrentes.');

            return self::FAILURE;
        }

        $this->info('Toutes les tables de stock sont InnoDB : les verrous transactionnels sont actifs.');

        return self::SUCCESS;
    }
}
