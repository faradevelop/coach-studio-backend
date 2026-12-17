<?php // app/Enums/ContentLocale.php
namespace App\Enums;

use Illuminate\Http\Request;

enum ContentLocale: string
{
    case En = 'en';
    case Fa = 'fa';

    /** `?locale=` of the request; Persian by default. */
    public static function fromRequest(Request $request): self
    {
        $value = $request->query('locale');

        return (is_string($value) ? self::tryFrom($value) : null) ?? self::Fa;
    }
}
