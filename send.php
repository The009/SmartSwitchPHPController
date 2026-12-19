<?php
/*
*   SmartSwitchPHPController Copyright (C) 2018-2026 Mind Crippling Entertainment LLC
*
*   This program is free software: you can redistribute it and/or modify
*   it under the terms of the GNU General Public License as published by
*   the Free Software Foundation, either version 3 of the License, or
*   (at your option) any later version.
*
*   This program is distributed in the hope that it will be useful,
*   but WITHOUT ANY WARRANTY; without even the implied warranty of
*   MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
*   GNU General Public License for more details.
*
*   You should have received a copy of the GNU General Public License
*   along with this program.  If not, see <http://www.gnu.org/licenses/>.
*
*   Please send queries to contact@mce.llc
*/

declare(strict_types=1);

require_once __DIR__ . '/src/bootstrap.php';

use SmartSwitch\Auth;
use SmartSwitch\Device;
use SmartSwitch\DeviceClient;
use SmartSwitch\DeviceService;
use SmartSwitch\Storage\Config;
use SmartSwitch\Storage\DeviceRepository;
use SmartSwitch\Storage\JsonStore;
use SmartSwitch\TpLink\Command\CommandCatalog;
use SmartSwitch\TpLink\Protocol;
use SmartSwitch\TpLink\TpLinkException;
use SmartSwitch\TpLink\Transport;

use const SmartSwitch\APP_ROOT;
use const SmartSwitch\VERSION;

$store = new JsonStore(\SmartSwitch\dataDir());
$config = new Config($store);
$repo = new DeviceRepository($store, APP_ROOT . '/devices.csv');
$catalog = new CommandCatalog();
$transport = new Transport($config->timeout());
$service = new DeviceService($transport, $catalog);

