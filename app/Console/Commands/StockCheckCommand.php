<?php

namespace App\Console\Commands;

use App\Support\Stock\SchemaGuard;
use Illuminate\Console\Command;

/**
 * Read-only deployment check for the stock module (audit finding M-2).
 *
 * Verifies that every stock-critical table is on a storage engine that supports transactions and
 * row-level locking — the module's concurrency safety depends on it. The check is metadata-driven
 * (information_schema.ENGINES), not a hardcoded engine name, so it follows the server's real
 * capabilities. Exits non-zero when a table is missing or its engine is not transactional, so a
 * deploy pipeline fails safely instead of shipping a silently unprotected module.
 *
 * It never alters anything: it only reads information_schema, and never converts an engine.
 *
 *     php artisan stock:check
 */
class StockCheckCommand extends Command
{
    protected $signature = 'stock:check';

    protected $description = 'Vérifie que les tables de stock utilisent un moteur transactionnel (pré-requis des verrous).';

    public function handle(): int
    {
        $rows = [];
        $broken = [];

        foreach (SchemaGuard::engines() as $table => $engine) {
            $ok = $engine !== null && SchemaGuard::supportsTransactions($engine);
            $rows[] = [$table, $engine ?? '(absente)', $ok ? 'OK' : 'ERREUR'];

            if (! $ok) {
                $broken[$table] = $engine;
            }
        }

        $this->table(['Table', 'Moteur', 'État'], $rows);

        if ($broken !== []) {
            $detail = collect($broken)
                ->map(fn (?string $engine, string $table): string => $table.' ('.($engine ?? 'absente').')')
                ->implode(', ');

            $this->error('Tables de stock sur un moteur non transactionnel : '.$detail);
            $this->line('Sans moteur transactionnel, SELECT ... FOR UPDATE ne protège pas contre les écritures concurrentes.');
            $this->line('Corrigez l’environnement (moteur par défaut / conversion explicite approuvée) puis relancez stock:check.');

            return self::FAILURE;
        }

        $this->info('Toutes les tables de stock sont sur un moteur transactionnel : les verrous sont effectifs.');

        return self::SUCCESS;
    }
}
