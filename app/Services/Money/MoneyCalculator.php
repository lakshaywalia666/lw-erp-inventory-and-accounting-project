<?php

namespace App\Services\Money;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

class MoneyCalculator
{
    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public function invoice(
        array $items,
        ?string $invoiceDiscountType = null,
        string|int|float $invoiceDiscountValue = 0,
        string|int|float $shipping = 0,
        string|int|float $additionalCharge = 0,
        string|int|float $roundOff = 0,
        string $taxMode = 'standard',
    ): array {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Add at least one item.']);
        }

        $prepared = [];
        $subtotal = $this->zero();
        $itemDiscountTotal = $this->zero();
        $afterItemDiscountTotal = $this->zero();
        foreach ($items as $index => $item) {
            $quantity = $this->decimal($item['quantity'] ?? 0, 4);
            $rate = $this->money($item['rate'] ?? 0);
            if (! $quantity->isPositive() || $rate->isNegative()) {
                throw ValidationException::withMessages(["items.{$index}" => 'Quantity must be positive and rate cannot be negative.']);
            }
            $gross = $quantity->multipliedBy($rate)->toScale(2, RoundingMode::HalfUp);
            $discountValue = $this->money($item['discount_value'] ?? 0);
            $discount = match ($item['discount_type'] ?? null) {
                'percentage' => $gross->multipliedBy($discountValue)->dividedBy(100, 2, RoundingMode::HalfUp),
                'flat' => $discountValue,
                default => $this->zero(),
            };
            if ($discount->isNegative() || $discount->isGreaterThan($gross)) {
                throw ValidationException::withMessages(["items.{$index}.discount_value" => 'Discount cannot exceed the item amount.']);
            }
            $afterItem = $gross->minus($discount)->toScale(2);
            $prepared[] = [...$item, '_quantity' => $quantity, '_rate' => $rate, '_gross' => $gross, '_item_discount' => $discount, '_after_item' => $afterItem];
            $subtotal = $subtotal->plus($gross);
            $itemDiscountTotal = $itemDiscountTotal->plus($discount);
            $afterItemDiscountTotal = $afterItemDiscountTotal->plus($afterItem);
        }

        $discountValue = $this->money($invoiceDiscountValue);
        $invoiceDiscount = match ($invoiceDiscountType) {
            'percentage' => $afterItemDiscountTotal->multipliedBy($discountValue)->dividedBy(100, 2, RoundingMode::HalfUp),
            'flat' => $discountValue,
            default => $this->zero(),
        };
        if ($invoiceDiscount->isNegative() || $invoiceDiscount->isGreaterThan($afterItemDiscountTotal)) {
            throw ValidationException::withMessages(['invoice_discount_value' => 'Invoice discount cannot exceed the discounted subtotal.']);
        }

        $remainingInvoiceDiscount = $invoiceDiscount;
        $calculated = [];
        $taxableTotal = $this->zero();
        $taxTotal = $this->zero();
        $cgstTotal = $this->zero();
        $sgstTotal = $this->zero();
        $igstTotal = $this->zero();
        $lineGrandTotal = $this->zero();
        $lastIndex = array_key_last($prepared);

