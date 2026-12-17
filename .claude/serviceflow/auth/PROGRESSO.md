# ServiceFlow — Progresso: Autenticação

> Fonte de verdade para retomar o trabalho em qualquer sessão. Plano em `.claude/serviceflow/auth/PLANO.md`.
> Atualize ao concluir cada etapa e sempre que encerrar uma sessão no meio de uma etapa.

## Status das etapas

| Etapa | Nome | Status | Concluída em |
|---|---|---|---|
| 1 | Usuário ligado à organização | concluída | 2026-12-14 |
| 2 | Entrar, criar conta, sair e recuperar senha de verdade | concluída | 2026-12-14 |
| 3 | Base do login social + Google | concluída | 2026-12-14 |
| 4 | Facebook e Apple | concluída | 2026-12-14 |
| 5 | Contas conectadas e perfil (tela "Mais") | concluída | 2026-12-14 |
| 6 | Segurança, e-mails e entrega | concluída | 2026-12-14 |

Status possíveis: `pendente`, `em andamento`, `concluída`, `bloqueada`.

## Próxima etapa

Nenhuma: plano de Autenticação concluído. Falta só o usuário configurar as credenciais (seção abaixo).

## Em andamento (preencher se a sessão for interrompida no meio de uma etapa)

- Etapa:
- Já feito:
- Falta fazer:
- Último estado das validações:

## Decisões

- 2026-12-14: "iPhone" interpretado como **Entrar com Apple**. Usuário autorizou `laravel/socialite` e `socialiteproviders/apple`.
- 2026-12-14: Instabilidade conhecida (anterior a esta fase): na suíte inteira, 1–2 testes de envio de arquivo falham de forma aleatória
  (`ServiceOrdersTest` fotos, `WhatsAppMediaFilesTest`: arquivo de `livewire-tmp`/`Storage::fake` não encontrado); passam isolados.
  Não é regressão de autenticação; reavaliar na Etapa 6.
- 2026-12-14: Credenciais reais dos provedores ficam para o usuário configurar; testes simulam o Socialite.
- 2026-12-14: `socialiteproviders/apple` (v6.1) depende de `lcobucci/jwt`, que exige a extensão `sodium`. Foi ativada
  `extension=sodium` no `C:\tools\php\php82\php.ini` local (cópia em `php.ini.bak-sodium`). Em produção o PHP precisa ter sodium.

## Registro das etapas

(cada etapa concluída acrescenta aqui: arquivos principais, migrations, testes, decisões e pendências)

### Etapa 1 — Usuário ligado à organização (2026-12-14)

- Migration `2026_12_14_103937_add_organization_to_users_table`: `users.organization_id` (FK `cascadeOnDelete`),
  `users.avatar_url` nullable, `users.password` nullable. Aplicada no banco local (rollback testado).
- `User::organization()` / `Organization::users()`. `organization_id` fora do `$fillable`: criar usuário com
  `$organization->users()->create([...])`. `avatar_url` no `$fillable`.
- `UserFactory`: por padrão cria a organização; estados `withConnectedWhatsApp()` (organização com número conectado)
  e `withoutPassword()` (conta só social).
- `TestCase::signIn(?User $user = null): User` — `actingAs` + `forgetScopedInstances()` (os repositórios são `scoped`).
- `CurrentOrganization` recebe `Guard`: com usuário logado, só procura número conectado da organização dele;
  sem login, mantém o primeiro número conectado. `get()`/`isLive()` continuam exigindo `live_mode` + número conectado
  (logado sem número → demonstração). Novo `ofSignedInUser()`: organização do usuário mesmo sem número (para perfil/contas).
- Testes: `tests/Feature/UserOrganizationTest.php` (8) — relação, senha nula, cascade, resolução pelo usuário logado,
  isolamento entre organizações (tela de serviços), logado sem número → demo, sem login → primeiro número, `live_mode` off.
  Suíte: 488 passando. Pint ok. Build ok. Sem tela nesta etapa (visual não se aplica).
- Decisão: `organization_id` é nullable só porque o SQLite não aceita acrescentar coluna obrigatória sem padrão;
  o cadastro (Etapa 2/3) deve sempre gravar a organização. Usuário sem organização nunca vê dados reais.
- Pendência para a Etapa 2: `DatabaseSeeder` cria um usuário com organização vazia (via factory) — ajustar se o
  login real precisar de um usuário de demonstração.

### Etapa 2 — Entrar, criar conta, sair e recuperar senha de verdade (2026-12-14)

