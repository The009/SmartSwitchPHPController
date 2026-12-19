<?php

declare(strict_types=1);

namespace SmartSwitch\Storage;

/**
 * Tiny JSON file store with exclusive locking and atomic writes.
 */
final class JsonStore
{
    public function __construct(private readonly string $directory)
    {
    }

    public function path(string $name): string
    {
        return $this->directory . DIRECTORY_SEPARATOR . $name;
    }

    public function exists(string $name): bool
    {
        return is_file($this->path($name));
    }

    /** @return array<mixed> */
    public function read(string $name): array
    {
        $file = $this->path($name);
        if (!is_file($file)) {
            return [];
        }
        $json = file_get_contents($file);
        if ($json === false || trim($json) === '') {
            return [];
        }
        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException("{$name} is corrupt: {$e->getMessage()}", 0, $e);
        }
        return is_array($data) ? $data : [];
    }

    /** @param array<mixed> $data */
    public function write(string $name, array $data): void
    {
        $this->ensureDirectory();
        $file = $this->path($name);
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            throw new \RuntimeException("Unable to write {$tmp}. Check that the data directory is writable by the web server.");
        }
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            throw new \RuntimeException("Unable to replace {$file}.");
        }
    }

    /**
     * Read-modify-write under an exclusive lock.
     *
     * @template T
     * @param callable(array<mixed>): array{0: array<mixed>, 1: T} $mutator returns [newData, result]
     * @return T
     */
    public function update(string $name, callable $mutator): mixed
    {
        $this->ensureDirectory();
        $lock = @fopen($this->path($name . '.lock'), 'c');
        if ($lock === false) {
            throw new \RuntimeException('Unable to create a lock file in the data directory.');
        }
        try {
            flock($lock, LOCK_EX);
            [$data, $result] = $mutator($this->read($name));
            $this->write($name, $data);
            return $result;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0770, true) && !is_dir($this->directory)) {
            throw new \RuntimeException("Unable to create data directory {$this->directory}.");
        }
        $htaccess = $this->directory . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Require all denied\n");
        }
    }
}
