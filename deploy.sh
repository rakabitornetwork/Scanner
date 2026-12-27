#!/usr/bin/env bash
#
# Memasang atau memperbarui Web Vulnerability Scanner di server ini.
# Aman dijalankan berulang kali. Lihat ./deploy.sh --help.

set -Eeuo pipefail

APP_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
UNIT_DIR=/etc/systemd/system
UNIT_NAME=webvulnscanner
BACKUP_DIR="$APP_DIR/storage/app/backups"
BACKUPS_TO_KEEP=7
STAGE=preflight

cd "$APP_DIR"

usage() {
    cat <<'TEXT'
Pemakaian:
  ./deploy.sh                     Pasang atau perbarui dari kode yang ada di folder ini
  ./deploy.sh --pull              Ambil commit terbaru dari Git lebih dulu
  ./deploy.sh --print-worker      Tampilkan unit systemd tanpa memasangnya
  sudo ./deploy.sh --install-worker
                                  Pasang dan jalankan worker sebagai layanan systemd

Jalankan sebagai pemilik folder aplikasi, bukan root. Hanya --install-worker yang memerlukan root.
Setel PHP_BIN untuk memakai PHP tertentu, misalnya PHP_BIN=/usr/bin/php8.4 ./deploy.sh
TEXT
}

info() { printf '\n==> %s\n' "$*"; }
warn() { printf 'PERINGATAN: %s\n' "$*" >&2; }
fail() { printf 'GAGAL: %s\n' "$*" >&2; exit 1; }

# Baca satu nilai dari .env tanpa menjalankan isinya sebagai kode shell.
env_value() {
    local line value
    line="$(grep -E "^$1=" .env 2>/dev/null | tail -n 1 || true)"
    value="${line#*=}"
    value="${value%$'\r'}"

    if [[ $value =~ ^\"(.*)\"$ || $value =~ ^\'(.*)\'$ ]]; then
        value="${BASH_REMATCH[1]}"
    fi

    printf '%s' "$value"
}

find_php() {
    local candidate
    for candidate in "${PHP_BIN:-}" php8.4 php; do
        if [[ -n $candidate ]] && candidate="$(command -v -- "$candidate")"; then
            printf '%s' "$candidate"
            return
        fi
    done

    fail 'PHP tidak ditemukan. Setel PHP_BIN.'
}

artisan() { "$PHP" artisan "$@" --no-interaction; }

check_requirements() {
    "$PHP" -r 'exit(PHP_VERSION_ID >= 80400 ? 0 : 1);' || fail "Diperlukan PHP 8.4 atau lebih baru ($PHP)."

    local missing
    missing="$("$PHP" -r 'echo implode(" ", array_filter(["curl", "dom", "intl", "mbstring", "openssl", "pcntl", "pdo_sqlite", "sockets"], fn ($name) => ! extension_loaded($name)));')"
    [[ -z $missing ]] || fail "Ekstensi PHP belum terpasang: $missing"

    COMPOSER="$(command -v composer)" || fail 'Composer tidak ditemukan.'
}

pull_code() {
    info 'Mengambil kode terbaru'
    git -c safe.directory="$APP_DIR" pull --ff-only
}

prepare_environment() {
    if [[ ! -f .env ]]; then
        (umask 027 && cp .env.example .env)
        printf '\n.env dibuat dari .env.example. Isi APP_URL, lalu untuk server produksi setel:\n'
        printf '  APP_ENV=production\n  APP_DEBUG=false\n  SESSION_SECURE_COOKIE=true\n'
        printf 'Setelah itu jalankan ./deploy.sh sekali lagi.\n'
        exit 0
    fi

    IS_PRODUCTION=false

    if [[ $(env_value APP_ENV) == production ]]; then
        IS_PRODUCTION=true
        [[ $(env_value APP_DEBUG) == false ]] || fail 'APP_DEBUG harus false di produksi, karena halaman galat dapat membocorkan rahasia.'
        [[ $(env_value SESSION_SECURE_COOKIE) == true ]] || warn 'SESSION_SECURE_COOKIE=true disarankan di produksi.'
    else
        warn 'APP_ENV bukan production. Dependensi pengembangan tetap dipasang dan konfigurasi tidak di-cache.'
    fi

    [[ $(env_value DB_CONNECTION) == sqlite ]] || fail 'Skrip ini hanya mendukung DB_CONNECTION=sqlite.'

    DATABASE="$(env_value DB_DATABASE)"
    DATABASE="${DATABASE:-$APP_DIR/database/database.sqlite}"
}

backup_database() {
    [[ -s $DATABASE ]] || return 0

    info 'Mencadangkan database'
    mkdir -p "$BACKUP_DIR"
    chmod 700 "$BACKUP_DIR"

    local backup
    backup="$BACKUP_DIR/database-$(date +%Y%m%d-%H%M%S).sqlite"
    (umask 077 && "$PHP" -r '
        $database = new PDO("sqlite:".$argv[1], options: [PDO::ATTR_TIMEOUT => 30]);
        $database->exec("VACUUM INTO ".$database->quote($argv[2]));
    ' "$DATABASE" "$backup")
    chmod 600 "$backup"
    LAST_BACKUP="$backup"
    printf '%s\n' "$backup"

    find "$BACKUP_DIR" -maxdepth 1 -type f -name 'database-*.sqlite' | sort -r | tail -n "+$((BACKUPS_TO_KEEP + 1))" | xargs -r -d '\n' rm -f --
}

on_exit() {
    local status=$?
    (( status == 0 )) && return

    case "$STAGE" in
        preflight) ;;
        installing)
            artisan up >/dev/null 2>&1 || true
            printf '\nDeploy gagal sebelum database diubah. Aplikasi diaktifkan kembali.\n' >&2
            ;;
        migrating)
            printf '\nDeploy gagal saat atau setelah migrasi. Aplikasi tetap dalam mode pemeliharaan.\n' >&2
            [[ -z ${LAST_BACKUP:-} ]] || printf 'Cadangan database: %s\n' "$LAST_BACKUP" >&2
            printf 'Perbaiki penyebabnya, lalu jalankan ./deploy.sh lagi.\n' >&2
            ;;
    esac
}

