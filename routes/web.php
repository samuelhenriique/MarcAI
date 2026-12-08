<?php

use App\Http\Controllers\ProfissionalController;
use App\Http\Controllers\ServicoController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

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
});

require __DIR__.'/settings.php';
