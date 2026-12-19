<?php

declare(strict_types=1);

namespace SmartSwitch\Storage;

/**
 * Application settings stored in data/config.json.
 */
final class Config
{
    private const string FILE = 'config.json';

    /** @var array<string, mixed>|null */
    private ?array $data = null;

    public function __construct(private readonly JsonStore $store)
    {
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }
        $defaults = [
            'pollInterval' => 10,          // seconds (0 = manual only)
            'timeout' => 2.0,              // socket timeout in seconds
            'broadcastAddress' => '255.255.255.255',
            'discoverWait' => 2.0,         // UDP discovery wait in seconds
            'authEnabled' => false,
            'passwordHash' => '',
        ];
        return $this->data = array_merge($defaults, $this->store->read(self::FILE));
    }

    public function pollInterval(): int
    {
        return max(0, min(300, (int) $this->all()['pollInterval']));
    }

    public function timeout(): float
    {
        return max(0.5, min(15.0, (float) $this->all()['timeout']));
    }

    public function broadcastAddress(): string
    {
        $addr = trim((string) $this->all()['broadcastAddress']);
        return filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? $addr : '255.255.255.255';
    }

    public function discoverWait(): float
    {
        return max(0.5, min(10.0, (float) $this->all()['discoverWait']));
    }

    public function authEnabled(): bool
    {
        return (bool) $this->all()['authEnabled'] && $this->passwordHash() !== '';
    }

    public function passwordHash(): string
    {
        return (string) $this->all()['passwordHash'];
    }

    /**
     * Public settings safe to send to the browser (never includes passwordHash).
     *
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'pollInterval' => $this->pollInterval(),
            'timeout' => $this->timeout(),
            'broadcastAddress' => $this->broadcastAddress(),
            'discoverWait' => $this->discoverWait(),
            'authEnabled' => $this->authEnabled(),
        ];
    }

    /**
     * @param array<string, mixed> $changes
     * @throws \InvalidArgumentException
     */
    public function save(array $changes): void
    {
        $this->data = null;
        $this->store->update(self::FILE, function (array $current) use ($changes): array {
            $next = array_merge($this->all(), $current);

            if (array_key_exists('pollInterval', $changes)) {
                $val = filter_var($changes['pollInterval'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 300]]);
                if ($val === false) {
                    throw new \InvalidArgumentException('Poll interval must be between 0 and 300 seconds.');
                }
                $next['pollInterval'] = $val;
            }

            if (array_key_exists('timeout', $changes)) {
                $val = filter_var($changes['timeout'], FILTER_VALIDATE_FLOAT);
                if ($val === false || $val < 0.5 || $val > 15.0) {
                    throw new \InvalidArgumentException('Timeout must be between 0.5 and 15 seconds.');
                }
                $next['timeout'] = round($val, 1);
            }

            if (array_key_exists('broadcastAddress', $changes)) {
                $addr = trim((string) $changes['broadcastAddress']);
                if (filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
                    throw new \InvalidArgumentException('Broadcast address must be a valid IPv4 address (e.g. 255.255.255.255 or 192.168.1.255).');
                }
                $next['broadcastAddress'] = $addr;
            }

            if (array_key_exists('discoverWait', $changes)) {
                $val = filter_var($changes['discoverWait'], FILTER_VALIDATE_FLOAT);
                if ($val === false || $val < 0.5 || $val > 10.0) {
                    throw new \InvalidArgumentException('Discovery wait must be between 0.5 and 10 seconds.');
                }
                $next['discoverWait'] = round($val, 1);
            }

            if (array_key_exists('authEnabled', $changes)) {
                $next['authEnabled'] = (bool) $changes['authEnabled'];
            }

            if (array_key_exists('passwordHash', $changes)) {
                $next['passwordHash'] = (string) $changes['passwordHash'];
            }

            return [$next, null];
        });
        $this->data = null;
    }
}
