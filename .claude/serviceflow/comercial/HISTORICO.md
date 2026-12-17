## Registro das etapas

(cada etapa concluída acrescenta aqui: arquivos principais, migrations, testes, decisões e pendências)

### Etapa 1 — Base de idiomas e país da organização (2026-12-16)

- Config/código: `config/serviceflow.php`, `app/Support/Localization.php`, `app/Http/Middleware/SetLocale.php`
  (registrado em `bootstrap/app.php`), `config/app.php` (fallback `pt_BR`).
- Idiomas: `lang/es.json`, `lang/es/{auth,passwords,validation}.php` (espanhol neutro, "tú"); chaves novas em
  `lang/pt_BR.json`.
- Migrations: `2026_12_16_104952_add_locale_to_users_table` (`users.locale`, padrão `pt_BR`) e
  `2026_12_16_104953_add_country_and_locale_to_organizations_table` (`country` BR, `currency` BRL,
  `timezone` America/Sao_Paulo, `assistant_locale` pt_BR como padrões para as existentes).
- Modelos/factories: `User` (`locale` fillable), `Organization` (novos campos fillable), `OrganizationFactory::inCountry()`.
- Telas: componentes `x-flag` e `x-country-picker`; país em `pages/auth/register` (passo 4) e
  `pages/auth/complete-profile`; idioma em `pages/more/settings`; `SocialSignIn` grava idioma e padrões do país.
- Testes: `tests/Feature/LocalizationTest.php` (paridade de chaves JSON e PHP, middleware, padrões das organizações,
  cadastro em pt/es com país, troca de idioma e isolamento) e 2 testes novos em `SocialSignInTest.php`.
  Suíte: 589 passando. Build ok.
- Visual: pendente (sem servidor local rodando; telas exigem login/3 passos do cadastro). Conferir em 390/1440 px na
  Etapa 2: passo 4 do cadastro (grade 2x2 de países), "Complete seu cadastro" e Mais > Configurações > Idioma.
- Os textos antigos dessas telas continuam fixos em português; a tradução é da Etapa 2.

### Etapa 2 — Tradução: autenticação, cadastro, menu e telas gerais (2026-12-16)

- Telas: `pages/auth/*` (entrar, cadastro, recuperar/redefinir senha, completar cadastro), `layouts/app` e `layouts/guest`
  (`lang` dinâmico), `partials/head` (título e descrição), `boas-vindas`, `offline`, `pages/home`, `pages/more/*`
  (Mais, Ajuda, Configurações, Perfil do negócio, Como você entra, Como o assistente trabalha) e componentes
  (`password-input`, `social-buttons`, `modal`, `mic-button`, `voice-recorder`, `month-picker`, `page-header`,
  `list-item`, `badge`).
- PHP: `Navigation` (menu), `Onboarding` (boas-vindas e passos), `Dashboard` (cartões e "Precisa da sua atenção"),
  `SocialProviders`, `SocialSignInRefused`, `SocialAuthController` (mensagens), `AppServiceProvider` (e-mail de nova
  senha), `User::preferredLocale()`.
- Traduções: ~510 chaves novas em `lang/pt_BR.json` e `lang/es.json` (inclui atividades, status dos selos e permissões do
  assistente usados nas próximas etapas).
- Testes: `tests/Feature/TranslatedScreensTest.php` (guarda de chaves; 5 telas de visitante e 7 telas logadas em `es` sem
  nenhuma frase portuguesa conhecida; frases-chave; e-mail de nova senha em `es` e em `pt_BR`). Ajustados
  `LocalizationTest` e `SocialSignInTest` (atividade no idioma da tela). Suíte: 606 passando. Build ok.
- Visual: conferido no Chrome (1366 px) Início e Configurações em espanhol e de volta em português (usuário local voltou
  para `pt_BR`). Não conferido em 390 px nem as telas de visitante em espanhol (o navegador está em português).
- Pendências: a data do Início ("Quarta-feira, 16 de dezembro") segue em português (Etapa 8); `instruction` das permissões
  do assistente vai para a IA em português (Etapa 7); dados de demonstração continuam em português.

### Etapa 3 — Tradução: conversas, contatos e triagem (2026-12-16)

- Telas: `pages/messages`, `pages/clients/{index,show,form}`, `pages/triage/{index,form}`, `pages/whatsapp/connect`,
  `partials/assistant-note`, `components/filter-menu` (rótulos traduzidos).
- PHP: `LiveConversationInbox` (tipos de mídia, transcrição/resumo, reação), `AccountConnector` (avisos), `ClientOverview`
  (histórico), `Demo/ClientRepository` (avisos ao aceitar sugestão), `Triage/{TriageTemplates,TriageCard,TriageFields,TriageAnswers}`
  e os enums `TriageStatus`, `TriageDecision`, `TriageFieldType`, `WhatsAppAccountStatus`.
- Traduções: 437 chaves novas em `lang/pt_BR.json` e `lang/es.json` (inclui os textos dos modelos de ficha e dois motivos fixos do
  `ConversationAssistant`).
- Testes: `tests/Feature/TranslatedConversationScreensTest.php` (6 telas vazias em `es`, modelos de ficha em `es` com o da atividade
  primeiro, detalhe e lista de cliente, conversa com ficha e atendimento humano, recusa com resposta em espanhol, WhatsApp conectado,
  ficha criada a partir de modelo e aviso de ligar/desligar). `TranslatedScreensTest` passou a usar `live_mode`.
  Suíte: 618 passando. Build ok.
- Visual: pendente (servidor local em 127.0.0.1:8123 fora do ar nesta sessão). Conferir em 390/1440 px, nos dois idiomas:
  Mensagens (lista, conversa e ficha aberta), Clientes (lista, detalhe e formulário), Ficha de triagem e Conectar WhatsApp.
