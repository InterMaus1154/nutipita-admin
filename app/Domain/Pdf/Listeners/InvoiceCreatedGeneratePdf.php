<?php

namespace App\Domain\Pdf\Listeners;

use App\Domain\Invoice\Events\InvoiceCreated;
use App\Domain\Pdf\Events\FileFailed;
use App\Domain\Pdf\Events\FileSaved;
use App\Domain\Pdf\Exceptions\CannotGeneratePdfException;
use App\Domain\Pdf\Services\InvoicePdfService;
use App\Helpers\DispatcherInterface;

class InvoiceCreatedGeneratePdf
{
    public function __construct(
        private InvoicePdfService $pdf,
        private DispatcherInterface $dispatcher,
    )
    {
    }

    public function handle(InvoiceCreated $event): void
    {
        $invoice = $event->invoice;
        try {
            $generatedPdf = $this->pdf->forId($invoice->getId());
        }catch (\Throwable $e) {
            $message = sprintf('Invoice PDF generation failed for id %s during PDF rendering', $invoice->getId());
            $failure = new CannotGeneratePdfException($message, previous: $e);
            $this->dispatcher->dispatch(new FileFailed($failure));
            return;
        }

        $errorMeta = [
            'entity' => 'invoice',
            'entity_id' => $invoice->getId()
        ];

        try {
            $savedPath = $generatedPdf->saveToDisk($invoice->getInvoicePath(), disk: 'invoices', metadata: $errorMeta);
        } catch (\Throwable $e) {
            $message = sprintf('PDF saving failed for invoice %s for local disk', $invoice->getId());
            $failure = $e instanceof CannotGeneratePdfException ? $e : new CannotGeneratePdfException($message, previous: $e);
            $this->dispatcher->dispatch(new FileFailed($failure));
        }

        try {
            $savedPath = $generatedPdf->saveToDisk($invoice->getInvoicePath(), disk: 's3', metadata: $errorMeta);
        } catch (\Throwable $e) {
            $message = sprintf('PDF saving failed for invoice %s for s3 disk', $invoice->getId());
            $failure = $e instanceof CannotGeneratePdfException ? $e : new CannotGeneratePdfException($message, previous: $e);
            $this->dispatcher->dispatch(new FileFailed($failure));
        }

        if(!isset($savedPath)) {
            $message = sprintf('No PDF could be generated for invoice %s ', $invoice->getId());
            $failure = new CannotGeneratePdfException($message);
            $this->dispatcher->dispatch(new FileFailed($failure));
        } else {
            $this->dispatcher->dispatch(new FileSaved($savedPath));
        }
    }
}
