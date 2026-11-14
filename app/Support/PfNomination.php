<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\EmployeeAddress;
use App\Models\EmployeeFamilyMember;
use App\Models\JoiningForm;
use Illuminate\Support\Arr;

/**
 * EPF Form 2 (Revised): nomination and declaration for the Provident Fund (Part A)
 * and the family eligible for pension (Part B). Typed in on the employee or joining
 * form and saved on the employee (pf_nomination); until then the rows are suggested
 * from the nominee and family details.
 */
class PfNomination
{
    /** Rows on the form for Part A (PF nominees) and Part B (family for pension). */
    public const EPF_ROWS = 3;

    public const EPS_ROWS = 4;

    public const EPF_FIELDS = ['name', 'address', 'relationship', 'date_of_birth', 'share', 'guardian'];

    public const EPS_FIELDS = ['name', 'address', 'date_of_birth', 'relationship'];

    /** @return array<string, list<mixed>> validation rules, keyed as the form sends them */
    public static function rules(): array
    {
        $text = ['nullable', 'string', 'max:255'];
        $long = ['nullable', 'string', 'max:500'];
        $short = ['nullable', 'string', 'max:50'];
        $date = ['nullable', 'date', 'before:tomorrow'];

        return [
            'pf_nomination' => ['nullable', 'array:father_or_husband,epf,eps,widow,place'],
            'pf_nomination.father_or_husband' => $text,
            'pf_nomination.place' => ['nullable', 'string', 'max:100'],
            'pf_nomination.epf' => ['nullable', 'array', 'max:'.self::EPF_ROWS],
            'pf_nomination.epf.*' => ['array:'.implode(',', self::EPF_FIELDS)],
            'pf_nomination.epf.*.name' => $text,
            'pf_nomination.epf.*.address' => $long,
            'pf_nomination.epf.*.relationship' => $short,
            'pf_nomination.epf.*.date_of_birth' => $date,
            'pf_nomination.epf.*.share' => ['nullable', 'string', 'max:20'],
            'pf_nomination.epf.*.guardian' => $text,
            'pf_nomination.eps' => ['nullable', 'array', 'max:'.self::EPS_ROWS],
            'pf_nomination.eps.*' => ['array:'.implode(',', self::EPS_FIELDS)],
            'pf_nomination.eps.*.name' => $text,
            'pf_nomination.eps.*.address' => $long,
            'pf_nomination.eps.*.date_of_birth' => $date,
            'pf_nomination.eps.*.relationship' => $short,
            'pf_nomination.widow' => ['nullable', 'array:'.implode(',', self::EPS_FIELDS)],
            'pf_nomination.widow.name' => $text,
            'pf_nomination.widow.address' => $long,
            'pf_nomination.widow.date_of_birth' => $date,
            'pf_nomination.widow.relationship' => $short,
        ];
    }

    /** What is saved: blank rows dropped, null when nothing was typed. */
    public static function clean(?array $form): ?array
    {
        if (! $form) {
            return null;
        }
        $filled = fn ($row) => collect((array) $row)->filter(fn ($v) => filled($v))->isNotEmpty();
        $data = [
            'father_or_husband' => $form['father_or_husband'] ?? null,
            'place' => $form['place'] ?? null,
            'epf' => collect($form['epf'] ?? [])->filter($filled)->map(fn ($row) => Arr::only((array) $row, self::EPF_FIELDS))->values()->all(),
            'eps' => collect($form['eps'] ?? [])->filter($filled)->map(fn ($row) => Arr::only((array) $row, self::EPS_FIELDS))->values()->all(),
            'widow' => $filled($form['widow'] ?? []) ? Arr::only((array) $form['widow'], self::EPS_FIELDS) : null,
        ];

        return $filled(Arr::only($data, ['father_or_husband', 'place', 'widow'])) || $data['epf'] || $data['eps'] ? $data : null;
    }

