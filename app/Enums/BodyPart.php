<?php // app/Enums/BodyPart.php
namespace App\Enums;

/** Also the `region` of a muscle. Case order = display order. */
enum BodyPart: string
{
    case Chest = 'chest';
    case Back = 'back';
    case Shoulders = 'shoulders';
    case UpperArms = 'upper_arms';
    case LowerArms = 'lower_arms';
    case Core = 'core';
    case UpperLegs = 'upper_legs';
    case LowerLegs = 'lower_legs';
    case FullBody = 'full_body';

    public function label(): string
    {
        return match ($this) {
            self::Chest => 'Chest',
            self::Back => 'Back',
            self::Shoulders => 'Shoulders',
            self::UpperArms => 'Upper arms',
            self::LowerArms => 'Lower arms',
            self::Core => 'Core',
            self::UpperLegs => 'Upper legs',
            self::LowerLegs => 'Lower legs',
            self::FullBody => 'Full body',
        };
    }

    public function labelFa(): string
    {
        return match ($this) {
            self::Chest => 'سینه',
            self::Back => 'پشت',
            self::Shoulders => 'سرشانه',
            self::UpperArms => 'بازو',
            self::LowerArms => 'ساعد',
            self::Core => 'میان‌تنه',
            self::UpperLegs => 'ران',
            self::LowerLegs => 'ساق پا',
            self::FullBody => 'تمام بدن',
        };
    }

    public function sortOrder(): int
    {
        return array_search($this, self::cases(), true) + 1;
    }
}
