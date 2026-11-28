# Upgrading production from the Symfony 4.3 version

The 7.4 version keeps all the data. These changes happen on the first deployment, the first one needs a
one-time manual step on the production server:

1. **Migration metadata table.** Doctrine Migrations 2.2 (Symfony 4.3 app) recorded executed migrations in
   `migration_versions` as bare numbers (`20190907170030`). Migrations 3+ uses `doctrine_migration_versions`
   with class names (`DoctrineMigrations\Version20190907170030`). Without the step below, `migrate`
   would replay every migration from the first `CREATE TABLE` and fail.
2. **`user.roles` column.** Converted from PHP-serialized text to JSON by migration `Version20261127120000`.
3. **Freezers become racks** (`Version20261128090000`, not reversible). Each existing freezer becomes a rack
   with the same id, inside one new freezer per house named "Congélateur"; items stay in their rack.
   Rename the freezer and racks afterwards from Freezer > Manage racks if needed.
4. **House owners** (`Version20261128120000`). Each house gets its oldest account as owner, who manages
   the members (House > Members). Accounts with `ROLE_ADMIN` from the old app see the Administration page.

Passwords need nothing: the old argon2i hashes still verify, and each one is rehashed with the current
algorithm the next time its owner logs in.

## Requirements

- PHP 8.4 with extensions `pdo_mysql`, `intl`, `ctype`, `iconv`
- MariaDB 10.2.7+ (JSON column support). Production runs MariaDB; development uses the same engine
  (`compose.yaml`, version set with `MARIADB_VERSION`). The procedure below was rehearsed on MariaDB 10.11.19, the production version.
- `DATABASE_URL` must name the real server version with the `-MariaDB` suffix, e.g.
  `serverVersion=10.11.19-MariaDB`. Without the suffix Doctrine assumes MySQL and generates wrong SQL.
  Find the version with `SELECT VERSION();` in the host's phpMyAdmin.
- Composer 2. Node.js is no longer needed.

## Procedure

```bash
# 0. Back up the database first (or use "Export" in the host's phpMyAdmin)
mariadb-dump --single-transaction homesuite > homesuite-before-7.4.sql

# 1. Deploy the code, then set the environment (in .env.local or real env vars)
#    APP_ENV=prod
#    APP_SECRET=<new random value: php -r "echo bin2hex(random_bytes(16));">
#    DATABASE_URL="mysql://USER:PASS@HOST:3306/homesuite?serverVersion=10.11.19-MariaDB&charset=utf8mb4"
#    MAILER_DSN="smtp://ADDRESS%40DOMAIN:PASSWORD@mail.infomaniak.com:587"   (URL-encode @ as %40, and special characters of the password)
#    MAILER_FROM="ADDRESS@DOMAIN"                                            (the same address)
#    DEFAULT_URI=https://YOUR-DOMAIN                                         (links in emails sent from the command line)

composer install --no-dev --optimize-autoloader
php bin/console asset-map:compile

# 2. One-time migration handover (marks the 12 migrations already applied by the old app)
php bin/console doctrine:migrations:sync-metadata-storage -n
php bin/console doctrine:migrations:version --add -n \
    --range-from='DoctrineMigrations\Version20190907170030' \
    --range-to='DoctrineMigrations\Version20241020174959'
php bin/console doctrine:migrations:status        # expect: 12 executed, the new ones listed as new

# 3. Run the remaining migrations (roles to JSON, freezers to racks, user language)
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:schema:validate          # only "DROP TABLE migration_versions" may differ

# 4. Once everything works, remove the old metadata table
php bin/console dbal:run-sql "DROP TABLE migration_versions"

php bin/console cache:clear
```

Rotate `APP_SECRET`: the old value was committed to git. Changing it logs everybody out once
(sessions and remember-me cookies).

The web server document root is `public/` (unchanged).

## Rollback

Restore the dump from step 0 and redeploy the `master` branch.
