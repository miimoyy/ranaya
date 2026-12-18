<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PlatformSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings.edit', [
            'settings' => [
                'platform_fee_percent' => PlatformSetting::getValue('platform_fee_percent', 5),
                'shipping_base_fee' => PlatformSetting::getValue('shipping_base_fee', 8000),
                'shipping_per_km_fee' => PlatformSetting::getValue('shipping_per_km_fee', 2000),
                'platform_bank_name' => PlatformSetting::getValue('platform_bank_name', 'BCA'),
                'platform_account_number' => PlatformSetting::getValue('platform_account_number', '8800123456'),
                'platform_account_holder' => PlatformSetting::getValue('platform_account_holder', 'PT Ranaya Ekonomi Lokal'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'platform_fee_percent' => ['required', 'numeric', 'min:0', 'max:25'],
            'shipping_base_fee' => ['required', 'integer', 'min:0', 'max:100000'],
            'shipping_per_km_fee' => ['required', 'integer', 'min:0', 'max:50000'],
            'platform_bank_name' => ['required', 'string', 'max:80'],
            'platform_account_number' => ['required', 'string', 'max:60'],
            'platform_account_holder' => ['required', 'string', 'max:120'],
        ], [], [
            'platform_fee_percent' => 'biaya layanan (%)',
            'shipping_base_fee' => 'tarif dasar ongkir',
            'shipping_per_km_fee' => 'tarif ongkir per km',
            'platform_bank_name' => 'bank platform',
            'platform_account_number' => 'rekening platform',
            'platform_account_holder' => 'atas nama rekening',
        ]);

        foreach ($validated as $key => $value) {
            PlatformSetting::setValue($key, $value);
        }

        AuditLog::record('platform.settings_updated', null, $validated);

        return back()->with('success', 'Pengaturan platform diperbarui.');
    }
}
