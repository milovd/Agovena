---
title: Install Agovena
description: Install Agovena on Ubuntu, Debian, Rocky Linux or AlmaLinux with the installer or step by step, with PHP-FPM, MariaDB, Nginx or Apache and HTTPS.
order: 30
---

:::callout tip
From v0.1.0 an installer sets up the whole server for you. The manual steps below do exactly the same by hand. Both are tested on every supported system in the Agovena release checks.
:::

Check the [supported systems on the Server requirements page](/docs/requirements) first. Both paths below need a fresh server with one of these systems, root access through `sudo`, and a domain name whose DNS record points to the server when you want HTTPS.

:::paths Choose an installation path
Installer | One command asks a few server questions, sets up PHP-FPM, MariaDB, Nginx or Apache, the queue worker, the scheduler, HTTPS and the firewall, and ends with a setup link for the web installer. | #install-with-the-installer
Manual installation | The same setup step by step, with the exact commands for each system. | #manual-installation
Docker Compose | Agovena, MariaDB, Redis, worker and scheduler in one stack. Not verified by the project. | /docs/docker
:::

## Install with the installer

Download the installer of the latest release, check it against the published checksum and run it:

```bash ci=skip
cd /tmp
curl -fsSLO https://github.com/milovd/Agovena/releases/latest/download/install.sh
curl -fsSLO https://github.com/milovd/Agovena/releases/latest/download/checksum.txt
sha256sum -c --ignore-missing checksum.txt
sudo bash install.sh
```

`sha256sum` must print `install.sh: OK`. Do not run the installer when it prints anything else.

The installer first checks that the server runs a supported system and refuses others. Then it asks only about the server:

1. The domain name of the store.
2. The web server: Nginx or Apache.
3. The database: a new local MariaDB database with a generated password, or an existing database (host, port, name, user and password). The database password prompt is hidden.
4. Whether to request a Let's Encrypt certificate now, with the email address for its notices.
5. Whether to turn on the firewall and allow only SSH, HTTP and HTTPS.
6. The release to install: `latest`, or a version such as `v0.1.0`.

It shows a summary and changes nothing until you confirm. It then installs the packages, downloads the release, checks the archive and its SBOM against `checksum.txt`, and sets up everything the manual steps below describe, except the store itself. It checks the result with `agovena:doctor` and ends with a one-time setup link:

```text
Open this one-time setup link:

  https://store.example/install?token=3f9c0d...
```

Open the link in your browser. It starts the web installer, the same seven steps as after a manual installation: Getting started, Account, Store, Selling, Locale, Branding and Theme. There you create the owner account and choose the store name, what you sell, the language, currency and timezone, your logo and the Theme. When you finish, it downloads the Modules for what you sell from the [package repository](/docs/packages).

The setup link keeps the store yours until you have set it up:

- Until the setup is finished, `/install` refuses every visitor without the link, so nobody who finds the server first can create the owner account.
- The link works for 24 hours and in one browser: the first browser that opens it keeps it. Another browser sees "This setup link is already in use".
- Agovena stores only a hash of it on the server, never the link itself. It is not in `.env` or in the installer log; the installer shows it on the terminal only.
- Finishing the web installer deletes it, and `/install` then returns a 404 page.
- The access log of the web server records the link once, when you open it. That copy is of no use to anyone else: the link then only works in your browser, and only until the setup is finished.

Lost the link, or did it expire? Create a new one on the server. It replaces the previous link, also when that one was already opened:

```bash ci=skip
sudo -u agovena php /var/www/agovena/artisan agovena:setup-link
```

- The full output is in `/var/log/agovena-install.log` (readable by root only). Passwords and the setup link never appear in it, on the command line or in the process list.
- When a step fails, the installer names the step and stops. Fix the cause and run it again: the database, `.env`, `APP_KEY` and any data are kept, and finished steps are repeated safely. When the store was not set up yet, it ends with a new setup link.
- Running it again on an installed store only repeats the server setup, for example to add HTTPS later with `--ssl yes`. It keeps the owner account and the store data and prints no setup link. It does not update the store; follow [updates](/docs/updates) for a newer release.

