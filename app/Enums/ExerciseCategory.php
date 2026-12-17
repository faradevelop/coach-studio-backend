<?php // app/Enums/ExerciseCategory.php
namespace App\Enums;

enum ExerciseCategory: string
{
    case Cardio = 'cardio';
    case Olympic = 'olympic';
    case Plyometrics = 'plyometrics';
    case Strength = 'strength';
    case Stretching = 'stretching';
    case Strongman = 'strongman';
}
