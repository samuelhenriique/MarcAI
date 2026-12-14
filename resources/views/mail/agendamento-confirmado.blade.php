<x-mail::message>
# {{ $reagendado ? 'Agendamento remarcado' : 'Agendamento confirmado' }}

Olá, {{ $cliente }}! {{ $reagendado ? 'Seu horário foi remarcado.' : 'Seu horário está reservado.' }}

<x-mail::panel>
**{{ $servico }}** em **{{ $negocio->nome }}**<br>
{{ ucfirst($quando) }}<br>
com {{ $profissional }}
</x-mail::panel>

Pelo link abaixo você vê os detalhes, cancela ou remarca, sem precisar de cadastro. Dá para cancelar ou remarcar {{ $prazo }}.

<x-mail::button :url="$link">
Ver ou alterar agendamento
</x-mail::button>

Guarde este e-mail: o link é só seu.
@if ($linkTelegram)

Quer receber um lembrete antes do horário? [Ative os lembretes no Telegram]({{ $linkTelegram }}): é só tocar em Iniciar.
@endif
@if ($negocio->telefone)

Dúvidas? Fale com {{ $negocio->nome }} pelo telefone {{ $negocio->telefone }}.
@endif

Até logo,<br>
{{ $negocio->nome }}
</x-mail::message>
