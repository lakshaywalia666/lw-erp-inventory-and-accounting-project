<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('users.create') === true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'alpha_dash', 'max:80', 'unique:users,username'],
            'email' => ['required', 'email:rfc', 'max:190', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['required', 'confirmed', 'string', 'min:12', 'max:4096'],
            'status' => ['required', Rule::in(['active', 'disabled'])],
            'role' => ['required', 'string', 'exists:roles,name'],
            'require_password_change' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function ($validator): void {
            if ($this->string('role')->toString() === 'Owner' && ! $this->user()?->isOwner()) {
                $validator->errors()->add('role', 'Only an Owner can assign the Owner role.');
            }
        }];
    }
}