- Pendências: motivos das sugestões/atendimento humano gerados pela IA e o prompt com rótulos de `TriageFieldType` ficam para a
  Etapa 7; aviso de orçamento enviado (`quotes/form`, mostrado em Mensagens) fica para a Etapa 4; datas relativas ("Ontem", dias da
  semana) do `Formatter` ficam para a Etapa 8; dados de demonstração continuam em português.

### Etapa 4 — Tradução: orçamentos, ordens de serviço e agenda (2026-12-16)

- Telas: `pages/quotes/{index,show,form}`, `pages/service-orders/{index,show,form}`, `pages/agenda/{index,show,form,hours}`,
  `pages/catalog/{index,import,product-form,service-form}`, `partials/agenda-without-date`.
- PHP: `Localization::assistantLocale()`, `Demo/QuoteRepository` (mensagem e lembrete ao cliente no idioma do assistente),
  `Demo/ServiceOrderRepository` (descrições do histórico, "Foto N"), `ServiceOrderWorkflow` (avisos), `Agenda/AppointmentBooker`
  (`describeAction` e avisos de desfazer), `Demo/AppointmentRepository::durationLabel`, `Demo/ServiceRepository::priceLabel`,
  `Live/LiveQuoteRecipients`, `Quotes/QuoteSender`, `Enums/PaymentMethod::options`.
- Traduções: ~640 chaves novas em `lang/pt_BR.json` e `lang/es.json` (inclui situações, filtros, durações, disponibilidades,
  categorias padrão e formas de pagamento).
- Testes: `tests/Feature/TranslatedServiceScreensTest.php` (11 telas vazias em `es`; dias da semana em espanhol; lista e
  detalhe de orçamento; mensagem do orçamento no idioma do assistente com tela em português e vice-versa; OS com histórico e
  pagamento; agenda e compromisso; catálogo com "Desde", duração e "Agotado"). Suíte: 636 passando. Build ok.
- Visual: pendente (servidor local fora do ar). Conferir em 390/1440 px, nos dois idiomas: Orçamentos (lista, detalhe com
  prévia da mensagem, formulário com desconto), Ordens de serviço (lista, detalhe com pagamento, formulário), Agenda (dia,
  semana, compromisso, formulário, Seus horários) e Produtos e Serviços (lista, formulários, Cadastrar por lista).
- Pendências: `INSTRUCTIONS`/prompt do `QuoteAnswerRecorder` e do `AppointmentBooker`, as notas que ele grava e a resposta
  ao cliente quando o horário está ocupado ficam para a Etapa 7; datas (`Formatter::longDate`, `weekday`, `dayAndTime`),
  moeda (`R$`, `DISCOUNT_TYPES`), máscaras `0,00` e "Pix" ficam para a Etapa 8; dados de demonstração continuam em português.

### Etapa 5 — Tradução: financeiro e relatórios (2026-12-16)

- Telas: `pages/finance/{index,expense-form}`, `pages/reports/index`; `pages/service-orders/show` (forma de pagamento padrão e
  validação por país).
- PHP: `MonthlyReport::comparison` (frases traduzidas), `Enums/PaymentMethod` (`label`, `availableIn`, `defaultIn`, `options` por
  país), `Enums/ExpenseCategory` (`label`, `options` traduzidas), `Localization::organizationCountry()`.
- Traduções: 67 chaves novas em `lang/pt_BR.json` e `lang/es.json` (inclui categorias de gasto e plurais com `trans_choice`).
- Testes: `tests/Feature/TranslatedFinanceScreensTest.php` (3 telas vazias em `es`; financeiro com entradas/gastos traduzidos;
  formulário de gasto com categorias traduzidas e valor gravado intacto; relatório traduzido; frases de comparação nos dois
  idiomas; Pix fora para México e mantido no Brasil). Suíte: 645 passando. Build ok.
- Visual: pendente (servidor local em 127.0.0.1:8123 fora do ar). Conferir em 390/1440 px, nos dois idiomas: Financeiro
  (Entradas, Gastos, Falta receber), Anotar/Corrigir gasto e Relatórios.
- Pendências: nomes de mês, `R$`, máscara `0,00` e o exemplo "50,00" nas mensagens ficam para a Etapa 8; dados de
  demonstração continuam em português.

### Etapa 6 — Tradução: entrevista e "Ensinar a IA" (2026-12-16)

- Telas: `pages/interview` (todas as fases: introdução, pergunta, conferência, resposta, correção/complemento, conflito, pausa,
  resumo, perfil salvo e modal) e `pages/knowledge` (visão geral, ensinar, conferir, teste e modal). `Onboarding.php` já estava
  traduzido desde a Etapa 2.
- PHP: `Demo/InterviewScript` (10 perguntas padrão + "Regras da casa", apresentação, seções e falas no idioma do assistente;
  termos em espanhol), `Demo/InterviewRepository` (rótulos e origens do resumo), `Ai/KnowledgeCoach` (mensagens e teste sem IA,
  palavras-chave em espanhol), `Ai/InterviewAssistant::rulesGuide` (guia sem IA).
- Traduções: 311 chaves novas em `lang/pt_BR.json` e `lang/es.json`.
- Testes: `tests/Feature/TranslatedInterviewScreensTest.php` (9 testes: introdução e "Ensine seu assistente" em `es` sem português;
  perguntas padrão em `es`; perguntas no idioma do assistente com a tela no outro idioma, nos dois sentidos; entrevista inteira em
  `es` até o perfil salvo; resposta "no sé" fica pendente; teste de conversa e ensinar um assunto em `es`). Suíte: 654 passando.
  Build ok.
