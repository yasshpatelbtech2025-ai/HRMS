<?php

namespace App\Http\Controllers;

use App\Enums\Gender;
use App\Http\Controllers\Concerns\ListsRecords;
use App\Models\JoiningForm;
use App\Models\JoiningLink;
use App\Services\Compliance\ComplianceForms;
use App\Support\TableExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Employee › New joiners: the joining form link HR sends to new employees,
 * and the forms they sent back. "Add as employee" opens Add employee with
 * their details filled in, for HR to choose the company and salary.
 */
class NewJoinerController extends Controller
{
    use ListsRecords;

    public function index(Request $request): View
    {
        $perPage = $this->perPage($request);
        $link = JoiningLink::current();

        return view('employees.joiners.index', [
            'link' => $link ? route('joining.create', $link->token) : null,
            'pendingCount' => JoiningForm::visibleTo($request->user())->pending()->count(),
            'addedCount' => JoiningForm::visibleTo($request->user())->whereNotNull('employee_id')->count(),
            'forms' => $this->filtered($request)->with('employee')->paginate($perPage)->withQueryString(),
            'perPage' => $perPage,
        ]);
    }

    /** A new link; the old one stops working. */
    public function renewLink(Request $request): RedirectResponse
    {
        abort_if($request->user()->is_demo, 403);
        $replaced = JoiningLink::current() !== null;
        JoiningLink::renew($request->user()->id);

        return back()->with('status', $replaced
            ? __('New joining form link made. The old link no longer works.')
            : __('Joining form link made. Copy it and send it to new employees.'));
    }

    public function disableLink(Request $request): RedirectResponse
    {
        abort_if($request->user()->is_demo, 403);
        JoiningLink::query()->delete();

        return back()->with('status', __('Joining form link turned off. New employees can no longer open it.'));
    }

    public function destroy(Request $request, JoiningForm $joiner): RedirectResponse
    {
        $this->authorizeForm($request, $joiner);
        $joiner->deleteFiles();
        $joiner->delete();

        return back()->with('status', __('Joining form from :name deleted.', ['name' => $joiner->full_name]));
    }

