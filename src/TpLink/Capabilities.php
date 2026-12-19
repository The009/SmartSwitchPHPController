<?php

declare(strict_types=1);

namespace SmartSwitch\TpLink;

/**
 * What a device can do. Built from the configured model, then refined with the
 * live get_sysinfo answer when available (the device always wins).
 */
final readonly class Capabilities
{
    public function __construct(
        public DeviceKind $kind,
        public bool $energy = false,
        public bool $dimmable = false,
        public bool $colorTemp = false,
        public bool $color = false,
        public bool $lightStrip = false,
        public int $outlets = 0,
        public int $minColorTemp = 2500,
        public int $maxColorTemp = 6500,
    ) {
    }

    public static function fromModel(?Model $model): self
    {
        if ($model === null) {
            return new self(DeviceKind::Plug);
        }
        $kind = $model->kind();
        return new self(
            kind: $kind,
            energy: $model->hasEnergyMeter(),
            dimmable: $kind === DeviceKind::Dimmer || $kind === DeviceKind::Bulb,
            colorTemp: $model->hasColorTemp(),
            color: $model->hasColor(),
            lightStrip: $model->isLightStrip(),
            outlets: $model->outletCount(),
        );
    }

    /** @param array<string, mixed> $sysinfo */
    public static function fromSysinfo(array $sysinfo, ?Model $fallback = null): self
    {
        $model = Model::parse(isset($sysinfo['model']) ? (string) $sysinfo['model'] : null) ?? $fallback;
        $type = strtoupper((string) ($sysinfo['type'] ?? $sysinfo['mic_type'] ?? ''));
        $feature = (string) ($sysinfo['feature'] ?? '');

        if (str_contains($type, 'BULB') || isset($sysinfo['light_state'])) {
            $range = $sysinfo['ctrl_protocols']['color_temp_range'] ?? $sysinfo['color_temp_range'] ?? null;
            return new self(
                kind: DeviceKind::Bulb,
                energy: true,
                dimmable: (bool) ($sysinfo['is_dimmable'] ?? true),
                colorTemp: (bool) ($sysinfo['is_variable_color_temp'] ?? false),
                color: (bool) ($sysinfo['is_color'] ?? false),
                lightStrip: str_contains($type, 'LIGHTSTRIP') || ($model?->isLightStrip() ?? false),
                minColorTemp: is_array($range) ? (int) ($range[0] ?? 2500) : 2500,
                maxColorTemp: is_array($range) ? (int) ($range[1] ?? 6500) : 6500,
            );
        }

        $energy = str_contains($feature, 'ENE') || ($model?->hasEnergyMeter() ?? false);

        if (!empty($sysinfo['children']) && is_array($sysinfo['children'])) {
            return new self(DeviceKind::Strip, energy: $energy, outlets: count($sysinfo['children']));
        }

        if (array_key_exists('brightness', $sysinfo)) {
            return new self(DeviceKind::Dimmer, energy: $energy, dimmable: true);
        }

        $kind = $model?->kind() ?? DeviceKind::Plug;
        if ($kind === DeviceKind::Dimmer || $kind === DeviceKind::Bulb || $kind === DeviceKind::Strip) {
            $kind = DeviceKind::Plug; // the device itself says otherwise
        }
        return new self($kind, energy: $energy);
    }

    public function isBulb(): bool
    {
        return $this->kind === DeviceKind::Bulb;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'kindLabel' => $this->kind->label(),
            'icon' => $this->kind->icon(),
            'energy' => $this->energy,
            'dimmable' => $this->dimmable,
            'colorTemp' => $this->colorTemp,
            'color' => $this->color,
            'lightStrip' => $this->lightStrip,
            'outlets' => $this->outlets,
            'minColorTemp' => $this->minColorTemp,
            'maxColorTemp' => $this->maxColorTemp,
        ];
    }
}
