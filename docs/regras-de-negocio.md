# Regras de negócio do MarcAI

Este documento é a referência para dúvidas sobre **como o sistema deve se comportar**. O README explica o projeto e como rodar. Aqui ficam as regras.

Cada regra tem um status:

- **[Implementada]**: já está no código e tem teste
- **[Planejada]**: decidida, mas ainda não implementada (a issue aparece entre parênteses)
- **[A decidir]**: precisa de uma decisão antes de implementar

Quando uma regra mudar, atualize este arquivo no mesmo pull request.

---

## 1. Quem usa o sistema

| Quem             | O que faz                                                            | Como entra                                |
| ---------------- | -------------------------------------------------------------------- | ----------------------------------------- |
| **Dono**         | Gerencia o negócio: configurações, serviços, profissionais, horários | Painel, com e-mail e senha                |
| **Profissional** | Atende os clientes e vê a própria agenda                             | Painel, com e-mail e senha                |
| **Cliente**      | Agenda, cancela e reagenda horários                                  | Sem conta, pela página pública do negócio |

---

## 2. Negócio

- [Implementada] Ao se cadastrar no painel, a pessoa cria um **negócio** e vira a **dona** dele. As duas coisas acontecem juntas: se uma falhar, nenhuma é salva.
- [Implementada] O cadastro pede: nome do negócio, nome da pessoa, e-mail e senha.
- [Implementada] Todo negócio tem um **endereço da página pública** (slug), como `/b/barbearia-do-joao`.
    - É gerado a partir do nome do negócio. Se já existir, recebe um número: `barbearia-do-joao-2`, `-3`...
    - É único no sistema inteiro.
    - Tem de 3 a 60 caracteres, só letras minúsculas, números e hífens. O que o dono digitar é convertido para esse formato (acentos e espaços viram letras simples e hífens).
- [Implementada] O **fuso horário** padrão é `America/Sao_Paulo`. Só são aceitos fusos do Brasil.
- [Implementada] O **telefone** é opcional, com até 20 caracteres.
- [Implementada] Qualquer usuário do negócio pode **ver** as configurações. Só o **dono** pode **alterar**.
- [A decidir] Mudar o slug quebra os links antigos da página pública. Vamos permitir livremente, avisar o dono ou manter um redirecionamento?

---

## 3. Usuários e papéis

