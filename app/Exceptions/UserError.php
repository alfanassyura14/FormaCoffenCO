<?php

namespace App\Exceptions;

use RuntimeException;

/** Kesalahan yang pesannya aman dan berguna untuk ditampilkan ke pengguna. */
class UserError extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 400)
    {
        parent::__construct($message);
    }
}
