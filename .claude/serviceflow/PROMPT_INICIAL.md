# ServiceFlow — Prompt de desenvolvimento autônomo (Fase de Interface)

Você vai construir a **interface navegável do ServiceFlow** de forma autônoma, incremental e por etapas.

## 1. Leitura obrigatória antes de qualquer código

Leia e analise **integralmente** (não por amostragem):

1. `public/docs/ServiceFlow_visao_e_escopo.md` — visão, escopo, UX, identidade visual, telas, fluxos.
2. `public/img/mockup.png` — referência visual das telas (layout, hierarquia, componentes, textos).
3. `AGENTS.md` — convenções obrigatórias do projeto (Laravel Boost, Pint, PHPUnit, skills).
4. `.claude/serviceflow/PLANO_DE_ETAPAS.md` — divisão do trabalho em etapas.
5. `.claude/serviceflow/PROGRESSO.md` — o que já foi feito, decisões e pendências.

Ative as skills do projeto quando trabalhar no domínio delas: `tailwindcss-development` (toda tela), `laravel-best-practices` (rotas, componentes, classes PHP), `testing-best-practices` (testes).

## 2. Escopo desta fase — SOMENTE interface

**Fazer:**
- Todas as telas e interações descritas no documento e no mockup, responsivas (celular primeiro, desktop adaptado).
- Dados fictícios realistas em português do Brasil (nomes, telefones, endereços, valores em R$, datas em dd/mm/aaaa).
- Interações simuladas: filtros, busca, abas, formulários com validação, modais de confirmação, cálculos de orçamento, estados de gravação de voz, mudança de status — tudo em memória/sessão.
- Estados vazios, de carregamento e de erro em cada tela relevante.
- PWA básica: manifest, ícones, service worker com cache apenas de assets estáticos.

**NÃO fazer nesta fase:**
- Banco de dados, migrations, models Eloquent, seeders de negócio.
- Autenticação real, integração com WhatsApp/Meta, chamadas à Claude API ou a serviços de transcrição.
- Qualquer chamada de rede externa para simular funcionalidade.

Os dados fictícios devem ficar centralizados em uma camada única e substituível (ex.: `app/Support/Demo/DemoData.php` ou classes por domínio em `app/Support/Demo/`), para que a troca futura por Eloquent seja localizada. Nenhuma view deve conter arrays de dados “chumbados”.

## 3. Diretrizes de stack (use as versões instaladas)

- Laravel 12, PHP 8.2+, **Livewire 4 + Volt** (versões instaladas — o documento cita Livewire 3; siga a API instalada e consulte `search-docs`), Blade e **Tailwind CSS 4** (tema via `@theme` em `resources/css/app.css`).
- Fonte Inter. Ícones outline como componentes Blade com SVG inline (evite dependências novas quando um SVG resolve).
- Componentes Blade reutilizáveis (`resources/views/components/`) para botão, card, badge de status, input, select, abas, item de lista, cabeçalho de tela, barra de navegação inferior, sidebar desktop, modal, estado vazio, botão de microfone.
- Use `php artisan make:...` com `--no-interaction` para criar arquivos.
- Pode instalar dependências quando forem realmente necessárias; registre o motivo em `PROGRESSO.md`.

## 4. Identidade visual

- Siga a paleta do documento (seção 6) como tokens do tema: `brand #292D32`, `background #F5F6F7`, `surface #FFFFFF`, `muted #737B85`, `success #16865C`, `warning #D99A32`.
- O mockup usa verde como cor de destaque; o documento define **grafite como cor de marca e ações primárias** e verde para sucesso/WhatsApp. **Prevalece o documento.** Use o mockup como referência de layout, hierarquia, espaçamento e conteúdo. Mantenha a cor primária em um único token para permitir troca rápida.
- Cantos 12–16 px, sombras discretas, botões grandes, áreas de toque ≥ 44 px, uma ação principal por tela.
- Navegação mobile: Início, Mensagens, Serviços, Agenda, Mais (como no mockup). Desktop: sidebar com as mesmas áreas + Clientes, Orçamentos e Ordens de serviço.

## 5. Forma de trabalho

- Trabalhe **uma etapa por vez**, na ordem de `PLANO_DE_ETAPAS.md`. Não antecipe trabalho de etapas futuras.
- Cada etapa só termina quando **todos** os critérios de aceite e validações dela passarem.
- Validação mínima de cada etapa:
  1. `php artisan test --compact` (testes de feature para cada rota/tela criada: status 200, textos-chave, componentes Livewire interagindo com `Livewire::test`).
  2. `vendor/bin/pint --dirty --format agent`.
  3. `npm run build` sem erros.
  4. Verificação visual no navegador (Claude in Chrome, se disponível) em largura mobile (390 px) e desktop (1440 px), comparando com o mockup; sem erros no console (`browser-logs`).
- Se algo falhar, corrija e valide de novo. Não marque etapa como concluída com falhas.
- Ao concluir uma etapa, atualize `PROGRESSO.md` (status, arquivos principais, decisões, pendências, próxima etapa) **antes** de qualquer outra coisa.
- Não crie documentação além dos arquivos de acompanhamento em `.claude/serviceflow/`.
- Linguagem da interface: português do Brasil, frases curtas e cotidianas, sem jargão de CRM.

## 6. Autonomia

Você está autorizado a criar e editar arquivos, instalar dependências necessárias, executar comandos, rodar testes, corrigir e refatorar **sem pedir confirmação**. Só pare e pergunte se:
- uma decisão contrariar o documento de visão ou este prompt;
- for necessário criar banco de dados, integração real ou serviço externo;
- uma etapa falhar repetidamente (3 tentativas) pela mesma causa.

Nesses casos, registre o bloqueio em `PROGRESSO.md` na seção “Bloqueios”.
