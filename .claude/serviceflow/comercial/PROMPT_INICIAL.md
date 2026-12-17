# ServiceFlow — Plano Comercial: idiomas, cobrança, admin, landing page e páginas legais

## Sua tarefa

Crie um plano para ser executado automaticamente por um agente, etapa por etapa, com cada
etapa numa sessão própria para economizar tokens. Siga exatamente a estrutura que o projeto
já usa no plano de Financeiro (copie o formato desses arquivos):

- `.claude/serviceflow/gestao/PLANO.md` → crie `.claude/serviceflow/comercial/PLANO.md`
- `.claude/serviceflow/gestao/PROGRESSO.md` → crie `.claude/serviceflow/comercial/PROGRESSO.md`
- `.claude/skills/serviceflow-gestao/SKILL.md` → crie `.claude/skills/serviceflow-comercial/SKILL.md`
  (coordenador, chamado por `/serviceflow-comercial`)
- `.claude/agents/serviceflow-gestao-etapa.md` → crie `.claude/agents/serviceflow-comercial-etapa.md`
  (executa UMA etapa em contexto limpo)

Só crie esses arquivos. Não implemente nenhuma etapa agora.

Antes de criar os arquivos, verifique se ainda há algum `[DECIDIR]` neste prompt. Se houver,
pergunte ao usuário antes de continuar.

### Execução autônoma e economia de tokens

- O usuário autorizou execução autônoma: não pedir confirmação entre etapas.
- Cada etapa roda num subagente novo (contexto limpo). Todo o estado fica em `PROGRESSO.md`,
  então compactar ou abrir uma sessão nova não perde nada.
- Nenhum agente consegue rodar `/compact` sozinho. Por isso, o coordenador deve, a cada
  2 etapas (ou quando as respostas dos subagentes vierem longas), confirmar que
  `PROGRESSO.md` está atualizado e avisar em uma linha:
  "Contexto grande: rode /compact e digite /serviceflow-comercial para continuar."
- Se o contexto do subagente crescer demais, ele preenche "Em andamento" no `PROGRESSO.md`
  e encerra com resultado `parcial`. O coordenador abre uma sessão nova para continuar.
- O subagente lê só o necessário: `PROGRESSO.md`, as regras gerais e a seção da sua etapa
  no `PLANO.md`, `AGENTS.md` e as regras de `.ai/rules` que cubram os arquivos da etapa.
- Etapas pequenas: cada uma deve caber numa sessão (uma área, uma tela ou uma integração).

## Contexto do produto

O ServiceFlow é um assistente de WhatsApp para pequenos prestadores de serviço (técnicos,
advogados, instaladores, autônomos). Hoje atende o Brasil e será vendido também em países
de língua espanhola. O sistema é feito em Laravel 12, PHP 8.2, Livewire 3 (páginas Volt de
arquivo único em `resources/views/pages/`) e Tailwind, com PHPUnit nos testes. O projeto
não usa git. Hoje todos os textos estão em português, fixos nas telas, e não existe
cobrança dos assinantes.

## Regras gerais (valem em todas as etapas)

- **Usuários com pouca familiaridade com tecnologia:** telas que uma criança de 8 anos
  entenda, frases curtas, uma ação principal por tela, botões grandes, sem termos técnicos
  (nada de "assinatura recorrente", "webhook", "checkout" na interface).
- **Foco só no WhatsApp:** nada de outros canais.
- **Usuário real nunca vê dados de demonstração.** Sem dados, mostrar um estado vazio com
  um botão de ação.
- **Multi-tenant:** tudo por `organization_id`, com testes provando o isolamento.
- **Nenhum texto fixo nas telas:** todo texto novo já nasce com `__()` e tradução nos dois idiomas.
- Seguir `AGENTS.md` e `.ai/rules`. Copiar o padrão das áreas existentes
  (repositórios Demo e Live, componentes de `resources/views/components/`).
- Use `php artisan make:... --no-interaction` para criar arquivos.
- Dependência nova autorizada: `laravel/cashier` (Stripe). Qualquer outra precisa de aprovação.

## Modelo comercial decidido

- **Plano único,** tudo incluso: assistente no WhatsApp, orçamentos, agenda e financeiro.
  - Brasil: R$ 69 por mês.
  - Países de língua espanhola: [DECIDIR: ex. US$ 14 por mês, ou valor em moeda local por país].
