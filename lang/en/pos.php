<?php

declare(strict_types=1);

return [
    'unit_piece' => 'piece',

    'messages' => [
        'sale_created' => 'POS sale invoice created, posted, and inventory deducted successfully.',
        'cash_sale_transaction' => 'Cash sale - Invoice :invoice_number',
        'auto_goods_delivery_notes' => 'Automatic goods delivery for POS sale invoice: :invoice_number',
        'opening_balance_transaction' => 'Shift opening cash balance',
        'closing_balance_transaction' => 'Shift closing cash count',
        'cash_in_recorded' => 'Cash-in movement recorded successfully.',
        'cash_out_recorded' => 'Cash-out movement recorded successfully.',
    ],

    'errors' => [
        'shift_not_found' => 'The selected shift was not found.',
        'shift_closed' => 'The selected shift is closed. Cannot complete a sale on a closed shift.',
        'shift_belongs_to_another_user' => 'You cannot use a shift belonging to another user.',
        'user_already_has_open_shift' => 'You already have an open shift (:number). Please close it before opening a new one.',
        'payment_method_not_found' => 'The selected payment method is invalid or does not exist.',
        'payment_method_inactive' => 'The selected payment method is inactive and cannot be used.',
        'default_warehouse_missing' => 'The default warehouse is missing or not configured in the system.',
        'customer_not_found' => 'The selected customer was not found.',
        'items_required' => 'At least one item must be added to the invoice.',
        'invalid_product_id' => 'Invalid product identifier.',
        'product_not_found' => 'The requested product (#:id) was not found.',
        'product_inactive' => "Product ':name' is inactive and cannot be sold.",
        'idempotency_payload_mismatch' => 'The client_uuid has already been used with a different request payload.',
        'duplicate_product_price_mismatch' => 'Duplicate product lines in the same invoice must have the same unit price.',
        'duplicate_product_discount_mismatch' => 'Duplicate product lines in the same invoice must have the same discount configuration.',
        'invalid_cash_movement_amount' => 'Cash movement amount must be greater than zero.',
        'invalid_item_quantity' => 'Each item quantity must be a valid decimal greater than zero.',
        'invalid_unit_price' => 'Item unit price must be a valid non-negative decimal.',
        'negative_unit_price' => "Selling price for product ':product' cannot be negative.",
        'invalid_item_discount_type' => 'Invalid item discount type.',
        'invalid_item_discount_value' => 'Invalid item discount value.',
        'negative_item_discount' => 'Item discount value cannot be negative.',
        'item_discount_percentage_range' => 'Item discount percentage must be between 0 and 100.',
        'invalid_invoice_discount_type' => 'Invalid invoice discount type.',
        'invalid_invoice_discount_value' => 'Invalid invoice discount value.',
        'negative_invoice_discount' => 'Invoice discount value cannot be negative.',
        'invoice_discount_percentage_range' => 'Invoice discount percentage must be between 0 and 100.',
        'barcode_required' => 'Please enter a barcode to search.',
        'barcode_not_found' => 'No product was found matching this barcode.',
    ],
];
