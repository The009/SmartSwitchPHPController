<?php

declare(strict_types=1);

namespace SmartSwitch\TpLink\Command;

/**
 * Every known command of the TP-Link Smart Home (Kasa legacy) protocol.
 *
 * Sources: softScheck "tplink-smartplug" reverse engineering notes and the
 * python-kasa project. Commands are filtered per device using Capabilities.
 */
final class CommandCatalog
{
    /** @var array<string, CommandDefinition>|null */
    private ?array $commands = null;

    /** @return array<string, CommandDefinition> */
    public function all(): array
    {
        return $this->commands ??= $this->build();
    }

    public function find(string $key): ?CommandDefinition
    {
        return $this->all()[$key] ?? null;
    }

    /** @return list<CommandDefinition> */
    public function supportedBy(\SmartSwitch\TpLink\Capabilities $caps): array
    {
        return array_values(array_filter($this->all(), static fn (CommandDefinition $c): bool => $c->supports($caps)));
    }

    /** @return array<string, CommandDefinition> */
    private function build(): array
    {
        $year = (int) date('Y');
        $month = (int) date('n');

        $yearField = new Field('year', 'Year', FieldType::Int, $year, min: 2000, max: 2100);
        $monthField = new Field('month', 'Month', FieldType::Int, $month, min: 1, max: 12);
        $delayField = new Field('delay', 'Delay (seconds)', FieldType::Int, 1, min: 0, max: 3600);
        $ruleId = new Field('id', 'Rule ID', help: 'Use "Get rules" to find rule IDs.');
        $onOff = [1 => 'Turn on', 0 => 'Turn off'];
        $actionModes = ['none' => 'None', 'instant_on_off' => 'Instant on/off', 'gentle_on_off' => 'Gentle on/off', 'customize_preset' => 'Preset'];
        $wday = 'wday = [Sun, Mon, Tue, Wed, Thu, Fri, Sat] (1 = active); smin/emin = minutes after midnight; stime_opt/etime_opt: 0 = time, 1 = sunrise, 2 = sunset, -1 = none; sact: 1 = on, 0 = off.';

        $scheduleRule = [
            'stime_opt' => 0, 'wday' => [0, 1, 1, 1, 1, 1, 0], 'smin' => 420, 'enable' => 1, 'repeat' => 1,
            'etime_opt' => -1, 'name' => 'Weekday morning', 'eact' => -1, 'month' => 0, 'sact' => 1,
            'year' => 0, 'longitude' => 0, 'day' => 0, 'force' => 0, 'latitude' => 0, 'emin' => 0,
        ];
        $awayRule = [
            'stime_opt' => 0, 'wday' => [1, 1, 1, 1, 1, 1, 1], 'smin' => 1080, 'enable' => 1, 'frequency' => 5,
            'repeat' => 1, 'etime_opt' => 0, 'duration' => 2, 'emin' => 1380, 'lastfor' => 1, 'name' => 'Away evenings',
        ];

        $C = static fn (string $key, string $label, Category $category, string $description = '', array $fields = [], bool $dangerous = false, Requirement $requires = Requirement::Any, bool $childAware = false, bool $json = false): CommandDefinition
            => new CommandDefinition(
                key: $key,
                module: Module::from(explode('.', $key, 2)[0]),
                method: explode('.', $key, 2)[1],
                label: $label,
                category: $category,
                description: $description,
                fields: $fields,
                dangerous: $dangerous,
                requires: $requires,
                childAware: $childAware,
                paramsFromJson: $json,
            );

        $list = [
            // ── Information ─────────────────────────────────────────────
            $C('system.get_sysinfo', 'Get system info', Category::Info, 'Model, firmware, MAC, relay state, signal strength and more.'),

            // ── Power ───────────────────────────────────────────────────
            $C('system.set_relay_state', 'Set relay (on/off)', Category::Power, 'Switch the relay on or off.', [
                new Field('state', 'State', FieldType::Select, 1, options: [1 => 'On', 0 => 'Off']),
            ], requires: Requirement::Relay, childAware: true),

            // ── Lighting & dimmer ───────────────────────────────────────
            $C('dimmer.set_brightness', 'Set brightness', Category::Lighting, 'Dimmer brightness in percent.', [
                new Field('brightness', 'Brightness %', FieldType::Int, 50, min: 1, max: 100),
            ], requires: Requirement::Dimmer),
            $C('dimmer.set_dimmer_transition', 'Fade to brightness', Category::Lighting, 'Fade to a brightness over a duration.', [
                new Field('brightness', 'Brightness %', FieldType::Int, 50, min: 1, max: 100),
                new Field('duration', 'Duration (ms)', FieldType::Int, 1000, min: 0, max: 60000),
            ], requires: Requirement::Dimmer),
            $C('dimmer.set_switch_state', 'Set dimmer switch state', Category::Lighting, 'Dimmer-native on/off.', [
                new Field('state', 'State', FieldType::Select, 1, options: [1 => 'On', 0 => 'Off']),
            ], requires: Requirement::Dimmer),
            $C('dimmer.get_dimmer_parameters', 'Get dimmer parameters', Category::Lighting, 'Fade times, gentle times, min threshold, button actions.', requires: Requirement::Dimmer),
            $C('dimmer.set_fade_on_time', 'Set fade-on time', Category::Lighting, '', [
                new Field('fadeTime', 'Fade time (ms)', FieldType::Int, 1000, min: 0, max: 60000),
            ], requires: Requirement::Dimmer),
            $C('dimmer.set_fade_off_time', 'Set fade-off time', Category::Lighting, '', [
                new Field('fadeTime', 'Fade time (ms)', FieldType::Int, 1000, min: 0, max: 60000),
            ], requires: Requirement::Dimmer),
            $C('dimmer.set_gentle_on_time', 'Set gentle-on time', Category::Lighting, '', [
                new Field('duration', 'Duration (ms)', FieldType::Int, 3000, min: 0, max: 120000),
            ], requires: Requirement::Dimmer),
            $C('dimmer.set_gentle_off_time', 'Set gentle-off time', Category::Lighting, '', [
                new Field('duration', 'Duration (ms)', FieldType::Int, 10000, min: 0, max: 120000),
            ], requires: Requirement::Dimmer),
            $C('dimmer.set_double_click_action', 'Set double-click action', Category::Lighting, '', [
                new Field('mode', 'Action', FieldType::Select, 'none', options: $actionModes),
                new Field('index', 'Preset index', FieldType::Int, required: false, min: 0, max: 3),
            ], requires: Requirement::Dimmer),
            $C('dimmer.set_long_press_action', 'Set long-press action', Category::Lighting, '', [
                new Field('mode', 'Action', FieldType::Select, 'none', options: $actionModes),
                new Field('index', 'Preset index', FieldType::Int, required: false, min: 0, max: 3),
            ], requires: Requirement::Dimmer),
            $C('light.get_light_state', 'Get light state', Category::Lighting, '', requires: Requirement::Bulb),
            $C('light.get_light_details', 'Get light details', Category::Lighting, 'Lamp wattage, color rendering index, lumens...', requires: Requirement::Bulb),
            $C('light.get_default_behavior', 'Get power-on behavior', Category::Lighting, '', requires: Requirement::Bulb),
            $C('light.transition_light_state', 'Set light state', Category::Lighting, 'Leave fields blank to keep their current value. color_temp 0 = use hue/saturation.', [
                new Field('on_off', 'Power', FieldType::Select, required: false, options: [1 => 'On', 0 => 'Off']),
                new Field('brightness', 'Brightness %', FieldType::Int, required: false, min: 0, max: 100),
                new Field('hue', 'Hue (0-360)', FieldType::Int, required: false, min: 0, max: 360),
                new Field('saturation', 'Saturation %', FieldType::Int, required: false, min: 0, max: 100),
                new Field('color_temp', 'Color temperature (K)', FieldType::Int, required: false, min: 0, max: 9000),
                new Field('mode', 'Mode', FieldType::Select, required: false, options: ['normal' => 'Normal', 'circadian' => 'Circadian']),
                new Field('transition_period', 'Transition (ms)', FieldType::Int, required: false, min: 0, max: 60000),
                new Field('ignore_default', 'Ignore default state', FieldType::Bool, true),
            ], requires: Requirement::Bulb),
            $C('light.set_preferred_state', 'Save light preset', Category::Lighting, 'Store a preset (index 0-3).', [
                new Field('index', 'Preset index', FieldType::Int, 0, min: 0, max: 3),
                new Field('brightness', 'Brightness %', FieldType::Int, 100, min: 1, max: 100),
                new Field('hue', 'Hue', FieldType::Int, 0, min: 0, max: 360),
                new Field('saturation', 'Saturation %', FieldType::Int, 0, min: 0, max: 100),
                new Field('color_temp', 'Color temperature (K)', FieldType::Int, 2700, min: 0, max: 9000),
            ], requires: Requirement::Bulb),

            // ── Device settings ─────────────────────────────────────────
            $C('system.set_led_off', 'Status LED', Category::Settings, 'Turn the status LED on or off ("night mode").', [
                new Field('off', 'LED', FieldType::Select, 0, options: [0 => 'LED on', 1 => 'LED off']),
            ], requires: Requirement::Relay),
            $C('system.set_dev_alias', 'Rename device (alias)', Category::Settings, 'Changes the name stored on the device / in the Kasa app.', [
                new Field('alias', 'New name'),
            ], childAware: true),
            $C('system.set_dev_location', 'Set location', Category::Settings, 'Used for sunrise/sunset schedules.', [
                new Field('latitude', 'Latitude', FieldType::Float, min: -90, max: 90),
                new Field('longitude', 'Longitude', FieldType::Float, min: -180, max: 180),
            ], requires: Requirement::Relay),
            $C('system.get_dev_icon', 'Get device icon', Category::Settings, '', requires: Requirement::Relay),
            $C('system.set_dev_icon', 'Set device icon', Category::Settings, '', [
                new Field('icon', 'Icon (base64)'),
                new Field('hash', 'Hash', required: false),
            ], requires: Requirement::Relay),

            // ── Energy ──────────────────────────────────────────────────
            $C('emeter.get_realtime', 'Realtime power', Category::Energy, 'Current power, voltage, current and total energy.', requires: Requirement::Energy, childAware: true),
            $C('emeter.get_daystat', 'Daily statistics', Category::Energy, 'Energy per day for a month.', [$yearField, $monthField], requires: Requirement::Energy, childAware: true),
            $C('emeter.get_monthstat', 'Monthly statistics', Category::Energy, 'Energy per month for a year.', [$yearField], requires: Requirement::Energy, childAware: true),
            $C('emeter.get_vgain_igain', 'Get calibration gain', Category::Energy, '', requires: Requirement::Energy),
            $C('emeter.erase_emeter_stat', 'Erase energy statistics', Category::Energy, 'Deletes all stored energy history.', dangerous: true, requires: Requirement::Energy, childAware: true),
            $C('emeter.set_vgain_igain', 'Set calibration gain', Category::Energy, 'Wrong values make readings inaccurate.', [
                new Field('vgain', 'Voltage gain', FieldType::Int, min: 0),
                new Field('igain', 'Current gain', FieldType::Int, min: 0),
            ], dangerous: true, requires: Requirement::Energy),
            $C('emeter.start_calibration', 'Start calibration', Category::Energy, 'Calibrate against a known reference load.', [
                new Field('vtarget', 'Voltage target', FieldType::Int, min: 0),
                new Field('itarget', 'Current target', FieldType::Int, min: 0),
            ], dangerous: true, requires: Requirement::Energy),

            // ── Schedules ───────────────────────────────────────────────
            $C('schedule.get_next_action', 'Get next scheduled action', Category::Schedule, '', childAware: true),
            $C('schedule.get_rules', 'Get schedule rules', Category::Schedule, '', childAware: true),
            $C('schedule.add_rule', 'Add schedule rule', Category::Schedule, $wday, [
                new Field('rule', 'Rule (JSON)', FieldType::Json, $scheduleRule),
            ], childAware: true, json: true),
            $C('schedule.edit_rule', 'Edit schedule rule', Category::Schedule, 'Same as add, plus the "id" of the rule. ' . $wday, [
                new Field('rule', 'Rule (JSON)', FieldType::Json, ['id' => 'RULE_ID'] + $scheduleRule),
            ], childAware: true, json: true),
            $C('schedule.delete_rule', 'Delete schedule rule', Category::Schedule, '', [$ruleId], childAware: true),
            $C('schedule.delete_all_rules', 'Delete all schedule rules', Category::Schedule, '', dangerous: true, childAware: true),
            $C('schedule.set_overall_enable', 'Enable/disable all schedules', Category::Schedule, '', [
                new Field('enable', 'Schedules', FieldType::Select, 1, options: [1 => 'Enabled', 0 => 'Disabled']),
            ], childAware: true),
            $C('schedule.get_daystat', 'Runtime per day', Category::Schedule, 'Minutes switched on per day.', [$yearField, $monthField], childAware: true),
            $C('schedule.get_monthstat', 'Runtime per month', Category::Schedule, 'Minutes switched on per month.', [$yearField], childAware: true),
            $C('schedule.erase_runtime_stat', 'Erase runtime statistics', Category::Schedule, '', dangerous: true, childAware: true),

            // ── Countdown ───────────────────────────────────────────────
            $C('count_down.get_rules', 'Get countdown rules', Category::Countdown, '', requires: Requirement::Relay, childAware: true),
            $C('count_down.add_rule', 'Add countdown', Category::Countdown, 'Most devices allow only one countdown rule; delete existing ones first.', [
                new Field('delay', 'Delay (seconds)', FieldType::Int, 1800, min: 1, max: 86400),
                new Field('act', 'Action', FieldType::Select, 0, options: $onOff),
                new Field('name', 'Name', default: 'countdown'),
                new Field('enable', 'Enabled', FieldType::Bool, true),
            ], requires: Requirement::Relay, childAware: true),
            $C('count_down.edit_rule', 'Edit countdown', Category::Countdown, '', [
                $ruleId,
                new Field('delay', 'Delay (seconds)', FieldType::Int, 1800, min: 1, max: 86400),
                new Field('act', 'Action', FieldType::Select, 0, options: $onOff),
                new Field('name', 'Name', default: 'countdown'),
                new Field('enable', 'Enabled', FieldType::Bool, true),
            ], requires: Requirement::Relay, childAware: true),
            $C('count_down.delete_rule', 'Delete countdown', Category::Countdown, '', [$ruleId], requires: Requirement::Relay, childAware: true),
            $C('count_down.delete_all_rules', 'Delete all countdowns', Category::Countdown, '', requires: Requirement::Relay, childAware: true),

            // ── Away mode ───────────────────────────────────────────────
            $C('anti_theft.get_rules', 'Get away-mode rules', Category::AntiTheft, '', requires: Requirement::Relay, childAware: true),
            $C('anti_theft.add_rule', 'Add away-mode rule', Category::AntiTheft, 'Randomly toggles the device between smin and emin. ' . $wday, [
                new Field('rule', 'Rule (JSON)', FieldType::Json, $awayRule),
            ], requires: Requirement::Relay, childAware: true, json: true),
            $C('anti_theft.edit_rule', 'Edit away-mode rule', Category::AntiTheft, 'Same as add, plus the "id" of the rule.', [
                new Field('rule', 'Rule (JSON)', FieldType::Json, ['id' => 'RULE_ID'] + $awayRule),
            ], requires: Requirement::Relay, childAware: true, json: true),
            $C('anti_theft.delete_rule', 'Delete away-mode rule', Category::AntiTheft, '', [$ruleId], requires: Requirement::Relay, childAware: true),
            $C('anti_theft.delete_all_rules', 'Delete all away-mode rules', Category::AntiTheft, '', dangerous: true, requires: Requirement::Relay, childAware: true),
            $C('anti_theft.set_overall_enable', 'Enable/disable away mode', Category::AntiTheft, '', [
                new Field('enable', 'Away mode', FieldType::Select, 1, options: [1 => 'Enabled', 0 => 'Disabled']),
            ], requires: Requirement::Relay, childAware: true),

            // ── Time ────────────────────────────────────────────────────
            $C('time.get_time', 'Get device time', Category::Time),
            $C('time.get_timezone', 'Get time zone', Category::Time),
            $C('time.set_timezone', 'Set time & time zone', Category::Time, 'Index is the TP-Link time-zone index (0-109, e.g. 18 = Eastern Time US & Canada).', [
                $yearField,
                $monthField,
                new Field('mday', 'Day', FieldType::Int, (int) date('j'), min: 1, max: 31),
                new Field('hour', 'Hour', FieldType::Int, (int) date('G'), min: 0, max: 23),
                new Field('min', 'Minute', FieldType::Int, (int) date('i'), min: 0, max: 59),
                new Field('sec', 'Second', FieldType::Int, 0, min: 0, max: 59),
                new Field('index', 'Time-zone index', FieldType::Int, 18, min: 0, max: 109),
            ]),

            // ── Cloud ───────────────────────────────────────────────────
            $C('cnCloud.get_info', 'Get cloud info', Category::Cloud, 'Cloud server, binding status and account.'),
            $C('cnCloud.get_intl_fw_list', 'Get available firmware', Category::Cloud, 'Firmware list offered by the cloud.'),
            $C('cnCloud.set_server_url', 'Set cloud server URL', Category::Cloud, '', [
                new Field('server', 'Server', default: 'devs.tplinkcloud.com'),
            ], dangerous: true),
            $C('cnCloud.bind', 'Bind to cloud account', Category::Cloud, 'Registers the device to a TP-Link account.', [
                new Field('username', 'TP-Link account e-mail'),
                new Field('password', 'Password', FieldType::Password),
            ], dangerous: true),
            $C('cnCloud.unbind', 'Unbind from cloud account', Category::Cloud, 'Removes the device from the TP-Link account / Kasa app.', dangerous: true),

            // ── Network ─────────────────────────────────────────────────
            $C('netif.get_scaninfo', 'Scan Wi-Fi networks', Category::Network, 'Lists access points visible to the device.', [
                new Field('refresh', 'Refresh', FieldType::Bool, true),
                new Field('timeout', 'Timeout (s)', FieldType::Int, required: false, min: 1, max: 30),
            ]),
            $C('netif.set_stainfo', 'Join Wi-Fi network', Category::Network, 'The device will leave the current network. Wrong details require a factory reset.', [
                new Field('ssid', 'SSID'),
                new Field('password', 'Password', FieldType::Password, required: false),
                new Field('key_type', 'Security', FieldType::Select, 3, options: [0 => 'None', 1 => 'WEP', 2 => 'WPA', 3 => 'WPA2']),
            ], dangerous: true),

            // ── Firmware ────────────────────────────────────────────────
            $C('system.download_firmware', 'Download firmware', Category::Firmware, 'Device downloads firmware from the URL.', [
                new Field('url', 'Firmware URL'),
            ], dangerous: true, requires: Requirement::Relay),
            $C('system.get_download_state', 'Firmware download state', Category::Firmware, '', requires: Requirement::Relay),
            $C('system.flash_firmware', 'Flash downloaded firmware', Category::Firmware, 'A failed flash can brick the device.', dangerous: true, requires: Requirement::Relay),
            $C('system.check_new_config', 'Check config / boot state', Category::Firmware, '', requires: Requirement::Relay),
            $C('system.test_check_uboot', 'Check U-Boot', Category::Firmware, '', requires: Requirement::Relay),

            // ── Maintenance ─────────────────────────────────────────────
            $C('system.reboot', 'Reboot', Category::Maintenance, 'Restarts the device.', [$delayField], dangerous: true),
            $C('system.reset', 'Factory reset', Category::Maintenance, 'Erases ALL settings and Wi-Fi. The device must be set up again.', [$delayField], dangerous: true),
            $C('system.set_test_mode', 'Set test mode', Category::Maintenance, 'Factory test mode.', [
                new Field('enable', 'Test mode', FieldType::Select, 0, options: [1 => 'Enabled', 0 => 'Disabled']),
            ], dangerous: true, requires: Requirement::Relay),
            $C('system.set_mac_addr', 'Change MAC address', Category::Maintenance, '', [
                new Field('mac', 'MAC address', help: 'Format 50-C7-BF-01-02-03'),
            ], dangerous: true, requires: Requirement::Relay),
            $C('system.set_device_id', 'Change device ID', Category::Maintenance, '', [
                new Field('deviceId', 'Device ID'),
            ], dangerous: true, requires: Requirement::Relay),
            $C('system.set_hw_id', 'Change hardware ID', Category::Maintenance, '', [
                new Field('hwId', 'Hardware ID'),
            ], dangerous: true, requires: Requirement::Relay),
        ];

        $commands = [];
        foreach ($list as $command) {
            $commands[$command->key] = $command;
        }
        return $commands;
    }
}
