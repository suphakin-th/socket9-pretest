<?php

namespace App\Http\Controllers;

use App\Http\Resources\SaleEventResource;
use App\Models\SaleEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SaleEventController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $events = SaleEvent::with('products:id,name,price')
            ->latest()
            ->paginate(20);

        return SaleEventResource::collection($events);
    }

    public function show(SaleEvent $saleEvent): JsonResponse
    {
        $saleEvent->load('products:id,name,price');

        return response()->json(new SaleEventResource($saleEvent));
    }
}
