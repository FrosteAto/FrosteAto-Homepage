#!/bin/bash
# One-time setup of nightly off-site backups to an SFTP host (a Hetzner
# Storage Box with "SSH support" on, or rsync.net). From your machine:
#
#   scp -r infra/backup root@<droplet>:/root/
#   ssh -t root@<droplet> 'bash /root/backup/setup.sh <user> <host> [port]'
#
# Hetzner Storage Box: port 23. rsync.net: port 22 (the default).
# Safe to re-run: keeps the existing key, password and repository.
set -euo pipefail

CONF=/etc/0brien-backup
HERE=$(cd "$(dirname "$0")" && pwd)
user=${1:?usage: setup.sh <user> <host> [port]}
host=${2:?usage: setup.sh <user> <host> [port]}
port=${3:-22}
[[ $port =~ ^[0-9]+$ && $user$host =~ ^[A-Za-z0-9._-]+$ ]] || { echo "bad user, host or port" >&2; exit 1; }

[[ $EUID -eq 0 ]] || { echo "run as root" >&2; exit 1; }
DEBIAN_FRONTEND=noninteractive apt-get install -yq restic >/dev/null
install -d -m 700 "$CONF"

if [[ ! -f $CONF/id_ed25519 ]]; then
    ssh-keygen -q -t ed25519 -N '' -C 0brien-backup -f "$CONF/id_ed25519"
fi
echo "This server's backup key (add it to the backup host if it isn't already):"
echo
cat "$CONF/id_ed25519.pub"
echo
read -r -p "Press Enter once it's added: " _

ssh-keyscan -p "$port" -t ed25519 "$host" 2>/dev/null >"$CONF/known_hosts.new"
[[ -s $CONF/known_hosts.new ]] || { echo "couldn't reach $host on port $port" >&2; exit 1; }
ssh-keygen -lf "$CONF/known_hosts.new"
echo "Compare with the host's published fingerprints:"
echo "  Hetzner:   https://docs.hetzner.com/storage/storage-box/general/#ssh-host-keys"
echo "  rsync.net: https://www.rsync.net/resources/notices/hostkeys.html"
read -r -p "Does it match? [y/N]: " ok
[[ $ok == [yY] ]] || { rm -f "$CONF/known_hosts.new"; echo "not trusted, stopping" >&2; exit 1; }
mv "$CONF/known_hosts.new" "$CONF/known_hosts"

if [[ ! -f $CONF/restic-password ]]; then
    # Never rotated: it encrypts everything already in the repository.
    (umask 077 && openssl rand -base64 48 >"$CONF/restic-password")
fi
cat >"$CONF/repo.env" <<ENV
RESTIC_REPOSITORY=sftp:$user@$host:0brien-backup
SFTP_TARGET=$user@$host
SFTP_PORT=$port
ENV
chmod 600 "$CONF/repo.env"

# shellcheck disable=SC1091
source "$CONF/repo.env"
export RESTIC_REPOSITORY RESTIC_PASSWORD_FILE="$CONF/restic-password"
sftp="ssh -i $CONF/id_ed25519 -p $SFTP_PORT -o UserKnownHostsFile=$CONF/known_hosts -o StrictHostKeyChecking=yes -o BatchMode=yes $SFTP_TARGET -s sftp"
if restic -o sftp.command="$sftp" cat config >/dev/null 2>&1; then
    echo "Repository exists, reusing it."
else
    restic -o sftp.command="$sftp" init
fi

install -m 755 "$HERE/0brien-backup" /usr/local/bin/0brien-backup
install -m 644 "$HERE/0brien-backup.service" "$HERE/0brien-backup.timer" /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now 0brien-backup.timer

echo
echo "Save this restic password in your password manager now. Without it the"
echo "backups can't be read, and it only exists on this droplet:"
echo
cat "$CONF/restic-password"
echo
echo "Back up now: systemctl start 0brien-backup && journalctl -u 0brien-backup -n 20"
