<?php

declare(strict_types=1);

namespace SmartSwitch\TpLink;

/**
 * Network layer. Uses PHP's built-in stream sockets so the sockets extension
 * is no longer required. Supports many concurrent requests (used for polling
 * and group commands) and UDP broadcast discovery.
 */
final class Transport
{
    private const int MAX_RESPONSE_BYTES = 1_048_576;

    public function __construct(private readonly float $timeout = 2.0)
    {
    }

    /**
     * Sends a single request and returns the decoded response.
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>
     */
    public function request(string $host, int $port, array $request): array
    {
        $result = $this->requestMany(['single' => [$host, $port, $request]])['single'];
        if ($result instanceof TpLinkException) {
            throw $result;
        }
        return $result;
    }

    /**
     * Sends requests to many devices concurrently.
     *
     * @param array<string, array{0: string, 1: int, 2: array<string, mixed>}> $targets key => [host, port, request]
     * @return array<string, array<string, mixed>|TpLinkException> key => decoded response or the error
     */
    public function requestMany(array $targets): array
    {
        $results = [];
        $connections = [];
        $deadline = microtime(true) + $this->timeout;

        foreach ($targets as $key => [$host, $port, $request]) {
            $errno = 0;
            $errstr = '';
            $stream = @stream_socket_client(
                sprintf('tcp://%s:%d', $host, $port),
                $errno,
                $errstr,
                $this->timeout,
                STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT,
            );
            if ($stream === false) {
                $results[$key] = TpLinkException::connection($host, $port, $errstr ?: 'connection failed');
                continue;
            }
            stream_set_blocking($stream, false);
            $connections[$key] = [
                'stream' => $stream,
                'host' => $host,
                'port' => $port,
                'out' => Protocol::frame(Protocol::encode($request)),
                'in' => '',
                'need' => null,
            ];
        }

        $fail = static function (string|int $key, string $reason) use (&$connections, &$results): void {
            $c = $connections[$key];
            fclose($c['stream']);
            $results[$key] = TpLinkException::connection($c['host'], $c['port'], $reason);
            unset($connections[$key]);
        };

        while ($connections !== [] && ($remaining = $deadline - microtime(true)) > 0) {
            $read = $write = $except = [];
            foreach ($connections as $key => $c) {
                if ($c['out'] !== '') {
                    $write[$key] = $c['stream'];
                } else {
                    $read[$key] = $c['stream'];
                }
                $except[$key] = $c['stream'];
            }

            $seconds = (int) $remaining;
            $micro = (int) (($remaining - $seconds) * 1_000_000);
            $ready = @stream_select($read, $write, $except, $seconds, $micro);
            if ($ready === false) {
                break;
            }
            if ($ready === 0) {
                continue;
            }

            foreach (array_keys($except) as $key) {
                if (isset($connections[$key])) {
                    $fail($key, 'connection refused');
                }
            }

            foreach (array_keys($write) as $key) {
                if (!isset($connections[$key])) {
                    continue;
                }
                $c = &$connections[$key];
                $written = @fwrite($c['stream'], $c['out']);
                if ($written === false || ($written === 0 && feof($c['stream']))) {
                    unset($c);
                    $fail($key, 'connection refused');
                    continue;
                }
                $c['out'] = (string) substr($c['out'], $written);
                unset($c);
            }

            foreach (array_keys($read) as $key) {
                if (!isset($connections[$key])) {
                    continue;
                }
                $c = &$connections[$key];
                $chunk = @fread($c['stream'], 65536);
                if ($chunk === false || ($chunk === '' && feof($c['stream']))) {
                    unset($c);
                    $fail($key, 'connection closed by device');
                    continue;
                }
                $c['in'] .= $chunk;
                if ($c['need'] === null && strlen($c['in']) >= 4) {
                    $c['need'] = unpack('N', substr($c['in'], 0, 4))[1];
                    if ($c['need'] > self::MAX_RESPONSE_BYTES) {
                        unset($c);
                        $fail($key, 'response too large');
                        continue;
                    }
                }
                if ($c['need'] !== null && strlen($c['in']) - 4 >= $c['need']) {
                    $payload = substr($c['in'], 4, $c['need']);
                    fclose($c['stream']);
                    unset($c);
                    unset($connections[$key]);
                    try {
                        $results[$key] = Protocol::decode(Protocol::decrypt($payload));
                    } catch (TpLinkException $e) {
                        $results[$key] = $e;
                    }
                    continue;
                }
                unset($c);
            }
        }

        foreach (array_keys($connections) as $key) {
            $fail($key, sprintf('timed out after %.1fs', $this->timeout));
        }

        // Preserve the caller's ordering.
        return array_replace(array_intersect_key(array_flip(array_keys($targets)), $results), $results);
    }

    /**
     * Broadcasts a UDP request and collects every answer until $wait seconds have passed.
     *
     * @param array<string, mixed> $request
     * @return array<string, array<string, mixed>> ip => decoded response
     */
    public function broadcast(string $address, int $port, array $request, float $wait): array
    {
        $context = stream_context_create(['socket' => ['so_broadcast' => true]]);
        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_server('udp://0.0.0.0:0', $errno, $errstr, STREAM_SERVER_BIND, $context);
        if ($socket === false) {
            throw new TpLinkException('Unable to open a UDP socket for discovery: ' . $errstr);
        }

        $payload = Protocol::encrypt(Protocol::encode($request));
        $sent = false;
        for ($i = 0; $i < 3; $i++) {
            $sent = (@stream_socket_sendto($socket, $payload, 0, sprintf('%s:%d', $address, $port)) > 0) || $sent;
        }
        if (!$sent) {
            fclose($socket);
            throw new TpLinkException("Unable to send a discovery broadcast to {$address}. Check the broadcast address in Settings.");
        }

        stream_set_blocking($socket, false);
        $found = [];
        $deadline = microtime(true) + $wait;
        while (($remaining = $deadline - microtime(true)) > 0) {
            $read = [$socket];
            $write = $except = null;
            $seconds = (int) $remaining;
            $ready = @stream_select($read, $write, $except, $seconds, (int) (($remaining - $seconds) * 1_000_000));
            if ($ready === false) {
                break;
            }
            if ($ready === 0) {
                continue;
            }
            $peer = '';
            $data = @stream_socket_recvfrom($socket, 65535, 0, $peer);
            if (!is_string($data) || $data === '' || $peer === '') {
                continue;
            }
            $ip = substr($peer, 0, (int) strrpos($peer, ':'));
            try {
                $found[$ip] = Protocol::decode(Protocol::decrypt($data));
            } catch (TpLinkException) {
                // Not a TP-Link device (or a malformed answer); ignore it.
            }
        }
        fclose($socket);
        return $found;
    }
}
