#!/usr/bin/env bash
#
# Publica o NahalFlow no servidor (Hostinger) a partir do GitHub.
#
#   ./deploy.sh teste      -> ramo `dev`  em ~/domains/nahalflow.com/nahal-teste
#   ./deploy.sh producao   -> ramo `main` em ~/domains/nahalflow.com/nahal-producao
#
# Rode no Git Bash, na raiz do projeto, com o ramo do ambiente em uso e já enviado ao GitHub (git push).
# O servidor não tem Node: os arquivos visuais (public/build) são gerados aqui e enviados prontos.
# O .env de cada ambiente fica só no servidor (modelo: .env.server.example) e nunca vai para o git.
#
# Primeira vez num ambiente novo: ./deploy.sh <ambiente> --instalar (clona o repositório e cria o .env a partir do
# modelo; depois preencha o .env no servidor e rode o deploy normal).
#
# Extensão do PHP ainda desligada no servidor? IGNORE_PLATFORM_REQ=ext-sodium ./deploy.sh teste (ligue-a no hPanel).

set -euo pipefail

SSH_HOST="${SSH_HOST:-hostinger-rifa}" # Host do ~/.ssh/config (147.93.37.122, porta 65002, usuário u185833891)
REPO="git@github.com:mayconsilva10/nahal.git"
BASE_DIR="domains/nahalflow.com"

case "${1:-}" in
    teste) BRANCH="dev"; APP_DIR="$BASE_DIR/nahal-teste" ;;
    producao) BRANCH="main"; APP_DIR="$BASE_DIR/nahal-producao" ;;
    *) echo "Uso: ./deploy.sh teste|producao [--instalar]"; exit 1 ;;
esac

if [[ "${2:-}" == "--instalar" ]]; then
    ssh "$SSH_HOST" bash -s <<EOF
set -euo pipefail
if [ -d "$APP_DIR/.git" ]; then echo "Já instalado em $APP_DIR"; exit 0; fi
git clone --branch "$BRANCH" "$REPO" "$APP_DIR"
cd "$APP_DIR"
export COMPOSER_IGNORE_PLATFORM_REQ="${IGNORE_PLATFORM_REQ:-}"
cp .env.server.example .env
composer install --no-dev --optimize-autoloader --no-interaction
php artisan key:generate --force
echo "Instalado. Preencha $APP_DIR/.env no servidor e rode ./deploy.sh $1"
EOF
    exit 0
fi

echo "==> Conferindo o ramo local"
if [[ -n "$(git status --porcelain)" ]]; then
    echo "Há alterações não salvas no git. Faça commit antes de publicar."; exit 1
fi
if [[ "$(git rev-parse --abbrev-ref HEAD)" != "$BRANCH" ]]; then
    echo "Troque para o ramo '$BRANCH' (git checkout $BRANCH) antes de publicar em '$1'."; exit 1
fi
git fetch -q origin "$BRANCH"
if [[ "$(git rev-parse HEAD)" != "$(git rev-parse "origin/$BRANCH")" ]]; then
    echo "O ramo '$BRANCH' local difere do GitHub. Rode 'git push origin $BRANCH' (ou git pull) antes."; exit 1
fi
COMMIT="$(git rev-parse --short HEAD)"

echo "==> Gerando os arquivos visuais"
[ -d node_modules ] || npm ci --silent
npm run build
tar -czf build.tar.gz -C public build

echo "==> Enviando os arquivos visuais"
scp -q build.tar.gz "$SSH_HOST:$APP_DIR/build.tar.gz"
rm -f build.tar.gz

echo "==> Atualizando o servidor para $COMMIT"
ssh "$SSH_HOST" bash -s <<EOF
set -euo pipefail
cd "$APP_DIR"
export COMPOSER_IGNORE_PLATFORM_REQ="${IGNORE_PLATFORM_REQ:-}"
php artisan down --retry=15 || true
git fetch -q origin "$BRANCH"
git reset -q --hard "$COMMIT"
composer install --no-dev --optimize-autoloader --no-interaction --quiet
rm -rf public/build && tar -xzf build.tar.gz -C public && rm -f build.tar.gz
php artisan migrate --force
[ -L public/storage ] || ln -s ../storage/app/public public/storage
php artisan optimize:clear
php artisan optimize
php artisan queue:restart
php artisan up
echo "Publicado: $COMMIT"
EOF
