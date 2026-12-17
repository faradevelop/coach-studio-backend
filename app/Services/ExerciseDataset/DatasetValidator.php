<?php // app/Services/ExerciseDataset/DatasetValidator.php
namespace App\Services\ExerciseDataset;

use App\Enums\BodyPart;
use App\Enums\Difficulty;
use App\Enums\ExerciseCategory;
use App\Enums\ForceType;
use App\Enums\Goal;
use App\Enums\Mechanic;

/** Structural validation of a RepDB file. Returns every problem found. */
final class DatasetValidator
{
    public const SUPPORTED_SCHEMA_VERSIONS = [3];

    /** @return list<string> */
    public function validate(array $data): array
    {
        $errors = [];

        if (! in_array($data['schema_version'] ?? null, self::SUPPORTED_SCHEMA_VERSIONS, true)) {
            $errors[] = 'schema_version '.json_encode($data['schema_version'] ?? null)
                .' is not supported (supported: '.implode(', ', self::SUPPORTED_SCHEMA_VERSIONS).').';
        }

        if (! is_string($data['source'] ?? null) || ! preg_match('/^[A-Za-z0-9_\-]{1,50}$/', $data['source'])) {
            $errors[] = 'source must be a short identifier (letters, digits, "-" or "_").';
        }

        if (($data['locale'] ?? null) !== 'en') {
            $errors[] = 'locale must be "en", found '.json_encode($data['locale'] ?? null).'.';
        }

        if (isset($data['generated_at']) && (! is_string($data['generated_at']) || strtotime($data['generated_at']) === false)) {
            $errors[] = 'generated_at is not a valid date.';
        }

        $muscleSlugs = $this->validateCatalog($errors, $data['muscles'] ?? null, 'muscles', 100, true);
        $equipmentSlugs = $this->validateCatalog($errors, $data['equipment'] ?? null, 'equipment', 150, false);

        if (! is_array($data['exercises'] ?? null)) {
            $errors[] = 'exercises must be a list.';
        } else {
            $this->validateExercises($errors, $data['exercises'], $muscleSlugs, $equipmentSlugs);
        }

        return $errors;
    }

    /** @return list<string> known slugs */
    private function validateCatalog(array &$errors, mixed $items, string $key, int $maxName, bool $needsRegion): array
    {
        if (! is_array($items)) {
            $errors[] = "{$key} must be an object keyed by slug.";

            return [];
        }

        $slugs = [];

        foreach ($items as $slug => $item) {
            $slug = (string) $slug;
            $slugs[] = $slug;

            if (! preg_match('/^[a-z0-9_]{1,100}$/', $slug)) {
                $errors[] = "{$key}: invalid slug \"{$slug}\".";
            }

            if (! is_array($item) || ! is_string($item['name'] ?? null) || trim($item['name']) === '' || mb_strlen($item['name']) > $maxName) {
                $errors[] = "{$key}.{$slug}: name is required (max {$maxName} characters).";
            }

            if ($needsRegion && ! $this->isEnum($item['region'] ?? null, BodyPart::class)) {
                $errors[] = "{$key}.{$slug}: region ".json_encode($item['region'] ?? null).' is not a valid body part.';
            }
        }

        return $slugs;
    }

    private function validateExercises(array &$errors, array $exercises, array $muscleSlugs, array $equipmentSlugs): void
    {
        $seen = [];

        foreach ($exercises as $i => $r) {
            $id = is_array($r) ? ($r['id'] ?? null) : null;
            $label = "exercises[{$i}]".(is_string($id) ? " ({$id})" : '');

            if (! is_array($r)) {
                $errors[] = "{$label}: must be an object.";

                continue;
            }

            if (! is_string($id) || ! preg_match('/^[A-Za-z0-9_\-]{1,150}$/', $id)) {
                $errors[] = "{$label}: id is missing or invalid.";
            } elseif (isset($seen[$id])) {
                $errors[] = "{$label}: duplicate id.";
            } else {
                $seen[$id] = true;
            }

            if (! is_string($r['name'] ?? null) || trim($r['name']) === '' || mb_strlen($r['name']) > 255) {
                $errors[] = "{$label}: name is required (max 255 characters).";
            }

            $enums = [
                'category' => ExerciseCategory::class, 'force_type' => ForceType::class,
                'mechanic' => Mechanic::class, 'difficulty' => Difficulty::class, 'body_part' => BodyPart::class,
            ];

            foreach ($enums as $field => $enum) {
                if (! $this->isEnum($r[$field] ?? null, $enum)) {
                    $errors[] = "{$label}: {$field} ".json_encode($r[$field] ?? null).' is not a valid value.';
                }
            }

            if (! is_bool($r['is_unilateral'] ?? null)) {
                $errors[] = "{$label}: is_unilateral must be a boolean.";
            }

            if (! is_numeric($r['met'] ?? null) || $r['met'] < 0 || $r['met'] >= 1000) {
                $errors[] = "{$label}: met must be a number between 0 and 999.9.";
            }

            if (! is_array($r['goals'] ?? null)) {
                $errors[] = "{$label}: goals must be a list.";
            } else {
                foreach ($r['goals'] as $goal) {
                    if (! $this->isEnum($goal, Goal::class)) {
                        $errors[] = "{$label}: goal ".json_encode($goal).' is not a valid value.';
                    }
                }
            }

            if (isset($r['tips']) && (! is_array($r['tips']) || array_filter($r['tips'], fn ($t) => ! is_string($t)) !== [])) {
                $errors[] = "{$label}: tips must be a list of strings.";
            }

            $equipment = $r['equipment'] ?? null;
            if ($equipment !== null && (! is_string($equipment) || ! in_array($equipment, $equipmentSlugs, true))) {
                $errors[] = "{$label}: unknown equipment ".json_encode($equipment).'.';
            }

            foreach (['primary_muscles', 'secondary_muscles'] as $field) {
                $list = $r[$field] ?? [];

                if (! is_array($list)) {
                    $errors[] = "{$label}: {$field} must be a list.";

                    continue;
                }

                foreach ($list as $slug) {
                    if (! is_string($slug) || ! in_array($slug, $muscleSlugs, true)) {
                        $errors[] = "{$label}: unknown muscle ".json_encode($slug)." in {$field}.";
                    }
                }
            }
        }
    }

    private function isEnum(mixed $value, string $enum): bool
    {
        return is_string($value) && $enum::tryFrom($value) !== null;
    }
}
