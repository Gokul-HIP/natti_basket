<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Raised inside a ticket transaction when a message is posted outside an active chat session.
 */
class SupportChatSessionExpiredException extends RuntimeException
{
    public static function forCustomer(): self
    {
        return new self('This chat session has expired. Please wait for our support team to reopen it.');
    }

    public static function forClosedTicket(): self
    {
        return new self('This ticket is closed. Change its status to reopen it, then extend the chat session before replying.');
    }

    public static function forStaff(): self
    {
        return new self('This chat session has expired. Extend the session before replying.');
    }
}
