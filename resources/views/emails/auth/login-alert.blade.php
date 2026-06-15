<x-mail::message>
# Neuer Login erkannt

Hi {{ $name }},

wir haben gerade einen Login auf deinem Questify-Account erkannt.

- Methode: {{ $provider }}
- Device: {{ $deviceName }}
- Zeit: {{ $loggedInAt }}
- IP: {{ $ipAddress ?? 'unbekannt' }}
- User Agent: {{ $userAgent ?? 'unbekannt' }}

Wenn das nicht von dir war, ändere sofort dein Passwort und melde dich bei {{ $supportEmail }}.

Danke,<br>
{{ config('app.name') }}
</x-mail::message>
