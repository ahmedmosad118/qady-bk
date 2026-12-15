<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>استعادة كلمة المرور</title>
</head>
<body style="font-family: Tahoma, Arial, sans-serif; background-color: #f8f6f2; color: #162133; padding: 24px;">
    <div style="max-width: 560px; margin: 0 auto; background: #ffffff; border: 1px solid #e5e0d8; border-radius: 12px; padding: 28px;">
        <h2 style="margin: 0 0 12px; color: #9E1B32;">مكتبة دار القاضي</h2>
        <p>مرحباً {{ $customerName }}،</p>
        <p>تلقينا طلباً لاستعادة كلمة المرور الخاصة بالبريد الإلكتروني: <strong dir="ltr">{{ $email }}</strong></p>
        <p>رمز استعادة كلمة المرور:</p>
        <div style="margin: 20px 0; padding: 14px; text-align: center; background: #f8f6f2; border-radius: 8px; font-size: 16px; font-weight: bold; direction: ltr; word-break: break-all;">
            {{ $token }}
        </div>
        <p style="font-size: 13px; color: #5b6472;">إذا لم تطلب استعادة كلمة المرور، يمكنك تجاهل هذه الرسالة بأمان.</p>
    </div>
</body>
</html>
