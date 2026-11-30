<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListsRecords;
use App\Models\Resume;
use App\Support\Resumes\CandidateSheet;
use App\Support\Resumes\ResumeImport;
use App\Support\XlsxTemplate;
use App\Support\Resumes\ResumeParser;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Recruitment › Resume: candidates' resumes, added one by one or many at once, read into their details
 * (App\Support\Resumes), and found again by any of them.
 */
class ResumeController extends Controller
{
    use ListsRecords;

    /** The filters of the list (besides the search box), by request key. */
    public const FILTERS = ['name', 'phone', 'email', 'gender', 'age_from', 'age_to', 'level', 'qualification', 'experience_from', 'experience_to',
        'skills', 'company', 'designation', 'city', 'state', 'language', 'added_from', 'added_to', 'status'];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'string', 'max:100'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'transgender'])],
            'age_from' => ['nullable', 'integer', 'between:14,100'],
            'age_to' => ['nullable', 'integer', 'between:14,100'],
            'level' => ['nullable', Rule::in(array_keys(ResumeParser::LEVELS))],
            'qualification' => ['nullable', 'string', 'max:100'],
            'experience_from' => ['nullable', 'numeric', 'between:0,60'],
            'experience_to' => ['nullable', 'numeric', 'between:0,60'],
            'skills' => ['nullable', 'string', 'max:150'],
            'company' => ['nullable', 'string', 'max:100'],
            'designation' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'language' => ['nullable', 'string', 'max:50'],
            'added_from' => ['nullable', 'date'],
            'added_to' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(array_keys(Resume::STATUSES))],
            'search' => ['nullable', 'string', 'max:200'],
        ]);
        $user = $request->user();
        $all = Resume::query()->visibleTo($user);

        $query = $this->filtered(Resume::query()->visibleTo($user)->with('uploader:id,name'), $filters);
        $this->sort($query, $request, [
            'name' => 'name',
            'age' => fn (Builder $q, string $d) => $q->orderByRaw('date_of_birth is null')->orderBy('date_of_birth', $d === 'asc' ? 'desc' : 'asc'),
            'experience' => fn (Builder $q, string $d) => $q->orderByRaw('experience_years is null')->orderBy('experience_years', $d),
            'added' => 'created_at',
        ], fn (Builder $q) => $q->latest()->orderByDesc('id'));
        $perPage = $this->perPage($request);

        return view('recruitment.index', [
            'resumes' => $query->paginate($perPage)->withQueryString(),
            'perPage' => $perPage,
            'filters' => $filters,
            'states' => (clone $all)->whereNotNull('state')->distinct()->orderBy('state')->pluck('state'),
            'stats' => [
                'total' => (clone $all)->count(),
                'month' => (clone $all)->where('created_at', '>=', now()->startOfMonth())->count(),
                'check' => (clone $all)->whereIn('read_status', ['check', 'unreadable'])->count(),
            ],
        ]);
    }

    /** One file (from the page's uploader, which sends them one at a time) or several (the plain form). */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $file = ['file', 'max:'.ResumeImport::MAX_KB, $this->resumeFile()];
        $request->validate([
            'file' => ['required_without:files', ...$file],
            'files' => ['required_without:file', 'array', 'max:20'],
            'files.*' => $file,
        ], [
            'files.max' => __('Add up to 20 files at a time here, or use the uploader, which takes any number.'),
            'file.max' => __('A resume can be up to 10 MB.'),
            'files.*.max' => __('A resume can be up to 10 MB.'),
        ]);

        $added = [];
        $already = [];
        foreach (array_filter([$request->file('file'), ...Arr::wrap($request->file('files'))]) as $upload) {
            /** @var UploadedFile $upload */
            try {
                [$resume, $duplicate] = ResumeImport::add($upload->getRealPath(), $upload->getClientOriginalName(), $request->user());
            } catch (InvalidArgumentException $e) {
                return $request->expectsJson()
                    ? response()->json(['message' => $e->getMessage()], 422)
                    : back()->withErrors(['files' => $e->getMessage()]);
            }
            if ($duplicate) {
                $already[] = $resume;
            } else {
                $added[] = $resume;
            }
        }

        if ($request->expectsJson()) {
            $resume = $added[0] ?? $already[0];

            return response()->json([
                'status' => $added ? 'added' : 'duplicate',
                'name' => $resume->name ?: $resume->original_name,
                'read' => $resume->read_status,
                'url' => route('recruitment.show', $resume),
                'message' => $added
                    ? ($resume->read_status === 'read' ? __('Added') : ($resume->read_note ?? __('Added: check the details')))
                    : __('Already added as :name', ['name' => $resume->name ?: $resume->original_name]),
            ], $added ? 201 : 200);
        }

        $message = trans_choice('{0} No new resume was added.|{1} 1 resume added.|[2,*] :count resumes added.', count($added), ['count' => count($added)]);
        if ($already) {
            $message .= ' '.trans_choice('{1} 1 was already there.|[2,*] :count were already there.', count($already), ['count' => count($already)]);
        }

        return redirect()->route('recruitment.index')->with('status', $message);
    }

    public function show(Request $request, Resume $resume): View
    {
        return view('recruitment.show', [
            'resume' => $resume->load('uploader:id,name'),
            'same' => $resume->sameCandidate($request->user()),
        ]);
    }

    public function edit(Resume $resume): View
    {
        return view('recruitment.edit', ['resume' => $resume]);
    }

    public function update(Request $request, Resume $resume): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20'],
            'alternate_phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:150'],
            'date_of_birth' => ['nullable', 'date', 'before:today', 'after:1930-01-01'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'transgender'])],
            'marital_status' => ['nullable', Rule::in(array_keys(config('employee.marital_statuses')))],
            'languages' => ['nullable', 'string', 'max:250'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'regex:/^[1-9]\d{5}$/'],
            'applied_for' => ['nullable', 'string', 'max:200'],
            'qualification' => ['nullable', 'string', 'max:150'],
            'qualification_level' => ['nullable', Rule::in(array_keys(ResumeParser::LEVELS))],
            'experience_years' => ['nullable', 'numeric', 'between:0,60'],
            'current_company' => ['nullable', 'string', 'max:150'],
            'designation' => ['nullable', 'string', 'max:100'],
            'current_ctc' => ['nullable', 'numeric', 'between:0,999'],
            'expected_ctc' => ['nullable', 'numeric', 'between:0,999'],
            'notice_period' => ['nullable', 'string', 'max:60'],
            'resume_link' => ['nullable', 'url', 'max:500'],
            'skills' => ['nullable', 'string', 'max:5000'],
            'objective' => ['nullable', 'string', 'max:2000'],
            'hobbies' => ['nullable', 'string', 'max:300'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'education' => ['nullable', 'array', 'max:15'],
            'education.*.course' => ['nullable', 'string', 'max:150'],
            'education.*.institute' => ['nullable', 'string', 'max:200'],
            'education.*.board' => ['nullable', 'string', 'max:200'],
            'education.*.score' => ['nullable', 'string', 'max:60'],
            'education.*.year' => ['nullable', 'string', 'max:20'],
            'experience' => ['nullable', 'array', 'max:15'],
            'experience.*.period' => ['nullable', 'string', 'max:100'],
            'experience.*.company' => ['nullable', 'string', 'max:200'],
            'experience.*.designation' => ['nullable', 'string', 'max:150'],
            'experience.*.details' => ['nullable', 'string', 'max:2000'],
            'details' => ['nullable', 'array', 'max:30'],
            'details.*.label' => ['nullable', 'string', 'max:60'],
            'details.*.value' => ['nullable', 'string', 'max:300'],
        ], [], ['date_of_birth' => 'date of birth', 'pincode' => 'PIN code', 'experience_years' => 'experience']);

        // Only what was sent changes. The edit page sends its rows (education, jobs, other details) with "rows",
        // so taking every row away there empties them.
        $rows = fn (array $rows, array $keys) => array_values(array_filter(array_map(fn ($row) => Arr::only(array_map(fn ($v) => is_string($v) ? trim($v) : $v, (array) $row), $keys), $rows),
            fn ($row) => collect($row)->filter(fn ($v) => filled($v))->isNotEmpty()));
        $sent = fn (string $key) => $request->boolean('rows') || array_key_exists($key, $data);
        if ($sent('education')) {
            $data['education'] = $rows($data['education'] ?? [], ['course', 'institute', 'board', 'score', 'year']);
        }
        if ($sent('experience')) {
            // A job kept here keeps the dates read for it.
            $old = collect($resume->experience ?? [])->keyBy(fn ($job) => (string) ($job['period'] ?? ''));
            $data['experience'] = array_map(fn ($job) => $job + Arr::only((array) $old->get((string) ($job['period'] ?? ''), []), ['from', 'to']),
                $rows($data['experience'] ?? [], ['period', 'company', 'designation', 'details']));
        }
        if ($sent('details')) {
            $data['details'] = collect($rows($data['details'] ?? [], ['label', 'value']))->filter(fn ($d) => filled($d['label'] ?? null) && filled($d['value'] ?? null))
                ->mapWithKeys(fn ($d) => [$d['label'] => $d['value']])->all();
        }
        foreach (['phone', 'alternate_phone'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = $this->digits($data[$key]);
            }
        }
        if (array_key_exists('email', $data)) {
            $data['email'] = $data['email'] === null ? null : mb_strtolower($data['email']);
        }
        // The level follows the qualification when it is not chosen.
        if (array_key_exists('qualification', $data) || array_key_exists('qualification_level', $data)) {
            $data['qualification_level'] = ($data['qualification_level'] ?? null) ?: ResumeParser::levelOf($data['qualification'] ?? $resume->qualification);
        }

        $resume->fill($data);
        if ($resume->isDirty() && $resume->read_status !== 'read' && filled($resume->name) && (filled($resume->phone) || filled($resume->email))) {
            $resume->forceFill(['read_status' => 'read', 'read_note' => null]);
        }
        $resume->save();

        return redirect()->route('recruitment.show', $resume)->with('status', __('Resume of :name saved.', ['name' => $resume->name ?: $resume->original_name]));
    }

    /**
     * Upload candidates: the Candidates Data Upload Excel, one candidate a row, with any resume files it names
     * (App\Support\Resumes\CandidateSheet). Only that template is taken.
     */
    public function candidates(Request $request): RedirectResponse
    {
        $request->validate([
            'sheet' => ['required', 'file', 'max:5120', 'mimes:xlsx'],
            'files' => ['nullable', 'array', 'max:200'],
            'files.*' => ['file', 'max:'.ResumeImport::MAX_KB],
        ], ['sheet.mimes' => __('Upload the Candidates Data Upload template as an Excel (.xlsx) file.')], ['sheet' => 'candidates sheet']);

        $files = collect(Arr::wrap($request->file('files')))->mapWithKeys(fn (UploadedFile $f) => [$f->getClientOriginalName() => $f->getRealPath()])->all();
        try {
            $result = CandidateSheet::import($request->file('sheet')->getRealPath(), 'xlsx', $files, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['sheet' => $e->getMessage()]);
        }

        $message = trans_choice('{0} No new candidate was added.|{1} 1 candidate added.|[2,*] :count candidates added.', count($result['added']), ['count' => count($result['added'])]);
        if ($result['already']) {
            $message .= ' '.trans_choice('{1} 1 was already in Recruitment.|[2,*] :count were already in Recruitment.', count($result['already']), ['count' => count($result['already'])]);
        }
        $redirect = redirect()->route('recruitment.index')->with('status', $message);

        return $result['problems'] ? $redirect->with('error', implode(' ', array_slice($result['problems'], 0, 10))) : $redirect;
    }

    /** The Candidates Data Upload template, as the firm's own sheet. */
    public function candidatesTemplate(): StreamedResponse
    {
        $xlsx = XlsxTemplate::make('candidates-upload.xlsx', [['name' => 'Sheet1', 'rows' => '', 'last' => 'M1']]);

        return response()->streamDownload(fn () => print ($xlsx), 'Candidates Data Upload.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Opens the file in the browser (PDFs and photos), or downloads it (Word files, or with ?download=1). */
    public function file(Request $request, Resume $resume): StreamedResponse
    {
        $disk = Storage::disk(config('filesystems.employee_files'));
        abort_unless($resume->hasFile() && $disk->exists($resume->path), 404, __('The file of this resume is missing.'));
        $headers = ['Content-Type' => Resume::MIME_TYPES[$resume->file_type] ?? 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];

        return $request->boolean('download') || ! $resume->opensInBrowser()
            ? $disk->download($resume->path, $resume->downloadName(), $headers)
            : $disk->response($resume->path, $resume->downloadName(), $headers, 'inline');
    }

    /** Reads the file again (after the reading has been improved, say): the details are replaced, the notes kept. */
    public function reread(Resume $resume): RedirectResponse
    {
        if (! $resume->hasFile()) {
            return back()->with('error', __('This candidate has no resume file to read.'));
        }
        try {
            ResumeImport::reread($resume);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('recruitment.show', $resume)->with('status', __('The file was read again.'));
    }

    public function destroy(Resume $resume): RedirectResponse
    {
        $resume->delete();

        return redirect()->route('recruitment.index')->with('status', __('Resume of :name deleted. It can be restored for 30 days from Settings › Recently deleted.', ['name' => $resume->name ?: $resume->original_name]))
            ->with('undo', \App\Support\RecentlyDeleted::restoreUrl($resume));
    }

    /** Selected resumes: delete (admins; users cannot delete). */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['delete'])],
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['string', 'uuid'],
        ]);
        $count = 0;
        Resume::query()->visibleTo($request->user())->whereIn('uuid', $data['ids'])->get()->each(function (Resume $resume) use (&$count) {
            $resume->delete();
            $count++;
        });

        return redirect()->route('recruitment.index')->with('status', trans_choice('{1} 1 resume deleted.|[2,*] :count resumes deleted.', $count, ['count' => $count])
            .' '.__('They can be restored for 30 days from Settings › Recently deleted.'));
    }

    /**
     * The list's filters on a query.
     *
     * @param  array<string, mixed>  $filters
     */
    private function filtered(Builder $query, array $filters): Builder
    {
        $like = fn (string $value) => '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower(trim($value))).'%';
        $anyOf = fn (Builder $q, array $columns, string $value) => $q->where(function (Builder $w) use ($columns, $value, $like) {
            foreach ($columns as $column) {
                $w->orWhereRaw("lower({$column}) like ?", [$like($value)]);
            }
        });
        // Every word of the search box, somewhere in the resume.
        foreach (array_slice(preg_split('/\s+/u', trim((string) ($filters['search'] ?? ''))) ?: [], 0, 8) as $word) {
            if ($word !== '') {
                $anyOf($query, ['name', 'phone', 'email', 'skills', 'qualification', 'current_company', 'designation', 'city', 'state', 'applied_for', 'languages', 'notes', 'text'], $word);
            }
        }
        if (filled($filters['name'] ?? null)) {
            $anyOf($query, ['name'], $filters['name']);
        }
        if (filled($digits = $this->digits($filters['phone'] ?? null))) {
            $anyOf($query, ['phone', 'alternate_phone'], $digits);
        }
        if (filled($filters['email'] ?? null)) {
            $anyOf($query, ['email'], $filters['email']);
        }
        if (filled($filters['gender'] ?? null)) {
            $query->where('gender', $filters['gender']);
        }
        // Age today, from the date of birth.
        if (filled($filters['age_from'] ?? null)) {
            $query->where('date_of_birth', '<=', today()->subYears((int) $filters['age_from'])->toDateString());
        }
        if (filled($filters['age_to'] ?? null)) {
            $query->where('date_of_birth', '>', today()->subYears((int) $filters['age_to'] + 1)->toDateString());
        }
        if (filled($filters['level'] ?? null)) {
            $query->where('qualification_level', $filters['level']);
        }
        if (filled($filters['qualification'] ?? null)) {
            $anyOf($query, ['qualification', 'education'], $filters['qualification']);
        }
        if (filled($filters['experience_from'] ?? null)) {
            $query->where('experience_years', '>=', (float) $filters['experience_from']);
        }
        if (filled($filters['experience_to'] ?? null)) {
            $query->where('experience_years', '<=', (float) $filters['experience_to']);
        }
        // Several skills, comma-separated: each of them.
        foreach (array_slice(array_filter(array_map('trim', explode(',', (string) ($filters['skills'] ?? '')))), 0, 6) as $skill) {
            $anyOf($query, ['skills', 'experience', 'sections'], $skill);
        }
        if (filled($filters['company'] ?? null)) {
            $anyOf($query, ['current_company', 'experience'], $filters['company']);
        }
        if (filled($filters['designation'] ?? null)) {
            $anyOf($query, ['designation', 'applied_for', 'experience'], $filters['designation']);
        }
        if (filled($filters['city'] ?? null)) {
            $anyOf($query, ['city', 'address'], $filters['city']);
        }
        if (filled($filters['state'] ?? null)) {
            $query->where('state', $filters['state']);
        }
        if (filled($filters['language'] ?? null)) {
            $anyOf($query, ['languages'], $filters['language']);
        }
        if (filled($filters['added_from'] ?? null)) {
            $query->whereDate('created_at', '>=', $filters['added_from']);
        }
        if (filled($filters['added_to'] ?? null)) {
            $query->whereDate('created_at', '<=', $filters['added_to']);
        }
        if (($filters['status'] ?? null) === 'check' || ($filters['status'] ?? null) === 'unreadable') {
            $query->whereIn('read_status', ['check', 'unreadable']);
        } elseif (filled($filters['status'] ?? null)) {
            $query->where('read_status', $filters['status']);
        }

        return $query;
    }

    private function resumeFile(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! $value instanceof UploadedFile || ! $value->isValid() || ResumeImport::kind($value->getRealPath(), $value->getClientOriginalName()) === null) {
                $fail(__('Only PDF, Word (.doc, .docx) and photo (.jpg, .png) files can be added.'));
            }
        };
    }

    private function digits(?string $phone): ?string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $phone);

        return $digits === '' ? null : $digits;
    }
}
