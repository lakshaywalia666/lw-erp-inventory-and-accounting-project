<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\BankAccount;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

class AccountingSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['1000', 'Cash', 'asset', 'cash', 'debit', 'cash'],
            ['1010', 'Bank', 'asset', 'bank', 'debit', 'bank'],
            ['1100', 'Accounts Receivable', 'asset', 'receivable', 'debit', 'accounts_receivable'],
            ['1200', 'Inventory', 'asset', 'inventory', 'debit', 'inventory'],
            ['1300', 'GST Input', 'asset', 'tax', 'debit', 'gst_input'],
            ['1400', 'Supplier Advances', 'asset', 'advance', 'debit', 'supplier_advances'],
            ['2000', 'Accounts Payable', 'liability', 'payable', 'credit', 'accounts_payable'],
            ['2100', 'GST Output', 'liability', 'tax', 'credit', 'gst_output'],
            ['2200', 'Customer Advances', 'liability', 'advance', 'credit', 'customer_advances'],
            ['3000', 'Owner Capital', 'equity', 'capital', 'credit', 'owner_capital'],
            ['3100', 'Opening Balance', 'equity', 'opening', 'credit', 'opening_balance'],
            ['4000', 'Sales', 'income', 'sales', 'credit', 'sales'],
            ['4010', 'Sales Returns', 'income', 'contra_income', 'debit', 'sales_returns'],
            ['4020', 'Discount Received', 'income', 'discount', 'credit', 'discount_received'],
            ['5000', 'Cost of Goods Sold', 'expense', 'cogs', 'debit', 'cogs'],
            ['5100', 'Purchases', 'expense', 'purchase', 'debit', 'purchases'],
            ['6000', 'General Expense', 'expense', 'general', 'debit', 'general_expense'],
            ['6010', 'Discount Given', 'expense', 'discount', 'debit', 'discount_given'],
            ['6020', 'Inventory Adjustment', 'expense', 'inventory_adjustment', 'debit', 'inventory_adjustment'],
            ['9990', 'Round Off', 'expense', 'rounding', 'debit', 'round_off'],
        ];
        foreach ($accounts as [$code, $name, $type, $subtype, $normal, $role]) {
            Account::query()->firstOrCreate(['code' => $code], [
                'name' => $name, 'type' => $type, 'subtype' => $subtype,
                'normal_balance' => $normal, 'system_role' => $role,
                'allow_manual_entries' => ! in_array($role, ['accounts_receivable', 'accounts_payable', 'inventory', 'gst_input', 'gst_output'], true),
                'is_active' => true,
            ]);
        }
        $cash = Account::query()->where('system_role', 'cash')->firstOrFail();
        BankAccount::query()->firstOrCreate(['name' => 'Cash'], [
            'type' => 'cash', 'account_id' => $cash->id, 'is_default' => true, 'is_active' => true,
        ]);
        foreach ([
            ['Cash', 'cash', false], ['UPI', 'upi', true], ['Bank Transfer', 'bank_transfer', true],
            ['Cheque', 'cheque', true], ['Card', 'card', true], ['Other', 'other', false],
        ] as [$name, $code, $reference]) {
            PaymentMethod::query()->firstOrCreate(['code' => $code], [
                'name' => $name, 'requires_reference' => $reference, 'is_active' => true,
            ]);
        }
        $expenseAccount = Account::query()->where('system_role', 'general_expense')->firstOrFail();
        foreach (['Rent', 'Electricity', 'Salary', 'Fuel', 'Travel', 'Internet', 'Office Supplies', 'Maintenance', 'Marketing', 'Miscellaneous'] as $name) {
            ExpenseCategory::query()->firstOrCreate(['name' => $name], ['account_id' => $expenseAccount->id, 'is_active' => true]);
        }
    }
}
