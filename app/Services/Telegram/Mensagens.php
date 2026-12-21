<?php

namespace App\Services\Telegram;

use App\Mail\DescricaoDoPrazo;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Negocio;

/**
 * Textos que o bot envia. Em HTML do Telegram (só <b>, <i> e links); tudo o que vem
 * do banco passa por e() para não quebrar a mensagem.
 */
final class Mensagens
{
    public const CONFIRMAR = 'confirmar';

    public const CANCELAR = 'cancelar';

    public const CANCELAR_SIM = 'cancelar_sim';

    public const CANCELAR_NAO = 'cancelar_nao';

    public static function vinculado(Cliente $cliente): string
    {
        $negocio = Negocio::query()->findOrFail($cliente->negocio_id);

        return 'Pronto! Você vai receber aqui os lembretes dos seus agendamentos em <b>'.e($negocio->nome)."</b>.\n\n"
            .'Mandamos um lembrete 24 horas antes, para você confirmar a presença ou cancelar, e outro 2 horas antes.';
    }

    public static function semCodigo(): string
    {
        return "Olá! Eu envio os lembretes dos agendamentos feitos pelo MarcAI.\n\n"
            .'Para ativar, use o link <b>Ative os lembretes no Telegram</b> do e-mail do seu agendamento.';
    }

    public static function codigoInvalido(): string
    {
        return 'Esse link venceu ou já foi usado. Abra a página do seu agendamento, toque em <b>Receber lembretes no Telegram</b> e use o link que chegar no seu e-mail.';
    }

    public static function lembrete24h(Agendamento $agendamento): string
    {
        return 'Lembrete do seu horário em <b>'.e($agendamento->negocio->nome)."</b>.\n\n"
            .self::resumo($agendamento)."\n\n"
            .'Você vem? Confirme a presença ou cancele, para liberar o horário.';
    }

    public static function lembrete2h(Agendamento $agendamento): string
    {
        return 'Daqui a pouco é o seu horário em <b>'.e($agendamento->negocio->nome)."</b>.\n\n"
            .self::resumo($agendamento);
    }

    public static function presencaConfirmada(Agendamento $agendamento): string
    {
        return "Presença confirmada. Até lá!\n\n".self::resumo($agendamento);
    }

    public static function perguntaCancelar(Agendamento $agendamento): string
    {
        return "Cancelar este agendamento?\n\n".self::resumo($agendamento)."\n\nO horário fica livre para outra pessoa.";
    }

    public static function cancelado(Agendamento $agendamento): string
    {
        return "Agendamento cancelado.\n\n".self::resumo($agendamento)."\n\n"
            .'Para marcar outro horário: '.route('publico.show', $agendamento->negocio);
    }

    public static function naoPodeMaisAlterar(Agendamento $agendamento): string
    {
        $negocio = $agendamento->negocio;

        if (! $agendamento->status->podeSerAlterado()) {
            return 'Este agendamento não pode mais ser alterado ('.mb_strtolower($agendamento->status->rotulo()).').';
        }

        $texto = 'O prazo para cancelar por aqui já passou ('.DescricaoDoPrazo::para($negocio->prazo_alteracao_minutos).').';

        return $negocio->telefone
            ? $texto.' Fale com '.e($negocio->nome).' pelo telefone '.e($negocio->telefone).'.'
            : $texto;
    }

    /**
     * Botões do lembrete de 24 horas (e de volta, quando o cliente desiste de cancelar).
     *
     * @return list<list<array{text: string, callback_data: string}>>
     */
    public static function botoesDoLembrete(Agendamento $agendamento): array
    {
        return [[
            ['text' => '✅ Confirmar presença', 'callback_data' => self::CONFIRMAR.':'.$agendamento->id],
            ['text' => '❌ Cancelar', 'callback_data' => self::CANCELAR.':'.$agendamento->id],
        ]];
    }

    /**
     * @return list<list<array{text: string, callback_data: string}>>
     */
    public static function botoesDeCancelar(Agendamento $agendamento): array
    {
        return [[
            ['text' => 'Sim, cancelar', 'callback_data' => self::CANCELAR_SIM.':'.$agendamento->id],
            ['text' => 'Não, voltar', 'callback_data' => self::CANCELAR_NAO.':'.$agendamento->id],
        ]];
    }

    /**
     * "Corte com Ana", "Segunda-feira, 14 de dezembro às 09:30", no fuso do negócio.
     */
    private static function resumo(Agendamento $agendamento): string
    {
        $negocio = $agendamento->negocio;
        $quando = $agendamento->inicio->setTimezone($negocio->fuso_horario)->translatedFormat('l, d \d\e F \à\s H:i');

        return '<b>'.e($agendamento->servicosReservados()->nome).'</b> com '.e($agendamento->profissional->nome)."\n"
            .'📅 '.e(ucfirst($quando));
    }
}
