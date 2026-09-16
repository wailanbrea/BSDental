<?php

namespace App\Core\Support;

final class ClinicTheme
{
    public const OPTIONS = ['green', 'pink', 'blue'];

    public static function normalize(mixed $theme): string
    {
        return in_array($theme, self::OPTIONS, true) ? $theme : 'green';
    }
}
