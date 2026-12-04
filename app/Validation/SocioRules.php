<?php

declare(strict_types=1);

namespace App\Validation;

use App\Libraries\Iban;

/**
 * Validation rules of Socio, registered in Config\Validation. Use them like CodeIgniter's own rules:
 * 'iban' => 'permit_empty|valid_iban', 'primary_color' => 'hex_color'.
 */
class SocioRules
{
    /** A colour as #rrggbb. */
    public function hex_color(?string $str): bool
    {
        return $str !== null && preg_match('/^#[0-9a-fA-F]{6}$/', $str) === 1;
    }

    /** A valid IBAN (format and check digits, spaces allowed). */
    public function valid_iban(?string $str): bool
    {
        return $str !== null && Iban::valid($str);
    }
}
