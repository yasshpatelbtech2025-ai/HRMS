<?php

namespace Tests\Feature;

use App\Models\FirmDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Firm › Firm documents: the firm's certificates, uploaded, opened, replaced and deleted.
 */
class FirmDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_documents_are_uploaded_opened_replaced_and_deleted(): void
    {
        $disk = Storage::fake(config('filesystems.employee_files'));
        $this->actingAs(User::factory()->create());

        $this->get(route('firm.documents'))->assertOk()->assertSee('Firm documents')->assertSee('No firm documents yet');
        $this->post(route('firm.documents.store'), [
            'title' => 'GST Certificate', 'document_no' => '24ABCDE1234F1Z5', 'valid_until' => '',
            'file' => UploadedFile::fake()->create('GST_Certificate.pdf', 120, 'application/pdf'),
        ])->assertRedirect(route('firm.documents'))->assertSessionHasNoErrors();

        $document = FirmDocument::sole();
        $this->assertSame(['GST Certificate', '24ABCDE1234F1Z5', 'GST_Certificate.pdf'], [$document->title, $document->document_no, $document->original_name]);
        $disk->assertExists($document->path);
        $this->get(route('firm.documents'))->assertSee('GST Certificate')->assertSee('24ABCDE1234F1Z5')->assertSee('No expiry');
        $this->get(route('firm.documents.file', $document))->assertOk()->assertHeader('Content-Disposition', 'inline; filename=gst-certificate.pdf');
        $this->get(route('firm.documents.file', [$document, 'download' => 1]))->assertOk()->assertDownload('gst-certificate.pdf');

        // A new file replaces the old one; an expired date shows.
        $old = $document->path;
        $this->put(route('firm.documents.update', $document), [
            'title' => 'GST Certificate', 'document_no' => '24ABCDE1234F1Z5', 'valid_until' => '2026-01-31',
            'file' => UploadedFile::fake()->image('gst.png'),
        ])->assertSessionHasNoErrors();
        $disk->assertMissing($old);
        $disk->assertExists($document->fresh()->path);
        $this->get(route('firm.documents'))->assertSee('31 Jan 2026')->assertSee('Expired');

        // Deleted to Recently deleted.
        $this->delete(route('firm.documents.destroy', $document))->assertRedirect(route('firm.documents'));
        $this->assertSoftDeleted($document);
        $this->get(route('firm.documents'))->assertDontSee('24ABCDE1234F1Z5');

        // Only PDFs and pictures.
        $this->post(route('firm.documents.store'), ['title' => 'X', 'file' => UploadedFile::fake()->create('a.exe', 10)])->assertSessionHasErrors('file');
    }

    public function test_users_need_access_to_the_firm_documents(): void
    {
        Storage::fake(config('filesystems.employee_files'));
        $document = FirmDocument::create(['title' => 'PAN Card', 'path' => 'firm/documents/x.pdf', 'original_name' => 'PAN.pdf']);
        $this->actingAs(User::factory()->create(['role' => 'user']));

        $this->get(route('firm.documents'))->assertForbidden();
        $this->get(route('firm.documents.file', $document))->assertForbidden();
    }
}