For automation, `--non-interactive` asks nothing and also sets up the store on the command line (`--store-setup cli`), so there is no setup link and no web installer. Every question has an option or environment variable. Passwords are only accepted from the environment or from a file, never as an option:

```bash ci=skip
export AGOVENA_ADMIN_PASSWORD='use-a-password-manager'
sudo --preserve-env=AGOVENA_ADMIN_PASSWORD bash install.sh --non-interactive \
  --domain store.example --webserver nginx --admin-email owner@example.com \
  --timezone Europe/Brussels --ssl yes --firewall yes
```

To script the server setup but still set up the store in the browser, add `--store-setup web` to `--non-interactive` and leave out the owner and store options; the installer then ends with the setup link. Run `bash install.sh --help` for all options.

## Manual installation

Run the steps in order on the server. Replace `store.example` with your domain in every step. Commands that differ per system are in tabs.

### 1. Install the packages

The release archive already contains the PHP dependencies (`vendor/`) and the built frontend assets, so the server needs no Composer, Node.js or npm.

:::tabs
:::tab Ubuntu 24.04
```bash
sudo apt-get update
sudo apt-get install -y ca-certificates curl tar unzip git \
  mariadb-server mariadb-client \
  php8.3-cli php8.3-fpm php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-intl php8.3-bcmath php8.3-gd
sudo systemctl enable --now mariadb php8.3-fpm
```
:::
:::tab Ubuntu 22.04
```bash
sudo apt-get update
sudo apt-get install -y ca-certificates curl tar unzip git software-properties-common
# PHP 8.3 from the PHP packaging PPA: Ubuntu 22.04 itself has PHP 8.1.
sudo env LC_ALL=C.UTF-8 add-apt-repository -y ppa:ondrej/php
# MariaDB 11.4 from the MariaDB repository: Ubuntu 22.04 itself has MariaDB 10.6.
sudo install -d -m 0755 /etc/apt/keyrings
sudo curl -fsSLo /etc/apt/keyrings/mariadb.asc https://mariadb.org/mariadb_release_signing_key.pgp
printf '%s\n' 'Types: deb' 'URIs: https://deb.mariadb.org/11.4/ubuntu' 'Suites: jammy' 'Components: main' \
  'Signed-By: /etc/apt/keyrings/mariadb.asc' | sudo tee /etc/apt/sources.list.d/mariadb.sources > /dev/null
sudo apt-get update
sudo apt-get install -y mariadb-server mariadb-client \
  php8.3-cli php8.3-fpm php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-intl php8.3-bcmath php8.3-gd
sudo systemctl enable --now mariadb php8.3-fpm
```
:::
:::tab Debian 13
```bash
sudo apt-get update
sudo apt-get install -y ca-certificates curl tar unzip git \
  mariadb-server mariadb-client \
  php8.4-cli php8.4-fpm php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-intl php8.4-bcmath php8.4-gd
sudo systemctl enable --now mariadb php8.4-fpm
```
:::
:::tab Debian 12
```bash
sudo apt-get update
sudo apt-get install -y ca-certificates curl tar unzip git
# PHP 8.3 from packages.sury.org: Debian 12 itself has PHP 8.2.
curl -fsSLo /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb
sudo dpkg -i /tmp/debsuryorg-archive-keyring.deb
echo 'deb [signed-by=/usr/share/keyrings/debsuryorg-archive-keyring.gpg] https://packages.sury.org/php/ bookworm main' \
  | sudo tee /etc/apt/sources.list.d/php-sury.list > /dev/null
sudo apt-get update
sudo apt-get install -y mariadb-server mariadb-client \
  php8.3-cli php8.3-fpm php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-intl php8.3-bcmath php8.3-gd
sudo systemctl enable --now mariadb php8.3-fpm
```
:::
:::tab Rocky Linux 9 and AlmaLinux 9
```bash
sudo dnf install -y tar unzip git policycoreutils-python-utils
# PHP 8.3 and MariaDB 10.11 from the AppStream module streams.
sudo dnf module reset -y php mariadb
sudo dnf module enable -y php:8.3 mariadb:10.11
sudo dnf install -y mariadb-server mariadb \
  php-cli php-fpm php-mysqlnd php-mbstring php-xml php-intl php-bcmath php-gd php-pecl-zip php-process php-opcache
sudo systemctl enable --now mariadb php-fpm
```
:::
:::

