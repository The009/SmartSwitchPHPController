<?php

declare(strict_types=1);

namespace SmartSwitch\TpLink\Command;

use SmartSwitch\TpLink\Capabilities;
use SmartSwitch\TpLink\DeviceKind;

/**
 * Which devices a command applies to.
 */
enum Requirement: string
{
    case Any = 'any';
    case Relay = 'relay';       // plugs, switches, dimmers, strips (everything that is not a bulb)
    case Bulb = 'bulb';
    case Dimmer = 'dimmer';
    case Energy = 'energy';
    case Strip = 'strip';

    public function satisfiedBy(Capabilities $caps): bool
    {
        return match ($this) {
            self::Any => true,
            self::Relay => !$caps->isBulb(),
            self::Bulb => $caps->isBulb(),
            self::Dimmer => $caps->kind === DeviceKind::Dimmer,
            self::Energy => $caps->energy,
            self::Strip => $caps->kind === DeviceKind::Strip,
        };
    }
}