- Visual: pendente (servidor local em 127.0.0.1:8123 fora do ar).
- Pendências: prompts da IA da entrevista/ensinar (`InterviewAssistant`, `KnowledgeCoach::WRITING_STYLE` e instruções) continuam
  pedindo português (Etapa 7); valores dos exemplos ("R$"/"$") ficam para a Etapa 8.


### Etapa 7 — IA no idioma da organização (2026-12-16)

- `app/Support/Ai/AiContext.php` (idioma, país e organização da IA; `for()` para filas), `GeminiProvider.php` (instrução de idioma em
  generateJson/describe/transcribe e registro de uso com tokens), prompts sem "brasileiro" em CatalogListReader, ConversationAssistant,
  InterviewAssistant, KnowledgeCoach e TriageScriptBuilder; `ConversationAssistant`/`MediaReader` usam `AiContext::for()`.
- Migration `2026_12_16_121656_create_usage_events_table`; `App\Enums\UsageEventType`, `App\Models\UsageEvent` (+ factory),
  `App\Support\UsageMeter` (ignora quando não há organização). `AiContext` registrado como scoped no `AppServiceProvider`.
- `TriageCard::declineMessage` no idioma do assistente.
- Testes: `tests/Feature/AiLanguageTest.php` (7: pt_BR, es, transcrição, uso por organização e isolamento, `for()`, falha sem uso,
  recusa em espanhol). Suíte: 661 passando. Build ok. Sem tela nova (visual não se aplica).

### Etapa 8a — Formatter por país e idioma (2026-12-16)
- Etapa 8 dividida em 8a (Formatter), 8b (varredura de valores/datas/máscaras), 8c (fuso da agenda), 8d (telefones).
- `app/Support/Formatter.php`: moeda local com `NumberFormatter` (cache por país), separadores por país em `moneyInput`/`parseMoney`,
  datas/meses/dias traduzidos pelo Carbon (`app()->getLocale()`), "Ontem" e "às" via `__()`.
- `config/serviceflow.php`: `local_currency` e `money_decimals` por país; tipo atualizado em `Localization`.
- Chaves novas nos JSON: `:date às :time`, `:day de :month`, `:month de :year`, `:weekday, :date às :time`.
- Testes: `tests/Unit/FormatterTest.php` (BR, MX, CO, ES, datas em espanhol, país da organização atual; agora com RefreshDatabase);
  `TranslatedFinanceScreensTest` ajustado (mês em espanhol, valor "35.00" no México). Suíte: 667 passando.

### Etapa 8b — Varredura de valores, rótulos de moeda e campos de valor (2026-12-16)
- `Formatter::currencySymbol()` e `Formatter::moneyMask()` novos; telas de produto, serviço, gasto, orçamento (item e desconto),
  OS (valor e pagamento) sem "R$" fixo, sem máscara/placeholder brasileiros.
- `QuoteRepository::DISCOUNT_TYPES` virou `discountTypes()`; `CatalogListReader::money()` ignora qualquer símbolo/palavra de moeda.
- Chaves com `:price` nos JSON (importar lista e exemplos da entrevista em `InterviewScript`); conversa demo com `Formatter::money()`.
- Testes: `tests/Feature/CurrencyFieldsTest.php` (6) e `FormatterTest` (+1). Suíte: 674 passando. Build ok. Visual pendente.

### Etapa 8c — Agenda e lembretes no fuso da organização (2026-12-16)
- `app/Support/Localization.php`: `organizationTimezone()`, `now()`, `inOrganizationTimezone()`.
- `app/Support/Concerns/StoresDatesInAppTimezone.php` (novo) em `Appointment` e `ServiceOrder`: grava no fuso do sistema.
- `LiveAppointmentRepository`: horários lidos no fuso da organização. `Demo\AppointmentRepository`: `now()` -> `Localization::now()`.
- `Formatter`: time/dateTime/dayAndTime/relative no fuso da organização (date não converte).
- Agenda (index/form): hoje, dia escolhido e data/hora digitadas no fuso da organização. `AppointmentBooker`: hoje, horários
  livres e data pedida pela IA no fuso da organização. "Hoje é" em `ConversationAssistant` e `KnowledgeCoach`.
- Teste: `tests/Feature/OrganizationTimezoneTest.php` (5 testes: fuso por país, exibição, formulário MX, "hoje" MX x BR, IA MX).
- Suíte: 679 testes passando; build ok; sem tela nova (visual pendente: agenda de organização MX/ES).

### Etapa 8d — Telefones: regra por país e teste instável (2026-12-16)
- Etapa 8 dividida de novo: 8d (classe Phone), 8e (cadastro/perfil/cliente), 8f (links wa.me/tel e campo CPF).
- Novo `app/Support/Phone.php` (isValid, waId, waIdCandidates, format, whatsAppLink, callLink, mask, example, dialCode, lengths).
- `config/serviceflow.php`: `phone_formats` nos 4 países, `phone_ninth_digit` (BR), `phone_legacy_prefix` (MX); docblocks em `Localization`.
- `app/Models/Contact.php`: waIdCandidates/formattedPhone delegam para Phone (país opcional, padrão: organização atual).
- Teste novo `tests/Unit/PhoneTest.php` (12 testes: validação, wa_id, formato e links por país).
- `tests/Feature/LiveHomeDashboardTest.php`: travelTo 14:00 no setUp (falhava logo após a meia-noite).
- Suíte: 691 passando. Build ok. Sem tela nesta subetapa.

