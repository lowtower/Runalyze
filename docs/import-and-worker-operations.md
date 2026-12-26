# Uploads, generation workers and offline measurements

## Operating the queues

Drain old backup and poster consumers before deploying the new consumers. The
serialized generation messages are unchanged. Each worker now enqueues a small
mail message on its own transport after saving the in-app notification. The mail
handler loads the current recipient by account ID and ignores deleted accounts.
An SMTP failure retries only delivery. Replaying a failed mail message cannot
start another export. Inspect the failed transport with
`php bin/console messenger:failed:show` before retrying.

Administrators find the same jobs under *Administration > System > Failed
background jobs*. *Retry* puts a job back into its queue, where the next worker
handles it. *Remove* deletes it. A job that cannot be queued again, for example
because of an invalid signature, stays in the list.

Delivery is still at least once. A crash between publishing a file, saving a
notification, enqueuing the mail and acknowledging the original job may repeat
a side effect. A durable job key and transactional outbox would be needed for
stronger guarantees. A user can request two identical exports intentionally, so
the account and format alone cannot identify a duplicate.

Keep the existing worker reset cycle enabled. Account configuration is reset
between messages and the recalculation manager also clears its pending work on
exceptions. The poster handler removes temporary render inputs on failure.
Cache keys, expiration and invalidation retain their existing account scope.

Queued messages are serialized PHP objects. Every transport therefore signs its
messages with `APP_SECRET` and refuses messages without a valid signature. The
application and all workers need the same secret.

Messages that were queued before signing was enabled have no signature. Before
that upgrade, let the workers finish and check with
`php bin/console messenger:stats` that every queue is empty. Retry or remove
the entries of the `failed` transport as well. An unsigned message is not
executed but moved to the `failed` transport, and a retry there discards it. The
user has to request the backup or poster again. The same applies to messages
that are still queued when `APP_SECRET` changes, unless
`messenger.serializer.signing_secret` lists the new and the old secret during
the transition. Rolling back to a version without signing needs no preparation,
because it ignores the signatures.

## Pending uploads

Activity uploads are staged under random names within the account directory.
Publishing uses an exclusive hard link in the same directory. Check that the
data volume supports hard links. An identical pending name is rejected, including
collisions after Unicode normalization and semicolon replacement. Finish the
first import or choose a different filename.

Run `php bin/console runalyze:cleanup:imports 7` to remove pending activity
uploads, retained parse failures and pending JSON backups older than seven days.
The age is a required positive number of days. Schedule this command according
to the installation's retention policy. It ignores symbolic links, unrelated
backup names, bulk CLI work directories and completed exports.

The importer continues past duplicate sessions. A failed entry takes precedence
over a duplicate, and a duplicate takes precedence over a successful entry. REST
reports each original input once. The CLI moves only successful and duplicate
sources when requested.

## Interpreting measurements

Run `bash tests/shell/run-ci-phpunit.sh IMAGE CHECKOUT_DIRECTORY` with the CI
test database settings and development image. This command initializes **test**
databases. Use isolated fixtures. The measured runs disable Xdebug and avoid
production credentials and external provider calls.

- The HTTP fixture uses a real client and a loopback HTTP/1.1 server. It verifies
  POST bodies across a 503 retry and 307 redirects and reports distinct client
  connections. The clock advances virtually. Connection reuse depends on the
  transport. Keep the shared client and the bounded status-only retry policy.
  Symfony's general retry decorator can also replay failed DNS lookups, which
  would change this provider's existing transport-error contract.
- The kernel measurement uses an authenticated FIT upload and checks that two
  sessions reached the database. Ten rounds of three recalculation requests
  coalesce into three pending tasks. Separate timing excludes fixture setup.
- The SQLite backup workload checks 1,000 track rows. The chart workload
  samples 36,000 values into 200 ordered points and checks the temperature
  after serialization. Peak deltas describe PHP allocations within each
  workload. They exclude memory in other processes and database servers.

Backups, recalculations and bulk imports must not hold the data of a whole
account in memory. Backup rows are streamed, recalculations read 100 activities
or routes at a time, and bulk imports parse and release one file after the other.
Only the contents of a single ZIP archive are parsed together.

Compare repeated runs on the same image, dataset and host. The fixtures do not
establish production throughput. Keep row iteration and per-account task
coalescing. No parallel HTTP, cross-account Messenger batching or new streaming
format is justified by these samples. For production sizing, collect queue
depth, peak worker memory and latency percentiles with representative archives.
