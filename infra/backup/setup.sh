#!/bin/bash
# One-time setup of nightly off-site backups to rsync.net. Needs an rsync.net
# account. From your machine:
#
#   scp -r infra/backup root@<droplet>:/root/
#   ssh -t root@<droplet> 'bash /root/backup/setup.sh <rsync.net user> <rsync.net host>'
#
# Safe to re-run: keeps the existing key, password and repository.
set -euo pipefail

CONF=/etc/0brien-backup
HERE=$(cd "$(dirname "$0")" && pwd)
user=${1:?usage: setup.sh <rsync.net user> <rsync.net host>}
host=${2:?usage: setup.sh <rsync.net user> <rsync.net host>}

[[ $EUID -eq 0 ]] || { echo "run as root" >&2; exit 1; }
DEBIAN_FRONTEND=noninteractive apt-get install -yq restic >/dev/null
install -d -m 700 "$CONF"

if [[ ! -f $CONF/id_ed25519 ]]; then
    ssh-keygen -q -t ed25519 -N '' -C 0brien-backup -f "$CONF/id_ed25519"
fi
echo "Add this public key in the rsync.net account manager:"
echo
cat "$CONF/id_ed25519.pub"
echo
read -r -p "Press Enter once it's added: " _

ssh-keyscan -t ed25519 "$host" 2>/dev/null >"$CONF/known_hosts.new"
[[ -s $CONF/known_hosts.new ]] || { echo "couldn't reach $host" >&2; exit 1; }
ssh-keygen -lf "$CONF/known_hosts.new"
echo "Compare with https://www.rsync.net/resources/notices/hostkeys.html"
read -r -p "Does it match? [y/N]: " ok
[[ $ok == [yY] ]] || { rm -f "$CONF/known_hosts.new"; echo "not trusted, stopping" >&2; exit 1; }
mv "$CONF/known_hosts.new" "$CONF/known_hosts"

if [[ ! -f $CONF/restic-password ]]; then
    # Never rotated: it encrypts everything already in the repository.
    (umask 077 && openssl rand -base64 48 >"$CONF/restic-password")
fi
printf 'RESTIC_REPOSITORY=%s\n' "sftp:$user@$host:0brien-backup" >"$CONF/repo.env"
chmod 600 "$CONF/repo.env"

# shellcheck disable=SC1091
source "$CONF/repo.env"
export RESTIC_REPOSITORY RESTIC_PASSWORD_FILE="$CONF/restic-password"
sftp="ssh -i $CONF/id_ed25519 -o UserKnownHostsFile=$CONF/known_hosts -o StrictHostKeyChecking=yes -o BatchMode=yes -s sftp"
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
