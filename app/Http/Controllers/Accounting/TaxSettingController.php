<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TaxSettingController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('accounting/TaxSetting', [
            'taxRate' => (float) AppSetting::get('tax_rate', 0),
            'pph23Rate' => (float) AppSetting::get('pph23_rate', 2),
            'pphFinalRate' => (float) AppSetting::get('pph_final_rate', 1.7),
            'status' => session('status'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'pph23_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pph_final_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        AppSetting::set('tax_rate', (string) $validated['tax_rate']);

        foreach (['pph23_rate', 'pph_final_rate'] as $key) {
            if (isset($validated[$key])) {
                AppSetting::set($key, (string) $validated[$key]);
            }
        }

        return to_route('accounting.tax-setting.edit')->with('status', 'tax-rate-updated');
    }
}