// ── Web fallback (legacy GET compatibility) ─────────────────────────────────
if (PHP_SAPI !== 'cli') {
    header('Content-Type: application/json; charset=utf-8');
    $auth = new Auth($config);
    if (!$auth->isAuthenticated()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Authentication required. Use api.php for authenticated requests.']);
        exit;
    }

    try {
        $group = trim((string) ($_GET['group'] ?? ''));
        $action = trim((string) ($_GET['action'] ?? ''));

        if ($group !== '' && $action !== '') {
            $on = match (strtolower($action)) {
                'on' => true,
                'off' => false,
                default => throw new \InvalidArgumentException("Unsupported group action '{$action}'. Use on or off."),
            };
            $results = $service->setPowerMany($repo->inGroup($group), $on);
            echo json_encode(['ok' => true, 'results' => $results], JSON_UNESCAPED_SLASHES);
            exit;
        }

        $ip = trim((string) ($_GET['ip'] ?? ''));
        $port = (int) ($_GET['port'] ?? Protocol::DEFAULT_PORT);
        $model = trim((string) ($_GET['deviceType'] ?? ''));
        $dimmerValue = isset($_GET['dimmerValue']) ? (int) $_GET['dimmerValue'] : null;
        $rawCommand = (string) ($_GET['rawCommand'] ?? '');

        if ($ip === '' || $action === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Missing ip or action. Prefer api.php for web integrations.']);
            exit;
        }

        $device = Device::fromArray(['name' => $ip, 'host' => $ip, 'port' => $port, 'model' => $model]);
        $result = runLegacyAction($service->client($device), $action, $rawCommand, $dimmerValue);
        echo json_encode(['ok' => true, 'result' => $result], JSON_UNESCAPED_SLASHES);
    } catch (\Throwable $e) {
        http_response_code($e instanceof TpLinkException ? 502 : 400);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// ── CLI mode ────────────────────────────────────────────────────────────────
$args = array_slice($argv, 1);

if ($args === [] || in_array($args[0], ['-h', '--help', 'help'], true)) {
    printHelp();
    exit(0);
}

try {
    $cmd = strtolower($args[0]);

    switch ($cmd) {
        case 'list':
            $devices = $repo->all();
            if ($devices === []) {
                echo "No devices configured.\n";
                exit(0);
            }
            foreach ($devices as $d) {
                $outlet = $d->outlet !== null ? " [outlet #{$d->outlet}]" : '';
                $group = $d->group !== '' ? " ({$d->group})" : '';
                echo sprintf("%-24s %s:%d  %-8s%s%s\n", $d->name, $d->host, $d->port, $d->model ?: '-', $outlet, $group);
            }
            exit(0);

        case 'commands':
            foreach ($catalog->all() as $def) {
                $flag = $def->dangerous ? ' [DANGEROUS]' : '';
                echo sprintf("%-34s %-22s %s%s\n", $def->key, $def->category->label(), $def->label, $flag);
            }
            exit(0);

        case 'discover':
            $broadcast = $args[1] ?? $config->broadcastAddress();
            fwrite(STDERR, "Scanning {$broadcast}...\n");
            $found = $service->discover($broadcast, $config->discoverWait(), $repo->all());
            echo json_encode($found, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
            exit(0);

        case 'status':
            $target = $args[1] ?? 'all';
            $devices = $target === 'all' ? $repo->all() : array_values(array_filter(
                $repo->all(),
                static fn (Device $d): bool => strcasecmp($d->name, $target) === 0 || $d->host === $target || strcasecmp($d->group, $target) === 0,
            ));
            if ($devices === []) {
                fwrite(STDERR, "No matching devices found for '{$target}'.\n");
                exit(1);
            }
            $states = $service->states($devices, true);
            foreach ($devices as $d) {
                $s = $states[$d->id];
                $status = !$s['online'] ? 'OFFLINE' : ($s['on'] ? 'ON' : 'OFF');
                $extra = isset($s['energy']['power']) ? sprintf('  %.1fW', $s['energy']['power']) : '';
                echo sprintf("%-24s %-8s %s%s\n", $d->name, $status, $d->host, $extra);
            }
            exit(0);

        case 'group':
            if (count($args) < 3) {
                throw new \InvalidArgumentException('Usage: php send.php group "<groupName|all>" <on|off>');
            }
            $on = match (strtolower($args[2])) {
                'on' => true,
                'off' => false,
                default => throw new \InvalidArgumentException("Group action must be 'on' or 'off'."),
            };
            $targets = $repo->inGroup($args[1]);
            if ($targets === []) {
                throw new \RuntimeException("No devices found in group '{$args[1]}'.");
            }
            $results = $service->setPowerMany($targets, $on);
            echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
            exit(0);

        case 'call':
            if (count($args) < 3) {
                throw new \InvalidArgumentException('Usage: php send.php call <ip|deviceName> <commandKey> [jsonParams] [--port=9999] [--child=ID]');
            }
            $target = $args[1];
            $commandKey = $args[2];
            $paramsJson = '{}';
            $port = Protocol::DEFAULT_PORT;
            $childId = null;

            foreach (array_slice($args, 3) as $extra) {
                if (str_starts_with($extra, '--port=')) {
                    $port = (int) substr($extra, 7);
                } elseif (str_starts_with($extra, '--child=')) {
                    $childId = substr($extra, 8);
                } else {
                    $paramsJson = $extra;
                }
            }

            $device = findCliDevice($repo, $target, $port);
            $params = json_decode($paramsJson, true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($params)) {
                throw new \InvalidArgumentException('Parameters must be a JSON object.');
            }
            $result = $service->client($device)->call($commandKey, $params, $childId);
            echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
            exit(0);

        default:
            // Legacy positional CLI: php send.php <ip> <port> <action> <model> [value]
            if (count($args) < 3) {
                printHelp();
                exit(1);
            }
            $ip = $args[0];
            $port = (int) $args[1];
            $action = $args[2];
            $model = $args[3] ?? '';
            $extra = $args[4] ?? '';

            $device = Device::fromArray(['name' => $ip, 'host' => $ip, 'port' => $port, 'model' => $model]);
            $dimmer = strtolower($action) === 'dimmeradjust' ? (int) $extra : null;
            $raw = strtolower($action) === 'raw' ? $extra : '';
            $result = runLegacyAction($service->client($device), $action, $raw, $dimmer);
            echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
            exit(0);
    }
} catch (\Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}

/** @return array<string, mixed> */
function runLegacyAction(DeviceClient $client, string $action, string $rawCommand = '', ?int $dimmerValue = null): array
{
    return match (strtolower($action)) {
        'on' => (static function () use ($client): array {
            $client->setPower(true);
            return ['err_code' => 0];
        })(),
        'off' => (static function () use ($client): array {
            $client->setPower(false);
            return ['err_code' => 0];
        })(),
        'sysinfo' => $client->sysinfo(true),
        'ledoff' => $client->call('system.set_led_off', ['off' => 1]),
        'ledon' => $client->call('system.set_led_off', ['off' => 0]),
        'dimmeradjust' => (static function () use ($client, $dimmerValue): array {
            if ($dimmerValue === null) {
                throw new \InvalidArgumentException('Dimmer value (1-100) is required.');
            }
            $client->setBrightness($dimmerValue);
            return ['err_code' => 0];
        })(),
        'raw' => $client->raw($rawCommand),
        default => throw new \InvalidArgumentException("Unknown action '{$action}'. Run 'php send.php commands' to see all supported commands."),
    };
}

function findCliDevice(DeviceRepository $repo, string $target, int $port): Device
{
    foreach ($repo->all() as $d) {
        if (strcasecmp($d->name, $target) === 0 || $d->id === $target || $d->host === $target) {
            return $d;
        }
    }
    return Device::fromArray(['name' => $target, 'host' => $target, 'port' => $port]);
}

function printHelp(): void
{
    $v = VERSION;
    echo <<<HELP
SmartSwitchPHPController CLI v{$v}

Modern commands:
  php send.php list
  php send.php status [deviceName|group|all]
  php send.php discover [broadcastIP]
  php send.php commands
  php send.php group "<groupName|all>" <on|off>
  php send.php call <ip|deviceName> <commandKey> ['{"param":value}'] [--port=9999] [--child=ID]

Legacy commands (backward compatible):
  php send.php <ip> <port> <on|off|sysinfo|ledoff|ledon> [model]
  php send.php <ip> <port> dimmerAdjust HS220 <1-100>
  php send.php <ip> <port> raw <model> '{"system":{"get_sysinfo":{}}}'

HELP;
}
