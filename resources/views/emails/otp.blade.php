<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kode verifikasi</title>
</head>
<body>
    <p>Halo {{ $user->name }},</p>

    <p>
        {{ $purpose === 'register' ? 'Verifikasi pendaftaran' : 'Reset password' }}
        akun {{ config('app.name') }}.
    </p>

    <p>Kode OTP Anda:</p>
    <p style="font-size: 24px; font-weight: bold; letter-spacing: 4px;">{{ strtoupper($code) }}</p>

    <p>Kode ini berlaku selama 5 menit. Jangan bagikan kode ini kepada siapa pun.</p>
    <p>Jika Anda tidak merasa meminta kode ini, abaikan email ini.</p>
</body>
</html>
