<?php

namespace App\Support\Resumes;

use App\Models\Resume;
use App\Models\User;
use App\Support\SheetImport;
use InvalidArgumentException;

/**
 * Recruitment › Upload candidates: the firm's "Candidates Data Upload" Excel (resources/templates/candidates-upload.xlsx),
 * one candidate a row. A row's resume file, named in its Resume column and uploaded with the sheet, is kept and read,
 * and the row's own details take the place of what was read; a web address there is kept as the resume's link. A
 * candidate already in Recruitment (the same phone or email) is not added twice.
 */
final class CandidateSheet
{
    /** The template's columns, in its order: field => heading. */
    public const COLUMNS = [
        'name' => 'Candidate Name', 'phone' => 'Contact No.', 'email' => 'Email ID', 'qualification' => 'Qualification',
        'experience_years' => 'Experience (in years)', 'skills' => 'Skill', 'current_company' => 'Current Company',
        'designation' => 'Current Designation', 'current_ctc' => 'Current CTC(in lakhs)', 'expected_ctc' => 'Expected CTC( in lakhs)',
        'notice_period' => 'Notice Period', 'city' => 'Current Location', 'resume' => 'Resume',
    ];

    /**
     * @param  array<string, string>  $files  resume files uploaded with the sheet: their name => their path on disk
     * @return array{added: list<Resume>, already: list<string>, problems: list<string>}
     *
     * @throws InvalidArgumentException when the sheet is not the template
     */
    public static function import(string $path, string $extension, array $files, ?User $user): array
    {
        $sheet = SheetImport::sheets($path, $extension, array_values(self::COLUMNS), firstOnly: true)[0] ?? null;
        $missing = array_diff(array_values(self::COLUMNS), $sheet['found'] ?? []);
        if ($sheet === null || $missing) {
            throw new InvalidArgumentException(__('Use the Candidates Data Upload template (Download the template). This sheet does not have: :columns.', ['columns' => implode(', ', $missing ?: self::COLUMNS)]));
        }

        $byName = [];
        foreach ($files as $name => $file) {
            $byName[mb_strtolower(basename($name))] = [$name, $file];
            $byName[mb_strtolower(pathinfo($name, PATHINFO_FILENAME))] ??= [$name, $file];
        }
        $added = $already = $problems = [];
        foreach ($sheet['rows'] as $number => $cells) {
            $row = [];
            foreach (self::COLUMNS as $field => $heading) {
                $row[$field] = trim((string) ($cells[$heading] ?? ''));
            }
            if ($row['name'] === '' && $row['phone'] === '' && $row['email'] === '') {
                continue; // an empty row
            }
            $values = self::values($row);
            $who = $values['name'] ?? $values['phone'] ?? $values['email'];

            $same = ! isset($values['phone']) && ! isset($values['email']) ? null : Resume::query()->visibleTo($user)->where(fn ($q) => $q
                ->when($values['phone'] ?? null, fn ($q, $phone) => $q->orWhere('phone', $phone))
                ->when($values['email'] ?? null, fn ($q, $email) => $q->orWhereRaw('lower(email) = ?', [mb_strtolower($email)])))->first();
            if ($same !== null) {
                $already[] = __('Row :row, :name: already in Recruitment.', ['row' => $number, 'name' => $who]);

                continue;
            }

            // The resume named on the row, when it was uploaded with the sheet; else a web address is kept as its link.
            $resume = null;
            $link = null;
            if ($row['resume'] !== '') {
                $match = $byName[mb_strtolower(basename(str_replace('\\', '/', $row['resume'])))] ?? $byName[mb_strtolower(pathinfo($row['resume'], PATHINFO_FILENAME))] ?? null;
                if ($match) {
                    try {
                        [$resume] = ResumeImport::add($match[1], $match[0], $user);
                    } catch (InvalidArgumentException $e) {
                        $problems[] = __('Row :row, :name: :reason The details were added without the file.', ['row' => $number, 'name' => $who, 'reason' => $e->getMessage()]);
                    }
                } elseif (preg_match('~^https?://~i', $row['resume'])) {
                    $link = mb_substr($row['resume'], 0, 500);
                } else {
                    $problems[] = __('Row :row, :name: the resume ":file" was not uploaded with the sheet; the details were added without it.', ['row' => $number, 'name' => $who, 'file' => $row['resume']]);
                }
            }
            $resume ??= new Resume;
            $resume->fill(array_filter($values, fn ($v) => $v !== null) + ($link ? ['resume_link' => $link] : []));
            if (! $resume->exists) {
                $resume->forceFill(['read_status' => 'read', 'read_note' => __('From the candidates sheet'), 'uploaded_by' => $user?->getKey()]);
            }
            $resume->save();
            $added[] = $resume;
        }

        return ['added' => $added, 'already' => $already, 'problems' => $problems];
    }

    /** @return array<string, string|float|null> a row's values as the resume keeps them */
    private static function values(array $row): array
    {
        $number = function (string $text): ?float {
            return preg_match('/\d+(?:\.\d+)?/', str_replace(',', '', $text), $m) ? (float) $m[0] : null;
        };
        $phone = preg_replace('/\D/', '', $row['phone']);
        $phone = strlen($phone) > 10 && str_starts_with($phone, '91') ? substr($phone, -10) : $phone;
        $experience = $number($row['experience_years']);

        return [
            'name' => $row['name'] !== '' ? mb_substr($row['name'], 0, 255) : null,
            'phone' => $phone !== '' ? substr($phone, 0, 20) : null,
            'email' => filter_var($row['email'], FILTER_VALIDATE_EMAIL) ? mb_strtolower($row['email']) : null,
            'qualification' => $row['qualification'] !== '' ? mb_substr($row['qualification'], 0, 255) : null,
            'experience_years' => $experience !== null ? min($experience, 60) : null,
            // One skill a line, as the resume's skills are kept.
            'skills' => $row['skills'] !== '' ? implode("\n", array_filter(array_map('trim', preg_split('/[,;\n]+/', $row['skills']) ?: []))) : null,
            'current_company' => $row['current_company'] !== '' ? mb_substr($row['current_company'], 0, 255) : null,
            'designation' => $row['designation'] !== '' ? mb_substr($row['designation'], 0, 255) : null,
            'current_ctc' => $number($row['current_ctc']),
            'expected_ctc' => $number($row['expected_ctc']),
            'notice_period' => $row['notice_period'] !== '' ? mb_substr($row['notice_period'], 0, 60) : null,
            'city' => $row['city'] !== '' ? mb_substr($row['city'], 0, 100) : null,
        ];
    }
}
