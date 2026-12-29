<?php

declare(strict_types=1);

namespace QuietMetrics\Filament;

use Illuminate\Support\Carbon;
use Illuminate\Support\Number;
use Locale;

/** Mise en forme des valeurs rendues par l'API, dans la langue du panel. */
final class Labels
{
    /** Ligne qui regroupe les valeurs au-delà du plafond quotidien de l'API. */
    private const OVERFLOW = '~autres';

    private const VOCABULARY = [
        'channel' => ['direct', 'search', 'social', 'referral', 'email', 'campaign', 'ai'],
        'device' => ['desktop', 'mobile', 'tablet', 'other'],
    ];

    public static function dimension(string $dimension, ?string $label): string
    {
        if ($label === self::OVERFLOW) {
            return self::text('overflow');
        }
        if ($label === null || $label === '' || $label === '??') {
            return self::text($dimension === 'referrer' ? 'no_referrer' : 'unknown');
        }
        if (in_array($label, self::VOCABULARY[$dimension] ?? [], true)) {
            return self::text($dimension.'s.'.$label);
        }

        // Le libellé vient du navigateur d'un visiteur : une valeur qui n'a pas
        // la forme d'un code n'est jamais donnée à ICU.
        return match (true) {
            $dimension === 'country' && preg_match('/^[A-Z]{2}$/D', $label) === 1 => Locale::getDisplayRegion('-'.$label, app()->getLocale()) ?: $label,
            $dimension === 'lang' && preg_match('/^[a-z]{2,3}$/D', $label) === 1 => Locale::getDisplayLanguage($label, app()->getLocale()) ?: $label,
            default => $label,
        };
    }

    public static function number(int|float|null $value, int $decimals = 0): string
    {
        return $value === null ? '–' : (string) Number::format($value, maxPrecision: $decimals, locale: app()->getLocale());
    }

    /** Une évolution : le signe est écrit, la couleur ne suffirait pas. */
    public static function signed(int|float|null $value, int $decimals = 0): string
    {
        return ($value > 0 ? '+' : '').self::number($value, $decimals);
    }

    public static function change(?int $percent): string
    {
        return $percent === null ? self::number(null) : self::text('percent', ['value' => self::signed($percent)]);
    }

    public static function duration(int|float|null $seconds): string
    {
        if ($seconds === null) {
            return '–';
        }

        return $seconds < 60
            ? self::text('seconds', ['seconds' => (int) $seconds])
            : self::text('minutes', ['minutes' => intdiv((int) $seconds, 60), 'seconds' => (int) $seconds % 60]);
    }

    public static function date(string $date, string $format = 'LL'): string
    {
        return Carbon::parse($date)->locale(app()->getLocale())->isoFormat($format);
    }

    /**
     * @param  array<string, int|string>  $replace
     */
    public static function text(string $key, array $replace = []): string
    {
        return (string) __('quiet-metrics-filament::messages.'.$key, $replace);
    }
}
