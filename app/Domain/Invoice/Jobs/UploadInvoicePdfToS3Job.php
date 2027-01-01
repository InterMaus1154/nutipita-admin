<?php

namespace App\Domain\Invoice\Jobs;

use App\Domain\Invoice\Contracts\InvoiceRepository;
use App\Domain\Invoice\Exceptions\InvoiceNotFoundException;
use App\Domain\Pdf\Events\FileFailed;
use App\Domain\Pdf\Events\FileSaved;
use App\Domain\Pdf\Exceptions\CannotGeneratePdfException;
use App\Domain\Pdf\Services\InvoicePdfService;
use App\Helpers\DispatcherInterface;
use App\Helpers\UniqueJob;
use Psr\Log\LoggerInterface;

class UploadInvoicePdfToS3Job extends UniqueJob
{
    public int $uniqueFor = 120;

    public int $tries = 3;

    public int $backoff = 15;

    public function __construct(private readonly int $invoiceId)
    {
    }

    public function handle(InvoiceRepository $invoices, InvoicePdfService $pdfService, DispatcherInterface $dispatcher): void
    {
        $invoice = $invoices->findById($this->invoiceId);
        if (is_null($invoice)) {
            $this->fail(new InvoiceNotFoundException($this->invoiceId));
            return;
        }

        $generatedPdf = $pdfService->forId($invoice->getId());

        $savedPath = $generatedPdf->saveToDisk($invoice->getInvoicePath(), disk: 's3', metadata: ['entity' => 'invoice', 'id' => $invoice->getId()]);

        $dispatcher->dispatch(new FileSaved($savedPath, disk: 's3'));
    }

    public function failed(\Throwable $exception): void
    {
        if (!$exception instanceof CannotGeneratePdfException) {
            $message = sprintf('PDF saving failed for invoice %s for s3 disk', $this->invoiceId);
            $failure = new CannotGeneratePdfException($message, previous: $exception);
        }

        $dispatcher = app(DispatcherInterface::class);
        $dispatcher->dispatch(new FileFailed($failure ?? $exception));
    }

    public function uniqueId(): string
    {
        return (string)$this->invoiceId;
    }
}
