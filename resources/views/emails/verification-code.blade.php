<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>رمز التحقق</title>
</head>
<body style="font-family: Tahoma, Arial, sans-serif; background-color: #f8f6f2; color: #162133; padding: 24px;">
    <div style="max-width: 560px; margin: 0 auto; background: #ffffff; border: 1px solid #e5e0d8; border-radius: 12px; padding: 28px;">
        <h2 style="margin: 0 0 12px; color: #9E1B32;">مكتبة دار القاضي</h2>
        <p>مرحباً {{ $customerName }}،</p>
        <p>رمز التحقق الخاص بحسابك هو:</p>
        <div style="margin: 20px 0; padding: 14px; text-align: center; background: #f8f6f2; border-radius: 8px; font-size: 26px; font-weight: bold; letter-spacing: 6px; direction: ltr;">
            {{ $code }}
        </div>
        <p style="font-size: 13px; color: #5b6472;">هذا الرمز صالح لمدة {{ $expiresInMinutes }} دقيقة.</p>
    </div>
</body>
</html>
