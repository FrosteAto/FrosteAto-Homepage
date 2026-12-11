#!/bin/bash
# One-time hardening for the droplet. Safe to re-run. From your machine:
#
#   scp infra/deploy.sh infra/droplet-setup.sh root@<droplet>:/root/
#   ssh root@<droplet> 'DEPLOY_KEY="ssh-ed25519 AAAA... github-deploy" bash /root/droplet-setup.sh'
#
# DEPLOY_KEY is the public half of the key whose private half goes in the
# DEPLOY_SSH_KEY repo secret. Optional ADMIN_USER: an existing sudo user with
# an SSH key; when set, root SSH login is turned off.
#
# Keep your current SSH session open until a fresh login works.
set -euo pipefail

DIR=/opt/0brien
HERE=$(cd "$(dirname "$0")" && pwd)
DEPLOY_KEY=${DEPLOY_KEY:?set DEPLOY_KEY to the deploy public key}
ADMIN_USER=${ADMIN_USER:-}

[[ $EUID -eq 0 ]] || { echo "run as root" >&2; exit 1; }
[[ -f $DIR/.env && -f $HERE/deploy.sh ]] || { echo "need $DIR/.env and deploy.sh next to this script" >&2; exit 1; }
# One line, no options: anything else could smuggle in an unrestricted key.
[[ $DEPLOY_KEY =~ ^ssh-ed25519\ [A-Za-z0-9+/=]+(\ [^\"]*)?$ && $DEPLOY_KEY != *[$'\n\r']* ]] ||
    { echo "DEPLOY_KEY must be one ssh-ed25519 public key line" >&2; exit 1; }

echo "== packages"
apt-get update -q
DEBIAN_FRONTEND=noninteractive apt-get install -yq jq curl unattended-upgrades
cat >/etc/apt/apt.conf.d/20auto-upgrades <<'CONF'
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
CONF

echo "== deploy user"
id deploy &>/dev/null || useradd --create-home --shell /bin/sh deploy
usermod -aG docker deploy
install -o root -g root -m 755 "$HERE/deploy.sh" /usr/local/bin/0brien-deploy
# Root-owned, so the deploy user can't add keys or lift the restriction.
install -d -o root -g root -m 755 /home/deploy/.ssh
printf 'restrict,command="/usr/local/bin/0brien-deploy" %s\n' "$DEPLOY_KEY" >/home/deploy/.ssh/authorized_keys
chown root:root /home/deploy/.ssh/authorized_keys
chmod 644 /home/deploy/.ssh/authorized_keys

chgrp deploy "$DIR/.env"
chmod 640 "$DIR/.env"
touch "$DIR/.deployed-tag"
chown deploy:deploy "$DIR/docker-compose.yml" "$DIR/Caddyfile" "$DIR/.deployed-tag"

echo "== sshd"
# Post-quantum key exchange only, newest first, from what this OpenSSH supports.
supported=$(ssh -Q kex)
kex=
for k in mlkem768x25519-sha256 sntrup761x25519-sha512 sntrup761x25519-sha512@openssh.com; do
    if grep -qxF "$k" <<<"$supported"; then kex=${kex:+$kex,}$k; fi
done
root_login=prohibit-password
if [[ -n $ADMIN_USER ]]; then
    if grep -qw sudo <<<"$(id -nG "$ADMIN_USER" 2>/dev/null)" && [[ -s $(getent passwd "$ADMIN_USER" | cut -d: -f6)/.ssh/authorized_keys ]]; then
        root_login=no
    else
        echo "ADMIN_USER=$ADMIN_USER isn't a sudo user with an SSH key; leaving root login on" >&2
    fi
fi
conf=/etc/ssh/sshd_config.d/10-hardening.conf
{
    echo "PasswordAuthentication no"
    echo "KbdInteractiveAuthentication no"
    echo "PermitRootLogin $root_login"
    echo "MaxAuthTries 3"
    echo "LoginGraceTime 20"
    echo "X11Forwarding no"
    if [[ -n $kex ]]; then echo "KexAlgorithms $kex"; fi
} >"$conf"
[[ -n $kex ]] || echo "this OpenSSH has no post-quantum key exchange; KexAlgorithms left alone" >&2
if ! sshd -t; then
    rm -f "$conf"
    echo "sshd rejected the new settings; removed $conf, nothing changed" >&2
    exit 1
fi
systemctl try-reload-or-restart ssh

ip=$(ip route get 1.1.1.1 | awk '{for (i = 1; i < NF; i++) if ($i == "src") print $(i + 1)}')
echo
echo "Done. Repo secrets:"
echo "  DEPLOY_HOST        $ip"
echo "  DEPLOY_KNOWN_HOSTS $ip $(cut -d' ' -f1,2 /etc/ssh/ssh_host_ed25519_key.pub)"
echo "  DEPLOY_SSH_KEY     the private half of DEPLOY_KEY"
echo "Root login: $root_login. Key exchange: ${kex:-unchanged}."
echo "Now remove the old GitHub key from /root/.ssh/authorized_keys."
