<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('users.edit') === true;
    }

    public function rules(): array
    {
        $target = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'alpha_dash', 'max:80', Rule::unique('users')->ignore($target)],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users')->ignore($target)],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['nullable', 'confirmed', 'string', 'min:12', 'max:4096'],
            'status' => ['required', Rule::in(['active', 'disabled'])],
            'role' => ['required', 'string', 'exists:roles,name'],
            'require_password_change' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function ($validator): void {
            $target = $this->route('user');
            if ($this->string('role')->toString() === 'Owner' && ! $this->user()?->isOwner()) {
                $validator->errors()->add('role', 'Only an Owner can assign the Owner role.');
            }
            if ($target?->isOwner() && ($this->string('role')->toString() !== 'Owner' || $this->string('status')->toString() !== 'active')) {
                $validator->errors()->add('role', 'Owner accounts cannot be disabled or demoted here.');
            }
        }];
    }
}
