#!/usr/bin/env bash
# For dedicated servers set up as described in docs/lamp-installation.md.
set -euo pipefail

fail() {
    echo "$*" >&2
    exit 1
}

console() {
    sudo -u www-data php bin/console --no-interaction "$@"
}

check_configuration() {
    local file="$1" setting key
    [[ -f "$file" && ! -L "$file" ]] || fail "Missing configuration: $file"
    for setting in APP_ENV=prod DATABASE_HOST=127.0.0.1 DATABASE_PORT=3306 DATABASE_NAME=runalyze DATABASE_USER=runalyze; do
        key="${setting%%=*}"
        [[ "$(grep -E "^[[:space:]]*(export[[:space:]]+)?$key[[:space:]]*=" "$file")" == "$setting" ]] ||
            fail "Expected $setting in $file."
    done
    grep -Eq '^APP_SECRET=.+' "$file" || fail "Missing APP_SECRET in $file."
}

select_release() {
    local ref
    if [[ "$1" =~ ^[0-9a-f]{40}$ ]]; then
        ref="$1"
    else
        ref="refs/tags/$1"
        git check-ref-format "$ref" || fail 'Use an exact release tag or full commit ID.'
    fi
    git fetch origin refs/heads/main:refs/remotes/origin/main --tags
    revision="$(git rev-parse --verify "$ref^{commit}")"
    git merge-base --is-ancestor "$revision" refs/remotes/origin/main || fail 'Release is not on origin/main.'
    git merge-base --is-ancestor HEAD "$revision" || fail 'Release does not include the installed revision.'
    [[ "$revision" != "$(git rev-parse HEAD)" ]] || fail 'Release already installed.'
}

check_prerequisites() {
    local tool file
    for tool in composer go php sudo service mariadb mariadb-dump gzip tar sha256sum; do
        command -v "$tool" > /dev/null || fail "Missing command: $tool"
    done
    for file in composer.json composer.lock bin/console tools/fit-decoder/go.mod deploy/lamp/crontab; do
        [[ "$(git cat-file -t "$revision:$file" 2> /dev/null)" == blob ]] ||
            fail "Missing release file: $file"
    done
    if [[ -e "$backups" || -L "$backups" ]]; then
        [[ -d "$backups" && "$(realpath -e "$backups")" == "$backups" ]] ||
            fail "Expected a backup directory at $backups."
    fi
    if [[ -f "$cron" ]]; then
        [[ ! -e "$paused" ]] && cmp -s deploy/lamp/crontab "$cron" || fail 'Check the installed cron file.'
    elif [[ "$1" != restore || ! -f "$paused" ]]; then
        fail 'Missing RUNALYZE cron file.'
    fi
    mariadb --execute='SELECT 1' runalyze > /dev/null || fail 'Cannot open the local runalyze database as root.'
    if [[ "$1" == restore ]]; then
        grep -E '^[[:blank:]]*(export[[:blank:]]+)?DATABASE_PASSWORD[[:blank:]]*=' "$stage/.env.local" |
            sudo -u www-data php deploy/lamp/check-restore-login.php ||
            fail 'Cannot connect with the saved database credentials.'
    fi
}

preview_changes() {
    local current
    current="$(git rev-parse HEAD)"
    echo "Current revision: $current"
    echo "Target revision: $revision"
    echo 'Changed deployment, configuration, dependency and migration files:'
    git --no-pager diff --name-status "$current" "$revision" -- \
        deploy/lamp .env .env.dist composer.json composer.lock tools/fit-decoder migrations
    if [[ "$1" == restore ]]; then
        echo 'A confirmed restore would replace the runalyze database, data/ and .env.local.'
        if cmp -s .env.local "$stage/.env.local"; then
            echo 'The saved .env.local matches the current file.'
        else
            echo 'The saved .env.local differs from the current file.'
        fi
        echo 'Preview complete. No backup was created and no SQL dump was imported.'
    else
        echo 'Preview complete. No backup, checkout or migrations were run.'
    fi
}

