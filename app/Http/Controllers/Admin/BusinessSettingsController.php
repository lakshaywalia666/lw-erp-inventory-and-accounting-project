<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateBusinessSettingsRequest;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\BusinessSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\View\View;

class BusinessSettingsController extends Controller
{
    public function edit(BusinessSettings $settings): View
    {
        return view('admin.settings.edit', ['settings' => $settings->all()]);
    }

    public function update(UpdateBusinessSettingsRequest $request, BusinessSettings $settings, AuditLogger $audit): RedirectResponse
    {
        $old = $settings->all();
        $values = Arr::except($request->validated(), ['logo', 'favicon', 'signature', 'stamp', 'upi_qr']);
        foreach (['gst_enabled', 'allow_negative_stock', 'transaction_pin_enabled'] as $boolean) {
            $values[$boolean] = $request->boolean($boolean);
        }
        $values['currency_code'] = strtoupper($values['currency_code']);

        foreach (['logo', 'favicon'] as $field) {
            if ($request->hasFile($field)) {
                $previous = $settings->get($field.'_path');
                $values[$field.'_path'] = $request->file($field)->store('branding', 'public');
                // Prior assets are retained because confirmed documents may reference them.
            }
        }
        foreach (['signature', 'stamp', 'upi_qr'] as $field) {
            if ($request->hasFile($field)) {
                $previous = $settings->get($field.'_path');
                $values[$field.'_path'] = $request->file($field)->store('business-assets', 'local');
                // Prior assets are retained because confirmed documents may reference them.
            }
        }

        $settings->putMany($values, $request->user()->id);
        $audit->log('settings.updated', metadata: ['changed_keys' => array_keys($values)], old: Arr::only($old, array_keys($values)), new: $values);

        return back()->with('status', 'Business settings saved.');
    }
}
