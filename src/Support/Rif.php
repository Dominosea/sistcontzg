<?php
declare(strict_types=1);

namespace Support;

use Domain\Exceptions\DomainException;

final class Rif
{
    /**
     * Valida formato de RIF venezolano.
     * REVISAR_CONTADOR: confirmar el algoritmo oficial del dígito verificador SENIAT antes de exigirlo.
     */
    public static function normalize(string $rif): string
    {
        $raw = strtoupper(trim($rif));
        $raw = str_replace([' ', '.'], '', $raw);
        if (!preg_match('/^([VEJPGC])-?([0-9]{8})-?([0-9])$/', $raw, $m)) {
            throw new DomainException('RIF inválido. Use el formato L-12345678-9.');
        }
        return $m[1] . '-' . $m[2] . '-' . $m[3];
    }
}
