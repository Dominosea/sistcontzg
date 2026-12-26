<?php
declare(strict_types=1);

namespace Domain;

use Domain\Exceptions\DomainException;

final class Money
{
    public const AMOUNT_SCALE = 4;
    public const RATE_SCALE = 6;

    public static function amount(mixed $value): string
    {
        return self::normalize($value, self::AMOUNT_SCALE);
    }

    public static function rate(mixed $value): string
    {
        return self::normalize($value, self::RATE_SCALE);
    }

    public static function add(mixed $left, mixed $right, int $scale = self::AMOUNT_SCALE): string
    {
        return bcadd(self::normalize($left, $scale), self::normalize($right, $scale), $scale);
    }

    public static function sub(mixed $left, mixed $right, int $scale = self::AMOUNT_SCALE): string
    {
        return bcsub(self::normalize($left, $scale), self::normalize($right, $scale), $scale);
    }

    public static function mul(mixed $left, mixed $right, int $scale = self::AMOUNT_SCALE): string
    {
        $product = bcmul(self::assertDecimalString($left), self::assertDecimalString($right), $scale + 2);
        return self::round($product, $scale);
    }

    public static function div(mixed $left, mixed $right, int $scale = self::AMOUNT_SCALE): string
    {
        $divisor = self::assertDecimalString($right);
        if (bccomp($divisor, '0', self::RATE_SCALE) === 0) {
            throw new DomainException('División por cero no permitida en montos.');
        }
        $quotient = bcdiv(self::assertDecimalString($left), $divisor, $scale + 2);
        return self::round($quotient, $scale);
    }

    public static function compare(mixed $left, mixed $right, int $scale = self::AMOUNT_SCALE): int
    {
        return bccomp(self::normalize($left, $scale), self::normalize($right, $scale), $scale);
    }

    public static function isZero(mixed $value, int $scale = self::AMOUNT_SCALE): bool
    {
        return self::compare($value, '0', $scale) === 0;
    }

    public static function convertToVes(mixed $amountOrig, mixed $rateToVes): string
    {
        return self::mul(self::amount($amountOrig), self::rate($rateToVes), self::AMOUNT_SCALE);
    }

    private static function normalize(mixed $value, int $scale): string
    {
        return self::round(self::assertDecimalString($value), $scale);
    }

    private static function assertDecimalString(mixed $value): string
    {
        if (is_float($value) || is_int($value)) {
            throw new DomainException('Los montos y tasas deben ser cadenas decimales; está prohibido usar float o int.');
        }
        if (!is_string($value)) {
            throw new DomainException('Los montos y tasas deben ser cadenas decimales.');
        }
        $trimmed = trim($value);
        if ($trimmed === '' || !preg_match('/^-?\d+(\.\d+)?$/', $trimmed)) {
            throw new DomainException('Valor decimal inválido: ' . $value);
        }
        return $trimmed;
    }

    private static function round(string $number, int $scale): string
    {
        $negative = str_starts_with($number, '-');
        $absolute = $negative ? substr($number, 1) : $number;
        $factor = '0.' . str_repeat('0', $scale) . '5';
        $rounded = bcadd($absolute, $factor, $scale);
        if ($negative && bccomp($rounded, '0', $scale) !== 0) {
            return '-' . $rounded;
        }
        return $rounded;
    }
}