- [Implementada] Todo usuário do painel pertence a **um único negócio**.
- [Implementada] Papéis possíveis: `dono` e `profissional`.
- [Implementada] O **e-mail é único no sistema inteiro**. A mesma pessoa não pode ter conta em dois negócios com o mesmo e-mail.
- [Implementada] Quando o **dono exclui a conta**, o negócio é excluído junto, com todos os dados dele (usuários, e futuramente serviços, agendamentos etc.).
- [Implementada] Quando um **profissional exclui a conta**, só ele sai. O negócio continua.
- [Implementada] O dono cadastra os profissionais e pode ligar cada um a um usuário do painel (#3, ver seção 6).
- [Planejada] O dono convida novos usuários (profissionais) para entrar no painel do negócio.
- [A decidir] Um negócio pode ter mais de um dono?

---

## 4. Isolamento entre negócios (multi-tenant)

Esta é a regra mais importante de segurança do sistema.

- [Implementada] **Um negócio nunca vê os dados de outro.** Toda consulta feita por um usuário logado é limitada ao negócio dele.
- [Implementada] Ao criar um registro pelo painel, ele é ligado automaticamente ao negócio do usuário logado.
- [Implementada] Sem usuário logado (filas, comandos agendados, webhooks), o filtro automático **não** é aplicado. Nesses casos o código precisa filtrar o negócio explicitamente.
- [Planejada] Na **página pública** (`/b/{slug}`), os dados mostrados são sempre os do negócio do endereço, mesmo que o visitante esteja logado no painel de outro negócio (#6).

> No código: todo model que pertence a um negócio usa o trait `PertenceAoNegocio`.

---

## 5. Serviços (#2)

- [Implementada] Cada serviço tem **nome** (até 100 caracteres), **descrição** (opcional, até 1000), **duração**, **preço** e se está **ativo**.
- [Implementada] Pertence a um negócio. Só o dono cadastra, edita, desativa e reativa.
- [Implementada] Os profissionais do negócio **veem** a lista de serviços, mas não alteram nada.
- [Implementada] **Duração**: de 5 a 480 minutos (8 horas), sempre em **múltiplos de 5**.
- [Implementada] **Preço**: obrigatório, nunca negativo, até R$ 999.999,99. **Zero significa gratuito** e aparece como "Gratuito". É guardado em **centavos** (número inteiro), para evitar erros de arredondamento. O dono digita em reais: `35`, `35,5` ou `35,50`.
- [Implementada] **Serviço nunca é excluído, só desativado.** Pode ser reativado. Na lista do painel, os ativos aparecem primeiro.
- [Planejada] Um serviço desativado some da página pública e não aceita novos agendamentos, mas os agendamentos antigos continuam mostrando o nome dele (#6).
- [Implementada] **Cada profissional tem a sua lista de serviços** (decidido na #3, ver seção 6).

> No código: a tabela se chama `servicos` (a issue diz `services`, mas o projeto usa nomes em português). As telas ficam em `/servicos`, `/servicos/novo` e `/servicos/{id}/editar`.

---

## 6. Profissionais (#3)

- [Implementada] Profissional é quem atende. Pertence a um negócio. Tem **nome** (até 100 caracteres), **foto** (opcional) e se está **ativo**.
- [Implementada] Só o dono cadastra, edita, desativa e reativa. Os profissionais do negócio **veem** a lista, mas não alteram nada.
- [Implementada] **O profissional pode ou não estar ligado a um usuário do painel**, porque o dono também pode atender e nem todo profissional precisa entrar no painel.
    - Só usuários do mesmo negócio podem ser ligados.
    - Um usuário é **no máximo um** profissional.
    - Se o usuário excluir a conta, o profissional continua, sem acesso ao painel.
- [Implementada] **Cada profissional tem a sua lista de serviços**, escolhida pelo dono entre os serviços do negócio. A lista pode ficar vazia, mas aí o profissional não pode ser agendado (o painel avisa).
- [Implementada] **Profissional nunca é excluído, só desativado.** Pode ser reativado e mantém a lista de serviços. Na lista do painel, os ativos aparecem primeiro.
- [Planejada] Um profissional desativado some da página pública e não aceita novos agendamentos, mas os agendamentos antigos continuam mostrando o nome dele (#6).
- [Implementada] **Foto**: JPG, PNG ou WebP, até 2 MB. Ao trocar ou remover, a foto antiga é apagada.

> No código: as tabelas se chamam `profissionais` e `profissional_servico` (a issue diz `professionals`). As telas ficam em `/profissionais`, `/profissionais/novo` e `/profissionais/{id}/editar`. As fotos ficam no disco `public` (rode `php artisan storage:link` uma vez).

---

## 7. Horários de atendimento e bloqueios (#4)

**Horários de atendimento**

- [Implementada] Cada profissional tem **horários de atendimento por dia da semana**. Um dia pode ter **vários intervalos** (por exemplo, segunda de 9h às 12h e de 13h às 18h), até 6 por dia. Dia sem intervalo fica fechado.
- [Implementada] O **início vem antes do fim**, e os intervalos de um mesmo dia **não se sobrepõem**. Encostar é permitido (09:00–12:00 e 12:00–13:00).
- [Implementada] Os horários andam de **5 em 5 minutos**, como a duração dos serviços.
- [Implementada] A tela edita a **semana inteira de uma vez**: o que é salvo substitui a semana anterior. Tem um atalho para copiar a segunda para os dias úteis.
- [Implementada] A hora é a do relógio, no **fuso horário do negócio** (09:00 é 09:00 local, sem conversão para UTC).
- [Implementada] Profissional sem horários não pode ser agendado, e a lista de profissionais avisa isso.

**Bloqueios**

- [Implementada] **Bloqueios** tiram horários da agenda: feriados, folgas, consultas etc.
- [Implementada] Um bloqueio vale para o **negócio inteiro** (todos os profissionais, como um feriado) ou **só para um profissional** (como uma folga).
- [Implementada] Pode ser de **dias inteiros** (de 00:00 do primeiro dia até 00:00 do dia seguinte ao último) ou de um **horário específico**, que pode atravessar a noite.
- [Implementada] As datas são digitadas no fuso do negócio e **guardadas em UTC**. O fim é exclusivo.
- [Implementada] O fim precisa ser depois do início e **não pode já ter passado**. Bloqueios sobrepostos são permitidos.
- [Implementada] O **motivo** é opcional (até 100 caracteres) e só aparece no painel.
- [Implementada] Bloqueio **pode ser removido** de verdade, porque nenhum agendamento aponta para ele. Não tem edição: remova e crie outro.
- [Implementada] A lista mostra só os bloqueios **em andamento ou futuros**.
- [Implementada] Só o dono gerencia horários e bloqueios. Os profissionais do painel veem os bloqueios, mas não alteram nada.
- [A decidir] O profissional do painel pode cadastrar as próprias folgas?

> No código: as tabelas se chamam `horarios_atendimento` e `bloqueios` (a issue diz `availabilities` e `blocks`). As telas ficam em `/profissionais/{id}/horarios`, `/bloqueios` e `/bloqueios/novo`. O escopo `Bloqueio::queValemPara($profissional)` traz as folgas dele e os bloqueios do negócio inteiro, para o cálculo de horários livres (#5).

---

## 8. Horários livres (#5)

- [Planejada] Um horário está livre quando:
    1. está dentro do horário de atendimento do profissional;
    2. não cai em nenhum bloqueio;
    3. não se sobrepõe a outro agendamento ativo;
    4. cabe a duração inteira do serviço.
- [Planejada] Horários no passado nunca aparecem como livres.
- [A decidir] Qual a antecedência mínima para agendar (por exemplo, 2 horas antes)?
- [A decidir] Até quantos dias no futuro o cliente pode agendar?
- [A decidir] De quanto em quanto tempo os horários são oferecidos (a cada 15 min, 30 min, ou conforme a duração do serviço)?

---

## 9. Agendamento (#6 e #7)

- [Planejada] O cliente agenda **sem criar conta**, informando **nome, e-mail e telefone**.
- [Planejada] Ele escolhe: serviço → profissional → data → horário.
- [Planejada] **Nunca pode haver dois agendamentos ativos sobrepostos para o mesmo profissional**, nem se dois clientes confirmarem ao mesmo tempo. A garantia fica no banco de dados, não só no código.
- [Planejada] Depois de agendar, o cliente recebe por e-mail um **link de gerenciamento** com um token secreto para **cancelar ou reagendar**, sem precisar de login (#7).
- [Planejada] Os horários são guardados em UTC e mostrados no fuso horário do negócio.
- [A decidir] Quais são os status de um agendamento? Sugestão: `pendente`, `confirmado`, `cancelado`, `concluido`, `faltou`.
- [A decidir] Até quanto tempo antes o cliente pode cancelar ou reagendar pelo link?
- [A decidir] O mesmo cliente (mesmo e-mail) vira um único registro de cliente no negócio?

---

## 10. Etapas futuras (resumo)

Estas regras serão detalhadas quando cada etapa começar.

- **Telegram (etapa 2)**: o cliente vincula o Telegram e recebe lembretes automáticos. Pode confirmar ou cancelar pelo bot.
- **Google Calendar (etapa 3)**: os agendamentos aparecem na agenda do profissional que conectar a conta Google.
- **Pagamento (etapa 4)**: o negócio pode cobrar um sinal pelo Mercado Pago. O status do agendamento muda quando o webhook confirma o pagamento.
- **Assistente de IA (etapa 5)**: o cliente agenda conversando. A IA **nunca cria, cancela ou reagenda sem confirmação explícita do cliente**.

---

## Decisões em aberto

Resumo dos itens [A decidir] acima, para decidir antes de cada issue:

| Issue | Decisão                                                                                     |
| ----- | ------------------------------------------------------------------------------------------- |
| #5    | Antecedência mínima; limite no futuro; intervalo entre horários oferecidos                  |
| #6/#7 | Status do agendamento; prazo para cancelar; cadastro único de cliente                       |
| —     | Mudança de slug; mais de um dono por negócio; profissional cadastrar as próprias folgas      |
