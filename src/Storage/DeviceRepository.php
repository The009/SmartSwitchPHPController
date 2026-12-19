<?php

declare(strict_types=1);

namespace SmartSwitch\Storage;

use SmartSwitch\Device;

/**
 * Persists devices to devices.json. On first use, an existing legacy
 * devices.csv (v1.x format) is imported automatically.
 */
final class DeviceRepository
{
    private const string FILE = 'devices.json';

    /** @var list<Device>|null */
    private ?array $cache = null;

    public function __construct(
        private readonly JsonStore $store,
        private readonly ?string $legacyCsv = null,
    ) {
    }

    /** @return list<Device> sorted by sortOrder */
    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }
        if (!$this->store->exists(self::FILE)) {
            $this->importLegacyCsv();
        }
        $devices = [];
        foreach ($this->store->read(self::FILE)['devices'] ?? [] as $row) {
            try {
                $devices[] = Device::fromArray((array) $row);
            } catch (\InvalidArgumentException) {
                // Skip invalid hand-edited entries instead of breaking the whole UI.
            }
        }
        usort($devices, static fn (Device $a, Device $b): int => $a->sortOrder <=> $b->sortOrder);
        return $this->cache = $devices;
    }

    public function find(string $id): ?Device
    {
        return array_find($this->all(), static fn (Device $d): bool => $d->id === $id);
    }

    /** @return list<Device> */
    public function inGroup(string $group): array
    {
        if ($group === '' || strtolower($group) === 'all') {
            return $this->all();
        }
        return array_values(array_filter($this->all(), static fn (Device $d): bool => strcasecmp($d->group, $group) === 0));
    }

    /** @return list<string> */
    public function groups(): array
    {
        $groups = array_unique(array_filter(array_map(static fn (Device $d): string => $d->group, $this->all())));
        natcasesort($groups);
        return array_values($groups);
    }

    public function save(Device $device): Device
    {
        return $this->mutate(static function (array $rows) use ($device): array {
            $index = array_find_key($rows, static fn (array $r): bool => ($r['id'] ?? null) === $device->id);
            if ($index === null) {
                $max = array_reduce($rows, static fn (int $carry, array $r): int => max($carry, (int) ($r['sortOrder'] ?? 0)), -1);
                $device = $device->with(sortOrder: $max + 1);
                $rows[] = $device->toArray();
            } else {
                $device = $device->with(sortOrder: (int) ($rows[$index]['sortOrder'] ?? 0));
                $rows[$index] = $device->toArray();
            }
            return [$rows, $device];
        });
    }

    public function delete(string $id): bool
    {
        return $this->mutate(static function (array $rows) use ($id): array {
            $remaining = array_values(array_filter($rows, static fn (array $r): bool => ($r['id'] ?? null) !== $id));
            return [$remaining, count($remaining) !== count($rows)];
        });
    }

    /** @param list<string> $ids new order */
    public function reorder(array $ids): void
    {
        $this->mutate(static function (array $rows) use ($ids): array {
            $position = array_flip($ids);
            foreach ($rows as &$row) {
                $row['sortOrder'] = $position[$row['id'] ?? ''] ?? (count($ids) + (int) ($row['sortOrder'] ?? 0));
            }
            unset($row);
            return [$rows, null];
        });
    }

    /** @return array<string, mixed> */
    public function export(): array
    {
        return ['version' => 2, 'devices' => array_map(static fn (Device $d): array => $d->toArray(), $this->all())];
    }

    /**
     * @param callable(list<array<string, mixed>>): array{0: list<array<string, mixed>>, 1: mixed} $fn
     */
    private function mutate(callable $fn): mixed
    {
        $this->all(); // trigger CSV import if needed
        $this->cache = null;
        return $this->store->update(self::FILE, static function (array $data) use ($fn): array {
            [$rows, $result] = $fn(array_values($data['devices'] ?? []));
            return [['version' => 2, 'devices' => array_values($rows)], $result];
        });
    }

    private function importLegacyCsv(): void
    {
        $rows = [];
        if ($this->legacyCsv !== null && is_file($this->legacyCsv) && ($handle = fopen($this->legacyCsv, 'r')) !== false) {
            $header = fgetcsv($handle, escape: '');
            while ($header !== false && ($line = fgetcsv($handle, escape: '')) !== false) {
                if ($line === [null] || count($line) !== count($header)) {
                    continue;
                }
                $csv = array_combine(array_map('trim', $header), $line);
                try {
                    $rows[] = Device::fromArray([
                        'name' => $csv['deviceName'] ?? '',
                        'host' => $csv['deviceIP'] ?? '',
                        'port' => $csv['devicePort'] ?? 9999,
                        'model' => $csv['deviceType'] ?? '',
                        'group' => $csv['group'] ?? '',
                        'color' => $csv['color'] ?? '',
                        'sortOrder' => count($rows),
                    ])->toArray();
                } catch (\InvalidArgumentException) {
                    // ignore broken legacy rows
                }
            }
            fclose($handle);
        }
        $this->store->write(self::FILE, ['version' => 2, 'devices' => $rows]);
    }
}
