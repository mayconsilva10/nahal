# ServiceFlow — Plano: Comercial (idiomas, cobrança, admin, landing page e páginas legais)

> Origem: `.claude/serviceflow/comercial/PROMPT_INICIAL.md` (decisões `[DECIDIR]` respondidas em 2026-12-16).
> Hoje todos os textos estão em português, fixos nas telas, e não existe cobrança dos assinantes.
> Stack: Laravel 12, PHP 8.2, Livewire 4 + Volt (páginas de arquivo único em `resources/views/pages/`), Tailwind, PHPUnit.
> O projeto não usa git.

## Regras desta fase (obrigatórias em toda etapa)

0. **Autonomia total (autorizada pelo usuário em 2026-12-16):** o agente toma todas as decisões sozinho, sem perguntar
   ao usuário (escopo, nomes, textos, preços de detalhe, definições como "o que conta como conversa", dependências,
   ajustes de ambiente). Escolha a opção mais simples que respeite estas regras e registre cada decisão em "Decisões" do
   `PROGRESSO.md` com data e motivo. "Bloqueada" só quando for impossível seguir (ex.: falta uma chave que só o usuário
   tem e não há como simular). Limites que continuam valendo: nunca usar chaves reais do Stripe nem cobrar ninguém de
   verdade, nunca apagar dados reais e nunca publicar nada (Meta, Stripe, deploy).

1. **Usuário com pouca aptidão tecnológica:** a tela deve ser entendida por uma criança de 8 anos. Frases curtas,
   uma ação principal por tela, botões grandes, sem termos técnicos (nada de "assinatura recorrente", "webhook",
   "checkout", "portal", "IVA reverso" na interface).
2. **Foco só no WhatsApp:** nada de outros canais nem abstrações multicanal.
3. **Usuário real nunca vê dados de demonstração.** Sem dados, estado vazio com um botão de ação.
4. **Multi-tenant:** tudo por `organization_id`, com testes provando o isolamento entre organizações.
5. **Nenhum texto fixo nas telas:** todo texto novo nasce com `__()` e tradução em `lang/pt_BR.json` e `lang/es.json`
   (ou arquivos PHP por área em `lang/pt_BR/` e `lang/es/`). O admin é a única exceção: pode ficar só em português.
6. Seguir `AGENTS.md` e `.ai/rules` (se existir). Copiar o padrão das áreas existentes: repositórios Demo e Live
   (`app/Support/Demo/`, `app/Support/Live/`, ligação em `AppServiceProvider::bindLiveRepository`) onde a tela lista
   dados de uma área; componentes de `resources/views/components/`. **Plano, cobrança, uso e admin são sempre dados
   reais** (não criar repositório Demo para eles).
7. Criar arquivos com `php artisan make:... --no-interaction`.
8. Dependência nova autorizada: `laravel/cashier` (Stripe). Outra dependência só se for realmente necessária e sem
   alternativa simples: decida, instale e registre o motivo em "Decisões".
9. Chaves só no `.env` e no `.env.example`, nunca no código. Preços (Price IDs) em `config/`, nunca no código.
10. Testes nunca chamam Stripe, Meta ou Gemini de verdade (`Http::fake()`, webhooks simulados, fakes do Cashier).
11. **Extensão `intl` do PHP:** necessária para `NumberFormatter`/`IntlDateFormatter`. Em 2026-12-16 ela **não estava
    ativa** no PHP local. Se faltar, ative `extension=intl` no `php.ini` em uso (`php --ini`), confirme com
    `php -m` e registre em "Decisões". Só bloqueie se não for possível ativar.

## Modelo comercial (referência para as etapas 10 a 14, 17, 18, 20 e 22)

| País | Idioma | Moeda | Preço | DDI | Fuso padrão |
|---|---|---|---|---|---|
| Brasil | `pt_BR` | BRL | R$ 69/mês | +55 | America/Sao_Paulo |
| México | `es` | USD | US$ 14/mês | +52 | America/Mexico_City |
| Colômbia | `es` | USD | US$ 14/mês | +57 | America/Bogota |
| Espanha | `es` | EUR | € 14/mês | +34 | Europe/Madrid |

