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
- [Implementada] Cada negócio configura as **regras da agenda**, usadas no cálculo dos horários livres (#5, ver seção 8): antecedência mínima, limite de dias à frente e intervalo entre os horários oferecidos.
- [Implementada] Qualquer usuário do negócio pode **ver** as configurações. Só o **dono** pode **alterar**.
- [A decidir] Mudar o slug quebra os links antigos da página pública. Vamos permitir livremente, avisar o dono ou manter um redirecionamento?

---

## 3. Usuários e papéis

- [Implementada] Todo usuário do painel pertence a **um único negócio**.
- [Implementada] Papéis possíveis: `dono` e `profissional`.
- [Implementada] O **e-mail é único no sistema inteiro**. A mesma pessoa não pode ter conta em dois negócios com o mesmo e-mail.
- [Implementada] Quando o **dono exclui a conta**, o negócio é excluído junto, com todos os dados dele (usuários, profissionais, serviços, clientes, agendamentos e pagamentos). A tela mostra o que será apagado.
- [Implementada] O dono **não consegue excluir a conta** enquanto houver reservas por vir (pendentes ou confirmadas) ou sinais por devolver.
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
- [Implementada] Na **página pública** (`/b/{slug}`), os dados mostrados são sempre os do negócio do endereço, mesmo que o visitante esteja logado no painel de outro negócio (#6).

> No código: todo model que pertence a um negócio usa o trait `PertenceAoNegocio`.

---

## 5. Serviços (#2)

- [Implementada] Cada serviço tem **nome** (até 100 caracteres), **descrição** (opcional, até 1000), **duração**, **preço** e se está **ativo**.
- [Implementada] Pertence a um negócio. Só o dono cadastra, edita, desativa e reativa.
- [Implementada] Os profissionais do negócio **veem** a lista de serviços, mas não alteram nada.
- [Implementada] **Duração**: de 5 a 480 minutos (8 horas), sempre em **múltiplos de 5**.
- [Implementada] **Preço**: obrigatório, nunca negativo, até R$ 999.999,99. **Zero significa gratuito** e aparece como "Gratuito". É guardado em **centavos** (número inteiro), para evitar erros de arredondamento. O dono digita em reais: `35`, `35,5` ou `35,50`.
- [Implementada] **Serviço nunca é excluído, só desativado.** Pode ser reativado. Na lista do painel, os ativos aparecem primeiro.
- [Implementada] Um serviço desativado some da página pública e não aceita novos agendamentos, mas os agendamentos antigos continuam mostrando o nome dele (#6).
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
- [Implementada] Um profissional desativado some da página pública e não aceita novos agendamentos, mas os agendamentos antigos continuam mostrando o nome dele (#6).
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

- [Implementada] Um horário está livre quando:
    1. está dentro do horário de atendimento do profissional;
    2. não cai em nenhum bloqueio, nem do profissional nem do negócio inteiro;
    3. não se sobrepõe a outro agendamento que ocupa o horário (todos menos os cancelados);
    4. cabe a duração inteira do serviço antes do fim do intervalo de atendimento.
- [Implementada] Encostar não é sobrepor: com um agendamento das 10:00 às 10:30, um serviço de 30 minutos pode começar às 09:30 ou às 10:30.
- [Implementada] Horários no passado nunca aparecem como livres. O "agora" é o do fuso do negócio.
- [Implementada] Só aparecem horários de profissionais e serviços **ativos**, e só se o profissional faz o serviço.
- [Implementada] **Antecedência mínima**: configurável por negócio, padrão **2 horas**. Opções: sem antecedência, 30 minutos, 1, 2, 4 ou 12 horas, 1 ou 2 dias. Com 2 horas, quem entra às 10:00 vê horários a partir das 12:00.
- [Implementada] **Limite no futuro**: configurável por negócio, de 1 a 365 dias, padrão **60 dias**. Conta a partir de hoje e inclui o último dia.
- [Implementada] **Intervalo entre os horários oferecidos**: configurável por negócio, padrão **15 minutos**. Opções: 5, 10, 15, 20, 30 ou 60 minutos. A contagem começa no início de cada intervalo de atendimento: das 09:00, com 15 minutos, saem 09:00, 09:15, 09:30...
- [Implementada] **Qualquer profissional**: junta os horários de todos os profissionais ativos que fazem o serviço e informa, em cada horário, quem está livre.
- [Implementada] O cálculo sempre usa o negócio do serviço, mesmo que o visitante esteja logado no painel de outro negócio.

> No código: `App\Services\HorariosLivres`, com os métodos `doProfissional()` e `deQualquerProfissional()`. As regras da agenda ficam nas colunas `antecedencia_minima_minutos`, `limite_dias_futuro` e `intervalo_horarios_minutos` da tabela `negocios`, e o dono altera em **Configurações do negócio**.

---

## 9. Agendamento (#6 e #7)

**Página pública** (`/b/{slug}`)

- [Implementada] O cliente agenda **sem criar conta**, informando **nome, e-mail e telefone**.
- [Implementada] Ele escolhe, nesta ordem: serviço → profissional (ou **qualquer profissional**) → dia → horário → dados.
- [Implementada] Só aparecem serviços ativos que pelo menos um profissional ativo faz, e só os profissionais ativos que fazem o serviço escolhido.
- [Implementada] Os dias vão de hoje até o limite de dias do negócio. Os horários são os livres (seção 8).
- [Implementada] Com "qualquer profissional", o agendamento fica com o primeiro profissional livre no horário (pela ordem de cadastro).
- [Implementada] Depois de agendar, o cliente vê uma **tela de confirmação**. Ela só aparece logo após o agendamento (o agendamento vem da sessão, nunca de um número na URL), para ninguém ver o agendamento de outra pessoa.
- [Implementada] O envio do formulário é limitado a 10 pedidos por minuto por visitante.

**Agendamento**

- [Implementada] O agendamento feito pela página pública já nasce **confirmado**.
- [Implementada] **Status**: `pendente` (esperando o sinal, seção 12), `confirmado`, `cancelado`, `concluido` e `faltou`. **Só `cancelado` libera o horário.**
- [Implementada] **Nunca pode haver dois agendamentos ativos sobrepostos para o mesmo profissional**, nem se dois clientes confirmarem ao mesmo tempo. São três proteções:
    1. o pedido trava a agenda do profissional (ou dos profissionais, em "qualquer profissional") até terminar;
    2. com a agenda travada, os horários livres são calculados de novo e o horário escolhido precisa continuar livre;
    3. no banco, uma restrição de exclusão do PostgreSQL recusa a sobreposição, se algo escapar.
- [Implementada] Horário que não é oferecido (fora do expediente, no passado, fora do intervalo do negócio, já ocupado) é recusado com a mensagem "Esse horário não está mais disponível. Escolha outro."
- [Implementada] Os horários são guardados em UTC, com o fim exclusivo, e mostrados no fuso horário do negócio.
- [Implementada] Ao agendar, remarcar ou cancelar, o cliente recebe um **e-mail**, enviado pela fila depois que a mudança é gravada.

**Link de gerenciamento** (`/a/{token}`, #7)

- [Implementada] O e-mail de confirmação traz um **link secreto** (token aleatório de 48 caracteres, um por agendamento) para **ver, cancelar ou remarcar**, sem login. O link também aparece na tela de confirmação, logo depois de agendar.
- [Implementada] Quem tem o link pode mexer no agendamento. Por isso o token nunca aparece no painel nem nos dados do agendamento, e as páginas do link são limitadas a 30 pedidos por minuto.
- [Implementada] O cliente pode cancelar ou remarcar até o **prazo do negócio** antes do horário. O dono configura em Configurações → Agenda: até a hora do atendimento, 1, 2, 4, 12, 24 ou 48 horas antes. **Padrão: 24 horas.** Depois do prazo, a página mostra o telefone do negócio.
- [Implementada] Só agendamentos `pendente` ou `confirmado` podem mudar. `cancelado`, `concluido` e `faltou` ficam como estão.
- [Implementada] **Remarcar** mantém o serviço e o link. O cliente escolhe de novo o **profissional (ou qualquer um)**, o dia e o horário. O horário atual dele não conta como ocupado, então dá para ir para um horário que encosta nele. As mesmas três proteções contra sobreposição valem aqui.
- [Implementada] **Cancelar** pede confirmação e libera o horário na hora.

**Clientes**

- [Implementada] Cada negócio tem os seus clientes. O mesmo e-mail em dois negócios são dois clientes diferentes.
- [Implementada] Dentro do negócio, o cliente é **reaproveitado pelo e-mail** (sem diferença entre maiúsculas e minúsculas). Quem agenda pela página não comprova o e-mail, então o cadastro **não muda**: o nome e o telefone digitados ficam **só naquele agendamento** (é o que aparece na agenda, nos e-mails e no Google). O cadastro fica com os dados do primeiro agendamento (#26).

**Agenda do painel**

- [Implementada] A agenda mostra os agendamentos de um **dia** ou de uma **semana** (segunda a domingo), com o status de cada um, inclusive os cancelados.
- [Implementada] O **dono** vê a agenda de todos e pode filtrar por profissional. O **profissional do painel** vê só a própria agenda (se não estiver ligado a um cadastro de profissional, não vê nenhum agendamento).
- [Implementada] O **dono** pode **cancelar** um agendamento pela agenda, a qualquer momento antes do horário (o prazo do cliente não vale para ele). O cliente recebe um e-mail avisando que o negócio cancelou. O profissional do painel não cancela.

> No código: tabelas `clientes` e `agendamentos` (a issue diz `customers` e `appointments`). Agendar, remarcar e cancelar ficam em `App\Services\AgendarHorario`. A página pública fica em `PaginaDeAgendamentoController`, o link do cliente em `GerenciarAgendamentoController` e a agenda do painel em `/agenda` (`AgendaController`). Os e-mails são `App\Mail\AgendamentoConfirmado` e `AgendamentoCancelado`.

---

## 10. Telegram (#16)

**Bot**

- [Implementada] Um **bot só do MarcAI** para todos os negócios. As mensagens sempre dizem o nome do negócio.
- [Implementada] O bot só conversa em chat privado e só responde a `/start` e aos botões dos lembretes.

**Vínculo**

- [Implementada] O link do bot vai **só por e-mail**, para o endereço do cadastro: no e-mail de confirmação (até o cliente ligar) e quando ele toca em **Receber lembretes no Telegram** na tela de confirmação ou na página do link (até 3 e-mails por hora por cliente). Quem agendou com o e-mail de outra pessoa não recebe o link (#26).
- [Implementada] O link leva um **código assinado**, que vence em **7 dias** e serve **uma vez**. Ao tocar em **Iniciar**, o chat fica ligado ao **cliente** naquele negócio, e vale para os próximos agendamentos dele. O token do link do agendamento não liga o Telegram.
- [Implementada] Se o cliente bloquear o bot, ele é desligado na próxima tentativa de lembrete.

**Lembretes**

- [Implementada] **24 horas antes**, com os botões **Confirmar presença** e **Cancelar**, e **2 horas antes**, só o aviso. Só para agendamentos `confirmado` de clientes com Telegram (quem ainda não pagou o sinal não recebe).
- [Implementada] Cada lembrete sai **uma vez só**: o comando `lembretes:enviar` roda a cada 5 minutos pelo agendador, marca o lembrete como enviado e coloca o envio na fila.
- [Implementada] Quem marca em cima da hora não recebe os lembretes cuja hora já passou (marcando para daqui a 3 horas, não vem o de 24 horas). Ao **remarcar**, os lembretes e a presença confirmada voltam a valer para o horário novo.

**Ações pelo bot**

- [Implementada] **Confirmar presença** marca o agendamento, e a agenda do painel mostra "Presença confirmada".
- [Implementada] **Cancelar** pede confirmação ("Sim, cancelar" ou "Não, voltar"). Cancelado, o horário fica livre e o cliente também recebe o e-mail de cancelamento.
- [Implementada] As ações pelo bot seguem o mesmo **prazo** do link do e-mail. Depois dele, o bot mostra o telefone do negócio.
- [Implementada] Um botão só funciona no chat do próprio cliente do agendamento.

> No código: `App\Services\Telegram` (API, mensagens e o tratamento do que chega), `TelegramWebhookController`, o job `EnviarLembrete` e os comandos `lembretes:enviar`, `telegram:ouvir` e `telegram:webhook`.

---

## 11. Google Calendar (#18)

**Conexão**

- [Implementada] O Google serve **só para a agenda**: o login no painel continua com e-mail e senha.
- [Implementada] Cada **usuário do painel** conecta a **própria** conta Google em Configurações → Google Calendar. Os agendamentos que vão para lá são os do **profissional ligado a esse usuário**, na agenda principal da conta.
- [Implementada] O MarcAI pede só o acesso aos eventos do Calendar (e o e-mail da conta, para mostrar qual está conectada), com acesso **offline**, para funcionar mesmo com o usuário fora do painel. Os tokens ficam **criptografados** no banco.
- [Implementada] Ao conectar, os agendamentos futuros ativos do profissional vão para o Google.
- [Implementada] Ao **desconectar**, o acesso é revogado no Google. Os eventos já criados continuam lá; os próximos agendamentos não vão mais.
- [Implementada] Se o usuário tirar o acesso pelo Google, a conexão é apagada na próxima tentativa e ele precisa conectar de novo.

**Eventos (MarcAI → Google)**

- [Implementada] Agendar **cria** o evento; remarcar **atualiza** o mesmo evento; cancelar **apaga**. Remarcar para um profissional de outra conta (ou sem conta) apaga o evento da conta antiga.
- [Implementada] O evento tem o serviço e o nome do cliente no título, e o telefone, o e-mail e o link da agenda do painel na descrição.
- [Implementada] Tudo vai **pela fila**, depois que a mudança é gravada. Se o Google estiver fora do ar, o envio é tentado de novo (3 tentativas). Se o usuário apagou o evento no Google, ele é criado de novo na próxima mudança.

**Horários ocupados (Google → MarcAI)**

- [Implementada] O que estiver **ocupado** no Google Calendar do profissional conta como ocupado no cálculo dos horários livres (seção 8), na página pública e ao agendar ou remarcar.
- [Implementada] Não contam: eventos marcados como **disponível**, eventos cancelados e os eventos que o próprio MarcAI criou (esses já são agendamentos). Eventos de **dia inteiro** ocupam o dia todo.
- [Implementada] A consulta ao Google fica **2 minutos em cache** por profissional e dia. Se o Google falhar, a página pública continua funcionando só com a agenda do MarcAI.

> No código: tabela `contas_google`, `App\Services\Google` (`GoogleCalendar` e `OcupadosNoGoogle`), o job `SincronizarEventoGoogle` e `Settings\GoogleCalendarController`.

---

## 12. Pagamento do sinal (#20)

**Sinal**

- [Implementada] O sinal é **opcional e definido em cada serviço**, em reais: no mínimo R$ 1,00 e no máximo o preço do serviço. Sem sinal, o agendamento é confirmado na hora, como antes.
- [Implementada] O pagamento é pelo **Mercado Pago** (Checkout Pro), com **uma conta só**, configurada no `.env`, para todos os negócios. Neste projeto, com credenciais de teste.
- [Implementada] Sem o Mercado Pago configurado, nenhum sinal é cobrado (o valor fica salvo no serviço).

**Reserva**

- [Implementada] Com sinal, o agendamento nasce **`pendente`** e o horário fica **reservado por 30 minutos**. O cliente vai direto para o link do agendamento (seção do link), onde paga.
- [Implementada] A confirmação por e-mail e o evento no Google Calendar só saem quando o pagamento é **aprovado**; aí o agendamento vira `confirmado`. Pendentes de sinal não recebem lembrete do Telegram.
- [Implementada] Sem pagamento aprovado em 30 minutos, o agendamento é **cancelado**, o horário volta a ficar livre e o cliente recebe um e-mail avisando. Um comando do agendador confere isso a cada minuto.
- [Implementada] Vale a **hora em que o cliente pagou** (a data de aprovação que o Mercado Pago informa), não a hora em que o aviso chega. Pago até o fim do prazo, inclusive, e com a reserva ainda pendente: confirma. Pago depois: a reserva é cancelada e o sinal volta. Sem essa data, vale a hora do aviso (#26).
- [Implementada] O pagamento aprovado e a confirmação da reserva são gravados **juntos**, numa transação só. Se um sinal aprovado ficar com a reserva pendente (por uma falha antiga), a próxima notificação ou o comando do agendador acerta.
- [Implementada] Boleto não é aceito (leva dias para compensar) e o pagamento é à vista.

**Aprovação**

- [Implementada] O status do pagamento é **sempre consultado na API do Mercado Pago**. A notificação (webhook) só diz qual pagamento mudou, e o status que vem na URL de volta do checkout é ignorado.
- [Implementada] A notificação precisa da **assinatura** (`x-signature`) válida, feita com a chave secreta do webhook.
- [Implementada] Além da notificação, o pagamento é conferido na **volta do checkout** e **antes de cancelar** uma reserva vencida. Assim funciona também sem webhook (no ambiente local).
- [Implementada] Só vale um pagamento aprovado, em reais, com pelo menos o valor do sinal. Notificações repetidas não confirmam duas vezes.

**Reembolso**

- [Implementada] Cancelou depois de pagar: o sinal é **devolvido** pelo Mercado Pago. Vale para o cliente (pelo link ou pelo bot, que só cancelam dentro do prazo do negócio) e para o dono, pelo painel.
- [Implementada] Pagamento aprovado **depois** de a reserva vencer (ou de cancelar) também é devolvido: o horário pode já ser de outra pessoa.
- [Implementada] O reembolso vai pela fila, com novas tentativas se o Mercado Pago falhar, e nunca devolve duas vezes. Devoluções feitas direto no Mercado Pago também aparecem no MarcAI.
- [Implementada] A agenda do painel mostra "Aguardando sinal", "Sinal pago" ou "Sinal devolvido".

> No código: tabela `pagamentos`, `App\Services\MercadoPago` (`MercadoPago` e `AtualizarPagamento`), o job `ReembolsarSinal`, o comando `pagamentos:expirar` e os controllers `PagamentoDoSinalController` e `MercadoPagoWebhookController`.

---

## 13. Assistente de agendamento com IA (#22)

**Onde aparece**

- [Implementada] Na **página pública** do negócio, acima do formulário: o cliente pergunta serviços, preços e horários livres, e o assistente propõe um agendamento.
- [Implementada] No **link do agendamento**: o assistente propõe **remarcar** (mesmo serviço, outro dia, horário ou profissional) ou **cancelar** aquele agendamento, só enquanto o cliente ainda pode alterar (prazo da seção 9).
- [Implementada] A identidade vem **só do link**. Pela página pública o assistente não vê nem altera agendamentos de ninguém; para remarcar ou cancelar, o cliente usa o link que recebeu por e-mail.
- [Implementada] Usa o **Claude Haiku 5.5** pela API da Anthropic, com a chave `ANTHROPIC_API_KEY` no `.env` (uma conta para todos os negócios). Sem a chave, o chat não aparece e o formulário funciona como antes.
- [Implementada] Para testar sem custo, `ASSISTENTE_PROVEDOR=groq` usa o **Groq** (cota gratuita, modelo GPT OSS 120B) com a chave `GROQ_API_KEY`. As ferramentas, os limites e a confirmação por botão são os mesmos (#28).

**Confirmação**

- [Implementada] A IA **nunca cria, cancela ou remarca sozinha**. Ela consulta à vontade (serviços, horários livres) e, quando tem tudo, monta uma **proposta**: um resumo com um botão "Confirmar". Só o botão executa.
- [Implementada] A proposta já é conferida ao ser montada (horário livre agora, dados do cliente válidos) e de novo ao confirmar, pelas **mesmas regras do formulário**: horário livre com trava, antecedência, limite de dias, prazo de alteração e sinal. Se o horário foi tomado nesse meio-tempo, o cliente é avisado e nada é feito.
- [Implementada] Uma mensagem nova descarta a proposta anterior. Depois de confirmar, a conversa recomeça.
- [Implementada] Com sinal, confirmar leva ao link para pagar, como no formulário (seção 12).

**Conversa**

- [Implementada] A conversa fica na **sessão do visitante**, separada por página (cada negócio e cada link têm a sua). O navegador só manda o texto do cliente; o histórico nunca vem dele.
- [Implementada] Limites para proteger o custo: até **1000 caracteres** por mensagem, **20 mensagens** por conversa (depois, "Recomeçar" ou o formulário) e 20 por minuto. Cada mensagem faz no máximo 6 chamadas ao modelo.
- [Implementada] Se a API falhar, o cliente é avisado e a mensagem não entra no histórico. Pedidos fora do assunto recebem uma resposta educada.

> No código: `App\Services\Assistente` (`AssistenteDeAgendamento` com o laço da conversa, `Ferramentas`, e `Claude` ou `CompativelComOpenAI`, atrás da interface `ModeloDeLinguagem`), o `AssistenteController` e o componente `assistente-de-agendamento.tsx`.

---

## 14. Etapas futuras (resumo)

Estas regras serão detalhadas quando cada etapa começar.

- **Publicação (etapa 6)**: testes no GitHub Actions, deploy e uma versão de demonstração.

---

## Decisões em aberto

Resumo dos itens [A decidir] acima, para decidir antes de cada issue:

| Issue | Decisão                                                                                 |
| ----- | --------------------------------------------------------------------------------------- |
| —     | Mudança de slug; mais de um dono por negócio; profissional cadastrar as próprias folgas |