    /**
     * Stream a file sent with a joining form (photo or a document scan).
     */
    public function file(Request $request, JoiningForm $joiner, string $file): StreamedResponse
    {
        $this->authorizeForm($request, $joiner);
        $path = $joiner->files[$file] ?? abort(404);
        $disk = Storage::disk(config('filesystems.employee_files'));

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, basename($path), ['Cache-Control' => 'private, max-age=3600']);
    }

    /**
     * Every field of every joining form in the list, one row each.
     */
    public function export(Request $request, string $format): StreamedResponse
    {
        $label = fn (string $list, ?string $key) => config("employee.{$list}")[$key ?? ''] ?? $key;
        $address = fn (array $d, string $type) => collect($d['addresses'][$type] ?? [])->filter()->implode(', ');
        // Filled-in rows of a keyed group (qualifications, family) as "Label: a, b; …".
        $group = fn (array $rows, string $list) => collect($rows)->map(fn ($row) => collect($row)->filter()->implode(', '))->filter()
            ->map(fn ($text, $key) => $label($list, $key).': '.$text)->implode('; ');

        // Full ID and bank numbers in a download are for admins only, as on Employees (employees.export-full).
        $full = $request->user()->isAdmin();
        $number = fn (?string $value) => $full ? $value : ($value === null || $value === '' ? $value : ComplianceForms::mask($value));
        $columns = [
            'Sent on' => fn (JoiningForm $f) => $f->created_at->format('Y-m-d H:i'),
            'Status' => fn (JoiningForm $f) => $f->employee ? __('Added (:code)', ['code' => $f->employee->employee_code]) : __('Pending'),
            'First Name' => fn ($f, $d) => $d['first_name'] ?? null,
            'Middle Name' => fn ($f, $d) => $d['middle_name'] ?? null,
            'Last Name' => fn ($f, $d) => $d['last_name'] ?? null,
            'Gender' => fn ($f, $d) => Gender::tryFrom($d['gender'] ?? '')?->label(),
            'Email' => fn ($f, $d) => $d['email'] ?? null,
            'Phone' => fn ($f, $d) => $d['phone'] ?? null,
            'Alternate Phone' => fn ($f, $d) => $d['alternate_phone'] ?? null,
            'Date of Birth' => fn ($f, $d) => $d['date_of_birth'] ?? null,
            'Marital Status' => fn ($f, $d) => $label('marital_statuses', $d['marital_status'] ?? null),
            'Country' => fn ($f, $d) => $d['country'] ?? null,
            'Present Address' => fn ($f, $d) => $address($d, 'present'),
            'Permanent Address' => fn ($f, $d) => $address($d, ($d['permanent_address_is_present'] ?? false) ? 'present' : 'permanent'),
            'Passport No' => fn ($f, $d) => $number($d['passport_no'] ?? null),
            'Driving License No' => fn ($f, $d) => $number($d['driving_license_no'] ?? null),
            'Aadhar No' => fn ($f, $d) => $number($d['aadhar_card_no'] ?? null),
            'PAN No' => fn ($f, $d) => $number($d['pan_card_no'] ?? null),
            'UAN No' => fn ($f, $d) => $d['uan_code'] ?? null,
            'ESIC No' => fn ($f, $d) => $d['ip_number'] ?? null,
            'Nominee Name' => fn ($f, $d) => $d['nominee_name'] ?? null,
            'Nominee Relationship' => fn ($f, $d) => $d['nominee_relationship'] ?? null,
            'Bank Name' => fn ($f, $d) => $d['bank_name'] ?? null,
            'Account Number' => fn ($f, $d) => $number($d['account_number'] ?? null),
            'IFSC Code' => fn ($f, $d) => $d['ifsc_code'] ?? null,
            'Branch Address' => fn ($f, $d) => $d['branch_address'] ?? null,
            'MICR Code' => fn ($f, $d) => $d['micr_code'] ?? null,
            'Blood Group' => fn ($f, $d) => $d['blood_group'] ?? null,
            'Health Condition' => fn ($f, $d) => $d['health_condition'] ?? null,
            'Disability' => fn ($f, $d) => ($d['is_disabled'] ?? false) ? ($d['disability_description'] ?? __('Yes')) : __('No'),
            'Qualifications' => fn ($f, $d) => $group($d['qualifications'] ?? [], 'qualification_levels'),
            'Job Status' => fn ($f, $d) => $label('job_statuses', $d['job_status'] ?? null),
            'Experience' => fn ($f, $d) => collect($d['experiences'] ?? [])->map(fn ($x) => collect($x)->filter()->implode(', '))->filter()->implode('; '),
            'Date of Exit (previous organisation)' => fn ($f, $d) => $d['date_of_exit_prev_org'] ?? null,
            'Family' => fn ($f, $d) => $group($d['family'] ?? [], 'family_relations'),
            'Nominee Permanent Address' => fn ($f, $d) => $address($d, 'nominee_permanent'),
            'Nominee Current Address' => fn ($f, $d) => $address($d, 'nominee_current'),
        ];

        return TableExport::download($format, 'new-joiners', array_keys($columns),
            $this->filtered($request)->with('employee')->get()
                ->map(fn (JoiningForm $f) => array_values(array_map(fn ($column) => $column($f, $f->data), $columns))),
        );
    }

    /** A form the login may not see (JoiningForm::visibleTo) is not found. */
    private function authorizeForm(Request $request, JoiningForm $joiner): void
    {
        abort_unless(JoiningForm::visibleTo($request->user())->whereKey($joiner->getKey())->exists(), 404);
    }

    /**
     * The list with its search and status filter: pending forms first, newest first.
     */
    private function filtered(Request $request): Builder
    {
        return JoiningForm::visibleTo($request->user())
            ->tap(fn (Builder $q) => $this->search($q, $request, ['first_name', 'last_name', 'email', 'phone']))
            ->when($request->query('status') === 'pending', fn (Builder $q) => $q->pending())
            ->when($request->query('status') === 'added', fn (Builder $q) => $q->whereNotNull('employee_id'))
            ->orderByRaw('case when employee_id is null then 0 else 1 end')
            ->latest('id');
    }
}
