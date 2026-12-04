<?php

declare(strict_types=1);

namespace App\Cells;

use CodeIgniter\View\Cells\Cell;

/**
 * A form field with label, help text and error (template: form_field.php). Used through form_field() in ui_helper.
 * $field: type, label, required, span (1–12 columns) or wide, help, placeholder, options/option_lang (select),
 * today_button (date), hide_label.
 * Errors and help texts are linked via aria-describedby, invalid fields get aria-invalid.
 */
class FormFieldCell extends Cell
{
    public string $name = '';

    public array $field = [];

    public string $value = '';

    public ?string $error = null;

    /** Computed in mount() for the template. */
    public string $id = '';

    public string $attributes = '';

    public string $autocomplete = '';

    public function mount(): void
    {
        $f                = $this->field;
        $this->id         = 'f_' . $this->name;
        $describedBy      = trim(($this->error ? $this->id . '_error ' : '') . (! empty($f['help']) ? $this->id . '_help' : ''));
        $this->attributes = (! empty($f['required']) ? ' required' : '')
            . ($this->error ? ' aria-invalid="true"' : '')
            . ($describedBy !== '' ? ' aria-describedby="' . esc($describedBy) . '"' : '')
            . (isset($f['placeholder']) ? ' placeholder="' . esc($f['placeholder']) . '"' : '');
        $this->autocomplete = match ($f['type']) {
            'password' => match (true) {
                str_contains($this->name, 'setup')                                           => ' autocomplete="off"',
                str_contains($this->name, 'current') || str_contains($this->name, 'backup') => ' autocomplete="current-password"',
                default                                                                      => ' autocomplete="new-password"',
            },
            'email' => ' autocomplete="off"',
            default => '',
        };
    }
}