The PPA, packages.sury.org and the MariaDB repository are third-party package repositories. Keep them updated with the rest of the system.

Check that PHP is 8.3 or 8.4 and that no required extension is missing. The loop prints nothing when everything is there:

```bash
php -v
PHP_MODULES="$(php -m)"
for ext in bcmath ctype curl dom fileinfo intl mbstring openssl pdo_mysql tokenizer xml xmlwriter zip; do
  grep -qix "$ext" <<< "$PHP_MODULES" || echo "Missing PHP extension: $ext"
done
```

### 2. Download Agovena

Create a system user for Agovena. PHP-FPM, the queue worker and the scheduler run as this user, and only `storage/` and `bootstrap/cache/` are writable for it:

```bash
sudo useradd --system --user-group --home-dir /var/www/agovena --no-create-home --shell /usr/sbin/nologin agovena
```

Download the newest published release with its SBOM, check both against `checksum.txt` and unpack it to `/var/www/agovena`:

```bash
cd /tmp
curl -fsSLO https://github.com/milovd/Agovena/releases/latest/download/checksum.txt
ARCHIVE="$(awk '$2 ~ /^agovena-[0-9.]+\.tar\.gz$/ {print $2}' checksum.txt)"
curl -fsSLO "https://github.com/milovd/Agovena/releases/latest/download/${ARCHIVE}"
curl -fsSLO "https://github.com/milovd/Agovena/releases/latest/download/${ARCHIVE%.tar.gz}.sbom.cdx.json"
sha256sum -c --ignore-missing checksum.txt
sudo mkdir -p /var/www/agovena
sudo tar --no-same-owner -xzf "/tmp/${ARCHIVE}" -C /var/www/agovena --strip-components=1
```

`sha256sum` must print `OK` for the archive and the SBOM (`.sbom.cdx.json`, the list of every dependency in the release). Stop when it prints `FAILED`.

### 3. Create the database and `.env`

Create the database and its user with a generated password, then write `.env` with that password. Run this block in one go: the password only lives in this shell until it is in `.env`.

```bash
cd /var/www/agovena
DB_PASSWORD="$(head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n')"
sudo mariadb <<SQL
CREATE DATABASE agovena CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'agovena'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON agovena.* TO 'agovena'@'localhost';
SQL
sudo cp .env.example .env
sudo sed -i -E '/^(APP_ENV|APP_DEBUG|APP_URL|LOG_LEVEL|DB_[A-Z]+|QUEUE_CONNECTION|CACHE_STORE|QUEUE_OUTBOX_FALLBACK_[A-Z]+)=/d' .env
sudo tee -a .env > /dev/null <<EOF

APP_ENV=production
APP_DEBUG=false
APP_URL=http://store.example
LOG_LEVEL=info
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=agovena
DB_USERNAME=agovena
DB_PASSWORD=${DB_PASSWORD}
QUEUE_CONNECTION=database
CACHE_STORE=database
QUEUE_OUTBOX_FALLBACK_SHARED=true
QUEUE_OUTBOX_FALLBACK_DISK=local
EOF
unset DB_PASSWORD
sudo php artisan key:generate --force
```

