<?php

namespace App\Http\Requests\Customers;

class UpdateCustomerRequest extends StoreCustomerRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('customers.edit') === true;
    }
}
