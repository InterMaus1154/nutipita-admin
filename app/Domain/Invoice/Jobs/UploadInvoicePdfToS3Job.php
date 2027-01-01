<?php

namespace App\Domain\Invoice\Jobs;

use App\Domain\Invoice\Contracts\InvoiceRepository;
use App\Domain\Invoice\Exceptions\InvoiceNotFoundException;
use App\Domain\Pdf\Events\FileFailed;
use App\Domain\Pdf\Events\FileSaved;
use App\Domain\Pdf\Exceptions\CannotGeneratePdfException;
use App\Domain\Pdf\Services\InvoicePdfService;
use App\Helpers\DispatcherInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Psr\Log\LoggerInterface;

class UploadInvoicePdfToS3Job implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $uniqueFor = 120;

    /**
     * Create a new job instance.
     */
    public function __construct(private int $invoiceId)
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(InvoiceRepository $invoices, LoggerInterface $logger, InvoicePdfService $pdfService, DispatcherInterface $dispatcher): void
    {
        $invoice = $invoices->findById($this->invoiceId);
        if(is_null($invoice)) {
            $this->fail(new InvoiceNotFoundException($this->invoiceId));
            return;
        }

        $generatedPdf = $pdfService->forId($invoice->getId());

        try {
            $savedPath = $generatedPdf->saveToDisk($invoice->getInvoicePath(), disk: 's3', metadata: ['entity' => 'invoice', 'id' => $invoice->getId()]);
            $dispatcher->dispatch(new FileSaved($savedPath, disk: 's3'));
        }catch (\Throwable $e) {
            $message = sprintf('PDF saving failed for invoice %s for s3 disk', $this->invoiceId);
            $failure = new CannotGeneratePdfException($message, previous: $e);
            $this->fail($failure);
        }
    }

    public function failed(\Throwable $exception): void
    {
        $dispatcher = app(DispatcherInterface::class);
        $message = sprintf('PDF saving failed for invoice %s for s3 disk', $this->invoiceId);
        if(!$exception instanceof CannotGeneratePdfException) {
            $failure = new CannotGeneratePdfException($message, previous: $exception);
        }

        $dispatcher->dispatch(new FileFailed($failure ?? $exception));
    }

    public function uniqueId(): string
    {
        return (string) $this->invoiceId;
    }
}