- A estrutura aceita outros países e moedas (MXN, COP, ARS, CLP, PEN...) só com configuração, sem mudar código.
- **Plano único**, tudo incluso: assistente no WhatsApp, orçamentos, agenda e financeiro.
- **Limite:** 300 conversas por mês atendidas pelo assistente. Aviso em 80%. Passou do limite: continua funcionando
  até o fim do ciclo, avisa e sugere um plano maior no ciclo seguinte. Nunca cortar o atendimento de repente.
  (Ainda não existe plano maior: a sugestão é um aviso + destaque no admin; criar o plano maior é pendência do lançamento.)
- **Teste grátis:** 14 dias, sem cartão, a partir da criação da conta. Aviso no 10º dia: "Faltam 4 dias. Gostou?
  Continue por R$ 69/mês." (no idioma e na moeda do cliente).
- **Sem preço de fundador** (removido em 2026-12-16). Descontos só por **cupons** criados pelo dono do sistema no admin
  (Etapa 18): porcentagem ou valor fixo por moeda, por 1 mês, por alguns meses ou para sempre, com limite de usos e
  validade opcionais.
- **Custos a medir:** registrar por organização e por mês as chamadas de IA (Gemini) e os templates do WhatsApp
  enviados, para conferir a margem (estimativa: R$ 15–30 de IA e ~R$ 5 de templates por cliente no limite).
- **Espanha (UE):** exige GDPR (Etapa 21) e IVA. O tratamento do IVA (ex.: Stripe Tax) é decisão do contador:
  registrar como pendência do lançamento, sem bloquear as etapas.

## Validação mínima de cada etapa

1. Testes de feature do arquivo da etapa, depois a suíte inteira (`php artisan test --compact`).
2. `vendor/bin/pint --format agent <arquivos PHP alterados>` (sem git, `--dirty` não funciona).
3. `npm run build`.
4. Verificação visual em 390 px e 1440 px quando houver tela, nos dois idiomas quando a tela for traduzida
   (Claude in Chrome, se disponível; senão, registrar como pendente). Dica das etapas anteriores: se a janela do Chrome
   não redimensionar, usar iframes de 390 px e 1440 px dentro de uma página simples (ex.: `/robots.txt`).

---

## Etapa 1 — Base de idiomas e país da organização

**Objetivo:** a estrutura para dois idiomas e para o país da organização, sem traduzir telas ainda.

- Conferir `extension_loaded('intl')` (regra 11). Se faltar, bloquear a etapa.
- Criar `lang/es.json` e `lang/es/` (auth, passwords, validation em espanhol latino neutro, "tú") espelhando `lang/pt_BR/`.
- `config/serviceflow.php` (ou arquivo próprio, ex. `config/countries.php`): países suportados com idioma padrão,
  moeda, DDI, fuso, formato de telefone. Idiomas suportados: `pt_BR`, `es` (adicionar outro = só criar arquivos e config).
- Migrations: `users.locale` (idioma da interface); `organizations.country`, `organizations.currency`,
  `organizations.timezone`, `organizations.assistant_locale` (idioma do assistente, padrão = idioma da interface de quem
  criou). Organizações existentes: Brasil / BRL / America/Sao_Paulo / `pt_BR`.
- Middleware que aplica `App::setLocale()` pelo `users.locale` (visitante: idioma do navegador, com fallback `pt_BR`)
  e o fuso da organização onde fizer sentido. `fallback_locale` = `pt_BR`.
- Cadastro: detectar o idioma pelo navegador e escolher o país (botões grandes com bandeira e nome). Perfil: trocar o idioma.
- Teste que falha se uma chave existir em um idioma e faltar no outro (JSON e arquivos PHP), mais testes do middleware,
  do cadastro com país e da troca de idioma.

## Etapa 2 — Tradução: autenticação, cadastro, menu e telas gerais

- Passar para `__()` todo texto de `resources/views/pages/auth/`, layouts, menu/sidebar (`app/Support/Navigation.php`),
  `pages/home`, `pages/more/` (inclui Ajuda e perfil) e componentes de `resources/views/components/`.
