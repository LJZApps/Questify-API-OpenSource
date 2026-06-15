<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Passwort zurücksetzen</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: #f6f7fb; color: #111827; margin: 0; }
        .wrap { max-width: 560px; margin: 48px auto; background: #fff; border-radius: 12px; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08); padding: 28px; }
        h1 { margin-top: 0; font-size: 1.5rem; }
        .hint { color: #4b5563; margin-bottom: 18px; }
        label { display: block; font-weight: 600; margin-top: 14px; }
        input { width: 100%; padding: 10px 12px; margin-top: 6px; border: 1px solid #d1d5db; border-radius: 8px; font-size: 1rem; box-sizing: border-box; }
        button { margin-top: 18px; width: 100%; padding: 11px 14px; border: 0; border-radius: 8px; background: #111827; color: #fff; font-weight: 700; cursor: pointer; }
        .error { background: #fee2e2; color: #991b1b; border-radius: 8px; padding: 10px 12px; margin-bottom: 12px; }
        .support { margin-top: 16px; color: #4b5563; font-size: 0.92rem; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>Passwort zurücksetzen</h1>
    <p class="hint">Setze hier ein neues Passwort für deinen Questify-Account.</p>

    @if ($errors->any())
        <div class="error">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('password.reset.submit') }}">
        @csrf
        <label for="email">E-Mail</label>
        <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required>

        <label for="password">Neues Passwort</label>
        <input id="password" name="password" type="password" required>

        <label for="password_confirmation">Passwort bestätigen</label>
        <input id="password_confirmation" name="password_confirmation" type="password" required>

        <input type="hidden" name="token" value="{{ old('token', $token) }}">

        <button type="submit">Passwort speichern</button>
    </form>

    <p class="support">Wenn du die Anfrage nicht ausgelöst hast: {{ $supportEmail }}</p>
</div>
</body>
</html>
