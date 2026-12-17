<?php // app/Services/ExerciseDataset/DatasetImportException.php
namespace App\Services\ExerciseDataset;

use RuntimeException;

class DatasetImportException extends RuntimeException
{
    /** @param list<string> $errors */
    public function __construct(string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }

    /** @param list<string> $errors */
    public static function withErrors(array $errors): self
    {
        return new self('The file is not valid; nothing was imported ('.count($errors).' problem(s)).', $errors);
    }
}