- Traduzir para `es` com naturalidade (termos do dia a dia do prestador latino).
- E-mails e notificações dessas áreas no idioma do usuário.
- Testes: telas renderizadas em `es` sem nenhum texto em português (amostra de frases-chave); teste de chaves verde.

## Etapa 3 — Tradução: conversas, contatos e triagem

- `pages/messages`, `pages/clients/`, `pages/triage/`, `pages/whatsapp/` e as mensagens de `app/Support/` que aparecem
  na tela (ex.: `ConversationInbox`, `ClientOverview`, textos de `Triage/`, `WhatsApp/` exibidos ao usuário).
- Testes de renderização em `es` dessas telas.

## Etapa 4 — Tradução: orçamentos, ordens de serviço e agenda

- `pages/quotes/`, `pages/service-orders/`, `pages/agenda/`, `pages/catalog/` e as classes de apoio que geram texto
  (`Quotes/`, `Agenda/`, `ServiceOrderWorkflow`, enums com rótulos em português → rótulo traduzido, valor guardado intacto).
- PDF/texto do orçamento enviado ao cliente final no **idioma do assistente** da organização.
- Testes de renderização em `es`.

## Etapa 5 — Tradução: financeiro e relatórios

- `pages/finance/`, `pages/reports/`, `MonthlyReport`, enums `PaymentMethod` e `ExpenseCategory` (rótulos traduzidos;
  "Pix" só aparece para organizações do Brasil).
- Testes de renderização em `es`.

## Etapa 6 — Tradução: entrevista e "Ensinar a IA"

- `pages/interview`, `pages/knowledge` e `app/Support/Onboarding.php`.
- As 10 perguntas padrão da entrevista e a pergunta final ("Regras da casa") com versão em espanhol, escolhidas pelo
  idioma do assistente da organização.
- Manter a simplicidade (regra 1): essas telas são as mais sensíveis para quem tem pouca aptidão tecnológica.
- Testes: perguntas em `es` para organização com assistente em espanhol; renderização sem português.

## Etapa 7 — IA no idioma da organização

- Todos os prompts do Gemini (`app/Support/Ai/`: `ConversationAssistant`, `InterviewAssistant`, `KnowledgeCoach`,
  `TriageScriptBuilder`, `BusinessKnowledge`, `CatalogListReader`, `MediaReader` e outros) passam a exigir a resposta no
  idioma do assistente da organização: entrevista, perguntas adaptadas ao ramo, sugestões de resposta, triagem,
  orçamentos e "Ensinar a IA".
- Transcrição de áudio aceita o idioma da organização.
- Registrar cada chamada de IA por organização (base para a medição de custos da Etapa 17): migration
  `usage_events` ou equivalente (`organization_id`, `type` = ai_call/whatsapp_template, `units`, `occurred_at`).
- Testes: o prompt montado contém a instrução de idioma da organização (pt_BR e es); `Http::fake()` para o Gemini;
  evento de uso gravado com a organização certa.

## Etapa 8 — Moeda, datas e telefones por país

- `app/Support/Formatter.php`: valores com `NumberFormatter` pela moeda e país da organização (nunca "R$" fixo);
  datas no formato do idioma, mês por extenso traduzido (`IntlDateFormatter` ou Carbon `translatedFormat`).
- Varrer o sistema: todo valor e data exibidos passam pelo `Formatter`.
- Agenda e lembretes no fuso da organização.
- Telefones: não assumir +55. Validar e formatar com o DDI do país da organização (sem biblioteca nova; regra simples
  por país em config). Campos de telefone já preenchidos com o DDI padrão do país.
- Testes: moeda e data formatadas para BR, MX, CO e ES; telefone validado/formatado por país; agenda no fuso certo.

