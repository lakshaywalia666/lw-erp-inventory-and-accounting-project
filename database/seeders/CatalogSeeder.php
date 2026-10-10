<?php

namespace Database\Seeders;

use App\Models\StockLocation;
use App\Models\TaxRate;
use App\Models\Unit;
use Illuminate\Database\Seeder;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['Piece', 'pc', 0], ['Box', 'box', 0], ['Kilogram', 'kg', 3],
            ['Gram', 'g', 3], ['Liter', 'L', 3], ['Meter', 'm', 3],
            ['Pair', 'pair', 0], ['Set', 'set', 0], ['Hour', 'hr', 2],
            ['Day', 'day', 2], ['Service', 'svc', 2],
        ] as [$name, $symbol, $decimals]) {
            Unit::query()->firstOrCreate(['symbol' => $symbol], [
                'name' => $name, 'decimal_places' => $decimals, 'status' => 'active',
            ]);
        }
        TaxRate::query()->firstOrCreate(['name' => 'Tax Exempt'], [
            'rate' => 0, 'is_exempt' => true, 'is_active' => true,
        ]);
        StockLocation::query()->firstOrCreate(['code' => 'MAIN'], [
            'name' => 'Main Store', 'is_default' => true, 'is_active' => true,
        ]);
    }
}
