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

namespace SmartSwitch;

// Kept syntax-simple on purpose so older PHP versions can show this message.
if (PHP_VERSION_ID < 80400) {
    $message = 'SmartSwitchPHPController requires PHP 8.4 or newer. You are running PHP ' . PHP_VERSION . '.';
    if (PHP_SAPI !== 'cli') {
        http_response_code(500);
    }
    exit($message . PHP_EOL);
}

const VERSION = '2.0.0';
const APP_ROOT = __DIR__ . '/..';

spl_autoload_register(static function (string $class): void {
    $prefix = __NAMESPACE__ . '\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

/**
 * HTML-escape a value for safe output in templates.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

/**
 * Directory holding devices.json / config.json. Override with the SSPC_DATA_DIR
 * environment variable to keep data outside of the web root.
 */
function dataDir(): string
{
    $dir = getenv('SSPC_DATA_DIR');
    return is_string($dir) && $dir !== '' ? rtrim($dir, '/\\') : APP_ROOT . '/data';
}