Subetapas:
- 8a: `Formatter` por país e idioma (moeda local com `NumberFormatter`, campos de valor, datas e meses traduzidos).
- 8b: varredura de valores/datas fora do `Formatter`, "R$" fixo nas telas e demonstração, rótulos `(:currency)` e máscaras de valor.
- 8c: agenda e lembretes no fuso da organização.
- 8d: telefones por país (regra em config, validação, formato, DDI padrão, links `wa.me`/`tel:`, cadastro, cliente, campo CPF).
  - 8d: classe `Phone` com a regra por país em config (validar, formatar, wa_id com DDI, exibir) usada pelo `Contact`;
    tornar determinístico o teste instável de horário visto após a 8c.
  - 8e: cadastro, "Complete seu cadastro", perfil e formulário de cliente com máscara, exemplo e validação do país.
  - 8f: links `wa.me`/`tel:` com o DDI do país (cliente, agenda) e campo CPF da triagem por país.

## Etapa 9 — Templates do WhatsApp em espanhol

- Achar os templates de lançamento usados hoje (`app/Support/WhatsApp/`, `MessageSender`) e criar as versões em
  espanhol, com código de idioma `es`. Envio sempre no idioma do assistente da organização.
- Registrar cada template enviado em `usage_events` (tipo whatsapp_template).
- O registro dos templates na Meta é manual: listar nome, idioma e texto de cada template novo no `PROGRESSO.md`
  como pendência do lançamento.
- Testes: payload enviado à Cloud API com `language.code` certo para cada organização; evento de uso gravado.

## Etapa 10 — Base de cobrança e teste grátis

- Instalar `laravel/cashier` (autorizado). O modelo cobrável é `Organization` (não o usuário). Publicar e ajustar as
  migrations do Cashier para a organização.
- Campos do plano na organização: `trial_ends_at` (criação + 14 dias), `plan_status` (enum: teste, ativo, pausado),
  `billing_cycle_started_at`.
- `config/billing.php`: um Price por moeda (BRL, USD, EUR) lido do `.env`; limite de conversas (300) e aviso (80%);
  duração do teste (14).
- `.env.example`: `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` e os Price IDs.
- Aviso no 10º dia (faixa no painel + e-mail no idioma do usuário) com o preço na moeda do cliente. Comando agendado
  diário para enviar o e-mail uma vez só.
- Testes: teste grátis começa no cadastro, aviso no 10º dia (`Carbon::setTestNow()`), preço certo por moeda,
  e-mail no idioma do usuário.
- Subetapas: **10a** Cashier na organização, campos do plano, `config/billing.php`, `.env.example` e teste grátis no
  cadastro (preço por moeda); **10b** aviso do 10º dia (faixa no painel, e-mail no idioma, comando diário agendado).

## Etapa 11 — Contador de conversas e aviso de limite

- Definir "conversa" e registrar em "Decisões" (sugestão: cada contato que recebe ao menos uma resposta do assistente
  conta 1 vez por ciclo). Contador por organização, zerado no início de cada ciclo (no teste grátis, o ciclo começa no
  cadastro).
- Aviso no painel ao chegar em 80% e ao passar de 100%. Passou do limite: **o assistente continua respondendo**; mostra
  aviso e sugere plano maior no próximo ciclo (ver Modelo comercial).
- Testes: contagem sem duplicar contato, zera no novo ciclo, aviso em 80%, continua respondendo acima de 100%, isolamento.

## Etapa 12 — Assinatura pelo Stripe Checkout e webhooks

- Botão "Assinar" leva ao Stripe Checkout (cartão, mensal) no idioma do cliente, com o Price da moeda da organização.
  Deixar o ponto de entrada do Checkout num lugar só (ex. um método/serviço), para a Etapa 18 acrescentar o cupom.
- Pix: verificar na documentação do Stripe se Pix funciona em cobranças mensais automáticas. Se não, registrar em
  "Decisões" e deixar só cartão. Pix só para o Brasil.
- Confirmar pagamentos **só pelos webhooks** do Stripe, com verificação de assinatura (`STRIPE_WEBHOOK_SECRET`). Nunca
  confiar no retorno do navegador.
- Tabela de histórico de cobranças (`organization_id`, valor, moeda, forma, data, situação, id da cobrança no Stripe).
  Falhas de webhook gravadas (base para a Etapa 19).
  Guardar também o desconto aplicado na cobrança, se houver (base para a Etapa 18).
- Testes com webhooks simulados: pagamento aprovado, pagamento recusado,
  preço por moeda, assinatura inválida recusada, histórico gravado.
