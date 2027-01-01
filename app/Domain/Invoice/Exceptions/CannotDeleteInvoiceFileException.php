<?php

namespace App\Domain\Invoice\Exceptions;

class CannotDeleteInvoiceFileException extends \RuntimeException
{
    public function __construct(int $id, ?\Throwable $previous = null)
    {
        $message = sprintf('Couldnt delete file for invoice %s', $id);
        parent::__construct($message, previous: $previous);
    }
}
