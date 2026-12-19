<?php

declare(strict_types=1);

namespace SmartSwitch\TpLink\Command;

use SmartSwitch\TpLink\Capabilities;

final readonly class CommandDefinition
{
    /**
     * @param list<Field> $fields
     * @param bool $paramsFromJson when true the single Json field *is* the params object
     */
    public function __construct(
        public string $key,
        public Module $module,
        public string $method,
        public string $label,
        public Category $category,
        public string $description = '',
        public array $fields = [],
        public bool $dangerous = false,
        public Requirement $requires = Requirement::Any,
        public bool $childAware = false,
        public bool $paramsFromJson = false,
    ) {
    }

    public function supports(Capabilities $caps): bool
    {
        if (!$this->requires->satisfiedBy($caps)) {
            return false;
        }
        // Count-down, anti-theft, dimmer and firmware-level system calls only exist on relay devices.
        return match ($this->module) {
            Module::Countdown, Module::AntiTheft, Module::Dimmer => !$caps->isBulb(),
            Module::Light => $caps->isBulb(),
            default => true,
        };
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function params(array $input): array
    {
        if ($this->paramsFromJson) {
            $field = $this->fields[0];
            return $field->cast($input[$field->name] ?? null) ?? [];
        }
        $params = [];
        foreach ($this->fields as $field) {
            $value = $field->cast($input[$field->name] ?? null);
            if ($value !== null) {
                $params[$field->name] = $value;
            }
        }
        return $params;
    }

    /**
     * Builds the full protocol request, e.g. {"system":{"set_relay_state":{"state":1}}}.
     *
     * @param array<string, mixed> $params already validated parameters
     * @return array<string, mixed>
     */
    public function request(Capabilities $caps, array $params, ?string $childId = null): array
    {
        $request = [
            $this->module->wireName($caps, $this->method) => [
                $this->module->wireMethod($caps, $this->method) => $params,
            ],
        ];
        if ($this->childAware && $childId !== null && $childId !== '') {
            $request = ['context' => ['child_ids' => [$childId]]] + $request;
        }
        return $request;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'category' => $this->category->value,
            'categoryLabel' => $this->category->label(),
            'description' => $this->description,
            'dangerous' => $this->dangerous,
            'childAware' => $this->childAware,
            'fields' => array_map(static fn (Field $f): array => $f->toArray(), $this->fields),
        ];
    }
}