- Rotas (`routes/web.php`): grupo `guest` (boas-vindas, entrar, cadastro, `senha.recuperar`, `senha.redefinir`
  `/redefinir-senha/{token}`); grupo `auth` com todas as telas internas (inclui `entrevista` e mídia/fotos);
  `/` decide por `Auth::check()`; webhooks, `/offline` e `/ui` continuam abertos. `bootstrap/app.php`:
  `redirectGuestsTo(entrar)` / `redirectUsersTo(inicio)`.
- `login.blade.php`: `Auth::attempt` com "Continuar conectado", RateLimiter 5/min por e-mail+IP, `session()->regenerate()`,
  `redirectIntended`. Atalho "Usar conta de demonstração" só com `app()->isLocal()` (constantes do `DatabaseSeeder`).
- `register.blade.php`: cria `Organization` + `User` em transação, `Auth::login` + regenerate, recusa e-mail repetido,
  revalida todos os passos no fim; o perfil continua indo também para o `BusinessRepository` (demonstração).
- Sair: `more/settings.blade.php` faz `logout` + `invalidate` + `regenerateToken`. `restoreDemo` sem AccountRepository.
- Senha: `forgot-password` usa `Password::sendResetLink` (5/min por IP, mensagem neutra); nova tela
  `auth/reset-password.blade.php`; e-mail em português via `ResetPassword::toMailUsing` (AppServiceProvider) + `lang/pt_BR.json`.
- `DatabaseSeeder`: organização "Maycon Climatização" + usuário demo (`DEMO_EMAIL`/`DEMO_PASSWORD`).
- `App\Support\Demo\AccountRepository` apagada (nada mais usa).
- Multi-tenant: `AccountConnector` (tela de conexão do WhatsApp) agora usa a organização do usuário logado
  (`currentAccount()` e `organizationForNewConnection()`); sem login (comando `whatsapp:connect`) mantém o comportamento antigo.
- Testes: `tests/Feature/AuthFlowTest.php` (25). `TestCase::signIn(User|Organization|null)`: com organização cria um
  usuário dela; sem nada, em testes sem banco (sem RefreshDatabase) usa usuário só em memória e sem organização.
  Testes de telas internas entram com `signIn()` no `setUp` (modo real: `signIn($organization)`); Navigation/Pwa entram
  por teste (as telas de entrada exigem visitante). MoreTest (sair/restaurar) e LiveOrganizationDataTest atualizados.
  Novo teste: número de outra organização não aparece na tela de conexão nem é reaproveitado.
  Suíte: 503 passando. Pint ok. Build ok.
- Visual: conferido em 1366 px (entrar, redefinir senha). 390 px conferido na Etapa 3 (entrar, cadastro, redefinir senha: sem rolagem lateral).

### Etapa 3 — Base do login social + Google (2026-12-14)

- `laravel/socialite` v5.33 instalado. Migrations `2026_12_14_135137_create_social_accounts_table` (user_id FK cascade,
  provider, provider_user_id, email, avatar_url; únicos `provider+provider_user_id` e `user_id+provider`) e
  `..._add_pending_profile_to_organizations_table` (`organizations.pending_profile` bool, padrão false). Aplicadas no banco local.
- Model `SocialAccount` + factory; `User::socialAccounts()`; `pending_profile` no fillable/casts de `Organization`.
- `app/Support/Auth/SocialProviders.php`: `SUPPORTED` (só `google` por enquanto), `enabled()`/`isEnabled()` (client_id e
  client_secret preenchidos), `label()`, `labelWithArticle()` (constante `FEMININE` vazia: na Etapa 4 pôr `'apple' => true`).
- `app/Support/Auth/SocialSignIn.php` (`resolve($provider, $providerUser): User`): conta social existente → mesmo usuário
  (atualiza e-mail/foto); e-mail verificado (`raw.email_verified`/`verified_email`) igual a usuário → vincula e marca
  `email_verified_at`; e-mail não verificado ou provedor já ligado a ele → `SocialSignInRefused::emailInUse`; sem e-mail →
  `missingEmail`; senão cria Organization (`pending_profile = true`, nome provisório = nome da pessoa) + User sem senha + conta social.
- `SocialAuthController` redirect/callback; rotas `entrar.social` (`/entrar/{provider}`) e `entrar.social.retorno`
  (`/entrar/{provider}/retorno`) no grupo `guest`, `whereIn` com `SocialProviders::supported()` e 404 no controller se o
  provedor não tem credencial (decisão: `whereIn` com os habilitados seria fixado no cache de rotas e não testável).
  `?error=` (cancelou) e exceções do Socialite → `entrar` com `session('error')` amigável (login mostra o aviso vermelho).
  Sem `stateless()`. Novo usuário → `cadastro.completar`; demais → `intended(inicio)`.
