<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Passwort geändert</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: #f6f7fb; color: #111827; margin: 0; }
        .wrap { max-width: 560px; margin: 48px auto; background: #fff; border-radius: 12px; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08); padding: 28px; }
        h1 { margin-top: 0; font-size: 1.5rem; }
        a { color: #1d4ed8; text-decoration: none; }
        .support { margin-top: 16px; color: #4b5563; font-size: 0.92rem; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>Passwort erfolgreich geändert</h1>
    <p>Dein Passwort wurde aktualisiert. Du kannst dich jetzt mit dem neuen Passwort einloggen.</p>
    <p><a href="{{ $appUrl }}">Zur App</a></p>
    <p class="support">Wenn du das nicht warst: {{ $supportEmail }}</p>
</div>
</body>
</html>
