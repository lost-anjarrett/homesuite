# Homesuite

Home web app: week menu planning, freezer inventory, recipe notebook.

Symfony 7.4 LTS, PHP 8.4, MariaDB, Twig, AssetMapper + Stimulus + Turbo (no Node.js build).

## Development (Docker)

```bash
docker compose up -d --build
docker compose exec php composer install
docker compose exec php bin/console importmap:install
docker compose exec php bin/console doctrine:migrations:migrate -n
```

| Service | URL |
|---|---|
| App | http://localhost:8000 |
| MariaDB (from PhpStorm) | `localhost:3307`, user `app` / `app`, db `homesuite` |
| Mailpit (emails sent by the app) | http://localhost:8025 |

`vendor/` and `var/` live in Docker volumes: reading them through the Windows bind mount made every
page take about 5 s. PhpStorm still needs `vendor/` on disk for autocompletion: after any `composer`
change, copy it back with

```bash
docker compose cp php:/app/vendor .
```

Accounts are created by invitation only (House > Members). The first account, or an admin, comes
from the command line:

```bash
docker compose exec php bin/console app:user:create me@example.com --admin --name=Me
```

On first login you are asked to create your house; you are its owner and can invite the others.
Emails sent by the app (invitations, password reset) land in Mailpit: http://localhost:8025

## Tests

```bash
# once: test database
docker compose exec database mariadb -uroot -proot -e "CREATE DATABASE IF NOT EXISTS homesuite_test; GRANT ALL ON \`homesuite_test%\`.* TO 'app'@'%';"
docker compose exec -e APP_ENV=test php bin/console doctrine:migrations:migrate -n

docker compose exec php bin/phpunit
```

Each test runs inside a transaction that is rolled back (dama/doctrine-test-bundle).

## Production

See [UPGRADE.md](UPGRADE.md) for the one-time migration from the Symfony 4.3 version.
