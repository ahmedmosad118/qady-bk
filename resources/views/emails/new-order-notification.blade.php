<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>إشعار طلب جديد</title>
</head>
<body style="font-family: Tahoma, Arial, sans-serif; background-color: #f8f6f2; color: #162133; padding: 24px;">
    <div style="max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e5e0d8; border-radius: 12px; padding: 28px;">
        <h2 style="margin: 0 0 12px; color: #9E1B32;">طلب جديد في متجر دار القاضي</h2>
        <p><strong>رقم الطلب:</strong> <span dir="ltr">{{ $orderSummary['order_number'] ?? '' }}</span></p>
        <p><strong>العميل:</strong> {{ $orderSummary['customer_name'] ?? '' }}</p>
        <p><strong>الهاتف:</strong> <span dir="ltr">{{ $orderSummary['phone'] ?? '' }}</span></p>
        <p><strong>الإجمالي:</strong> {{ $orderSummary['total'] ?? 0 }} ج.م</p>
        <p><strong>طريقة الدفع:</strong> {{ ($orderSummary['payment_method'] ?? 'cash') === 'card' ? 'بطاقة بنكية' : 'الدفع عند الاستلام' }}</p>
    </div>
</body>
</html>
