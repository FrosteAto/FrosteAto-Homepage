#!/bin/bash
# CrowdSec on the droplet: bans IPs that brute-force SSH or probe the site
# (read from Caddy's access logs), plus CrowdSec's community blocklist.
# Consume-only: nothing about this server is shared back. Safe to re-run.
#
#   scp infra/crowdsec-setup.sh root@<droplet>:/root/ && ssh root@<droplet> bash /root/crowdsec-setup.sh
#
# Undo: apt-get purge crowdsec crowdsec-firewall-bouncer-iptables
set -euo pipefail

[[ $EUID -eq 0 ]] || { echo "run as root" >&2; exit 1; }
logs=$(docker volume inspect -f '{{.Mountpoint}}' 0brien_caddy_data)

if ! command -v cscli &>/dev/null; then
    # CrowdSec's own package repository (Ubuntu's copy is years old).
    curl -fsSL https://install.crowdsec.net -o /tmp/crowdsec-repo.sh
    sh /tmp/crowdsec-repo.sh
    rm -f /tmp/crowdsec-repo.sh
    DEBIAN_FRONTEND=noninteractive apt-get install -yq crowdsec
fi
DEBIAN_FRONTEND=noninteractive apt-get install -yq crowdsec-firewall-bouncer-iptables

cscli collections install crowdsecurity/linux crowdsecurity/sshd crowdsecurity/caddy

cat >/etc/crowdsec/acquis.d/caddy.yaml <<YAML
filenames:
  - $logs/access.log
  - $logs/admin-access.log
labels:
  type: caddy
YAML

# Consume the community blocklist, share nothing back.
if ! grep -q '^ *sharing: false' /etc/crowdsec/config.yaml; then
    sed -i '/credentials_path: \/etc\/crowdsec\/online_api_credentials.yaml/a\      sharing: false' /etc/crowdsec/config.yaml
fi
cscli console disable --all 2>/dev/null || true

# Docker's published ports (80/443) bypass INPUT, so bans must also go in DOCKER-USER.
bouncer=/etc/crowdsec/bouncers/crowdsec-firewall-bouncer.yaml
if ! grep -q '^ *- DOCKER-USER' "$bouncer"; then
    # Drop only the '#', keeping the indentation the other list items use.
    sed -i 's/^\( *\)#\( *- DOCKER-USER\)/\1\2/' "$bouncer"
fi
grep -q '^ *- DOCKER-USER' "$bouncer" || { echo "couldn't add DOCKER-USER to $bouncer; add it under iptables_chains by hand" >&2; exit 1; }
mkdir -p /etc/systemd/system/crowdsec-firewall-bouncer.service.d
printf '[Unit]\nAfter=docker.service\n' >/etc/systemd/system/crowdsec-firewall-bouncer.service.d/after-docker.conf
systemctl daemon-reload

systemctl restart crowdsec
systemctl restart crowdsec-firewall-bouncer
sleep 5

echo
cscli metrics show acquisition 2>/dev/null || cscli metrics | head -20
iptables -S DOCKER-USER | grep -i crowdsec >/dev/null && echo "DOCKER-USER: crowdsec rule in place" || echo "DOCKER-USER: no crowdsec rule yet, check: systemctl status crowdsec-firewall-bouncer" >&2
cscli capi status || true
echo "Banned right now: cscli decisions list. Unban: cscli decisions delete --ip <ip>"
