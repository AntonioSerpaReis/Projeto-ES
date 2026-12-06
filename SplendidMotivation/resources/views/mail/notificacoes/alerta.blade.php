<x-mail::message>
# {{ $heading }}

Olá {{ $name }},

{{ $body }}

<x-mail::button :url="$actionUrl">
{{ $actionLabel }}
</x-mail::button>

Também podes ver esta e outras mensagens na página de notificações do site.

Obrigado,<br>
{{ config('app.name') }}

<x-slot:subcopy>
Recebeste este email porque tens os avisos ativos no teu perfil. Se o botão não funcionar, abre {{ $actionUrl }} no browser.
</x-slot:subcopy>
</x-mail::message>
