<?php

namespace App\Exceptions;

use RuntimeException;

class SyncConflictException extends RuntimeException
{
    public function __construct(public array $serverRecord, string $message = 'The record was changed by someone else.', public ?array $context = null)
    {
        parent::__construct($message);
    }

    public function render()
    {
        return response()->json(['message' => $this->getMessage(), 'server_record' => $this->serverRecord], 409);
    }
}