`APP_URL` switches to `https://` in step 9. Keep a copy of `.env` with your backups: without its `APP_KEY`, encrypted data such as provider credentials cannot be read. Never generate a new `APP_KEY` on an existing store. Configure the mail transport (`MAIL_*`) before you open the store; the [configuration guide](/docs/configuration) lists the settings.

### 4. Set the ownership

The code belongs to root and is read-only for Agovena. Only `storage/` and `bootstrap/cache/` are writable for the `agovena` user, and `.env` is readable for it but not for other users:

```bash
cd /var/www/agovena
sudo chown -R root:root /var/www/agovena
sudo chown -R agovena:agovena storage bootstrap/cache
sudo chmod -R u+rwX,g+rwX storage bootstrap/cache
sudo chown root:agovena .env
sudo chmod 0640 .env
sudo ln -sfn /var/www/agovena/storage/app/public /var/www/agovena/public/storage
```

Do not use `chmod 777`.

**Rocky Linux and AlmaLinux with SELinux.** SELinux is on by default on these systems (`getenforce` prints `Enforcing`). Allow the web server to write to `storage/` and `bootstrap/cache/`, and to connect to MariaDB and to payment, shipping and package servers:

```bash os=rhel ci=selinux
sudo semanage fcontext -a -t httpd_sys_rw_content_t '/var/www/agovena/storage(/.*)?'
sudo semanage fcontext -a -t httpd_sys_rw_content_t '/var/www/agovena/bootstrap/cache(/.*)?'
sudo restorecon -R /var/www/agovena
sudo setsebool -P httpd_can_network_connect=1 httpd_can_network_connect_db=1
```

Do not turn SELinux off to make Agovena work.

### 5. Install the store

Prepare the database, install the Modules for your store presets and create the owner account. The owner password prompt is hidden, and the password reaches Agovena through standard input, so it is not in your shell history or the process list. Replace the name, email address, store name, language (`en` or `nl`), timezone, currency and presets with your own:

```bash
cd /var/www/agovena
sudo -u agovena php artisan migrate --force
sudo -u agovena php artisan agovena:package-install --presets=physical,downloadable
read -rsp 'Owner password: ' OWNER_PASSWORD && echo
printf '%s' "$OWNER_PASSWORD" | sudo -u agovena php artisan agovena:install --no-interaction --password-file=- \
  --name="Store owner" --email=owner@example.com --site-name="My Store" \
  --locale=en --timezone=Europe/Brussels --currency=EUR --presets=physical,downloadable
unset OWNER_PASSWORD
```

The presets are `physical`, `digital`, `downloadable`, `hosting`, `subscriptions`, `events` and `custom`. `agovena:package-install` downloads the Modules that `digital`, `downloadable`, `hosting` and `events` need from the [Agovena package repository](/docs/packages); the other presets need none. Add extra packages by id, for example `sudo -u agovena php artisan agovena:package-install mollie`, and list them with `--list`. The owner password needs at least 10 characters with upper and lower case letters, a number and a symbol.

You can also skip `agovena:install` here and finish in the browser, in the web installer with seven steps: Getting started, Account, Store, Selling, Locale, Branding and Theme. Until it is finished, anyone who reaches `http://store.example/install` could create the owner account. So create a setup link before you configure the web server in step 7:

```bash ci=skip
cd /var/www/agovena
sudo -u agovena php artisan migrate --force
sudo -u agovena php artisan agovena:setup-link
```

After step 7, open the link it prints instead of `/install`. Without a setup link, for example on shared hosting without SSH, `/install` stays open to every visitor until the setup is finished: finish it right after uploading, and keep the site offline or behind a password until then. An installed store refuses a second installation: `agovena:install` stops with `Agovena is already installed.` and `/install` returns a 404 page.

`agovena:install` prints an `Admin:` address that ends in `/admin/login`; it redirects to `/login`, the sign-in page for the owner. To create an Owner account later, run `sudo -u agovena php artisan agovena:create-owner owner@example.com --name="Store owner"` on the server. It asks for the password. If a user with that email address exists, the command resets its name and password and replaces its roles with Owner, so run it only for a person you trust.