### Etapa 8e — Telefones nas telas pelo país (2026-12-16)
- Novos: `app/Rules/PhoneNumber.php`, `resources/views/components/phone-input.blade.php`, `tests/Feature/PhoneFieldsByCountryTest.php` (8 testes).
- `app/Support/Phone.php`: `normalize`, `maskExpression`, `invalidMessage`.
- Telas: `pages/auth/register`, `pages/auth/complete-profile`, `pages/more/profile`, `pages/clients/form` usam `<x-phone-input>` e `PhoneNumber`.
- Traduções: chave antiga com exemplo fixo trocada por "Informe o WhatsApp com DDD, por exemplo :example." e "... com o código de área ...".
- Testes ajustados: AuthFlow, Clients, More (erro sem a regra `regex`), Localization e SocialSignIn (telefone do país escolhido).
- Suíte: 699 passando; build ok; visual pendente (servidor local fora do ar).

### Etapa 8f — Links wa.me/tel por país e documento da triagem por país (2026-12-16)
- Novo `app/Support/IdDocument.php` (label/isValid/normalize/mask por país); `id_document` em `config/serviceflow.php`.
- `TriageAnswers::normalize` recebe o país (CPF movido para `IdDocument`); `TriageRecorder` passa o país da organização; `TriageCard` mascara por país.
- `TriageFieldType::Cpf->label()`, `TriageTemplates` e prompt do `TriageScriptBuilder` usam o nome do documento; `ConversationAssistant` fala em "documento de identidade".
- Views `clients/show`, `agenda/show`, `service-orders/show`: links por `Phone::waId` + `whatsAppLink/callLink`.
- Texto de ajuda da triagem com `:document` (pt_BR/es).
- Testes: `TriageAnswersTest` (documento por país), `LiveClientsTest` (links MX/ES), `TriageScriptsTest` atualizado. Suíte 701 passando.

### Etapa 9 — Templates do WhatsApp em espanhol (concluída 2026-12-16)
- Nenhum template existia; criada a base de envio de templates aprovados pela Meta.
- `config/serviceflow.php`: `whatsapp_template_languages` e `whatsapp_templates` (`retomar_conversa` em pt_BR e es).
- `app/Support/WhatsApp/CloudApiClient.php`: `sendTemplate` (payload `type=template`, `language.code`, parâmetros do corpo).
- `app/Support/WhatsApp/MessageSender.php`: `sendTemplate` (idioma do assistente da organização, mensagem `type=template`, `UsageMeter` grava `whatsapp_template` só em sucesso).
- `app/Console/Commands/WhatsAppSendMessage.php`: `message` opcional, opções `--template=` e `--param=*`.
- Teste: `tests/Feature/WhatsAppTemplatesTest.php` (9 testes: idioma por país, idioma do assistente, uso por organização, falha, template desconhecido, catálogo completo, comando).
- Suíte: 710 testes passando; build ok. Sem tela nova (sem verificação visual).

### Etapa 10a — Cashier na organização, campos do plano, config/billing.php e teste grátis (2026-12-16)
- `composer require laravel/cashier` (^16.12); `config/cashier.php` publicado; `Cashier::useCustomerModel(Organization::class)`.
- Migrations: `2026_12_16_164518_create_customer_columns` (em `organizations`), `..._164519_create_subscriptions_table` (`organization_id`),
  `..._164520/21/22` (subscription_items), `..._164525_add_plan_fields_to_organizations_table` (`plan_status`, `billing_cycle_started_at` + backfill).