stage_backup() {
    local backup="$1" file
    [[ "$backup" == "$backups/"* && "$backup" != *.incomplete && "$(dirname "$backup")" == "$backups" &&
        "$(realpath -e "$backup")" == "$backup" && "$(stat -c %u:%a "$backup")" == 0:700 ]] ||
        fail "Use a completed, root-only backup in $backups."
    for file in revision database.sql.gz files.tar.gz SHA256SUMS; do
        [[ -f "$backup/$file" && ! -L "$backup/$file" ]] || fail "Missing backup file: $file"
    done
    (cd "$backup" && sha256sum revision database.sql.gz files.tar.gz | cmp - SHA256SUMS) ||
        fail 'Backup checksums do not match.'
    revision="$(cat "$backup/revision")"
    [[ "$revision" =~ ^[0-9a-f]{40}$ ]] && git merge-base --is-ancestor "$revision" HEAD ||
        fail 'Backup revision is not in the installed history.'
    # Read the entire stream so gzip also checks the trailer.
    gzip -dc "$backup/database.sql.gz" | LC_ALL=C awk '/^CREATE TABLE / { found = 1 } END { exit !found }' ||
        fail 'Cannot read the database dump or it contains no table definitions.'
    stage="$(mktemp -d .restore.XXXXXXXX)"
    tar --extract --gzip --file="$backup/files.tar.gz" --directory="$stage" --no-same-owner
    [[ -d "$stage/data" && -z "$(find "$stage" ! -type d ! -type f -print -quit)" ]] ||
        fail 'Expected regular files and directories in the backup.'
    check_configuration "$stage/.env.local"
}

lock_backups_for_reading() {
    exec 8<"$backups"
    flock -n -s 8 || fail 'Backup rotation is in progress.'
}

discard_stage() {
    if [[ -n "$stage" ]]; then
        rm -rf -- "$stage"
    fi
}

# A safety check must preserve the selected revision and any staged restore.
verify_backup() (
    stage=
    trap discard_stage EXIT
    stage_backup "$1"
    echo "Verified backup for revision $revision"
)

is_backup_path() {
    [[ "$1" =~ ^"$backups"/[0-9]{4}-[0-9]{2}-[0-9]{2}-[0-9]{6}(-[0-9]{9})?$ ]]
}

is_scheduled() {
    local dir="$1" file
    is_backup_path "$dir" || return 1
    [[ -d "$dir" && ! -L "$dir" && "$(stat -c %u:%a "$dir")" == 0:700 ]] || return 1
    local entries=("$dir"/*)
    [[ ${#entries[@]} == 5 ]] || return 1
    for file in .scheduled revision database.sql.gz files.tar.gz SHA256SUMS; do
        [[ -f "$dir/$file" && ! -L "$dir/$file" ]] || return 1
    done
    [[ "$(<"$dir/.scheduled")" == "${dir##*/}" ]]
}

