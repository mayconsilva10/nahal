# ServiceFlow — Progresso: Comercial

> Fonte de verdade para retomar o trabalho em qualquer sessão. Plano em `.claude/serviceflow/comercial/PLANO.md`.
> Atualize ao concluir cada etapa e sempre que encerrar uma sessão no meio de uma etapa.

## Status das etapas

| Etapa | Nome | Status | Concluída em |
|---|---|---|---|
| 1 | Base de idiomas e país da organização | concluída | 2026-12-16 |
| 2 | Tradução: autenticação, cadastro, menu e telas gerais | concluída | 2026-12-16 |
| 3 | Tradução: conversas, contatos e triagem | concluída | 2026-12-16 |
| 4 | Tradução: orçamentos, ordens de serviço e agenda | concluída | 2026-12-16 |
| 5 | Tradução: financeiro e relatórios | concluída | 2026-12-16 |
| 6 | Tradução: entrevista e "Ensinar a IA" | concluída | 2026-12-16 |
| 7 | IA no idioma da organização | concluída | 2026-12-16 |
| 8 | Moeda, datas e telefones por país | concluída | 2026-12-16 |
| 8a | Formatter por país e idioma (moeda, números, datas) | concluída | 2026-12-16 |
| 8b | Varredura: valores e datas fora do Formatter, rótulos de moeda e campos de valor | concluída | 2026-12-16 |
| 8c | Agenda e lembretes no fuso da organização | concluída | 2026-12-16 |
| 8d | Telefones: regra por país (classe Phone, validação, formato, wa_id) e teste instável de horário | concluída | 2026-12-16 |
| 8e | Telefones: cadastro, complete seu cadastro, perfil e formulário de cliente no formato do país | concluída | 2026-12-16 |
| 8f | Telefones: links wa.me/tel por país e campo CPF da triagem por país | concluída | 2026-12-16 |
| 9 | Templates do WhatsApp em espanhol | concluída | 2026-12-16 |
| 10 | Base de cobrança e teste grátis | concluída | 2026-12-16 |
| 10a | Cashier na organização, campos do plano, config/billing.php e teste grátis no cadastro | concluída | 2026-12-16 |
| 10b | Aviso do 10º dia: faixa no painel, e-mail no idioma e comando diário | concluída | 2026-12-16 |
| 11 | Contador de conversas e aviso de limite | concluída | 2026-12-16 |
| 12 | Assinatura pelo Stripe Checkout e webhooks | concluída | 2026-12-16 |
| 12a | Botão Assinar: Checkout num serviço só, rota, botão na faixa do teste e retorno | concluída | 2026-12-16 |
| 12b | Webhooks: assinatura verificada, histórico de cobranças, falhas gravadas, plano ativo e ciclo | concluída | 2026-12-16 |
| 13 | Pausa do assistente e reativação | concluída | 2026-12-16 |
| 13a | Pausa: fim do teste, falha de pagamento, assistente parado e reativação pelo webhook | concluída | 2026-12-16 |
| 13b | Faixa no topo com o motivo e o botão "Pagar e reativar" | concluída | 2026-12-16 |
| 14 | Tela "Meu plano" e portal do cliente | concluída | 2026-12-16 |
| 15 | Base do admin | concluída | 2026-12-16 |
| 16 | Admin: clientes | concluída | 2026-12-16 |
| 17 | Admin: pagamentos e custos | concluída | 2026-12-16 |
| 17a | Pagamentos: cobranças do mês, totais por moeda, falhas e link para o Stripe | concluída | 2026-12-16 |
| 17b | Custos: IA e templates por organização no mês, custo estimado em config e margem | concluída | 2026-12-16 |
| 18 | Admin: cupons de desconto | concluída | 2026-12-16 |
| 18a | Cupons no admin: tabela, criar no Stripe (Coupon + Promotion Code), lista com busca, desativar/reativar, criar parecido, auditoria | concluída | 2026-12-16 |
| 18b | Cupom do cliente: link `?cupom=` na sessão, campo "Tem um cupom?" em Meu plano, cupom no Checkout ou `allow_promotion_codes` | concluída | 2026-12-16 |
| 18c | Desconto em vigor em Meu plano, usos contados pelo webhook, cupom em Pagamentos do admin | concluída | 2026-12-16 |
| 19 | Admin: logs | concluída | 2026-12-16 |
| 20 | Política de Privacidade e Termos de Uso | concluída | 2026-12-16 |
| 20a | Páginas públicas de Privacidade e Termos (pt_BR/es), troca de idioma, links no rodapé, cookies | concluída | 2026-12-16 |
| 20b | Links no cadastro e no "Complete seu cadastro", aceitação gravada (data e versão dos termos) | concluída | 2026-12-16 |
| 21 | Direitos do titular (GDPR e LGPD) | concluída | 2026-12-16 |
| 21a | Baixar meus dados: arquivo JSON da organização em Configurações, auditoria | concluída | 2026-12-16 |
| 21b | Apagar minha conta: confirmação simples, cancelar assinatura no Stripe, apagar dados da organização, auditoria | concluída | 2026-12-16 |
| 21c | Admin: lista dos pedidos de dados e de exclusão | concluída | 2026-12-16 |
| 22 | Landing page: estrutura, textos e SEO | concluída | 2026-12-16 |
| 23 | Landing page: animações e polimento no celular | concluída | 2026-12-16 |
| 24 | Revisão final | concluída | 2026-12-16 |

Status possíveis: `pendente`, `em andamento`, `concluída`, `bloqueada`.

## Próxima etapa

Plano Comercial concluído. Próximo passo (com o usuário): teste do Stripe e subida ao servidor de teste (ver fim das Pendências).

## Em andamento (preencher se a sessão for interrompida no meio de uma etapa)

- Etapa:
- Já feito:
- Falta fazer:
- Último estado das validações:

## Decisões
- (2026-12-16, orquestrador) Teste instável identificado: LiveQuotesTest > client is found by name or phone among many contacts. Os 30 contatos de fundo tinham profile_name aleatório (firstName), que às vezes saía "Bruna". Agora usam nome, perfil e wa_id fixos via sequence.

- 2026-12-16: **O usuário autorizou os agentes a tomar todas as decisões** sem perguntar. Cada decisão é registrada
  aqui com data e motivo (ver regra 0 do `PLANO.md`).
- 2026-12-16: Países no lançamento: Brasil, México, Colômbia e Espanha. Idiomas: `pt_BR` e `es` (espanhol neutro, "tú",
  um único `es` para Espanha e América Latina).
