<?php
namespace WPDataTables\Services\Tabella;

/** Shared bounds for AI-authored literal column affixes. */
final class AffixValue
{
    public static function isValid($value): bool
    {
        return is_string($value) && strlen($value) <= 100
            && strpos($value, chr(39)) === false && strpos($value, chr(92)) === false
            && !preg_match('/[<>\[\]{}\x00-\x1f\x7f]/', $value);
    }
}
