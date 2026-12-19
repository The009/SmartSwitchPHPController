# SmartSwitchPHPController v2

A modern PHP 8.4+ web dashboard, JSON API, and CLI for controlling TP-Link Kasa smart plugs, wall switches, dimmers, power strips, and smart bulbs directly over the local network (port 9999).

> **No `ext-sockets` required** — uses PHP's built-in stream sockets with concurrent non-blocking I/O for fast polling and group switching.

## Requirements

- **PHP 8.4 or newer** (standard CLI / web server; no third-party PHP packages or `php_sockets` needed)
- A writable `data/` directory (or set the `SSPC_DATA_DIR` environment variable to store `devices.json` and `config.json` outside the web root)

## Features

- **Modern Web Dashboard** (Bootstrap 5.3.9, Bootstrap Icons, jQuery 4.1.0, jQuery Validation 1.22.1, Chart.js 4.6.3, SortableJS 1.15.7)
  - Light switch buttons turn **black when OFF** and **green when ON**
  - Light & dark mode toggle
  - Drag-and-drop card reordering
  - Auto-refresh polling with pause/resume and tab-visibility awareness
  - Group controls (`All Devices` + custom groups) and live search/filtering
  - Add, edit, delete, export, and import devices in the browser (`data/devices.json`, with automatic one-time import from legacy `devices.csv`)
  - **UDP Network Discovery** ("Scan Network" button) with one-click Add and Add All Outlets for power strips
  - **Optional Web UI Password Protection** (bcrypt/argon2 via `password_hash`, CSRF protection, and login rate-limiting)
- **Full TP-Link Kasa Device Support**
  - Smart Plugs: HS100, HS103, HS105, KP100, KP105, KP401, EP10
  - Energy-Monitoring Plugs: HS110, KP115, KP125 (realtime W/V/A/kWh + daily & monthly Chart.js graphs)
  - Wall Switches: HS200, HS210
  - Dimmers: HS220, KS230, KP405, ES20M (brightness slider, fade & gentle times, button actions)
  - Multi-Outlet Strips: HS107, HS300, KP200, KP303, KP400, EP40 (per-outlet control & stats)
  - Smart Bulbs & Light Strips: KL50/60/110/120/125/130/135, LB100/110/120/130, KL400L5/420L5/430 (brightness, color temperature, hue/saturation, presets)
- **All TP-Link Smart Home Protocol Commands (71 commands)**
  - Friendly GUI editors for **Schedules**, **Countdown Timers**, and **Away Mode (Anti-Theft)**
  - Categorized command runner for Time, Cloud, Wi-Fi Scan, Dimmer Parameters, Runtime Stats, and more
  - **Advanced** tab for dangerous commands (Reboot, Factory Reset, Firmware Download/Flash, Wi-Fi Join, Cloud Bind/Unbind, Calibration, MAC/DeviceID/HWID, Erase Stats, Raw JSON) gated by explicit confirmation dialogs

## Configuration

Devices are stored in `data/devices.json` and settings in `data/config.json`.
If `data/devices.json` does not exist yet and a legacy `devices.csv` file is present in the project root, it is imported automatically on first run.

## CLI Usage (`send.php`)

### Modern CLI commands

```bash
# List configured devices
php send.php list

# Check live status (all devices, a group, or a single device name/IP)
php send.php status
php send.php status "Living Room Lights"

# Scan the local network for Kasa devices
php send.php discover
php send.php discover 192.168.1.255

# List all 71 supported TP-Link protocol commands
php send.php commands

# Switch a group or all devices
php send.php group "Living Room Lights" on
php send.php group all off

# Run any catalog command by IP or configured device name
php send.php call "Office Light" system.get_sysinfo
php send.php call 10.0.0.181 system.set_led_off '{"off":1}'
php send.php call 10.0.0.123 dimmer.set_brightness '{"brightness":75}'
php send.php call 10.0.0.150 emeter.get_realtime --child=8006...01
```

### Legacy CLI commands (backward compatible)

```bash
php send.php "10.0.0.178" "9999" "On" "HS200"
php send.php "10.0.0.178" "9999" "Off" "HS200"
php send.php "10.0.0.123" "9999" "dimmerAdjust" "HS220" "100"
php send.php "10.0.0.178" "9999" "raw" "HS105" '{"system":{"get_sysinfo":{}}}'
```

## License

Licensed under the [GNU General Public License v3.0](LICENSE).