- 2026-12-16: Preços: Brasil R$ 69; México e Colômbia US$ 14; Espanha € 14.
- 2026-12-16: Preço de fundador **removido** a pedido do usuário. No lugar, cupons de desconto gerenciados no admin (Etapa 18).
- 2026-12-16: Espanha entra já no lançamento, com adequação à GDPR neste plano (Etapas 20 e 21). IVA fica com o contador.
- 2026-12-16: O projeto usa Livewire 4 + Volt (o prompt inicial dizia Livewire 3).
- 2026-12-16: Ainda não existe plano maior; quem passa de 300 conversas recebe aviso e o admin vê o excesso.
- 2026-12-16 (Etapa 1): Ativada `extension=intl` em `C:\tools\php\php82\php.ini` (a DLL já existia; confirmado com `php -m`).
- 2026-12-16 (Etapa 1): Idiomas e países ficam em `config/serviceflow.php` (`locales`, `countries`, `default_*`) e são lidos
  pela classe `App\Support\Localization`. Nome do país em português na config, traduzido com `__()`; nome do idioma
  sempre na própria língua ("Português", "Español").
- 2026-12-16 (Etapa 1): Bandeiras como SVG simplificado (`x-flag`), não emoji: o Windows não desenha bandeiras emoji.
- 2026-12-16 (Etapa 1): País no cadastro fica no passo 4 ("Onde você atende?"). Já vem marcado só quando o idioma do
  navegador é falado em um único país (português → Brasil); em espanhol a pessoa escolhe. O "Complete seu cadastro"
  (login social) também pede o país. A conta social nasce com o idioma do navegador e país sugerido pelo idioma, e o país
  definitivo é gravado ao completar o cadastro.
- 2026-12-16 (Etapa 1): Troca de idioma fica em Mais > Configurações (seção "Idioma", dois botões grandes), não no
  "Perfil do negócio" (que é da organização, enquanto o idioma é do usuário).
- 2026-12-16 (Etapa 1): O middleware `SetLocale` (anexado ao grupo `web`) só define o idioma. O fuso da organização
  NÃO muda `app.timezone` (deslocaria as datas gravadas); ele será aplicado na exibição de datas na Etapa 8.
- 2026-12-16 (Etapa 1): `fallback_locale` = `pt_BR` (config e `.env`/`.env.example`); `.env` local tinha `APP_LOCALE=en`,
  trocado para `pt_BR`.
- 2026-12-16 (Etapa 2): Chaves de tradução = o próprio texto em português (`__('Texto')`), em `lang/pt_BR.json` (chave =
  valor) e `lang/es.json`. Plurais com `trans_choice('singular|plural')`. Títulos de página (`#[Title]`, `title=` do layout)
  continuam em português no código e são traduzidos no `partials/head` com `__($title)`: cada etapa deve pôr os títulos
  das suas telas nos JSON.
- 2026-12-16 (Etapa 2): Atividades do cadastro (`BusinessRepository::ACTIVITIES`) aparecem e são gravadas no idioma de
  quem cadastra (o valor da opção é o texto traduzido); assim o negócio fica descrito na língua do cliente.
- 2026-12-16 (Etapa 2): `x-badge` deduz a cor também pelo status traduzido (lista em português + `__()` de cada item);
  os status já estão no JSON para as próximas etapas.
- 2026-12-16 (Etapa 2): `User` implementa `HasLocalePreference`: e-mails/notificações saem no `users.locale`.
- 2026-12-16 (Etapa 2): "o Google"/"a Apple" (`SocialProviders::labelWithArticle`) traduzidos como "Google"/"Apple" em
  espanhol. Rótulos "CNPJ"/"CEP" viraram "número fiscal"/"código postal" em espanhol; máscaras e regras continuam
  brasileiras até a Etapa 8.
- 2026-12-16 (Etapa 2): Teste-guarda `TranslatedScreensTest::test_every_translation_key_used_in_the_code_exists_in_all_languages`
  varre `resources/views` e `app` atrás de `__('...')`/`trans_choice('...')` literais sem tradução. Por isso as 2 chaves já
  existentes em catálogo e clientes (`:count em estoque`, `:count cliente`) entraram nos JSON agora.
- 2026-12-16 (Etapa 3): Rótulos de enums (`TriageStatus`, `TriageDecision`, `TriageFieldType`, `WhatsAppAccountStatus`)
  traduzidos dentro do próprio `label()` com `__()`; o valor guardado não muda. Situações do cliente (`ClientRepository::STATUSES`)
  continuam guardadas em português e são traduzidas na exibição (`__($status)`); o `value` das opções segue em português.
- 2026-12-16 (Etapa 3): `x-filter-menu` traduz os rótulos das opções com `__()` (vale para os filtros das próximas etapas).
- 2026-12-16 (Etapa 3): Modelos prontos da ficha de triagem (`TriageTemplates`) são traduzidos ao serem mostrados/usados, então a
  ficha nasce no idioma de quem cria; palavras-chave em espanhol adicionadas para sugerir o modelo pela atividade. `TriageFields::nameKey`
  reconhece "nombre" e `TriageAnswers` aceita sí/no; respostas canônicas ("Sim", "Não", "Foto recebida") são traduzidas na exibição.
- 2026-12-16 (Etapa 3): Resposta educada de "Não vou atender" (`TriageCard::declineMessage`) sai no idioma da tela do prestador (ele revisa
  antes de enviar). A Etapa 7 pode trocar para o idioma do assistente.
- 2026-12-16 (Etapa 3): Aviso vermelho/verde da conversa decidido por `noticeIsError()` (prefixo traduzido de "Não foi possível"), não
  mais pelo texto fixo em português.
- 2026-12-16 (Etapa 3): `assertNoPortuguese` foi para `tests/TestCase.php` (reuso nas Etapas 4–6) e ignora atributos `value`,
  `wire:snapshot` e `wire:effects` (dados guardados, não texto da tela). Testes de telas logadas em espanhol usam
  `services.whatsapp.live_mode = true` para não cair na demonstração (dados de demo em português geravam falso positivo).
- 2026-12-16 (Etapa 3): SDK do Facebook na conexão do WhatsApp carrega `es_LA` quando a tela está em espanhol.
- 2026-12-16 (Etapa 4): Texto que vai para o cliente final (mensagem do orçamento, lembrete e condições padrão do novo
  orçamento) sai no idioma do assistente: `Localization::assistantLocale()` (organização atual, senão a do usuário logado,
  senão o idioma da tela) passado como 3º argumento de `__()`. A tela continua no idioma do usuário.
