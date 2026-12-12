#!/bin/bash
# Rebuilds the whole site on a new, empty server from a backup: settings,
# uploaded images, certificates and the database. Run setup.sh first (giving
# it your saved restic password), then:
#
#   bash /root/backup/restore.sh            # newest backup
#   bash /root/backup/restore.sh <ID>       # a specific one (0brien-restic snapshots)
set -euo pipefail

DIR=/opt/0brien
VOLUMES=(backend_media backend_media_thumbnails backend_media_music_covers backend_media_recipes caddy_data)
snapshot=${1:-latest}

[[ $EUID -eq 0 ]] || { echo "run as root" >&2; exit 1; }
command -v 0brien-restic >/dev/null || { echo "run setup.sh first" >&2; exit 1; }
if [[ -f $DIR/docker-compose.yml ]] && [[ -n $(cd "$DIR" && docker compose ps -q 2>/dev/null) ]]; then
    echo "The site is already running here. This is for an empty server; to undo" >&2
    echo "a single change, see 'Restoring' in infra/backup/README.md instead." >&2
    exit 1
fi

stage=$(mktemp -d /var/tmp/0brien-restore.XXXXXX)
trap 'rm -rf "$stage"' EXIT
echo "== downloading backup $snapshot"
0brien-restic restore "$snapshot" --target "$stage"

echo "== settings"
mkdir -p "$DIR"
cp -a "$stage$DIR/." "$DIR/"
cd "$DIR"

echo "== images and certificates"
docker compose pull -q
docker compose create # makes the empty volumes
for v in "${VOLUMES[@]}"; do
    src="$stage/var/lib/docker/volumes/0brien_$v/_data"
    [[ -d $src ]] || { echo "backup has no $v, skipping it" >&2; continue; }
    cp -a "$src/." "$(docker volume inspect -f '{{.Mountpoint}}' "0brien_$v")/"
done

echo "== database"
docker compose up -d postgres
# Over TCP: while the image is still initialising it only listens on a socket.
for _ in $(seq 60); do
    # shellcheck disable=SC2016 # expanded inside the container
    docker compose exec -T postgres sh -c 'pg_isready -q -h 127.0.0.1 -U "$POSTGRES_USER"' && break
    sleep 2
done
# shellcheck disable=SC2016
docker compose exec -T postgres sh -c 'psql -q -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB"' \
    <"$stage/var/lib/0brien-backup/db.sql"

echo "== starting the site"
docker compose up -d
echo
echo "Restored. Point your DNS at this server if its IP changed; Caddy keeps"
echo "its certificates, so HTTPS works as soon as DNS does."
