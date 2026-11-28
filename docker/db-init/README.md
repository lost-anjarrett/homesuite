Put a dump of the production database here (e.g. `homesuite.sql`).

MySQL imports every `*.sql` file in this folder the **first** time the `database`
container starts (when the `db_data` volume is empty). To re-import:

    docker compose down -v && docker compose up -d

`*.sql` files in this folder are git-ignored: never commit real data.
