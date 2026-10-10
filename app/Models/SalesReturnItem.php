<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['invoice_item_id', 'product_id', 'description', 'quantity', 'rate', 'tax_amount', 'line_total', 'cost_snapshot'])]
class SalesReturnItem extends Model {}
