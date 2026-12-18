<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    /*
     * Where the money lands. Card is deferred by Bilal's decision (١٨/١٢/٢٠٢٦) but the
     * method list is built so adding it later is one entry, not a redesign.
     * An empty number means "not ready yet": the screen shows the method as not ready
     * instead of hiding it, and an order cannot be placed against it.
     */
    'payments' => [
        // Bilal has no wallet accounts, so the store launches cash-on-delivery only. The
        // wallet methods stay wired: turning them on is a toggle plus a number, not a
        // rebuild. While off they are not returned to the storefront at all — a payment
        // option the buyer cannot use costs conversions.
        'wallets_enabled' => env('PAYMENT_WALLETS_ENABLED', false),
        'vodafone_cash' => env('PAYMENT_VODAFONE_CASH'),
        'instapay' => env('PAYMENT_INSTAPAY'),
    ],

    'erp' => [
        'enabled' => env('ERP_ENABLED', false),
        'base_url' => env('ERP_BASE_URL'),
        'api_key' => env('ERP_API_KEY'),
        'timeout' => env('ERP_TIMEOUT', 8),
        // The ERP confirms (and reserves) on /confirm. 'separate' is kept for the
        // case Bilal decides a standalone reservation API should exist.
        'reservation_mode' => env('ERP_RESERVATION_MODE', 'at_confirm'),
        // /confirm locks the warehouse's stock rows; it needs more room than a read.
        'confirm_timeout' => env('ERP_CONFIRM_TIMEOUT', 20),
        // 'draft_confirm' today (draft then /confirm). The ERP is adding an atomic
        // /confirm-now endpoint; switching to 'confirm_now' makes it one call.
        'order_mode' => env('ERP_ORDER_MODE', 'draft_confirm'),
        // The warehouse every sales order ships from — the ERP has no default.
        'warehouse_id' => env('ERP_WAREHOUSE_ID'),
        // Auto-provision a guest buyer as an ERP customer at first checkout. Off until
        // the ERP confirms it has a customer-create endpoint (and its shape).
        'customer_provisioning' => env('ERP_CUSTOMER_PROVISIONING', false),
        'customer_create_path' => env('ERP_CUSTOMER_CREATE_PATH', '/customers'),
        'customer_by_phone_path' => env('ERP_CUSTOMER_BY_PHONE_PATH', '/customers/by-phone/{phone}'),
        'invoice_path' => env('ERP_INVOICE_PATH', '/sales-invoices/{orderId}'),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
