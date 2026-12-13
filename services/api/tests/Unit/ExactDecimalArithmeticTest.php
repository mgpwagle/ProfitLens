<?php

namespace Tests\\Unit;

use Brick\\Math\\BigDecimal;
use Brick\\Math\\RoundingMode;
use PHPUnit\\Framework\\TestCase;

class ExactDecimalArithmeticTest extends TestCase
{
    public function test_decimal_addition_and_multiplication_preserve_exact_values(): void
    {
        $total = BigDecimal::of('0.10')
            ->plus(BigDecimal::of('0.20'))
            ->plus(BigDecimal::of('19.99')->multipliedBy('3'));

        self::assertSame('60.27', (string) $total->toScale(2, RoundingMode::UNNECESSARY));
    }

    public function test_half_up_rounding_is_explicit_and_deterministic(): void
    {
        $lineTotal = BigDecimal::of('3')
            ->multipliedBy('0.335')
            ->toScale(2, RoundingMode::HALF_UP);

        self::assertSame('1.01', (string) $lineTotal);
    }

    public function test_division_uses_an_explicit_scale_without_float_conversion(): void
    {
        $quotient = BigDecimal::of('1')->dividedBy('3', 4, RoundingMode::HALF_UP);

        self::assertSame('0.3333', (string) $quotient);
    }

    public function test_large_amounts_do_not_lose_minor_units(): void
    {
        $total = BigDecimal::of('999999999999999999.99')->plus('0.01');

        self::assertSame('1000000000000000000.00', (string) $total->toScale(2));
    }
}