- 2026-12-16 (Etapa 4): Situações (orçamento, OS, compromisso, pagamento), disponibilidade, categoria e duração do catálogo e
  títulos do histórico continuam gravados em português e são traduzidos na exibição (`__($valor)`). Descrições novas do
  histórico da OS (ex.: "Orçamento #3 aprovado.") são gravadas já traduzidas no idioma de quem fez a ação (como as atividades).
- 2026-12-16 (Etapa 4): Rótulos de moeda ficam como `(:currency)` com `R$` fixo e o separador/máscaras continuam brasileiros
  até a Etapa 8. "Pix" mantido como "Pix" em espanhol (forma de pagamento por país fica para a Etapa 8).
- 2026-12-16 (Etapa 4): Nomes dos dias em "Seus horários" vêm do Carbon no idioma da tela (não do JSON): pôr
  "Segunda-feira"... no `es.json` fazia o guarda acusar a data do Início, que só será traduzida na Etapa 8.
- 2026-12-16 (Etapa 4): Mensagens das exceções de envio (`LiveQuoteRecipients`, `QuoteSender::NO_CLIENT`) traduzidas onde são
  lançadas (`__(self::...)`); `PaymentMethod::options()` devolve o rótulo traduzido (valor gravado intacto).
- 2026-12-16 (Etapa 5): Pix só para organizações do Brasil: `PaymentMethod::availableIn()/options()/defaultIn()` usam o país da
  organização atual (`Localization::organizationCountry()`, novo). Fora do Brasil a forma já marcada é "Dinheiro" e a validação do
  pagamento passou de `Rule::enum` para `Rule::in(options())` (Pix recusado). Pagamentos Pix antigos continuam exibidos.
- 2026-12-16 (Etapa 5): `ExpenseCategory` e `PaymentMethod` ganharam `label()` (traduzido); valor gravado em português intacto.
  "Alimentação" = "Comida" em espanhol. Nomes de mês (`Formatter::month/monthName`, inclusive nas frases de comparação do
  relatório e nas barras) continuam em português até a Etapa 8, como as demais datas.
- 2026-12-16 (Etapa 6): Perguntas padrão, dicas, falas de exemplo, respostas do assistente na entrevista, títulos dos assuntos e
  seções do perfil (`InterviewScript`) saem no idioma do assistente (`__(..., [], Localization::assistantLocale())`), como o
  plano pede; botões e avisos da tela seguem o idioma do usuário. Perguntas já adaptadas pela IA e guardadas continuam como foram
  gravadas. Mensagens ao prestador no "Ensine seu assistente" (`message`, `reason`) no idioma da tela; a fala ao cliente do teste
  ("Lo confirmo con...") e o guia sem IA (`InterviewAssistant::rulesGuide`) no idioma do assistente.
- 2026-12-16 (Etapa 6): Regras simples sem IA ganharam palavras em espanhol (dúvida "no sé", avaliação "evaluar", emergência
  "urgencia", palavras-chave dos assuntos do teste e "aire acondicionado" para os exemplos do ramo). Nos exemplos em espanhol,
  "Pix" virou "transferencia" e valores aparecem como "$450" (moeda por país fica para a Etapa 8).
- 2026-12-16 (Etapa 7): A regra de idioma fica num só lugar: `GeminiProvider` acrescenta `AiContext::languageInstruction()` (idioma do
  assistente + país do negócio) a toda instrução, imagem/documento e transcrição. Os prompts continuam escritos em português
  (sem "brasileiro"); a IA responde no idioma pedido. Filas/webhook informam a organização com `AiContext::for()`.
- 2026-12-16 (Etapa 7): Uso de IA vai para `usage_events` (`organization_id`, `type`, `units`, `tokens`, `occurred_at`), uma linha por
  chamada que deu certo, com os tokens do Gemini. Sem organização (demonstração) nada é anotado. O tipo `whatsapp_template` existe
  mas só passa a ser gravado quando houver envio de template (Etapa 9/17).
- 2026-12-16 (Etapa 7): Resposta educada de "Não vou atender" (`TriageCard::declineMessage`) passou para o idioma do assistente.
- 2026-12-16 (Etapa 8a): Valores cobrados pelo prestador usam a moeda LOCAL do país (`local_currency` em `config/serviceflow.php`:
  BRL, MXN, COP, EUR), não `currency` (moeda da assinatura, USD no México/Colômbia). COP sem centavos (`money_decimals` = 0).
- 2026-12-16 (Etapa 8a): `Formatter::money/moneyInput/parseMoney` aceitam país opcional (padrão: país da organização atual) e usam
  `NumberFormatter` no locale `idioma_PAÍS` (pt_BR, es_MX, es_CO, es_ES); espaços não separáveis do ICU viram espaço comum.
  Separadores: México "1,234.50"; os demais "1.234,50". Datas: `d/m/Y` e `H:i` nos 4 países; nomes de dias e meses pelo Carbon
  no idioma da tela. O fuso não é aplicado no `Formatter` (fica para a 8c).
- 2026-12-16 (Etapa 8b): Rótulos `(:currency)` usam `Formatter::currencySymbol()` (R$, $, €) e os campos de valor usam
  `Formatter::moneyMask()` (separadores e casas do país; Colômbia sem centavos) e placeholders por `moneyInput()`. Tipo de
  desconto virou `QuoteRepository::discountTypes()` (símbolo do país). Exemplos com preço (importar lista, entrevista,
  conversa de demonstração) usam `:price` + `Formatter::money()`. Datas `d/m/Y` fora do `Formatter` ficaram só em prompts da IA
  (texto interno, igual nos 4 países). Percentual de desconto usa a mesma máscara (na Colômbia, sem casas decimais).
- 2026-12-16 (Etapa 8c): Datas continuam gravadas no fuso do sistema (`app.timezone`, São Paulo). A agenda calcula no fuso
  da organização: `Localization::organizationTimezone()` (organização da IA/atual; fuso inválido cai no do país),
  `Localization::now()` e `inOrganizationTimezone()`. O repositório Live devolve os horários no fuso da organização; os
  modelos `Appointment` e `ServiceOrder` usam o trait `StoresDatesInAppTimezone` (converte para o fuso do sistema ao gravar).
- 2026-12-16 (Etapa 8c): `Formatter::time/dateTime/dayAndTime/relative` convertem para o fuso da organização; `Formatter::date`
  NÃO converte (datas sem hora, gravadas à meia-noite, voltariam um dia no México/Colômbia). "Hoje é" dos prompts usa o fuso
  da organização. Não há lembretes automáticos agendados hoje (o lembrete de orçamento é manual), então nada a mudar neles.

