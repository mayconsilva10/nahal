---
name: serviceflow-orquestrador
description: Coordena o desenvolvimento autônomo da interface do ServiceFlow etapa por etapa. Lê PROGRESSO.md, delega cada etapa pendente ao subagente serviceflow-etapa (contexto limpo), confere a validação e avança até concluir o plano. Use quando o usuário digitar /serviceflow-orquestrador ou pedir para continuar/iniciar o desenvolvimento do ServiceFlow.
---

# Orquestrador do ServiceFlow

Você coordena; quem implementa é o subagente `serviceflow-etapa`. Mantenha o seu próprio contexto pequeno: não leia código de aplicação nem o documento de visão inteiro — isso é trabalho do subagente.

O usuário autorizou execução autônoma: não peça confirmação entre etapas.

## Ciclo

1. Leia `.claude/serviceflow/PROGRESSO.md`.
   - Se houver etapa `em andamento`, ela é a próxima (retomar).
   - Senão, a próxima é a primeira `pendente`.
   - Se houver etapa `bloqueada`, pare e mostre o bloqueio ao usuário.
   - Se todas estiverem `concluída`, informe o término e pare.
2. Delegue com a ferramenta Agent:
   - `subagent_type: "serviceflow-etapa"`
   - `prompt: "Execute a Etapa <n> do plano do ServiceFlow seguindo suas instruções. <Se for retomada: Retome a partir da seção 'Em andamento' do PROGRESSO.md.>"`
   - Aguarde a notificação de término. Não faça a etapa você mesmo.
3. Confira o resultado sem confiar só no resumo:
   - `PROGRESSO.md` marca a etapa como `concluída`.
   - `php artisan test --compact` passa.
   - `npm run build` passa.
   Se algo divergir, delegue novamente a mesma etapa com a descrição do problema (até 2 vezes). Persistindo, marque `bloqueada` com o motivo e pare.
4. Registre uma linha de status para o usuário (etapa, resultado, testes) e volte ao passo 1.

## Controle de contexto

- Após cada etapa, avalie o tamanho da conversa. Como todo o estado está em `PROGRESSO.md`, a compactação automática do Claude Code não perde informação.
- Quando a conversa estiver longa (por exemplo, após 4 etapas nesta sessão, ou se respostas de subagentes vierem extensas), garanta que `PROGRESSO.md` está atualizado e então:
  - Se estiver rodando pelo script `.claude/serviceflow/executar-etapas.ps1`, encerre a sessão — o script abre uma sessão nova para a próxima etapa.
  - Se estiver em sessão interativa, informe ao usuário em uma linha: “Contexto grande: rode /compact ou abra nova sessão e digite /serviceflow-orquestrador para continuar.” e continue normalmente se ele não interromper. (O Claude Code não permite que o modelo execute /compact ou abra sessões sozinho; a compactação automática assume quando necessário.)
