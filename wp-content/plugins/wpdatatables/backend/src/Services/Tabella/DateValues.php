<?php
namespace WPDataTables\Services\Tabella;

defined('ABSPATH') or die('Access denied.');

/** Tabella exchanges absolute dates as ISO; native stores them in the global display format. Mirrored in assets/js/tabella/live-appearance.js. */
final class DateValues
{
    // Only formats that native moment conversion (wdtCheckConditionalFormatting) parses correctly.
    public const DATE_FORMATS = ['d/m/Y', 'm/d/Y', 'Y/m/d', 'd.m.Y', 'm.d.Y', 'Y.m.d', 'd-m-Y', 'm-d-Y', 'Y-m-d', 'd.m.y', 'm.d.y', 'd-m-y', 'm-d-y'];
    public const TIME_FORMATS = ['h:i A', 'H:i', 'H:i:s'];
    private const ISO = ['date' => ['Y-m-d'], 'datetime' => ['Y-m-d H:i', 'Y-m-d H:i:s'], 'time' => ['H:i', 'H:i:s']];

    public static function format(string $type): ?string
    {
        $date = (string) get_option('wdtDateFormat');
        $time = (string) get_option('wdtTimeFormat');
        $dateOk = in_array($date, self::DATE_FORMATS, true);
        $timeOk = in_array($time, self::TIME_FORMATS, true);
        if ($type === 'date') {
            return $dateOk ? $date : null;
        }
        if ($type === 'datetime') {
            return $dateOk && $timeOk ? $date . ' ' . $time : null;
        }
        return $type === 'time' && $timeOk ? $time : null;
    }

    public static function available(): array
    {
        return ['date' => self::format('date') !== null, 'datetime' => self::format('datetime') !== null, 'time' => self::format('time') !== null];
    }

    private static function parse($value, string $format): ?\DateTimeImmutable
    {
        if (!is_string($value) || $value === '' || strlen($value) > 40) {
            return null;
        }
        $parsed = \DateTimeImmutable::createFromFormat('!' . $format, $value, new \DateTimeZone('UTC'));
        $errors = \DateTimeImmutable::getLastErrors();
        if (!$parsed || ($errors && ($errors['warning_count'] || $errors['error_count'])) || $parsed->format($format) !== $value) {
            return null;
        }
        $year = (int) $parsed->format('Y');
        // PHP and moment map two-digit years the same way only for 1970–2068.
        return strpos($format, 'y') !== false ? ($year >= 1970 && $year <= 2068 ? $parsed : null) : ($year >= 1000 ? $parsed : null);
    }

    public static function valid($value, string $type): bool
    {
        $format = self::format($type);
        return $format !== null && self::parse($value, $format) !== null;
    }

    public static function fromIso($value, string $type): ?string
    {
        $format = self::format($type);
        if ($format === null) {
            return null;
        }
        foreach (self::ISO[$type] as $iso) {
            $parsed = self::parse($value, $iso);
            if ($parsed) {
                $shown = $parsed->format($format);
                $back = self::parse($shown, $format);
                return $back && $back == $parsed ? $shown : null;
            }
        }
        return null;
    }

    public static function toIso($value, string $type): ?string
    {
        $format = self::format($type);
        $parsed = $format === null ? null : self::parse($value, $format);
        if (!$parsed) {
            return null;
        }
        $seconds = $parsed->format('s') !== '00';
        return $parsed->format(['date' => 'Y-m-d', 'datetime' => $seconds ? 'Y-m-d H:i:s' : 'Y-m-d H:i', 'time' => $seconds ? 'H:i:s' : 'H:i'][$type]);
    }

    public static function ordered($from, $to, string $type): bool
    {
        $format = (string) self::format($type);
        return self::parse($from, $format) <= self::parse($to, $format);
    }
}