check_health() {
    local url
    url="$(env_value APP_URL)"
    url="${url%/}/up"

    # Hanya memeriksa apakah aplikasi menjawab, jadi sertifikat lokal yang tidak dipercaya boleh dipakai.
    if curl -fsSk --max-time 15 -o /dev/null "$url"; then
        printf 'Aplikasi menjawab di %s\n' "$url"
    else
        warn "Aplikasi tidak menjawab di $url. Periksa APP_URL, web server, dan storage/logs."
    fi
}

deploy() {
    [[ $EUID -ne 0 ]] || fail 'Jangan jalankan sebagai root. Pakai: sudo -u <pemilik> ./deploy.sh'

    local owner
    owner="$(stat -c %U artisan)"
    [[ $(id -un) == "$owner" ]] || fail "Jalankan sebagai pemilik aplikasi: sudo -u $owner $APP_DIR/deploy.sh"

    exec 9>"$APP_DIR/storage/framework/deploy.lock"
    flock -n 9 || fail 'Deploy lain sedang berjalan.'

    PHP="$(find_php)"
    check_requirements

    if [[ $1 == --pull ]]; then
        pull_code
        # Skrip ini sendiri mungkin ikut diperbarui.
        exec 9>&-
        exec "$APP_DIR/deploy.sh"
    fi

    prepare_environment
    trap on_exit EXIT

    if [[ -f vendor/autoload.php ]]; then
        info 'Mengaktifkan mode pemeliharaan'
        STAGE=installing
        artisan down --retry=30
    fi

    info 'Memasang dependensi'
    local composer_options=(--no-interaction --prefer-dist --no-progress)
    if $IS_PRODUCTION; then
        composer_options+=(--no-dev --optimize-autoloader)
    fi
    "$PHP" "$COMPOSER" install "${composer_options[@]}"

    if [[ -z $(env_value APP_KEY) ]]; then
        # Kunci baru membuat kredensial target yang sudah tersimpan tidak dapat didekripsi.
        [[ ! -s $DATABASE ]] || fail 'APP_KEY kosong padahal database sudah berisi data. Pulihkan APP_KEY yang lama ke .env.'
        artisan key:generate --force
    fi

    artisan config:clear
    backup_database

    info 'Memperbarui database'
    STAGE=migrating
    [[ -e $DATABASE ]] || (umask 007 && touch "$DATABASE")
    artisan migrate --force
    artisan db:seed --force

    info 'Menyiapkan cache'
    artisan route:clear
    artisan view:clear
    if $IS_PRODUCTION; then
        artisan config:cache
        artisan route:cache
        artisan view:cache
    fi

    artisan queue:restart
    artisan up
    STAGE=done

    info 'Memeriksa hasil'
    check_health

    if ! systemctl is-active --quiet "$UNIT_NAME@1.service" 2>/dev/null; then
        warn "Worker belum aktif, jadi scan hanya akan mengantre. Pasang dengan: sudo $APP_DIR/deploy.sh --install-worker"
    fi

    printf '\nDeploy selesai.\n'
}

