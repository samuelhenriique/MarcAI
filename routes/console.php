<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Lembretes do Telegram, 24 e 2 horas antes de cada agendamento
Schedule::command('lembretes:enviar')->everyFiveMinutes()->withoutOverlapping();

// Reservas cujo sinal não foi pago em 30 minutos: cancela e libera o horário
Schedule::command('pagamentos:expirar')->everyMinute()->withoutOverlapping();
