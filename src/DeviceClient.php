<?php

declare(strict_types=1);

namespace SmartSwitch;

use SmartSwitch\TpLink\Capabilities;
use SmartSwitch\TpLink\Command\CommandCatalog;
use SmartSwitch\TpLink\DeviceKind;
use SmartSwitch\TpLink\Energy;
use SmartSwitch\TpLink\Protocol;
use SmartSwitch\TpLink\Requests;
use SmartSwitch\TpLink\TpLinkException;
use SmartSwitch\TpLink\Transport;

/**
 * High-level operations on a single device.
 */
final class DeviceClient
{
    /** @var array<string, mixed>|null */
    private ?array $sysinfo = null;

    public function __construct(
        public readonly Device $device,
        private readonly Transport $transport,
        private readonly CommandCatalog $catalog,
    ) {
    }

    /**
     * @param array<string, mixed> $request
     * @return array<string, mixed>
     */
    public function send(array $request): array
    {
        return $this->transport->request($this->device->host, $this->device->port, $request);
    }

    /** @return array<string, mixed> */
    public function sysinfo(bool $fresh = false): array
    {
        if ($fresh || $this->sysinfo === null) {
            $this->sysinfo = Requests::result($this->send(Requests::sysinfo()), 'system', 'get_sysinfo');
        }
        return $this->sysinfo;
    }

    public function capabilities(): Capabilities
    {
        if ($this->sysinfo === null && $this->device->modelEnum() === null) {
            $this->sysinfo(); // unknown model: ask the device what it is
        }
        return $this->sysinfo !== null
            ? Capabilities::fromSysinfo($this->sysinfo, $this->device->modelEnum())
            : $this->device->capabilities();
    }

    /** @return array<string, mixed> */
    public function state(bool $withEnergy = false): array
    {
        $sysinfo = $this->sysinfo(true);
        $caps = Capabilities::fromSysinfo($sysinfo, $this->device->modelEnum());
        $emeter = null;
        if ($withEnergy && $caps->energy && ($caps->kind !== DeviceKind::Strip || $this->device->outlet !== null)) {
            try {
                $emeter = $this->call('emeter.get_realtime');
            } catch (TpLinkException) {
                // Energy is optional; never fail the state because of it.
            }
        }
        return State::fromSysinfo($this->device, $sysinfo, $emeter);
    }

    /**
     * Child ID to use for strip outlets: explicit, cached, or resolved from sysinfo.
     */
    public function childId(?string $explicit = null): ?string
    {
        if ($explicit !== null && $explicit !== '') {
            if (preg_match('/^[A-Fa-f0-9]{1,64}$/', $explicit) !== 1) {
                throw new \InvalidArgumentException('Invalid child ID.');
            }
            return strlen($explicit) <= 2 ? State::childId((string) ($this->sysinfo()['deviceId'] ?? ''), $explicit) : $explicit;
        }
        if ($this->device->outlet === null) {
            return null;
        }
        if ($this->device->childId !== null) {
            return $this->device->childId;
        }
        $sysinfo = $this->sysinfo();
        $child = array_values($sysinfo['children'] ?? [])[$this->device->outlet - 1] ?? null;
        if (!is_array($child)) {
            throw new TpLinkException("Outlet {$this->device->outlet} was not found on this device.");
        }
        return State::childId((string) ($sysinfo['deviceId'] ?? ''), (string) ($child['id'] ?? ''));
    }

    /**
     * Runs a catalog command, e.g. call('schedule.get_rules').
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function call(string $key, array $input = [], ?string $childId = null): array
    {
        $command = $this->catalog->find($key) ?? throw new \InvalidArgumentException("Unknown command '{$key}'.");
        $caps = $this->capabilities();
        if (!$command->supports($caps)) {
            throw new \InvalidArgumentException("'{$command->label}' is not supported by this device.");
        }
        $params = $command->params($input);
        $request = $command->request($caps, $params, $command->childAware ? $this->childId($childId) : null);
        return Requests::result(
            $this->send($request),
            $command->module->wireName($caps, $command->method),
            $command->module->wireMethod($caps, $command->method),
        );
    }

    public function setPower(bool $on, ?string $childId = null): void
    {
        $caps = $this->capabilities();
        $request = Requests::power($caps, $on, $caps->isBulb() ? null : $this->childId($childId));
        $module = array_key_last($request);
        Requests::result($this->send($request), $module, array_key_first($request[$module]));
    }

    public function setBrightness(int $brightness): void
    {
        $caps = $this->capabilities();
        $brightness = max(1, min(100, $brightness));
        match (true) {
            $caps->isBulb() => $this->call('light.transition_light_state', ['brightness' => $brightness, 'on_off' => 1]),
            $caps->kind === DeviceKind::Dimmer => $this->call('dimmer.set_brightness', ['brightness' => $brightness]),
            default => throw new \InvalidArgumentException('This device is not dimmable.'),
        };
    }

    /** @param array<string, mixed> $input */
    public function setLight(array $input): void
    {
        $this->call('light.transition_light_state', $input);
    }

    /**
     * Energy overview: realtime + daily stats for a month + monthly stats for a year.
     *
     * @return array<string, mixed>
     */
    public function energy(?string $childId, int $year, int $month): array
    {
        $result = ['realtime' => Energy::realtime($this->call('emeter.get_realtime', [], $childId)), 'days' => [], 'months' => []];
        try {
            $result['days'] = Energy::days($this->call('emeter.get_daystat', ['year' => $year, 'month' => $month], $childId));
            $result['months'] = Energy::months($this->call('emeter.get_monthstat', ['year' => $year], $childId));
        } catch (TpLinkException) {
            // Some firmware has no statistics (e.g. clock never synced).
        }
        return $result;
    }

    /**
     * Sends any JSON straight to the device. Use with care.
     *
     * @return array<string, mixed>
     */
    public function raw(string $json): array
    {
        try {
            $request = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('Raw command is not valid JSON: ' . $e->getMessage());
        }
        if (!is_array($request) || array_is_list($request)) {
            throw new \InvalidArgumentException('Raw command must be a JSON object, e.g. {"system":{"get_sysinfo":{}}}');
        }
        return $this->send($request);
    }

    /** Factory used by the discovery/probe features without a saved device. */
    public static function forHost(string $host, int $port, Transport $transport, CommandCatalog $catalog): self
    {
        return new self(new Device(Device::newId(), $host, $host, $port ?: Protocol::DEFAULT_PORT), $transport, $catalog);
    }
}
