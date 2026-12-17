# ServiceFlow — Plano: Autenticação (e-mail/senha, Google, Facebook e Apple)

> Executado etapa por etapa pelo subagente `serviceflow-auth-etapa`, coordenado pela skill `/serviceflow-auth`.
> Estado em `.claude/serviceflow/auth/PROGRESSO.md`.

## Ponto de partida (2026-12-14)

- Entrada **simulada**: `app/Support/Demo/AccountRepository.php` só grava `signed_in` na sessão; telas em
  `resources/views/pages/auth/{login,register,forgot-password}.blade.php`; rotas `entrar`, `cadastro`, `senha.recuperar`, `boas-vindas`.
- `users` padrão do Laravel, **sem ligação** com `organizations`. Nenhuma rota usa middleware `auth`.
- `app/Support/Live/CurrentOrganization.php` escolhe a organização pelo primeiro WhatsApp conectado (modo real) e,
  sem isso (e nos testes), as telas usam os repositórios de demonstração (`bindLiveRepository` no `AppServiceProvider`).
- "iPhone" = **Entrar com Apple** (Sign in with Apple).

## Regras desta fase (obrigatórias em toda etapa)

1. **Dependências autorizadas pelo usuário:** `laravel/socialite` e `socialiteproviders/apple` (e o que elas puxarem).
   Nenhuma outra dependência nova sem registrar em "Bloqueios" e parar.
2. **Multi-tenant:** cada usuário pertence a uma organização (`users.organization_id`). Depois do login,
   `CurrentOrganization` vem do usuário logado. Testes provam que um usuário não vê dados de outra organização.
3. **Modo demonstração continua existindo** (testes atuais e `live_mode` desligado): usuário logado sem dados reais
   continua vendo a demonstração. Não quebrar os ~477 testes existentes; quando uma rota passar a exigir login,
   os testes passam a entrar com um helper único (ex.: `TestCase::signIn()`), não com código repetido.
4. **Usuário com pouca aptidão tecnológica:** tela entendida por uma criança de 8 anos. Botões grandes
   "Entrar com Google", "Entrar com Facebook", "Entrar com Apple" no topo; e-mail e senha abaixo. Mensagens de erro
   curtas e cotidianas ("Não deu certo entrar com o Google. Tente de novo."), nada de "OAuth", "token", "provider".
5. Botões sociais respeitam as regras de marca de cada empresa (logo oficial em SVG inline, cores e texto permitidos).
6. Segurança: `session()->regenerate()` no login, `invalidate` no logout, limite de tentativas (RateLimiter) em entrar
   e recuperar senha, `state` do OAuth validado (não usar `stateless()` exceto no callback POST da Apple, onde o
   Socialite exige), nunca confiar em e-mail **não verificado** do provedor para juntar contas, segredos só no `.env`.
7. Credenciais reais não existem neste ambiente: tudo via `config/services.php` + `.env.example` (chaves vazias).
   Testes simulam o Socialite (`Socialite::shouldReceive(...)` / `Socialite::fake()` se a versão instalada tiver).
   Provedor sem credencial configurada → botão escondido (não quebra a tela).
8. Rotas em português, componentes Livewire 4 de arquivo único em `resources/views/pages/...`, reutilizar
   `resources/views/components/`. Controllers só onde Livewire não serve (redirects/callbacks OAuth).
9. Foco só no WhatsApp para mensagens: nada de login por SMS/código.

## Validação mínima de cada etapa

1. Testes de feature (`php artisan test --compact` no arquivo da etapa e depois a suíte inteira).
2. `vendor/bin/pint --format agent <arquivos PHP alterados>` (o projeto não usa git, então `--dirty` não funciona).
3. `npm run build`.
4. Verificação visual em 390 px e 1440 px quando houver tela (Claude in Chrome, se disponível; senão, registrar como pendente).

---

## Etapa 1 — Usuário ligado à organização

- Migration: `users.organization_id` (FK, nullable só se necessário para o fluxo social), `users.password` nullable
  (conta só social), `users.avatar_url` nullable. Relações `User::organization()` / `Organization::users()`.
- `UserFactory` com estado que cria a organização; `TestCase::signIn(?User $user = null): User`.
- `CurrentOrganization`: se há usuário logado → organização dele; senão mantém o comportamento atual.
  O modo real/demonstração das telas continua decidido como hoje (não mudar `bindLiveRepository` além do necessário).
- Testes: relação, resolução da organização pelo usuário logado, isolamento entre organizações.

## Etapa 2 — Entrar, criar conta, sair e recuperar senha de verdade

