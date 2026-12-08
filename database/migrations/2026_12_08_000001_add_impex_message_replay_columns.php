<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RefactorCircus\Impex\Support\Tables;

/**
 * Links a replayed message to the one it replays.
 *
 * The ledger is write-once: replaying a message never changes it. The replay
 * is a new row that names its original, who replayed it and whether its body
 * was edited. The link is a plain indexed column rather than a foreign key,
 * as `step_id` and `delivery_id` are: messages are mass pruned by age, and an
 * original pruned before its replay leaves the replay standing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(Tables::name('messages'), function (Blueprint $table): void {
            $table->ulid('replayed_from_id')->nullable()->index(Tables::name('messages').'_replayed_from_id_index');
            $table->string('replayed_by_type', 191)->nullable();
            $table->string('replayed_by_id', 191)->nullable();
            $table->boolean('body_edited')->default(false);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable(Tables::name('messages'))) {
            return;
        }

        Schema::table(Tables::name('messages'), function (Blueprint $table): void {
            $table->dropIndex(Tables::name('messages').'_replayed_from_id_index');
            $table->dropColumn(['replayed_from_id', 'replayed_by_type', 'replayed_by_id', 'body_edited']);
        });
    }
};
