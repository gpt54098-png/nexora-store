<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    public function index(Request $request)
    {
        $orders = Order::query()
            ->with(['items', 'trader:id,name'])
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('sync_state'), fn ($query) => $query->where('sync_state', $request->string('sync_state')))
            ->latest('id')
            ->paginate($request->integer('per_page', 30));

        return response()->json($orders);
    }

    public function show(Order $order)
    {
        return response()->json(['order' => $order->load(['items', 'trader'])]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'channel' => ['nullable', Rule::in(['online', 'wholesale', 'pos'])],
            'trader_id' => ['nullable', 'integer', 'exists:traders,id'],
            'customer_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:255'],
            'shipping_zone_id' => ['nullable', 'integer', 'exists:shipping_zones,id'],
            'payment_method' => ['nullable', Rule::in(['cash', 'wallet', 'credit'])],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.unit' => ['required', Rule::in(['kilo', 'half', 'quarter', 'gram', 'piece', 'box', 'carton'])],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        $order = $this->orders->create($data, $request->user());

        return response()->json(['order' => $order], 201);
    }

    public function status(Request $request, Order $order)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Order::STATUSES)],
        ]);

        $order = $this->orders->updateStatus($order, $data['status'], $request->user());

        return response()->json(['order' => $order->load('items')]);
    }

    public function cancel(Request $request, Order $order)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $order = $this->orders->cancel($order, $data['reason'] ?? null, $request->user());

        return response()->json(['order' => $order->load('items')]);
    }
}