### 6. Configure PHP-FPM

Agovena gets its own PHP-FPM pool that runs as the `agovena` user, with a 20 MB upload limit:

:::tabs
:::tab Debian and Ubuntu
```bash
PHP_V="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
sudo tee "/etc/php/${PHP_V}/fpm/pool.d/agovena.conf" > /dev/null <<'EOF'
[agovena]
user = agovena
group = agovena
listen = /run/php/agovena.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = dynamic
pm.max_children = 20
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 4
chdir = /var/www/agovena
php_admin_value[upload_max_filesize] = 20M
php_admin_value[post_max_size] = 20M
php_admin_value[memory_limit] = 256M
EOF
sudo systemctl restart "php${PHP_V}-fpm"
```
:::
:::tab Rocky Linux and AlmaLinux
```bash
sudo tee /etc/php-fpm.d/agovena.conf > /dev/null <<'EOF'
[agovena]
user = agovena
group = agovena
listen = /run/php-fpm/agovena.sock
listen.acl_users = apache,nginx
listen.mode = 0660
pm = dynamic
pm.max_children = 20
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 4
chdir = /var/www/agovena
php_admin_value[upload_max_filesize] = 20M
php_admin_value[post_max_size] = 20M
php_admin_value[memory_limit] = 256M
EOF
sudo systemctl restart php-fpm
```
:::
:::

### 7. Configure the web server

Choose one web server. Never run Nginx and Apache on the same ports. The document root is always `/var/www/agovena/public`, never `/var/www/agovena`.

:::tabs Choose your system and web server
:::tab Nginx on Debian and Ubuntu
```bash
sudo apt-get install -y nginx
sudo tee /etc/nginx/sites-available/agovena > /dev/null <<'EOF'
server {
    listen 80;
    listen [::]:80;
    server_name store.example;
    root /var/www/agovena/public;

    index index.php;
    charset utf-8;
    client_max_body_size 20M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location ~ ^/storage/.*\.php$ { deny all; }
    location ~ /\.(?!well-known).* { deny all; }
    location ~* /(?:composer\.(?:json|lock)|package(?:-lock)?\.json|artisan)$ { deny all; }

    location ~ \.php$ {
        try_files $uri =404;
        include fastcgi_params;
        fastcgi_pass unix:/run/php/agovena.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        fastcgi_hide_header X-Powered-By;
    }
}
EOF
sudo ln -sfn /etc/nginx/sites-available/agovena /etc/nginx/sites-enabled/agovena
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t
sudo systemctl enable --now nginx
sudo systemctl reload nginx
```
:::
:::tab Apache on Debian and Ubuntu
```bash
sudo apt-get install -y apache2
sudo a2enmod proxy_fcgi setenvif rewrite headers
sudo tee /etc/apache2/sites-available/agovena.conf > /dev/null <<'EOF'
<VirtualHost *:80>
    ServerName store.example
    DocumentRoot /var/www/agovena/public
    DirectoryIndex index.php
    LimitRequestBody 20971520

    <Directory /var/www/agovena>
        Require all denied
    </Directory>

    <Directory /var/www/agovena/public>
        AllowOverride All
        Require all granted
        Options -Indexes +FollowSymLinks
    </Directory>

    <FilesMatch "^\.">
        Require all denied
    </FilesMatch>

    <FilesMatch "\.php$">
        SetHandler "proxy:unix:/run/php/agovena.sock|fcgi://localhost/"
    </FilesMatch>
</VirtualHost>
EOF
sudo a2ensite agovena.conf
sudo a2dissite 000-default.conf
sudo apachectl configtest
sudo systemctl enable --now apache2
sudo systemctl reload apache2
```
:::
:::tab Nginx on Rocky Linux and AlmaLinux
```bash
sudo dnf install -y nginx
sudo tee /etc/nginx/conf.d/agovena.conf > /dev/null <<'EOF'
server {
    listen 80;
    listen [::]:80;
    server_name store.example;
    root /var/www/agovena/public;

    index index.php;
    charset utf-8;
    client_max_body_size 20M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location ~ ^/storage/.*\.php$ { deny all; }
    location ~ /\.(?!well-known).* { deny all; }
    location ~* /(?:composer\.(?:json|lock)|package(?:-lock)?\.json|artisan)$ { deny all; }

    location ~ \.php$ {
        try_files $uri =404;
        include fastcgi_params;
        fastcgi_pass unix:/run/php-fpm/agovena.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        fastcgi_hide_header X-Powered-By;
    }
}
EOF
sudo nginx -t
sudo systemctl enable --now nginx
sudo systemctl reload nginx
```
:::
:::tab Apache on Rocky Linux and AlmaLinux
```bash
sudo dnf install -y httpd
sudo tee /etc/httpd/conf.d/agovena.conf > /dev/null <<'EOF'
<VirtualHost *:80>
    ServerName store.example
    DocumentRoot /var/www/agovena/public
    DirectoryIndex index.php
    LimitRequestBody 20971520

    <Directory /var/www/agovena>
        Require all denied
    </Directory>

    <Directory /var/www/agovena/public>
        AllowOverride All
        Require all granted
        Options -Indexes +FollowSymLinks
    </Directory>

    <FilesMatch "^\.">
        Require all denied
    </FilesMatch>

    <FilesMatch "\.php$">
        SetHandler "proxy:unix:/run/php-fpm/agovena.sock|fcgi://localhost/"
    </FilesMatch>
</VirtualHost>
EOF
sudo apachectl configtest
sudo systemctl enable --now httpd
sudo systemctl reload httpd
```
:::
:::

