<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A ticket's invoices and estimates were linked two ways: an invoices/estimates.ticket_id column
 * (Ticket::invoice(), Ticket::estimate(), hasOne) and the ticket_invoice / ticket_estimate pivots
 * (Ticket::invoices(), Ticket::estimates()). The two never overlapped. Only the pivots stay (user
 * decision 2026-12-01): every column link is copied into its pivot, the original pairs are kept in
 * removed_document_ticket_links for down(), then the columns are dropped.
 */
return new class extends Migration
{
    /**
     * Document table => [pivot table, pivot column of the document].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const LINKS = [
        'invoices' => ['ticket_invoice', 'invoice_id'],
        'estimates' => ['ticket_estimate', 'estimate_id'],
    ];

    public function up(): void
    {
        Schema::create('removed_document_ticket_links', function (Blueprint $table): void {
            $table->id();
            $table->string('document_table');
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('ticket_id');
            $table->boolean('added_to_pivot');
        });

        DB::transaction(function (): void {
            foreach (self::LINKS as $documents => [$pivot, $documentKey]) {
                foreach (DB::table($documents)->whereNotNull('ticket_id')->get(['id', 'ticket_id']) as $document) {
                    $link = [$documentKey => $document->id, 'ticket_id' => $document->ticket_id];
                    $missing = DB::table($pivot)->where($link)->doesntExist();

                    if ($missing) {
                        DB::table($pivot)->insert([...$link, 'uuid' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
                    }

                    DB::table('removed_document_ticket_links')->insert([
                        'document_table' => $documents, 'document_id' => $document->id, 'ticket_id' => $document->ticket_id, 'added_to_pivot' => $missing,
                    ]);
                }
            }
        });

        foreach (array_keys(self::LINKS) as $documents) {
            $hasForeignKey = collect(Schema::getForeignKeys($documents))->contains(fn (array $key): bool => $key['columns'] === ['ticket_id']);

            Schema::table($documents, function (Blueprint $table) use ($hasForeignKey): void {
                if ($hasForeignKey) {
                    $table->dropForeign(['ticket_id']);
                }

                $table->dropColumn('ticket_id');
            });
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::LINKS) as $documents) {
            Schema::table($documents, function (Blueprint $table): void {
                $table->unsignedBigInteger('ticket_id')->nullable()->index();
            });
        }

        DB::transaction(function (): void {
            foreach (DB::table('removed_document_ticket_links')->get() as $link) {
                [$pivot, $documentKey] = self::LINKS[$link->document_table];

                DB::table($link->document_table)->where('id', $link->document_id)->update(['ticket_id' => $link->ticket_id]);

                if ($link->added_to_pivot) {
                    DB::table($pivot)->where([$documentKey => $link->document_id, 'ticket_id' => $link->ticket_id])->delete();
                }
            }
        });

        Schema::dropIfExists('removed_document_ticket_links');
    }
};
