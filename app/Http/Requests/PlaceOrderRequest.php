<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id'    => 'required|integer|exists:products,id',
            'sale_event_id' => 'required|integer|exists:sale_events,id',
            'quantity'      => 'integer|min:1|max:100',
        ];
    }
}
