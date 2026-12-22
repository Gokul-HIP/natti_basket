<?php

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;

/**
 * Raised before payment starts when a cart asks for more than is available.
 * It is a normal validation error (key "cart") that also carries the per-line detail.
 */
class CartStockException extends ValidationException
{
    /**
     * @var list<array<string, mixed>>
     */
    public array $lines = [];

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    public static function forLines(array $lines, string $message): self
    {
        $exception = static::withMessages(['cart' => [$message]]);
        $exception->lines = $lines;

        return $exception;
    }
}