scheduled_backup() (
    [[ ( $# == 2 || ( $# == 3 && "$3" == --dry-run ) ) && "$1" == --keep &&
        "$2" =~ ^[1-9][0-9]*$ && "$2" == "$((10#$2))" ]] ||
        fail 'Expected backup --keep COUNT [--dry-run] with a positive count.'
    local keep="$2" dir new
    local -a previous=()
    local LC_ALL=C
    shopt -s nullglob dotglob
    [[ ! -e "$paused" ]] || fail 'Finish maintenance before rotating backups.'
    if [[ $# == 3 ]]; then
        echo 'Would create and verify one backup.'
        [[ -e "$backups" ]] || return 0
    else
        mkdir -p -m 700 "$backups"
    fi
    [[ "$(realpath -e "$backups")" == "$backups" && "$(stat -c %u:%a "$backups")" == 0:700 ]] ||
        fail "Expected a root-only directory at $backups."
    exec 8<"$backups"
    flock -n 8 || fail 'Another backup or verification is running.'

    # The timestamp names sort oldest first. Reserve one place for the new backup.
    for dir in "$backups"/*; do
        if is_scheduled "$dir"; then
            previous+=("$dir")
        fi
    done
    if [[ $# == 2 ]]; then
        new="$(create_backup "$backups")"
        verify_backup "$new"
        printf '%s\n' "${new##*/}" > "$new/.scheduled"
        echo "Scheduled backup: $new"
    fi
    local remove=$((${#previous[@]} - keep + 1))
    (( remove > 0 )) || return 0
    for dir in "${previous[@]:0:remove}"; do
        if [[ $# == 3 ]]; then
            echo "Would remove $dir"
        else
            is_scheduled "$dir" || fail "Backup changed during rotation: $dir"
            rm -- "$dir"/{.scheduled,revision,database.sql.gz,files.tar.gz,SHA256SUMS}
            rmdir -- "$dir"
            echo "Removed $dir"
        fi
    done
)

backup_marker() {
    printf '\n# Safety backup pending: %s\n' "$1"
}

can_resume() {
    [[ ! -e "$cron" && -f "$paused" && ! -L "$paused" ]] &&
        { cat deploy/lamp/crontab && backup_marker "$1"; } | cmp -s - "$paused"
}

start_installation() {
    console doctrine:migrations:up-to-date
    service php8.5-fpm start 9<&-
    service apache2 start 9<&-
    install -m 644 deploy/lamp/crontab "$cron"
    rm "$paused"
    echo "Running revision $1"
}

show_status() {
    local current recorded
    current="$(git rev-parse HEAD)"
    echo "Checked out: $current"
    if [[ -f "$cron" && ! -e "$paused" ]]; then
        echo 'Schedule: installed'
        return
    fi
    [[ -f "$paused" && ! -e "$cron" ]] || fail "Check $cron and $paused. Expected exactly one schedule."
    echo 'Schedule: paused'
    if can_resume "$current"; then
        echo 'Safety backup interrupted. Resume available.'
        return
    fi
    recorded="$(sed -n 's/^# Pre-update backup: //p' "$paused")"
    if [[ -z "$recorded" ]]; then
        echo 'No pre-update backup recorded.'
        return
    fi
    is_backup_path "$recorded" || fail 'Invalid pre-update backup record.'
    echo "Pre-update backup: $recorded"
    [[ -d "$recorded" && ! -L "$recorded" ]] || fail 'The recorded backup directory is unavailable.'
}

finish() {
    if [[ -n "$stage" && -d "$stage/previous" && ! -d data ]]; then
        mv "$stage/previous" data
    fi
    discard_stage
    if [[ -f "$paused" ]]; then
        echo 'Maintenance is incomplete. Run sudo deploy/lamp/maintenance.sh status and check the error before restarting services.' >&2
    fi
}

main() {
    [[ "$EUID" == 0 ]] || fail 'Run as root.'
    cd "$(dirname "$0")/../.."
    [[ "$PWD" == /var/www/runalyze ]] || fail 'Expected an installation in /var/www/runalyze.'
    source deploy/lamp/backup.sh
    backups=/var/backups/runalyze
    cron=/etc/cron.d/runalyze
    paused=/etc/cron.d/runalyze.disabled
    stage=
    exec 9<.
    case "${1:-}" in
        status)
            [[ $# == 1 ]] || fail 'Expected status without arguments.'
            flock -n -s 9 || fail 'Maintenance is in progress.'
            show_status
            return
            ;;
        backup)
            flock -n -s 9 || fail 'Maintenance is in progress.'
            shift
            scheduled_backup "$@"
            return
            ;;
        verify)
            [[ $# == 2 ]] || fail 'Expected verify BACKUP.'
            flock -n -s 9 || fail 'Maintenance is in progress.'
            lock_backups_for_reading
            verify_backup "$2"
            return
            ;;
    esac

    local preview=false
    if [[ $# == 3 && ( "$1" == update || "$1" == restore ) && "$3" == --dry-run ]]; then
        preview=true
        flock -n -s 9 || fail 'Maintenance is in progress.'
        trap discard_stage EXIT
    else
        flock -w 120 9 || fail 'Another job is running.'
        trap finish EXIT
    fi
    git diff --quiet HEAD -- || fail 'Commit or discard tracked changes before maintenance.'
    [[ -d data && ! -L data && -d var && ! -L var ]] || fail 'Expected data and var directories.'
    [[ ! -e .env.local.php && ! -e .env.prod.local ]] || fail 'Use only .env.local for overrides.'
    check_configuration .env.local
    case "${1:-}" in
        resume)
            [[ $# == 1 ]] || fail 'Expected resume without arguments.'
            revision="$(git rev-parse HEAD)"
            can_resume "$revision" || fail 'Cannot resume this installation. Check the maintenance status.'
            start_installation "$revision"
            return
            ;;
        update)
            [[ ( $# == 2 || "$preview" == true ) && "$2" != -* && ! -e "$paused" ]] ||
                fail 'Expected update RELEASE [--dry-run] on a running installation.'
            select_release "$2"
            ;;
        restore)
            if [[ "$preview" == true ]]; then
                lock_backups_for_reading
            else
                [[ $# == 3 && "$3" == --confirm-restore ]] ||
                    fail 'Expected restore BACKUP --dry-run or restore BACKUP --confirm-restore.'
            fi
            stage_backup "$2"
            if grep -Fxq 'MAINTENANCE=true' "$stage/.env.local"; then
                echo 'The saved .env.local sets MAINTENANCE=true. The site will remain in maintenance mode after recovery.' >&2
            fi
            ;;
        *) fail 'Use status, resume, backup --keep COUNT, verify BACKUP, update RELEASE [--dry-run] or restore BACKUP (--dry-run | --confirm-restore).' ;;
    esac

    check_prerequisites "$1"
    if [[ "$preview" == true ]]; then
        preview_changes "$1"
        return
    fi
    if [[ "$1" == restore ]]; then
        chown -R www-data:www-data "$stage/data"
        chown root:www-data "$stage/.env.local"
        chmod 640 "$stage/.env.local"
    fi

    if [[ -f "$cron" ]]; then
        local previous
        previous="$(git rev-parse HEAD)"
        mv "$cron" "$paused"
        backup_marker "$previous" >> "$paused"
    fi
    service apache2 stop
    service php8.5-fpm stop
    safety="$(create_backup "$backups")"
    verify_backup "$safety"
    if [[ "$1" == update ]]; then
        # The paused schedule survives restore attempts and is removed on success.
        printf '\n# Pre-update backup: %s\n' "$safety" >> "$paused"
    fi
    # Revoke permission to resume before any code or database changes, even for a same-revision restore.
    sed -i '/^# Safety backup pending: /d' "$paused"
    echo "Safety backup: $safety"
    git switch --detach "$revision"
    composer install --no-dev --no-scripts --optimize-autoloader --no-interaction --no-progress
    env GOBIN=/usr/local/bin CGO_ENABLED=0 go install -C tools/fit-decoder -trimpath .

    if [[ "$1" == restore ]]; then
        mariadb --execute='DROP DATABASE runalyze; CREATE DATABASE runalyze CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        gzip -dc "$2/database.sql.gz" | mariadb runalyze
        mv data "$stage/previous"
        mv "$stage/data" data
        mv "$stage/.env.local" .env.local
    fi
    console cache:clear
    if [[ "$1" == update ]]; then
        console doctrine:migrations:migrate
        console messenger:setup-transports
    fi
    start_installation "$revision"
}

# Read all functions before switching the checkout that contains this script.
main "$@"
