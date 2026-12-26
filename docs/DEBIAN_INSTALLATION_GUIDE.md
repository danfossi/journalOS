# JournalOS — Complete Debian Installation Guide (From Scratch)

This guide installs **JournalOS**, the **native PHP 8.4 ML Engine**, the **LLM REST / MCP server**, and an optional **local Ollama LLM** on a clean **Debian 13 (Trixie)** or **Debian 12 (Bookworm)** server with zero pre-installed dependencies.

> **Hardware baseline:** 2+ vCPUs, 4 GB RAM (8 GB+ recommended if running a local 7B LLM via Ollama), 20 GB+ SSD. **No GPU is required** for JournalOS or the built-in PHP 8.4 ML Engine.

---

## 1. Base System Packages

Update the system and install core utilities, SQLite, Nginx, and Supervisor:

```bash
sudo apt update && sudo apt full-upgrade -y
sudo apt install -y \
  ca-certificates curl git unzip tar sqlite3 \
  nginx certbot python3-certbot-nginx \
  supervisor cron lsb-release apt-transport-https
```

Verify SQLite has **FTS5** full-text search compiled in:

```bash
sqlite3 :memory: "CREATE VIRTUAL TABLE t USING fts5(body); INSERT INTO t VALUES ('journalos'); SELECT * FROM t WHERE t MATCH 'journalos';"
```

Expected output: `journalos`.

---

## 2. Install PHP 8.4 & Required Extensions

### Option A — Debian 13 (Trixie, native PHP 8.4)

```bash
sudo apt install -y \
  php8.4-cli php8.4-fpm php8.4-sqlite3 php8.4-mbstring \
  php8.4-xml php8.4-curl php8.4-zip php8.4-intl \
  php8.4-bcmath php8.4-gd php8.4-opcache php8.4-readline
```

### Option B — Debian 12 (Bookworm, via Sury repository)

```bash
sudo curl -sSLo /usr/share/keyrings/deb.sury.org-php.gpg https://packages.sury.org/php/apt.gpg
echo "deb [signed-by=/usr/share/keyrings/deb.sury.org-php.gpg] https://packages.sury.org/php/ $(lsb_release -sc) main" | sudo tee /etc/apt/sources.list.d/php.list
sudo apt update
sudo apt install -y \
  php8.4-cli php8.4-fpm php8.4-sqlite3 php8.4-mbstring \
  php8.4-xml php8.4-curl php8.4-zip php8.4-intl \
  php8.4-bcmath php8.4-gd php8.4-opcache php8.4-readline
```

Verify PHP 8.4 and critical extensions (`zip`, `pdo_sqlite`, `mbstring`, `intl`, `openssl`):

```bash
php -v
php -m | grep -E 'pdo_sqlite|sqlite3|zip|mbstring|intl|gd|opcache|curl|xml|bcmath'
```

Tune PHP-FPM upload limits for large chat exports / attachments (50 MB+):

```bash
sudo tee /etc/php/8.4/fpm/conf.d/99-journalos.ini > /dev/null <<'INI'
upload_max_filesize = 64M
post_max_size = 72M
memory_limit = 512M
max_execution_time = 120
INI
sudo systemctl restart php8.4-fpm
```

---

## 3. Install Composer 2 & Node.js 22 LTS

```bash
# Composer 2
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
composer --version

# Node.js 22 LTS (for Vite / Tailwind v4 frontend builds)
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash -
sudo apt install -y nodejs
node -v && npm -v
```

---

## 4. Clone & Configure JournalOS

```bash
sudo mkdir -p /var/www/journalos
sudo chown -R "$USER":"$USER" /var/www/journalos
git clone https://github.com/danfossi/journalOS.git /var/www/journalos
cd /var/www/journalos
```

Install backend and frontend dependencies and compile assets:

```bash
composer install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build
```

Create `.env`, generate `APP_KEY`, and initialize SQLite:

```bash
cp .env.example .env
php artisan key:generate

touch database/database.sqlite
mkdir -p storage/app/private/ml_artifacts storage/app/private/backups
```

Edit `.env` to set your production/self-hosted values:

```dotenv
APP_NAME=JournalOS
APP_ENV=production
APP_DEBUG=false
APP_URL=https://journal.example.com   # or http://192.168.1.50

DB_CONNECTION=sqlite
DB_DATABASE=/var/www/journalos/database/database.sqlite

QUEUE_CONNECTION=database
SESSION_DRIVER=database
CACHE_STORE=database

# Native PHP 8.4 CPU-only Machine Learning Engine
ML_ENABLED=true
ML_RUNTIME=native_php
ML_GPU_ENABLED=false
ML_MAX_TRAINING_ROWS=5000
```

Run migrations and warm Laravel caches:

