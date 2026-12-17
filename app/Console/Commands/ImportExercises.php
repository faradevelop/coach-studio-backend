<?php // app/Console/Commands/ImportExercises.php
namespace App\Console\Commands;

use App\Services\ExerciseDataset\DatasetFile;
use App\Services\ExerciseDataset\DatasetImportException;
use App\Services\ExerciseDataset\ExerciseDatasetImporter;
use Illuminate\Console\Command;

class ImportExercises extends Command
{
    protected $signature = 'exercises:import
        {file : Path to the RepDB exercises JSON file}
        {--dry-run : Validate and report what would change, without saving}
        {--force : Re-apply a file that was already imported}';

    protected $description = 'Import (or update) muscles, equipment and exercises from a RepDB dataset file';

    public function handle(ExerciseDatasetImporter $importer): int
    {
        try {
            $file = DatasetFile::fromPath((string) $this->argument('file'));
            $report = $importer->import($file, (bool) $this->option('dry-run'), (bool) $this->option('force'));
        } catch (DatasetImportException $e) {
            $this->error($e->getMessage());

            foreach (array_slice($e->errors, 0, 50) as $error) {
                $this->line(" - {$error}");
            }

            if (count($e->errors) > 50) {
                $this->line(' ... and '.(count($e->errors) - 50).' more');
            }

            return self::FAILURE;
        }

        if ($report->alreadyImported) {
            $this->info('This exact file was already imported. Use --force to re-apply it.');

            return self::SUCCESS;
        }

        $this->info($report->dryRun ? 'DRY RUN — nothing was saved.' : 'Import completed.');
        $this->table(['Result', 'Count'], $report->summaryRows());

        foreach ($report->warnings as $warning) {
            $this->warn($warning);
        }

        foreach ([['Exercises to deactivate', $report->deactivatedIds], ['Exercises to reactivate', $report->reactivatedIds]] as [$title, $ids]) {
            if ($ids !== []) {
                $this->line("{$title}: ".implode(', ', array_slice($ids, 0, 30)).(count($ids) > 30 ? ' ...' : ''));
            }
        }

        if ($report->missingMuscles !== [] || $report->missingEquipment !== []) {
            $this->warn('Present in the database but missing from the file (kept): muscles ['
                .implode(', ', $report->missingMuscles).'], equipment ['.implode(', ', $report->missingEquipment).']');
        }

        return self::SUCCESS;
    }
}
