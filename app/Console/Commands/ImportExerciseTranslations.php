<?php // app/Console/Commands/ImportExerciseTranslations.php
namespace App\Console\Commands;

use App\Services\ExerciseDataset\DatasetFile;
use App\Services\ExerciseDataset\DatasetImportException;
use App\Services\ExerciseDataset\ExerciseTranslationImporter;
use Illuminate\Console\Command;

class ImportExerciseTranslations extends Command
{
    protected $signature = 'exercises:import-translations
        {file : Path to the Persian translations JSON file}
        {--source=repdb-free : Dataset source the external ids belong to}
        {--dry-run : Report what would change, without saving}
        {--overwrite-manual : Also replace translations that were written manually}';

    protected $description = 'Import Persian exercise names/tips and muscle/equipment names';

    public function handle(ExerciseTranslationImporter $importer): int
    {
        try {
            $file = DatasetFile::fromPath((string) $this->argument('file'));
            $report = $importer->import(
                $file->data,
                (string) $this->option('source'),
                (bool) $this->option('dry-run'),
                (bool) $this->option('overwrite-manual'),
            );
        } catch (DatasetImportException $e) {
            $this->error($e->getMessage());

            foreach (array_slice($e->errors, 0, 50) as $error) {
                $this->line(" - {$error}");
            }

            return self::FAILURE;
        }

        $this->info($this->option('dry-run') ? 'DRY RUN — nothing was saved.' : 'Translations imported.');
        $this->table(['Result', 'Count'], $report->summaryRows());

        foreach (['exercises' => $report->unknownExercises, 'muscles' => $report->unknownMuscles, 'equipment' => $report->unknownEquipment] as $kind => $slugs) {
            if ($slugs !== []) {
                $this->warn("Unknown {$kind}: ".implode(', ', array_slice($slugs, 0, 30)).(count($slugs) > 30 ? ' ...' : ''));
            }
        }

        return self::SUCCESS;
    }
}
