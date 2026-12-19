<?php

declare(strict_types=1);

namespace SmartSwitch;

use SmartSwitch\TpLink\Capabilities;
use SmartSwitch\TpLink\DeviceKind;
use SmartSwitch\TpLink\Energy;

/**
 * Turns a raw get_sysinfo answer into the compact state object used by the GUI.
 */
final class State
{
    /**
     * @param array<string, mixed> $sysinfo
     * @param array<string, mixed>|null $emeter
     * @return array<string, mixed>
     */
    public static function fromSysinfo(Device $device, array $sysinfo, ?array $emeter = null): array
    {
        $caps = Capabilities::fromSysinfo($sysinfo, $device->modelEnum());
        $deviceId = (string) ($sysinfo['deviceId'] ?? $sysinfo['id'] ?? '');

        $children = [];
        foreach (array_values(is_array($sysinfo['children'] ?? null) ? $sysinfo['children'] : []) as $i => $child) {
            $children[] = [
                'index' => $i + 1,
                'id' => self::childId($deviceId, (string) ($child['id'] ?? $i)),
                'alias' => (string) ($child['alias'] ?? 'Outlet ' . ($i + 1)),
                'on' => (int) ($child['state'] ?? 0) === 1,
                'onTime' => (int) ($child['on_time'] ?? 0),
            ];
        }

        $light = null;
        if ($caps->isBulb() && is_array($sysinfo['light_state'] ?? null)) {
            $ls = $sysinfo['light_state'];
            $on = (int) ($ls['on_off'] ?? 0) === 1;
            $values = $on ? $ls : (is_array($ls['dft_on_state'] ?? null) ? $ls['dft_on_state'] : $ls);
            $light = [
                'brightness' => (int) ($values['brightness'] ?? 0),
                'hue' => (int) ($values['hue'] ?? 0),
                'saturation' => (int) ($values['saturation'] ?? 0),
                'colorTemp' => (int) ($values['color_temp'] ?? 0),
                'mode' => (string) ($values['mode'] ?? 'normal'),
            ];
        } else {
            $on = (int) ($sysinfo['relay_state'] ?? 0) === 1;
        }

        $alias = (string) ($sysinfo['alias'] ?? '');
        $onTime = isset($sysinfo['on_time']) ? (int) $sysinfo['on_time'] : null;
        $childId = null;
        $error = null;
        if ($device->outlet !== null) {
            $child = $children[$device->outlet - 1] ?? null;
            if ($child === null) {
                $error = "Outlet {$device->outlet} was not found on this device.";
            } else {
                $on = $child['on'];
                $alias = $child['alias'];
                $onTime = $child['onTime'];
                $childId = $child['id'];
            }
            $children = [];
        }

        return [
            'id' => $device->id,
            'online' => true,
            'on' => $on,
            'alias' => $alias,
            'model' => (string) ($sysinfo['model'] ?? ''),
            'capabilities' => $caps->toArray(),
            'brightness' => match (true) {
                $caps->kind === DeviceKind::Dimmer => (int) ($sysinfo['brightness'] ?? 0),
                $light !== null => $light['brightness'],
                default => null,
            },
            'light' => $light,
            'ledOff' => isset($sysinfo['led_off']) ? (bool) $sysinfo['led_off'] : null,
            'onTime' => $onTime,
            'rssi' => isset($sysinfo['rssi']) ? (int) $sysinfo['rssi'] : null,
            'mac' => (string) ($sysinfo['mac'] ?? $sysinfo['mic_mac'] ?? ''),
            'deviceId' => $deviceId,
            'hwVer' => (string) ($sysinfo['hw_ver'] ?? ''),
            'swVer' => (string) ($sysinfo['sw_ver'] ?? ''),
            'children' => $children,
            'childId' => $childId,
            'energy' => $emeter !== null ? Energy::realtime($emeter) : null,
            'error' => $error,
            'updatedAt' => time(),
        ];
    }

    /** @return array<string, mixed> */
    public static function offline(Device $device, string $error): array
    {
        return [
            'id' => $device->id,
            'online' => false,
            'on' => null,
            'capabilities' => $device->capabilities()->toArray(),
            'children' => [],
            'error' => $error,
            'updatedAt' => time(),
        ];
    }

    /** Strip children report "00".."05" on some firmware and the full ID on others. */
    public static function childId(string $deviceId, string $id): string
    {
        return strlen($id) <= 2 ? $deviceId . str_pad($id, 2, '0', STR_PAD_LEFT) : $id;
    }
}
