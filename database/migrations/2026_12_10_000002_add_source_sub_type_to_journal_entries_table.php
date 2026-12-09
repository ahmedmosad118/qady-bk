<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('journal_entries')) {
            return;
        }

        if (! Schema::hasColumn('journal_entries', 'source_sub_type')) {
            Schema::table('journal_entries', function (Blueprint $table): void {
                $table->string('source_sub_type', 50)->default('')->after('source_id');
            });
        }

        $indexes = Schema::getIndexes('journal_entries');
        $hasCompositeUnique = false;

        foreach ($indexes as $index) {
            if ($index['unique'] && $index['columns'] === ['source_type', 'source_id']) {
                Schema::table('journal_entries', function (Blueprint $table) use ($index): void {
                    $table->dropUnique($index['name']);
                });
            }

            if ($index['unique'] && $index['columns'] === ['source_type', 'source_id', 'source_sub_type']) {
                $hasCompositeUnique = true;
            }
        }

        if (! $hasCompositeUnique) {
            Schema::table('journal_entries', function (Blueprint $table): void {
                $table->unique(['source_type', 'source_id', 'source_sub_type'], 'journal_entries_source_unique');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('journal_entries') || ! Schema::hasColumn('journal_entries', 'source_sub_type')) {
            return;
        }

        $hasMultipleEntriesPerSource = DB::table('journal_entries')
            ->whereNotNull('source_type')
            ->whereNotNull('source_id')
            ->select('source_type', 'source_id')
            ->groupBy('source_type', 'source_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasMultipleEntriesPerSource) {
            throw new RuntimeException(
                'Cannot roll back source_sub_type migration while multiple journal entries share the same source_type and source_id.'
            );
        }

        $indexes = Schema::getIndexes('journal_entries');
        $hasLegacyUnique = false;

        foreach ($indexes as $index) {
            if ($index['unique'] && $index['columns'] === ['source_type', 'source_id', 'source_sub_type']) {
                Schema::table('journal_entries', function (Blueprint $table) use ($index): void {
                    $table->dropUnique($index['name']);
                });
            }

            if ($index['unique'] && $index['columns'] === ['source_type', 'source_id']) {
                $hasLegacyUnique = true;
            }
        }

        if (! $hasLegacyUnique) {
            Schema::table('journal_entries', function (Blueprint $table): void {
                $table->unique(['source_type', 'source_id'], 'journal_entries_source_unique');
            });
        }

        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->dropColumn('source_sub_type');
        });
    }
};
