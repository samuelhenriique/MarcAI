<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Um horário de início livre e os profissionais que podem atender nele.
 */
final readonly class HorarioLivre
{
    /**
     * @param  CarbonImmutable  $inicio  no fuso do negócio
     * @param  list<int>  $profissionais  ids dos profissionais livres nesse horário
     */
    public function __construct(
        public CarbonImmutable $inicio,
        public array $profissionais,
    ) {}
}
