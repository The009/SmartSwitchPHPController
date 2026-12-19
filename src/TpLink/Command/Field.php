<?php

declare(strict_types=1);

namespace SmartSwitch\TpLink\Command;

/**
 * A single parameter of a command, with enough metadata for the GUI to build a form.
 */
final readonly class Field
{
    /**
     * @param array<string|int, string> $options value => label (Select fields)
     */
    public function __construct(
        public string $name,
        public string $label,
        public FieldType $type = FieldType::Text,
        public mixed $default = null,
        public bool $required = true,
        public int|float|null $min = null,
        public int|float|null $max = null,
        public array $options = [],
        public string $help = '',
    ) {
    }

    /**
     * Validates and converts user input to the type the device expects.
     *
     * @throws \InvalidArgumentException
     */
    public function cast(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            if ($this->default !== null) {
                $value = $this->default;
            } elseif ($this->required) {
                throw new \InvalidArgumentException("{$this->label} is required.");
            } else {
                return null;
            }
        }

        return match ($this->type) {
            FieldType::Bool => filter_var($value, FILTER_VALIDATE_BOOL) ? 1 : 0,
            FieldType::Int => $this->range($this->number($value, FILTER_VALIDATE_INT)),
            FieldType::Float => $this->range($this->number($value, FILTER_VALIDATE_FLOAT)),
            FieldType::Select => $this->option($value),
            FieldType::Json => $this->json($value),
            FieldType::Text, FieldType::Password => (string) $value,
        };
    }

    private function number(mixed $value, int $filter): int|float
    {
        $number = filter_var($value, $filter, FILTER_NULL_ON_FAILURE);
        if ($number === null) {
            throw new \InvalidArgumentException("{$this->label} must be a number.");
        }
        return $number;
    }

    private function range(int|float $number): int|float
    {
        if (($this->min !== null && $number < $this->min) || ($this->max !== null && $number > $this->max)) {
            throw new \InvalidArgumentException(sprintf('%s must be between %s and %s.', $this->label, $this->min ?? '-∞', $this->max ?? '∞'));
        }
        return $number;
    }

    private function option(mixed $value): string|int
    {
        foreach (array_keys($this->options) as $option) {
            if ((string) $option === (string) $value) {
                return $option;
            }
        }
        throw new \InvalidArgumentException("{$this->label} has an invalid value.");
    }

    /** @return array<mixed> */
    private function json(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        try {
            $decoded = json_decode((string) $value, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException("{$this->label} is not valid JSON: {$e->getMessage()}");
        }
        if (!is_array($decoded)) {
            throw new \InvalidArgumentException("{$this->label} must be a JSON object or array.");
        }
        return $decoded;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $default = $this->default;
        if ($this->type === FieldType::Json && is_array($default)) {
            $default = json_encode($default, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        }
        return array_filter([
            'name' => $this->name,
            'label' => $this->label,
            'type' => $this->type->value,
            'default' => $default,
            'required' => $this->required,
            'min' => $this->min,
            'max' => $this->max,
            'options' => $this->options ?: null,
            'help' => $this->help ?: null,
        ], static fn (mixed $v): bool => $v !== null);
    }
}
