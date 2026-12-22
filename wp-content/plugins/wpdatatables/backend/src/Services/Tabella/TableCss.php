<?php
namespace WPDataTables\Services\Tabella;

defined('ABSPATH') or die('Access denied.');

/**
 * Custom table CSS Tabella may write. Native renders tableCustomCss unscoped into a page <style>, so only
 * rules scoped to this table with plain declarations are allowed. Mirrored in assets/js/tabella/live-appearance.js.
 */
final class TableCss
{
    public const PROPERTIES = ['color','background-color','font-weight','font-style','font-size','text-align','vertical-align','text-transform','text-decoration','letter-spacing','line-height','white-space','padding','padding-top','padding-right','padding-bottom','padding-left','border','border-top','border-right','border-bottom','border-left','border-color','border-width','border-style','border-radius','box-shadow','width','min-width','max-width','height','min-height','max-height','object-fit','margin','opacity'];
    private const COMPOUND = '(?=[a-z.:])(?:thead|tbody|tfoot|tr|th|td|a|span|strong|em|b|i|img|div|p)?(?:\.[A-Za-z_][A-Za-z0-9_-]{0,40}){0,3}(?::(?:hover|first-child|last-child|nth-child\((?:odd|even|[1-9]\d{0,2}|[1-9]?\dn(?:\+[1-9]\d{0,2})?)\)))?';
    private const TOKEN = '(?:-?(?:\d{1,4}(?:\.\d{1,3})?|\.\d{1,3})(?:px|em|rem|%)?|#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})|rgba?\((?:\d{1,3},){2}\d{1,3}(?:,(?:0|1|0?\.\d{1,3}))?\)|[a-z][a-z-]{1,23})';
    public const MAX_RULES = 20;

    public static function scope(int $id): string
    {
        return ".wpDataTablesWrapper table.wpDataTable[data-wpdatatable_id='" . $id . "']";
    }

    public static function selector($value): bool
    {
        return is_string($value) && strlen($value) <= 150
            && ($value === '' || preg_match('/^(?:> )?' . self::COMPOUND . '(?:(?: | > )' . self::COMPOUND . '){0,4}$/D', $value));
    }

    public static function value($value): bool
    {
        return is_string($value) && strlen($value) <= 100
            && (bool) preg_match('/^' . self::TOKEN . '(?: ' . self::TOKEN . '){0,5}(?: !important)?$/D', $value);
    }

    /** @param mixed $rules */
    public static function valid($rules): bool
    {
        if (!is_array($rules) || array_values($rules) !== $rules || count($rules) > self::MAX_RULES) {
            return false;
        }
        foreach ($rules as $rule) {
            if (!is_array($rule) || count($rule) !== 2 || !array_key_exists('selector', $rule) || !self::selector($rule['selector'])
                || !is_array($rule['styles'] ?? null) || !$rule['styles'] || count($rule['styles']) > 10 || array_values($rule['styles']) === $rule['styles']) {
                return false;
            }
            foreach ($rule['styles'] as $property => $value) {
                if (!in_array($property, self::PROPERTIES, true) || !self::value($value)) {
                    return false;
                }
            }
        }
        return true;
    }

    public static function serialize(int $id, array $rules): string
    {
        $lines = [];
        foreach ($rules as $rule) {
            $declarations = [];
            foreach ($rule['styles'] as $property => $value) {
                $declarations[] = $property . ':' . $value;
            }
            $lines[] = self::scope($id) . ($rule['selector'] === '' ? '' : ' ' . $rule['selector']) . '{' . implode(';', $declarations) . '}';
        }
        return implode("\n", $lines);
    }

    /** Rules for CSS this class wrote; null for any other CSS, which stays opaque. */
    public static function parse(int $id, string $css): ?array
    {
        if ($css === '') {
            return [];
        }
        $scope = preg_quote(self::scope($id), '/');
        $rules = [];
        foreach (explode("\n", $css) as $line) {
            if (!preg_match('/^' . $scope . '(?: ([^{}]+))?\{([^{}]+)\}$/D', $line, $match)) {
                return null;
            }
            $styles = [];
            foreach (explode(';', $match[2]) as $declaration) {
                $parts = explode(':', $declaration, 2);
                if (count($parts) !== 2 || array_key_exists($parts[0], $styles)) {
                    return null;
                }
                $styles[$parts[0]] = $parts[1];
            }
            $rules[] = ['selector' => $match[1], 'styles' => $styles];
        }
        return self::valid($rules) && self::serialize($id, $rules) === $css ? $rules : null;
    }
}
