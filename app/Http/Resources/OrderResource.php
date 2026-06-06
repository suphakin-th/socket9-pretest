<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'status'      => $this->status,
            'quantity'    => $this->quantity,
            'unit_price'  => $this->unit_price,
            'total_price' => $this->total_price,
            'user'        => [
                'id'    => $this->user?->id,
                'name'  => $this->user?->name,
                'email' => $this->user?->email,
            ],
            'product' => [
                'id'    => $this->product?->id,
                'name'  => $this->product?->name,
                'price' => $this->product?->price,
            ],
            'sale_event' => [
                'id'   => $this->saleEvent?->id,
                'name' => $this->saleEvent?->name,
            ],
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
