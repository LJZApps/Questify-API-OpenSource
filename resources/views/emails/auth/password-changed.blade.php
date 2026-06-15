<x-mail::message>
# Passwort wurde geändert

Hi {{ $name }},

dein Questify-Passwort wurde erfolgreich geändert.

- Zeitpunkt: {{ $changedAt }}

Wenn du das nicht warst, sichere bitte sofort deinen Account und kontaktiere uns unter {{ $supportEmail }}.

Danke,<br>
{{ config('app.name') }}
</x-mail::message>
