<?php

namespace App\Models;

use App\Enums\StatusAgendamento;
use App\Models\Concerns\PertenceAoNegocio;
use App\Models\Scopes\EscopoDoNegocio;
use App\Services\SelecaoServicos;
use Database\Factories\AgendamentoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Um horário marcado com um profissional para um serviço.
 *
 * Regras (ver docs/regras-de-negocio.md, seção 9):
 * - início e fim ficam em UTC, e o fim é exclusivo;
 * - dois agendamentos ativos do mesmo profissional nunca se sobrepõem (garantido no banco);
 * - só o status "cancelado" libera o horário.
 *
 * @property int $id
 * @property int $negocio_id
 * @property int $profissional_id
 * @property list<array{id:int,nome:string,duracao_minutos:int,preco_centavos:int,sinal_centavos:int}>|null $itens
 * @property int $servico_id
 * @property int $cliente_id
 * @property string|null $nome_cliente
 * @property string|null $telefone_cliente
 * @property Carbon $inicio
 * @property Carbon $fim
 * @property StatusAgendamento $status
 * @property string $token
 * @property Carbon|null $lembrete_24h_enviado_em
 * @property Carbon|null $lembrete_2h_enviado_em
 * @property Carbon|null $presenca_confirmada_em
 * @property string|null $google_evento_id
 * @property int|null $conta_google_id
 * @property Carbon|null $criado_em
 * @property Carbon|null $atualizado_em
 * @property-read Profissional $profissional
 * @property-read Servico $servico
 * @property-read Cliente $cliente
 * @property-read Pagamento|null $pagamento
 */
#[Fillable([
    'itens', 'negocio_id', 'profissional_id', 'servico_id', 'cliente_id', 'nome_cliente', 'telefone_cliente', 'inicio', 'fim', 'status',
    'lembrete_24h_enviado_em', 'lembrete_2h_enviado_em', 'presenca_confirmada_em',
    'google_evento_id', 'conta_google_id',
])]
class Agendamento extends Model
{
    /** @use HasFactory<AgendamentoFactory> */
    use HasFactory, PertenceAoNegocio;

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    protected $table = 'agendamentos';

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'pendente',
    ];

    /**
     * O token só aparece no link do e-mail, nunca nas listas do painel.
     *
     * @var list<string>
     */
    protected $hidden = ['token'];

    /**
     * Todo agendamento nasce com o token secreto do link de gerenciamento.
     */
    protected static function booted(): void
    {
        static::creating(function (Agendamento $agendamento) {
            $agendamento->token ??= Str::random(48);
        });
    }

    /**
     * Carrega negócio, serviço, profissional e cliente sem o filtro do negócio logado.
     * Para a página pública, o link do cliente e os e-mails, que não dependem de quem está logado.
     */
    public function carregarDetalhes(): static
    {
        $semFiltro = fn ($query) => $query->withoutGlobalScope(EscopoDoNegocio::class);

        return $this->load([
            'negocio',
            'servico' => $semFiltro,
            'profissional' => $semFiltro,
            'cliente' => $semFiltro,
        ]);
    }

    /**
     * Se o cliente ainda pode cancelar ou reagendar pelo link: o agendamento está ativo
     * e falta pelo menos o prazo do negócio até o horário.
     */
    public function podeSerAlteradoPeloCliente(Negocio $negocio): bool
    {
        return $this->status->podeSerAlterado()
            && now()->addMinutes($negocio->prazo_alteracao_minutos)->lte($this->inicio);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'itens' => 'array',
            'inicio' => 'datetime',
            'fim' => 'datetime',
            'lembrete_24h_enviado_em' => 'datetime',
            'lembrete_2h_enviado_em' => 'datetime',
            'presenca_confirmada_em' => 'datetime',
            'status' => StatusAgendamento::class,
        ];
    }

    public function servicosReservados(): Servico|SelecaoServicos
    {
        return $this->itens ? new SelecaoServicos($this->negocio_id, $this->itens) : $this->servico;
    }

    public function servicosParaRemarcar(): Servico|SelecaoServicos
    {
        $consulta = Servico::withoutGlobalScope(EscopoDoNegocio::class)->where('negocio_id', $this->negocio_id);
        if (! $this->itens) {
            return $consulta->findOrFail($this->servico_id);
        }
        $ids = array_column($this->itens, 'id');
        $ativos = $consulta->whereIn('id', $ids)->ativos()->count();

        return new SelecaoServicos($this->negocio_id, $this->itens, $ativos === count($ids));
    }

    /**
     * @return BelongsTo<Profissional, $this>
     */
    public function profissional(): BelongsTo
    {
        return $this->belongsTo(Profissional::class);
    }

    /**
     * @return BelongsTo<Servico, $this>
     */
    public function servico(): BelongsTo
    {
        return $this->belongsTo(Servico::class);
    }

    /**
     * @return BelongsTo<Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /**
     * O nome informado neste agendamento (o do cadastro, nos antigos).
     */
    public function nomeDoCliente(): string
    {
        return $this->nome_cliente ?? $this->cliente->nome;
    }

    /**
     * O telefone informado neste agendamento (o do cadastro, nos antigos).
     */
    public function telefoneDoCliente(): string
    {
        return $this->telefone_cliente ?? $this->cliente->telefone;
    }

    /**
     * O sinal, quando o serviço cobra um.
     *
     * @return HasOne<Pagamento, $this>
     */
    public function pagamento(): HasOne
    {
        return $this->hasOne(Pagamento::class);
    }

    /**
     * Só os agendamentos que ocupam o horário (todos menos os cancelados).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function queOcupamHorario(Builder $query): void
    {
        $query->where('status', '!=', StatusAgendamento::Cancelado->value);
    }
}
