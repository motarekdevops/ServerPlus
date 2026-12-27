<p align="center">
  <img src=".github/assets/logo.png" alt="ServerPlus logo" width="300"/>
</p>

# ServerPlus

**Free, open-source, agentless infrastructure monitoring for DevOps engineers.**

ServerPlus monitors your Linux servers over SSH — no agents to install, no accounts to create, no data leaving your machine. Run your own private instance, connect it to your servers, and get live health checks with alerts delivered to your own email or Telegram.

![License](https://img.shields.io/badge/license-MIT-blue.svg)
![Tests](https://github.com/motarekdevops/ServerPlus/actions/workflows/tests.yml/badge.svg)
![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4.svg)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20.svg)

---

## Why ServerPlus?

- **Agentless.** Everything is collected over SSH — nothing to install on monitored servers.
- **Private by design.** Runs entirely on your machine. Credentials, metrics, and alerts stay local.
- **Real checks, real commands.** CPU, RAM, disk, uptime, updates, and SSL are pulled live from standard Linux tools, not simulated.
- **Alerts where you want them.** Email and Telegram notifications with per-check thresholds and cooldowns.
- **No SSH work in your browser.** Every state-changing SSH action runs as a queued background job, so the UI stays responsive.
- **One command to run.** Docker builds the app, runs migrations, starts the queue worker and scheduler, and opens your browser.

---

## Features

- 🖥️ **Server management** — add, edit, group, delete, and connection-test servers from a clean admin panel
- 📊 **Live health checks** — CPU, RAM, disk, uptime, available updates, and SSL expiry on a schedule
- 🚦 **Visual health indicators** — 🟢 Healthy / 🟡 Warning / 🔴 Critical / ⚫ Offline status
- 🔔 **Alerting** — warning/critical thresholds per check, with email and Telegram delivery and cooldown protection
- 📜 **Alert history** — every triggered alert is logged and can be marked resolved
- 🔒 **SSL certificate monitoring** — expiry tracking per domain, dashboard banner, and one-click renewal via certbot over SSH
- 🐳 **Docker monitoring** — container inventory, CPU/memory stats, event history, live logs, and start/stop/restart/remove/create actions
- ☸️ **Kubernetes monitoring** — pod inventory across namespaces, phases/restarts, event history, pod logs, and pod deletion
- 🧩 **Template deployments** — reusable Docker, Compose, Kubernetes, Dockerfile, and Docker/kubectl command templates with placeholder rendering and a syntax-highlighted editor
- 🔍 **Deployment inspector** — view what is currently running on a server (containers and K8s workloads) with secrets masked
- 📈 **Metrics charts** — CPU/RAM/disk history and per-server stat widgets
- 🔐 **Encrypted secrets** — SSH private keys and Telegram bot tokens are encrypted at rest
- ⚙️ **Admin dashboard** — built on [Filament](https://filamentphp.com/)

---

## Screenshots

<img width="1424" height="752" alt="ServerPlus dashboard" src="https://github.com/user-attachments/assets/cc378da8-40a6-4def-a5c9-a6aac3cdea76" />

<p align="center">
  <img width="496" height="558" alt="ServerPlus login" src="https://github.com/user-attachments/assets/978baf84-40f0-4019-a655-4f0181c7ecc0" />
</p>

<p align="center">
  <img src=".github/assets/screenshots/servers.png" alt="ServerPlus server list" width="800"/>
</p>
<img width="854" height="580" alt="ServerPlus server checks" src="https://github.com/user-attachments/assets/73c4a3b2-936f-4f4e-95e4-18023c4c76e7" />

---

## Tech Stack

| Layer | Technology |
|---|---|
| Backend | Laravel 13 (PHP 8.3+) |
| Admin Panel | Filament 3 + Livewire 3 |
| Frontend Build | Vite + Tailwind CSS |
| Database | SQLite |
| SSH | phpseclib3 |
| Queue | Laravel Queue (database driver) |
| Scheduler | Laravel Scheduler |
| Containerisation | Docker & Docker Compose |
| Process Supervision | Supervisor (inside the container) |
| Dependency Install | Composer + npm |

---

## Quick Start (Docker — Recommended)

Docker builds the app, installs production dependencies, compiles frontend assets, runs migrations, seeds templates, creates an initial admin user, and launches the app, queue worker, and scheduler under Supervisor.

### Prerequisites

- [Docker](https://docs.docker.com/get-docker/) and [Docker Compose](https://docs.docker.com/compose/install/)

### Run it

```bash
git clone https://github.com/motarekdevops/ServerPlus.git
cd ServerPlus
./start.sh
```

`start.sh` will:

1. Create `.env` from `.env.example` if it is missing
2. Build the image (and pass `--rebuild` to force a rebuild)
3. Start the container with Docker Compose
4. Wait for the `/up` health endpoint and open the login page

Once it is up, log in at **http://localhost:8000/server-plus-dashboard** with:

- **Email:** `admin@serverplus.local`
- **Password:** `password`

> ⚠️ Change the default password immediately after your first login.

Stop the app with:

```bash
docker compose down
```

Rebuild after code changes with:

```bash
./start.sh --rebuild
```

The local `./database` directory and `.env` file are mounted into the container so your data and configuration persist across restarts. By default the app binds to `127.0.0.1:8000` only.

---

## Manual Installation (Without Docker)

### Prerequisites

- PHP 8.3+ with `pdo_sqlite`, `sqlite3`, `mbstring`, `zip`, `intl`, and `pcntl` extensions
- Composer
- Node.js 20+ and npm
- SQLite

### Steps

```bash
git clone https://github.com/motarekdevops/ServerPlus.git
cd ServerPlus

composer install
npm install
npm run build

cp .env.example .env
php artisan key:generate

touch database/database.sqlite
php artisan migrate
php artisan db:seed --class=ResourceTemplateSeeder

php artisan make:filament-user
```

Then run these in three separate terminals:

```bash
# Terminal 1 — the web app
php artisan serve

# Terminal 2 — queue worker (runs SSH jobs, alerts, and deployments)
php artisan queue:work

# Terminal 3 — scheduler (triggers checks every minute)
php artisan schedule:work
```

Visit **http://localhost:8000/server-plus-dashboard** and log in with the account you created.

For frontend development, run `npm run dev` instead of `npm run build` (or alongside `php artisan serve`).

---

## How It Works

1. **Add a server** — provide host, port, SSH username, private key, and optionally a domain and group. Choose which checks to run (CPU, RAM, disk, uptime, etc.).
2. **The scheduler runs every minute** — dispatches one `CheckServerJob` per server. Container and pod stats jobs run every 5 minutes.
3. **Queued jobs connect over SSH** — pull live metrics with standard Linux commands (`top`, `free`, `df`, `/proc/uptime`, `apt list --upgradable`, `openssl s_client`).
4. **The check engine evaluates results** — compares metrics against warning/critical thresholds. Uptime is informational only; for SSL, fewer days remaining means a worse status.
5. **Alerts fire and respect cooldowns** — critical results (and SSL warning/expiry) create an alert record and dispatch email/Telegram notifications. Duplicate alerts are suppressed for 30 minutes; recovered checks reset their cooldown.
6. **The dashboard updates** — server health, alerts, SSL banner, charts, containers, and pods update in the admin panel.

Queued jobs are unique per server, and scheduled tasks use `withoutOverlapping()` so slow SSH connections cannot pile up.

---

## Checks Reference

| Check | What it reads | Threshold behaviour |
|---|---|---|
| `cpu` | `top -bn1` CPU usage percentage | `>= critical` → critical; `>= warning` → warning |
| `ram` | `free` memory usage percentage | Same as CPU |
| `disk` | `df -h /` usage percentage | Same as CPU |
| `uptime` | `/proc/uptime` | Informational only; always `ok` |
| `updates` | Count of upgradable `apt` packages | Same as CPU |
| `ssl` | `openssl s_client` certificate dates for a domain | Fewer days remaining is worse; `<= critical_threshold` → critical; `<= alert_days_before` (or warning threshold) → warning |

Checks that fail (for example a missing command) are logged and skipped without stopping the remaining checks for that server.

---

## SSL Certificate Monitoring

ServerPlus can track SSL certificate expiry for any domain and warn you before it lapses.

1. Open a server and go to its **Checks** tab. Create a check with **Type = SSL**.
2. Enter the **domain** to monitor (e.g. `example.com`).
3. Set **Alert Days Before** — the warning window before expiry (e.g. `15`). When the certificate has fewer days remaining, a banner appears at the top of the dashboard.
4. Warning and critical SSL alerts are sent via your configured email/Telegram channels with the same cooldown protection.
5. Click **Renew Certificate** on the check to queue a renewal. ServerPlus will detect Nginx/Apache configuration for the domain, run `certbot renew` and reload the web server over SSH, then immediately re-check the certificate so the dashboard reflects the new expiry date.

> If the domain is not managed locally on the server (for example it is behind a hosting provider or reverse proxy), ServerPlus will report that no local web server was detected and you will need to renew it manually with that provider.

---

## Docker & Kubernetes Monitoring

### Docker

- Container inventory is synced over SSH from `docker ps -a` (with state and event history).
- CPU/memory stats come from `docker stats` every 5 minutes and are shown in the **Containers** page.
- Create, start, stop, restart, and remove actions are queued jobs; the page polls for updates.
- Container logs and event history can be viewed from the row actions.

### Kubernetes

- Pods are listed from `kubectl get pods -A` with phase, restart count, node, and event tracking.
- Pod CPU/memory stats use `kubectl top pods -A` (requires metrics-server).
- Pod logs and deletion are available from the **Pods** page; deletion runs in a queued job.

The SSH user needs permission to run `docker`/`kubectl` commands (for example membership in the `docker` group or a kubeconfig readable by that user).

---

## Templates & Deployments

**Templates** let you save reusable deployment blueprints and apply them to any server:

- Supported types: `docker` (single container), `compose` (Docker Compose), `k8s-deployment` (Kubernetes YAML), `dockerfile` (build an image), and `docker-command`/`k8s-command` (one plain `docker`/`kubectl` command per line).
- Template content uses `{{placeholder}}` variables rendered in the editor, which uses CodeJar + Prism for syntax highlighting.
- Applying a template dispatches a queued job and records the result in **Deployment History**.
- Secrets in template content, commands, and outputs are masked before being stored or displayed.
- Command templates reject shell operators (`;`, `&`, `|`, backticks, redirection) and only allow commands starting with `docker` or `kubectl`.

**Deployments** page:

- Load and inspect what is currently running on a server — Docker containers and Kubernetes workloads, including images, ports, volumes, networks, environment variable names (values masked), and resource settings.
- Browse the last 30 deployments, including rendered content and masked output.

---

## Configuring Alerts

Open **Alert Settings** in the admin panel to choose how notifications are delivered:

- **Email** — enter the recipient address and set your SMTP details in `.env` (`MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION`, `MAIL_FROM_ADDRESS`). Email notifications are queued.
- **Telegram** — create a bot with [@BotFather](https://t.me/BotFather), then enter the bot token and your chat ID (find it via [@userinfobot](https://t.me/userinfobot)).

The Telegram bot token is stored encrypted in the database. Delivery failures are logged without exposing the token and do not block other alert channels.

---

## Data Retention

Scheduled pruning (`php artisan model:prune`, daily) keeps the SQLite database small:

| Data | Retention |
|---|---|
| Check results | 30 days |
| Container events | 30 days |
| Pod events | 30 days |
| Container/server commands | 30 days |
| Resolved alerts | 90 days |
| Unresolved alerts | Never pruned |

---

## Project Structure

```text
app/
├── Filament/
│   ├── Pages/              # Containers, Pods, Templates, Deployments, Alert Settings
│   ├── Resources/          # ServerResource, AlertResource (with widgets & relation managers)
│   └── Widgets/            # Dashboard stats, SSL expiry banner, server health overview
├── Jobs/
│   ├── CheckServerJob.php              # Scheduled SSH metric checks
│   ├── TestServerConnectionJob.php     # Queued connection test
│   ├── RenewSslCertificateJob.php      # Queued certbot renewal + re-check
│   ├── CreateContainerJob.php          # Queued docker run
│   ├── ContainerActionJob.php          # Queued start/stop/restart/remove
│   ├── DeletePodJob.php                # Queued kubectl delete pod
│   ├── ApplyTemplateJob.php            # Queued template deployment
│   ├── UpdateContainerStatsJob.php     # Container stats (every 5 minutes)
│   └── UpdatePodStatsJob.php           # Pod stats (every 5 minutes)
├── Models/                 # Servers, checks, results, alerts, containers, pods, templates...
├── Notifications/          # Queued email alert notification
└── Services/
    ├── SshService.php          # SSH connection and all remote commands
    ├── CheckEngine.php         # Threshold evaluation (metrics + SSL)
    ├── AlertDispatcher.php     # Email/Telegram alert delivery
    ├── TelegramService.php     # Telegram API client
    ├── ContainerSyncService.php
    ├── PodSyncService.php
    ├── ContainerCommandService.php
    ├── TemplateApplier.php
    ├── DeploymentInspector.php
    └── Secrets.php             # Masks secrets in commands, YAML, and output
database/migrations/        # Schema (servers, checks, alerts, containers, pods, deployments...)
routes/console.php          # Scheduler definitions
tests/                      # Feature + unit tests (with FakeSshService)
docker/                     # Supervisor configuration
```

---

## Testing & Code Style

```bash
# Run the test suite
php artisan test

# Check formatting
composer lint
# or
./vendor/bin/pint --test

# Auto-fix formatting
composer format
```

The test suite uses a fake SSH service to exercise jobs and sync services without network access. GitHub Actions runs the tests, migrations, and Pint style check on every push and pull request to `main`.

---

## Security Notes

- SSH private keys are encrypted at rest with Laravel's `encrypted` cast.
- Telegram bot tokens are encrypted at rest and hidden from serialization.
- Secrets in deployment commands, environment variable values, URLs, and YAML are masked before storage/display.
- State-changing SSH operations run in the queue worker, not in web requests.
- The Docker setup runs as a non-root user and binds the app to `127.0.0.1:8000` by default.
- ServerPlus is intended to be **self-hosted only**. Do not expose it to the public internet without adding your own TLS, network restrictions, and authentication hardening.
- Change the default admin password shown during Docker setup.

---

## Roadmap

- [x] Server management and SSH connection testing
- [x] CPU, RAM, disk, uptime, updates, and SSL health checks
- [x] Email and Telegram alerting with cooldowns
- [x] SSL certificate monitoring and renewal
- [x] Docker container monitoring and management
- [x] Kubernetes pod monitoring and management
- [x] Docker/Kubernetes template deployments
- [x] Deployment inspector and deployment history
- [ ] Intrusion/attack detection (failed login analysis, suspicious command patterns)
- [ ] Multi-user support with granular role-based access

---

## Contributing

Contributions, issues, and feature requests are welcome. Open an issue or a pull request on [GitHub](https://github.com/motarekdevops/ServerPlus).

---

## License

This project is licensed under the MIT License. See [LICENSE](LICENSE) for details.

---

## Author

Built by **Mo** ([@motarekdevops](https://github.com/motarekdevops))
