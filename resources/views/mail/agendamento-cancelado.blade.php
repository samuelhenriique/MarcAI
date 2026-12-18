<x-mail::message>
# {{ $semSinal ? 'Reserva cancelada' : 'Agendamento cancelado' }}

@if ($semSinal)
Olá, {{ $cliente }}. O sinal não foi pago a tempo, então a reserva deste horário foi cancelada:
@else
Olá, {{ $cliente }}. {{ $peloNegocio ? $negocio->nome.' cancelou o seu agendamento:' : 'O seu agendamento foi cancelado, como você pediu:' }}
@endif

<x-mail::panel>
**{{ $servico }}**<br>
{{ ucfirst($quando) }}
</x-mail::panel>
@if ($sinalDevolvido)

O sinal de {{ $sinalDevolvido }} será devolvido pelo Mercado Pago, na mesma forma de pagamento.
@endif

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
