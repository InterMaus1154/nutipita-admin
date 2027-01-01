<?php

namespace Tests\Feature\Http;

use App\Domain\Invoice\Entities\Invoice;
use App\Domain\Invoice\Exceptions\InvoiceNotFoundException;
use App\Domain\Invoice\Exceptions\NoInvoicePdfFoundException;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * The routes that view and download a stored invoice pdf. S3 is read first, the invoices disk is the fallback.
 * The two disks get different contents so a test can tell which one was served.
 */
class InvoiceFileRoutesTest extends TestCase
{
    use RefreshDatabase;
    use TestHelpers;

    private const S3_PDF = '%PDF from s3';

    private const LOCAL_PDF = '%PDF from the invoices disk';

    protected function setUp(): void
    {
        parent::setUp();

        // the session and cookie middleware need a key, and the testing environment has none
        config(['app.key' => 'base64:' . base64_encode(str_repeat('a', 32))]);

        Storage::fake('invoices');
        Storage::fake('s3');

        $this->actingAs(User::factory()->create());
    }

    public static function routes(): array
    {
        return [
            'view' => ['invoices.view-inline', 'invoice', 'inline'],
            'download' => ['invoices.download', 'invoiceId', 'attachment'],
        ];
    }

    private function open(string $route, string $parameter, int $invoiceId): TestResponse
    {
        return $this->get(route($route, [$parameter => $invoiceId]));
    }

    private function assertServes(TestResponse $response, string $content, string $disposition, Invoice $invoice): void
    {
        $response->assertOk();
        $this->assertSame($content, $response->streamedContent());
        $this->assertSame(
            sprintf('%s; filename=INV-%s.pdf', $disposition, $invoice->invoice_number),
            $response->headers->get('Content-Disposition')
        );
    }

    /**
     * Swaps the s3 disk for one that cannot be reached
     */
    private function takeS3Down(): void
    {
        $broken = Mockery::mock(Filesystem::class);
        $broken->shouldReceive('exists')->once()->andThrow(new \RuntimeException('s3 is down'));
        Storage::set('s3', $broken);
    }

    #[DataProvider('routes')]
    public function test_it_serves_the_s3_file_when_both_disks_have_it(string $route, string $parameter, string $disposition): void
    {
        $invoice = $this->createInvoice();
        Storage::disk('s3')->put($invoice->invoice_path, self::S3_PDF);
        Storage::disk('invoices')->put($invoice->invoice_path, self::LOCAL_PDF);

        $response = $this->open($route, $parameter, $invoice->invoice_id);

        $this->assertServes($response, self::S3_PDF, $disposition, $invoice);
    }

    #[DataProvider('routes')]
    public function test_it_falls_back_to_the_invoices_disk_when_s3_does_not_have_the_file(string $route, string $parameter, string $disposition): void
    {
        $invoice = $this->createInvoice();
        Storage::disk('invoices')->put($invoice->invoice_path, self::LOCAL_PDF);

        $response = $this->open($route, $parameter, $invoice->invoice_id);

        $this->assertServes($response, self::LOCAL_PDF, $disposition, $invoice);
    }

    #[DataProvider('routes')]
    public function test_it_falls_back_and_reports_the_error_when_s3_is_down(string $route, string $parameter, string $disposition): void
    {
        Exceptions::fake();
        $invoice = $this->createInvoice();
        Storage::disk('invoices')->put($invoice->invoice_path, self::LOCAL_PDF);
        $this->takeS3Down();

        $response = $this->open($route, $parameter, $invoice->invoice_id);

        $this->assertServes($response, self::LOCAL_PDF, $disposition, $invoice);
        Exceptions::assertReported(fn(\RuntimeException $e) => $e->getMessage() === 's3 is down');
    }

    #[DataProvider('routes')]
    public function test_it_is_a_404_when_neither_disk_has_the_file(string $route, string $parameter): void
    {
        Exceptions::fake();
        $invoice = $this->createInvoice();

        $response = $this->open($route, $parameter, $invoice->invoice_id);

        $response->assertNotFound();
        Exceptions::assertReported(NoInvoicePdfFoundException::class);
    }

    #[DataProvider('routes')]
    public function test_an_unknown_invoice_goes_to_the_404_page(string $route, string $parameter): void
    {
        $response = $this->open($route, $parameter, 999999);

        $response->assertRedirect(route('errors.404'));
    }

    public function test_downloading_an_unknown_invoice_is_reported(): void
    {
        Exceptions::fake();

        $this->open('invoices.download', 'invoiceId', 999999);

        Exceptions::assertReported(InvoiceNotFoundException::class);
    }

    #[DataProvider('routes')]
    public function test_a_guest_is_sent_to_the_login_page(string $route, string $parameter): void
    {
        $invoice = $this->createInvoice();
        Storage::disk('s3')->put($invoice->invoice_path, self::S3_PDF);
        auth()->logout();

        $response = $this->open($route, $parameter, $invoice->invoice_id);

        $response->assertRedirect(route('auth.view.login'));
    }
}
