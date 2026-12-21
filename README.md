# MarcAI

Agenda inteligente para pequenos negócios, como salões, barbearias, clínicas e estúdios. O cliente marca um horário pelo site ou conversando com um assistente de IA. O negócio recebe tudo organizado, com lembretes automáticos, sincronização com o Google Calendar e cobrança de sinal.

> Status: em desenvolvimento, na etapa 6 (Publicação). O andamento de cada etapa está em [Etapas](#etapas).

## Objetivo

Além de ser um produto funcional, o MarcAI é um projeto de estudo para praticar:

- Laravel moderno: filas, jobs, agendador, eventos, webhooks, policies e testes
- Integrações com APIs externas: OAuth, webhooks e tratamento de falhas
- Front-end em React + TypeScript com uma interface bem acabada
- Fluxos com IA: um assistente que usa ferramentas para consultar horários e agendar

## Regras de negócio

As regras de como o sistema deve se comportar, e as decisões ainda em aberto, ficam em [docs/regras-de-negocio.md](docs/regras-de-negocio.md).

## Funcionalidades

**Painel do negócio**

- Cadastro de serviços (nome, duração, preço) e profissionais
- Horários de atendimento, folgas e bloqueios
- Agenda em formato de calendário, com status de cada agendamento
- Clientes e histórico de atendimentos

**Agendamento pelo cliente**

- Página pública do negócio com os serviços e os horários livres
- Escolha de serviço, profissional, data e horário
- Confirmação, cancelamento e reagendamento

**Assistente de IA**

- Chat em que o cliente pede em linguagem natural, por exemplo "quero cortar o cabelo sexta à tarde"
- A IA consulta os horários livres, sugere opções, confirma e cria o agendamento
- Nunca agenda sem confirmação explícita do cliente

## Stack

| Camada            | Tecnologia                                                                            |
| ----------------- | ------------------------------------------------------------------------------------- |
| Back-end          | PHP 8.3+, Laravel                                                                     |
| Front-end         | React, TypeScript, Inertia.js, Tailwind CSS                                           |
| Banco de dados    | PostgreSQL                                                                            |
| Filas e agendador | Laravel Queue (driver database) e Laravel Scheduler                                   |
| Testes            | Pest (back-end)                                                                       |
| IA                | API da Anthropic (Claude Haiku 5.5) ou Groq (gratuito, para testes), com tool calling |

## Integrações

| Integração          | Para quê                                                    | Custo                                   |
| ------------------- | ----------------------------------------------------------- | --------------------------------------- |
| Telegram Bot API    | Lembretes e confirmação de agendamento                      | Gratuito                                |
| Google Calendar API | Agendamentos aparecem na agenda do profissional (OAuth)     | Gratuito                                |
| Mercado Pago        | Cobrança de sinal, em modo de teste, confirmada por webhook | Gratuito no sandbox                     |
| API de IA           | Assistente de agendamento                                   | Pago por uso, poucos centavos em testes |
| WhatsApp Cloud API  | Opcional, no futuro, em modo de teste                       | Gratuito para testes                    |

## Modelo de dados (inicial)

- **Negócio**: dados do estabelecimento, endereço da página pública (slug) e configurações
- **Usuário**: dono ou profissional que acessa o painel, vinculado a um negócio
- **Profissional**: quem atende, vinculado a um negócio
- **Serviço**: nome, duração e preço
- **Disponibilidade**: horários de atendimento por profissional e dia da semana
- **Bloqueio**: folgas, feriados e intervalos
- **Cliente**: nome, e-mail, telefone e identificador do Telegram
- **Agendamento**: cliente, profissional, serviço, início, fim, status e token do link de gerenciamento
- **Pagamento**: valor do sinal, status e referência no Mercado Pago

## Etapas

Cada etapa entrega algo funcionando e é publicada no repositório antes da próxima.

- [x] **1. Base**
    - [x] Projeto Laravel + React (Inertia), TypeScript, Tailwind e Pest
    - [x] Autenticação
    - [x] Negócios e vínculo do usuário ao negócio
    - [x] Cadastro de serviços
    - [x] Cadastro de profissionais
    - [x] Horários de atendimento, folgas e bloqueios
    - [x] Cálculo de horários livres
    - [x] Página pública de agendamento e agenda do painel
    - [x] Link por e-mail para o cliente cancelar ou remarcar
- [x] **2. Telegram**: bot que vincula o cliente, lembretes automáticos com filas e agendador, confirmação e cancelamento pelo bot
- [x] **3. Google Calendar**: cada profissional conecta a própria agenda; os agendamentos viram eventos e os ocupados do Google bloqueiam horários
- [x] **4. Pagamento**: sinal opcional por serviço, pago pelo Mercado Pago em modo de teste, com reserva de 30 minutos, webhook e reembolso ao cancelar
- [x] **5. Assistente de IA**: a recepcionista virtual Bia, um chat com tool calling no canto da página pública e do link do agendamento (consultar horários, agendar, cancelar e remarcar), com confirmação por botão antes de qualquer ação
- [ ] **6. Publicação**: testes automatizados no GitHub Actions, deploy e uma versão de demonstração

## Decisões

| Tema           | Decisão                                                                                                                                                                                                    |
| -------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Negócios       | Vários negócios na mesma instalação (multi-tenant). Cada negócio tem uma página pública própria, como `/b/barbearia-do-joao`, e todos os dados ficam ligados ao seu negócio.                               |
| Cliente final  | Agenda sem criar conta, informando nome, e-mail e telefone. Recebe por e-mail um link para cancelar ou reagendar. O Telegram é vinculado na etapa 2.                                                       |
| Painel         | Donos e profissionais entram com e-mail e senha.                                                                                                                                                           |
| Provedor de IA | Claude Haiku 5.5, pela API da Anthropic. Para testar sem custo, o Groq (API compatível com a da OpenAI). O código fica isolado atrás da interface `ModeloDeLinguagem`, e o provedor é escolhido no `.env`. |
| Hospedagem     | Escolhida na etapa 6.                                                                                                                                                                                      |

## Fluxo de trabalho

- Cada tarefa vira uma issue no GitHub.
- Cada etapa é feita numa branch própria, como `etapa-1/base`, e entra na `main` por pull request.

## Como rodar

Requisitos: PHP 8.3+, Composer, Node.js 20+ e PostgreSQL.

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

No `.env`, preencha `DB_USERNAME` e `DB_PASSWORD` do PostgreSQL. Depois:

```bash
php artisan migrate        # cria o banco "marcai" se ele ainda não existir
php artisan storage:link   # para as fotos dos profissionais
composer run dev           # servidor, fila, agendador e Vite juntos
```

A aplicação abre em http://localhost:8000.

Os e-mails para os clientes vão pela fila (o `composer run dev` já roda o worker). Com `MAIL_MAILER=log`, o padrão, eles são gravados em `storage/logs/laravel.log` em vez de enviados. Para vê-los formatados, use o Mailpit: `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1` e `MAIL_PORT=1025`, e abra http://localhost:8025.

Para rodar os testes: `php artisan test`.

### Telegram

Os lembretes vão por um bot do Telegram. Para testar localmente:

1. No Telegram, fale com o [@BotFather](https://t.me/BotFather), mande `/newbot` e siga os passos. Ele devolve o **token** e o **nome de usuário** do bot.
2. No `.env`, preencha `TELEGRAM_BOT_TOKEN` e `TELEGRAM_BOT_USERNAME` (sem o `@`).
3. Num terminal à parte, rode `php artisan telegram:ouvir`. Localmente o Telegram não alcança o webhook, então esse comando busca as mensagens do bot.
4. Faça um agendamento, toque em **Receber lembretes no Telegram**, abra o link que chega no e-mail (no ambiente local, em `storage/logs/laravel.log`) e toque em **Iniciar** no bot.

Os lembretes saem pelo agendador (`php artisan schedule:work`, já incluso no `composer run dev`). Para mandar na hora, sem esperar os 5 minutos, rode `php artisan lembretes:enviar`.

Em produção, com https, defina também `TELEGRAM_WEBHOOK_SECRET` (16 a 256 letras, números, `_` ou `-`) e rode `php artisan telegram:webhook` uma vez.

### Google Calendar

Cada usuário do painel conecta a própria agenda em **Configurações → Google Calendar**. Para isso funcionar, crie uma credencial OAuth no Google Cloud:

1. Em [console.cloud.google.com](https://console.cloud.google.com), crie um projeto e ative a **Google Calendar API**.
2. Em **Google Auth Platform**, configure a tela de consentimento (tipo **Externo**) e adicione o seu e-mail como **usuário de teste**.
3. Em **Clientes**, crie um **ID do cliente OAuth** do tipo **Aplicativo da Web**, com o URI de redirecionamento `http://localhost:8000/settings/google-calendar/retorno` (troque pelo seu `APP_URL`, se for outro).
4. No `.env`, preencha `GOOGLE_CLIENT_ID` e `GOOGLE_CLIENT_SECRET`.

Os eventos vão pela fila (o `composer run dev` já roda o worker). Enquanto o app estiver em modo de teste no Google, só os usuários de teste conseguem conectar.

### Pagamento do sinal

Cada serviço pode cobrar um sinal (em **Serviços → Editar**). O cliente paga pelo Mercado Pago e o agendamento é confirmado quando o pagamento é aprovado. Para testar:

1. Em [mercadopago.com.br/developers](https://www.mercadopago.com.br/developers/panel/app), crie uma aplicação do tipo **Checkout Pro**.
2. Em **Credenciais de teste**, copie o **Access Token** para `MERCADOPAGO_ACCESS_TOKEN` no `.env`.
3. Para pagar, use as **contas de teste** e os **cartões de teste** da documentação do Mercado Pago (nada é cobrado de verdade).
4. O agendador (`composer run dev` já roda) cancela as reservas sem pagamento depois de 30 minutos, e a fila manda os e-mails e os reembolsos.

No ambiente local o Mercado Pago não consegue chamar o webhook, mas não faz falta: o pagamento é conferido na volta do checkout e antes de a reserva vencer. Num servidor com `https`, cadastre `https://SEU-DOMINIO/mercadopago/webhook` em **Webhooks** (evento **Pagamentos**) e copie a **assinatura secreta** para `MERCADOPAGO_WEBHOOK_SECRET`.

### Assistente de IA

A recepcionista Bia aparece no canto inferior direito da página pública e do link do agendamento quando o provedor escolhido em `ASSISTENTE_PROVEDOR` tem chave. Sem chave, o chat simplesmente não aparece.

**Groq (gratuito, para testes)**

1. Em [console.groq.com/keys](https://console.groq.com/keys), entre (ou crie a conta) e crie uma chave.
2. No `.env`, use `ASSISTENTE_PROVEDOR=groq` e coloque a chave em `GROQ_API_KEY`.
3. O modelo é o GPT OSS 120B (`openai/gpt-oss-120b`); dá para trocar com `GROQ_MODELO`. A cota gratuita tem limite de pedidos por minuto e por dia; quando passa, o chat avisa que o assistente não respondeu.

**Claude (pago, o padrão)**

1. Em [platform.claude.com](https://platform.claude.com), entre (ou crie a conta) e, em **API Keys**, crie uma chave.
2. No `.env`, use `ASSISTENTE_PROVEDOR=claude` e coloque a chave em `ANTHROPIC_API_KEY`.
3. O modelo é o Claude Haiku 5.5 (`claude-haiku-5-5`); dá para trocar com `ANTHROPIC_MODELO`. Cada conversa custa frações de centavo.

Nos dois, há limite de mensagens por conversa e por minuto.

O assistente só consulta e propõe: agendar, remarcar e cancelar acontecem quando o cliente toca em **Confirmar**, pelas mesmas regras do formulário.
