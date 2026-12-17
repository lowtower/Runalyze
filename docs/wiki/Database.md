# Database

This page collects database migration instructions and repair snippets
mentioned throughout the fork history.

## Migrations

Run migrations as your project user, inside the app container:

```sh
# Check state
/usr/bin/php /app/runalyze/bin/console doctrine:migrations:status --env=prod --show-versions

# Apply pending migrations
/usr/bin/php /app/runalyze/bin/console doctrine:migrations:migrate --env=prod [--dry-run]

# Roll back to a previous version
/usr/bin/php /app/runalyze/bin/console doctrine:migrations:migrate --env=prod <version>
```

Changelog entries that require a migration name the version explicitly, for
example `20230111150000` or `Version20251007210000`.

## Repair snippets

These snippets are for MySQL/MariaDB. Always take a backup before running
them. They originate from the fork history and are reproduced as documented.

### Move Performance Condition values

Performance Condition was initially stored in `fit_hrv_analysis`; move
existing values to `fit_performance_condition`:

```sql
update runalyze_training
  set fit_performance_condition = fit_hrv_analysis
  where fit_performance_condition is null
    and fit_hrv_analysis is not null
    and fit_performance_condition_end is not null;

update runalyze_training
  set fit_hrv_analysis = null
  where fit_performance_condition = fit_hrv_analysis is not null
    and fit_performance_condition_end is not null;
```

(The second statement is documented as in the original history; verify it on
a backup first.)

### Replace `0` with `null` in running dynamics

Continuous-data values of GroundContactTime, VerticalOscillation and
GroundContactBalance that were stored as `0` instead of `null` distort
calculations (for example the balance in the round detail view). Replace the
isolated `0` values with empty entries:

```sql
update runalyze_trackdata set groundcontact = regexp_replace(regexp_replace(groundcontact, '\\|0\\|', '\\|\\|'), '\\|0\\|', '\\|\\|') where groundcontact is not null and groundcontact like '%|0|%';
update runalyze_trackdata set groundcontact = regexp_replace(groundcontact, '^0\\|', '\\|') where groundcontact is not null and groundcontact like '0|%';
update runalyze_trackdata set groundcontact = regexp_replace(groundcontact, '\\|0$', '\\|') where groundcontact is not null and groundcontact like '%|0';

update runalyze_trackdata set vertical_oscillation = regexp_replace(regexp_replace(vertical_oscillation, '\\|0\\|', '\\|\\|'), '\\|0\\|', '\\|\\|') where vertical_oscillation is not null and vertical_oscillation like '%|0|%';
update runalyze_trackdata set vertical_oscillation = regexp_replace(vertical_oscillation, '^0\\|', '\\|') where vertical_oscillation is not null and vertical_oscillation like '0|%';
update runalyze_trackdata set vertical_oscillation = regexp_replace(vertical_oscillation, '\\|0$', '\\|') where vertical_oscillation is not null and vertical_oscillation like '%|0';

update runalyze_trackdata set groundcontact_balance = regexp_replace(regexp_replace(groundcontact_balance, '\\|0\\|', '\\|\\|'), '\\|0\\|', '\\|\\|') where groundcontact_balance is not null and groundcontact_balance like '%|0|%';
update runalyze_trackdata set groundcontact_balance = regexp_replace(groundcontact_balance, '^0\\|', '\\|') where groundcontact_balance is not null and groundcontact_balance like '0|%';
update runalyze_trackdata set groundcontact_balance = regexp_replace(groundcontact_balance, '\\|0$', '\\|') where groundcontact_balance is not null and groundcontact_balance like '%|0';
```

This fixes the display of running dynamics in the round view and the
diagrams; it has no effect on the averages/summaries. For the other
continuous-data fields a comparable fix is not practical. From the 2021-12-22
change on, missing values are stored as `null` directly.

### Mark barometric routes

Since the 2022-12-12 change, original elevations of barometric devices are
stored only in `route.elevations_original` with the new flag
`route.altitude_barometric = 1`. Existing routes default to
`route.altitude_barometric = 0`; migrate them with:

```sql
update runalyze_route
  set elevations_corrected = null, altitude_barometric = 1
  where elevations_original = elevations_corrected
    and elevations_corrected is not null
    and elevations_source = ''
    and altitude_barometric = 0;
```
