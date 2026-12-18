<?php

/**
 * What the storefront shows about the shop itself.
 *
 * Every value here is optional and has NO fallback on purpose: a placeholder phone number
 * in a footer is a number a customer might actually call. Empty means the line is not
 * rendered at all.
 */
return [
    'phone' => env('STORE_PHONE'),
    'whatsapp' => env('STORE_WHATSAPP'),
    'hours' => env('STORE_HOURS'),
];
