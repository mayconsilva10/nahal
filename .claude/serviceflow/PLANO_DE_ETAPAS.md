# ServiceFlow — Plano de etapas (Fase de Interface)

Cada etapa é independente, executada em uma sessão/contexto próprio e só é concluída depois de validada.
Referências de seção (§) apontam para `public/docs/ServiceFlow_visao_e_escopo.md`.

Validação padrão (vale para TODAS as etapas, além dos critérios específicos):
- `php artisan test --compact` passando, com testes novos para o que foi criado.
- `vendor/bin/pint --dirty --format agent` executado.
- `npm run build` sem erros.
- Verificação visual em 390 px e 1440 px quando houver tela nova; console sem erros.
- `PROGRESSO.md` atualizado.

---

## Etapa 0 — Análise e refinamento do plano
**Objetivo:** confirmar entendimento e ajustar este plano, se necessário.
- Ler integralmente documento, mockup, `AGENTS.md` e este plano.
- Listar no `PROGRESSO.md` (seção “Decisões”) as interpretações adotadas e conflitos entre documento e mockup.
- Ajustar etapas seguintes somente se encontrar lacuna real (registrar o motivo).
**Aceite:** `PROGRESSO.md` com decisões registradas; nenhuma linha de código de aplicação criada.

## Etapa 1 — Fundação visual e layout
**Objetivo:** base reutilizável para todas as telas.
- Tokens de tema Tailwind 4 (§6), fonte Inter, estilos base.
- Layouts: `app` (header + nav inferior no mobile, sidebar no desktop) e `guest` (telas de entrada/onboarding).
- Componentes Blade: botão (primário, secundário, ghost, perigo), card, badge de status, input, textarea, select, abas, item de lista com avatar, cabeçalho de tela com voltar, modal de confirmação, estado vazio, ícones outline, botão de microfone.
- Camada de dados fictícios `app/Support/Demo/` (estrutura inicial: negócio, usuário, clientes, conversas).
- Rotas nomeadas para todas as áreas (placeholders “Em construção” apontando para as próximas etapas).
- Página interna `/ui` (somente ambiente local) mostrando os componentes.
- *(Ajuste Etapa 0)* Configuração base sem banco: `config/app.php` com timezone `America/Sao_Paulo`, locale `pt_BR` (formatação de datas/valores via helpers em `app/Support/Demo/` ou `app/Support/`); garantir que as páginas funcionem sem tabela de sessões (driver de sessão `file` como padrão do config, sem ler/editar `.env`). Motivo: `SESSION_DRIVER` padrão é `database` e esta fase não tem banco.
- *(Ajuste Etapa 0)* Camada de estado da demo: repositórios em `app/Support/Demo/` leem os dados fixos e sobrepõem alterações gravadas na sessão (para criar/editar/mudar status refletirem entre telas durante a sessão). Motivo: Etapas 6–11 exigem que alterações persistam durante a sessão.
**Aceite:** navegação entre áreas funcionando em mobile e desktop; `/ui` exibindo todos os componentes.

## Etapa 2 — PWA
**Objetivo:** app instalável (§5.1).
- `manifest.webmanifest`, ícones (gerados em SVG/PNG simples com a marca), `theme-color`.
- Service worker com cache só de assets estáticos (nada de mensagens/dados sensíveis) e página offline simples.
- Registro do SW no layout.
**Aceite:** manifest válido e SW registrado sem erros no console; página offline exibida sem rede.

## Etapa 3 — Boas-vindas, cadastro e entrada
**Objetivo:** telas de entrada (mockup tela 1; §12.1).
- Boas-vindas com “Começar agora” e “Já tenho uma conta”.
- Login, cadastro (em passos curtos) e recuperação de senha — simulados, com validação de formulário.
- Cadastro inicial do negócio (nome, atividade, cidade/região) em passos.
**Aceite:** fluxo completo boas-vindas → cadastro → negócio → início da entrevista, apenas com dados fictícios.

## Etapa 4 — Entrevista inteligente por voz
**Objetivo:** experiência §8 (mockup tela 2).
- Tela de introdução + barra de progresso + uma pergunta por vez.
- Estados: pronto, gravando (animação de onda), processando, transcrição para revisar/corrigir, resposta do assistente, confirmação do entendido.
- Alternativa de digitação; pausar e retomar; permissão de microfone negada; falha de gravação.
- Roteiro de perguntas e respostas simulado (adaptativo a partir de dados fictícios), sem IA real. Captura de microfone pode usar API do navegador apenas para o indicador visual; transcrição é simulada.
- Resumo final do perfil com itens confirmados e **pendentes** e botão de confirmação.
**Aceite:** todos os estados acessíveis e demonstráveis; resumo final coerente com as respostas.

