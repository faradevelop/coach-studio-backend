<?php // app/Services/ExerciseDataset/TranslationImportReport.php
namespace App\Services\ExerciseDataset;

final class TranslationImportReport
{
    public int $created = 0;
    public int $updated = 0;
    public int $unchanged = 0;
    public int $skippedManual = 0;
    public int $musclesUpdated = 0;
    public int $musclesUnchanged = 0;
    public int $equipmentUpdated = 0;
    public int $equipmentUnchanged = 0;
    public array $unknownExercises = [];
    public array $unknownMuscles = [];
    public array $unknownEquipment = [];

    /** @return list<array{0:string,1:int}> */
    public function summaryRows(): array
    {
        return [
            ['Exercise translations created', $this->created],
            ['Exercise translations updated', $this->updated],
            ['Exercise translations unchanged', $this->unchanged],
            ['Skipped (manual translation, no --overwrite-manual)', $this->skippedManual],
            ['Muscle names updated', $this->musclesUpdated],
            ['Muscle names unchanged', $this->musclesUnchanged],
            ['Equipment names updated', $this->equipmentUpdated],
            ['Equipment names unchanged', $this->equipmentUnchanged],
            ['Unknown exercises', count($this->unknownExercises)],
            ['Unknown muscles', count($this->unknownMuscles)],
            ['Unknown equipment', count($this->unknownEquipment)],
        ];
    }
}
