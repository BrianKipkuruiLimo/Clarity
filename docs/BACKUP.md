# Backup and restore

Clarity Media Place keeps two things that must both be backed up (D-040): the MySQL database and the private file store (`STORAGE_PATH`). A backup of one without the other is incomplete: file records point at stored files, and stored files are useless without their records.

## Making a backup

```sh
php bin/backup.php                 # writes to BACKUP_PATH, or backups/ in the project
php bin/backup.php --dir=/mnt/backups
```

Run it with the same environment variables as the web app. It produces three files, readable only by the user who ran it:

| File | Contents |
|---|---|
| `clarity-<time>-database.sql.gz` | Every table, read from one consistent snapshot, so it can run while the site is in use |
| `clarity-<time>-files.tar.gz` | Everything under `STORAGE_PATH` |
| `clarity-<time>.sha256` | Checksums of the two files above |

The script refuses to write inside `public/`.

**Recommended routine:** run it daily (cron or the host's scheduler), copy the three files to storage off the server (the backups are only useful if they survive the server), keep at least 14 daily and 6 monthly copies, and test a restore every few months. Backups contain client records and files: store them as privately as the live site.

## Restoring

1. Check the files are intact:
   ```sh
   sha256sum -c clarity-<time>.sha256
   ```
2. Put the site in maintenance (stop the web server or block traffic) so nothing writes during the restore.
3. Restore the database into an empty database (create it with `CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`). The dump drops and recreates each table:
   ```sh
   gunzip -c clarity-<time>-database.sql.gz | mysql --default-character-set=utf8mb4 -h HOST -u USER -p DBNAME
   ```
4. Restore the files into an empty `STORAGE_PATH`:
   ```sh
   mkdir -p "$STORAGE_PATH" && tar -xzf clarity-<time>-files.tar.gz -C "$STORAGE_PATH"
   ```
   Make sure the web server user can read and write them.
5. Use the same `APP_KEY` as before. Outstanding access codes are tied to it; if the key is lost, issue new codes.
6. Start the site, sign in, and open an order with files and a gallery project to confirm records and files match.

## What was verified

On 2026-12-18 a backup of the test database (29 tables) and file store was restored into a separate empty database. Every table's `CHECKSUM TABLE` value matched the original, generated columns were rebuilt correctly, and the restored files were byte-for-byte identical.
