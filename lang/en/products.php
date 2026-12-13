<?php

return [

    'validation' => [
        'name_required' => 'The book name is required.',
        'name_max' => 'The book name may not exceed 255 characters.',
        'barcode_unique' => 'This barcode has already been taken.',
        'purchase_price_required' => 'The purchase price is required.',
        'purchase_price_min' => 'The purchase price cannot be negative.',
        'selling_price_required' => 'The selling price is required.',
        'selling_price_min' => 'The selling price cannot be negative.',
        'selling_price_gt' => 'The selling price must be greater than the purchase price.',
        'related_products_invalid' => 'One of the selected related books does not exist.',
        'related_products_max' => 'You cannot select more than 20 related books.',
        'related_products_distinct' => 'The same book cannot be selected twice as related.',
        'related_products_self' => 'A book cannot be related to itself.',
        'discount_price_numeric' => 'The discounted price must be a valid positive number.',
        'discount_price_lt_selling' => 'The discounted price must be less than the selling price.',
        'discount_price_gt_purchase' => 'The discounted price must be greater than the purchase price.',
        'category_id_exists' => 'The selected category does not exist or is unavailable.',
        'publication_year_range' => 'The publication year must be between 1000 and 2100.',
        'pages_count_range' => 'The number of pages must be a whole number between 1 and 100000.',
        'volumes_count_range' => 'The number of volumes must be a whole number between 1 and 1000.',
        'language_max' => 'The language may not exceed 100 characters.',
        'paper_type_max' => 'The paper type may not exceed 100 characters.',
        'binding_type_max' => 'The binding type may not exceed 100 characters.',
        'size_max' => 'The size may not exceed 50 characters.',
        'table_of_contents_max' => 'The table of contents is too long.',
        'description_max' => 'The description is too long.',
    ],

    'barcode_print' => [
        'items_required' => 'Select at least one product to print.',
        'items_max' => 'You cannot print more than 200 products at once.',
        'product_missing' => 'One of the selected products does not exist.',
        'copies_range' => 'Copies must be between 1 and 500.',
    ],

    'category_image_invalid' => 'The category image must be a JPG, PNG, WebP or GIF file.',
    'category_image_max' => 'The category image may not be larger than :max MB.',
    'parent_must_be_top_level' => 'The parent category must be a top-level category.',
    'parent_invalid' => 'A category cannot be its own parent.',
    'delete_has_children' => 'Cannot delete a category that still has subcategories.',
    'stock_input_account_not_found' => 'The selected stock input account does not exist.',
    'stock_input_account_inactive' => 'The selected stock input account must be active.',
    'stock_input_account_invalid_type' => 'The stock input account must be of type current_assets.',
    'income_account_not_found' => 'The selected income account does not exist.',
    'income_account_inactive' => 'The selected income account must be active.',
    'income_account_invalid_type' => 'The income account must be of type income.',

];