    /**
     * The form as shown: what was saved, or suggested from the employee's nominee and
     * family details, padded to the form's rows.
     */
    public static function form(Employee $e): array
    {
        $family = $e->relationLoaded('familyMembers') ? $e->familyMembers->keyBy('relation') : collect();
        $nominee = $e->relationLoaded('addresses') ? ($e->address('nominee_permanent') ?? $e->address('nominee_current')) : null;
        $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('Y-m-d') : '';

        $data = $e->pf_nomination ?: [
            'father_or_husband' => self::relative($e),
            'place' => '',
            'epf' => filled($e->nominee_name) ? [[
                'name' => $e->nominee_name, 'address' => self::line($nominee), 'relationship' => $e->nominee_relationship,
                'date_of_birth' => $date($family->first(fn ($m) => strcasecmp((string) $m->full_name, (string) $e->nominee_name) === 0)?->date_of_birth),
                'share' => '100%', 'guardian' => '',
            ]] : [],
            // Pension: the spouse and children.
            'eps' => collect(['spouse' => 'Spouse', 'child' => 'Child'])->filter(fn ($label, $relation) => filled($family[$relation]->full_name ?? null))
                ->map(fn ($label, $relation) => ['name' => $family[$relation]->full_name, 'address' => '', 'date_of_birth' => $date($family[$relation]->date_of_birth), 'relationship' => $label])
                ->values()->all(),
            'widow' => null,
        ];

        $blank = fn (array $fields) => array_fill_keys($fields, '');
        $pad = fn (array $rows, array $fields, int $count) => array_pad(
            array_map(fn ($row) => array_merge($blank($fields), (array) $row), array_values($rows)),
            max($count, count($rows)), $blank($fields));

        return [
            'father_or_husband' => $data['father_or_husband'] ?? '',
            'place' => $data['place'] ?? '',
            'epf' => $pad($data['epf'] ?? [], self::EPF_FIELDS, self::EPF_ROWS),
            'eps' => $pad($data['eps'] ?? [], self::EPS_FIELDS, self::EPS_ROWS),
            'widow' => array_merge($blank(self::EPS_FIELDS), (array) ($data['widow'] ?? [])),
        ];
    }

    /** A married woman gives her husband's name, everyone else their father's. */
    public static function relative(Employee $e): string
    {
        $family = $e->relationLoaded('familyMembers') ? $e->familyMembers->keyBy('relation') : collect();
        $married = strtolower((string) $e->marital_status) === 'married';

        return (string) ($e->gender?->value === 'female' && $married && isset($family['spouse'])
            ? $family['spouse']->full_name
            : ($family['father']->full_name ?? ''));
    }

    public static function line(?EmployeeAddress $a): string
    {
        return $a ? collect([$a->address_line_1, $a->address_line_2, $a->village, $a->city, $a->taluka, $a->district, $a->state])->filter()->unique()->implode(', ') : '';
    }

    /** An unsaved employee made from what a joiner sent, to print their form. */
    public static function fromJoining(JoiningForm $form): Employee
    {
        $data = $form->data;
        $e = new Employee(Arr::only($data, ['first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'marital_status', 'uan_code', 'nominee_name', 'nominee_relationship']));
        $e->pf_nomination = $data['pf_nomination'] ?? null;

        $addresses = collect($data['addresses'] ?? [])->map(fn ($fields, $type) => new EmployeeAddress(
            ['type' => $type] + Arr::only((array) $fields, ['address_line_1', 'address_line_2', 'city', 'village', 'taluka', 'district', 'state', 'country'])));
        if (! empty($data['permanent_address_is_present']) && $addresses->has('present')) {
            $addresses['permanent'] = new EmployeeAddress(['type' => 'permanent'] + $addresses['present']->getAttributes());
        }
        $e->setRelation('addresses', $addresses->values());
        $e->setRelation('familyMembers', collect($data['family'] ?? [])->map(fn ($fields, $relation) => new EmployeeFamilyMember(
            ['relation' => $relation] + Arr::only((array) $fields, ['full_name', 'date_of_birth'])))->values());

        return $e;
    }
}