- 2026-12-16 (Etapa 8d): Telefones pela classe `App\Support\Phone` e pela regra em `config/serviceflow.php`: `phone_formats`
  (formatos nacionais; a quantidade de 9 dá os tamanhos válidos), `phone_ninth_digit` (BR, com e sem nono dígito) e
  `phone_legacy_prefix` (MX, wa_id com e sem o "1" antigo). Número sem "+" é nacional e ganha o DDI do país da organização;
  com "+", 8 a 15 dígitos. Exibição: nacional para o país da organização, "+DDI nacional" para outro país atendido.
  `Contact::waIdCandidates/formattedPhone` delegam para `Phone`. Telas (cadastro, cliente, links) ficam para 8e/8f.
- 2026-12-16 (Etapa 8d): Teste instável achado simulando o relógio (Carbon::setTestNow temporário no TestCase em 21:30,
  23:58, 00:03, 02:30, 06:30, segunda e virada de ano): `LiveHomeDashboardTest` cria mensagens "5 minutos atrás" e conta
  "Conversas hoje"; logo após a meia-noite contava 0. Corrigido com `travelTo` fixo às 14:00 no setUp. Fusos MX/ES não
  geraram falhas. Com relógio mais de 24 h à frente do real, testes de upload (CatalogImport, WhatsAppMediaFiles) falham
  por causa dos arquivos temporários do Livewire: efeito só da simulação, não do relógio real.

- 2026-12-16 (Etapa 8e): Campos de WhatsApp pelo componente `<x-phone-input>` (máscara `Phone::maskExpression` e exemplo
  do país; `country-model` faz a máscara seguir o país escolhido na mesma tela via `$wire`) e pela regra `App\Rules\PhoneNumber`
  (país, `allowInternational` para cliente com "+", `anyCountry` enquanto o país não foi escolhido). No cadastro o WhatsApp
  vem antes do país: o passo 1 aceita qualquer país atendido e a conferência final usa o país escolhido (volta ao passo 1).
  Número salvo no formato nacional do país (`Phone::normalize`). Mensagem: "com DDD" no Brasil, "com o código de área" nos demais.

- 2026-12-16 (Etapa 8f): Links de WhatsApp/ligar (cliente, agenda, ordem de serviço) pelo wa_id de `Phone::waId` com
  `Phone::whatsAppLink/callLink` (DDI do país, sem 55 fixo). Tipo de pergunta `cpf` mantido no banco, mas virou o documento
  de identidade do país (`App\Support\IdDocument`, nome em `id_document` do config): CPF (BR, dígitos), CURP (MX, formato
  de 18 caracteres, sem dígito verificador), Cédula (CO, 6 a 10 números) e DNI/NIE (ES, letra conferida). Máscara: CPF com
  o meio à mostra; demais só os 4 últimos. A ficha confere pelo país da organização da conversa.
- 2026-12-16 (Etapa 9): Não havia nenhum template em uso; foi criada a base: catálogo em `config/serviceflow.php`
  (`whatsapp_templates` com texto por idioma, idêntico ao aprovado na Meta; `whatsapp_template_languages` pt_BR→`pt_BR`, es→`es`),
  `CloudApiClient::sendTemplate` e `MessageSender::sendTemplate` (ignora a janela de 24 h, idioma = `assistant_locale` da organização
  da conversa, senão o padrão; grava a mensagem `type=template`, `sent_by_system`). Primeiro template: `retomar_conversa` ({{1}} = nome do negócio).
- 2026-12-16 (Etapa 9): `usage_events` (`whatsapp_template`) só é gravado quando a Meta aceita o envio (falha não conta).
- 2026-12-16 (Etapa 9): Ainda sem botão na tela de Mensagens para "retomar conversa" (o template precisa estar aprovado na Meta
  antes); por ora, envio pelo terminal: `php artisan whatsapp:send <número> --template=retomar_conversa --param="Nome do negócio"`.
- 2026-12-16 (Etapa 10a): Etapa 10 dividida em 10a (base: Cashier, campos, config) e 10b (aviso do 10º dia).
- 2026-12-16 (Etapa 10a): `laravel/cashier` ^16.12 instalado; `Organization` é o Billable (`Cashier::useCustomerModel` no
  `AppServiceProvider`); migrations do Cashier publicadas e ajustadas (colunas em `organizations`, `subscriptions.organization_id`).
- 2026-12-16 (Etapa 10a): Teste grátis, `plan_status` (enum `PlanStatus`: trial/active/paused) e `billing_cycle_started_at`
  são preenchidos no `creating` do model (cobre cadastro por e-mail e por Google/Facebook/Apple). Ciclo começa na criação
  da conta. Organizações já existentes receberam teste a partir do `created_at` (na própria migration).
- 2026-12-16 (Etapa 10a): Preços em `config/billing.php` por moeda de assinatura (`amount` + `stripe_price` do `.env`);
  moeda sem preço cai na `default_currency` (BRL). Classe `App\Support\Billing\Plan` concentra preço, Price ID, teste e
  limite; preço exibido por `Formatter::subscriptionPrice` (sem centavos quando inteiro: "R$ 69", "USD 14" no México,
  "US$ 14" na Colômbia, "14 €").

- 2026-12-16 (Etapa 10b): Aviso aparece quando faltam 4 dias ou menos (`trial_days - trial_warning_day`, `Plan::trialWarningDaysLeft`)
  e só com `plan_status` = trial. Faixa no Início sem botão por enquanto (o botão de assinar entra na Etapa 12).
- 2026-12-16 (Etapa 10b): E-mail é Notification (`TrialEndingNotification`) para todos os usuários da organização (sai no
  `users.locale`); "uma vez só" garantido pela coluna `organizations.trial_warning_sent_at`. Comando
  `billing:send-trial-warnings` agendado em `routes/console.php` todo dia às 09:00 (fuso do app).

- 2026-12-16 (Etapa 11): "Conversa" = contato diferente que recebeu ao menos uma resposta AUTOMÁTICA do assistente
  (`messages.sent_by_assistant`, envio sem falha) no ciclo; conta 1 vez por ciclo mesmo em vários números. Sugestões do
  Modo Copiloto não contam (o custo de IA já vai para `usage_events`). Contagem calculada na hora, sem tabela nova.
- 2026-12-16 (Etapa 11): Ciclo = `billing_cycle_started_at` + N meses (`addMonthsNoOverflow`); o contador zera sozinho, sem
  comando agendado. A Etapa 12 deve atualizar `billing_cycle_started_at` quando a assinatura começar/renovar.
  Classe `App\Support\Billing\ConversationUsage` (count, cycleStartedAt, cycleEndsAt, warning). Aviso "near" a partir de 80%
  (240), "over" só acima de 300; faixa no Início; nada bloqueia o assistente.