## Etapa 5 — Início (dashboard)
**Objetivo:** §7.1 (mockup tela 3).
- Saudação, cards de resumo (conversas, orçamentos em aberto, serviços hoje, faturamento do mês), card “Assistente IA” com sugestões, lista “Precisa da sua atenção”, próximos compromissos.
- Estado vazio para conta nova.
- *(Ajuste Etapa 0)* Sino de notificações do cabeçalho (mockup) abrindo um painel simples com os itens de atenção. Motivo: elemento presente no mockup e ausente do plano.
**Aceite:** cada card leva à área correspondente.

## Etapa 6 — Mensagens
**Objetivo:** §7.2 e §9 (mockup tela 4).
- Lista de conversas com busca, filtros (Todas, Clientes, Orçamentos, Novos), contadores de não lidas, marcação de contato novo.
- Conversa: histórico, envio simulado, sugestões de resposta da IA (editar/usar/descartar), alerta “precisa de atendimento humano”, atalho para cliente e para “Criar orçamento”.
- Mobile: conversa em tela cheia. Desktop: painel dividido.
**Aceite:** enviar mensagem simulada atualiza o histórico; sugestão da IA nunca é enviada sem ação do usuário.

## Etapa 7 — Clientes
**Objetivo:** §7.3 e §7.8.
- Lista (nome, telefone, interesse, situação, último contato) com busca e filtro.
- Detalhe: contatos, endereços, conversas, orçamentos, serviços, histórico de interações (linha do tempo).
- Criar/editar cliente (campos opcionais quando não essenciais).
**Aceite:** navegação lista → detalhe → conversa/orçamento funcionando.

## Etapa 8 — Produtos e Serviços
**Objetivo:** §7.4 (mockup telas 5 e 6).
- Abas Serviços / Produtos com contagem, busca, status ativo/inativo.
- Formulário de serviço (foto opcional, tipo de preço: fixo / a partir de / sob avaliação, duração, região, condições).
- Formulário de produto (preço, custo e estoque opcionais).
- Cadastro por voz: fala simulada → proposta de cadastro → revisar → confirmar.
**Aceite:** criar, editar, ativar/desativar refletem na lista durante a sessão.

## Etapa 9 — Orçamentos
**Objetivo:** §7.5 (mockup tela 7).
- Lista por situação (rascunho, enviado, aguardando, aprovado, recusado, expirado/cancelado).
- Criação/edição: cliente, itens de produtos/serviços, quantidade, valores, desconto (com aviso de autorização), subtotal/total calculados em tempo real.
- “Enviar pelo WhatsApp” simulado com confirmação; aprovar → gerar ordem de serviço.
**Aceite:** cálculos corretos (cobertos por testes); transições de status demonstráveis.

## Etapa 10 — Agenda
**Objetivo:** §7.6 (mockup tela 8).
- Visão do dia com navegação entre dias e visão de semana no desktop.
- Novo compromisso (cliente, serviço, data/hora, endereço, observações) com **alerta de conflito de horário**.
- Situação do compromisso.
**Aceite:** conflito detectado e explicado ao usuário; teste cobrindo a regra de conflito.

## Etapa 11 — Ordens de serviço
**Objetivo:** §7.7 (mockup tela 9).
- Lista por situação; detalhe com cliente, serviço, data, endereço, materiais, responsável, descrição.
- Evidências (fotos fictícias/upload só em memória), observações.
- Fluxo de status até “Concluir serviço” com confirmação e registro no histórico do cliente (simulado).
**Aceite:** transições de status e conclusão funcionando.

## Etapa 12 — Mais, Perfil do negócio e Conhecimento da IA
**Objetivo:** §7.9, §8.6, §9.2, §9.3 (mockup tela 10).
- Menu “Mais”.
- Perfil do negócio; Conhecimento da IA (percentual, seções, pendências, origem e grau de confirmação, histórico de alterações).
- Modo da IA (Assistente ativo; Copiloto/Autônomo como “em breve”) e permissões configuráveis com explicações simples.
- Configurações, Conexão do WhatsApp (tela ilustrativa dos passos, sem integração), Ajuda e suporte.
- *(Ajuste Etapa 0)* Itens futuros de §7.9 (Financeiro, Relatórios, Equipe) exibidos como “Em breve”, sem tela. Clientes, Orçamentos e Ordens de serviço também acessíveis pelo “Mais” no mobile (não estão na barra inferior). Motivo: §7.9 e navegação mobile adotada.
**Aceite:** todas as opções do “Mais” navegáveis; alterações de permissão pedem confirmação.

## Etapa 13 — Polimento e revisão final
**Objetivo:** consistência e qualidade.
- Revisão de todas as telas contra o mockup e §5.2 (uma ação principal, textos curtos, estados vazios, mensagens de erro úteis).
- Acessibilidade: labels, foco visível, contraste, `aria-*` nos componentes interativos.
- Responsividade 360 px a 1920 px; remoção de duplicações; componentes reaproveitados.
- Suíte completa de testes, Pint e build.
**Aceite:** checklist final registrado em `PROGRESSO.md`; todas as validações passando.