# Argumen: deskripsi, opsi queue:work, batas waktu berhenti dalam detik.
worker_unit() {
    cat <<UNIT
[Unit]
Description=$1
After=network-online.target
Wants=network-online.target

[Service]
User=$(stat -c %U artisan)
Group=$(stat -c %G artisan)
WorkingDirectory=$APP_DIR
ExecStart=$PHP artisan queue:work $2 --max-time=3600 --memory=256
Restart=always
RestartSec=5
TimeoutStopSec=$3
UMask=0007
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=full

[Install]
WantedBy=multi-user.target
UNIT
}

scan_worker_unit() { worker_unit 'Web Vulnerability Scanner worker %i' '--queue=default --sleep=3 --timeout=300' 310; }
headless_worker_unit() { worker_unit 'Web Vulnerability Scanner headless worker' '--queue=headless --sleep=5 --timeout=330' 340; }

prepare_worker() {
    [[ -f .env ]] || fail 'Jalankan ./deploy.sh lebih dulu.'
    [[ $APP_DIR =~ ^[A-Za-z0-9/._-]+$ ]] || fail "Path aplikasi mengandung karakter yang tidak didukung systemd: $APP_DIR"
    [[ $(stat -c %U artisan) != root ]] || fail 'Folder aplikasi dimiliki root. Worker tidak boleh berjalan sebagai root.'

    PHP="$(find_php)"
    WORKER_COUNT="$(env_value SCANNER_CONCURRENT_SCANS)"
    WORKER_COUNT="${WORKER_COUNT:-2}"
    [[ $WORKER_COUNT =~ ^[1-9]$ ]] || fail 'SCANNER_CONCURRENT_SCANS harus antara 1 dan 9.'
}

print_worker() {
    prepare_worker
    printf '# %s/%s@.service (%s worker)\n' "$UNIT_DIR" "$UNIT_NAME" "$WORKER_COUNT"
    scan_worker_unit

    if [[ -n $(env_value SCANNER_HEADLESS_BINARY) ]]; then
        printf '\n# %s/%s-headless.service\n' "$UNIT_DIR" "$UNIT_NAME"
        headless_worker_unit
    fi
}

install_worker() {
    [[ $EUID -eq 0 ]] || fail "Memerlukan root: sudo $APP_DIR/deploy.sh --install-worker"
    prepare_worker

    info "Memasang $WORKER_COUNT worker"
    scan_worker_unit > "$UNIT_DIR/$UNIT_NAME@.service"

    local services=() number
    for number in 1 2 3 4 5 6 7 8 9; do
        if (( number <= WORKER_COUNT )); then
            services+=("$UNIT_NAME@$number.service")
        elif systemctl is-enabled --quiet "$UNIT_NAME@$number.service" 2>/dev/null; then
            systemctl disable --now "$UNIT_NAME@$number.service"
        fi
    done

    if [[ -n $(env_value SCANNER_HEADLESS_BINARY) ]]; then
        headless_worker_unit > "$UNIT_DIR/$UNIT_NAME-headless.service"
        services+=("$UNIT_NAME-headless.service")
    elif [[ -f $UNIT_DIR/$UNIT_NAME-headless.service ]]; then
        systemctl disable --now "$UNIT_NAME-headless.service"
    fi

    systemctl daemon-reload
    systemctl enable "${services[@]}"
    systemctl restart "${services[@]}"
    sleep 2
    systemctl --no-pager --lines=0 status "${services[@]}" || fail "Worker tidak berjalan. Periksa: journalctl -u '$UNIT_NAME*' -n 50"

    printf '\nWorker aktif dan akan menyala otomatis setelah reboot. Log: journalctl -u "%s*" -f\n' "$UNIT_NAME"
}

(( $# <= 1 )) || { usage >&2; exit 2; }

case "${1:-}" in
    '' | --pull) deploy "${1:-}" ;;
    --print-worker) print_worker ;;
    --install-worker) install_worker ;;
    -h | --help) usage ;;
    *) usage >&2; exit 2 ;;
esac
