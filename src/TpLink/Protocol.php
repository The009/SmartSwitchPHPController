<?php

declare(strict_types=1);

namespace SmartSwitch\TpLink;

/**
 * TP-Link Smart Home Protocol (Kasa "legacy" protocol, TCP/UDP port 9999).
 *
 * Messages are JSON, obfuscated with an autokey XOR cipher (initial key 171).
 * TCP messages are prefixed with a 4 byte big-endian length header; UDP
 * (discovery) messages are not.
 */
final class Protocol
{
    public const int DEFAULT_PORT = 9999;
    private const int INITIAL_KEY = 171;
    private const int JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    public static function encrypt(string $plain): string
    {
        $key = self::INITIAL_KEY;
        $out = '';
        $length = strlen($plain);
        for ($i = 0; $i < $length; $i++) {
            $key ^= ord($plain[$i]);
            $out .= chr($key);
        }
        return $out;
    }

    public static function decrypt(string $cipher): string
    {
        $key = self::INITIAL_KEY;
        $out = '';
        $length = strlen($cipher);
        for ($i = 0; $i < $length; $i++) {
            $byte = ord($cipher[$i]);
            $out .= chr($key ^ $byte);
            $key = $byte;
        }
        return $out;
    }

    /** Encrypts and adds the TCP length header. */
    public static function frame(string $plain): string
    {
        return pack('N', strlen($plain)) . self::encrypt($plain);
    }

    /**
     * Empty parameter arrays must be sent as JSON objects ({}), never as lists ([]).
     *
     * @param array<string, mixed> $request
     */
    public static function encode(array $request): string
    {
        return json_encode(self::objectify($request), self::JSON_FLAGS);
    }

    /** @return array<string, mixed> */
    public static function decode(string $json): array
    {
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new TpLinkException('Device returned invalid JSON: ' . $e->getMessage(), 0, $e);
        }
        if (!is_array($data)) {
            throw new TpLinkException('Device returned an unexpected response.');
        }
        return $data;
    }

    private static function objectify(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if ($value === []) {
            return new \stdClass();
        }
        return array_map(self::objectify(...), $value);
    }
}