- Subetapas: **12a** botão Assinar (serviço único do Checkout, rota, botão na faixa do teste, retorno sem confiar no
  navegador, decisão do Pix); **12b** webhooks (assinatura verificada, tabela de cobranças com desconto, falhas gravadas,
  `plan_status` ativo e `billing_cycle_started_at` no início e a cada renovação).

## Etapa 13 — Pausa do assistente e reativação

- Teste acabou sem assinatura ou pagamento falhou → `plan_status` pausado → o assistente para de responder no WhatsApp
  (as mensagens recebidas continuam sendo guardadas). O prestador continua entrando no painel e vendo tudo.
- Faixa clara no topo explicando o motivo, com o botão "Pagar e reativar".
- Pagamento confirmado pelo webhook reativa na hora. Nunca apagar dados por falta de pagamento.
- Testes: fim do teste pausa, falha de pagamento pausa, assistente não responde pausado, mensagens recebidas guardadas,
  reativação pelo webhook, nenhum dado apagado.
- Subetapas: 13a pausa (fim do teste por comando + checagem na hora, falha de pagamento, assinatura encerrada,
  assistente parado) e reativação pelo webhook; 13b faixa no topo com o motivo e o botão "Pagar e reativar".

## Etapa 14 — Tela "Meu plano" e portal do cliente

- Tela "Meu plano" (rota em português, ex. `/meu-plano`), link em "Mais" e na sidebar. Mostrar só:
  situação ("Teste grátis — faltam X dias", "Ativo" ou "Pausado"); uso do mês ("120 de 300 conversas" com barra);
  próximo vencimento e valor na moeda do cliente; um botão principal ("Assinar", "Pagar" ou "Trocar cartão").
- Troca de cartão e cancelamento pelo Customer Portal do Stripe, no idioma do cliente (sem a palavra "portal" na tela).
- Testes: cada situação mostra o texto e o botão certos, valores na moeda certa, renderização em `es`, isolamento.

## Etapa 15 — Base do admin

- Caminho do `.env` (`ADMIN_PATH`), sem link na landing page, sitemap ou app, e fora do `robots.txt`.
- Acesso: campo `users.is_admin` e/ou lista `ADMIN_EMAILS` no `.env`. Middleware próprio que responde **404** para quem
  não é admin. Login com limite de tentativas (`RateLimiter`).
- Cabeçalho `X-Robots-Tag: noindex, nofollow` e meta `robots noindex` em todas as páginas do admin. Layout próprio, só português.
- Log de auditoria (`audit_logs`: quem, o quê, alvo, quando, dados extras) e um ponto único para registrar ações críticas;
  toda ação do admin registrada.
- Testes: não-admin e visitante recebem 404, cabeçalho noindex presente, limite de tentativas, ação registrada.

## Etapa 16 — Admin: clientes

- Lista de organizações com busca: país, idioma, moeda, situação do plano, dias de teste, uso do mês, data de cadastro.
- Ações: estender o teste, pausar e reativar (com confirmação), cada uma no log de auditoria.
- Testes: busca, ações alteram a organização e ficam no log, não-admin 404.

## Etapa 17 — Admin: pagamentos e custos

- Pagamentos: cobranças do histórico (valor, moeda, situação, data, cliente), total recebido no mês por moeda, falhas de
  pagamento, link para a cobrança no painel do Stripe.
- Custos: consumo de IA e templates por organização no mês (de `usage_events`), com custo estimado por unidade em
  config, para conferir a margem.
- Testes: totais por moeda, falhas listadas, custos por organização com dados conhecidos.
- Subetapas: **17a** pagamentos (cobranças do mês, totais por moeda, falhas, link do Stripe); **17b** custos (IA e
  templates por organização no mês, custo por unidade em config, margem).

## Etapa 18 — Admin: cupons de desconto

**Objetivo:** o dono do sistema cria e controla cupons de desconto sozinho, sem entrar no painel do Stripe.

- Tela no admin "Cupons" (só português, mesmo layout, acesso e noindex da Etapa 15): lista com código, desconto,
  duração, usos (ex. "3 de 10"), validade e situação (ativo/desativado), com busca.
