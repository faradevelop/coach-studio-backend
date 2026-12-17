<?php // app/Services/ExerciseDataset/ImportLock.php
namespace App\Services\ExerciseDataset;

use Illuminate\Support\Facades\DB;

/**
 * Prevents two imports from running at once (MySQL/MariaDB named lock).
 * Other drivers: no lock (the unique indexes still prevent duplicates).
 */
final class ImportLock
{
    private const NAME = 'coach_studio_exercise_import';

    private bool $held = false;

    public function acquire(): bool
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return true;
        }

        $row = DB::selectOne('SELECT GET_LOCK(?, 0) AS acquired', [self::NAME]);
        $this->held = (int) ($row->acquired ?? 0) === 1;

        return $this->held;
    }

    public function release(): void
    {
        if ($this->held) {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [self::NAME]);
            $this->held = false;
        }
    }
}
