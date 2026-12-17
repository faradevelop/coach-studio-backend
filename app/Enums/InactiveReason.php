<?php // app/Enums/InactiveReason.php
namespace App\Enums;

enum InactiveReason: string
{
    case RemovedFromDataset = 'removed_from_dataset';
    case Manual = 'manual';
}