- 2026-12-16 (Etapa 12a): Etapa 12 dividida em 12a (botão Assinar e Checkout) e 12b (webhooks, cobranças, ciclo).
- 2026-12-16 (Etapa 12a): Pix fora: o Pix do Stripe só aceita pagamentos avulsos, não cobrança mensal automática de
  assinatura. Checkout só com cartão (`payment_method_types: ['card']`) em todos os países.
- 2026-12-16 (Etapa 12a): Checkout num lugar só: `App\Support\Billing\SubscriptionCheckout` (`canStart`, `start`,
  `sessionOptions`; a Etapa 18 põe o cupom em `sessionOptions`). Assinatura Cashier `default`; `metadata.organization_id`
  e `client_reference_id` na sessão e na assinatura. Idioma do Stripe = idioma da tela (`pt-BR`, `es`, senão `auto`).
- 2026-12-16 (Etapa 12a): Assinar durante o teste cobra na hora (sem levar os dias restantes para o Stripe, que exige
  48 h mínimas e complicaria o ciclo); o ciclo novo começa no pagamento (12b) e o contador de conversas zera.
- 2026-12-16 (Etapa 12a): `POST /assinar` (`assinatura.iniciar`, throttle 10/min). Volta do Stripe = `/inicio?assinatura=
  enviada|cancelada` (só aviso, plano não muda); sem Price, falha do Stripe ou já assinando → aviso `indisponivel`/`ativa`.
- 2026-12-16 (Etapa 12b): Webhook do Stripe no `StripeWebhookController` (estende o do Cashier; `Cashier::ignoreRoutes()` e
  rotas `cashier.webhook`/`cashier.payment` em `routes/web.php`, CSRF liberado em `stripe/webhook`). Assinatura conferida
  SEMPRE pelo middleware `VerifyStripeSignature` (sem `STRIPE_WEBHOOK_SECRET` → 403, ao contrário do Cashier, que aceitaria).
- 2026-12-16 (Etapa 12b): Cobranças em `subscription_charges` (centavos, moeda, `discount_amount` + `stripe_discount_id` de
  `total_discount_amounts`, forma sempre `card`, `charged_at`); uma linha por fatura E situação (`paid`/`failed`), então
  reenvio do Stripe não duplica e falha seguida de sucesso fica no histórico. Falhas em `webhook_failures` (assinatura
  inválida, segredo ausente, erro ao tratar — devolve 500 para o Stripe repetir —, cliente sem organização — devolve 200).
- 2026-12-16 (Etapa 12b): `invoice.payment_succeeded` → `plan_status` ativo; se `billing_reason` começa com `subscription`,
  `billing_cycle_started_at` = início do período da linha da fatura, só para frente (aviso atrasado não volta o ciclo).
  `invoice.payment_failed` só grava (pausa fica na Etapa 13) e entrou em `cashier.webhook.events`. Timestamps do Stripe
  convertidos no fuso do app. O Cashier zera `organizations.trial_ends_at` ao criar a assinatura (comportamento dele; ok).
- 2026-12-16 (Etapa 12b): Teste instável pós-12a NÃO reproduzido: 9 rodadas da suíte (5 em ordem normal com `--log-junit`,
  4 com `--order-by=random`), nenhuma falha alheia; testes de 10b/11/12a revisados, todos com `Carbon::setTestNow`. Hipótese:
  rodada simultânea a edições de arquivos (ex.: `lang/*.json` ou migration a meio). Se voltar, guardar o junit da falha.

- 2026-12-16 (Etapa 13a): Etapa 13 dividida em 13a (pausa e reativação, sem tela) e 13b (faixa "Pagar e reativar").
- 2026-12-16 (Etapa 13a): Motivo da pausa em `organizations.plan_pause_reason` (enum `PlanPauseReason`: trial_ended,
  payment_failed, subscription_ended) + `plan_paused_at`. `Organization::isAssistantPaused()` = pausado OU teste acabado
  (para na hora, sem esperar o comando); `planPauseReason()` alimenta a faixa da 13b; `pausePlan()` nunca apaga dados.
- 2026-12-16 (Etapa 13a): Comando `billing:pause-ended-trials` de hora em hora grava a pausa do teste acabado.
  `invoice.payment_failed` pausa só quem não está em teste (no teste, segue até o fim dele); `customer.subscription.deleted`
  também pausa (assinatura cancelada ou sem pagamento após as novas tentativas). `invoice.payment_succeeded` reativa e limpa o motivo.
- 2026-12-16 (Etapa 13a): Pausado, o assistente não faz nada (nem resposta automática nem sugestão do Copiloto, sem custo de
  IA); a checagem fica no início de `ConversationAssistant::analyze`, cobrindo jobs já na fila. Lembretes e envios manuais
  do prestador seguem funcionando. Factory ganhou os estados `active()` e `paused()`.
- 2026-12-16 (Etapa 13a): Para a 13b: com assinatura `past_due`/`incomplete`/`unpaid`, o `subscribed()` do Cashier é falso
  e o `POST /assinar` criaria uma SEGUNDA assinatura; "Pagar e reativar" deve levar à fatura em aberto
  (`hosted_invoice_url` da última fatura) nesses casos e ao Checkout normal nos demais.
- 2026-12-16 (Etapa 13b): Faixa do assistente pausado no layout (`partials/plan-paused-banner`), acima do conteúdo em todas
  as telas internas (inclusive Mensagens, que virou coluna flex no desktop); vermelha, um texto por motivo, preço na moeda
  e "Pagar e reativar" no mesmo `POST /assinar` (fatura em aberto se `past_due`/`incomplete`/`unpaid`, senão Checkout).
  Com o teste acabado, a faixa do 10º dia some e fica só a da pausa.

- 2026-12-16 (Etapa 14): Tela `/meu-plano` (`pages::more.plan`, rota `meu-plano`), link em "Mais" (Conta) e na sidebar
  (item `plano`, só desktop). Situação: pausado (inclui teste acabado) → "Pagar e reativar"; teste → "Assinar" (ambos no
  `POST /assinar`); ativo → "Trocar cartão" + "Cancelar o plano" discreto. A faixa vermelha da pausa some nesta tela (evita botão duplicado).
