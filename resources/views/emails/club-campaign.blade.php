<!DOCTYPE html>
<html lang="fa" dir="auto">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="margin:0;padding:24px;background:#f5f5f4;font-family:Tahoma,Arial,sans-serif;color:#1c1917;">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;padding:24px;line-height:1.9;">
        <h2 style="margin:0 0 16px;">{{ $campaignSubject }}</h2>
        <div dir="auto" style="white-space:normal;">{!! $bodyHtml !!}</div>
        <hr style="border:none;border-top:1px solid #e7e5e4;margin:24px 0 12px;">
        <p style="font-size:12px;color:#a8a29e;margin:0;">
            باشگاه وب پیانو · Web Piano Club<br>
            لغو عضویت / Unsubscribe: <a href="{{ $unsubscribeUrl }}" style="color:#a8a29e;">{{ $unsubscribeUrl }}</a>
        </p>
    </div>
</body>
</html>
