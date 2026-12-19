<?php

declare(strict_types=1);

namespace SmartSwitch\TpLink\Command;

use SmartSwitch\TpLink\Capabilities;

/**
 * Logical protocol modules. Bulbs use different module names for the same features.
 */
enum Module: string
{
    case System = 'system';
    case Time = 'time';
    case Emeter = 'emeter';
    case Schedule = 'schedule';
    case Countdown = 'count_down';
    case AntiTheft = 'anti_theft';
    case Cloud = 'cnCloud';
    case Netif = 'netif';
    case Dimmer = 'dimmer';
    case Light = 'light';

    /** The module name actually sent to the device. */
    public function wireName(Capabilities $caps, string $method): string
    {
        $bulb = $caps->isBulb();
        return match ($this) {
            self::System => $bulb && $method !== 'get_sysinfo' ? 'smartlife.iot.common.system' : 'system',
            self::Time => $bulb ? 'smartlife.iot.common.timesetting' : 'time',
            self::Emeter => $bulb ? 'smartlife.iot.common.emeter' : 'emeter',
            self::Schedule => $bulb ? 'smartlife.iot.common.schedule' : 'schedule',
            self::Cloud => $bulb ? 'smartlife.iot.common.cloud' : 'cnCloud',
            self::Dimmer => 'smartlife.iot.dimmer',
            self::Light => $caps->lightStrip ? 'smartlife.iot.lightStrip' : 'smartlife.iot.smartbulb.lightingservice',
            default => $this->value,
        };
    }

    /** The method name actually sent to the device. */
    public function wireMethod(Capabilities $caps, string $method): string
    {
        if ($this === self::Light && $caps->lightStrip && $method === 'transition_light_state') {
            return 'set_light_state';
        }
        return $method;
    }
}
