<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaleEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'description' => $this->description,
            'status'      => $this->status,
            'starts_at'   => $this->starts_at?->toISOString(),
            'ends_at'     => $this->ends_at?->toISOString(),
            'products'    => ProductResource::collection($this->whenLoaded('products')),
        ];
    }
}
