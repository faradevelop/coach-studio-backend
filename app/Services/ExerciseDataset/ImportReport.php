<?php // app/Services/ExerciseDataset/ImportReport.php
namespace App\Services\ExerciseDataset;

use App\Models\DatasetVersion;

final class ImportReport
{
    public int $created = 0;
    public int $updated = 0;
    public int $unchanged = 0;
    public int $deactivated = 0;
    public int $reactivated = 0;

    /** @var list<string> */
    public array $createdIds = [];
    public array $updatedIds = [];
    public array $deactivatedIds = [];
    public array $reactivatedIds = [];
    public array $warnings = [];
    public array $missingMuscles = [];
    public array $missingEquipment = [];

    public function __construct(
        public readonly bool $dryRun = false,
        public ?DatasetVersion $version = null,
        public readonly bool $alreadyImported = false,
    ) {}

    public static function alreadyImported(DatasetVersion $version): self
    {
        return new self(false, $version, true);
    }

    public function markCreated(string $id): void { $this->created++; $this->createdIds[] = $id; }
    public function markUpdated(string $id): void { $this->updated++; $this->updatedIds[] = $id; }
    public function markUnchanged(): void { $this->unchanged++; }
    public function markDeactivated(string $id): void { $this->deactivated++; $this->deactivatedIds[] = $id; }
    public function markReactivated(string $id): void { $this->reactivated++; $this->reactivatedIds[] = $id; }

    /** @return array<string,mixed> stored in dataset_imports.details */
    public function details(): array
    {
        return [
            'created' => $this->createdIds,
            'updated' => $this->updatedIds,
            'deactivated' => $this->deactivatedIds,
            'reactivated' => $this->reactivatedIds,
            'warnings' => $this->warnings,
            'muscles_missing_from_dataset' => $this->missingMuscles,
            'equipment_missing_from_dataset' => $this->missingEquipment,
        ];
    }

    /** @return list<array{0:string,1:int}> */
    public function summaryRows(): array
    {
        return [
            ['Created', $this->created],
            ['Updated', $this->updated],
            ['Unchanged', $this->unchanged],
            ['Deactivated (removed from dataset)', $this->deactivated],
            ['Reactivated', $this->reactivated],
        ];
    }
}
