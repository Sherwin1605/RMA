<?php

declare(strict_types=1);

namespace App\Core;

use DateTime;

/**
 * Small form validator with Vietnamese field labels.
 */
final class Validator
{
    public array $errors = [];

    private array $data;

    private array $labels;

    public function __construct(array $data, array $labels = [])
    {
        $this->data = $data;
        $this->labels = $labels;
    }

    public function label(string $field, string $label): self
    {
        $this->labels[$field] = $label;
        return $this;
    }

    public function required(string $field): self
    {
        $value = $this->data[$field] ?? '';
        if (is_array($value)) {
            $value = implode(',', $value);
        }
        if (trim((string) $value) === '') {
            $this->error($field, $this->labelFor($field) . ' là bắt buộc.');
        }
        return $this;
    }

    public function email(string $field): self
    {
        $value = trim((string) ($this->data[$field] ?? ''));
        if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $this->error($field, $this->labelFor($field) . ' không đúng định dạng email.');
        }
        return $this;
    }

    public function min(string $field, int $length): self
    {
        $value = trim((string) ($this->data[$field] ?? ''));
        if (mb_strlen($value) < $length) {
            $this->error($field, $this->labelFor($field) . ' phải có tối thiểu ' . $length . ' ký tự.');
        }
        return $this;
    }

    public function max(string $field, int $length): self
    {
        $value = trim((string) ($this->data[$field] ?? ''));
        if (mb_strlen($value) > $length) {
            $this->error($field, $this->labelFor($field) . ' không được vượt ' . $length . ' ký tự.');
        }
        return $this;
    }

    public function numeric(string $field, string $message = 'phải là số.'): self
    {
        $value = $this->data[$field] ?? null;
        if ($value !== null && $value !== '' && !is_numeric($value)) {
            $this->error($field, $this->labelFor($field) . ' ' . $message);
        }
        return $this;
    }

    public function integer(string $field): self
    {
        $value = $this->data[$field] ?? null;
        if ($value !== null && $value !== '' && !preg_match('/^-?\d+$/', (string) $value)) {
            $this->error($field, $this->labelFor($field) . ' phải là số nguyên.');
        }
        return $this;
    }

    public function date(string $field, string $format = 'Y-m-d'): self
    {
        $value = (string) ($this->data[$field] ?? '');
        if ($value === '') {
            return $this;
        }
        $date = DateTime::createFromFormat($format, $value);
        if ($date === false || $date->format($format) !== $value) {
            $this->error($field, $this->labelFor($field) . ' không đúng định dạng ' . $format . '.');
        }
        return $this;
    }

    public function in(string $field, array $allowed): self
    {
        $value = (string) ($this->data[$field] ?? '');
        if ($value !== '' && !in_array($value, $allowed, true)) {
            $this->error($field, $this->labelFor($field) . ' không hợp lệ.');
        }
        return $this;
    }

    public function confirmed(string $field): self
    {
        $value = (string) ($this->data[$field] ?? '');
        $confirmation = (string) ($this->data[$field . '_confirmation'] ?? '');
        if ($value !== '' && $value !== $confirmation) {
            $this->error($field . '_confirmation', $this->labelFor($field) . ' không khớp.');
        }
        return $this;
    }

    public function passes(): bool
    {
        return $this->errors === [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    private function error(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }

    private function labelFor(string $field): string
    {
        return $this->labels[$field] ?? $field;
    }
}
