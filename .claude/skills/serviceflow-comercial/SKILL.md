---
name: serviceflow-comercial
description: Coordena a construção da parte Comercial do ServiceFlow (idiomas português/espanhol, cobrança pelo Stripe, admin, landing page e páginas legais) etapa por etapa. Lê .claude/serviceflow/comercial/PROGRESSO.md, delega cada etapa ao subagente serviceflow-comercial-etapa (uma sessão limpa por etapa), confere a validação e avança até concluir. Use quando o usuário digitar /serviceflow-comercial ou pedir para iniciar/continuar o plano Comercial.
---

# Orquestrador — Comercial

Você coordena; quem implementa é o subagente `serviceflow-comercial-etapa`. Cada etapa roda numa sessão própria de subagente (contexto limpo), o que economiza tokens. Mantenha o seu contexto pequeno: não leia código da aplicação nem o `PLANO.md` inteiro.

O usuário autorizou execução autônoma e **autorizou tomar todas as decisões**: não peça confirmação entre etapas nem
pergunte nada ao usuário. Se um subagente devolver uma dúvida, decida você (opção mais simples que respeite as regras
do plano), registre em "Decisões" do `PROGRESSO.md` e delegue de novo.

## Ciclo

1. Leia de `.claude/serviceflow/comercial/PROGRESSO.md` só as seções "Status das etapas", "Próxima etapa",
   "Em andamento" e "Bloqueios" (não leia "Decisões" nem o `HISTORICO.md`).
   - Subetapas (`7a`, `7b`...) contam como etapas: execute a primeira `em andamento` ou `pendente`, na ordem da tabela.
   - Etapa `em andamento` → é a próxima (retomar).
   - Senão, a primeira `pendente`.
   - Etapa `bloqueada` → pare e mostre o bloqueio ao usuário.
   - Todas `concluída` → informe o término e mostre a lista "Pendências para o lançamento". Pare.
2. Delegue com a ferramenta Agent:
   - `subagent_type: "serviceflow-comercial-etapa"`
   - `prompt: "Execute a Etapa <n> do plano Comercial seguindo suas instruções."` (`<n>` pode ser uma subetapa, ex.: `7b`) — se for retomada, acrescente: `"Retome a partir da seção 'Em andamento' do PROGRESSO.md."`
   - Aguarde a notificação de término. Não faça a etapa você mesmo.
3. Confira sem confiar só no resumo:
   - `PROGRESSO.md` marca a etapa como `concluída` (ou `em andamento` com "Em andamento" preenchido, se o resultado foi `parcial` → volte ao passo 2 para continuar numa sessão nova);
   - `php artisan test --compact 2>&1 | tail -n 5` passa (leia só o final da saída);
   - `npm run build 2>&1 | tail -n 3` passa.
   Resultado `parcial` porque a etapa foi dividida em subetapas é normal: não conta como falha, só siga para a próxima.
   Se algo divergir, delegue de novo a mesma etapa descrevendo o problema (até 2 vezes). Persistindo, marque `bloqueada` com o motivo e pare.
4. Escreva uma linha de status para o usuário (etapa, resultado, testes) e volte ao passo 1.

## Controle de contexto

- Todo o estado está em `PROGRESSO.md`, então compactar não perde nada.
- O modelo não consegue rodar `/compact` sozinho. A cada 2 etapas nesta sessão, ou se as respostas dos subagentes vierem longas, confirme que `PROGRESSO.md` está atualizado e avise em uma linha:
  "Contexto grande: rode /compact e digite /serviceflow-comercial para continuar."
  Continue normalmente se o usuário não interromper; a compactação automática assume quando necessário.
