<?php // app/Services/ExerciseDataset/DatasetFile.php
namespace App\Services\ExerciseDataset;

use JsonException;

final class DatasetFile
{
    private function __construct(
        public readonly string $sha256,
        public readonly array $data,
    ) {}

    public static function fromPath(string $path): self
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new DatasetImportException("File not found or not readable: {$path}");
        }

        $json = file_get_contents($path);

        if ($json === false) {
            throw new DatasetImportException("Could not read: {$path}");
        }

        return self::fromJson($json);
    }

    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new DatasetImportException('Invalid JSON: '.$e->getMessage());
        }

        if (! is_array($data)) {
            throw new DatasetImportException('The JSON root must be an object.');
        }

        return new self(hash('sha256', $json), $data);
    }
}
