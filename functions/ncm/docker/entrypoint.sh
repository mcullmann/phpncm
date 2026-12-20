#!/bin/sh
set -e
# pass the container environment (database, NCM key) to Apache and cron
env | grep -E '^(IPAM_|NCM_|TZ=)' | sed 's/^/export /; s/=/="/; s/$/"/' > /etc/apache2/ncm-env
grep -q ncm-env /etc/apache2/envvars || echo '. /etc/apache2/ncm-env' >> /etc/apache2/envvars
env | grep -E "^(IPAM_|NCM_)" > /etc/environment || true
chmod 600 /etc/environment
chmod 600 /etc/apache2/ncm-env
cron
exec apachectl -D FOREGROUND
