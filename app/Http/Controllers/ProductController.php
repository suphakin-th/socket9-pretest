<?php

namespace App\Http\Controllers;

use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $keyword  = $request->string('q')->trim();
        $products = Product::when($keyword->isNotEmpty(), function ($query) use ($keyword) {
                $query->where('name', 'like', '%'.$keyword.'%');
            })
            ->latest()
            ->paginate(20);

        return ProductResource::collection($products);
    }

    public function show(Product $product): JsonResponse
    {
        return response()->json(new ProductResource($product));
    }
}
