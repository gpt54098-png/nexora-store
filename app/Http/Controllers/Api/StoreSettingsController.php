<?php

namespace App\Http\Controllers\Api;

use App\Models\ShippingZone;
use App\Services\StoreSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The store's identity, editable from the dashboard.
 *
 * Saving here changes what customers see on the next page load: the footer contact block,
 * the merchant-account buttons, the wallet methods and the COD confirmation channel all read
 * these values. No rebuild, no deploy.
 */
class StoreSettingsController
{
    /** An Egyptian mobile: 010/011/012/015 followed by 8 digits. Wallets use the same shape. */
    private const MOBILE = '/^01[0125][0-9]{8}$/';

    public function show(StoreSettings $settings): JsonResponse
    {
        return response()->json([
            'settings' => $settings->all(),
            'wallets_enabled' => $settings->walletsEnabled(),
            'confirmation_channel' => $settings->confirmationChannel(),
            'zones' => ShippingZone::query()
                ->orderBy('sort_order')
                ->get(['id', 'name', 'fee', 'free_over', 'min_order', 'delivery_time']),
        ]);
    }

    public function update(Request $request, StoreSettings $settings): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['nullable', 'string', 'regex:'.self::MOBILE],
            'whatsapp' => ['nullable', 'string', 'regex:'.self::MOBILE],
            'vodafone_cash' => ['nullable', 'string', 'regex:'.self::MOBILE],
            'instapay' => ['nullable', 'string', 'regex:'.self::MOBILE],
            'delivery_times' => ['nullable', 'array'],
            'delivery_times.*' => ['nullable', 'string', 'max:40'],
        ], [
            'phone.regex' => 'رقم الموبايل لازم يبدأ بـ010 أو 011 أو 012 أو 015 ويكون 11 رقم.',
            'whatsapp.regex' => 'رقم الواتساب لازم يبدأ بـ010 أو 011 أو 012 أو 015 ويكون 11 رقم.',
            'vodafone_cash.regex' => 'رقم فودافون كاش لازم يكون رقم موبايل مصري (11 رقم يبدأ بـ010).',
            'instapay.regex' => 'رقم إنستاباي لازم يكون رقم موبايل مصري (11 رقم).',
            'delivery_times.*.max' => 'موعد التوصيل أطول من اللازم — اكتبه في حدود ٤٠ حرف.',
        ]);

        foreach (['phone', 'whatsapp', 'vodafone_cash', 'instapay'] as $field) {
            if (array_key_exists($field, $data)) {
                $settings->put($field, $data[$field]);
            }
        }

        if (! empty($data['delivery_times'])) {
            $this->saveDeliveryTimes($data['delivery_times']);
        }

        return response()->json([
            'settings' => $settings->all(),
            'wallets_enabled' => $settings->walletsEnabled(),
            'confirmation_channel' => $settings->confirmationChannel(),
            'message' => 'اتحفظ. اللي اتغيّر بيظهر في المتجر على طول.',
        ]);
    }

    /** @param array<int|string,?string> $times zone id => window */
    private function saveDeliveryTimes(array $times): void
    {
        foreach ($times as $zoneId => $window) {
            $zone = ShippingZone::query()->find($zoneId);

            if (! $zone) {
                throw ValidationException::withMessages([
                    'delivery_times' => 'فيه منطقة مش موجودة في القايمة ('.$zoneId.').',
                ]);
            }

            $zone->update(['delivery_time' => $window === '' ? null : $window]);
        }
    }
}
