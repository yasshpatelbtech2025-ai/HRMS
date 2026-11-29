<?php

namespace App\Support\Resumes;

use App\Models\Resume;
use App\Models\User;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;
use ZipArchive;

/**
 * Adding a resume: the file is checked to be what its name says (by its first bytes, not by its name alone),
 * kept on the private disk, and read into the resume's details. The same file twice is added once.
 */
final class ResumeImport
{
    /** Largest file, in kilobytes. */
    public const MAX_KB = 10240;

    /** Files a resume can be, as the file picker offers them. */
    public const ACCEPT = '.pdf,.doc,.docx,.jpg,.jpeg,.png';

    private const EXTENSIONS = ['pdf' => ['pdf'], 'docx' => ['docx'], 'doc' => ['doc'], 'jpg' => ['jpg', 'jpeg'], 'png' => ['png']];

    /** What the file really is: pdf, docx, doc, jpg or png, when its contents and its extension agree; else null. */
    public static function kind(string $path, string $name): ?string
    {
        $head = (string) @file_get_contents($path, false, null, 0, 1024);
        $kind = match (true) {
            str_contains($head, '%PDF-') => 'pdf',
            str_starts_with($head, "PK\x03\x04") => 'docx',
            str_starts_with($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") => 'doc',
            str_starts_with($head, "\xFF\xD8\xFF") => 'jpg',
            str_starts_with($head, "\x89PNG\r\n\x1A\n") => 'png',
            default => null,
        };
        if ($kind === null || ! in_array(mb_strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS[$kind], true)) {
            return null;
        }
        if ($kind === 'docx') {
            // A zip named .docx must be a Word document (not a spreadsheet or anything else zipped).
            $zip = new ZipArchive;
            $isWord = $zip->open($path, ZipArchive::RDONLY) === true && $zip->locateName('word/document.xml') !== false;
            if ($isWord) {
                $zip->close();
            }

            return $isWord ? 'docx' : null;
        }

        return $kind;
    }

    /**
     * Keeps the file and reads it. When the very same file is already there, nothing is added and that
     * resume comes back with true.
     *
     * @return array{0: Resume, 1: bool}
     */
    public static function add(string $path, string $originalName, ?User $user): array
    {
        $kind = self::kind($path, $originalName) ?? throw new InvalidArgumentException(__('Only PDF, Word (.doc, .docx) and photo (.jpg, .png) files can be added.'));
        $hash = (string) hash_file('sha256', $path);
        $existing = Resume::query()->visibleTo($user)->where('file_hash', $hash)->first();
        if ($existing !== null) {
            return [$existing, true];
        }

        $resume = new Resume;
        $resume->uuid = $resume->newUniqueId();
        $disk = Storage::disk(config('filesystems.employee_files'));
        $stored = $disk->putFileAs('recruitment/resumes', new File($path), "{$resume->uuid}.{$kind}");
        if ($stored === false) {
            throw new InvalidArgumentException(__('The file could not be saved. Try again.'));
        }
        $resume->forceFill([
            'path' => $stored,
            'original_name' => Str::limit(basename(str_replace('\\', '/', $originalName)), 250, ''),
            'file_type' => $kind,
            'mime_type' => Resume::MIME_TYPES[$kind],
            'size' => filesize($path) ?: null,
            'file_hash' => $hash,
            'uploaded_by' => $user?->getKey(),
        ]);
        self::read($resume, $path);

        try {
            $resume->save();
        } catch (Throwable $e) {
            $disk->delete($stored);
            throw $e;
        }

        return [$resume, false];
    }

    /** Reads the file (again) into the resume's details. The notes stay as they are. */
    public static function read(Resume $resume, string $path): void
    {
        $problem = null;
        $lines = [];
        try {
            $lines = match ($resume->file_type) {
                'docx' => DocxText::lines($path),
                'pdf' => PdfText::lines($path),
                'doc' => DocText::lines($path),
                default => [],
            };
            if (! $lines) {
                $problem = in_array($resume->file_type, ['jpg', 'png'], true)
                    ? __('A photo of a resume has no text to read: fill in the details by hand.')
                    : __('No text was found in the file (it may be a scanned copy): fill in the details by hand.');
            }
        } catch (UnreadableResume $e) {
            $problem = $e->getMessage().' '.__('Fill in the details by hand.');
        } catch (Throwable $e) {
            report($e);
            $problem = __('The file could not be read: fill in the details by hand.');
        }

        $fields = ResumeParser::parse($lines, (string) $resume->original_name);
        $fields['details'] = array_map(fn ($value) => self::mask((string) $value), $fields['details']);
        $text = self::mask(ResumeLines::text($lines));

        $resume->forceFill($fields + [
            'text' => $text === '' ? null : mb_substr($text, 0, 200000),
            'read_status' => $problem !== null ? 'unreadable' : ($fields['name'] === null || ($fields['phone'] === null && $fields['email'] === null) ? 'check' : 'read'),
            'read_note' => $problem ?? ($fields['name'] === null || ($fields['phone'] === null && $fields['email'] === null) ? __('Some details were not found: check them against the file.') : null),
        ]);
    }

    /** Reads the stored file again. */
    public static function reread(Resume $resume): void
    {
        $disk = Storage::disk(config('filesystems.employee_files'));
        if (! $disk->exists($resume->path)) {
            throw new InvalidArgumentException(__('The file of this resume is missing.'));
        }
        $local = tempnam(sys_get_temp_dir(), 'resume');
        try {
            file_put_contents($local, $disk->get($resume->path));
            self::read($resume, $local);
        } finally {
            @unlink($local);
        }
        $resume->save();
    }

    /**
     * Aadhaar numbers keep only their last 4 digits, PAN numbers only their digits: the HRMS keeps these
     * in full only for employees, encrypted (the file itself is still there to check).
     */
    public static function mask(string $text): string
    {
        $text = (string) preg_replace_callback('/(?<![\d+])(\d{4})([\s\-]?)(\d{4})\2(\d{4})(?!\d)/u', fn ($m) => str_starts_with($m[0], '91') && preg_match('/^91[\s\-]?[6-9]/', $m[0]) ? $m[0] : 'XXXX XXXX '.$m[4], $text);

        return (string) preg_replace('/\b[A-Z]{5}(\d{4})[A-Z]\b/u', 'XXXXX$1X', $text);
    }
}
