<?php

declare(strict_types=1);

namespace SmartSwitch\TpLink;

/**
 * Normalizes energy-meter answers. Older firmware reports floats in
 * W / V / A / kWh, newer firmware reports integers in mW / mV / mA / Wh.
 */
final class Energy
{
    /**
     * @param array<string, mixed> $r
     * @return array{power: ?float, voltage: ?float, current: ?float, total: ?float}
     */
    public static function realtime(array $r): array
    {
        return [
            'power' => self::pick($r, 'power_mw', 'power', 1000),
            'voltage' => self::pick($r, 'voltage_mv', 'voltage', 1000),
            'current' => self::pick($r, 'current_ma', 'current', 1000),
            'total' => self::pick($r, 'total_wh', 'total', 1000),
        ];
    }

    /**
     * @param array<string, mixed> $r get_daystat answer
     * @return list<array{day: int, kwh: float}>
     */
    public static function days(array $r): array
    {
        return array_map(static fn (array $d): array => [
            'day' => (int) ($d['day'] ?? 0),
            'kwh' => (float) self::pick($d, 'energy_wh', 'energy', 1000),
        ], array_values(array_filter($r['day_list'] ?? [], is_array(...))));
    }

    /**
     * @param array<string, mixed> $r get_monthstat answer
     * @return list<array{month: int, kwh: float}>
     */
    public static function months(array $r): array
    {
        return array_map(static fn (array $m): array => [
            'month' => (int) ($m['month'] ?? 0),
            'kwh' => (float) self::pick($m, 'energy_wh', 'energy', 1000),
        ], array_values(array_filter($r['month_list'] ?? [], is_array(...))));
    }

    /** @param array<string, mixed> $r */
    private static function pick(array $r, string $milli, string $base, int $divisor): ?float
    {
        if (isset($r[$milli]) && is_numeric($r[$milli])) {
            return round((float) $r[$milli] / $divisor, 3);
        }
        if (isset($r[$base]) && is_numeric($r[$base])) {
            return round((float) $r[$base], 3);
        }
        return null;
    }
}