- Formulário "Novo cupom":
  - código (ex. `AMIGO20`; maiúsculas, sem espaço, único);
  - tipo de desconto: **porcentagem** (1 a 100%) ou **valor fixo** (um valor para cada moeda: BRL, USD, EUR);
  - duração: só o 1º mês, por N meses, ou para sempre;
  - limite de usos (opcional) e válido até (opcional);
  - observação interna (opcional, ex. "parceria com fulano").
- Ações: desativar e reativar (com confirmação). O Stripe não deixa mudar desconto, duração, limite nem validade de um
  cupom já criado: a tela explica isso e oferece "Criar parecido" (formulário já preenchido com outro código).
- Ao salvar, criar no Stripe o Coupon e o Promotion Code (pelo Cashier/SDK do Stripe já instalado) e guardar numa
  tabela local `coupons` (código, ids do Stripe, tipo, valores, duração, limite, validade, ativo, usos, observação).
  Se o Stripe recusar, não gravar nada e mostrar a mensagem de erro em português simples.
- Como o cliente usa:
  - link pronto para copiar no admin (ex. `/?cupom=AMIGO20`, que guarda o código na sessão até o cadastro/assinatura);
  - campo "Tem um cupom?" na tela "Meu plano" antes de assinar, com mensagem amigável para cupom inválido, vencido ou
    esgotado (traduzida em `pt_BR` e `es`);
  - o Checkout recebe o cupom já aplicado; sem cupom, deixar o Stripe Checkout aceitar códigos (`allow_promotion_codes`).
    (O Stripe não aceita as duas coisas ao mesmo tempo.)
  - "Meu plano" mostra o desconto em vigor ("Desconto AMIGO20: −20% por 3 meses") e o valor com desconto.
- Usos contados pelos webhooks (cobrança com desconto). Admin de pagamentos (Etapa 17) mostra o cupom usado em cada cobrança.
- Criar, desativar e reativar ficam no log de auditoria.
- Testes (Stripe simulado): criar cupom de porcentagem e de valor fixo envia os dados certos ao Stripe; erro do Stripe
  não grava nada; código repetido recusado; desativar/reativar; link com `?cupom=` chega ao Checkout; cupom inválido,
  vencido e esgotado mostram a mensagem certa nos dois idiomas; uso contado pelo webhook; "Meu plano" mostra o desconto;
  não-admin recebe 404; ações no log de auditoria.

**Subetapas (2026-12-16):**
- 18a — Cupons no admin: tabela `coupons`, criar no Stripe (Coupon + Promotion Code), lista com busca, desativar/reativar,
  "Criar parecido", auditoria. Teste: `AdminCouponsTest`.
- 18b — Cupom do cliente: link `/?cupom=` (sessão) e link para copiar no admin, campo "Tem um cupom?" em "Meu plano" com
  mensagens nos dois idiomas, cupom no Checkout ou `allow_promotion_codes`. Teste: `CouponRedemptionTest`.
- 18c — "Meu plano" mostra o desconto em vigor e o valor com desconto, usos contados pelo webhook, cupom em Pagamentos do
  admin. Teste: `CouponUsageTest`.

## Etapa 19 — Admin: logs

- Erros do sistema: leitura do log do Laravel com filtro por nível e data (ler só o fim do arquivo; não carregar tudo).
- Registro de ações críticas (auditoria) com filtro por pessoa, ação e data.
- Falhas de webhooks (Stripe e WhatsApp).
- Testes: filtros, leitura de um log de exemplo, não-admin 404.

## Etapa 20 — Política de Privacidade e Termos de Uso

- Páginas públicas em português e espanhol, linguagem simples, data da última atualização no topo.
- Leis: LGPD (Brasil), GDPR (Espanha), LFPDPPP (México), Lei 1581 de 2012 (Colômbia). Na versão em espanhol, as seções
  por país; na GDPR, base legal, transferência internacional de dados e contato do responsável.
