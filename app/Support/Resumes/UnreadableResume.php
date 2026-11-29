<?php

namespace App\Support\Resumes;

use RuntimeException;

/** A resume file whose text cannot be read (locked, damaged, or a scan). The message says why, for the user. */
class UnreadableResume extends RuntimeException
{
}
