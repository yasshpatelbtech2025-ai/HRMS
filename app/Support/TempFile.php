<?php

namespace App\Support;

/**
 * Temporary files in storage/app/tmp: the web server's Windows account may not write to
 * C:\Windows\TEMP (sys_get_temp_dir()), but always to the app's own storage.
 */
class TempFile
{
    public static function folder(): string
    {
        $folder = storage_path('app/tmp');
        if (! is_dir($folder)) {
            mkdir($folder, 0775, true);
        }

        return $folder;
    }

    /** A new empty file's path, e.g. path('bank', '.xlsx'). */
    public static function path(string $prefix, string $extension = ''): string
    {
        return self::folder().DIRECTORY_SEPARATOR.$prefix.'-'.bin2hex(random_bytes(8)).$extension;
    }
}