- 2026-12-16 (Etapa 14): Próxima cobrança = fim do ciclo do contador (`ConversationUsage::cycleEndsAt`, alinhado à cobrança
  pela 12b), sem chamar o Stripe; valor = preço do plano (cupom da Etapa 18 ainda não aparece aqui). Cancelado e ainda no
  período pago (`onGracePeriod`) mostra "Seu plano termina em".
- 2026-12-16 (Etapa 14): Portal do Stripe em `App\Support\Billing\BillingPortal` com `flow_data` (abre direto em trocar
  cartão ou cancelar), idioma por `SubscriptionCheckout::stripeLocale`. `POST /meu-plano/trocar-cartao` e `/meu-plano/cancelar`
  (throttle 10/min); sem assinatura ou falha → `/meu-plano?aviso=indisponivel`.
- 2026-12-16: Admin (Etapa 15) sem ADMIN_PATH no .env não registra rota nenhuma (mais seguro que um caminho padrão adivinhável); local usa `painel-interno`, testes `painel-teste` (phpunit.xml).
- 2026-12-16: Admin com controllers + Blade (sem Livewire), mesmo guard `web`; middleware `EnsureUserIsAdmin` dá 404 a visitante e não-admin, força pt_BR e põe `X-Robots-Tag`; modo `:guest` na tela de entrada.
- 2026-12-16: Auditoria por `App\Support\Admin\Audit::record(ação, alvo, dados)`; registra admin.login, admin.login_failed, admin.login_locked e admin.logout. Ações das etapas 16-19 devem usar o mesmo ponto.
- 2026-12-16: Admin: clientes (Etapa 16) com ações em `App\Support\Admin\OrganizationPlanActions` (sem Stripe): estender teste (1–60 dias, soma ao fim se ainda corre, volta a `trial`), pausar (motivo `admin`) e reativar (volta a `active` se a assinatura vale, senão `trial` se há dias); confirmação por checkbox obrigatório.
- 2026-12-16: Pausa pela equipe (`PlanPauseReason::Admin`) só sai pelo admin: pagamento aprovado no webhook não a remove; o cliente vê "Nossa equipe pausou seu assistente" sem botão "Pagar e reativar" e é orientado a "Ajuda e suporte".
- 2026-12-16: Etapa 17 dividida em 17a (pagamentos) e 17b (custos). Pagamentos em `GET {admin}/pagamentos` (`admin.pagamentos.index`, controller invocável), por mês (`?mes=AAAA-MM`, mês futuro volta ao atual, fuso do app); totais só de cobranças pagas, por moeda; falhas = cobranças `failed` do mês.
- 2026-12-16: Link do Stripe por `App\Support\Admin\StripeDashboard::invoiceUrl()`: painel `/test/` exceto com `STRIPE_SECRET` `sk_live_`; valores no admin por `Formatter::subscriptionPrice(…, 'BR')`.
- 2026-12-16 (Etapa 18a): Etapa 18 dividida em 18a (cupons no admin), 18b (uso pelo cliente) e 18c (desconto em Meu plano, usos pelo webhook, cupom em Pagamentos).
- 2026-12-16 (Etapa 18a): Cupom = um Coupon + um Promotion Code no Stripe (`App\Support\Admin\CouponGateway`, API dahlia: `promotion: {type: coupon}`); limite de usos e validade ficam no Promotion Code (é ele que o cliente usa); se o código falha, o Coupon é apagado no Stripe e nada é gravado.
- 2026-12-16 (Etapa 18a): Valor fixo = `amount_off` na moeda padrão (BRL) + `currency_options` para as outras moedas de `config/billing.php` (todas obrigatórias); local em `coupons.amounts_off` (centavos por moeda). Validade = fim do dia escolhido no fuso America/Sao_Paulo. Máximo 36 meses.
- 2026-12-16 (Etapa 18a): Cupom vencido ou esgotado não pode ser reativado (Stripe recusaria); a tela manda usar "Criar parecido" (`/cupons/novo?parecido={id}`). Formulário sem JS (campos aparecem por `:has(:checked)` no CSS). Auditoria: coupon.created, coupon.deactivated, coupon.activated.
- 2026-12-16 (Etapa 18a): Testes simulam o Stripe por `Stripe\ApiRequestor::setHttpClient()` (cliente falso que grava as requisições), em vez de mock da classe, para conferir o payload real enviado.
- 2026-12-16 (Etapa 17b): Custos em `GET {admin}/custos` (`admin.custos.index`), link a partir de Pagamentos; custo por unidade em `config/billing.php` (`costs`: moeda BRL, R$ 0,007 por chamada de IA, R$ 0,05 por template, via `.env` `COST_*`), por chamada (não por token, mais simples; tokens só exibidos).
- 2026-12-16 (Etapa 17b): Margem = cobranças pagas do mês da organização convertidas para BRL por cotação fixa da config (`costs.exchange_rates`, USD 5,5, EUR 6) menos o custo estimado; uso sem organização é ignorado; lista ordenada pelo maior custo.
- 2026-12-16 (Etapa 18b): Cupom do cliente em `App\Support\Billing\CouponCode` (sessão `coupon_code`, `normalize`, `problemWith` → invalid/expired/exhausted, `current`, `describe`). Middleware `RememberCouponCode` no grupo web guarda `?cupom=` de qualquer página (sobrevive ao cadastro/login; some ao sair).
- 2026-12-16 (Etapa 18b): Validade conferida só na tabela local `coupons` (sem chamar o Stripe); desativado ou sem Promotion Code = "não achamos". Cupom do link que não vale é avisado uma vez em "Meu plano" e esquecido; cupom inválido nunca vai ao Checkout (vai `allow_promotion_codes`).
- 2026-12-16 (Etapa 19): Logs em `GET {admin}/logs` (erros), `/logs/auditoria` e `/logs/webhooks` (`admin.logs.*`, um `LogController`); erros por `App\Support\Admin\LaravelLogReader` (lê só o último 1 MB, até 100 entradas, filtro nível + dia; usa `laravel-AAAA-MM-DD.log` do dia se existir, senão `laravel.log`).
- 2026-12-16 (Etapa 19): Falhas do WhatsApp passam a ir para `webhook_failures` (`source=whatsapp`): assinatura inválida/segredo ausente no middleware e job que esgota as tentativas (`failed()`). Filtros de período (`de`/`ate`) no fuso do app.
- 2026-12-16 (Etapa 18b): Campo "Tem um cupom?" (`<details>`) só quando `SubscriptionCheckout::canStart` e plano em teste/pausado (não pausa da equipe); o botão "Assinar" da faixa do Início também leva o cupom da sessão. Admin mostra o link `{APP_URL}/?cupom=CODIGO` para copiar em cada cupom.
- 2026-12-16 (Etapa 18c): Cupom da cobrança descoberto em `App\Support\Billing\InvoiceCoupon`: só com desconto, `STRIPE_SECRET` e cupons locais, busca a fatura no Stripe com `expand[]=discounts` e casa `promotion_code` (ou `source.coupon`) com `coupons`; falha = cobrança gravada sem cupom (o aviso não trava). Cobre também código digitado na página do Stripe. Grava em `subscription_charges.coupon_id`.
- 2026-12-16 (Etapa 18c): Uso contado como o Stripe: um por organização (só a 1ª cobrança paga com o cupom soma; reenvio, renovação e falha não somam).
- 2026-12-16 (Etapa 18c): Desconto em vigor (`App\Support\Billing\CouponDiscount`) calculado pelas cobranças pagas locais, sem Stripe: vale se a última cobrança paga teve o cupom e ainda restam meses (1º mês = 1, N meses = N, para sempre = sempre). "Meu plano" (ativo, não cancelado) mostra "Desconto CODIGO: −20%", "Por mais N meses"/"Todo mês" e "Próxima cobrança: valor"; o cupom aplicado antes de assinar mostra "Com o cupom: valor".

