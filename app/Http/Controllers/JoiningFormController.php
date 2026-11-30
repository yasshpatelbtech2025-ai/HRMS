<?php

namespace App\Http\Controllers;

use App\Actions\SaveEmployee;
use App\Http\Requests\JoiningFormRequest;
use App\Models\Employee;
use App\Models\JoiningDraft;
use App\Models\JoiningForm;
use App\Models\JoiningLink;
use App\Models\User;
use App\Notifications\NewJoinerSubmitted;
use App\Support\PfDeclaration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The public joining form a new employee fills in from the link HR sends
 * them (Employee › New joiners). No sign-in; the link's token is the key.
 * Save (on every page) keeps what they have filled in and attached so far
 * for their browser, so leaving the page or coming back loses nothing.
 */
class JoiningFormController extends Controller
{
    public function create(Request $request, string $token): View
    {
        abort_unless(JoiningLink::isValid($token), 404);

        // Saved part-way earlier: the form opens with it filled in (unless it came back with errors, which shows what was sent).
        $draft = JoiningDraft::fromRequest($request);
        if ($draft && ! $request->session()->hasOldInput()) {
            $request->session()->flashInput($draft->data ?? []);
        }

        return view('joining.form', [
            'token' => $token,
            'public' => true,
            'draftFiles' => $draft?->fileNames() ?? [],
            'draftSavedAt' => $draft?->updated_at,
            'employee' => new Employee(['country' => 'India']),
            'companies' => collect(), 'departments' => collect(), 'subDepartments' => collect(), 'positions' => collect(),
            'shifts' => collect(), 'officers' => collect(),
            // Only fixed suggestions: other employees' places are not shown to the public.
            'cities' => collect(), 'talukas' => collect(), 'districts' => collect(),
            'states' => collect(CompanyController::STATES)->sort(SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'countries' => collect(config('employee.countries')),
        ]);
    }

    /**
     * Save: what is filled in so far (not checked yet, that happens on Submit) and any documents attached,
     * for this browser. Documents are checked like on Submit and replace the ones saved before.
     */
    public function saveDraft(Request $request, string $token): JsonResponse
    {
        abort_unless(JoiningLink::isValid($token), 404);
        $document = ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'];
        $request->validate([
            'photo' => ['nullable', 'image', 'max:2048'],
            'photo_data' => ['nullable', 'string', 'max:2000000'],
        ] + collect(SaveEmployee::FILES)->except('photo')->map(fn () => $document)->all(), [], [
            'photo' => 'profile photo', 'aadhar_attachment' => 'Aadhar attachment', 'pan_attachment' => 'PAN attachment',
            'bank_passbook' => 'bank passbook', 'nominee_document' => 'nominee document', 'uan_document' => 'UAN document',
        ]);

        $data = $request->except(['_token', '_method', 'photo_data', ...array_keys(SaveEmployee::FILES)]);
        abort_if(strlen((string) json_encode($data)) > 300_000, 413);

        $draft = JoiningDraft::fromRequest($request) ?? JoiningDraft::create(['data' => [], 'files' => []]);
        $disk = Storage::disk(config('filesystems.employee_files'));
        $files = $draft->files ?? [];
        foreach (array_keys(SaveEmployee::FILES) as $field) {
            $photo = $field === 'photo' && $request->filled('photo_data') && SaveEmployee::photoExtension((string) $request->input('photo_data'))
                ? (string) $request->input('photo_data') : null;
            $upload = $photo ?? ($request->hasFile($field) ? $request->file($field) : null);
            if ($upload === null) {
                continue;
            }
            if (isset($files[$field]['path'])) {
                $disk->delete($files[$field]['path']);
            }
            $files[$field] = [
                'path' => SaveEmployee::storeFile($draft->directory(), $field, $upload),
                'name' => is_string($upload) ? __('Photo') : Str::limit($upload->getClientOriginalName(), 80),
            ];
        }
        // Touched even when nothing changed, so a draft in use is not pruned.
        $draft->fill(['data' => $data, 'files' => $files])->touch();

        return response()->json(['saved_at' => now()->format('H:i'), 'files' => $draft->fileNames()])
            ->cookie(JoiningDraft::COOKIE, $draft->uuid, 60 * 24 * JoiningDraft::DAYS);
    }

    /** A document this browser saved on its draft. */
    public function draftFile(Request $request, string $token, string $field): StreamedResponse
    {
        abort_unless(JoiningLink::isValid($token), 404);
        $path = JoiningDraft::fromRequest($request)?->storedFiles()[$field] ?? abort(404);
        $disk = Storage::disk(config('filesystems.employee_files'));
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, basename($path), ['Cache-Control' => 'private, no-store']);
    }

    public function store(JoiningFormRequest $request, string $token): RedirectResponse
    {
        $details = $request->details();
        $draft = JoiningDraft::fromRequest($request);

        $form = JoiningForm::create([
            'first_name' => $details['first_name'], 'last_name' => $details['last_name'],
            'email' => $details['email'], 'phone' => $details['phone'], 'data' => $details,
        ]);

        // What was attached now, and otherwise what was saved earlier.
        $form->update(['files' => collect($request->uploads() + ($draft?->storedFiles() ?? []))
            ->map(fn ($file, string $field) => SaveEmployee::storeFile($form->directory(), $field, $file))
            ->all()]);
        $draft?->deleteWithFiles();

        // Only the logins that can open Employee › New joiners hear of it (not the demo login or site managers).
        Notification::send(User::where('is_active', true)->where('is_demo', false)->where('role', '!=', 'site')->get()
            // The director and the admins always hear of it, whatever access they have.
            ->filter(fn (User $user) => $user->isAdmin() || \App\Support\PageAccess::levelOnTab($user, 'employees.joiners') !== \App\Support\PageAccess::NONE), new NewJoinerSubmitted($form));

        // This browser may print the PF nomination it just sent (and nobody else's).
        $request->session()->put('joining.sent', $form->uuid);

        return redirect()->route('joining.done', $token)->withCookie(Cookie::forget(JoiningDraft::COOKIE));
    }

    public function done(string $token): View
    {
        abort_unless(JoiningLink::isValid($token), 404);

        return view('joining.done', ['token' => $token, 'sent' => (bool) $this->sentForm()]);
    }

    /** EPF Form 11 for the joiner who just sent the form, filled in, to print and sign. */
    public function pfDeclaration(string $token): View
    {
        abort_unless(JoiningLink::isValid($token), 404);
        $form = $this->sentForm() ?? abort(404);

        return view('employees.pf-form-11', PfDeclaration::sheet(PfDeclaration::fromJoining($form), null));
    }

    private function sentForm(): ?JoiningForm
    {
        $uuid = session('joining.sent');

        return $uuid ? JoiningForm::pending()->where('uuid', $uuid)->first() : null;
    }
}
