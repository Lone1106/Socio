<?php

declare(strict_types=1);

namespace App\Cells;

use CodeIgniter\View\Cells\Cell;

/**
 * IBAN field (template: iban_field.php): the stored value is never put into the page. It shows the masked IBAN; typing a
 * new one replaces it, leaving it empty keeps it. Used through iban_field() in ui_helper.
 */
class IbanFieldCell extends Cell
{
    public array $field = [];

    /** Masked stored IBAN, '' if none. */
    public string $masked = '';

    public ?string $error = null;

    /** Value typed in (shown again after a failed save). */
    public string $entered = '';
}
