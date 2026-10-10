<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CustomerMergeService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function merge(Customer $source, Customer $target, int $userId, string $reason): Customer
    {
        if ($source->is($target)) {
            throw ValidationException::withMessages(['target_customer' => 'Choose a different target customer.']);
        }
        if ($source->merged_into_id || $target->merged_into_id || $source->trashed() || $target->trashed()) {
            throw ValidationException::withMessages(['target_customer' => 'Only active, unmerged customer records can be merged.']);
        }

        return DB::transaction(function () use ($source, $target, $userId, $reason): Customer {
            $locked = Customer::query()->whereKey([$source->id, $target->id])->lockForUpdate()->get()->keyBy('id');
            $source = $locked[$source->id];
            $target = $locked[$target->id];
            $counts = [];

            foreach (['customer_addresses', 'customer_notes'] as $table) {
                $counts[$table] = DB::table($table)->where('customer_id', $source->id)->update(['customer_id' => $target->id]);
            }
            $sourceTags = DB::table('customer_tag')->where('customer_id', $source->id)->pluck('tag_id');
            foreach ($sourceTags as $tagId) {
                DB::table('customer_tag')->insertOrIgnore(['customer_id' => $target->id, 'tag_id' => $tagId]);
            }
            $counts['tags'] = $sourceTags->count();
            DB::table('customer_tag')->where('customer_id', $source->id)->delete();

            if (Schema::hasTable('custom_field_values')) {
                $counts['custom_fields'] = DB::table('custom_field_values')
                    ->where('fieldable_type', $source->getMorphClass())->where('fieldable_id', $source->id)
                    ->update(['fieldable_id' => $target->id]);
            }

            foreach (['invoices', 'payments', 'quotations', 'sales_returns', 'credit_notes', 'journal_lines', 'attachments'] as $table) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'customer_id')) {
                    $counts[$table] = DB::table($table)->where('customer_id', $source->id)->update(['customer_id' => $target->id]);
                }
            }

            $source->forceFill(['status' => 'merged', 'merged_into_id' => $target->id, 'updated_by' => $userId])->save();
            DB::table('customer_merges')->insert([
                'source_customer_id' => $source->id,
                'target_customer_id' => $target->id,
                'merged_by' => $userId,
                'moved_counts' => json_encode($counts, JSON_THROW_ON_ERROR),
                'reason' => $reason,
                'created_at' => now(),
            ]);
            $this->audit->log('customer.merged', $target, metadata: [
                'source_customer_id' => $source->id,
                'source_customer_code' => $source->customer_code,
                'moved_counts' => $counts,
                'reason' => $reason,
            ]);

            return $target->fresh();
        }, 5);
    }
}