If the configuration test fails, fix the reported line before you reload. A `502 Bad Gateway` (Nginx) or `503 Service Unavailable` (Apache) means the web server cannot reach the PHP-FPM socket of step 6. The [Nginx](/docs/nginx) and [Apache](/docs/apache) guides explain the configuration and add caching and compression.

### 8. Start the queue worker and the scheduler

Agovena needs a queue worker for mail, webhooks, subscriptions and provisioning, and the scheduler every minute. Both run as systemd services:

```bash
sudo tee /etc/systemd/system/agovena-queue.service > /dev/null <<'EOF'
[Unit]
Description=Agovena queue worker
After=network.target mariadb.service

[Service]
Type=simple
User=agovena
Group=agovena
WorkingDirectory=/var/www/agovena
ExecStart=/usr/bin/php /var/www/agovena/artisan queue:work --sleep=1 --tries=3 --timeout=60 --backoff=5 --max-time=3600
Restart=always
RestartSec=5
TimeoutStopSec=70
KillSignal=SIGTERM

[Install]
WantedBy=multi-user.target
EOF
sudo tee /etc/systemd/system/agovena-scheduler.service > /dev/null <<'EOF'
[Unit]
Description=Agovena scheduler (runs due tasks)
After=network.target mariadb.service

[Service]
Type=oneshot
User=agovena
Group=agovena
WorkingDirectory=/var/www/agovena
ExecStart=/usr/bin/php /var/www/agovena/artisan schedule:run --no-interaction
EOF
sudo tee /etc/systemd/system/agovena-scheduler.timer > /dev/null <<'EOF'
[Unit]
Description=Run the Agovena scheduler every minute

[Timer]
OnCalendar=*-*-* *:*:00
AccuracySec=1s

[Install]
WantedBy=timers.target
EOF
sudo systemctl daemon-reload
sudo systemctl enable --now agovena-queue.service agovena-scheduler.timer
```

Check them with `systemctl status agovena-queue.service` and `systemctl list-timers agovena-scheduler.timer`. After every update, restart the worker with `sudo systemctl restart agovena-queue.service`. A cronjob (`* * * * * cd /var/www/agovena && php artisan schedule:run`) for the `agovena` user works too; use the timer or the cronjob, not both. See [queue workers and scheduled tasks](/docs/queues-scheduler).

