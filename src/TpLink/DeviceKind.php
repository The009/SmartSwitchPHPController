<?php

declare(strict_types=1);

namespace SmartSwitch\TpLink;

enum DeviceKind: string
{
    case Plug = 'plug';
    case Switch = 'switch';
    case Dimmer = 'dimmer';
    case Strip = 'strip';
    case Bulb = 'bulb';

    public function label(): string
    {
        return match ($this) {
            self::Plug => 'Smart Plug',
            self::Switch => 'Wall Switch',
            self::Dimmer => 'Dimmer',
            self::Strip => 'Power Strip / Multi-Outlet',
            self::Bulb => 'Smart Bulb / Light Strip',
        };
    }

    /** Bootstrap Icons class name. */
    public function icon(): string
    {
        return match ($this) {
            self::Plug => 'bi-plug',
            self::Switch => 'bi-toggle-on',
            self::Dimmer => 'bi-sliders',
            self::Strip => 'bi-outlet',
            self::Bulb => 'bi-lightbulb',
        };
    }
}