- **Limite:** 300 conversas por mês atendidas pelo assistente.
  - Aviso ao chegar em 80%.
  - Passou do limite: continua funcionando até o fim do mês e sugere um plano maior no mês
    seguinte. Nunca cortar o atendimento de repente.
- **Teste grátis:** 14 dias, sem cartão, a partir da criação da conta. Aviso no 10º dia:
  "Faltam 4 dias. Gostou? Continue por R$ 69/mês." (no idioma e na moeda do cliente).
- **Preço de fundador:** os 20 primeiros clientes pagantes pagam R$ 39 por mês (ou o
  equivalente na moeda deles) para sempre. O preço fica gravado na conta e não muda se o
  preço geral mudar.

### Custos que justificam os limites

- IA (Gemini): fração de centavo por mensagem. Estimativa de R$ 15 a 30 por cliente no
  limite de 300 conversas.
- Templates do WhatsApp (mensagens fora da janela de 24h): poucos centavos cada, cerca de
  R$ 5 por mês. O preço varia por país na tabela da Meta.
- São estimativas. Registrar o consumo real por organização (chamadas de IA e templates
  enviados) para confirmar a margem antes do lançamento.

## Internacionalização (português e espanhol)

### Objetivo

Vender o ServiceFlow em países de língua espanhola onde o WhatsApp Business domina
(México, Colômbia, Argentina, Chile, Peru e outros da América Latina).
Primeiros países: [DECIDIR: ex. México e Colômbia].
Idiomas no lançamento: português do Brasil (`pt_BR`) e espanhol latino neutro (`es`),
tratando o usuário por "tú". A estrutura deve permitir adicionar outros idiomas depois só
criando os arquivos de tradução.

### Regras

- **Traduções:** arquivos em `lang/` (`lang/pt_BR.json`, `lang/es.json` e arquivos PHP por
  área quando fizer sentido).
- **Dois idiomas separados:**
  - **Idioma da interface (por usuário):** o que o prestador vê no painel. Detectar pelo
    navegador no cadastro e permitir trocar no perfil.
  - **Idioma do assistente (por organização):** em que idioma a IA conversa com os clientes
    no WhatsApp. Por padrão é o mesmo da interface, mas pode ser diferente.
- **País da organização:** escolhido no cadastro. Define moeda, código de telefone padrão,
  fuso horário e preço.
- **Moeda e formatos:**
  - moeda da organização (BRL, MXN, COP, ARS, CLP, PEN ou USD), nunca fixa em "R$";
  - valores formatados com `NumberFormatter` (extensão intl) conforme o país;
  - datas no formato do idioma, com mês por extenso traduzido;
  - fuso horário da organização em agenda e lembretes.
- **Telefones:** não assumir +55. Validar e formatar números com o código do país.
- **IA (Gemini):**
  - Todo prompt deve exigir a resposta no idioma do assistente da organização. Isso vale
    para entrevista, perguntas adaptadas ao ramo, sugestões de resposta, triagem,
    orçamentos e o "Ensinar a IA".
  - As 10 perguntas padrão da entrevista e a pergunta final ("Regras da casa") precisam ter
    versão em espanhol.
  - A transcrição de áudio deve aceitar o idioma da organização.
- **Templates do WhatsApp:** cada template é registrado na Meta por idioma. Criar as versões
  em espanhol dos templates de lançamento, com o código de idioma `es`, e enviar sempre no
  idioma do assistente da organização.
- **Mensagens automáticas:** e-mails, notificações e avisos de cobrança no idioma do usuário.
- **Revisão do espanhol:** traduzir com naturalidade, não palavra por palavra. Usar termos do
  dia a dia do prestador latino (ex.: "presupuesto" para orçamento, "agenda", "cobrar").
  Registrar como pendência a revisão por um falante nativo antes do lançamento.
- **Testes:**
  - um teste que falha se uma chave existir em um idioma e faltar no outro;
  - testes de formatação de moeda e data por país;
  - um teste garantindo que o prompt da IA pede o idioma da organização;
  - as telas principais renderizadas em espanhol sem nenhum texto em português.

## Pagamentos via Stripe

