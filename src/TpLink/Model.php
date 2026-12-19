<?php

declare(strict_types=1);

namespace SmartSwitch\TpLink;

/**
 * Known TP-Link Kasa models that speak the legacy port 9999 protocol.
 * Unknown models still work; their capabilities are detected from get_sysinfo.
 */
enum Model: string
{
    // Plugs
    case HS100 = 'HS100';
    case HS103 = 'HS103';
    case HS105 = 'HS105';
    case HS110 = 'HS110';
    case KP100 = 'KP100';
    case KP105 = 'KP105';
    case KP115 = 'KP115';
    case KP125 = 'KP125';
    case KP401 = 'KP401';
    case EP10 = 'EP10';
    // Wall switches
    case HS200 = 'HS200';
    case HS210 = 'HS210';
    // Dimmers
    case HS220 = 'HS220';
    case KS230 = 'KS230';
    case KP405 = 'KP405';
    case ES20M = 'ES20M';
    // Multi-outlet
    case HS107 = 'HS107';
    case HS300 = 'HS300';
    case KP200 = 'KP200';
    case KP303 = 'KP303';
    case KP400 = 'KP400';
    case EP40 = 'EP40';
    // Bulbs
    case KL50 = 'KL50';
    case KL60 = 'KL60';
    case KL110 = 'KL110';
    case KL120 = 'KL120';
    case KL125 = 'KL125';
    case KL130 = 'KL130';
    case KL135 = 'KL135';
    case LB100 = 'LB100';
    case LB110 = 'LB110';
    case LB120 = 'LB120';
    case LB130 = 'LB130';
    // Light strips
    case KL400L5 = 'KL400L5';
    case KL420L5 = 'KL420L5';
    case KL430 = 'KL430';

    /** Parses strings like "HS105(US)" or "hs105". */
    public static function parse(?string $model): ?self
    {
        if ($model === null || $model === '') {
            return null;
        }
        $base = strtoupper(trim((string) preg_replace('/\(.*$/', '', $model)));
        return self::tryFrom($base);
    }

    public function kind(): DeviceKind
    {
        return match ($this) {
            self::HS200, self::HS210 => DeviceKind::Switch,
            self::HS220, self::KS230, self::KP405, self::ES20M => DeviceKind::Dimmer,
            self::HS107, self::HS300, self::KP200, self::KP303, self::KP400, self::EP40 => DeviceKind::Strip,
            self::KL50, self::KL60, self::KL110, self::KL120, self::KL125, self::KL130, self::KL135,
            self::LB100, self::LB110, self::LB120, self::LB130,
            self::KL400L5, self::KL420L5, self::KL430 => DeviceKind::Bulb,
            default => DeviceKind::Plug,
        };
    }

    public function hasEnergyMeter(): bool
    {
        return match ($this) {
            self::HS110, self::KP115, self::KP125, self::HS300 => true,
            default => $this->kind() === DeviceKind::Bulb,
        };
    }

    public function outletCount(): int
    {
        return match ($this) {
            self::HS300 => 6,
            self::KP303 => 3,
            self::HS107, self::KP200, self::KP400, self::EP40 => 2,
            default => 0,
        };
    }

    public function hasColor(): bool
    {
        return in_array($this, [self::KL125, self::KL130, self::KL135, self::LB130, self::KL400L5, self::KL420L5, self::KL430], true);
    }

    public function hasColorTemp(): bool
    {
        return in_array($this, [self::KL120, self::KL125, self::KL130, self::KL135, self::LB120, self::LB130, self::KL430], true);
    }

    public function isLightStrip(): bool
    {
        return in_array($this, [self::KL400L5, self::KL420L5, self::KL430], true);
    }

    /**
     * Grouped list for the device editor.
     *
     * @return array<string, list<string>>
     */
    public static function grouped(): array
    {
        $groups = [];
        foreach (self::cases() as $model) {
            $groups[$model->kind()->label()][] = $model->value;
        }
        return $groups;
    }
}