        foreach ($prepared as $index => $item) {
            $share = $this->zero();
            if (! $invoiceDiscount->isZero() && ! $afterItemDiscountTotal->isZero()) {
                $share = $index === $lastIndex
                    ? $remainingInvoiceDiscount
                    : $item['_after_item']->multipliedBy($invoiceDiscount)->dividedBy($afterItemDiscountTotal, 2, RoundingMode::HalfUp);
                $remainingInvoiceDiscount = $remainingInvoiceDiscount->minus($share);
            }
            $net = $item['_after_item']->minus($share)->toScale(2);
            $rate = $taxMode === 'none' ? $this->decimal(0, 4) : $this->decimal($item['tax_rate'] ?? 0, 4);
            $inclusive = (bool) ($item['tax_inclusive'] ?? false);
            if ($rate->isNegative() || $rate->isGreaterThan(100)) {
                throw ValidationException::withMessages(["items.{$index}.tax_rate" => 'Tax rate must be between 0 and 100.']);
            }

            if ($rate->isZero()) {
                $taxable = $net;
                $tax = $this->zero();
            } elseif ($inclusive) {
                $divisor = BigDecimal::one()->plus($rate->dividedBy(100, 8, RoundingMode::HalfUp));
                $taxable = $net->dividedBy($divisor, 2, RoundingMode::HalfUp);
                $tax = $net->minus($taxable)->toScale(2);
            } else {
                $taxable = $net;
                $tax = $taxable->multipliedBy($rate)->dividedBy(100, 2, RoundingMode::HalfUp);
            }

            [$cgst, $sgst, $igst] = $this->taxComponents($tax, $rate, $item, $taxMode);
            $lineTotal = $inclusive ? $net : $net->plus($tax);
            $calculated[] = [
                'product_id' => $item['product_id'] ?? null,
                'description' => $item['description'] ?? '',
                'quantity' => (string) $item['_quantity'],
                'rate' => (string) $item['_rate'],
                'discount_type' => $item['discount_type'] ?? null,
                'discount_value' => (string) $this->money($item['discount_value'] ?? 0),
                'discount_amount' => (string) $item['_item_discount'],
                'invoice_discount_share' => (string) $share,
                'taxable_amount' => (string) $taxable,
                'tax_rate' => (string) $rate,
                'tax_inclusive' => $inclusive,
                'cgst_rate' => (string) $this->decimal($item['cgst_rate'] ?? 0, 4),
                'sgst_rate' => (string) $this->decimal($item['sgst_rate'] ?? 0, 4),
                'igst_rate' => (string) $this->decimal($item['igst_rate'] ?? 0, 4),
                'cgst_amount' => (string) $cgst,
                'sgst_amount' => (string) $sgst,
                'igst_amount' => (string) $igst,
                'tax_amount' => (string) $tax,
                'line_total' => (string) $lineTotal,
            ];
            $taxableTotal = $taxableTotal->plus($taxable);
            $taxTotal = $taxTotal->plus($tax);
            $cgstTotal = $cgstTotal->plus($cgst);
            $sgstTotal = $sgstTotal->plus($sgst);
            $igstTotal = $igstTotal->plus($igst);
            $lineGrandTotal = $lineGrandTotal->plus($lineTotal);
        }

        $shippingAmount = $this->money($shipping);
        $chargeAmount = $this->money($additionalCharge);
        $roundAmount = $this->money($roundOff);
        if ($shippingAmount->isNegative() || $chargeAmount->isNegative()) {
            throw ValidationException::withMessages(['charges' => 'Shipping and additional charges cannot be negative.']);
        }
        $grandTotal = $lineGrandTotal->plus($shippingAmount)->plus($chargeAmount)->plus($roundAmount)->toScale(2, RoundingMode::HalfUp);
        if ($grandTotal->isNegative()) {
            throw ValidationException::withMessages(['round_off' => 'Round off cannot make the invoice total negative.']);
        }

        return [
            'items' => $calculated,
            'subtotal' => (string) $subtotal,
            'item_discount' => (string) $itemDiscountTotal,
            'invoice_discount' => (string) $invoiceDiscount,
            'taxable_amount' => (string) $taxableTotal,
            'cgst' => (string) $cgstTotal,
            'sgst' => (string) $sgstTotal,
            'igst' => (string) $igstTotal,
            'tax_total' => (string) $taxTotal,
            'shipping_charge' => (string) $shippingAmount,
            'additional_charge' => (string) $chargeAmount,
            'round_off' => (string) $roundAmount,
            'grand_total' => (string) $grandTotal,
        ];
    }

    private function taxComponents(BigDecimal $tax, BigDecimal $rate, array $item, string $mode): array
    {
        $zero = $this->zero();
        if ($tax->isZero() || $mode === 'none' || $mode === 'standard') {
            return [$zero, $zero, $mode === 'standard' ? $tax : $zero];
        }
        if ($mode === 'inter') {
            return [$zero, $zero, $tax];
        }

        $cgstRate = $this->decimal($item['cgst_rate'] ?? 0, 4);
        $sgstRate = $this->decimal($item['sgst_rate'] ?? 0, 4);
        $splitTotal = $cgstRate->plus($sgstRate);
        $cgst = $splitTotal->isZero()
            ? $tax->dividedBy(2, 2, RoundingMode::HalfUp)
            : $tax->multipliedBy($cgstRate)->dividedBy($splitTotal, 2, RoundingMode::HalfUp);
        $sgst = $tax->minus($cgst)->toScale(2);

        return [$cgst, $sgst, $zero];
    }

    private function money(string|int|float $value): BigDecimal
    {
        return $this->decimal($value, 2);
    }

    private function zero(): BigDecimal
    {
        return BigDecimal::zero()->toScale(2);
    }

    private function decimal(string|int|float $value, int $scale): BigDecimal
    {
        return BigDecimal::of($value)->toScale($scale, RoundingMode::HalfUp);
    }
}
