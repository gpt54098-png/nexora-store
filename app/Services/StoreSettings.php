<?php

namespace App\Services;

use App\Models\Setting;

/**
 * The store's own identity — phone numbers, wallet numbers, delivery windows — stored in
 * the settings table so Bilal can change them from the dashboard without a deploy.
 *
 * Every getter falls back to config, and the fallbacks are empty on purpose: nothing here
 * invents a number. What is saved here is exactly what the storefront reads, so a saved
 * number appears on the next page load.
 */
final class StoreSettings
{
    public const KEYS = [
        'phone' => 'store.phone',
        'whatsapp' => 'store.whatsapp',
        'vodafone_cash' => 'payments.vodafone_cash',
        'instapay' => 'payments.instapay',
    ];

    public function get(string $field): ?string
    {
        $key = self::KEYS[$field] ?? null;

        if (! $key) {
            return null;
        }

        $stored = Setting::get($key);

        if ($stored !== null && $stored !== '') {
            return $stored;
        }

        $config = $field === 'phone' || $field === 'whatsapp'
            ? config('store.'.$field)
            : config('services.payments.'.$field);

        return $config ?: null;
    }

    public function put(string $field, ?string $value): void
    {
        $key = self::KEYS[$field] ?? null;

        if (! $key) {
            return;
        }

        Setting::put($key, $value === '' ? null : $value);
    }

    /**
     * Wallets appear as soon as a number exists, unless the toggle says otherwise. Saving
     * a number must be enough to make the method usable — that is the whole point of the
     * screen.
     */
    public function walletsEnabled(): bool
    {
        $stored = Setting::get('payments.wallets_enabled');

        if ($stored !== null) {
            return filter_var($stored, FILTER_VALIDATE_BOOL);
        }

        return (bool) config('services.payments.wallets_enabled')
            || $this->get('vodafone_cash') !== null
            || $this->get('instapay') !== null;
    }

    /** COD orders are confirmed on WhatsApp only when a WhatsApp number exists to use. */
    public function confirmationChannel(): ?string
    {
        return $this->get('whatsapp') ? 'whatsapp' : null;
    }

    /** @return array<string,?string> */
    public function all(): array
    {
        return [
            'phone' => $this->get('phone'),
            'whatsapp' => $this->get('whatsapp'),
            'vodafone_cash' => $this->get('vodafone_cash'),
            'instapay' => $this->get('instapay'),
        ];
    }
}