- `login.blade.php`: `Auth::attempt` com "lembrar de mim", RateLimiter (5 tentativas/minuto por e-mail+IP), regenera sessão.
- `register.blade.php`: cria `User` + `Organization` com os dados que a tela já pede, em transação, e entra.
  Mantém o que hoje vai para o `BusinessRepository` (perfil do negócio) gravado na organização.
- Sair (ação na tela "Mais" ou rota POST `sair`), invalidando a sessão.
- `forgot-password`: envio real do link (`Password::sendResetLink`) + nova tela `/redefinir-senha/{token}`; e-mail em português.
- Rotas internas no grupo `auth`; `entrar`/`cadastro`/`boas-vindas` no grupo `guest`; `/` redireciona por `Auth::check()`.
  `redirectGuestsTo('entrar')` / `redirectUsersTo('inicio')` no `bootstrap/app.php`. Webhooks continuam públicos.
- Remover o uso de `AccountRepository` (apagar a classe se nada mais usar). Atualizar testes existentes com `signIn()`.
- Testes: entrar ok/errado/bloqueio, criar conta cria usuário+organização, sair, redefinir senha, rotas protegidas.

## Etapa 3 — Base do login social + Google

- Instalar `laravel/socialite`. Tabela `social_accounts` (user_id, provider, provider_user_id único por provedor,
  email, avatar, timestamps). Model `SocialAccount`.
- Classe de apoio (ex.: `app/Support/Auth/SocialSignIn.php`) que, a partir do usuário do provedor:
  1) acha pela `social_accounts` → entra; 2) senão, e-mail verificado igual a um `User` → vincula e entra;
  3) senão cria `User` + `Organization` provisória e manda para completar o cadastro do negócio.
- `SocialAuthController@redirect/callback` com rotas `/entrar/{provider}` e `/entrar/{provider}/retorno`
  (`whereIn` com os provedores habilitados). Cancelamento/erro → volta para `entrar` com mensagem amigável.
- Tela curta "Complete seu cadastro" (nome do negócio, atividade, cidade, WhatsApp) quando a organização veio do login social.
- Google em `config/services.php` (`GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`) e `.env.example`.
- Botão "Entrar com Google" em entrar e cadastro (escondido sem credencial).
- Testes com Socialite simulado: conta nova, conta existente pelo e-mail, retorno repetido, erro/cancelamento, botão escondido.

## Etapa 4 — Facebook e Apple

- Facebook: driver nativo do Socialite, escopo `email`; tratar conta sem e-mail (pedir e-mail na tela de completar cadastro).
- Apple: `socialiteproviders/apple` registrado via evento `SocialiteWasCalled` (seguir a doc do pacote para Laravel 11+),
  `client_secret` gerado a partir da chave `.p8` (`APPLE_CLIENT_ID`, `APPLE_TEAM_ID`, `APPLE_KEY_ID`, `APPLE_PRIVATE_KEY`, `APPLE_REDIRECT_URI`).
  Retorno da Apple é **POST** (`form_post`): rota POST de retorno fora do CSRF só para ela. Nome chega só no primeiro
  login; e-mail pode ser o "relay" privado da Apple (aceitar).
- Botões "Entrar com Facebook" e "Entrar com Apple" (Apple em destaque no iPhone/Safari é opcional; ordem fixa basta).
- Testes simulados para os dois, incluindo POST da Apple e Facebook sem e-mail.

## Etapa 5 — Contas conectadas e perfil (tela "Mais")

- Seção "Como você entra": mostra Google/Facebook/Apple conectados, conectar outro, desconectar
  (proibido desconectar o último jeito de entrar se não houver senha). Criar/trocar senha.
- Nome e foto (avatar do provedor) no topo da tela "Mais"; botão "Sair".
- Testes de vincular/desvincular, regra do último acesso, troca de senha.

## Etapa 6 — Segurança, e-mails e entrega

- Revisão de segurança dos fluxos (pode usar a skill `security-review` nos arquivos da fase): fixação de sessão,
  redirecionamento aberto (`intended` só para URLs internas), limites de tentativa, CSRF, contas duplicadas.
- E-mails (redefinir senha) e mensagens de validação em português; `lang` pt_BR se ainda não existir para esses textos.
- `.env.example` completo e, em `PROGRESSO.md`, a seção "Para o usuário configurar" com o passo a passo curto de
  cada console (Google Cloud, Meta for Developers, Apple Developer): URLs de retorno exatas
  (`APP_URL/entrar/google/retorno` etc.), domínios, e lembrete de que Apple e Facebook exigem HTTPS.
- Suíte inteira, build, verificação visual de entrar/cadastro/completar cadastro/Mais em 390 px e 1440 px.