- Middleware `EnsureBusinessProfileIsComplete` nas rotas internas (grupo `auth`): organização com `pending_profile` vai para
  `/complete-seu-cadastro` (`pages::auth.complete-profile`: nome do negócio, atividade, cidade, WhatsApp; grava na organização,
  zera `pending_profile`, atualiza o `BusinessRepository` como o cadastro; tela final convida para a entrevista; botão "Sair").
- Componente `x-social-buttons` (botão branco do Google conforme marca, "Continuar com o Google", divisor) no topo de entrar e
  do passo 1 do cadastro; escondido sem credencial.
- `config/services.php` `google` (redirect padrão `/entrar/google/retorno`) e `.env.example` (`GOOGLE_CLIENT_ID`,
  `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`).
- Testes: `tests/Feature/SocialSignInTest.php` (17, `Socialite::fake`). Suíte: 520 passando. Pint ok. Build ok.
- Visual (iframes de 390 px e 1440 px, pois o Chrome está com zoom de 25% e não redimensiona): entrar com botão Google e
  aviso de cancelamento, cadastro passo 1, redefinir senha — ok, sem rolagem lateral. "Complete seu cadastro" não conferido
  no navegador (coberto por testes; usa os mesmos componentes do cadastro).
- Pendência para a Etapa 4: acrescentar `facebook`/`apple` em `SocialProviders::SUPPORTED`, botões em `x-social-buttons`;
  a Apple usa callback POST (`stateless()` e exceção de CSRF só nessa rota).

### Etapa 4 — Facebook e Apple (2026-12-14)

- `socialiteproviders/apple` ^6.1 instalado; driver registrado em `AppServiceProvider::boot` (`Event::listen(SocialiteWasCalled)`).
- Migration `2026_12_14_140127_make_email_nullable_on_users_table` (`users.email` nullable, único mantido). Aplicada no banco local.
- `SocialProviders`: `SUPPORTED` google, facebook, apple (ordem dos botões); `FEMININE` apple ("com a Apple");
  `isEnabled('apple')` aceita client_id + team_id + key_id + private_key (client_secret gerado da chave .p8) ou client_secret pronto;
  `returnsByPost('apple')`.
- `SocialAuthController::driver()`: Apple usa `stateless()->cookieNonce()` no redirect e no retorno (nonce em cookie criptografado,
  SameSite=none; retorno sem o cookie → recusado). Rota `POST /entrar/apple/retorno` (`entrar.social.retorno.apple`) e exceção de
  CSRF só para `entrar/apple/retorno` em `bootstrap/app.php`. Google/Facebook continuam com `state` na sessão.
- `SocialSignIn`: sem e-mail não recusa mais (removido `SocialSignInRefused::missingEmail`): cria a conta sem e-mail. Sem nome (Apple
  após o 1º login) o nome fica vazio. Facebook não informa e-mail verificado → nunca junta com conta existente. Relay da Apple aceito.
- `complete-profile`: pergunta "Seu nome" (`asksName`, `#[Locked]`) e/ou "Seu e-mail" (`asksEmail`, único em users, não verificado)
  quando faltam; grava no usuário e em `owner_name`/`email` da organização; títulos sem nome viram "Falta pouco!"/"Tudo pronto!".
