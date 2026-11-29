# Upgrading Kimai - Version 3.x

_Make sure to create a backup before you start!_ 

Read the [updates documentation](https://www.kimai.org/documentation/updates.html) to find out how you can upgrade your Kimai installation to the latest stable release.

Check below if there are more version specific steps required, which need to be executed after the normal update process.
Perform EACH version specific task between your version and the new one, otherwise you risk data inconsistency or a broken installation.

## 3.0

**!! This release requires minimum PHP version 8.4 !!**

### PostgreSQL

Kimai can now be installed on PostgreSQL 18 or later, see `.env.dist` for the `DATABASE_URL` format.
Only new installations are supported: there is no migration of existing MySQL / MariaDB data.

New PostgreSQL databases are created by `bin/console kimai:install` from the entity mapping (the old migrations contain MySQL specific SQL and are marked as executed).
Text columns use the case- and accent-insensitive ICU collation `kimai_unicode_ci`, which behaves like `utf8mb4_unicode_ci` on MySQL.

### Developer

Do not use method chaining: all fluent interface, especially in Entities, are no longer supported. 

Removed translations:
- `action.edit`: use `edit` instead
- `my.profile`: use `user_profile` instead
- `stats.userAmountToday`: use `` instead
- `stats.userAmountWeek`: use `` instead
- `stats.userAmountMonth`: use `` instead
- `stats.userAmountYear`: use `` instead
- `stats.userAmountTotal`: use `` instead
- `update_multiple`

Support for PostgreSQL, plugins need to be adjusted to support it:
  - Migrations: use the Schema API (`$schema->createTable()`, `$table->addColumn()`, ...) instead of `addSql()` with MySQL specific SQL. Migrations extending `App\Doctrine\AbstractMigration` now run on PostgreSQL as well
  - Queries: write portable DQL / SQL, e.g. use the DQL functions `YEAR()`, `MONTH()`, `DAY()`, `DATE()` and `JSON_TEXT()` provided by Kimai, compare booleans with `true` / `false` literals and quote reserved words like `end` and `user`
  - Use `App\Doctrine\NullOrdering::addOrderBy()` when sorting by nullable columns, to get the same NULL ordering on all databases
  - Validate IDs from user input before querying: add `requirements: ['id' => App\Doctrine\Identifier::ROUTE_REQUIREMENT]` to routes with entity IDs and use `App\Doctrine\Identifier::isValid()` for IDs from query parameters (PostgreSQL fails on non-numeric and out-of-range values, where MySQL returns no result)