- Usar Laravel Cashier (Stripe).
- Assinatura mensal no cartão pelo Stripe Checkout. Troca de cartão e cancelamento pelo
  portal do cliente do Stripe (Customer Portal). Checkout, portal e e-mails no idioma do
  cliente.
- Um Price por moeda, definido em `config`, nunca no código. O preço de fundador é um Price
  separado, também por moeda.
- Pix: só para o Brasil. Verificar se a conta Stripe permite Pix em cobranças mensais. Se não
  permitir de forma automática, registrar em "Decisões" e deixar só o cartão no lançamento.
- Confirmar pagamentos só pelos webhooks do Stripe, com verificação da assinatura do webhook.
  Nunca confiar no retorno do navegador.
- Guardar o histórico de cada cobrança (valor, moeda, forma, data e situação).
- Contador de conversas por organização, zerado no início de cada ciclo.
- Chaves só no `.env` (`STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`) e no
  `.env.example`, nunca no código.
- Testes sem chamar o Stripe de verdade (simular webhooks e respostas), cobrindo: início e
  fim do teste grátis, pagamento aprovado, pagamento recusado, limite atingido, reativação,
  preço de fundador e preço por moeda.

### Quando o teste acaba ou o pagamento falha

- O prestador continua entrando no painel e vendo todos os dados.
- O assistente para de responder no WhatsApp.
- Uma faixa clara no topo explica o motivo, com o botão "Pagar e reativar".
- Pagamento confirmado reativa na hora, sem precisar falar com suporte.
- Nunca apagar dados por falta de pagamento.

### Tela "Meu plano" (para o prestador)

Mostrar só isto, em linguagem simples:

- Situação: "Teste grátis — faltam X dias", "Ativo" ou "Pausado".
- Uso do mês: "120 de 300 conversas", com uma barra.
- Próximo vencimento e valor, na moeda do cliente.
- Um botão principal: "Assinar", "Pagar" ou "Trocar cartão".

## Página de admin (só para o dono do sistema)

- **Fora do Google:**
  - cabeçalho `X-Robots-Tag: noindex, nofollow` e meta `robots noindex` em todas as páginas
    do admin;
  - nenhum link para o admin na landing page, no sitemap ou no app;
  - caminho definido no `.env` (ex.: `ADMIN_PATH`).
  Não listar o caminho no `robots.txt`, porque isso revela o endereço.
- **Acesso:**
  - só usuários marcados como administradores (campo no usuário ou lista de e-mails no `.env`);
  - middleware próprio que responde 404 para quem não é admin, sem revelar que a página existe;
  - login com limite de tentativas.
- **Idioma:** o admin pode ficar só em português.
- **Clientes:** lista de organizações com busca, país, idioma, moeda, situação do plano, dias
  de teste, uso do mês e data de cadastro. Ações: estender o teste, pausar e reativar.
- **Pagamentos:** cobranças vindas do Stripe (valor, moeda, situação, data, cliente), total
  recebido no mês por moeda, falhas de pagamento e link para a cobrança no painel do Stripe.
- **Logs:**
  - erros do sistema (leitura do log do Laravel, com filtro por nível e data);
  - registro de ações críticas: quem fez, o quê e quando, incluindo as ações do admin;
  - falhas de webhooks (Stripe e WhatsApp).
- **Custos:** consumo de IA e templates do WhatsApp por organização no mês, para conferir a margem.
- Toda ação do admin fica registrada no log de auditoria.
- Testes: não-admin recebe 404, cabeçalho noindex presente, ações registradas.

## Landing page

- **Objetivo:** atrair o prestador a começar o teste grátis. Pouco texto, muitas animações.
- **Idiomas:** versões `/` (português) e `/es` (espanhol), com `hreflang` e seletor de idioma
  discreto no rodapé. Textos, animação da conversa e preço no idioma e na moeda da página.