- `x-social-buttons`: botões Facebook (#1877F2, "f" oficial branco) e Apple (preto, maçã branca, "Continuar com a Apple").
- `config/services.php` (`facebook`, `apple`) e `.env.example` (FACEBOOK_*, APPLE_CLIENT_ID/TEAM_ID/KEY_ID/PRIVATE_KEY/REDIRECT_URI).
- Testes: `tests/Feature/FacebookAndAppleSignInTest.php` (16: ordem/ocultação dos botões, redirect real da Apple com cookie de nonce,
  CSRF só na rota da Apple, POST da Apple, relay, vínculo por e-mail verificado, sem nome, retorno repetido, cancelamento, retorno sem
  cookie recusado com o driver real, Facebook sem e-mail pede e-mail, e-mail duplicado, Facebook não junta contas, isolamento).
  Em `SocialSignInTest` saiu o teste "Google sem e-mail é recusado" (comportamento mudou). Suíte: 535 passando. Pint ok. Build ok.
- Visual (iframes 390 px e 1440 px, `.env` com credenciais falsas temporárias, restaurado): entrar e cadastro com os 3 botões;
  "Complete seu cadastro" (HTML gerado por teste, com Seu nome + Seu e-mail) — ok, sem rolagem lateral.
- Pendências: produção precisa de HTTPS para o retorno da Apple (cookie SameSite=none/Secure) e da extensão sodium.

### Etapa 5 — Contas conectadas e perfil (tela "Mais") (2026-12-14)

- Nova tela `pages::more.sign-in-methods` (`/mais/como-voce-entra`, `mais.acesso`): lista Google/Facebook/Apple (habilitados ou
  já ligados; logo oficial via novo `x-social-logo`), "Ligar" / "Desligar" (modal) e "Sua senha" (criar senha para conta só
  social; trocar exige a senha de hoje via regra `current_password:web`, mín. 8, confirmada). Sem e-mail: só explica.
- Regra do último acesso: `User::canSignInWithPassword()` (senha **e** e-mail) e `User::canDisconnectSocialAccount()`
  (senha ou mais de uma conta social); sem isso o modal explica e `disconnect` recusa. `disconnect` só mexe nas contas do usuário.
- Ligar conta: rota `mais.acesso.ligar` (`/mais/como-voce-entra/{provider}/ligar`, grupo auth) → `SocialAuthController::connect`.
  Google/Facebook guardam o pedido na sessão (`social_link_provider`, vale uma vez); a Apple (POST sem a sessão) usa cookie
  criptografado `social_link` = "id|apple|expira" (10 min, Secure, SameSite=none), apagado no retorno; no retorno a pessoa
  entra de novo nessa sessão (senão o Set-Cookie da nova sessão a desconectaria).
- Rotas de retorno (`entrar.social.retorno` e `.apple`) saíram do grupo `guest`: logado sem pedido de ligar → `inicio` (como antes).
  Erro/cancelamento ao ligar volta a `mais.acesso` com aviso. `SocialSignIn::link()` (idempotente; recusa conta já usada por
  outro usuário e segunda conta do mesmo provedor; preenche `avatar_url` se vazio). Novas mensagens em `SocialSignInRefused`.
- "Mais": topo com nome (usuário → dono → negócio) e foto (`x-avatar` ganhou `src`, `referrerpolicy=no-referrer`), item
  "Como você entra" (também em Configurações) e botão "Sair da conta" com modal. Trait `App\Support\Auth\SignsOut` usada em
  Mais e Configurações. Texto do modal de sair não fala mais só de "e-mail e senha".
- Testes: `tests/Feature/SignInMethodsTest.php` (18). Suíte: 553 passando. Pint ok. Build ok.
- Visual (iframes 390 px e 1440 px, conta demo, `php artisan serve` temporário): "Como você entra" e "Mais" sem rolagem lateral.
  A lista de provedores não foi vista no navegador (sem credenciais no `.env` local; coberta por testes).
- Pendências para a Etapa 6: limite de tentativas na troca de senha (senha de hoje errada); avaliar `logoutOtherDevices` ao trocar senha.

### Etapa 6 — Segurança, e-mails e entrega (2026-12-14)

- Revisão de segurança (fixação de sessão, redirecionamento aberto, limites, CSRF, contas duplicadas). Já estava ok: `regenerate`
  em todo login (e-mail, social, cadastro, retorno da Apple), `invalidate` no sair, `intended` só vem da URL interna gravada pelo
  middleware `auth` (não há parâmetro de redirecionamento vindo do usuário), CSRF só fora em `webhooks/*` e `entrar/apple/retorno`.
- Corrigido:
  - Troca de senha (`more/sign-in-methods`): senha de hoje conferida com `Hash::check` e limite de 5 erros/min por usuário
    (`trocar-senha|id`); ao salvar, novo `remember_token`, `Auth::login(remember)` + `session()->regenerate()`.
  - Outros aparelhos saem ao trocar/redefinir a senha: middleware `auth.session` no grupo interno e em `cadastro.completar`, e
    `Livewire::addPersistentMiddleware([AuthenticateSession])` (AppServiceProvider `configureAuthSecurity`).
  - Pedido de ligar a Apple (cookie `social_link`) esquecido num aparelho compartilhado podia fazer outra pessoa entrar na conta
    de quem pediu: agora é apagado ao sair (`SignsOut`) e ao começar a entrar (`SocialAuthController::redirect`,
    `forgetPendingLink()`; `LINK_COOKIE` virou público). `complete-profile` passou a usar a trait `SignsOut`.
  - `complete-profile`: e-mail em minúsculas antes de validar o `unique` (antes, "Bruno@X.com" passava e dava erro 500 no banco).
  - Cadastro: no máximo 5 contas por IP por hora (`cadastro|ip`, erro no campo cidade).
  - Rotas sociais (entrar e retornos): `throttle:social-login` (20/min por IP, definido no AppServiceProvider).
- Português: `lang/pt_BR/validation.php` ganhou `unique`, `current_password`, `between`, `not_in`, `required_unless/without`,
  `uploaded` e nomes `current_password`/`password_confirmation`; novos `lang/pt_BR/passwords.php` e `lang/pt_BR/auth.php`.
  O e-mail de redefinir senha já estava em português (Etapa 2).
- `.env.example`: `APP_LOCALE=pt_BR`, `SESSION_SECURE_COOKIE=` comentado, `APPLE_CLIENT_SECRET=` opcional.
- Testes: `tests/Feature/AuthSecurityTest.php` (9). Suíte: 562 passando (os testes de arquivo instáveis passaram nesta rodada).
  Pint ok. Build ok.
- Visual (iframes 390 px e 1440 px, `php artisan serve` temporário, sessão já logada): "Mais" e "Como você entra" sem rolagem
  lateral; a sessão existente continuou válida com o novo `auth.session`. Entrar/cadastro/completar cadastro não mudaram de
  marcação nesta etapa (conferidos nas Etapas 3–4; o navegador estava logado e essas telas redirecionam ao Início).
- Pendências (não bloqueiam): e-mail digitado no "Complete seu cadastro" (Facebook sem e-mail) não é verificado — se um dia
  houver verificação de e-mail, pedir aqui. Recuperação de senha depende de um `MAIL_MAILER` real em produção.

## Para o usuário configurar

Troque `APP_URL` pelo endereço real com **HTTPS** (ex.: `https://app.seudominio.com.br`) e use `SESSION_SECURE_COOKIE=true`.
As URLs de retorno abaixo precisam ser **exatamente** iguais nos consoles e no `.env`.

1. **Google** (console.cloud.google.com)
   - APIs e serviços > Tela de consentimento OAuth: tipo "Externo", nome do app, e-mail de suporte, domínio autorizado
     (`seudominio.com.br`), escopos `email`, `profile`, `openid`. Publicar o app (sair do modo "Teste").
   - Credenciais > Criar credenciais > ID do cliente OAuth > "Aplicativo da Web".
     Origem JavaScript: `APP_URL`. URI de redirecionamento: `APP_URL/entrar/google/retorno`.
   - `.env`: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` (o `GOOGLE_REDIRECT_URI` já usa `${APP_URL}`).
2. **Facebook** (developers.facebook.com) — exige HTTPS
   - Meus apps > Criar app > caso de uso "Autenticar e solicitar dados dos usuários com o Login do Facebook".
   - Login do Facebook > Configurações: "URIs de redirecionamento do OAuth válidos" = `APP_URL/entrar/facebook/retorno`;
     ativar "Login no OAuth do cliente" e "Login do OAuth na Web"; "Usar modo estrito para URIs" ligado.
   - Permissões: `email` e `public_profile`. Configurações do app > Básico: domínio do app, URL da política de privacidade e da
     exclusão de dados; depois mudar o app para "Ao vivo".
   - `.env`: `FACEBOOK_CLIENT_ID` (ID do app), `FACEBOOK_CLIENT_SECRET` (chave secreta).
3. **Apple** (developer.apple.com, conta paga do Apple Developer Program) — exige HTTPS, domínio real (não aceita localhost/IP)
   - Certificates, IDs & Profiles > Identifiers > App IDs: criar (ou usar) um App ID com "Sign in with Apple" ligado.
   - Identifiers > Services IDs: criar (ex.: `br.com.seudominio.web`) > ligar "Sign in with Apple" > Configure: App ID principal,
     "Domains and Subdomains" = `app.seudominio.com.br`, "Return URLs" = `APP_URL/entrar/apple/retorno`.
   - Keys: criar chave com "Sign in with Apple", baixar o `.p8` (só baixa uma vez) e guardar fora da pasta pública.
   - `.env`: `APPLE_CLIENT_ID` (o Services ID), `APPLE_TEAM_ID` (Membership), `APPLE_KEY_ID`, `APPLE_PRIVATE_KEY` (caminho
     absoluto do `.p8`). O servidor precisa da extensão PHP `sodium`.
4. **E-mail** (para "Esqueci minha senha"): configurar `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`,
   `MAIL_FROM_ADDRESS` (ex.: `nao-responda@seudominio.com.br`) e `MAIL_FROM_NAME`. Com `MAIL_MAILER=log` os e-mails só vão para o log.
5. Depois de mudar o `.env` em produção: `php artisan config:cache` e `php artisan route:cache`.
   Sem as chaves de um provedor, o botão dele simplesmente não aparece.

## Bloqueios

Nenhum.
