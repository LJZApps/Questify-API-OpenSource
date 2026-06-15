<x-mail::message>
# Willkommen bei Questify, {{ $name }}

dein Account ist jetzt live und einsatzbereit.

<x-mail::button :url="$appUrl">
Questify öffnen
</x-mail::button>

Falls du diese Registrierung nicht selbst ausgelöst hast, kontaktiere bitte sofort {{ $supportEmail }}.

Danke,<br>
{{ config('app.name') }}
</x-mail::message>
