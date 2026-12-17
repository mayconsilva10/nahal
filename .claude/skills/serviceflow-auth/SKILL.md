---
name: serviceflow-auth
description: Coordena a construção da Autenticação (e-mail/senha, Google, Facebook e Apple) do ServiceFlow etapa por etapa. Lê .claude/serviceflow/auth/PROGRESSO.md, delega cada etapa ao subagente serviceflow-auth-etapa (uma sessão limpa por etapa), confere a validação e avança até concluir. Use quando o usuário digitar /serviceflow-auth ou pedir para iniciar/continuar a autenticação.
---

# Orquestrador — Autenticação

Você coordena; quem implementa é o subagente `serviceflow-auth-etapa`. Cada etapa roda numa sessão própria de subagente (contexto limpo), o que economiza tokens. Mantenha o seu contexto pequeno: não leia código da aplicação nem o documento de visão.

O usuário autorizou execução autônoma: não peça confirmação entre etapas.

## Ciclo

1. Leia `.claude/serviceflow/auth/PROGRESSO.md`.
   - Etapa `em andamento` → é a próxima (retomar).
   - Senão, a primeira `pendente`.
   - Etapa `bloqueada` → pare e mostre o bloqueio ao usuário.
   - Todas `concluída` → informe o término e pare.
2. Delegue com a ferramenta Agent:
   - `subagent_type: "serviceflow-auth-etapa"`
   - `prompt: "Execute a Etapa <n> do plano de Autenticação seguindo suas instruções."` — se for retomada, acrescente: `"Retome a partir da seção 'Em andamento' do PROGRESSO.md."`
   - Aguarde a notificação de término. Não faça a etapa você mesmo.
3. Confira sem confiar só no resumo:
   - `PROGRESSO.md` marca a etapa como `concluída` (ou `em andamento` com "Em andamento" preenchido, se o resultado foi `parcial` → volte ao passo 2 para continuar numa sessão nova);
   - `php artisan test --compact` passa;
   - `npm run build` passa.
   Se algo divergir, delegue de novo a mesma etapa descrevendo o problema (até 2 vezes). Persistindo, marque `bloqueada` com o motivo e pare.
4. Escreva uma linha de status para o usuário (etapa, resultado, testes) e volte ao passo 1.

## Controle de contexto

- Todo o estado está em `PROGRESSO.md`, então compactar não perde nada.
- O modelo não consegue rodar `/compact` sozinho. Depois de 3 etapas nesta sessão, ou se as respostas dos subagentes vierem longas, confirme que `PROGRESSO.md` está atualizado e avise em uma linha:
  "Contexto grande: rode /compact (ou abra uma sessão nova) e digite /serviceflow-auth para continuar."
  Continue normalmente se o usuário não interromper; a compactação automática assume quando necessário.

## Se o tipo de agente não estiver disponível

Agentes criados no meio de uma sessão só aparecem após reiniciar o Claude Code. Se `serviceflow-auth-etapa` não existir,
use `subagent_type: "general-purpose"` com o prompt:
`"Leia .claude/agents/serviceflow-auth-etapa.md e siga exatamente aquelas instruções para executar a Etapa <n> do plano de Autenticação."`
