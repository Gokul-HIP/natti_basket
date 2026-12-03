<?php

namespace App\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class CodeSequenceService
{
    public function nextCode(string $sequenceKey, string $prefix, int $padLength = 4): string
    {
        return DB::transaction(function () use ($sequenceKey, $prefix, $padLength): string {
            $row = DB::table('sequence_counters')
                ->where('sequence_key', $sequenceKey)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                DB::table('sequence_counters')->insertOrIgnore([
                    'sequence_key' => $sequenceKey,
                    'current_value' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $row = DB::table('sequence_counters')
                    ->where('sequence_key', $sequenceKey)
                    ->lockForUpdate()
                    ->first();
            }

            $nextValue = ((int) ($row->current_value ?? 0)) + 1;

            DB::table('sequence_counters')
                ->where('sequence_key', $sequenceKey)
                ->update([
                    'current_value' => $nextValue,
                    'updated_at' => now(),
                ]);

            return $prefix.str_pad((string) $nextValue, $padLength, '0', STR_PAD_LEFT);
        }, 5);
    }

    /**
     * Execute a creation callback that generates a unique code, retrying on transient UniqueConstraintViolationException.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function withRetry(callable $callback, int $maxAttempts = 3): mixed
    {
        $attempt = 0;

        while (true) {
            $attempt++;
            try {
                return $callback();
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= $maxAttempts) {
                    throw $e;
                }
            }
        }
    }
}
