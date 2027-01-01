<?php

namespace App\Domain\Invoice\Services;

use App\Domain\Invoice\Contracts\InvoiceRepository;
use App\Domain\Invoice\Entities\Invoice;
use App\Domain\Invoice\Exceptions\InvoiceNotFoundException;
use App\Domain\Invoice\Exceptions\NoInvoicePdfFoundException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;

class InvoiceFileRetriever
{
    public function __construct(
        private FilesystemFactory $filesystem,
        private InvoiceRepository $invoices,
    )
    {
    }

    public function getFilesystem(Invoice|int $invoice): FilesystemAdapter
    {
        if(is_int($invoice)) {
            $id = $invoice;
            $invoice = $this->invoices->findById($invoice);
            if(is_null($invoice)) {
                throw new InvoiceNotFoundException($id);
            }
        }

        /** @var FilesystemAdapter|null $filesystem */
        $filesystem = null;
        try {
            if($this->filesystem->disk('s3')->exists($invoice->getInvoicePath())) {
                $filesystem = $this->filesystem->disk('s3');
            }
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            if(is_null($filesystem) && $this->filesystem->disk('invoices')->exists($invoice->getInvoicePath())) {
                $filesystem = $this->filesystem->disk('invoices');
            }
        } catch (\Throwable $e) {
            report($e);
        }

        if(is_null($filesystem)) {
            throw new NoInvoicePdfFoundException($invoice->getId());
        }

        return $filesystem;
    }
}
