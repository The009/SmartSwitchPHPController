<?php

declare(strict_types=1);

namespace SmartSwitch\TpLink\Command;

enum Category: string
{
    case Info = 'info';
    case Power = 'power';
    case Lighting = 'lighting';
    case Settings = 'settings';
    case Energy = 'energy';
    case Schedule = 'schedule';
    case Countdown = 'countdown';
    case AntiTheft = 'antitheft';
    case Time = 'time';
    case Cloud = 'cloud';
    case Network = 'network';
    case Firmware = 'firmware';
    case Maintenance = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::Info => 'Information',
            self::Power => 'Power',
            self::Lighting => 'Lighting & Dimmer',
            self::Settings => 'Device Settings',
            self::Energy => 'Energy Meter',
            self::Schedule => 'Schedules',
            self::Countdown => 'Countdown Timer',
            self::AntiTheft => 'Away Mode (Anti-Theft)',
            self::Time => 'Date & Time',
            self::Cloud => 'Cloud',
            self::Network => 'Wi-Fi / Network',
            self::Firmware => 'Firmware',
            self::Maintenance => 'Maintenance & Factory',
        };
    }
}