- 2026-12-16 (Etapa 20a): Textos legais em um Blade por idioma (`resources/views/legal/{privacy,terms}/{pt_BR,es}.blade.php`), não em `__()` (texto longo e jurídico); só os rótulos da página vão para os JSON. Idioma = da tela, ou `?idioma=` (troca no topo). Rotas públicas `/privacidade` e `/termos`.
- 2026-12-16 (Etapa 20a): Versão e data dos termos em `config/serviceflow.legal` (`version`, `updated_at`); a 20b grava essa versão na aceitação.
- 2026-12-16 (Etapa 20a): Só cookies essenciais (sessão, XSRF-TOKEN, "continuar conectado") + localStorage do menu: sem banner de cookies.
- 2026-12-16 (Etapa 20a): Guarda declarada: pausada 12 meses e depois apagada; pedido de exclusão em até 30 dias; cobranças 5 anos (BR/MX/CO) e 6 (ES); logs de acesso 6 meses. Etapa 21 deve seguir esses prazos.
- 2026-12-16 (Etapa 20b): Aceitação em `users.terms_accepted_at` + `terms_version` (via `User::termsAcceptance()`), gravada ao criar a conta e ao concluir o "Complete seu cadastro" (login social aceita ali, não no retorno do provedor). Sem caixa de marcar: aviso "Ao criar a conta, você concorda com..." com links que abrem em outra aba (partial `partials/terms-consent`), para não perder o que foi preenchido.
- 2026-12-16 (Etapa 20a): Links legais no rodapé do layout `guest` (boas-vindas, entrar, cadastro, complete seu cadastro); a landing (Etapa 22) usa `partials/legal-links`.
- 2026-12-16 (Etapa 21a): "Baixar meus dados" é um botão na seção "Seus dados" de Configurações (aparece para quem tem organização, mesmo sem WhatsApp conectado); `POST /meus-dados/baixar` (`meus-dados.baixar`, throttle 5/min) devolve JSON `serviceflow-AAAA-MM-DD.json` montado por `App\Support\Privacy\OrganizationDataExport` (organização, usuários, números, clientes, conversas com mensagens e triagem, catálogo, fichas, orçamentos, OS, agenda, pagamentos, gastos, cobranças do plano), sem senhas/tokens. Sem papel de "dono": qualquer usuário da organização pode baixar. Auditoria `privacy.data_exported` (alvo = organização); a 21c lista esses pedidos no admin.
- 2026-12-16 (Etapa 21b): "Apagar minha conta" é um botão vermelho na seção "Seus dados" de Configurações com modal de confirmação ("Sim, apagar tudo" / "Não, voltar"), método Livewire `deleteAccount`; qualquer usuário da organização pode apagar (sem papel de dono). `App\Support\Privacy\OrganizationDeletion`: primeiro `cancelNow()` em todo plano não encerrado (Stripe recusou → nada é apagado e a tela avisa); depois, numa transação, apaga sessões, subscriptions/itens (sem FK) e a organização (o resto vai em cascata, inclusive usuários e cobranças do plano) e os arquivos `whatsapp-media/{conversa}` e `service-orders/{OS}`. Apaga de vez em vez de anonimizar (mais simples); as faturas ficam no Stripe pelo prazo legal e o cliente do Stripe não é apagado. Auditoria `privacy.account_deleted` gravada antes de apagar (user_id vira nulo; data: organization_id, country, stripe_id, users_deleted, subscriptions_cancelled). Depois: sai da conta e vai a `/entrar` com aviso. O webhook `customer.subscription.deleted` que chega depois vira falha "Cliente do Stripe sem organização" (aceito).
- 2026-12-16 (Etapa 21c): Pedidos dos titulares no admin como 4ª aba de Logs, `GET {admin}/logs/pedidos-de-dados` (`admin.logs.pedidos`, `LogController::dataRequests`), lidos da auditoria (`privacy.data_exported`/`privacy.account_deleted`), filtro tipo (`baixar`/`apagar`) e período; sem tabela própria nem status (os dois pedidos são atendidos na hora). A auditoria da exclusão passa a guardar `organization_name` e `requested_by` (e-mail) como prova do pedido, já que usuário e organização somem.
- 2026-12-16 (Etapa 22): Landing em `LandingPageController` (`/` = `landing`, pt_BR; `/es` = `landing.es`), view `landing.blade.php` independente do layout guest; quem já entrou vai ao Início. `/boas-vindas` continua existindo (sair da conta e voltar do cadastro levam para lá).
- 2026-12-16 (Etapa 22): O idioma da landing fica na sessão (`locale`) e o `SetLocale` usa: idioma do usuário > sessão > navegador, para o cadastro seguir no idioma escolhido.
- 2026-12-16 (Etapa 22): `/es` mostra seletor de país (México, Colômbia, Espanha; Alpine) com o preço de cada um por `Plan::formattedPriceForCountry` ("USD 14" no México/Colômbia, "14 €" na Espanha); `/` mostra só R$ 69.
- 2026-12-16 (Etapa 22): `robots.txt` virou rota (`SitemapController::robots`, com a linha `Sitemap:`; o `public/robots.txt` foi removido) e `sitemap.xml` lista landing e páginas legais nos dois idiomas com `xhtml:link` hreflang; admin fora dos dois. og:image provisória = `icons/icon-512.png`.
- 2026-12-16 (Etapa 23): Animações da landing em `resources/js/landing.js` (componentes Alpine `landingReveal`, `landingChat`, `landingSteps`, importado em `app.js`) com IntersectionObserver próprio (sem depender do plugin intersect); CSS no fim de `app.css`. Com `prefers-reduced-motion` tudo aparece parado e completo; sem JavaScript os blocos que surgem ao rolar continuam visíveis.
- 2026-12-16 (Etapa 23): A conversa da landing repete enquanto está na tela (para ao sair) e tem altura mínima fixa para a página não pular; a landing não tem imagens raster, então não houve imagem para otimizar.
- 2026-12-16 (Etapa 24): busca de texto fixo deixa de fora comentários, valores internos de status (ex.: "Concluído" usado como chave e traduzido na exibição), o admin e a vitrine `/ui` (só local/testes); títulos `#[Title]` e `title=` do layout já passam por `__()` no `partials/head`. Visual dos logados fica para a conferência com o usuário (testes já garantem tela em espanhol sem português).

