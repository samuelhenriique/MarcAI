<?php

use App\Http\Controllers\AgendaController;
use App\Http\Controllers\BloqueioController;
use App\Http\Controllers\HorarioAtendimentoController;
use App\Http\Controllers\PaginaDeAgendamentoController;
use App\Http\Controllers\ProfissionalController;
use App\Http\Controllers\ServicoController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// Página pública do negócio: o cliente agenda sem conta
Route::prefix('b/{negocio:slug}')->name('publico.')->group(function () {
    Route::get('/', [PaginaDeAgendamentoController::class, 'show'])->name('show');
    Route::post('agendamentos', [PaginaDeAgendamentoController::class, 'agendar'])
        ->middleware('throttle:10,1')
        ->name('agendar');
    Route::get('agendado', [PaginaDeAgendamentoController::class, 'confirmacao'])->name('confirmacao');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    // Agenda do dia ou da semana. O profissional vê só a dele.
    Route::get('agenda', [AgendaController::class, 'index'])->name('agenda.index');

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