- **Seções curtas:**
  1. Abertura com uma frase forte e o botão "Testar grátis por 14 dias".
  2. Animação de uma conversa de WhatsApp com o assistente respondendo um cliente sozinho.
  3. Três benefícios com ícone e no máximo uma linha cada (ex.: "Responde seus clientes na
     hora", "Faz o orçamento por você", "Organiza sua agenda").
  4. Como funciona em 3 passos animados: responder a entrevista, conectar o WhatsApp, pronto.
  5. Preço, com 14 dias grátis.
  6. Botão final de chamada.
- **Animações:** CSS e Alpine.js, que já vêm com o Livewire. Nenhuma biblioteca nova.
  Animações ao rolar a página, respeitando `prefers-reduced-motion`.
- **Mobile primeiro:** a maioria dos prestadores vai abrir pelo celular. Verificar em 390 px
  e 1440 px.
- **Desempenho:** carregar rápido, imagens otimizadas, sem travar no celular.
- **SEO:** a landing page é indexável, com título, descrição e Open Graph em cada idioma,
  `sitemap.xml` com as duas versões (sem o admin) e `robots.txt`.
- Rodapé com links para a Política de Privacidade e os Termos de Uso.

## Páginas de Política de Privacidade e Termos de Uso

- Em português e espanhol, linguagem simples.
- **Leis:** LGPD para o Brasil e as leis de proteção de dados dos países escolhidos (ex.:
  México, LFPDPPP; Colômbia, Lei 1581 de 2012; Argentina, Lei 25.326). Não vender para a
  Espanha ou outros países da União Europeia sem antes adequar à GDPR.
- **A política deve citar:** os dados coletados (cadastro, conversas do WhatsApp, dados dos
  clientes do prestador, pagamentos), a finalidade, quanto tempo são guardados, os direitos
  do titular e os serviços de terceiros que tratam os dados:
  - Meta (WhatsApp);
  - Google (Gemini, para a IA);
  - Stripe (pagamentos).
- **Os termos devem cobrir:** o teste grátis, a cobrança mensal, o cancelamento, o limite de
  conversas, o uso aceitável do WhatsApp e a responsabilidade do prestador pelas respostas
  aprovadas.
- Não inventar razão social, CNPJ, endereço ou e-mail. Usar campos marcados
  `[PREENCHER: ...]` e listar esses campos no `PROGRESSO.md`.
- No topo, colocar a data da última atualização.
- Links no cadastro ("Ao criar a conta, você concorda com...") e no rodapé.
- Registrar como pendência a revisão jurídica por país antes do lançamento.

## Ordem sugerida das etapas

1. Base de idiomas: `pt_BR` e `es`, idioma do usuário, idioma do assistente e país da
   organização (moeda, telefone, fuso), mais o teste de chaves faltando.
2. Tradução: autenticação, cadastro, menu e telas gerais.
3. Tradução: conversas, contatos e triagem.
4. Tradução: orçamentos, ordens de serviço e agenda.
5. Tradução: financeiro e relatórios.
6. Tradução: entrevista e "Ensinar a IA", com as perguntas padrão em espanhol.
7. IA no idioma da organização: todos os prompts do Gemini, mais a transcrição de áudio.
8. Moeda, datas e telefones formatados por país em todo o sistema.
9. Templates do WhatsApp em espanhol e envio no idioma certo.
10. Base de cobrança: Cashier, campos de plano, teste grátis de 14 dias e avisos.
11. Contador de conversas por mês e aviso de limite.
12. Assinatura pelo Stripe Checkout, webhooks, preço por moeda e preço de fundador.
13. Pausa do assistente quando o teste acaba ou o pagamento falha, e reativação.
14. Tela "Meu plano" e portal do cliente do Stripe.
15. Base do admin: acesso, noindex, 404 para não-admin e log de auditoria.
16. Admin: clientes.
17. Admin: pagamentos e custos.
18. Admin: logs.
19. Política de Privacidade e Termos de Uso em português e espanhol.
20. Landing page: estrutura, textos nos dois idiomas, `hreflang` e SEO.
21. Landing page: animações e polimento no celular.
22. Revisão final: suíte completa, build, verificação visual nos dois idiomas e lista de
    pendências para o lançamento (chaves do Stripe, campos `[PREENCHER]`, revisão jurídica
    por país e revisão do espanhol por um nativo).

## Validação mínima de cada etapa

1. Testes de feature do arquivo da etapa, depois a suíte inteira (`php artisan test --compact`).
2. `vendor/bin/pint --format agent <arquivos PHP alterados>` (sem git, `--dirty` não funciona).
3. `npm run build`.
4. Verificação visual em 390 px e 1440 px quando houver tela, nos dois idiomas quando a tela
   for traduzida (Claude in Chrome, se disponível; senão, registrar como pendente).
