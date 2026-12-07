<p align="center">
  <img src="docs/banner.png" alt="MegaforBB" width="100%">
</p>

<p align="center">
  <strong>Powerful, Secure, and Fast Community Forum</strong><br>
  A free, self-hosted community forum that combines a classic forum experience with modern enterprise-grade infrastructure.
</p>

<p align="center">
  <a href="https://www.megaforbb.org">Website</a> ·
  <a href="https://github.com/MegaforBB/MegaforBB/releases">Download</a> ·
  <a href="https://www.megaforbb.org/news">News</a> ·
  <a href="https://github.com/MegaforBB/themes">Themes</a> ·
  <a href="https://github.com/MegaforBB/plugins">Plugins</a> ·
  <a href="https://github.com/MegaforBB/MegaforBB/issues">Report a Bug</a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/version-1.12.15-blue" alt="Version 1.12.15">
  <img src="https://img.shields.io/badge/PHP-%3E%3D8.2-777BB4?logo=php&logoColor=white" alt="PHP 8.2+">
  <img src="https://img.shields.io/badge/license-MegaforBB%201.0-35c5dc" alt="MegaforBB License 1.0">
</p>

---

## Repositories

| Repository | Contents |
|---|---|
| [MegaforBB/MegaforBB](https://github.com/MegaforBB/MegaforBB) | Core: kernel, application, admin panel and the `default` theme |
| [MegaforBB/themes](https://github.com/MegaforBB/themes) | Additional frontend themes |
| [MegaforBB/plugins](https://github.com/MegaforBB/plugins) | Plugins (Blog, SEO Pro, Showcase, Data Import and more) |

The release download contains all three together.

---

## About

**MegaforBB** is a community forum platform built on the enterprise-grade **Forecor** hybrid kernel. It combines Symfony Dependency Injection and Event Dispatcher with Laravel Eloquent ORM, with a strong focus on security, performance, and extensibility.

| Link | URL |
|------|-----|
| Website | [megaforbb.org](https://www.megaforbb.org) |
| GitHub repository | [github.com/MegaforBB/MegaforBB](https://github.com/MegaforBB/MegaforBB) |
| Downloads | [Releases](https://github.com/MegaforBB/MegaforBB/releases) |
| News & announcements | [megaforbb.org/news](https://www.megaforbb.org/news) |

---

## Key Features

### Forum & Community
- Category and subforum structure, topic prefixes, tags
- Private topics, scheduled publishing, Q&A mode
- Article / blog categories and portal homepage
- Private messaging (PM), inbox, and quota management
- Member profiles, reputation system, profile comments, profile viewers
- Online members, member list, activity feed
- Announcements, ad slots, widget system
- Multi-language support (Turkish and English included)

### Security
- **Attack Mode** — activates the strictest security presets in RAM during an attack
- Early-layer global rate limiting and **RTBH** (IP blocklist)
- NDJSON file-based security audit logs (no DB load, automatic rotation)
- Security headers (X-Frame-Options, nosniff, XSS protection, HSTS)
- CSRF protection, captcha, Stop Forum Spam integration
- Admin 2FA, invitation system, role and permission management
- Censorship / word filtering, file verification manifest

### Performance & Infrastructure
- File or **Redis** cache (APP_URL-based prefix isolation)
- HTML/CSS/JS minification (HtmlMinifier)
- PHP gzip compression, Varnish-compatible setup
- **Meilisearch** full-text search integration
- S3-compatible file storage (Flysystem)

### Extensibility
- Plugin architecture via Event Dispatcher and **PluginLoader**
- Twig-based theme engine with template inheritance
- Optional [plugins](https://github.com/MegaforBB/plugins): blog, SEO, showcase, idea board and more
- Documentation module (tree-structured pages)
- RSS feed import
- One-click updates from the admin panel with signed packages, backup and automatic rollback

### Admin Panel
- Forum, user, role, permission, and moderation tools
- Theme management, PWA settings, SEO / Open Graph
- Backups, cron jobs, error logs
- Contact messages, email templates
- Critical error alerts via Telegram webhook

---

## Architecture

MegaforBB runs on the **Forecor** hybrid kernel:

```
Request → public/index.php (Front Controller)
        → Forecor\Core\Application
        → Symfony DI (ContainerBuilder + auto-wiring)
        → Symfony Router & Event Dispatcher
        → Illuminate Eloquent ORM (database)
        → Twig (themes) + App layer (controllers / services / models)
```

| Layer | Technology |
|-------|------------|
| Core DI | Symfony DependencyInjection |
| Routing & Events | Symfony Routing, Event Dispatcher |
| Database | Illuminate Database (Eloquent) |
| Templates | Twig 3 |
| Search | Meilisearch (optional) |
| Cache | File / Redis |
| Storage | Local / AWS S3 (Flysystem) |

---

## Requirements

| Component | Minimum |
|-----------|---------|
| PHP | 8.2+ (recommended: 8.3) |
| Database | MySQL 5.7+ / MariaDB 10.3+ |
| Web server | Apache (mod_rewrite) or Nginx |
| PHP extensions | PDO, mbstring, json, openssl, curl, gd or imagick; sodium, zip and zlib for updates |

**Optional (recommended for production):**

- Redis — cache and sessions
- Meilisearch — full-text search
- Varnish — HTTP cache layer

---

## Installation

Download the latest release from [GitHub Releases](https://github.com/MegaforBB/MegaforBB/releases).

### 1. Upload the files

Extract `MegaforBB-<version>.zip` and upload its contents to your hosting account. Point the web root at `public/`.

### 2. Import the database

Import `megaforbb-database.zip` with phpMyAdmin or the `mysql` client. It disables foreign key checks while importing.

### 3. Configure the environment file

On your hosting, rename `.env-simple` to `.env` and edit its contents to match your website:

```env
APP_NAME=MegaforBB
APP_ENV=Production
APP_DEBUG=false
APP_URL=https://forum.example.com
APP_KEY=                    # A strong random key
APP_LOCALE=en
APP_TIMEZONE=UTC

DB_HOST=127.0.0.1
DB_DATABASE=forum_db
DB_USERNAME=forum_user
DB_PASSWORD=your_password

CACHE_DRIVER=file           # or redis
SESSION_DRIVER=file
MEILISEARCH_HOST=http://127.0.0.1:7700
```

### 4. Default admin credentials

| Field | Value |
|-------|-------|
| Username | `Megadmin` |
| Email | `hello@megaforbb.org` |
| Password | `125478!!` |

> **Change the password immediately after your first login.**

The admin panel is available at `/admin` by default (configurable via `ADMIN_PATH`).

### 5. Apply database migrations

```bash
php Forecor/bin/migrate.php
```

Without shell access, use **Admin → Tools → System update → Update database**.

### 6. Clear the cache

Clear the application cache and your server's opcode cache after installation. You can also use **Performance → Clear Cache** in the admin panel.

---

That's it — **MegaforBB is ready to use. Enjoy!**

### Optional: Cron job

For scheduled tasks (RSS imports, scheduled topics, etc.), set up a cron job to run every 5 minutes:

```bash
*/5 * * * * php /path/to/forum/public/cron.php
```

You can also trigger cron from the **Cronjobs** section in the admin panel.

---

## Updating

**Admin → Tools → System update → Update now.** The updater verifies the package signature, backs up files and database, applies the release and rolls back on failure. Installations older than 1.2.0 have no updater: copy the release files over once, then run the migrations.

---

## Directory Structure

```
MegaforBB/
├── App/                  # Application layer (controllers, models, services, migrations)
├── Forecor/              # Hybrid kernel (DI, router, bootstrap)
├── Inc/
│   ├── Lang/             # Language files (tr, en)
│   ├── Plugin/           # Plugins (from MegaforBB/plugins)
│   └── Template/         # Themes (frontend + admin)
├── Route/                # Web, admin, and API route definitions
├── public/               # Front controller and static assets
├── Content/              # Cache, logs, backups, build
├── Library/vendor/       # Composer dependencies
├── .env                  # Environment configuration
└── .htaccess             # Apache rules (nginx.vhost example included)
```

---

## Themes and Plugins

- Themes go in `Inc/Template/frontend/<name>/` and are activated under **Themes** in the admin panel. See [MegaforBB/themes](https://github.com/MegaforBB/themes).
- Plugins go in `Inc/Plugin/<Name>/` and are enabled under **Tools → Plugins**. See [MegaforBB/plugins](https://github.com/MegaforBB/plugins) and the [plugin development guide](docs/EKLENTI-GELISTIRME-KILAVUZU.md) (Turkish).

---

## Development

Install dependencies for a development environment:

```bash
composer install
```

Optional dev tools:

```bash
composer require --dev squizlabs/php_codesniffer friendsofphp/php-cs-fixer phpstan/phpstan
```

With `APP_DEBUG=true`, errors are shown in detail via **Whoops**. In production, use `APP_DEBUG=false`; errors are written to `Content/storage/logs/`.

For upgrades or custom setups, migrations can be run manually:

```bash
php Forecor/bin/migrate.php
php Forecor/bin/migrate.php --status
```

---

## Tests

```bash
php -d extension=pdo_sqlite tools/regression-selftest.php
php tools/twig-lint.php
```

---

## Support & Contributing

MegaforBB is **free**. See the license below.

| | |
|---|---|
| Professional support | [megabre.com](https://megabre.com) |
| Bug reports | [GitHub Issues](https://github.com/MegaforBB/MegaforBB/issues) |
| News | [megaforbb.org/news](https://www.megaforbb.org/news) |

To contribute, open an issue first and send a pull request that closes it. See [CONTRIBUTING.md](CONTRIBUTING.md) and [SECURITY.md](SECURITY.md).

---

## License

MegaforBB is free under the [MegaforBB License 1.0](LICENSE). In short:

- The footer of your site must keep the visible, linked **MegaforBB** and **Megabre** credits.
- The software itself may not be sold; paid hosting, installation and customization services are allowed.
- Copies must keep the license and copyright notice.

---

<p align="center">
  <sub>© 2026 MegaforBB — Powerful, Secure, and Fast Community Forum</sub>
</p>