- `app/Models/Organization.php`: `Billable`, casts, `booted()` (teste de 14 dias na criação), `trialDaysLeft()`, `preferredCurrency()`, `stripeName/Email`.
- `app/Enums/PlanStatus.php`, `app/Support/Billing/Plan.php`, `config/billing.php`, `Formatter::subscriptionPrice`.
- `.env.example` e `.env`: `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `STRIPE_PRICE_BRL/USD/EUR`.
- Traduções: "Teste grátis", "Pausado" (pt_BR/es).
- Teste: `tests/Feature/BillingTest.php` (6 testes). Suíte: 716 passando; build ok. Sem tela nova.

### Etapa 10b — Aviso do 10º dia (2026-12-16)
- Migration `2026_12_16_165238_add_trial_warning_sent_at_to_organizations_table` (coluna `trial_warning_sent_at`).
- `Organization::isInTrialWarningPeriod()` e escopo `awaitingTrialWarning`; `Plan::trialWarningDaysLeft()`.
- `app/Notifications/TrialEndingNotification.php` (assunto, saudação, dias que faltam, preço na moeda, botão para o Início).
- `app/Console/Commands/SendTrialEndingWarnings.php` (`billing:send-trial-warnings`), agendado em `routes/console.php` às 09:00.
- Faixa `data-trial-warning` em `resources/views/pages/home.blade.php` (computed `trialWarning`, organização do usuário logado).
- Traduções novas em `lang/pt_BR.json` e `lang/es.json` (4 chaves, uma com plural).
- Testes: `tests/Feature/TrialWarningTest.php` (7). Suíte: 723 passando. Build ok. Visual pendente (precisa de conta no 10º dia).

### Etapa 11 — Contador de conversas e aviso de limite (2026-12-16)
- `app/Support/Billing/ConversationUsage.php`: contagem de contatos distintos com resposta automática do assistente
  (não falhada) desde o início do ciclo; ciclo mensal a partir de `billing_cycle_started_at`; `warning()` near/over.
- `resources/views/pages/home.blade.php`: computed `conversationLimitWarning` e faixa `data-conversation-limit` no Início.
- Traduções novas (4 chaves) em `lang/pt_BR.json` e `lang/es.json`.
- Sem migration. Teste: `tests/Feature/ConversationUsageTest.php` (6 testes: sem duplicar contato, zera no ciclo,
  aviso 80%/acima do limite, idioma es, assistente continua respondendo acima do limite, isolamento).
- Suíte: 729 passando. Build ok. Visual pendente.

### Etapa 12a — Botão Assinar e Checkout (2026-12-16)
- Serviço único `app/Support/Billing/SubscriptionCheckout.php` (canStart, start, sessionOptions: cartão, locale, metadata).
- `app/Http/Controllers/SubscriptionCheckoutController.php` + rota `POST /assinar` (`assinatura.iniciar`) em `routes/web.php`.
- `resources/views/pages/home.blade.php`: botão "Assinar agora" na faixa do teste (form POST) e aviso de volta do Stripe
  (`?assinatura=enviada|cancelada|indisponivel|ativa`, `data-checkout-notice`).
- Traduções novas em `lang/pt_BR.json` e `lang/es.json` (5 chaves).
- Testes: `tests/Feature/SubscriptionCheckoutTest.php` (9 testes; Stripe sempre simulado por mock). Suíte: 738 passando.
- Sem migrations. Visual pendente.

### Etapa 12b — Webhooks do Stripe (2026-12-16)
- `app/Http/Controllers/StripeWebhookController.php` (estende o WebhookController do Cashier; trata `invoice.payment_succeeded`/`failed`, grava falhas).
- `app/Http/Middleware/VerifyStripeSignature.php` (sempre confere Stripe-Signature; sem segredo → 403; grava falha).
- `app/Support/Billing/StripeInvoiceRecorder.php` (histórico, plano ativo, ciclo só para frente); `app/Enums/ChargeStatus.php`.
- Models `SubscriptionCharge` (+ factory) e `WebhookFailure`; `Organization::subscriptionCharges()`.
- Migrations `2026_12_16_173027_create_subscription_charges_table`, `2026_12_16_173028_create_webhook_failures_table`.
- `Cashier::ignoreRoutes()` no AppServiceProvider; rotas `cashier.webhook`/`cashier.payment` em routes/web.php; CSRF `stripe/webhook`;
  `invoice.payment_failed` em `config/cashier.php` (events).
- Testes: `tests/Feature/StripeWebhookTest.php` (8: aprovado, renovação/idempotência, recusado, moeda+desconto, assinatura inválida,
  sem segredo, cliente desconhecido, assinatura criada isolada). Suíte: 746 passando em 9 rodadas (normal e aleatória).

### Etapa 13a — Pausa e reativação (2026-12-16)
- Migration `2026_12_16_175313_add_plan_pause_fields_to_organizations_table` (`plan_pause_reason`, `plan_paused_at`).
- `app/Enums/PlanPauseReason.php`; `Organization`: `hasEndedTrial`, `isAssistantPaused`, `planPauseReason`, `pausePlan`, `scopeWithEndedTrial`.
- `StripeInvoiceRecorder::failed` pausa (fora do teste); `paid` limpa motivo e data. `StripeWebhookController::handleCustomerSubscriptionDeleted` pausa.
- `ConversationAssistant::analyzeForOrganization` sai cedo se pausado. Comando `PauseEndedTrials` (`billing:pause-ended-trials`, hourly em `routes/console.php`).
- `OrganizationFactory`: estados `active()` e `paused()`.
- Testes: `tests/Feature/PlanPauseTest.php` (7 testes: fim do teste sem apagar dados, assistente parado, para na hora do fim do teste,
  mensagens guardadas, falha pausa só a organização dela, assinatura encerrada pausa, reativação pelo webhook). Suíte: 753 passando.


### Etapa 13b — Faixa no topo com o motivo e o botão "Pagar e reativar" (concluída em 2026-12-16)
- `resources/views/partials/plan-paused-banner.blade.php` incluída em `resources/views/layouts/app.blade.php` (acima do `<main>`;
  em Mensagens o wrapper virou `lg:flex lg:h-dvh lg:flex-col` e o main `lg:min-h-0 lg:flex-1`).
- `SubscriptionCheckoutController` + `SubscriptionCheckout::hasUnpaidSubscription()/unpaidInvoiceUrl()`: com cobrança em aberto
  vai à fatura (`hosted_invoice_url`), nunca cria segunda assinatura; sem fatura aberta volta com "indisponivel".
- Traduções pt_BR/es dos três motivos, do texto do preço e de "Pagar e reativar".
- Testes: `tests/Feature/PlanPausedBannerTest.php` (10: três motivos, teste acabado na hora, outras telas, espanhol/euro,
  ativo/teste sem faixa, isolamento, fatura em aberto, sem fatura, Checkout após o teste); ajustados
  `SubscriptionCheckoutTest` (mock de `hasUnpaidSubscription`) e `NavigationTest` (classes do layout de tela cheia).
- Suíte: 763 passando. Build ok. Visual pendente.

### Etapa 14 — Tela "Meu plano" e portal do cliente (concluída em 2026-12-16)
- Tela `resources/views/pages/more/plan.blade.php` (rota `meu-plano`): situação, valor/próxima cobrança, barra de conversas, botão principal.
- `app/Support/Billing/BillingPortal.php` (canOpen, changeCardUrl, cancelUrl com `flow_data`); `SubscriptionCheckout::stripeLocale` público.
- `app/Http/Controllers/BillingPortalController.php` (changeCard, cancel) e rotas em `routes/web.php`.
- Link em "Mais" (`planSummary`) e na sidebar (`App\Support\Navigation`, item `plano`); faixa de pausa escondida em `meu-plano` (`layouts/app.blade.php`).
- 23 chaves novas em `lang/pt_BR.json` e `lang/es.json`.
- Testes: `tests/Feature/PlanPageTest.php` (16). Suíte: 779 passando. Build ok. Visual pendente.

### Etapa 15 — Base do admin (concluída 2026-12-16)
- Migrations: `add_is_admin_to_users_table` (users.is_admin), `create_audit_logs_table` (user_id, action, target morph, data json, ip_address, created_at).
- `config/admin.php` (path de ADMIN_PATH, emails de ADMIN_EMAILS, login_max_attempts=5); `.env.example` e phpunit.xml atualizados.
- `User::isAdmin()` (flag ou e-mail na lista) e `UserFactory::admin()`; model `AuditLog` + factory; `App\Support\Admin\Audit::record()`.
- `EnsureUserIsAdmin` (404, pt_BR, X-Robots-Tag; parâmetro `guest` na entrada); rotas `admin.entrar`, `admin.entrar.enviar`, `admin.inicio`, `admin.sair` em routes/web.php só se ADMIN_PATH preenchido.
- `Admin\AdminLoginController` (RateLimiter por e-mail+IP, só admin com senha entra, tudo auditado) e `Admin\DashboardController` (áreas "em breve" + últimas 10 ações).
- Views: `layouts/admin.blade.php` (meta robots noindex, só português), `admin/login.blade.php`, `admin/dashboard.blade.php`.
- Testes: `tests/Feature/AdminAreaTest.php` (13). Suíte 792 passando; build ok; visual pendente (servidor/túnel fora do ar).

### Etapa 16 — Admin: clientes (concluída 2026-12-16)
- Rotas `admin.clientes.index/show/estender-teste/pausar/reativar`; `Admin\OrganizationController` (busca por nome/e-mail da org ou do usuário, filtros país e situação, 25 por página, uso do ciclo via `ConversationUsage`).
- `App\Support\Admin\OrganizationPlanActions` (canExtendTrial/canPause/canReactivate, ações auditadas `organization.trial_extended|paused|reactivated`); `PlanPauseReason::Admin` + `adminLabel()`.
- Views `admin/organizations/index.blade.php` e `show.blade.php`; card "Clientes" do início do admin agora é link (`x-card :href`).
- Faixa `partials/plan-paused-banner` e `pages/more/plan` tratam o motivo `admin` (sem botão de pagar); 4 chaves novas em pt_BR/es.
- `StripeInvoiceRecorder::paid` não desfaz pausa do admin.
- Testes: `tests/Feature/AdminOrganizationsTest.php` (13) + 1 em `StripeWebhookTest`. Suíte 805 passando; build ok; visual pendente.

### Etapa 17a — Admin: pagamentos (2026-12-16)
- `app/Http/Controllers/Admin/PaymentController.php` (invocável): totais pagos do mês por moeda, falhas do mês, cobranças paginadas (25), troca de mês por `?mes=`.
- `app/Support/Admin/StripeDashboard.php`: link da fatura no painel do Stripe (teste/produção pela chave).
- `resources/views/admin/payments/index.blade.php`; card "Pagamentos e custos" do início do admin agora abre a tela; rota em `routes/web.php`.
- Sem migration (usa `subscription_charges` da 12b).
- Testes: `tests/Feature/AdminPaymentsTest.php` (8: 404, link no início, totais por moeda, mês anterior, falhas + link, link de produção, mês vazio/futuro, mês inválido). Suíte: 813 passando. Build ok. Visual pendente.

### Etapa 17b — Custos (2026-12-16)
- `app/Support/Admin/MonthlyCosts.php`: agrega `usage_events` do mês por organização/tipo e cobranças pagas por moeda; custo = unidades × `billing.costs`; recebido convertido por `costs.exchange_rates`; margem; totais.
- `app/Http/Controllers/Admin/CostController.php` (invocável, `?mes=AAAA-MM` igual a Pagamentos); rota `admin.custos.index` em `routes/web.php`.
- `resources/views/admin/costs/index.blade.php` (resumo custo/recebido/margem, custo unitário, lista por cliente); link "Ver custos e margem" em `admin/payments/index.blade.php`.
- `config/billing.php` (`costs`) e `.env.example` (`COST_AI_CALL`, `COST_WHATSAPP_TEMPLATE`, `COST_RATE_USD`, `COST_RATE_EUR`). Sem migration.
- Testes: `tests/Feature/AdminCostsTest.php` (8: 404, link, custo pela config, isolamento, margem com conversão, mês anterior/futuro, uso sem organização, mês inválido). Suíte: 821 passando. Build ok. Visual pendente.

### Etapa 18a — Cupons no admin (2026-12-16)
- Migration `2026_12_16_211410_create_coupons_table` (code único, ids do Stripe, tipo, percent_off, amounts_off json, duração, meses, limite, validade, ativo, usos, observação).
- `App\Models\Coupon` (+ factory com `fixed()`/`inactive()`), enums `CouponDiscountType` e `CouponDuration`.
- `App\Support\Admin\CouponGateway` (create Coupon + Promotion Code, setActive; payloads públicos).
- `App\Http\Controllers\Admin\CouponController` (index com busca, create com `?parecido=`, store, desativar, reativar); rotas `admin.cupons.*` em `routes/web.php`; card "Cupons" ativo no início do admin.
- Views `resources/views/admin/coupons/index.blade.php` e `create.blade.php` (só português, sem JS).
- Teste `tests/Feature/AdminCouponsTest.php` (13 testes, Stripe simulado por ApiRequestor::setHttpClient). Suíte: 834 passando.

### Etapa 18b — Cupom do cliente (2026-12-16)
- Novo: `app/Support/Billing/CouponCode.php`, `app/Http/Middleware/RememberCouponCode.php` (web, em `bootstrap/app.php`).
- `SubscriptionCheckout::start/sessionOptions` aceitam `?Coupon`: `discounts: [{promotion_code}]` ou `allow_promotion_codes: true`.
- `SubscriptionCheckoutController` passa `CouponCode::current()`.
- `resources/views/pages/more/plan.blade.php`: campo "Tem um cupom?", ações `applyCoupon`/`removeCoupon`, cupom aplicado com "Tirar", aviso do cupom do link que não vale.
- `resources/views/admin/coupons/index.blade.php`: link para copiar.
- Traduções em `lang/pt_BR.json` e `lang/es.json` (13 chaves; "Tirar" já existia).
- Teste: `tests/Feature/CouponRedemptionTest.php` (15 casos). Suíte: 849 passando. Build ok. Visual pendente.

### Etapa 18c — Desconto em vigor, usos pelo webhook, cupom em Pagamentos (2026-12-16)
- Migration `2026_12_16_213057_add_coupon_id_to_subscription_charges_table` (FK nula, nullOnDelete); `SubscriptionCharge::coupon()`.
- Novo `app/Support/Billing/InvoiceCoupon.php` (fatura com `expand[]=discounts` → cupom local) usado por `StripeInvoiceRecorder` (grava `coupon_id`, conta 1 uso por organização).
- Novo `app/Support/Billing/CouponDiscount.php` (`inEffectFor`, `discountedAmount`, `label`, `formattedDiscountedPrice`); `CouponCode::describe` usa `label`.
- `resources/views/pages/more/plan.blade.php`: computed `discount`, bloco `data-plan-discount` e "Com o cupom: valor" no cupom aplicado.
- Admin Pagamentos: eager load `coupon:id,code` e selo "Cupom CODIGO" (`data-admin-charge-coupon`).
- Traduções novas (pt_BR/es): "Com o cupom: :price", "Desconto :code: −:discount", "Todo mês", "Por mais :count mês|...", "Próxima cobrança: :price".
- Teste `tests/Feature/CouponUsageTest.php` (13 testes, Stripe simulado por `ApiRequestor::setHttpClient`). Suíte: 862 passando. Build ok. Visual pendente.

### Etapa 19 — Admin: logs (2026-12-16)
- Rotas `admin.logs.erros|auditoria|webhooks` em `routes/web.php`; `app/Http/Controllers/Admin/LogController.php`.
- `app/Support/Admin/LaravelLogReader.php`: lê o fim do arquivo (fseek, 1 MB), separa entradas pelo cabeçalho do Monolog, filtro nível/dia, mais recentes primeiro, detalhes (stack) limitados a 6000 caracteres.
- Views `resources/views/admin/logs/{_tabs,_pagination,errors,audit,webhooks}.blade.php`; card "Logs" do início do admin agora tem link.
- Auditoria: filtro por pessoa (nome/e-mail), ação (lista das ações existentes) e período; detalhes JSON em `<details>`.
- Webhooks: `WebhookFailure::WHATSAPP`; gravação em `VerifyWhatsAppSignature` e `ProcessWhatsAppWebhook::failed()`; filtro origem + período.
- Testes: `tests/Feature/AdminLogsTest.php` (11). Suíte 873 passando. Build ok. Visual pendente.

### Etapa 20a — Páginas de Privacidade e Termos (2026-12-16)
- `app/Http/Controllers/LegalPageController.php` (privacy/terms, `?idioma=`), rotas públicas `privacidade` e `termos` em `routes/web.php`.
- Views: `resources/views/legal/page.blade.php` (cabeçalho com troca de idioma, data, versão) e textos `legal/{privacy,terms}/{pt_BR,es}.blade.php`
  (LGPD; em espanhol, seções RGPD/LFPDPPP/Lei 1581 com base legal, transferência internacional, representante UE e autoridades).
- `resources/views/partials/legal-links.blade.php` no rodapé de `layouts/guest.blade.php`.
- `config/serviceflow.php`: `legal.version` e `legal.updated_at`. 5 chaves novas nos JSON.
- Teste: `tests/Feature/LegalPagesTest.php` (8 testes). Suíte: 881 passando. Build ok. Visual 1440 (es) e 390 (pt) ok.

### Etapa 20b — Links no cadastro e no "Complete seu cadastro", aceitação gravada (2026-12-16)
- Migration `2026_12_16_215520_add_terms_acceptance_to_users_table` (`terms_accepted_at` timestamp, `terms_version` string 40, nulos).
- `app/Models/User.php`: fillable + cast datetime, `User::termsAcceptance()` (agora + `config('serviceflow.legal.version')`).
- `resources/views/pages/auth/register.blade.php` (grava ao criar o usuário) e `complete-profile.blade.php` (grava no `save`).
- `resources/views/partials/terms-consent.blade.php`: frase traduzida com `:terms`/`:privacy` virando links (target _blank).
- Traduções: chaves "Ao criar a conta, você concorda com os :terms e a :privacy." e "Ao concluir, ..." em pt_BR/es (substituíram as antigas sem link).
- Testes: 5 novos em `tests/Feature/LegalPagesTest.php` (links no cadastro pt/es, aceitação no cadastro, links e aceitação no complete seu cadastro). Suíte: 886 passando.

### Etapa 21a — Baixar meus dados (2026-12-16)
- Etapa 21 dividida em 21a (exportação), 21b (apagar conta), 21c (admin vê os pedidos).
- `app/Support/Privacy/OrganizationDataExport.php` (monta o JSON, remove segredos), `app/Http/Controllers/DataExportController.php` (invokable, audita `privacy.data_exported`).
- Rota `POST /meus-dados/baixar` em `routes/web.php`; seção "Seus dados" em `resources/views/pages/more/settings.blade.php` (computed `hasOwnOrganization`).
- Ícone novo `arrow-down-tray` em `app/Support/Icons.php`; traduções em `lang/pt_BR.json` e `lang/es.json`.
- Testes: `tests/Feature/DataExportTest.php` (5: botão, espanhol, isolamento sem segredos, auditoria, visitante). Suíte: 891 passando. Build ok. Visual pendente.

### Etapa 21b — Apagar minha conta (2026-12-16)
- Novo: `app/Support/Privacy/OrganizationDeletion.php` (cancela planos no Stripe com `cancelNow`, apaga sessões, subscriptions/itens, organização em cascata e arquivos de mídia/fotos; auditoria `privacy.account_deleted`).
- `resources/views/pages/more/settings.blade.php`: cartão "Apagar minha conta" (`data-privacy-action="delete"`), modal `apagar-conta`, método `deleteAccount` (erro do Stripe → aviso `deletion_failed`; sucesso → logout e `/entrar` com `status`).
- Traduções novas em `lang/pt_BR.json` e `lang/es.json` (8 chaves).
- Testes: `tests/Feature/AccountDeletionTest.php` (6): botão e modal, espanhol, apaga só a própria organização (dados e arquivos) e desloga, Stripe falso via `ApiRequestor::setHttpClient` recebe só `DELETE /v1/subscriptions/sub_ativa`, falha do Stripe não apaga nada, demonstração não apaga.
- Suíte: 897 passando; build ok; visual pendente.

### Etapa 21c — Admin: lista dos pedidos de dados e de exclusão (2026-12-16)
- `app/Http/Controllers/Admin/LogController.php`: método `dataRequests` e constante `DATA_REQUEST_ACTIONS` (baixar/apagar => ações da auditoria).
- Rota `GET {admin}/logs/pedidos-de-dados` (`admin.logs.pedidos`) em `routes/web.php`; aba "Pedidos de dados" em `resources/views/admin/logs/_tabs.blade.php`; texto do card Logs no início do admin.
- Tela `resources/views/admin/logs/data-requests.blade.php`: selo do tipo, negócio (link à ficha se ainda existe; senão nome guardado), e-mail de quem pediu, IP, resumo da exclusão (usuários apagados, planos cancelados), paginação de 30.
- `app/Support/Privacy/OrganizationDeletion.php`: auditoria `privacy.account_deleted` ganha `organization_name` e `requested_by`.
- Testes: `AdminLogsTest` (404 para não-admin, lista com filtros tipo/período, estado vazio) e `AccountDeletionTest` (novos campos). Suíte: 899 passando. Sem migration.
- Visual pendente (sessão sem navegador).

### Etapa 22 — Landing page: estrutura, textos e SEO (2026-12-16)
- Novos: `app/Http/Controllers/LandingPageController.php`, `SitemapController.php`, `resources/views/landing.blade.php`, `resources/views/sitemap.blade.php`, `tests/Feature/LandingPageTest.php` (8 testes).
- Alterados: `routes/web.php` (rotas `landing`, `landing.es`, `sitemap`, `robots`; `/` deixou de redirecionar para boas-vindas), `SetLocale` (idioma da sessão), `Plan::formattedPriceForCountry`, `partials/head` (`$description`), `partials/legal-links` (`$legalLocale`), `lang/pt_BR.json` e `lang/es.json` (+33 chaves).
- `public/robots.txt` removido (agora rota). Testes ajustados: NavigationTest, AuthFlowTest (raiz), CouponRedemptionTest (`/?cupom=` agora 200), AdminAreaTest (robots pela rota).
- Seções: frase + CTA, conversa de exemplo estática, 3 benefícios, 3 passos, preço (seletor de país no /es), CTA final; rodapé com idioma e links legais no idioma.
- Visual conferido em 390 e 1440 px (iframes srcdoc, pois o Chrome estava logado), pt e es, seletor de país trocando o preço.

### Etapa 23 — Landing page: animações e polimento no celular (2026-12-16)
- `resources/js/landing.js` (novo, importado em `resources/js/app.js`): Alpine `landingReveal` (surge ao rolar), `landingChat(total)` (mensagens uma a uma, "digitando" antes do assistente, repete enquanto visível), `landingSteps(total)` (passos acendem em sequência).
- `resources/css/app.css`: `.reveal-pending`, `.chat-bubble-in`, `.typing-dot`, `.hero-in(-late)` e bloco `prefers-reduced-motion`.
- `resources/views/landing.blade.php`: mensagens da conversa num array `$chat` (mesmas chaves de tradução da 22), x-cloak nas mensagens, altura mínima da conversa, passos com `:class`, reveal em benefícios (com atraso escalonado), cartão do preço e botão final.
- Teste novo em `tests/Feature/LandingPageTest.php`: componentes presentes e textos da animação no idioma da página (pt_BR e es).
- Visual: 390 px (pt) e 1440 px (es) em iframes via localhost:8000 (127.0.0.1 estava logado); sem rolagem horizontal; conversa, passos e reveal funcionando.

### Etapa 24 — Revisão final (2026-12-16)
- Suíte completa: 908 testes passando; `npm run build` ok; teste de chaves (`LocalizationTest`) ok.
- Script avulso conferiu que toda chave usada em `__()`/`#[Title]`/`title=` das views e de `app/` existe em `lang/es.json`: faltava só `www.seunegocio.com.br`.
- Texto fixo corrigido: `pages/agenda/form.blade.php` (atributos endereço/observações, "Horário livre na sua agenda."), `pages/agenda/index.blade.php` ("até :time"), `pages/catalog/index.blade.php` (cabeçalho Serviço/Produto), `pages/catalog/service-form.blade.php` (alt da foto e aviso de "sob avaliação").
- 5 chaves novas em `lang/pt_BR.json` e `lang/es.json`.
- Visual: landing (pt) e Termos (es) conferidos no Chrome; telas logadas ficaram na lista de conferência das Pendências.
- Pendências para o lançamento consolidadas por grupo em `PROGRESSO.md`.
