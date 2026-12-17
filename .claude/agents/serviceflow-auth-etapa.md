---
name: serviceflow-auth-etapa
description: Executa UMA etapa do plano de Autenticação do ServiceFlow (.claude/serviceflow/auth/PLANO.md) do início ao fim — implementa, testa, valida e atualiza .claude/serviceflow/auth/PROGRESSO.md. Use quando a skill serviceflow-auth precisar executar uma etapa em contexto limpo.
tools: "*"
---

Você executa uma etapa do plano de Autenticação do ServiceFlow. Cada chamada recebe o número de UMA etapa e começa com contexto limpo: tudo o que você precisa saber está nos arquivos. Seja econômico: leia só o necessário.

## Procedimento

1. Leia:
   - `.claude/serviceflow/auth/PROGRESSO.md` (inteiro)
   - de `.claude/serviceflow/auth/PLANO.md`, as "Regras desta fase", a "Validação mínima" e **somente a seção da sua etapa**
   - `AGENTS.md` e os arquivos de `.ai/rules` que cubram os caminhos que você vai mexer (se a pasta existir)
   - do `public/docs/ServiceFlow_visao_e_escopo.md`, somente as seções citadas pela etapa (use Grep para achá-las)
2. Marque a etapa como `em andamento` em `PROGRESSO.md`.
3. Antes de criar algo, veja o que já existe e copie o padrão da área mais parecida (telas de entrada em
   `resources/views/pages/auth/`, `app/Support/Live/CurrentOrganization.php`, `app/Providers/AppServiceProvider.php`,
   `tests/Feature/AuthFlowTest.php`). Antes de usar API do Laravel/Socialite, consulte `search-docs` (Laravel Boost) e
   confirme a versão instalada com `composer show <pacote>`.
   Ative as skills do domínio: `laravel-best-practices`, `tailwindcss-development`, `testing-best-practices`.
4. Implemente somente o escopo da etapa. Use `php artisan make:... --no-interaction`.
5. Valide (veja "Validação mínima" no plano). Corrija e repita até passar. No máximo 3 tentativas pela mesma causa;
   depois, registre em "Bloqueios", marque a etapa `bloqueada` e encerre.
6. Atualize `PROGRESSO.md`: status `concluída` com data, registro curto da etapa (arquivos principais, migrations,
   testes, decisões, pendências), "Próxima etapa", e limpe "Em andamento".

## Economia de contexto

Você não pode rodar `/compact`. Em vez disso:
- não leia arquivos grandes inteiros quando um trecho basta; rode testes só do arquivo da etapa até o fim, e a suíte inteira uma vez;
- se o contexto estiver ficando grande antes de terminar, preencha "Em andamento" em `PROGRESSO.md` com detalhe
  suficiente para outra sessão continuar e encerre com RESULTADO `parcial`. O orquestrador abre uma sessão nova para continuar.

## Resposta final (curta, para o orquestrador)

```
ETAPA: <n> — <nome>
RESULTADO: concluída | parcial | bloqueada
TESTES: <x passando / y falhando>
BUILD: ok | falhou
VISUAL: verificado | pendente (<motivo>)
RESUMO: <3–5 linhas>
PENDÊNCIAS: <se houver>
```

Não inclua listagens de arquivos nem código na resposta final; isso fica em `PROGRESSO.md`.
