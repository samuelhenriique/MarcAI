<?php

use App\Models\Agendamento;
use App\Models\Bloqueio;
use App\Models\HorarioAtendimento;
use App\Models\Negocio;
use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Usuario;
use App\Services\HorarioLivre;
use App\Services\HorariosLivres;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * Datas usadas nos testes (fuso America/Sao_Paulo, UTC-3):
 * domingo 13/12/2026, segunda 14/12/2026 e terça 15/12/2026.
 */
const SEGUNDA = '2026-12-14';

beforeEach(function () {
    // Domingo, 12:00 em São Paulo
    $this->travelTo(CarbonImmutable::parse('2026-12-13 12:00', 'America/Sao_Paulo'));
});

/**
 * Negócio, profissional que atende na segunda e serviço que ele faz.
 *
 * @param  list<array{0: string, 1: string}>  $intervalosDaSegunda
 * @return array{0: Negocio, 1: Profissional, 2: Servico}
 */
function agendaDeTeste(array $intervalosDaSegunda = [['09:00', '12:00']], int $duracao = 30, array $negocio = []): array
{
    $negocio = Negocio::factory()->create([
        'antecedencia_minima_minutos' => 0,
        'limite_dias_futuro' => 60,
        'intervalo_horarios_minutos' => 30,
        ...$negocio,
    ]);
    $servico = Servico::factory()->doNegocio($negocio)->create(['duracao_minutos' => $duracao]);
    $profissional = profissionalQueAtende($negocio, $servico, $intervalosDaSegunda);

    return [$negocio, $profissional, $servico];
}

/**
 * @param  list<array{0: string, 1: string}>  $intervalosDaSegunda
 */
function profissionalQueAtende(Negocio $negocio, Servico $servico, array $intervalosDaSegunda): Profissional
{
    $profissional = Profissional::factory()->doNegocio($negocio)->create();
    $profissional->servicos()->attach($servico);

    foreach ($intervalosDaSegunda as [$inicio, $fim]) {
        HorarioAtendimento::factory()->doProfissional($profissional)->noDia(1, $inicio, $fim)->create();
    }

    return $profissional;
}

/**
 * Hora local do negócio convertida para UTC, como o banco guarda.
 */
function emUtc(string $dataHora, string $fuso = 'America/Sao_Paulo'): CarbonImmutable
{
    return CarbonImmutable::parse($dataHora, $fuso)->utc();
}

/**
 * @param  list<CarbonImmutable>  $horarios
 * @return list<string>
 */
function emHoras(array $horarios): array
{
    return array_map(fn (CarbonImmutable $horario) => $horario->format('H:i'), $horarios);
}

function livres(Profissional $profissional, Servico $servico, string $data = SEGUNDA): array
{
    return emHoras(app(HorariosLivres::class)->doProfissional($profissional, $servico, $data));
}

test('oferece os horários dentro do expediente, no intervalo do negócio', function () {
    [, $profissional, $servico] = agendaDeTeste([['09:00', '11:00']], duracao: 30);

    expect(livres($profissional, $servico))->toBe(['09:00', '09:30', '10:00', '10:30']);
});

test('o serviço que não cabe no fim do expediente não é oferecido', function () {
    [, $profissional, $servico] = agendaDeTeste([['09:00', '12:00']], duracao: 60);

    // 11:30 terminaria às 12:30, depois do fim do expediente
    expect(livres($profissional, $servico))->toBe(['09:00', '09:30', '10:00', '10:30', '11:00']);
});

test('respeita a pausa entre os intervalos do dia', function () {
    [, $profissional, $servico] = agendaDeTeste([['09:00', '12:00'], ['13:00', '15:00']], duracao: 60, negocio: ['intervalo_horarios_minutos' => 60]);

    expect(livres($profissional, $servico))->toBe(['09:00', '10:00', '11:00', '13:00', '14:00']);
});

test('o intervalo entre horários segue a configuração do negócio', function () {
    [, $profissional, $servico] = agendaDeTeste([['09:00', '10:00']], duracao: 30, negocio: ['intervalo_horarios_minutos' => 15]);

    expect(livres($profissional, $servico))->toBe(['09:00', '09:15', '09:30']);
});

test('dia sem expediente não tem horários', function () {
    [, $profissional, $servico] = agendaDeTeste();

    // O profissional só atende na segunda; terça fica fechada
    expect(livres($profissional, $servico, '2026-12-15'))->toBe([]);
});

test('bloqueio no meio do dia tira os horários que ele toca', function () {
    [, $profissional, $servico] = agendaDeTeste([['09:00', '12:00']], duracao: 30);

    Bloqueio::factory()->doProfissional($profissional)->create([
        'inicio' => emUtc(SEGUNDA.' 10:00'),
        'fim' => emUtc(SEGUNDA.' 11:00'),
    ]);

    expect(livres($profissional, $servico))->toBe(['09:00', '09:30', '11:00', '11:30']);
});

