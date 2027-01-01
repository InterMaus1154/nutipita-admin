<?php

namespace App\Http\Controllers;

use App\Domain\Invoice\Contracts\InvoiceRepository;
use App\Domain\Invoice\Entities\Invoice;
use App\Domain\Invoice\Exceptions\InvoiceNotFoundException;
use App\Domain\Invoice\Services\InvoiceFileRetriever;
use App\Domain\Pdf\Exceptions\CannotGeneratePdfException;
use App\Domain\Pdf\Exceptions\NoItemsForInvoiceSummaryException;
use App\Domain\Pdf\Services\InvoiceSummaryPdfService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

class InvoiceController extends Controller
{
    public function __construct(
        private InvoiceSummaryPdfService $summaryPdf,
        private InvoiceFileRetriever $invoiceFileRetriever,
        private InvoiceRepository $invoices,
    )
    {
    }

    public function index()
    {
        return view('invoices.index');
    }

    /*
     * Create invoice from orders form
     */
    public function create()
    {
        return view('invoices.create');
    }

    /*
     * Create a manual invoice
     */
    public function createManual()
    {
        return view('invoices.create');
    }

    /*
     * Download a PDF from an invoice
     */
    public function download(Invoice|int $invoiceId)
    {
        if(is_int($invoiceId)) {
            $invoice = $this->invoices->findById($invoiceId);
            if(is_null($invoice)) {
                throw new InvoiceNotFoundException($invoiceId);
            }
        } else {
            $invoice = $invoiceId;
        }

        $filesystem = $this->invoiceFileRetriever->getFilesystem($invoice);

        $filename = 'INV-' . $invoice->getInvoiceNumber() . '.pdf';

        return $filesystem->download($invoice->getInvoicePath(), 'INV-' . $invoice->getInvoiceNumber() . '.pdf', [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => "attachment; filename=$filename"
        ]);
    }

    /*
     * View a PDF in browser
     */
    public function viewInline(Invoice $invoice)
    {
        $filesystem = $this->invoiceFileRetriever->getFilesystem($invoice);

        $filename = 'INV-' . $invoice->getInvoiceNumber() . '.pdf';
        return $filesystem->response($invoice->getInvoicePath(), name: $filename, headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=$filename",
            'Cache-Control' => 'no-cache, must-revalidate, max-age=0, post-check=0, pre-check=0'
        ]);
    }

    public function createInvoiceSummary(int $id): Response|RedirectResponse
    {
        try {
            // an unknown invoice throws InvoiceNotFoundException, which is a 404 and handled as such
            return $this->summaryPdf->forId($id)->download();
        } catch (NoItemsForInvoiceSummaryException|CannotGeneratePdfException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
