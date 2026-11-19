<?php

namespace App\Http\Controllers;

use App\Models\FirmDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Firm › Firm documents: the firm's certificates and registrations (incorporation, PAN, GST, PF, ESIC,
 * PT, shop & establishment, Udyam, cancelled cheque…). Files are kept private and opened through the app.
 */
class FirmDocumentController extends Controller
{
    public function index(): View
    {
        return view('companies.firm-documents', [
            'documents' => FirmDocument::with('uploader:id,name')->orderBy('title')->get(),
            'titles' => collect(FirmDocument::TITLES)->merge(FirmDocument::distinct()->pluck('title'))->unique(fn ($t) => mb_strtolower($t))->sort()->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules(true), [], $this->names());
        $document = new FirmDocument(collect($data)->except('file')->all() + ['uploaded_by' => $request->user()->id]);
        $this->keep($document, $request->file('file'));
        $document->save();

        return redirect()->route('firm.documents')->with('status', __(':title added.', ['title' => $document->title]));
    }

    public function update(Request $request, FirmDocument $document): RedirectResponse
    {
        $data = $request->validate($this->rules(false), [], $this->names());
        $document->fill(collect($data)->except('file')->all());
        if ($request->hasFile('file')) {
            $old = $document->path;
            $this->keep($document, $request->file('file'));
            $document->uploaded_by = $request->user()->id;
            Storage::disk(config('filesystems.employee_files'))->delete($old);
        }
        $document->save();

        return redirect()->route('firm.documents')->with('status', __(':title saved.', ['title' => $document->title]));
    }

    /** Opens the file in the browser (PDFs and images), or downloads it with ?download=1. */
    public function file(Request $request, FirmDocument $document): StreamedResponse
    {
        $disk = Storage::disk(config('filesystems.employee_files'));
        abort_unless($disk->exists($document->path), 404, __('The file of :title is missing.', ['title' => $document->title]));
        $name = Str::slug($document->title).'.'.pathinfo($document->original_name, PATHINFO_EXTENSION);

        return $request->boolean('download')
            ? $disk->download($document->path, $name)
            : $disk->response($document->path, $name, ['Content-Type' => $document->mime_type ?: 'application/octet-stream'], 'inline');
    }

    public function destroy(FirmDocument $document): RedirectResponse
    {
        $document->delete();

        return redirect()->route('firm.documents')->with('status', __(':title deleted. It can be restored for 30 days from Settings › Recently deleted.', ['title' => $document->title]));
    }

    private function rules(bool $new): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'document_no' => ['nullable', 'string', 'max:100'],
            'valid_until' => ['nullable', 'date'],
            'file' => [$new ? 'required' : 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ];
    }

    private function names(): array
    {
        return ['document_no' => 'number', 'valid_until' => 'valid until date'];
    }

    private function keep(FirmDocument $document, UploadedFile $file): void
    {
        $document->path = $file->storeAs('firm/documents', Str::random(24).'.'.($file->guessExtension() ?: $file->getClientOriginalExtension()), config('filesystems.employee_files'));
        $document->original_name = Str::limit($file->getClientOriginalName(), 250, '');
        $document->mime_type = $file->getMimeType();
        $document->size = $file->getSize();
    }
}
