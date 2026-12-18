<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Setting;
use App\Models\WhatsappMessage;
use App\Support\Arabic;

/**
 * Queues the WhatsApp messages an order needs. Sending itself runs from the
 * queue worker once a WhatsApp number and provider are configured; the row
 * exists either way so nothing is silently lost.
 */
final class WhatsappNotifier
{
    public function orderCreated(Order $order): void
    {
        $owner = Setting::get('whatsapp_owner_number');

        if (! $owner) {
            return;
        }

        $lines = [$order->items->map(fn ($item) => sprintf(
            '• %s — %s × %s',
            $item->name_snapshot,
            Arabic::number($item->quantity_base),
            Arabic::money($item->line_total),
        ))->implode("\n")];

        $body = implode("\n", [
            'أوردر جديد رقم '.$order->number,
            'العميل: '.$order->customer_name.' — '.$order->phone,
            $order->address ? 'العنوان: '.$order->address : null,
            '',
            $lines[0],
            '',
            'الإجمالي: '.Arabic::money($order->total),
        ]);

        WhatsappMessage::create([
            'order_id' => $order->id,
            'audience' => 'owner',
            'phone' => $owner,
            'template' => 'order_created',
            'body' => trim(preg_replace("/\n{3,}/", "\n\n", $body)),
        ]);
    }

    public function statusChanged(Order $order): void
    {
        $body = 'أوردرك رقم '.$order->number.' بقى: '.(Order::LABELS[$order->status] ?? $order->status)
            ."\nالإجمالي: ".Arabic::money($order->total);

        WhatsappMessage::create([
            'order_id' => $order->id,
            'audience' => 'customer',
            'phone' => $order->phone,
            'template' => 'order_'.$order->status,
            'body' => $body,
        ]);
    }
}
