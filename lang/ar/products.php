<?php

return [

    'validation' => [
        'name_required' => 'اسم الكتاب مطلوب.',
        'name_max' => 'اسم الكتاب لا يزيد عن 255 حرفًا.',
        'barcode_unique' => 'هذا الباركود مستخدم بالفعل لمنتج آخر.',
        'purchase_price_required' => 'سعر الشراء مطلوب.',
        'purchase_price_min' => 'سعر الشراء لا يمكن أن يكون سلبيًا.',
        'selling_price_required' => 'سعر البيع مطلوب.',
        'selling_price_min' => 'سعر البيع لا يمكن أن يكون سلبيًا.',
        'selling_price_gt' => 'سعر البيع يجب أن يكون أكبر من سعر الشراء.',
        'related_products_invalid' => 'أحد الكتب المرتبطة المحددة غير موجود.',
        'related_products_max' => 'لا يمكن اختيار أكثر من 20 كتابًا مرتبطًا.',
        'related_products_distinct' => 'لا يمكن تكرار نفس الكتاب في الكتب المرتبطة.',
        'related_products_self' => 'لا يمكن ربط الكتاب بنفسه.',
        'discount_price_numeric' => 'السعر بعد الخصم يجب أن يكون رقمًا صحيحًا موجبًا.',
        'discount_price_lt_selling' => 'السعر بعد الخصم يجب أن يكون أقل من سعر البيع.',
        'discount_price_gt_purchase' => 'السعر بعد الخصم يجب أن يكون أكبر من سعر الشراء.',
        'category_id_exists' => 'التصنيف المحدد غير موجود أو غير متاح.',
        'publication_year_range' => 'سنة النشر يجب أن تكون بين 1000 و2100.',
        'pages_count_range' => 'عدد الصفحات يجب أن يكون رقمًا صحيحًا بين 1 و100000.',
        'volumes_count_range' => 'عدد الأجزاء يجب أن يكون رقمًا صحيحًا بين 1 و1000.',
        'language_max' => 'اللغة لا تزيد عن 100 حرف.',
        'paper_type_max' => 'نوع الورق لا يزيد عن 100 حرف.',
        'binding_type_max' => 'نوع التجليد لا يزيد عن 100 حرف.',
        'size_max' => 'المقاس لا يزيد عن 50 حرفًا.',
        'table_of_contents_max' => 'الفهرس طويل جدًا.',
        'description_max' => 'الوصف طويل جدًا.',
    ],

    'barcode_print' => [
        'items_required' => 'اختر منتجًا واحدًا على الأقل للطباعة.',
        'items_max' => 'لا يمكن طباعة أكثر من 200 منتج في المرة الواحدة.',
        'product_missing' => 'أحد المنتجات المحددة غير موجود.',
        'copies_range' => 'عدد النسخ يجب أن يكون بين 1 و500.',
    ],

    'category_image_invalid' => 'صورة التصنيف يجب أن تكون بصيغة JPG أو PNG أو WebP أو GIF.',
    'category_image_max' => 'حجم صورة التصنيف لا يزيد عن :max ميجابايت.',
    'parent_must_be_top_level' => 'التصنيف الأب يجب أن يكون تصنيفًا رئيسيًا فقط.',
    'parent_invalid' => 'لا يمكن أن يكون التصنيف أبًا لنفسه.',
    'delete_has_children' => 'لا يمكن حذف تصنيف لديه تصنيفات فرعية.',
    'stock_input_account_not_found' => 'حساب وسيط استلام المخزون المحدد غير موجود.',
    'stock_input_account_inactive' => 'حساب وسيط استلام المخزون المحدد غير نشط.',
    'stock_input_account_invalid_type' => 'يجب أن يكون حساب وسيط استلام المخزون من نوع الأصول المتداولة (current_assets).',
    'income_account_not_found' => 'حساب الدخل المحدد غير موجود.',
    'income_account_inactive' => 'حساب الدخل المحدد غير نشط.',
    'income_account_invalid_type' => 'يجب أن يكون حساب الدخل من نوع الإيرادات (income).',

];