- Política: dados coletados (cadastro, conversas do WhatsApp, dados dos clientes do prestador, pagamentos), finalidade,
  tempo de guarda, direitos do titular, terceiros que tratam os dados (Meta/WhatsApp, Google/Gemini, Stripe). Cookies:
  listar os usados (se só houver cookies essenciais, não precisa de banner; registrar em "Decisões").
- Termos: teste grátis, cobrança mensal, cupons de desconto, cancelamento, limite de conversas, uso aceitável do WhatsApp, responsabilidade
  do prestador pelas respostas aprovadas.
- Não inventar razão social, CNPJ, endereço ou e-mail: campos `[PREENCHER: ...]`, listados no `PROGRESSO.md`.
- Links no cadastro ("Ao criar a conta, você concorda com...") e no rodapé. Gravar a aceitação (data e versão dos termos).
- Testes: páginas abrem nos dois idiomas, links no cadastro, aceitação gravada.
- Subetapas: 20a páginas públicas (pt_BR/es) com troca de idioma, rodapé e cookies, campos [PREENCHER];
  20b links no cadastro e no "Complete seu cadastro" e aceitação gravada (data e versão).

## Etapa 21 — Direitos do titular (GDPR e LGPD)

- "Baixar meus dados": o dono da conta baixa os dados da organização (arquivo simples, ex. JSON ou planilha).
- "Apagar minha conta": pedido com confirmação clara em linguagem simples; apaga ou anonimiza os dados da organização
  depois de cancelar a assinatura no Stripe. (Diferente da pausa por falta de pagamento, que nunca apaga nada.)
- Ação registrada no log de auditoria; admin vê os pedidos.
- Testes: exportação só traz dados da própria organização, exclusão apaga só a própria organização, assinatura cancelada
  (Stripe simulado), log gravado.
- Subetapas: 21a "Baixar meus dados" (JSON + auditoria); 21b "Apagar minha conta" (confirmação, cancelar no Stripe,
  apagar a organização, auditoria); 21c admin vê os pedidos.

## Etapa 22 — Landing page: estrutura, textos e SEO

- Rotas `/` (português) e `/es` (espanhol). Quem já está logado continua indo ao painel como hoje (conferir a rota atual).
- Seções curtas: (1) frase forte + "Testar grátis por 14 dias"; (2) espaço da conversa de WhatsApp; (3) três benefícios
  com ícone, uma linha cada; (4) como funciona em 3 passos; (5) preço com 14 dias grátis na moeda da página
  (`/es`: mostrar US$ 14 e € 14 conforme o país escolhido, ou um seletor de país simples); (6) botão final.
- `hreflang`, título, descrição e Open Graph em cada idioma; `sitemap.xml` com as duas versões (sem o admin);
  `robots.txt`. Seletor de idioma discreto e links legais no rodapé.
- Testes: as duas versões abrem, `hreflang` e meta presentes, sitemap sem admin, preço certo por idioma.

## Etapa 23 — Landing page: animações e polimento no celular

- Animação da conversa de WhatsApp com o assistente respondendo sozinho; 3 passos animados; animações ao rolar a página.
  Só CSS e Alpine.js (já vem com o Livewire), respeitando `prefers-reduced-motion`. Nenhuma biblioteca nova.
- Mobile primeiro: verificar em 390 px e 1440 px nas duas versões. Carregar rápido, imagens otimizadas (SVG/WebP),
  sem travar no celular.
- Testes: a página continua renderizando; o texto da animação vem das traduções.

## Etapa 24 — Revisão final

- Suíte completa, `npm run build`, verificação visual nos dois idiomas das telas principais (painel, Meu plano, landing,
  páginas legais).
- Rodar o teste de chaves faltando e procurar texto fixo em português que sobrou nas views (`grep` por acentos fora de `__()`).
- Consolidar no `PROGRESSO.md` a lista de pendências para o lançamento: chaves e Price IDs do Stripe, webhook cadastrado
  no Stripe, templates em espanhol aprovados na Meta, campos `[PREENCHER]`, revisão jurídica por país, revisão do
  espanhol por um nativo (incluindo diferenças entre Espanha e América Latina), IVA na Espanha, extensão `intl` no
  servidor, plano maior para quem passa do limite, cupons de lançamento (se quiser) criados no admin.
