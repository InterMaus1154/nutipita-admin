<?php

namespace Tests\Feature\Domain\Invoice\Jobs;

use App\Domain\Invoice\Entities\Invoice;
use App\Domain\Invoice\Exceptions\InvoiceNotFoundException;
use App\Domain\Invoice\Jobs\UploadInvoicePdfToS3Job;
use App\Domain\Pdf\Events\FileFailed;
use App\Domain\Pdf\Events\FileSaved;
use App\Domain\Pdf\Exceptions\CannotGeneratePdfException;
use App\Helpers\DispatcherInterface;
use App\Models\InvoiceProduct;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * The queued upload of an invoice pdf to s3. It runs on a real database queue with a real worker,
 * because the inline sync queue used elsewhere never retries.
 */
class UploadInvoicePdfToS3JobTest extends TestCase
{
    use RefreshDatabase;
    use TestHelpers;

    /** @var FileSaved[] */
    private array $saved = [];

    /** @var FileFailed[] */
    private array $failures = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'database']);
        Storage::fake('s3');

        $dispatcher = $this->app->make(DispatcherInterface::class);
        $dispatcher->listen(FileSaved::class, function (FileSaved $event) {
            $this->saved[] = $event;
        });
        $dispatcher->listen(FileFailed::class, function (FileFailed $event) {
            $this->failures[] = $event;
        });
    }

    private function invoiceWithLine(): Invoice
    {
        $invoice = $this->createInvoice(total: 10.00);
        $product = Product::create(['product_name' => 'Pita', 'product_weight_g' => 120]);
        InvoiceProduct::create([
            'invoice_id' => $invoice->invoice_id,
            'product_id' => $product->product_id,
            'product_qty' => 4,
            'product_unit_price' => 2.50,
        ]);

        return $invoice;
    }

    /**
     * Makes uploads fail for real: the s3 driver refuses an empty bucket before anything is sent
     */
    private function makeS3Fail(): void
    {
        config([
            'filesystems.disks.s3.key' => 'test',
            'filesystems.disks.s3.secret' => 'test',
            'filesystems.disks.s3.region' => 'us-east-1',
            'filesystems.disks.s3.endpoint' => 'http://127.0.0.1:1',
            'filesystems.disks.s3.bucket' => '',
        ]);
        Storage::forgetDisk('s3');
    }

    private function work(): void
    {
        $this->artisan('queue:work', ['--once' => true, '--sleep' => 0]);
    }

    private function queuedJobs(): int
    {
        return DB::table('jobs')->count();
    }

    public function test_it_uploads_the_pdf_to_s3_and_announces_it(): void
    {
        $invoice = $this->invoiceWithLine();
        UploadInvoicePdfToS3Job::dispatch($invoice->invoice_id);

        $this->work();

        $this->assertStringStartsWith('%PDF', Storage::disk('s3')->get($invoice->invoice_path));
        $this->assertCount(1, $this->saved);
        $this->assertSame($invoice->invoice_path, $this->saved[0]->savedPath);
        $this->assertSame([], $this->failures);
        $this->assertSame(0, $this->queuedJobs());
    }

    public function test_a_failing_upload_is_tried_three_times_and_reported_once(): void
    {
        $this->makeS3Fail();
        $invoice = $this->invoiceWithLine();
        UploadInvoicePdfToS3Job::dispatch($invoice->invoice_id);

        foreach ([1, 2] as $attempt) {
            $this->work();

            $this->assertSame(1, $this->queuedJobs(), "the job waits for a retry after attempt $attempt");
            $this->assertSame([], $this->failures, "nothing is reported after attempt $attempt");

            // still inside the backoff, so the worker must not pick it up
            $this->work();
            $this->assertSame($attempt, (int)DB::table('jobs')->value('attempts'));

            $this->travel(16)->seconds();
        }

        $this->work();

        $this->assertSame(0, $this->queuedJobs());
        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->assertSame([], $this->saved);
        $this->assertCount(1, $this->failures);
        $this->assertSame(
            sprintf('Pdf saving failed to disk s3 entity:invoice, id:%s, ', $invoice->invoice_id),
            $this->failures[0]->exception->getMessage()
        );
        $this->assertInstanceOf(FilesystemException::class, $this->failures[0]->exception->getPrevious());
    }

    public function test_a_retry_uploads_the_pdf_once_s3_is_back(): void
    {
        $this->makeS3Fail();
        $invoice = $this->invoiceWithLine();
        UploadInvoicePdfToS3Job::dispatch($invoice->invoice_id);
        $this->work();

        Storage::fake('s3');
        $this->travel(16)->seconds();
        $this->work();

        Storage::disk('s3')->assertExists($invoice->invoice_path);
        $this->assertCount(1, $this->saved);
        $this->assertSame([], $this->failures);
        $this->assertSame(0, $this->queuedJobs());
    }

    public function test_an_invoice_deleted_before_the_job_runs_fails_without_retrying(): void
    {
        $invoice = $this->invoiceWithLine();
        UploadInvoicePdfToS3Job::dispatch($invoice->invoice_id);
        $invoice->delete();

        $this->work();

        $this->assertSame(0, $this->queuedJobs());
        $this->assertSame([], Storage::disk('s3')->allFiles());
        $this->assertCount(1, $this->failures);
        $this->assertInstanceOf(CannotGeneratePdfException::class, $this->failures[0]->exception);
        $this->assertInstanceOf(InvoiceNotFoundException::class, $this->failures[0]->exception->getPrevious());
    }
}
