<?php // app/Enums/ForceType.php
namespace App\Enums;

enum ForceType: string
{
    case Dynamic = 'dynamic';
    case Pull = 'pull';
    case Push = 'push';
    case Static = 'static';
}
