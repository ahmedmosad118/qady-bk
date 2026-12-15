<?php

namespace App\Http\Requests\Product;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    /**
     * Maximum number of manually related ("you may also like") books per product.
     */
    public const int MAX_RELATED_PRODUCTS = 20;

    /**
     * Maximum cover image size in kilobytes (5 MB).
     */
    public const int MAX_COVER_IMAGE_KB = 5120;

    /**
     * Maximum table of contents file size in kilobytes (10 MB).
     */
    public const int MAX_TABLE_OF_CONTENTS_KB = 10240;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Shared product rules for store/update.
     */
    public function productRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'barcode' => [
                'nullable', 'string', 'max:100',
                Rule::unique('products', 'barcode')->ignore(null),
            ],
            'author' => ['nullable', 'string', 'max:255'],
            'publisher' => ['nullable', 'string', 'max:255'],
            'edition' => ['nullable', 'string', 'max:100'],
            'publication_year' => ['nullable', 'integer', 'min:1000', 'max:2100'],
            'cover_image' => ['nullable', 'string', 'max:255'],
            'cover_image_file' => [
                'nullable',
                'file',
                'mimetypes:'.implode(',', Product::IMAGE_MIME_TYPES),
                'max:'.self::MAX_COVER_IMAGE_KB,
            ],
            'remove_cover_image' => ['sometimes', 'boolean'],
            'pages_count' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'language' => ['nullable', 'string', 'max:100'],
            'volumes_count' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'paper_type' => ['nullable', 'string', 'max:100'],
            'binding_type' => ['nullable', 'string', 'max:100'],
            'size' => ['nullable', 'string', 'max:50'],
            'table_of_contents' => ['nullable', 'string', 'max:65000'],
            'table_of_contents_file' => [
                'nullable',
                'file',
                'mimetypes:'.implode(',', Product::TABLE_OF_CONTENTS_MIME_TYPES),
                'max:'.self::MAX_TABLE_OF_CONTENTS_KB,
            ],
            'remove_table_of_contents_file' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:65000'],
            'purchase_price' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'selling_price' => [
                'required', 'numeric', 'min:0',
                Rule::when(is_numeric($this->input('purchase_price')), 'gt:purchase_price'),
                'max:9999999999',
            ],
            'discount_price' => [
                'nullable', 'numeric', 'min:0',
                Rule::when(is_numeric($this->input('selling_price')), 'lt:selling_price'),
                Rule::when(is_numeric($this->input('purchase_price')), 'gt:purchase_price'),
                'max:9999999999',
            ],
            'related_product_ids' => ['sometimes', 'array', 'max:'.self::MAX_RELATED_PRODUCTS],
            'related_product_ids.*' => [
                'integer', 'distinct',
                Rule::exists('products', 'id')->whereNull('deleted_at'),
            ],
            'is_active' => ['required', 'boolean'],
            'show_in_shop' => ['sometimes', 'boolean'],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists(ProductCategory::class, 'id')->where('is_active', true),
            ],
        ];
    }

    public function rules(): array
    {
        return $this->productRules();
    }

    public function messages(): array
    {
        $l = __('products.validation');

        return [
            'name.required' => $l['name_required'],
            'name.max' => $l['name_max'],
            'barcode.unique' => $l['barcode_unique'],
            'purchase_price.required' => $l['purchase_price_required'],
            'purchase_price.numeric' => $l['purchase_price_required'],
            'purchase_price.min' => $l['purchase_price_min'],
            'selling_price.required' => $l['selling_price_required'],
            'selling_price.numeric' => $l['selling_price_required'],
            'selling_price.min' => $l['selling_price_min'],
            'selling_price.gt' => $l['selling_price_gt'],
            'discount_price.numeric' => $l['discount_price_numeric'],
            'discount_price.min' => $l['discount_price_numeric'],
            'discount_price.max' => $l['discount_price_numeric'],
            'discount_price.lt' => $l['discount_price_lt_selling'],
            'discount_price.gt' => $l['discount_price_gt_purchase'],
            'category_id.exists' => $l['category_id_exists'],
            'related_product_ids.array' => $l['related_products_invalid'],
            'related_product_ids.max' => $l['related_products_max'],
            'related_product_ids.*.integer' => $l['related_products_invalid'],
            'related_product_ids.*.distinct' => $l['related_products_distinct'],
            'related_product_ids.*.exists' => $l['related_products_invalid'],
            'related_product_ids.*.not_in' => $l['related_products_self'],
            'publication_year.integer' => $l['publication_year_range'],
            'publication_year.min' => $l['publication_year_range'],
            'publication_year.max' => $l['publication_year_range'],
            'pages_count.integer' => $l['pages_count_range'],
            'pages_count.min' => $l['pages_count_range'],
            'pages_count.max' => $l['pages_count_range'],
            'volumes_count.integer' => $l['volumes_count_range'],
            'volumes_count.min' => $l['volumes_count_range'],
            'volumes_count.max' => $l['volumes_count_range'],
            'language.max' => $l['language_max'],
            'paper_type.max' => $l['paper_type_max'],
            'binding_type.max' => $l['binding_type_max'],
            'size.max' => $l['size_max'],
            'table_of_contents.max' => $l['table_of_contents_max'],
            'description.max' => $l['description_max'],
            'cover_image_file.file' => $l['cover_image_file_invalid'],
            'cover_image_file.mimetypes' => $l['cover_image_file_invalid'],
            'cover_image_file.max' => __('products.validation.cover_image_file_max', ['max' => self::MAX_COVER_IMAGE_KB / 1024]),
            'table_of_contents_file.file' => $l['table_of_contents_file_invalid'],
            'table_of_contents_file.mimetypes' => $l['table_of_contents_file_invalid'],
            'table_of_contents_file.max' => __('products.validation.table_of_contents_file_max', ['max' => self::MAX_TABLE_OF_CONTENTS_KB / 1024]),
        ];
    }

    /**
     * Empty text values for nullable string fields are normalized to null so a
     * blank form input never stores "" (e.g. barcode must stay nullable).
     */
    protected function prepareForValidation(): void
    {
        $nullableFields = [
            'barcode', 'author', 'publisher', 'edition', 'cover_image',
            'pages_count', 'language', 'volumes_count', 'paper_type', 'binding_type', 'size',
            'table_of_contents', 'description', 'discount_price',
        ];

        foreach ($nullableFields as $field) {
            if (is_string($this->input($field)) && trim($this->input($field)) === '') {
                $this->merge([$field => null]);
            }
        }

        if ($this->has('related_product_ids') && $this->input('related_product_ids') === null) {
            $this->merge(['related_product_ids' => []]);
        }
    }
}
