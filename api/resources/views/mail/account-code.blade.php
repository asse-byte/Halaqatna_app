<!doctype html>
<html lang="{{ $rtl ? 'ar' : 'en' }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<body style="margin:0;padding:24px;background:#f6f4ee;font-family:Tahoma,Arial,sans-serif;color:#1e293b;">
  <div style="max-width:480px;margin:0 auto;background:#ffffff;border-radius:12px;padding:28px;text-align:{{ $rtl ? 'right' : 'left' }};">
    <div style="font-size:20px;font-weight:bold;color:#1d3f72;margin-bottom:16px;">{{ $rtl ? 'حلقتنا' : 'Halaqtna' }}</div>
    <p style="margin:0 0 12px;">{{ $greeting }}</p>
    <p style="margin:0 0 16px;line-height:1.7;">{{ $intro }}</p>
    <div dir="ltr" style="font-size:32px;font-weight:bold;letter-spacing:8px;text-align:center;background:#eef2f8;border-radius:8px;padding:14px 0;color:#1d3f72;">{{ $code }}</div>
    <p style="margin:16px 0 8px;line-height:1.7;font-size:14px;">{{ $expires }}</p>
    <p style="margin:0 0 16px;line-height:1.7;font-size:14px;color:#64748b;">{{ $ignore }}</p>
    <p style="margin:0;font-size:14px;">{{ $signature }}</p>
  </div>
</body>
</html>
