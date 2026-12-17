<?php // app/Enums/TranslationOrigin.php
namespace App\Enums;

enum TranslationOrigin: string
{
    case Dataset = 'dataset';
    case Machine = 'machine';
    case Manual = 'manual';
}
