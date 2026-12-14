<x-mail::message>
# Agendamento cancelado

Olá, {{ $cliente }}. {{ $peloNegocio ? $negocio->nome.' cancelou o seu agendamento:' : 'O seu agendamento foi cancelado, como você pediu:' }}

<x-mail::panel>
**{{ $servico }}**<br>
{{ ucfirst($quando) }}
</x-mail::panel>

Se quiser, é só escolher outro horário.

<x-mail::button :url="$linkParaAgendar">
Agendar outro horário
</x-mail::button>
@if ($negocio->telefone)

Dúvidas? Fale com {{ $negocio->nome }} pelo telefone {{ $negocio->telefone }}.
@endif

Até logo,<br>
{{ $negocio->nome }}
</x-mail::message>
