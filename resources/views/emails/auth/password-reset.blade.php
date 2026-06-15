<x-mail::message>
# Passwort zurücksetzen

Hi {{ $name }},

wir haben eine Anfrage zum Zurücksetzen deines Passworts erhalten.

<x-mail::button :url="$resetUrl">
Passwort jetzt zurücksetzen
</x-mail::button>

Der Link ist {{ $expireMinutes }} Minuten gültig.

Wenn du das nicht warst, ignoriere diese E-Mail und melde dich bei {{ $supportEmail }}.

Danke,<br>
{{ config('app.name') }}
</x-mail::message>
