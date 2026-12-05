# MarcAI

Agenda inteligente para pequenos negócios, como salões, barbearias, clínicas e estúdios. O cliente marca um horário pelo site ou conversando com um assistente de IA. O negócio recebe tudo organizado, com lembretes automáticos, sincronização com o Google Calendar e cobrança de sinal.

> Status: em planejamento. Este documento descreve como o projeto será construído.

## Objetivo

Além de ser um produto funcional, o MarcAI é um projeto de estudo para praticar:

- Laravel moderno: filas, jobs, agendador, eventos, webhooks, policies e testes
- Integrações com APIs externas: OAuth, webhooks e tratamento de falhas
- Front-end em React + TypeScript com uma interface bem acabada
- Fluxos com IA: um assistente que usa ferramentas para consultar horários e agendar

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

| Camada | Tecnologia |
| --- | --- |
| Back-end | PHP 8.3+, Laravel |
| Front-end | React, TypeScript, Inertia.js, Tailwind CSS |
| Banco de dados | PostgreSQL |
| Filas e agendador | Laravel Queue (driver database) e Laravel Scheduler |
| Testes | Pest (back-end) |
| IA | API da OpenAI ou da Anthropic, com tool calling |

## Integrações

| Integração | Para quê | Custo |
| --- | --- | --- |
| Telegram Bot API | Lembretes e confirmação de agendamento | Gratuito |
| Google Calendar API | Agendamentos aparecem na agenda do profissional (OAuth) | Gratuito |
| Mercado Pago | Cobrança de sinal, em modo de teste, confirmada por webhook | Gratuito no sandbox |
| API de IA | Assistente de agendamento | Pago por uso, poucos centavos em testes |
| WhatsApp Cloud API | Opcional, no futuro, em modo de teste | Gratuito para testes |

## Modelo de dados (inicial)

- **Negócio**: dados do estabelecimento e configurações
- **Profissional**: quem atende, vinculado a um negócio
- **Serviço**: nome, duração e preço
- **Disponibilidade**: horários de atendimento por profissional e dia da semana
- **Bloqueio**: folgas, feriados e intervalos
- **Cliente**: nome, contato e identificador do Telegram
- **Agendamento**: cliente, profissional, serviço, início, fim e status
- **Pagamento**: valor do sinal, status e referência no Mercado Pago

## Etapas

Cada etapa entrega algo funcionando e é publicada no repositório antes da próxima.

- [ ] **1. Base**: projeto Laravel + React (Inertia), autenticação, cadastro de serviços, profissionais e horários, cálculo de horários livres e tela de agendamento
- [ ] **2. Telegram**: bot que vincula o cliente, lembretes automáticos com filas e agendador, confirmação e cancelamento pelo bot
- [ ] **3. Google Calendar**: login com Google (OAuth) e sincronização dos agendamentos com a agenda do profissional
- [ ] **4. Pagamento**: sinal via Mercado Pago em modo de teste, com webhook atualizando o status do agendamento
- [ ] **5. Assistente de IA**: chat com tool calling (consultar horários, criar, cancelar e reagendar) e confirmação antes de qualquer ação
- [ ] **6. Publicação**: testes automatizados no GitHub Actions, deploy e uma versão de demonstração

## Decisões em aberto

- Um negócio só (mais simples) ou vários negócios na mesma instalação (multi-tenant)
- Como o cliente se identifica: conta com senha, link mágico por e-mail ou só pelo Telegram
- Qual provedor de IA usar no assistente
- Onde hospedar a versão de demonstração

## Como rodar

Instruções serão adicionadas na etapa 1.
