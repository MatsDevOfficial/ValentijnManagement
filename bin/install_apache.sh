#!/usr/bin/env bash
set -Eeuo pipefail

readonly DEFAULT_REPOSITORY="https://github.com/MatsDevOfficial/ValentijnManagement.git"
readonly DEFAULT_BRANCH="dev"
readonly DEFAULT_APP_DIR="/opt/valentijn"
readonly DATA_DIR="/var/lib/valentijn"
readonly WEB_USER="www-data"
readonly APACHE_SITE_NAME="valentijn.conf"
readonly MANAGED_MARKER="# Managed by ValentijnManagement install_apache.sh"

REPOSITORY="$DEFAULT_REPOSITORY"
BRANCH="$DEFAULT_BRANCH"
APP_DIR="$DEFAULT_APP_DIR"
DOMAIN=""
BASE_URL=""
HTTPS_EMAIL=""
ADMIN_FIRST=""
ADMIN_LAST=""

usage() {
    cat <<'USAGE'
Installeer of werk ValentijnManagement bij op Debian/Ubuntu met Apache.

Gebruik:
  sudo bash bin/install_apache.sh [opties]

Opties:
  --domain HOST          Servernaam voor de Apache-site
  --base-url URL         Publieke origin voor uitnodigingslinks (http(s)://host[:port])
  --https-email EMAIL    Vraag optioneel automatisch een Let's Encrypt-certificaat aan
  --branch NAAM          Git-branch (standaard: dev)
  --repository URL       Git-repository (standaard: MatsDevOfficial/ValentijnManagement)
  --app-dir PAD          Installatiemap (standaard: /opt/valentijn)
  --admin-first NAAM     Voornaam voor de eerste beheerder (wachtwoord blijft interactief)
  --admin-last NAAM      Achternaam voor de eerste beheerder
  --help                 Toon deze hulp

Voorbeeld:
  sudo bash bin/install_apache.sh --domain actie.school.nl \
    --https-email beheer@school.nl
USAGE
}

fail() {
    printf 'Fout: %s\n' "$*" >&2
    exit 1
}

log() {
    printf '\n==> %s\n' "$*"
}

while (($#)); do
    case "$1" in
        --domain|--base-url|--https-email|--branch|--repository|--app-dir|--admin-first|--admin-last)
            (($# >= 2)) || fail "Optie $1 vereist een waarde."
            option="$1"
            value="$2"
            shift 2
            case "$option" in
                --domain) DOMAIN="$value" ;;
                --base-url) BASE_URL="$value" ;;
                --https-email) HTTPS_EMAIL="$value" ;;
                --branch) BRANCH="$value" ;;
                --repository) REPOSITORY="$value" ;;
                --app-dir) APP_DIR="$value" ;;
                --admin-first) ADMIN_FIRST="$value" ;;
                --admin-last) ADMIN_LAST="$value" ;;
            esac
            ;;
        --help|-h)
            usage
            exit 0
            ;;
        *)
            fail "Onbekende optie: $1"
            ;;
    esac
done

[[ "$EUID" -eq 0 ]] || fail "Voer dit script uit als root, bijvoorbeeld met sudo."
[[ -r /etc/os-release ]] || fail "Kan Linux-distributie niet vaststellen."
# shellcheck disable=SC1091
source /etc/os-release
case "${ID:-}" in
    debian|ubuntu) ;;
    *) fail "Deze installer ondersteunt Debian en Ubuntu. Gevonden: ${PRETTY_NAME:-onbekend}." ;;
esac
[[ "${ID:-}" != "ubuntu" || "${VERSION_ID%%.*}" -ge 22 ]] \
    || fail "Ubuntu 22.04 of nieuwer is vereist."
[[ "${ID:-}" != "debian" || "${VERSION_ID%%.*}" -ge 12 ]] \
    || fail "Debian 12 of nieuwer is vereist (PHP 8.1+)."

