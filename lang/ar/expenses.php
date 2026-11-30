<?php

return [
    'created_successfully' => 'تم إنشاء المصروف بنجاح.',
    'updated_successfully' => 'تم تحديث المصروف بنجاح.',
    'deleted_successfully' => 'تم حذف المصروف بنجاح.',
    'category_created_successfully' => 'تم إنشاء تصنيف المصروف بنجاح.',
    'category_updated_successfully' => 'تم تحديث تصنيف المصروف بنجاح.',
    'category_deleted_successfully' => 'تم حذف تصنيف المصروف بنجاح.',
    'attachment_uploaded_successfully' => 'تم رفع المرفقات بنجاح.',
    'attachment_deleted_successfully' => 'تم حذف المرفق بنجاح.',
    'errors' => [
        'cannot_delete_used_category' => 'لا يمكن حذف تصنيف المصروف لارتباطه بمصروفات مسجلة.',
        'cannot_modify_posted_expense' => 'لا يمكن تعديل أو تغيير مصروف مرحّل.',
        'cannot_modify_cancelled_expense' => 'لا يمكن تعديل أو تغيير مصروف ملغى.',
        'cannot_delete_posted_expense' => 'لا يمكن حذف مصروف مرحّل.',
        'cannot_delete_cancelled_expense' => 'لا يمكن حذف مصروف ملغى.',
        'cannot_post_cancelled_expense' => 'لا يمكن ترحيل مصروف ملغى.',
        'expense_already_posted' => 'هذا المصروف مرحّل بالفعل.',
        'cannot_cancel_posted_expense' => 'لا يمكن إلغاء مصروف مرحّل.',
        'expense_already_cancelled' => 'هذا المصروف ملغى بالفعل.',
        'at_least_one_item' => 'يجب أن يحتوي المصروف على بند واحد على الأقل.',
        'item_amount_positive' => 'يجب أن يكون مبلغ كل بند أكبر من صفر.',
        'total_positive' => 'يجب أن يكون إجمالي المصروف أكبر من صفر.',
        'invalid_item_id' => 'البند المحدد لا ينتمي إلى هذا المصروف.',
        'duplicate_item_id' => 'تم إرسال معرف بند مكرر.',
        'invalid_attachment_id' => 'المرفق المحدد لا ينتمي إلى هذا البند.',
        'attachment_not_found' => 'تعذر العثور على ملف المرفق.',
    ],
    'messages' => [
        'cancellation_reason_note' => 'سبب الإلغاء: :reason',
    ],
];
