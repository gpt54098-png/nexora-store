<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccountEntry;
use App\Models\Product;
use App\Models\Trader;
use App\Models\TraderPrice;
use Illuminate\Http\Request;

class TraderController extends Controller
{
    public function index()
    {
        $traders = Trader::query()->orderBy('name')->get()->map(fn (Trader $trader) => [
            'id' => $trader->id,
            'name' => $trader->name,
            'company_name' => $trader->company_name,
            'phone' => $trader->phone,
            'credit_limit' => $trader->credit_limit,
            'balance' => $trader->balance(),
            'available_credit' => $trader->availableCredit(),
            'is_active' => $trader->is_active,
        ]);

        return response()->json(['traders' => $traders]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:32'],
            'email' => ['nullable', 'email'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'opening_balance' => ['nullable', 'numeric'],
        ]);

        $trader = Trader::create($data);

        if (! empty($data['opening_balance'])) {
            AccountEntry::create([
                'trader_id' => $trader->id,
                'type' => 'opening',
                'entry_date' => now()->toDateString(),
                'debit' => max(0, (float) $data['opening_balance']),
                'credit' => max(0, -(float) $data['opening_balance']),
                'note' => 'رصيد افتتاحي',
            ]);
        }

        return response()->json(['trader' => $trader], 201);
    }

    /** كشف حساب: every line, with the running balance. */
    public function statement(Trader $trader)
    {
        $entries = $trader->entries()->orderBy('entry_date')->orderBy('id')->get();
        $running = (float) $trader->opening_balance;

        $lines = $entries->map(function (AccountEntry $entry) use (&$running) {
            $running = round($running + (float) $entry->debit - (float) $entry->credit, 2);

            return [
                'id' => $entry->id,
                'date' => $entry->entry_date->toDateString(),
                'type' => $entry->type,
                'debit' => $entry->debit,
                'credit' => $entry->credit,
                'balance' => $running,
                'order_number' => $entry->order_number,
                'note' => $entry->note,
            ];
        });

        return response()->json([
            'trader' => $trader->only(['id', 'name', 'phone', 'credit_limit']),
            'opening_balance' => (float) $trader->opening_balance,
            'balance' => $trader->balance(),
            'available_credit' => $trader->availableCredit(),
            'lines' => $lines,
        ]);
    }

    /** A trader's own price for a product (their wholesale price). */
    public function setPrice(Request $request, Trader $trader, Product $product)
    {
        $data = $request->validate([
            'price' => ['required', 'numeric', 'min:0'],
            'carton_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $price = TraderPrice::updateOrCreate(
            ['trader_id' => $trader->id, 'product_id' => $product->id],
            $data,
        );

        return response()->json(['price' => $price]);
    }

    public function prices(Trader $trader)
    {
        return response()->json(['prices' => $trader->prices()->get()]);
    }
}
