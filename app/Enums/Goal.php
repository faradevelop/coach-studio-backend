<?php // app/Enums/Goal.php
namespace App\Enums;

enum Goal: string
{
    case Core = 'core';
    case Endurance = 'endurance';
    case Hypertrophy = 'hypertrophy';
    case Mobility = 'mobility';
    case Power = 'power';
    case Rehabilitation = 'rehabilitation';
    case Strength = 'strength';
}