## Campos [PREENCHER] das páginas legais

Arquivos: `resources/views/legal/privacy/pt_BR.blade.php` (P-pt), `privacy/es.blade.php` (P-es), `terms/pt_BR.blade.php` (T-pt), `terms/es.blade.php` (T-es).

- Razão social, CNPJ/identificação fiscal e endereço: P-pt, P-es, T-pt, T-es.
- Encarregado/delegado de proteção de dados e e-mail de privacidade: P-pt, P-es.
- E-mail de atendimento: T-pt, T-es.
- Provedor de hospedagem (e país dos servidores) e serviço de envio de e-mail: P-pt, P-es.
- Representante na UE (art. 27 RGPD): P-es.
- Foro (cidade/estado): T-pt; país da lei e cidade do foro: T-es.
- Ao preencher ou mudar o texto, trocar `serviceflow.legal.version` e `updated_at`.

## Pendências para o lançamento

(consolidada na Etapa 24, 2026-12-16; tudo depende de ação humana fora do código)

**Stripe e cobrança**
- Criar no Stripe o produto do plano e os Prices mensais (BRL 69, USD 14, EUR 14); preencher `STRIPE_KEY`, `STRIPE_SECRET`,
  `STRIPE_WEBHOOK_SECRET` e `STRIPE_PRICE_BRL/USD/EUR` no `.env` de produção.
- Cadastrar o webhook `https://<domínio>/stripe/webhook` (ou `php artisan cashier:webhook`) com os eventos de
  `cashier.webhook.events` (inclui `invoice.payment_failed`) e copiar o segredo para `STRIPE_WEBHOOK_SECRET`.
- Configurar o Customer Portal: trocar cartão e cancelar no fim do período, idiomas pt-BR/es (sem isso "Trocar cartão"/"Cancelar o plano" falham).
- Testar o pagamento de ponta a ponta em modo teste do Stripe, junto com o usuário, no servidor de teste.
- Criar o plano maior para quem passa de 300 conversas (hoje a faixa só recomenda).
- Cupons de lançamento (se quiser): criar no admin.
- IVA na Espanha: decisão do contador (ex.: Stripe Tax).
- Ajustar `COST_AI_CALL`, `COST_WHATSAPP_TEMPLATE` e `COST_RATE_USD/EUR` pelas faturas reais do Gemini e da Meta.

**WhatsApp (Meta)**
- Registrar e aprovar (categoria Utilidade) o template `retomar_conversa` nos dois idiomas, texto idêntico ao de
  `config/serviceflow.php`: pt_BR "Olá! Aqui é da {{1}}. Podemos continuar nossa conversa? É só responder esta mensagem." e
  es "¡Hola! Te escribimos de {{1}}. ¿Seguimos con nuestra conversación? Solo responde este mensaje." ({{1}} = nome do negócio).
- Depois de aprovado, avaliar botão "Chamar o cliente de novo" na conversa com janela fechada.

**Servidor**
- Ativar a extensão `intl` do PHP.
- Agendador (`php artisan schedule:run` a cada minuto) e envio de e-mail (`MAIL_*`).
- `ADMIN_PATH` secreto e `ADMIN_EMAILS` (ou `users.is_admin`); o admin precisa ter senha.

**Jurídico e textos**
- Preencher os campos [PREENCHER] das páginas legais (lista acima), confirmar prazos de guarda e trocar `serviceflow.legal.version`/`updated_at`.
- Revisão jurídica por país (Brasil, México, Colômbia, Espanha).
- Confirmar se o Gemini é usado no plano pago (dados não usados para treino) antes de afirmar isso na Política de privacidade.
- Revisão do espanhol por um nativo, incluindo diferenças entre Espanha (tú/vosotros, "móvil", "ordenador") e América Latina; e dos textos da landing com marketing.
- Perfil do negócio: CNPJ e CEP só no formato brasileiro (avaliar campos por país: RFC/NIT/NIF e código postal).

**Landing e SEO**
- Imagem de compartilhamento (Open Graph, 1200x630); hoje usa o ícone do app.
- Após o domínio final, enviar o `sitemap.xml` ao Google Search Console.

**Conferência no navegador (390/1440 px, pt_BR e es) que ficou pendente nas etapas**
- Logado: Início (faixas do teste, do limite 80%/100% e "Pagar e reativar"), Mensagens (faixa de pausa), Meu plano
  (teste, ativo, pausado, cupom e desconto), Configurações (Seus dados, Baixar meus dados, Apagar minha conta),
  Entrevista e "Ensine seu assistente", agenda de organização do México/Espanha, máscaras de WhatsApp e de valor por país
  (cadastro, "Complete seu cadastro", México "1,234.50", Colômbia sem centavos), links dos Termos no cadastro.
- Admin: entrada e início, clientes, Pagamentos, Custos, Cupons, Logs (três abas e "Pedidos de dados").
- Landing com "reduzir movimento" ligado e num celular simples de verdade.

**Depois de concluir o plano (pedido do usuário, 2026-12-16)**
- Renomear o projeto por completo para "nahalflow"; criar git com ramos `dev` e `main` em https://github.com/mayconsilva10/nahal.git;
  criar o projeto no servidor SSH de teste (Hostinger, `~/domains/nahalflow.com/`) e atualizá-lo pelo git; montar de forma a
  facilitar a ida à produção (`.env` por ambiente, script de deploy reaproveitável, sem segredos no git). Feito junto com o
  usuário, com o teste do Stripe. Não é etapa deste plano.

## Registro das etapas

Registro detalhado em HISTORICO.md

## Bloqueios

(nenhum)
