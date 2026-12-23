<?php

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;

/**
 * Raised when a wallet debit would take the balance below zero. It is a ValidationException so every
 * existing "could not complete" handler keeps working.
 */
class InsufficientWalletBalanceException extends ValidationException
{
    public int $requestedPaise = 0;

    public int $balancePaise = 0;

    public static function balanceChanged(): self
    {
        return self::forAmount(0, 0);
    }

    public static function forAmount(int $requestedPaise, int $balancePaise): self
    {
        $exception = self::withMessages([
            'wallet' => 'Wallet balance changed, please retry.',
        ]);
        $exception->requestedPaise = $requestedPaise;
        $exception->balancePaise = $balancePaise;

        return $exception;
    }
}
