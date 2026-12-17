#!/bin/sh
# The deploy key's forced command (see infra/droplet-setup.sh): the only thing
# GitHub Actions can run on the droplet. It sends a commit SHA; this deploys
# that commit's images and infra files, and only if the commit is on main.
#
# Installed by droplet-setup.sh, not by deploys, so a deploy can't change it.
set -eu

REPO=FrosteAto/FrosteAto-Homepage
DIR=/opt/0brien
cd "$DIR"

# One deploy at a time.
exec 9<"$0"
flock -n 9 || { echo "another deploy is running" >&2; exit 1; }

sha=${SSH_ORIGINAL_COMMAND:-}
case $sha in
    *[!0-9a-f]* | '') echo "expected a commit SHA" >&2; exit 1 ;;
esac
[ ${#sha} -eq 40 ] || { echo "expected a full 40-character commit SHA" >&2; exit 1; }

# A commit pushed to a fork is reachable through this repo's URLs too, so
# check it's actually on main.
status=$(curl -fsS "https://api.github.com/repos/$REPO/compare/$sha...main?per_page=1" | jq -r .status)
case $status in
    ahead | identical) ;;
    *) echo "$sha is not on main ($status)" >&2; exit 1 ;;
esac

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
for f in docker-compose.yml Caddyfile; do
    curl -fsS -o "$tmp/$f" "https://raw.githubusercontent.com/$REPO/$sha/infra/$f"
done

# Check everything before touching the running site.
IMAGE_TAG=$sha docker compose -f "$tmp/docker-compose.yml" --project-directory "$DIR" config -q
docker compose run --rm --no-deps -T -v "$tmp/Caddyfile:/tmp/new.Caddyfile:ro" \
    caddy caddy validate --config /tmp/new.Caddyfile --adapter caddyfile
# Every deploy brings ~900 MB of images. -a because old ones keep their commit
# tag, so they never count as dangling; images in use are kept.
docker image prune -af
IMAGE_TAG=$sha docker compose -f "$tmp/docker-compose.yml" --project-directory "$DIR" pull

prev=$(cat .deployed-tag 2>/dev/null || echo latest)
cp docker-compose.yml "$tmp/old-compose.yml"
cp Caddyfile "$tmp/old-Caddyfile"

# Written in place (not replaced) so Caddy's single-file bind mount sees the change.
put() { cat "$1" >docker-compose.yml; cat "$2" >Caddyfile; }
reload_caddy() { docker compose exec -T caddy caddy reload --config /etc/caddy/Caddyfile --adapter caddyfile; }

put "$tmp/docker-compose.yml" "$tmp/Caddyfile"
if ! IMAGE_TAG=$sha docker compose up -d --remove-orphans || ! reload_caddy; then
    echo "deploy of $sha failed, rolling back to $prev" >&2
    put "$tmp/old-compose.yml" "$tmp/old-Caddyfile"
    IMAGE_TAG=$prev docker compose up -d --remove-orphans
    reload_caddy || docker compose restart caddy
    exit 1
fi

echo "$sha" >.deployed-tag
logger -t 0brien-deploy "deployed $sha"
