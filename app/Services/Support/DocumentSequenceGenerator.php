<?php

declare(strict_types=1);

namespace App\Services\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class DocumentSequenceGenerator
{
    /**
     * Atomically generate the next sequence code matching the given prefix.
     *
     * Uses a single locked row in `document_sequences` (O(1) per call).
     * On first use for a prefix, initializes from the highest existing number in the target table
     * so pre-existing records created before this table was introduced are never collided with.
     *
     * @param  class-string<Model>  $modelClass
     */
    public function next(string $modelClass, string $column, string $prefix, int $padLength = 5): string
    {
        return DB::transaction(function () use ($modelClass, $column, $prefix, $padLength): string {
            $now = now();

            DB::table('document_sequences')->insertOrIgnore([
                'prefix' => $prefix,
                'last_value' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $sequence = DB::table('document_sequences')
                ->where('prefix', $prefix)
                ->lockForUpdate()
                ->first();

            $currentLast = (int) ($sequence->last_value ?? 0);

            if ($currentLast === 0) {
                $currentLast = $this->resolveExistingMax($modelClass, $column, $prefix);
            }

            $nextValue = $currentLast + 1;

            DB::table('document_sequences')
                ->where('prefix', $prefix)
                ->update([
                    'last_value' => $nextValue,
                    'updated_at' => $now,
                ]);

            return sprintf('%s%0'.$padLength.'d', $prefix, $nextValue);
        });
    }

    /**
     * One-time initialization scan for prefixes that already have records in the target table.
     *
     * @param  class-string<Model>  $modelClass
     */
    private function resolveExistingMax(string $modelClass, string $column, string $prefix): int
    {
        $query = $modelClass::query();
        if (in_array(SoftDeletes::class, class_uses_recursive($modelClass), true)) {
            $query = $modelClass::withTrashed();
        }

        $existing = $query
            ->where($column, 'like', "{$prefix}%")
            ->pluck($column);

        $max = 0;
        foreach ($existing as $number) {
            if (preg_match('/(\d+)$/', (string) $number, $matches)) {
                $max = max($max, (int) $matches[1]);
            }
        }

        return $max;
    }
}
