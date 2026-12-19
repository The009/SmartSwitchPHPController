<?php

declare(strict_types=1);

namespace SmartSwitch\TpLink;

use SmartSwitch\TpLink\Command\Module;

/**
 * Builders for the common requests and a helper to unwrap responses.
 */
final class Requests
{
    /** @return array<string, mixed> */
    public static function sysinfo(?Capabilities $caps = null, bool $withEnergy = false): array
    {
        $request = ['system' => ['get_sysinfo' => []]];
        if ($withEnergy && $caps !== null && $caps->energy) {
            $request[Module::Emeter->wireName($caps, 'get_realtime')] = ['get_realtime' => []];
        }
        return $request;
    }

    /** @return array<string, mixed> */
    public static function power(Capabilities $caps, bool $on, ?string $childId = null): array
    {
        if ($caps->isBulb()) {
            return self::light($caps, ['on_off' => $on ? 1 : 0, 'ignore_default' => 1]);
        }
        $request = ['system' => ['set_relay_state' => ['state' => $on ? 1 : 0]]];
        if ($childId !== null && $childId !== '') {
            $request = ['context' => ['child_ids' => [$childId]]] + $request;
        }
        return $request;
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function light(Capabilities $caps, array $params): array
    {
        return [
            Module::Light->wireName($caps, 'transition_light_state') => [
                Module::Light->wireMethod($caps, 'transition_light_state') => $params,
            ],
        ];
    }

    /**
     * Extracts module.method from a response and throws when the device reports an error.
     *
     * @param array<string, mixed> $response
     * @return array<string, mixed>
     */
    public static function result(array $response, string $module, string $method): array
    {
        $moduleResult = $response[$module] ?? null;
        if (!is_array($moduleResult)) {
            throw new TpLinkException("Device did not answer {$module}.{$method}.");
        }
        $result = $moduleResult[$method] ?? null;
        if (!is_array($result)) {
            // Module-level error, e.g. {"emeter":{"err_code":-1,"err_msg":"module not support"}}
            $code = (int) ($moduleResult['err_code'] ?? -1);
            throw TpLinkException::device($module, $method, $code, (string) ($moduleResult['err_msg'] ?? 'not supported'));
        }
        $code = (int) ($result['err_code'] ?? 0);
        if ($code !== 0) {
            throw TpLinkException::device($module, $method, $code, (string) ($result['err_msg'] ?? ''));
        }
        return $result;
    }

    /**
     * Like result() but returns null instead of throwing.
     *
     * @param array<string, mixed> $response
     * @return array<string, mixed>|null
     */
    public static function tryResult(array $response, string $module, string $method): ?array
    {
        try {
            return self::result($response, $module, $method);
        } catch (TpLinkException) {
            return null;
        }
    }
}
