<?php

use App\Http\Controllers\AgendaController;
use App\Http\Controllers\AgendamentoManualController;
use App\Http\Controllers\AssistenteController;
use App\Http\Controllers\BloqueioController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GerenciarAgendamentoController;
use App\Http\Controllers\HorarioAtendimentoController;
use App\Http\Controllers\MercadoPagoWebhookController;
use App\Http\Controllers\PagamentoDoSinalController;
use App\Http\Controllers\PaginaDeAgendamentoController;
use App\Http\Controllers\ProfissionalController;
use App\Http\Controllers\ServicoController;
use App\Http\Controllers\TelegramWebhookController;
use App\Models\Negocio;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Página inicial do MarcAI; o link de exemplo só aparece se a barbearia do seed existir
Route::get('/', fn () => Inertia::render('welcome', [
    'exemplo' => Negocio::where('slug', 'barbearia-exemplo')->exists()
        ? 'barbearia-exemplo'
        : null,
]))->name('home');

// Página pública do negócio: o cliente agenda sem conta
Route::prefix('b/{negocio:slug}')->name('publico.')->group(function () {
    Route::get('/', [PaginaDeAgendamentoController::class, 'show'])->name('show');
    Route::post('agendamentos', [PaginaDeAgendamentoController::class, 'agendar'])
        ->middleware('throttle:10,1')
        ->name('agendar');
    Route::get('agendado', [PaginaDeAgendamentoController::class, 'confirmacao'])->name('confirmacao');
    Route::post('agendado/telegram', [PaginaDeAgendamentoController::class, 'enviarTelegram'])
        ->middleware('throttle:10,1')
        ->name('telegram');

    // Chat de agendamento com IA
    Route::middleware('throttle:20,1')->prefix('assistente')->name('assistente.')->group(function () {
        Route::post('/', [AssistenteController::class, 'enviarNaPagina'])->name('enviar');
        Route::post('confirmar', [AssistenteController::class, 'confirmarNaPagina'])->name('confirmar');
        Route::post('recomecar', [AssistenteController::class, 'recomecarNaPagina'])->name('recomecar');
    });
});

// Mensagens do bot do Telegram (quando o webhook está ativo)
Route::post('telegram/webhook', TelegramWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('telegram.webhook');

// Notificações de pagamento do Mercado Pago
Route::post('mercadopago/webhook', MercadoPagoWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('mercadopago.webhook');

// Link do e-mail do cliente: ver, cancelar e remarcar sem login
Route::prefix('a/{token}')->name('gerenciar.')->middleware('throttle:30,1')->where(['token' => '[A-Za-z0-9]{48}'])->group(function () {
    Route::get('/', [GerenciarAgendamentoController::class, 'show'])->name('show');
    Route::post('cancelar', [GerenciarAgendamentoController::class, 'cancelar'])->name('cancelar');
    Route::post('telegram', [GerenciarAgendamentoController::class, 'enviarTelegram'])->name('telegram');
    Route::get('remarcar', [GerenciarAgendamentoController::class, 'remarcar'])->name('remarcar');
    Route::post('remarcar', [GerenciarAgendamentoController::class, 'salvarRemarcacao'])->name('salvarRemarcacao');
    Route::post('pagar', [PagamentoDoSinalController::class, 'pagar'])->name('pagar');
    // Volta do checkout do Mercado Pago
    Route::get('pagamento', [PagamentoDoSinalController::class, 'retorno'])->name('pagamento');
    // Chat com IA para cancelar ou remarcar este agendamento
    Route::post('assistente', [AssistenteController::class, 'enviarPeloLink'])->name('assistente.enviar');
    Route::post('assistente/confirmar', [AssistenteController::class, 'confirmarPeloLink'])->name('assistente.confirmar');
    Route::post('assistente/recomecar', [AssistenteController::class, 'recomecarPeloLink'])->name('assistente.recomecar');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Agenda do dia ou da semana. O profissional vê só a dele.
    Route::get('agenda', [AgendaController::class, 'index'])->name('agenda.index');
    Route::get('agenda/clientes', [AgendamentoManualController::class, 'clientes'])->name('agenda.clientes');
    Route::get('agenda/horarios', [AgendamentoManualController::class, 'horarios'])->name('agenda.horarios');
    Route::post('agenda', [AgendamentoManualController::class, 'store'])->name('agenda.store');
    Route::post('agenda/{agendamento}/cancelar', [AgendaController::class, 'cancelar'])->name('agenda.cancelar');

    // Serviço não tem exclusão, só desativação (ver docs/regras-de-negocio.md)
    Route::resource('servicos', ServicoController::class)
        ->parameters(['servicos' => 'servico'])
        ->except(['show', 'destroy']);
    Route::patch('servicos/{servico}/desativar', [ServicoController::class, 'desativar'])->name('servicos.desativar');
    Route::patch('servicos/{servico}/reativar', [ServicoController::class, 'reativar'])->name('servicos.reativar');

    // Profissional também não tem exclusão, só desativação
    Route::resource('profissionais', ProfissionalController::class)
        ->parameters(['profissionais' => 'profissional'])
        ->except(['show', 'destroy']);
    Route::patch('profissionais/{profissional}/desativar', [ProfissionalController::class, 'desativar'])->name('profissionais.desativar');
    Route::patch('profissionais/{profissional}/reativar', [ProfissionalController::class, 'reativar'])->name('profissionais.reativar');

    // Semana de atendimento de cada profissional, editada de uma vez
    Route::get('profissionais/{profissional}/horarios', [HorarioAtendimentoController::class, 'edit'])->name('profissionais.horarios.edit');
    Route::put('profissionais/{profissional}/horarios', [HorarioAtendimentoController::class, 'update'])->name('profissionais.horarios.update');

    // Folgas e feriados: bloqueio pode ser removido, mas não editado (é só remover e criar outro)
    Route::resource('bloqueios', BloqueioController::class)
        ->parameters(['bloqueios' => 'bloqueio'])
        ->only(['index', 'create', 'store', 'destroy']);
});

require __DIR__.'/settings.php';
