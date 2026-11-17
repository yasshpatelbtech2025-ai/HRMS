<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\View\ViewException;
use Throwable;

/**
 * What an unexpected error was and why, in plain words, for the error page (resources/views/errors/500):
 * a title, the reason, where it happened, a reference to find it in the log, and (for admins and
 * the director) the technical message.
 */
class ErrorExplanation
{
    private static ?string $reference = null;

    /** One reference per request, written with the error in the log ("ref") and shown on the page. */
    public static function reference(): string
    {
        return self::$reference ??= strtoupper(Str::random(8));
    }

    /**
     * @return array{title: string, reason: string, where: ?string, technical: string, reference: string}
     */
    public static function for(Throwable $e): array
    {
        // A page's view wraps the error that happened while drawing it.
        while ($e instanceof ViewException && $e->getPrevious()) {
            $e = $e->getPrevious();
        }
        [$title, $reason] = self::explain($e);

        return [
            'title' => $title,
            'reason' => $reason,
            'where' => self::where(),
            'technical' => class_basename($e).': '.Str::limit(trim($e->getMessage()), 600),
            'reference' => self::reference(),
        ];
    }

    /** @return array{0: string, 1: string} */
    private static function explain(Throwable $e): array
    {
        $message = $e->getMessage();

        if ($e instanceof QueryException) {
            $state = (string) ($e->errorInfo[0] ?? $e->getCode());
            // "update or delete on table "payslips" violates … on table "bank_payment_lines"": the last table is the one still referring to it.
            $table = preg_match_all('/on table "([a-z_]+)"/', $message, $m) ? self::thing(end($m[1])) : null;
            $column = preg_match('/Key \(([^)]+)\)=/', $message, $m) || preg_match('/column "([a-z_]+)"/', $message, $m) ? str_replace('_', ' ', $m[1]) : null;

            return match (true) {
                in_array($state, ['23503', '23001'], true) => [__('This record is still in use'),
                    $table ? __('It could not be changed or removed because :thing still refers to it. Remove or change that first.', ['thing' => $table])
                        : __('It could not be changed or removed because other records still refer to it.')],
                $state === '23505' => [__('This is already there'),
                    $column ? __('Another record already has the same :field, and it must be unique.', ['field' => $column]) : __('Another record already has the same details, and they must be unique.')],
                $state === '23502' => [__('A required detail is missing'),
                    $column ? __('The :field was empty, and it is needed.', ['field' => $column]) : __('A detail that is needed was empty.')],
                $state === '22001' => [__('A value is too long'), __('One of the values entered is longer than its field allows. Shorten it and try again.')],
                in_array($state, ['22P02', '22007', '22008', '22003'], true) => [__('A value is in the wrong format'), __('One of the values (a number or a date) could not be read. Check what was entered and try again.')],
                str_starts_with($state, '08') => [__('The database could not be reached'), __('The HRMS could not connect to its database just now. Wait a minute and try again.')],
                $state === '57014' => [__('This took too long'), __('The database stopped the work because it ran too long. Try a smaller selection.')],
                default => [__('A database error'), __('The database refused the change (code :code).', ['code' => $state])],
            };
        }

        if ($e instanceof \Illuminate\Http\Client\ConnectionException) {
            $host = preg_match('#https?://([^/\s]+)#', $message, $m) ? $m[1] : __('an outside service');

            return [__('An outside service could not be reached'), str_contains($message, 'SSL certificate')
                ? __('The server could not check the security certificate of :host, so it did not connect.', ['host' => $host])
                : __('The server could not connect to :host. Check the internet connection and try again.', ['host' => $host])];
        }

        if ($e instanceof \Symfony\Component\Mailer\Exception\TransportExceptionInterface) {
            return [__('The email could not be sent'), __('The mail server did not accept it: :reason Check Firm › Mail setup.', ['reason' => Str::limit(trim(strtok($message, "\n")), 200)])];
        }

        if ($e instanceof \Illuminate\Contracts\Filesystem\FileNotFoundException || $e instanceof \League\Flysystem\UnableToReadFile
            || str_contains($message, 'No such file or directory') || str_contains($message, 'failed to open stream')) {
            return [__('A file is missing'), __('A file this page needs (an upload, a template or a document) could not be found on the server.')];
        }

        if (str_contains($message, 'Maximum execution time')) {
            return [__('This took too long'), __('The server stopped the work after the time allowed. Try a smaller selection, or try again in a moment.')];
        }

        if (str_contains($message, 'Allowed memory size')) {
            return [__('Too much at once'), __('The server ran out of memory doing this. Try a smaller selection (fewer employees or months).')];
        }

        if (str_contains($message, 'is not a writable folder') || str_contains($message, 'Access is denied') || str_contains($message, 'Permission denied')) {
            return [__('The server could not write a file'), __('A folder the HRMS writes to is not writable by it. An admin needs to check the server\'s folder permissions.')];
        }

        return [__('Something went wrong'), __('An unexpected error stopped this. It has been logged with the reference below.')];
    }

    /** "Bank Transfer file lines" from bank_payment_lines. */
    private static function thing(string $table): string
    {
        $names = [
            'bank_payment_lines' => __('a Bank Transfer file (Finance › Bank Transfer)'),
            'payslips' => __('a payslip'), 'salary_sheets' => __('a salary sheet'), 'employees' => __('an employee'),
            'attendance_days' => __('attendance'), 'attendances' => __('attendance punches'), 'leave_applications' => __('a leave'),
            'finance_invoices' => __('an invoice'), 'loans' => __('a loan'), 'salary_advances' => __('a salary advance'),
        ];

        return $names[$table] ?? __('a :thing record', ['thing' => Str::of($table)->replace('_', ' ')->singular()]);
    }

    /** The page or action, from the route name: "Payroll › Generate". */
    private static function where(): ?string
    {
        $name = request()->route()?->getName();

        return $name ? collect(explode('.', $name))->map(fn ($part) => Str::headline($part))->implode(' › ') : null;
    }
}
