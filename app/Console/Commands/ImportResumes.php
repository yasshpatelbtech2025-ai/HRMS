<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Resumes\ResumeImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/**
 * Recruitment › Resume from files on the server (a folder of resumes, say), the same way the page adds
 * them: each file is checked, kept and read; one already there is skipped. Added as the given login.
 */
class ImportResumes extends Command
{
    protected $signature = 'recruitment:import
                            {paths* : Resume files, or folders of them}
                            {--user= : The id of the login they are added as}';

    protected $description = 'Add resumes (PDF, Word or photos) to Recruitment › Resume from files on the server';

    public function handle(): int
    {
        $user = User::query()->where('is_active', true)->find((int) $this->option('user'));
        if ($user === null || $user->is_demo || ! $user->isAdmin()) {
            $this->error('Give --user: the id of an active admin or director login (not the demo).');

            return self::FAILURE;
        }
        Auth::setUser($user); // the activity log records who added them

        $files = [];
        foreach ($this->argument('paths') as $path) {
            if (is_dir($path)) {
                foreach (glob(rtrim($path, '\\/').DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                    if (is_file($file)) {
                        $files[] = $file;
                    }
                }
            } elseif (is_file($path)) {
                $files[] = $path;
            } else {
                $this->warn("Not found: {$path}");
            }
        }

        $added = 0;
        foreach ($files as $file) {
            $name = basename($file);
            if (filesize($file) > ResumeImport::MAX_KB * 1024) {
                $this->warn("{$name}: larger than 10 MB, skipped.");

                continue;
            }
            try {
                [$resume, $duplicate] = ResumeImport::add($file, $name, $user);
            } catch (InvalidArgumentException $e) {
                $this->warn("{$name}: {$e->getMessage()}");

                continue;
            }
            if ($duplicate) {
                $this->line("{$name}: already added as ".($resume->name ?: $resume->original_name).'.');

                continue;
            }
            $added++;
            $this->info("{$name}: added as ".($resume->name ?: '(no name read)').($resume->read_status === 'read' ? '' : ' — '.$resume->read_note));
        }
        $this->info("{$added} added.");

        return self::SUCCESS;
    }
}
