<?php

declare(strict_types=1);

namespace SmartSwitch;

use SmartSwitch\TpLink\Capabilities;
use SmartSwitch\TpLink\Command\CommandCatalog;
use SmartSwitch\TpLink\Command\Module;
use SmartSwitch\TpLink\DeviceKind;
use SmartSwitch\TpLink\Protocol;
use SmartSwitch\TpLink\Requests;
use SmartSwitch\TpLink\TpLinkException;
use SmartSwitch\TpLink\Transport;

/**
 * Operations across many devices. Requests go out concurrently, so polling
 * twenty devices takes about as long as polling one.
 */
final class DeviceService
{
    public function __construct(
        private readonly Transport $transport,
        private readonly CommandCatalog $catalog,
    ) {
    }

    public function client(Device $device): DeviceClient
    {
        return new DeviceClient($device, $this->transport, $this->catalog);
    }

    /**
     * Current state of every device. Outlets of the same strip share one query.
     *
     * @param list<Device> $devices
     * @return array<string, array<string, mixed>> device id => state
     */
    public function states(array $devices, bool $withEnergy = false): array
    {
        $targets = [];
        $byEndpoint = [];
        foreach ($devices as $device) {
            $endpoint = $device->host . ':' . $device->port;
            $byEndpoint[$endpoint][] = $device;
            // Strip energy needs a child context, so it is only fetched in the details view.
            $caps = $device->capabilities();
            $energy = $withEnergy && $caps->energy && $caps->kind !== DeviceKind::Strip;
            if (!isset($targets[$endpoint]) || $energy) {
                $targets[$endpoint] = [$device->host, $device->port, Requests::sysinfo($caps, $energy)];
            }
        }

        $states = [];
        foreach ($this->transport->requestMany($targets) as $endpoint => $response) {
            foreach ($byEndpoint[$endpoint] as $device) {
                if ($response instanceof TpLinkException) {
                    $states[$device->id] = State::offline($device, $response->getMessage());
                    continue;
                }
                $sysinfo = Requests::tryResult($response, 'system', 'get_sysinfo');
                if ($sysinfo === null) {
                    $states[$device->id] = State::offline($device, 'Device did not return its system information.');
                    continue;
                }
                $caps = Capabilities::fromSysinfo($sysinfo, $device->modelEnum());
                $emeter = $caps->energy
                    ? Requests::tryResult($response, Module::Emeter->wireName($caps, 'get_realtime'), 'get_realtime')
                    : null;
                $states[$device->id] = State::fromSysinfo($device, $sysinfo, $emeter);
            }
        }

        // Keep the configured order.
        $ordered = [];
        foreach ($devices as $device) {
            $ordered[$device->id] = $states[$device->id];
        }
        return $ordered;
    }

    /**
     * Switches many devices at once (used by group and "all" buttons).
     *
     * @param list<Device> $devices
     * @return array<string, true|string> device id => true or error message
     */
    public function setPowerMany(array $devices, bool $on): array
    {
        // Strip outlets without a cached child ID need one sysinfo round trip first.
        $unresolved = array_values(array_filter($devices, static fn (Device $d): bool => $d->outlet !== null && $d->childId === null));
        $resolved = [];
        if ($unresolved !== []) {
            foreach ($this->states($unresolved) as $id => $state) {
                $resolved[$id] = $state['childId'] ?? null;
            }
        }

        $targets = [];
        $results = [];
        foreach ($devices as $device) {
            $childId = $device->outlet === null ? null : ($device->childId ?? $resolved[$device->id] ?? null);
            if ($device->outlet !== null && $childId === null) {
                $results[$device->id] = 'Could not resolve the outlet on this strip.';
                continue;
            }
            $targets[$device->id] = [$device->host, $device->port, Requests::power($device->capabilities(), $on, $childId)];
        }

        foreach ($this->transport->requestMany($targets) as $id => $response) {
            if ($response instanceof TpLinkException) {
                $results[$id] = $response->getMessage();
                continue;
            }
            $request = $targets[$id][2];
            $module = array_key_last($request);
            try {
                Requests::result($response, $module, (string) array_key_first($request[$module]));
                $results[$id] = true;
            } catch (TpLinkException $e) {
                $results[$id] = $e->getMessage();
            }
        }
        return $results;
    }

    /**
     * Looks for devices on the local network via UDP broadcast.
     *
     * @param list<Device> $known configured devices (to flag already-added ones)
     * @return list<array<string, mixed>>
     */
    public function discover(string $broadcast, float $wait, array $known = []): array
    {
        $answers = $this->transport->broadcast($broadcast, Protocol::DEFAULT_PORT, Requests::sysinfo(), $wait);
        $knownHosts = [];
        foreach ($known as $device) {
            $knownHosts[$device->host][] = $device->name;
        }

        $found = [];
        foreach ($answers as $ip => $response) {
            $sysinfo = Requests::tryResult($response, 'system', 'get_sysinfo');
            if ($sysinfo === null) {
                continue;
            }
            $caps = Capabilities::fromSysinfo($sysinfo);
            $model = (string) ($sysinfo['model'] ?? '');
            $found[] = [
                'host' => $ip,
                'port' => Protocol::DEFAULT_PORT,
                'alias' => (string) ($sysinfo['alias'] ?? $ip),
                'model' => $model,
                'modelBase' => strtoupper((string) preg_replace('/\(.*$/', '', $model)),
                'mac' => (string) ($sysinfo['mac'] ?? $sysinfo['mic_mac'] ?? ''),
                'deviceId' => (string) ($sysinfo['deviceId'] ?? ''),
                'capabilities' => $caps->toArray(),
                'children' => array_map(
                    static fn (array $c, int $i): array => ['index' => $i + 1, 'alias' => (string) ($c['alias'] ?? 'Outlet ' . ($i + 1))],
                    array_values($sysinfo['children'] ?? []),
                    array_keys(array_values($sysinfo['children'] ?? [])),
                ),
                'configuredAs' => $knownHosts[$ip] ?? [],
            ];
        }
        usort($found, static fn (array $a, array $b): int => ip2long($a['host']) <=> ip2long($b['host']));
        return $found;
    }
}
