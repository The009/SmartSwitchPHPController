<?php
/*
*   SmartSwitchPHPController Copyright (C) 2018-2026 Mind Crippling Entertainment LLC
*   Licensed under GPL-3.0-or-later.
*/

declare(strict_types=1);

// Prevent PHP warnings/notices from corrupting JSON responses
ini_set('display_errors', '0');
ob_start();

require_once __DIR__ . '/src/bootstrap.php';

use SmartSwitch\Auth;
use SmartSwitch\Device;
use SmartSwitch\DeviceService;
use SmartSwitch\Storage\Config;
use SmartSwitch\Storage\DeviceRepository;
use SmartSwitch\Storage\JsonStore;
use SmartSwitch\TpLink\Command\CommandCatalog;
use SmartSwitch\TpLink\Model;
use SmartSwitch\TpLink\TpLinkException;
use SmartSwitch\TpLink\Transport;

use const SmartSwitch\APP_ROOT;
use const SmartSwitch\VERSION;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$store = new JsonStore(\SmartSwitch\dataDir());
$config = new Config($store);
$auth = new Auth($config);
$repo = new DeviceRepository($store, APP_ROOT . '/devices.csv');
$catalog = new CommandCatalog();
$transport = new Transport($config->timeout());
$service = new DeviceService($transport, $catalog);

$action = (string) ($_GET['action'] ?? '');
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

$respond = static function (array $payload, int $status = 200): never {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
};

$readJson = static function (): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return $_POST;
    }
    try {
        $decoded = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        return is_array($decoded) ? $decoded : [];
    } catch (\JsonException) {
        throw new \InvalidArgumentException('Invalid JSON request body.');
    }
};

$requirePost = static function () use ($method, $auth, $respond): void {
    if ($method !== 'POST') {
        $respond(['ok' => false, 'error' => 'Method not allowed.'], 405);
    }
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? null);
    if (!$auth->verifyCsrf(is_string($token) ? $token : null)) {
        $respond(['ok' => false, 'error' => 'Invalid or expired security token. Please reload the page.'], 403);
    }
};

$requireDevice = static function (string $id) use ($repo, $respond): Device {
    $device = $repo->find($id);
    if ($device === null) {
        $respond(['ok' => false, 'error' => 'Device not found.'], 404);
    }
    return $device;
};