test('bloqueio que pega só parte do serviço também tira o horário', function () {
    [, $profissional, $servico] = agendaDeTeste([['09:00', '12:00']], duracao: 60);

    Bloqueio::factory()->doProfissional($profissional)->create([
        'inicio' => emUtc(SEGUNDA.' 10:15'),
        'fim' => emUtc(SEGUNDA.' 10:30'),
    ]);

    // 09:30–10:30 e 10:00–11:00 passam pelo bloqueio
    expect(livres($profissional, $servico))->toBe(['09:00', '10:30', '11:00']);
});

test('feriado do negócio inteiro fecha o dia de todos os profissionais', function () {
    [$negocio, $profissional, $servico] = agendaDeTeste();

    Bloqueio::factory()->doNegocio($negocio)->create([
        'inicio' => emUtc(SEGUNDA.' 00:00'),
        'fim' => emUtc('2026-12-15 00:00'),
    ]);

    expect(livres($profissional, $servico))->toBe([]);
});

test('bloqueio que vem da noite anterior tira as primeiras horas', function () {
    [, $profissional, $servico] = agendaDeTeste([['09:00', '11:00']], duracao: 30);

    Bloqueio::factory()->doProfissional($profissional)->create([
        'inicio' => emUtc('2026-12-13 22:00'),
        'fim' => emUtc(SEGUNDA.' 10:00'),
    ]);

    expect(livres($profissional, $servico))->toBe(['10:00', '10:30']);
});

test('folga de outro profissional e bloqueio de outro negócio não atrapalham', function () {
    [$negocio, $profissional, $servico] = agendaDeTeste([['09:00', '10:00']], duracao: 30);
    $colega = Profissional::factory()->doNegocio($negocio)->create();
    $periodo = ['inicio' => emUtc(SEGUNDA.' 00:00'), 'fim' => emUtc('2026-12-15 00:00')];

    Bloqueio::factory()->doProfissional($colega)->create($periodo);
    Bloqueio::factory()->doNegocio(Negocio::factory()->create())->create($periodo);

    expect(livres($profissional, $servico))->toBe(['09:00', '09:30']);
});

test('agendamento colado: os horários vizinhos continuam livres', function () {
    [, $profissional, $servico] = agendaDeTeste([['09:00', '11:00']], duracao: 30, negocio: ['intervalo_horarios_minutos' => 15]);

    Agendamento::factory()->de($profissional, $servico, emUtc(SEGUNDA.' 10:00'))->create();

    // 09:30 termina às 10:00 e 10:30 começa quando o agendamento termina
    expect(livres($profissional, $servico))->toBe(['09:00', '09:15', '09:30', '10:30']);
});

test('agendamento cancelado libera o horário', function () {
    [, $profissional, $servico] = agendaDeTeste([['09:00', '10:00']], duracao: 30);

    Agendamento::factory()->de($profissional, $servico, emUtc(SEGUNDA.' 09:00'))->cancelado()->create();

    expect(livres($profissional, $servico))->toBe(['09:00', '09:30']);
});

test('agendamento de outro profissional não ocupa o horário', function () {
    [$negocio, $profissional, $servico] = agendaDeTeste([['09:00', '10:00']], duracao: 30);
    $colega = profissionalQueAtende($negocio, $servico, [['09:00', '10:00']]);

    Agendamento::factory()->de($colega, $servico, emUtc(SEGUNDA.' 09:00'))->create();

    expect(livres($profissional, $servico))->toBe(['09:00', '09:30']);
});

test('horários que já passaram não aparecem', function () {
    [, $profissional, $servico] = agendaDeTeste([['09:00', '12:00']], duracao: 30);

    $this->travelTo(CarbonImmutable::parse(SEGUNDA.' 10:10', 'America/Sao_Paulo'));

    expect(livres($profissional, $servico))->toBe(['10:30', '11:00', '11:30']);
});

test('dia que já passou não tem horários', function () {
    [, $profissional, $servico] = agendaDeTeste();

    $this->travelTo(CarbonImmutable::parse('2026-12-15 08:00', 'America/Sao_Paulo'));

    expect(livres($profissional, $servico))->toBe([]);
});

test('respeita a antecedência mínima do negócio', function () {
    [, $profissional, $servico] = agendaDeTeste([['09:00', '13:00']], duracao: 30, negocio: ['antecedencia_minima_minutos' => 120]);

    $this->travelTo(CarbonImmutable::parse(SEGUNDA.' 09:00', 'America/Sao_Paulo'));

    expect(livres($profissional, $servico))->toBe(['11:00', '11:30', '12:00', '12:30']);
});

test('a antecedência pode empurrar os horários para o dia seguinte', function () {
    [, $profissional, $servico] = agendaDeTeste([['09:00', '10:00']], duracao: 30, negocio: ['antecedencia_minima_minutos' => 1440]);

    // Domingo 12:00 + 1 dia = segunda 12:00, depois do expediente
    expect(livres($profissional, $servico))->toBe([]);
});

test('respeita o limite de dias à frente', function () {
    [, $profissional, $servico] = agendaDeTeste(negocio: ['limite_dias_futuro' => 7]);

    // Hoje é domingo 13/12: a segunda 21/12 está a 8 dias, a segunda 14/12 a 1 dia
    expect(livres($profissional, $servico, '2026-12-21'))->toBe([])
        ->and(livres($profissional, $servico, SEGUNDA))->not->toBe([]);
});

