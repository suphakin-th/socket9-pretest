<?php

namespace App\Http\Controllers;

use App\Http\Requests\PlaceOrderRequest;
use App\Http\Resources\OrderResource;
use App\Repositories\Interfaces\OrderRepositoryInterface;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService              $orderService,
        private readonly OrderRepositoryInterface  $orders,
    ) {}

    public function store(PlaceOrderRequest $request): JsonResponse
    {
        $order = $this->orderService->placeOrder(
            userId:      $request->user()->id,
            productId:   $request->integer('product_id'),
            saleEventId: $request->integer('sale_event_id'),
            quantity:    $request->integer('quantity', 1),
            ipAddress:   $request->ip(),
        );

        return response()->json(new OrderResource($order), 201);
    }

    public function show(int $id): JsonResponse
    {
        $order = $this->orders->findOrFail($id);

        abort_if($order->user_id !== request()->user()->id, 403, 'Forbidden.');

        return response()->json(new OrderResource($order));
    }

    public function dashboard(): AnonymousResourceCollection
    {
        // Cache the query results for 60 seconds.
        // Invalidated by UpdateDashboardCache job when a new order is placed.
        $orders = Cache::remember('dashboard:orders:page:'.request('page', 1), 60, fn() => $this->orders->paginateDashboard(50));

        return OrderResource::collection($orders);
    }
}
