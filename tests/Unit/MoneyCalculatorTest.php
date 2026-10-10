<?php

namespace Tests\Unit;

use App\Services\Money\MoneyCalculator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MoneyCalculatorTest extends TestCase
{
    public function test_exclusive_intra_state_tax_and_discounts_are_exact(): void
    {
        $result = app(MoneyCalculator::class)->invoice([[
            'description' => 'Taxed item', 'quantity' => '2', 'rate' => '100.00',
            'discount_type' => 'percentage', 'discount_value' => '10',
            'tax_rate' => '18', 'tax_inclusive' => false, 'cgst_rate' => '9', 'sgst_rate' => '9',
        ]], 'flat', '20', '10', '0', '-0.20', 'intra');

        $this->assertSame('200.00', $result['subtotal']);
        $this->assertSame('20.00', $result['item_discount']);
        $this->assertSame('20.00', $result['invoice_discount']);
        $this->assertSame('160.00', $result['taxable_amount']);
        $this->assertSame('14.40', $result['cgst']);
        $this->assertSame('14.40', $result['sgst']);
        $this->assertSame('198.60', $result['grand_total']);
    }

    public function test_inclusive_inter_state_tax_is_extracted_from_price(): void
    {
        $result = app(MoneyCalculator::class)->invoice([[
            'description' => 'Inclusive item', 'quantity' => '1', 'rate' => '118.00',
            'tax_rate' => '18', 'tax_inclusive' => true, 'igst_rate' => '18',
        ]], taxMode: 'inter');

        $this->assertSame('100.00', $result['taxable_amount']);
        $this->assertSame('18.00', $result['igst']);
        $this->assertSame('118.00', $result['grand_total']);
    }

    public function test_invoice_discount_rounding_remainder_is_allocated_exactly(): void
    {
        $result = app(MoneyCalculator::class)->invoice([
            ['description' => 'A', 'quantity' => 1, 'rate' => 10, 'tax_rate' => 0],
            ['description' => 'B', 'quantity' => 1, 'rate' => 10, 'tax_rate' => 0],
            ['description' => 'C', 'quantity' => 1, 'rate' => 10, 'tax_rate' => 0],
        ], 'flat', '1.00');

        $shares = array_column($result['items'], 'invoice_discount_share');
        $this->assertSame(['0.33', '0.33', '0.34'], $shares);
        $this->assertSame('29.00', $result['grand_total']);
    }

    public function test_rejects_discount_above_line_value(): void
    {
        $this->expectException(ValidationException::class);
        app(MoneyCalculator::class)->invoice([[
            'description' => 'A', 'quantity' => 1, 'rate' => 10,
            'discount_type' => 'flat', 'discount_value' => 11,
        ]]);
    }

    public function test_no_tax_mode_keeps_the_line_value_without_tax(): void
    {
        $result = app(MoneyCalculator::class)->invoice([[
            'description' => 'Taxed catalog item', 'quantity' => 1, 'rate' => 100,
            'tax_rate' => 18, 'tax_inclusive' => false,
        ]], taxMode: 'none');

        $this->assertSame('0.00', $result['tax_total']);
        $this->assertSame('100.00', $result['grand_total']);
    }
}