try {
    // Public auth actions
    if ($action === 'login') {
        $requirePost();
        $body = $readJson();
        $auth->login((string) ($body['password'] ?? ''));
        $respond(['ok' => true, 'data' => ['authenticated' => true, 'csrf' => $auth->csrfToken()]]);
    }

    if ($action === 'logout') {
        $requirePost();
        $auth->logout();
        $respond(['ok' => true, 'data' => ['authenticated' => false]]);
    }

    // All other endpoints require authentication when enabled
    if (!$auth->isAuthenticated()) {
        $respond(['ok' => false, 'error' => 'Authentication required.'], 401);
    }

    switch ($action) {
        case 'init':
            $respond([
                'ok' => true,
                'data' => [
                    'version' => VERSION,
                    'config' => $config->toPublicArray(),
                    'models' => Model::grouped(),
                    'devices' => array_map(static fn (Device $d): array => $d->toPublicArray(), $repo->all()),
                    'groups' => $repo->groups(),
                    'commands' => array_values(array_map(static fn ($c): array => $c->toArray(), $catalog->all())),
                ],
            ]);

        case 'states':
            $withEnergy = ($_GET['energy'] ?? '1') !== '0';
            $respond([
                'ok' => true,
                'data' => ['states' => $service->states($repo->all(), $withEnergy)],
            ]);

        case 'device_state':
            $device = $requireDevice((string) ($_GET['id'] ?? ''));
            $state = $service->client($device)->state(true);
            $respond(['ok' => true, 'data' => ['state' => $state]]);

        case 'energy':
            $device = $requireDevice((string) ($_GET['id'] ?? ''));
            $year = filter_var($_GET['year'] ?? date('Y'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]) ?: (int) date('Y');
            $month = filter_var($_GET['month'] ?? date('n'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]) ?: (int) date('n');
            $childId = isset($_GET['childId']) && $_GET['childId'] !== '' ? (string) $_GET['childId'] : null;
            $data = $service->client($device)->energy($childId, $year, $month);
            $respond(['ok' => true, 'data' => $data]);

        case 'commands':
            $device = $requireDevice((string) ($_GET['id'] ?? ''));
            $client = $service->client($device);
            try {
                $client->sysinfo();
            } catch (TpLinkException) {
                // Fall back to model-based capabilities if offline
            }
            $caps = $client->capabilities();
            $commands = array_map(static fn ($c): array => $c->toArray(), $catalog->supportedBy($caps));
            $respond(['ok' => true, 'data' => ['capabilities' => $caps->toArray(), 'commands' => $commands]]);

        case 'discover':
            $broadcast = isset($_GET['broadcast']) && filter_var($_GET['broadcast'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
                ? (string) $_GET['broadcast']
                : $config->broadcastAddress();
            $found = $service->discover($broadcast, $config->discoverWait(), $repo->all());
            $respond(['ok' => true, 'data' => ['found' => $found, 'broadcast' => $broadcast]]);

        case 'export':
            header('Content-Disposition: attachment; filename="devices.json"');
            echo json_encode($repo->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            exit;

        case 'device_save':
            $requirePost();
            $body = $readJson();
            $existing = isset($body['id']) && $body['id'] !== '' ? $repo->find((string) $body['id']) : null;
            if ($existing !== null) {
                $body['sortOrder'] = $existing->sortOrder;
                if (($body['outlet'] ?? null) === $existing->outlet && ($body['host'] ?? '') === $existing->host) {
                    $body['childId'] = $existing->childId;
                }
            }
            $saved = $repo->save(Device::fromArray($body));
            $respond([
                'ok' => true,
                'data' => ['device' => $saved->toPublicArray(), 'groups' => $repo->groups()],
            ]);

        case 'device_delete':
            $requirePost();
            $body = $readJson();
            $id = (string) ($body['id'] ?? '');
            $deleted = $repo->delete($id);
            if (!$deleted) {
                $respond(['ok' => false, 'error' => 'Device not found.'], 404);
            }
            $respond(['ok' => true, 'data' => ['deleted' => true, 'groups' => $repo->groups()]]);

        case 'device_reorder':
            $requirePost();
            $body = $readJson();
            $ids = array_values(array_filter(array_map('strval', (array) ($body['ids'] ?? []))));
            $repo->reorder($ids);
            $respond(['ok' => true, 'data' => ['reordered' => true]]);

        case 'device_import':
            $requirePost();
            $body = $readJson();
            $items = is_array($body['devices'] ?? null) ? $body['devices'] : [];
            if ($items === []) {
                throw new \InvalidArgumentException('No devices provided for import.');
            }
            $imported = 0;
            foreach ($items as $row) {
                if (!is_array($row)) {
                    continue;
                }
                unset($row['id']);
                $repo->save(Device::fromArray($row));
                $imported++;
            }
            $respond([
                'ok' => true,
                'data' => [
                    'imported' => $imported,
                    'devices' => array_map(static fn (Device $d): array => $d->toPublicArray(), $repo->all()),
                    'groups' => $repo->groups(),
                ],
            ]);

        case 'power':
            $requirePost();
            $body = $readJson();
            $device = $requireDevice((string) ($body['id'] ?? ''));
            $on = filter_var($body['on'] ?? false, FILTER_VALIDATE_BOOL);
            $childId = isset($body['childId']) && $body['childId'] !== '' ? (string) $body['childId'] : null;
            $client = $service->client($device);
            $client->setPower($on, $childId);
            $state = $client->state(true);
            $respond(['ok' => true, 'data' => ['state' => $state]]);

        case 'group_power':
            $requirePost();
            $body = $readJson();
            $group = trim((string) ($body['group'] ?? 'all'));
            $on = filter_var($body['on'] ?? false, FILTER_VALIDATE_BOOL);
            $targets = $repo->inGroup($group);
            if ($targets === []) {
                $respond(['ok' => false, 'error' => 'No devices in this group.'], 404);
            }
            $results = $service->setPowerMany($targets, $on);
            $states = $service->states($targets, true);
            $respond(['ok' => true, 'data' => ['results' => $results, 'states' => $states]]);

        case 'brightness':
            $requirePost();
            $body = $readJson();
            $device = $requireDevice((string) ($body['id'] ?? ''));
            $brightness = (int) ($body['brightness'] ?? 50);
            $client = $service->client($device);
            $client->setBrightness($brightness);
            $state = $client->state(true);
            $respond(['ok' => true, 'data' => ['state' => $state]]);

        case 'light':
            $requirePost();
            $body = $readJson();
            $device = $requireDevice((string) ($body['id'] ?? ''));
            $params = is_array($body['params'] ?? null) ? $body['params'] : [];
            $client = $service->client($device);
            $client->setLight($params);
            $state = $client->state(true);
            $respond(['ok' => true, 'data' => ['state' => $state]]);

        case 'command':
            $requirePost();
            $body = $readJson();
            $device = $requireDevice((string) ($body['id'] ?? ''));
            $key = (string) ($body['command'] ?? '');
            $def = $catalog->find($key);
            if ($def === null) {
                throw new \InvalidArgumentException("Unknown command '{$key}'.");
            }
            if ($def->dangerous && !filter_var($body['confirm'] ?? false, FILTER_VALIDATE_BOOL)) {
                throw new \InvalidArgumentException('This command is marked dangerous and requires explicit confirmation.');
            }
            $params = is_array($body['params'] ?? null) ? $body['params'] : [];
            $childId = isset($body['childId']) && $body['childId'] !== '' ? (string) $body['childId'] : null;
            $result = $service->client($device)->call($key, $params, $childId);
            $respond(['ok' => true, 'data' => ['result' => $result]]);

        case 'raw':
            $requirePost();
            $body = $readJson();
            if (!filter_var($body['confirm'] ?? false, FILTER_VALIDATE_BOOL)) {
                throw new \InvalidArgumentException('Raw commands require confirmation.');
            }
            $device = $requireDevice((string) ($body['id'] ?? ''));
            $result = $service->client($device)->raw((string) ($body['json'] ?? ''));
            $respond(['ok' => true, 'data' => ['result' => $result]]);

        case 'settings_save':
            $requirePost();
            $body = $readJson();
            $config->save(array_intersect_key($body, array_flip(['pollInterval', 'timeout', 'broadcastAddress', 'discoverWait'])));
            $respond(['ok' => true, 'data' => ['config' => $config->toPublicArray()]]);

        case 'auth_password':
            $requirePost();
            $body = $readJson();
            $auth->setPassword(
                (string) ($body['newPassword'] ?? ''),
                isset($body['currentPassword']) ? (string) $body['currentPassword'] : null,
            );
            $respond(['ok' => true, 'data' => ['authEnabled' => true]]);

        case 'auth_disable':
            $requirePost();
            $body = $readJson();
            $auth->disableAuth((string) ($body['currentPassword'] ?? ''));
            $respond(['ok' => true, 'data' => ['authEnabled' => false]]);

        default:
            $respond(['ok' => false, 'error' => 'Unknown API action.'], 404);
    }
} catch (\InvalidArgumentException $e) {
    $respond(['ok' => false, 'error' => $e->getMessage()], 400);
} catch (TpLinkException $e) {
    $respond(['ok' => false, 'error' => $e->getMessage()], 502);
} catch (\RuntimeException $e) {
    $respond(['ok' => false, 'error' => $e->getMessage()], 400);
} catch (\Throwable $e) {
    $respond(['ok' => false, 'error' => 'Server error: ' . $e->getMessage()], 500);
}