test('o limite de dias inclui o último dia', function () {
    [, $profissional, $servico] = agendaDeTeste(negocio: ['limite_dias_futuro' => 8]);

    expect(livres($profissional, $servico, '2026-12-21'))->not->toBe([]);
});

test('os horários ficam no fuso do negócio', function () {
    [, $profissional, $servico] = agendaDeTeste([['09:00', '10:00']], duracao: 30, negocio: ['fuso_horario' => 'America/Manaus']);

    $horarios = app(HorariosLivres::class)->doProfissional($profissional, $servico, SEGUNDA);

    expect($horarios[0]->getTimezone()->getName())->toBe('America/Manaus')
        ->and($horarios[0]->utc()->format('Y-m-d H:i'))->toBe('2026-12-14 13:00');
});

test('o "agora" também é o do fuso do negócio', function () {
    [, $profissional, $servico] = agendaDeTeste([['09:00', '10:00']], duracao: 30, negocio: ['fuso_horario' => 'America/Manaus']);

    // 08:30 em Manaus (09:30 em São Paulo): 09:00 de Manaus ainda não passou
    $this->travelTo(CarbonImmutable::parse(SEGUNDA.' 08:30', 'America/Manaus'));

    expect(livres($profissional, $servico))->toBe(['09:00', '09:30']);
});

test('não oferece horários quando o profissional não pode atender', function (string $caso) {
    [$negocio, $profissional, $servico] = agendaDeTeste();

    match ($caso) {
        'profissional inativo' => $profissional->update(['ativo' => false]),
        'serviço inativo' => $servico->update(['ativo' => false]),
        'não faz o serviço' => $profissional->servicos()->detach(),
        'de outro negócio' => $profissional->update(['negocio_id' => Negocio::factory()->create()->id]),
    };

    expect(livres($profissional->fresh(), $servico->fresh()))->toBe([]);
})->with(['profissional inativo', 'serviço inativo', 'não faz o serviço', 'de outro negócio']);

test('funciona mesmo com alguém de outro negócio logado', function () {
    [, $profissional, $servico] = agendaDeTeste([['09:00', '10:00']], duracao: 30);

    $this->actingAs(Usuario::factory()->create());

    expect(livres($profissional, $servico))->toBe(['09:00', '09:30']);
});

test('data inválida é recusada', function () {
    [, $profissional, $servico] = agendaDeTeste();

    livres($profissional, $servico, '2026-02-30');
})->throws(InvalidArgumentException::class);

test('qualquer profissional junta os horários de todos que fazem o serviço', function () {
    [$negocio, $ana, $servico] = agendaDeTeste([['09:00', '10:00']], duracao: 30);
    $bruno = profissionalQueAtende($negocio, $servico, [['09:30', '10:30']]);

    // Não entram: profissional inativo e profissional que não faz o serviço
    profissionalQueAtende($negocio, $servico, [['08:00', '12:00']])->update(['ativo' => false]);
    profissionalQueAtende($negocio, Servico::factory()->doNegocio($negocio)->create(), [['08:00', '12:00']]);

    $horarios = app(HorariosLivres::class)->deQualquerProfissional($servico, SEGUNDA);

    expect(array_map(fn (HorarioLivre $horario) => [$horario->inicio->format('H:i'), $horario->profissionais], $horarios))
        ->toBe([
            ['09:00', [$ana->id]],
            ['09:30', [$ana->id, $bruno->id]],
            ['10:00', [$bruno->id]],
        ]);
});

test('qualquer profissional desconta a agenda de cada um', function () {
    [$negocio, $ana, $servico] = agendaDeTeste([['09:00', '10:00']], duracao: 30);
    $bruno = profissionalQueAtende($negocio, $servico, [['09:00', '10:00']]);

    Agendamento::factory()->de($ana, $servico, emUtc(SEGUNDA.' 09:00'))->create();

    $horarios = app(HorariosLivres::class)->deQualquerProfissional($servico, SEGUNDA);

    expect($horarios[0]->profissionais)->toBe([$bruno->id])
        ->and($horarios[1]->profissionais)->toBe([$ana->id, $bruno->id]);
});

test('o banco recusa dois agendamentos sobrepostos do mesmo profissional', function () {
    [, $profissional, $servico] = agendaDeTeste(duracao: 30);

    Agendamento::factory()->de($profissional, $servico, emUtc(SEGUNDA.' 09:00'))->create();
    Agendamento::factory()->de($profissional, $servico, emUtc(SEGUNDA.' 09:30'))->create();
    Agendamento::factory()->de($profissional, $servico, emUtc(SEGUNDA.' 09:00'))->cancelado()->create();

    expect(fn () => Agendamento::factory()->de($profissional, $servico, emUtc(SEGUNDA.' 09:15'))->create())
        ->toThrow(QueryException::class);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'A trava contra sobreposição só existe no PostgreSQL.');
