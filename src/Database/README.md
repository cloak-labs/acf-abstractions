# ACF field migrations

This directory is the source for the `cloakwp/acf-migrations` Composer library.
It accepts raw ACF arrays. Install the field builders as well when a migration
uses `FieldGroup`. In a standalone WP-CLI bootstrap call
`CloakWP\ACF\Database\Console\CommandRegistrar::register()` once.

## Before running

Back up the database and test a restore in a disposable copy. Run
`wp acf migrate --dry-run` to inspect the plan. This reads existing history
without creating tables or writing a backup. Add `--network` to plan each site.
Use side-effect-free field transformers because planning calls them too.

Each site's history lives in its own prefixed `acf_migrations` table. If the
legacy unprefixed table exists, the default runner stops. Verify which sites
ran each migration, copy the relevant history into each site's prefixed table
and keep a backup of the original. Only retire the original after checking
every site, including sites with no history. Never infer ownership from a
migration name. Use a custom table name only for a single site.

## Recovery

Run `wp acf migrate --network` after reviewing the plan. Each site has its own
transaction. On a failed site, fix the reported issue and run the same command
again. Completed sites skip that migration. A rollback requires a reversible
mapping. Restore from backup to recover data lost by a one-way transformer.
Shared user metadata spans the whole network. Run it once, separately.

Use transactional database tables. WordPress hooks, external writes and
schema changes cannot be rolled back with the data transaction.
