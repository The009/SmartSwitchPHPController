<?php

declare(strict_types=1);

namespace SmartSwitch;

use SmartSwitch\TpLink\Capabilities;
use SmartSwitch\TpLink\Model;
use SmartSwitch\TpLink\Protocol;

/**
 * A configured device (one entry in devices.json).
 *
 * When $outlet is set the entry controls a single outlet of a power strip
 * (HS300/KP303/...); $childId caches the resolved protocol child ID.
 */
final readonly class Device
{
    public function __construct(
        public string $id,
        public string $name,
        public string $host,
        public int $port = Protocol::DEFAULT_PORT,
        public string $model = '',
        public string $group = '',
        public string $color = '',
        public ?int $outlet = null,
        public ?string $childId = null,
        public int $sortOrder = 0,
    ) {
    }

    public static function newId(): string
    {
        return bin2hex(random_bytes(6));
    }

    /**
     * Creates a validated device from untrusted input (API / CSV / JSON file).
     *
     * @param array<string, mixed> $data
     * @throws \InvalidArgumentException
     */
    public static function fromArray(array $data): self
    {
        $name = trim((string) ($data['name'] ?? ''));
        $host = trim((string) ($data['host'] ?? ''));
        $port = filter_var($data['port'] ?? Protocol::DEFAULT_PORT, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        $model = strtoupper(trim((string) ($data['model'] ?? '')));
        $group = trim((string) ($data['group'] ?? ''));
        $color = trim((string) ($data['color'] ?? ''));
        $outlet = ($data['outlet'] ?? null) === null || $data['outlet'] === '' ? null
            : filter_var($data['outlet'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 16]]);
        $id = trim((string) ($data['id'] ?? ''));
        $childId = isset($data['childId']) && $data['childId'] !== '' ? (string) $data['childId'] : null;

        $errors = [];
        if ($name === '' || strlen($name) > 128) {
            $errors[] = 'Name is required (max 128 bytes).';
        }
        if (!self::isValidHost($host)) {
            $errors[] = 'Host must be a valid IP address or host name.';
        }
        if ($port === false) {
            $errors[] = 'Port must be between 1 and 65535.';
        }
        if ($model !== '' && preg_match('/^[A-Z0-9]{2,16}$/', $model) !== 1) {
            $errors[] = 'Model may only contain letters and numbers.';
        }
        if (strlen($group) > 128 || preg_match('/^[\p{L}\p{N} _\-\'&.]*$/u', $group) !== 1) {
            $errors[] = 'Group may contain letters, numbers, spaces and - _ \' & . (max 128 bytes).';
        }
        if (strtolower($group) === 'all') {
            $errors[] = '"all" is reserved and cannot be used as a group name.';
        }
        if ($color !== '' && preg_match('/^(#[0-9a-fA-F]{3,8}|[a-zA-Z]{3,30})$/', $color) !== 1) {
            $errors[] = 'Color must be a hex code (#00aaff) or a CSS color name.';
        }
        if ($outlet === false) {
            $errors[] = 'Outlet must be a number between 1 and 16.';
        }
        if ($id !== '' && preg_match('/^[a-f0-9]{6,32}$/', $id) !== 1) {
            $errors[] = 'Invalid device id.';
        }
        if ($childId !== null && preg_match('/^[A-Fa-f0-9]{1,64}$/', $childId) !== 1) {
            $childId = null;
        }
        if ($errors !== []) {
            throw new \InvalidArgumentException(implode(' ', $errors));
        }

        return new self(
            id: $id !== '' ? $id : self::newId(),
            name: $name,
            host: $host,
            port: $port,
            model: $model,
            group: $group,
            color: $color,
            outlet: $outlet,
            childId: $outlet === null ? null : $childId,
            sortOrder: (int) ($data['sortOrder'] ?? 0),
        );
    }

    public static function isValidHost(string $host): bool
    {
        return filter_var($host, FILTER_VALIDATE_IP) !== false
            || (filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false && preg_match('/^[A-Za-z0-9.\-]{1,253}$/', $host) === 1);
    }

    public function modelEnum(): ?Model
    {
        return Model::parse($this->model);
    }

    public function capabilities(): Capabilities
    {
        return Capabilities::fromModel($this->modelEnum());
    }

    public function with(mixed ...$changes): self
    {
        return new self(...array_merge($this->toArray(), $changes));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'host' => $this->host,
            'port' => $this->port,
            'model' => $this->model,
            'group' => $this->group,
            'color' => $this->color,
            'outlet' => $this->outlet,
            'childId' => $this->childId,
            'sortOrder' => $this->sortOrder,
        ];
    }

    /** Data for the browser (includes model-derived capabilities). */
    public function toPublicArray(): array
    {
        return $this->toArray() + ['capabilities' => $this->capabilities()->toArray()];
    }
}