### 9. Open the firewall and turn on HTTPS

Allow SSH, HTTP and HTTPS. If SSH listens on another port than 22, allow that port first, or you lock yourself out:

:::tabs
:::tab Debian and Ubuntu
```bash
sudo apt-get install -y ufw
sudo ufw allow 22/tcp
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw --force enable
```
:::
:::tab Rocky Linux and AlmaLinux
```bash
sudo dnf install -y firewalld
sudo systemctl enable --now firewalld
sudo firewall-cmd --permanent --add-service=ssh --add-service=http --add-service=https
sudo firewall-cmd --reload
```
:::
:::

Point the DNS record of `store.example` to the server, then install Certbot for your web server and request the certificate:

:::tabs Choose your system and web server
:::tab Nginx on Debian and Ubuntu
```bash
sudo apt-get install -y certbot python3-certbot-nginx
```
```bash ci=skip
sudo certbot --nginx -d store.example --redirect
```
:::
:::tab Apache on Debian and Ubuntu
```bash
sudo apt-get install -y certbot python3-certbot-apache
```
```bash ci=skip
sudo certbot --apache -d store.example --redirect
```
:::
:::tab Nginx on Rocky Linux and AlmaLinux
```bash
sudo dnf install -y epel-release
sudo dnf install -y certbot python3-certbot-nginx
```
```bash ci=skip
sudo certbot --nginx -d store.example --redirect
```
:::
:::tab Apache on Rocky Linux and AlmaLinux
```bash
sudo dnf install -y epel-release
sudo dnf install -y certbot python3-certbot-apache mod_ssl
```
```bash ci=skip
sudo certbot --apache -d store.example --redirect
```
:::
:::

Certbot asks for an email address for expiry notices, sets up the HTTPS site, redirects HTTP to HTTPS and installs a renewal timer. Then switch Agovena to HTTPS and test the renewal:

```bash ci=skip
cd /var/www/agovena
sudo sed -i 's|^APP_URL=.*|APP_URL=https://store.example|' .env
echo 'SESSION_SECURE_COOKIE=true' | sudo tee -a .env > /dev/null
sudo -u agovena php artisan config:clear
sudo certbot renew --dry-run
```

The [HTTPS guide](/docs/ssl) covers the security headers, HSTS and reverse proxies.

### 10. Check the installation

Run the scheduler once, so its heartbeat exists, and run the Agovena checks:

```bash
cd /var/www/agovena
sudo systemctl start agovena-scheduler.service
sudo -u agovena php artisan agovena:doctor
curl -sS -o /dev/null -w '%{http_code}\n' http://store.example/
```

Every required check must pass and the last command must print `200` (or `301` after step 9). `WARN` lines for the `log` mail transport or for HTTP clear once mail and HTTPS are configured.

`agovena:doctor` checks the PHP version and extensions, `APP_KEY`, write access, the database and its migrations, the public storage link, the scheduler heartbeat, debug mode and more. It does not check that the web server or the queue worker runs: `systemctl status nginx` (or `apache2`, `httpd`) and `systemctl status agovena-queue.service` do.

## After installation

1. Sign in at `https://store.example/login` with the owner account and turn on two-factor authentication. See [getting started](/docs/getting-started).
2. [Add the first product](/docs/catalog) and [configure payments](/docs/payments).
3. [Set up backups](/docs/backups-restore), including `.env`.
4. Read [updates](/docs/updates) before you install a newer release.

## Source checkout

Developers who build Agovena themselves need Composer 2 and Node.js 22.12 or newer on the build machine: check out a release tag, run `composer install --no-dev --optimize-autoloader`, `npm ci` and `npm run build`, then continue with step 3. Do not use `composer update` on a server, and do not use the moving `main` branch for a store.
