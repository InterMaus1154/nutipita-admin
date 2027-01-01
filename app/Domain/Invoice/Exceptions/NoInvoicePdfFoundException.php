<?php

namespace App\Domain\Invoice\Exceptions;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class NoInvoicePdfFoundException extends HttpException
{
    public function __construct(int $invoiceId)
    {
        $message = sprintf('No invoice pdf was found for id %s', $invoiceId);
        parent::__construct(Response::HTTP_NOT_FOUND, $message);
    }
}
