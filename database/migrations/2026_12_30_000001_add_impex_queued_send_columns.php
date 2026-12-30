<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RefactorCircus\Impex\Support\Tables;

/**
 * What a queued send needs.
 *
 * A message names two runs: `run_id`, the run that caused it, and
 * `started_run_id`, the run it started. Before this an inbound message kept
 * the run it started in `run_id`, so those move over. `envelope` holds,
 * encrypted, how an accepted message is to be sent until it has been, and
 * `builder` the class that builds what it sends, when its body is only a
 * reference. A step's `backoff` is how long it waits between attempts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(Tables::name('messages'), function (Blueprint $table): void {
            $table->ulid('started_run_id')->nullable()->index(Tables::name('messages').'_started_run_id_index');
            $table->longText('envelope')->nullable();
            $table->string('builder')->nullable();
            $table->text('response_preview')->nullable();
            $table->timestamp('sent_at')->nullable();
        });

        Schema::table(Tables::name('run_steps'), function (Blueprint $table): void {
            $table->json('backoff')->nullable();
        });

        $this->move('run_id', 'started_run_id');
    }

    public function down(): void
    {
        if (Schema::hasTable(Tables::name('messages'))) {
            $this->move('started_run_id', 'run_id');

            Schema::table(Tables::name('messages'), function (Blueprint $table): void {
                $table->dropIndex(Tables::name('messages').'_started_run_id_index');
                $table->dropColumn(['started_run_id', 'envelope', 'builder', 'response_preview', 'sent_at']);
            });
        }

        if (Schema::hasTable(Tables::name('run_steps'))) {
            Schema::table(Tables::name('run_steps'), function (Blueprint $table): void {
                $table->dropColumn('backoff');
            });
        }
    }

    /**
     * Move the run inbound messages started from one column to the other, a
     * thousand rows at a time so a large ledger is never locked whole. A run
     * already pruned is dropped rather than moved back: `run_id` is a foreign
     * key.
     */
    private function move(string $from, string $to): void
    {
        $messages = Tables::name('messages');

        do {
            $rows = DB::table($messages)
                ->where('direction', 'inbound')
                ->whereNotNull($from)
                ->limit(1000)
                ->pluck($from, 'id');

            if ($rows->isEmpty()) {
                return;
            }

            $known = $to === 'run_id'
                ? DB::table(Tables::name('runs'))->whereIn('id', $rows->unique()->values())->pluck('id')->flip()
                : null;

            foreach ($rows->groupBy(fn (mixed $run): string => (string) $run, preserveKeys: true) as $run => $group) {
                DB::table($messages)->whereIn('id', $group->keys())->update([
                    $to => $known === null || $known->has($run) ? (string) $run : null,
                    $from => null,
                ]);
            }
        } while ($rows->count() === 1000);
    }
};
