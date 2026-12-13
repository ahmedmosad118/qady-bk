<?php

namespace App\Http\Requests\Product;

use App\Models\Product;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends StoreProductRequest
{
    /**
     * The product being edited ($id bound by the route).
     */
    public function product(): Product
    {
        return $this->route('product');
    }

    public function rules(): array
    {
        $rules = $this->productRules();

        $product = $this->product();

        $rules['barcode'] = [
            'nullable', 'string', 'max:100',
            Rule::unique('products', 'barcode')->ignore($product->id),
        ];

        $rules['related_product_ids.*'][] = Rule::notIn([$product->id]);

        return $rules;
    }
}