```bash
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Set ownership and write permissions for Nginx / PHP-FPM (`www-data`):

```bash
sudo chown -R www-data:www-data /var/www/journalos/storage /var/www/journalos/bootstrap/cache /var/www/journalos/database
sudo chmod -R ug+rwX /var/www/journalos/storage /var/www/journalos/bootstrap/cache /var/www/journalos/database
```

> **CRITICAL:** Back up your `APP_KEY` immediately (or download the offline Decrypt Key Bundle from **Journal Settings → Backups & Export**). Encrypted journal modules cannot be decrypted if `APP_KEY` is lost.

---

## 5. Configure Nginx + PHP-FPM

Create `/etc/nginx/sites-available/journalos`:

```nginx
server {
    listen 80;
    server_name journal.example.com;  # replace with domain or LAN IP
    root /var/www/journalos/public;

    index index.php;
    charset utf-8;
    client_max_body_size 72M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_read_timeout 120;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Enable and reload Nginx:

```bash
sudo ln -sf /etc/nginx/sites-available/journalos /etc/nginx/sites-enabled/journalos
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t
sudo systemctl reload nginx
```

For HTTPS with Let's Encrypt (public domains):

```bash
sudo certbot --nginx -d journal.example.com
```

---

## 6. Queue Worker & Daily Scheduler

Create a systemd service for background jobs (`/etc/systemd/system/journalos-worker.service`):

```ini
[Unit]
Description=JournalOS Queue Worker
After=network.target

[Service]
User=www-data
Group=www-data
WorkingDirectory=/var/www/journalos
ExecStart=/usr/bin/php /var/www/journalos/artisan queue:work --queue=high,default,low --sleep=3 --tries=3 --timeout=120
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

Enable and start the worker:

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now journalos-worker.service
sudo systemctl status journalos-worker.service
```

Enable the Laravel Scheduler cron (powers daily `04:30` predictive intelligence evaluation and ML retraining):

```bash
(sudo crontab -u www-data -l 2>/dev/null; echo "* * * * * cd /var/www/journalos && php artisan schedule:run >> /dev/null 2>&1") | sudo crontab -u www-data -
```

---

## 7. Verify the Built-In PHP 8.4 ML Engine

JournalOS includes a **local-first, CPU-only PHP 8.4 ML Engine** with HMAC-SHA256 signed JSON artifacts — no Python venv, TensorFlow, PyTorch, or GPU required.

Test the predictive + ML maintenance cycle once you have created a journal and logged entries:

```bash
sudo -u www-data php /var/www/journalos/artisan journalos:run-predictive-intelligence --retrain-ml
```

You can also inspect, train, evaluate, and roll back all 7 models in the web UI under **Life OS → Owner Intelligence → ML Engine**.

---

## 8. Optional: Local LLM Setup with Ollama

Install Ollama to enable local narrative synthesis in **AI Assistant & Insights**, **People Intelligence**, **Mobile Daily Synthesis**, and **Recommendations Hub (ML + AI)**:

```bash
curl -fsSL https://ollama.com/install.sh | sh
sudo systemctl enable --now ollama

# Pull a fast, capable local model (adjust based on RAM)
ollama pull qwen2.5:7b          # ~4.7 GB RAM — recommended default
# ollama pull llama3.1:8b       # alternative general model
# ollama pull qwen2.5:3b        # lightweight option for 4 GB RAM hosts
```

Bind Ollama locally (default `127.0.0.1:11434`) and verify:

```bash
curl http://127.0.0.1:11434/api/tags
```

In JournalOS, open **Journal Settings → LLM access**, enable **Local LLM**, select provider **Ollama**, set endpoint `http://127.0.0.1:11434`, model `qwen2.5:7b`, and click **Test Connection**.

---

## 9. Android Companion Agent (Optional)

If you distribute a self-hosted Android companion APK on your LAN:

1. Place the compiled APK at `/var/www/journalos/public/journalos-agent.apk`.
2. Pair devices in **Journal Settings → Mobile Agent**.
3. Control collector permissions and AI processing consent per device.

---

## 10. Backups, Updates & Smoke-Test Checklist

### Automated SQLite Backup Example

Use SQLite's online backup API (safe while JournalOS is running):

```bash
sqlite3 /var/www/journalos/database/database.sqlite ".backup /var/backups/journalos-$(date +%F).sqlite"
```

You can also download full SQLite snapshots, portable JSON/AES-256-GCM archives, or **Selective ZIP Exports (raw originals + processed data)** directly from **Journal Settings → Backups & Export**, and inspect disk/DB usage in **Journal Settings → Statistics & Storage**.

### Updating JournalOS

```bash
cd /var/www/journalos
git pull origin main
composer install --no-dev --optimize-autoloader --no-interaction
npm ci && npm run build
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
sudo systemctl restart php8.4-fpm journalos-worker.service
```

### Final Smoke-Test Checklist

- [ ] `http://<host>/` opens cleanly and registration/login works.
- [ ] **Theme switcher** (`System` / `Light` / `Dark`) persists across page reloads.
- [ ] **Journal Settings → Statistics & Storage** shows SQLite DB size, table counts, and explorers.
- [ ] **Journal Settings → LLM access** returns `HTTP 200` on `/llm/{accessKey}` and `/llm/{accessKey}/mcp` (`tools/list` lists 76 tools: 39 Read + 37 Write).
- [ ] **Life OS → Owner Intelligence → ML Engine** and **Recommendations Hub** render without errors.
- [ ] `sudo systemctl is-active nginx php8.4-fpm journalos-worker.service` returns `active`.
