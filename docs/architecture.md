# CampusCare | Week 1 backend

The stack exposes a single local HTTP port. Only Nginx accepts host traffic. PHP-FPM runs Laravel with the project root at /var/www/html. MySQL data persists across restarts. Redis is available for later integration.

```mermaid
flowchart TD
  client["Browser or API client"] -->|HTTP 8080| web["Nginx"]
  vue["Vue 3 SPA · planned"] -.->|/api/v1| web
  web -->|FastCGI 9000| api["Laravel 12 · PHP 8.3"]
  api -->|PDO 3306| db["MySQL 8.4"]
  api -->|Predis 6379| redis["Redis 7"]
  db --> volume["campus_data"]
```

## Start with Docker Compose v2

Run the following in a POSIX shell or Git Bash from the repository root. The first command creates local secrets only when no .env exists. Keep those values for the lifetime of the database volume.

```sh
if [ ! -e .env ]; then
  sed -e "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" \
      -e "s|^DB_PASSWORD=.*|DB_PASSWORD=$(openssl rand -hex 24)|" \
      -e "s|^MYSQL_ROOT_PASSWORD=.*|MYSQL_ROOT_PASSWORD=$(openssl rand -hex 24)|" .env.example > .env
fi
docker compose up --build -d --wait
docker compose ps
curl --retry 10 --retry-all-errors -fsS http://127.0.0.1:8080/api/v1/health
docker compose exec -T api php artisan test
```

Expect HTTP 200 and `{"status":"ok"}`. The two health routes verify Laravel boot and JSON routing. Compose checks MySQL and Redis separately. Inspect `docker compose logs api web db redis` if startup fails. Rebuild after source edits. Stop with `docker compose down` to retain database data.

## Team integration

- Keep the [API contract](api-contract.md) under /api/v1. Only GET /api/v1/health and GET /up are readiness probes in this scaffold.
- Add database migrations and seeders under database/. No application tables are created here.
- The Vue client belongs in frontend/. Proxy /api to http://127.0.0.1:8080 during development.
- The backend CI workflow runs independently of the frontend build. It uses the same root Composer layout as the QA workflow.
- The scaffold adapts [the team's earlier prototype](https://github.com/westhappy/CampusCare/tree/feature/project-setup) and uses [Laravel](https://github.com/laravel/framework) under the MIT license.
