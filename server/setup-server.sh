#!/usr/bin/env bash
# One-time setup for a fresh Ubuntu/Debian VPS that will host small PHP sites.
# Run as root:   bash setup-server.sh
#
# It installs Apache + PHP, a firewall, automatic security updates, a folder for
# the domain, and a free HTTPS certificate. Safe to run again if something fails.
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then echo "Run this as root (or with sudo)."; exit 1; fi
if ! command -v apt-get >/dev/null; then echo "This script is for Ubuntu or Debian. Stop here and tell Claude which system the server runs."; exit 1; fi

read -rp "Domain to set up [nateandkerry.wedding]: " DOMAIN
DOMAIN=${DOMAIN:-nateandkerry.wedding}
read -rp "Your email (Let's Encrypt uses it for certificate expiry notices): " EMAIL

SITE=/var/www/$DOMAIN
export DEBIAN_FRONTEND=noninteractive

echo; echo "== Installing web software =="
apt-get update -y
apt-get install -y apache2 php libapache2-mod-php php-mbstring certbot python3-certbot-apache ufw unattended-upgrades rsync
a2enmod rewrite >/dev/null

echo; echo "== Automatic security updates =="
cat > /etc/apt/apt.conf.d/20auto-upgrades <<'EOF'
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
EOF

echo; echo "== Deploy user (GitHub will publish the site as this user; it has no password) =="
id deploy >/dev/null 2>&1 || adduser --disabled-password --gecos "" deploy
install -d -m 700 -o deploy -g deploy /home/deploy/.ssh
touch /home/deploy/.ssh/authorized_keys
chown deploy:deploy /home/deploy/.ssh/authorized_keys
chmod 600 /home/deploy/.ssh/authorized_keys

echo; echo "== Site folder: $SITE =="
# deploy owns the files; the web server's group can write, so PHP can create the data folder
install -d -m 2775 -o deploy -g www-data "$SITE"
if [ ! -e "$SITE/index.html" ] && [ ! -e "$SITE/index.php" ]; then
  echo "<!doctype html><meta charset=utf-8><title>$DOMAIN</title><p style='font:18px system-ui;margin:3em'>$DOMAIN is set up. The site will appear here soon.</p>" > "$SITE/index.html"
  chown deploy:www-data "$SITE/index.html"
fi

cat > "/etc/apache2/sites-available/$DOMAIN.conf" <<EOF
<VirtualHost *:80>
    ServerName $DOMAIN
    ServerAlias www.$DOMAIN
    DocumentRoot $SITE
    <Directory $SITE>
        AllowOverride All
        Require all granted
        Options -Indexes
    </Directory>
    ErrorLog \${APACHE_LOG_DIR}/$DOMAIN-error.log
    CustomLog \${APACHE_LOG_DIR}/$DOMAIN-access.log combined
</VirtualHost>
EOF
a2ensite "$DOMAIN" >/dev/null
a2dissite 000-default >/dev/null 2>&1 || true
apache2ctl configtest
systemctl reload apache2

echo; echo "== Firewall: allow only SSH and web traffic =="
ufw allow OpenSSH >/dev/null
ufw allow "Apache Full" >/dev/null
ufw --force enable

echo; echo "== HTTPS certificate =="
if [ -n "$EMAIL" ]; then
  certbot --apache --non-interactive --agree-tos -m "$EMAIL" --redirect -d "$DOMAIN" -d "www.$DOMAIN" \
  || certbot --apache --non-interactive --agree-tos -m "$EMAIL" --redirect -d "$DOMAIN" \
  || echo "!! Could not get a certificate yet. Usually this means DNS hasn't finished pointing here. Wait a bit and run this script again."
else
  echo "No email given, skipping. Run the script again with an email to turn on HTTPS."
fi

echo
echo "Done. Open http://$DOMAIN in a browser: you should see a line saying it is set up."
echo "Site folder: $SITE     PHP: $(php -r 'echo PHP_VERSION;')"
