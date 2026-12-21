<x-mail::message>
# Lembretes no Telegram

Toque no botão para abrir o bot e depois em **Iniciar**. Avisamos 24 horas e 2 horas antes de cada horário em {{ $negocio->nome }}, e você confirma a presença ou cancela por lá.

<x-mail::button :url="$link">
Ativar os lembretes
</x-mail::button>

O link vale por {{ $dias }} dias e funciona uma vez. Se você não pediu, é só ignorar este e-mail.

Até logo,<br>
{{ $negocio->nome }}
</x-mail::message>
