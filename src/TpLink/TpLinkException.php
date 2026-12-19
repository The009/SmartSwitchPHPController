<?php

declare(strict_types=1);

namespace SmartSwitch\TpLink;

/**
 * Base exception for anything that goes wrong while talking to a device.
 */
class TpLinkException extends \RuntimeException
{
    /** Thrown when a TCP/UDP connection could not be established or was dropped. */
    public static function connection(string $host, int $port, string $reason): self
    {
        return new self(sprintf('Could not reach %s:%d - %s', $host, $port, $reason));
    }

    /** Thrown when the device answers with a non-zero err_code. */
    public static function device(string $module, string $method, int $code, string $message): self
    {
        return new self(sprintf('Device rejected %s.%s (err_code %d): %s', $module, $method, $code, $message ?: 'unknown error'), $code);
    }
}
