# MySQL Backup and Restore Operations

## Scope and important limitations

The scripts in this repository create an encrypted logical backup of the MySQL `profitlens` database and restore it into a selected database. They do **not** back up private uploaded objects, object-storage metadata outside MySQL, application encryption keys, environment files, or external mail/provider state. A complete disaster-recovery plan must protect those separately and restore compatible application secrets before encrypted application data can be read.

This is an operator runbook, not evidence of a completed production restore drill. Production RPO/RTO, retention duration, off-site destination, key escrow and alert ownership must be approved before launch.

## Prerequisites

- Docker Engine and Docker Compose plugin; ProfitLens Compose stack is running.
- `age` installed on the operator host.
- A recipient public key available to the backup operator. Keep the matching private identity offline/in an approved secrets vault, never in Git or the backup directory.
- `infra/docker/.env` configured with strong database passwords and excluded from source control.
- A protected backup destination with access controls and off-host replication. Local disk alone is not disaster recovery.

Create an age identity once, store the private identity securely, and share only the public recipient:

```bash
age-keygen -o ~/.config/profitlens/backup-identity.txt
age-keygen -y ~/.config/profitlens/backup-identity.txt
```

Protect the identity file (for example, mode 600) and ensure it is included in the organization's approved secret-backup/escrow process.

## Create a backup

From the repository root:

```bash
export AGE_RECIPIENT='age1...'
BACKUP_DIR=/secure/off-host/profitlens \
  bash scripts/backup-mysql.sh
```

The script:
1. Dumps the `profitlens` database with InnoDB-consistent `--single-transaction`, routines, triggers, events and binary-safe values.
2. Compresses and encrypts the stream with age before writing the archive.
3. Uses a temporary file, restrictive directory/file permissions and a SHA-256 sidecar.
4. Fails if the required tools or recipient are missing.

Copy the encrypted archive **and** its `.sha256` sidecar to a separate protected location. Verify the checksum after transfer. Do not upload plaintext SQL dumps or age identities to Git, tickets, chat, or unapproved cloud storage.

## Isolated restore drill

Never test a restore over the live `profitlens` database. Restore to a separate database name, for example `profitlens_restore_drill`, on an isolated MySQL instance or isolated Compose project.

```bash
export AGE_IDENTITY="$HOME/.config/profitlens/backup-identity.txt"
export TARGET_DATABASE=profitlens_restore_drill
bash scripts/restore-mysql.sh /secure/off-host/profitlens/profitlens-mysql-<timestamp>.sql.gz.age --confirm
```

The script requires the checksum sidecar and refuses to run without the explicit `--confirm` argument. It decrypts and streams the SQL directly into the selected database; it does not write a plaintext dump to disk.

After restore, verify at minimum:
- Expected tables and migrations exist; compare table counts and key business aggregates with the source snapshot.
- Foreign-key checks and application-level invariants pass.
- Auth/session, workspace membership, business/branch and audit data are present and tenant relationships remain valid.
- A staging API configured against the restored database reaches readiness and representative read-only queries work.
- Separately restore a matching private-object snapshot and verify file metadata/object references and download authorization.
- Record backup timestamp, archive checksum, restore duration, validation results, operator and any defects.

Destroy the isolated restore database and temporary environment after evidence is captured, following the approved data-retention policy.

## Recovery and safety rules

- Treat restore as destructive to the target database. Confirm the database name and isolated environment before execution.
- Do not use `docker compose down -v`; it deletes the persistent MySQL volume.
- Do not rotate or replace `APP_KEY`, token hashing keys, or other encryption keys during recovery without the documented key-rotation/recovery procedure.
- If backup checksum, age decryption, gzip validation, database import, or application invariants fail, stop. Preserve the source and archive, capture sanitized logs, and escalate; do not switch traffic.
- Logical dumps with `--single-transaction` provide a consistent snapshot for transactional tables. Non-transactional tables, external object storage and external services require separate consistency procedures.
- Backups must be monitored for freshness, successful off-site copy, checksum validity, encryption-key recoverability and restore-drill completion. This repository does not yet configure external alert delivery or a scheduled production backup.

## Current readiness

The scripts and this runbook are implemented. Automated shell syntax checks and a disposable MySQL backup/restore drill must pass before OPS-01 is accepted. A production restore drill, off-site replication, retention policy and approved RPO/RTO remain outstanding.