[[ "$BRANCH" =~ ^[A-Za-z0-9][A-Za-z0-9._/-]{0,99}$ ]] || fail "Ongeldige branchnaam."
[[ "$REPOSITORY" =~ ^https://[A-Za-z0-9.-]+(:[0-9]{1,5})?/[A-Za-z0-9._/-]+(\.git)?$ ]] \
    || fail "Gebruik voor de repository een HTTPS Git-URL."
[[ "$APP_DIR" == /* ]] || fail "De installatiemap moet een absoluut pad zijn."
APP_DIR="$(realpath -m -- "$APP_DIR")"
[[ "$APP_DIR" != "/" && "$APP_DIR" != "$DATA_DIR" && "$APP_DIR" != "$DATA_DIR/"* ]] \
    || fail "De installatiemap mag niet de root- of gegevensmap zijn."
if [[ -n "$DOMAIN" ]]; then
    [[ "$DOMAIN" =~ ^[A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?(\.[A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?)*$ ]] \
        || fail "Ongeldige domeinnaam."
fi
if [[ -n "$BASE_URL" ]]; then
    [[ "$BASE_URL" =~ ^https?://[A-Za-z0-9.-]+(:[0-9]{1,5})?$ ]] \
        || fail "Gebruik bij --base-url alleen een origin, bijvoorbeeld https://actie.school.nl."
elif [[ -n "$DOMAIN" ]]; then
    if [[ -n "$HTTPS_EMAIL" ]]; then
        BASE_URL="https://$DOMAIN"
    else
        BASE_URL="http://$DOMAIN"
    fi
fi
if [[ -n "$HTTPS_EMAIL" ]]; then
    [[ -n "$DOMAIN" ]] || fail "--https-email vereist ook --domain."
    [[ "$HTTPS_EMAIL" =~ ^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$ ]] \
        || fail "Ongeldig e-mailadres voor Let's Encrypt."
    [[ -z "$BASE_URL" || "$BASE_URL" == "https://"* ]] \
        || fail "Gebruik bij --https-email een HTTPS --base-url."
fi
[[ -z "$ADMIN_FIRST" || -n "$ADMIN_LAST" ]] || fail "Gebruik --admin-first samen met --admin-last."
[[ -z "$ADMIN_LAST" || -n "$ADMIN_FIRST" ]] || fail "Gebruik --admin-last samen met --admin-first."

command -v apt-get >/dev/null || fail "apt-get is niet beschikbaar."

log "Pakketten installeren"
export DEBIAN_FRONTEND=noninteractive
apt-get update
packages=(apache2 git php-cli libapache2-mod-php php-sqlite3 php-mbstring php-curl sqlite3 ca-certificates)
if [[ -n "$HTTPS_EMAIL" ]]; then
    packages+=(certbot python3-certbot-apache)
fi
apt-get install -y --no-install-recommends "${packages[@]}"

WEB_USER="$(getent passwd "$WEB_USER" | cut -d: -f1)"
[[ "$WEB_USER" == "www-data" ]] || fail "De Apache-gebruiker www-data ontbreekt."
PHP_VERSION="$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"
[[ "$PHP_VERSION" =~ ^[0-9]+\.[0-9]+$ ]] || fail "Kan de PHP-versie niet vaststellen."
php -r 'exit(version_compare(PHP_VERSION, "8.1.0", ">=") ? 0 : 1);' \
    || fail "PHP 8.1 of hoger is vereist; gevonden: $(php -r 'echo PHP_VERSION;')."
php -r 'exit(extension_loaded("sqlite3") && extension_loaded("mbstring") && extension_loaded("iconv") ? 0 : 1);' \
    || fail "Een vereiste PHP-extensie ontbreekt (sqlite3, mbstring of iconv)."
[[ -d "/etc/php/$PHP_VERSION/apache2/conf.d" ]] || fail "De PHP Apache-configuratiemap ontbreekt."

log "Applicatie ophalen"
mkdir -p -- "$(dirname -- "$APP_DIR")"
if [[ -e "$APP_DIR" ]]; then
    [[ -d "$APP_DIR/.git" ]] || fail "$APP_DIR bestaat al maar is geen Git-checkout; er zijn geen bestanden overschreven."
    [[ "$(git -C "$APP_DIR" remote get-url origin)" == "$REPOSITORY" ]] \
        || fail "De bestaande Git-checkout gebruikt een andere origin; er zijn geen bestanden overschreven."
    [[ -z "$(git -C "$APP_DIR" status --porcelain --untracked-files=normal)" ]] \
        || fail "De bestaande Git-checkout bevat lokale wijzigingen; commit of bewaar die eerst."
    git -C "$APP_DIR" fetch --prune origin "$BRANCH"
    git -C "$APP_DIR" merge --ff-only FETCH_HEAD
else
    staging_dir="$(mktemp -d "${TMPDIR:-/tmp}/valentijn-install.XXXXXXXX")"
    cleanup_staging() {
        if [[ -n "${staging_dir:-}" && -d "$staging_dir" ]]; then
            rm -rf -- "$staging_dir"
        fi
    }
    trap cleanup_staging EXIT
    git clone --single-branch --branch "$BRANCH" "$REPOSITORY" "$staging_dir/app"
    [[ -f "$staging_dir/app/public/index.php" && -f "$staging_dir/app/schema.sql" ]] \
        || fail "De opgehaalde repository lijkt geen ValentijnManagement-applicatie."
    mv -- "$staging_dir/app" "$APP_DIR"
    cleanup_staging
    staging_dir=""
fi

[[ -f "$APP_DIR/public/index.php" && -f "$APP_DIR/bin/create_admin.php" ]] \
    || fail "De applicatiebestanden ontbreken in $APP_DIR."
chown -R root:root "$APP_DIR"
find "$APP_DIR" -type d -exec chmod 0755 {} +
find "$APP_DIR" -type f -exec chmod 0644 {} +
chmod 0755 "$APP_DIR/bin"
chmod 0644 "$APP_DIR/bin/create_admin.php"

log "Gegevensmap beveiligen"
install -d -o "$WEB_USER" -g "$WEB_USER" -m 0750 "$DATA_DIR"
DATABASE_PATH="$DATA_DIR/valentijn.sqlite"
export VALENTIJN_DB_PATH="$DATABASE_PATH"
export VALENTIJN_BASE_URL="$BASE_URL"

log "Apache instellen"
APACHE_SITE="/etc/apache2/sites-available/$APACHE_SITE_NAME"
if [[ -e "$APACHE_SITE" ]] && ! grep -Fqx "$MANAGED_MARKER" "$APACHE_SITE"; then
    fail "$APACHE_SITE bestaat en is niet door deze installer aangemaakt; bestand is niet overschreven."
fi
cat >"$APACHE_SITE" <<APACHE
$MANAGED_MARKER
<VirtualHost *:80>
    ServerName ${DOMAIN:-localhost}
    DocumentRoot "$APP_DIR/public"
    DirectoryIndex index.php
    SetEnv VALENTIJN_DB_PATH "$DATABASE_PATH"
APACHE
if [[ -n "$BASE_URL" ]]; then
    printf '    SetEnv VALENTIJN_BASE_URL "%s"\n' "$BASE_URL" >>"$APACHE_SITE"
fi
cat >>"$APACHE_SITE" <<APACHE

    <Directory "$APP_DIR/public">
        Options -Indexes +FollowSymLinks
        AllowOverride None
        Require all granted
    </Directory>

    <FilesMatch "^\\.">
        Require all denied
    </FilesMatch>

    ErrorLog \${APACHE_LOG_DIR}/valentijn-error.log
    CustomLog \${APACHE_LOG_DIR}/valentijn-access.log combined
</VirtualHost>
APACHE
chmod 0644 "$APACHE_SITE"

cat >"/etc/php/$PHP_VERSION/apache2/conf.d/99-valentijn.ini" <<'PHPINI'
expose_php = Off
display_errors = Off
log_errors = On
session.use_strict_mode = 1
session.use_only_cookies = 1
PHPINI

a2enmod env
a2ensite "$APACHE_SITE_NAME"
apache2ctl configtest
systemctl enable apache2
systemctl restart apache2

if [[ -n "$HTTPS_EMAIL" ]]; then
    log "HTTPS-certificaat aanvragen"
    certbot --apache --non-interactive --agree-tos --redirect \
        --email "$HTTPS_EMAIL" -d "$DOMAIN"
fi

log "Database initialiseren en beheerder controleren"
ADMIN_COUNT="$(
    runuser -u "$WEB_USER" -- env VALENTIJN_DB_PATH="$DATABASE_PATH" \
        VALENTIJN_BOOTSTRAP="$APP_DIR/src/bootstrap.php" \
        php -r 'define("VALENTIJN_APP", true); require getenv("VALENTIJN_BOOTSTRAP"); echo UserRepository::count_active_admins();'
)"
[[ "$ADMIN_COUNT" =~ ^[0-9]+$ ]] || fail "De actieve beheerders konden niet worden gecontroleerd."
if ((ADMIN_COUNT == 0)); then
    if [[ ! -t 0 && ( -z "$ADMIN_FIRST" || -z "$ADMIN_LAST" ) ]]; then
        fail "Er is nog geen beheerder. Voer de installer interactief uit of geef --admin-first en --admin-last mee."
    fi
    if [[ -z "$ADMIN_FIRST" ]]; then
        read -r -p "Voornaam van de eerste beheerder: " ADMIN_FIRST
        read -r -p "Achternaam van de eerste beheerder: " ADMIN_LAST
    fi
    [[ -n "$ADMIN_FIRST" && -n "$ADMIN_LAST" ]] || fail "Voor- en achternaam zijn verplicht."
    runuser -u "$WEB_USER" -- env VALENTIJN_DB_PATH="$DATABASE_PATH" \
        php "$APP_DIR/bin/create_admin.php" "$ADMIN_FIRST" "$ADMIN_LAST"
else
    printf 'Er bestaan al %s actieve beheerders; accounts en gegevens zijn behouden.\n' "$ADMIN_COUNT"
fi

log "Installatie afgerond"
if [[ -n "$BASE_URL" ]]; then
    printf 'Open: %s\n' "$BASE_URL"
else
    printf 'Open de hostnaam of het IP-adres van deze server in een browser.\n'
fi
printf 'Installatiemap: %s\nDatabase: %s\nApache-site: %s\n' "$APP_DIR" "$DATABASE_PATH" "$APACHE_SITE"
if [[ -z "$HTTPS_EMAIL" ]]; then
    printf 'Let op: configureer HTTPS voor productie. Zonder HTTPS worden sessiecookies niet als Secure gemarkeerd.\n'
fi
