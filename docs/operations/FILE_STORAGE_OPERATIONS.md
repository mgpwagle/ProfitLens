# Private file storage, malware scanning and retention

## Local development

- The default private disk is local-only: `PRIVATE_FILESYSTEM_DISK=private`.
- `FILE_SCAN_DRIVER=disabled` is accepted only in local/testing environments. Do not use this setting in a deployed environment. An optional internal-only ClamAV container is available with `docker compose --profile security up -d clamav`; set `FILE_SCAN_DRIVER=clamav` and `FILE_SCAN_HOST=clamav` in the API environment. Do not publish port 3310.
- Uploaded files are validated, scanned before storage, and written under a non-public private disk. The API never returns storage paths.
- Infected files are stored under the private `quarantine/` prefix with status `QUARANTINED`; they are never downloadable.

## Production malware scanning

Set `FILE_SCAN_DRIVER=clamav`, `FILE_SCAN_HOST`, `FILE_SCAN_PORT` (default 3310) and `FILE_SCAN_TIMEOUT`. The API uses ClamAV's TCP INSTREAM protocol. A clean response is required before a file becomes `AVAILABLE`. A detection is retained in quarantine and returns a generic rejection response. A timeout, unavailable scanner, malformed response or unknown result fails closed with HTTP 503; no file metadata/object is created.

Deploy ClamAV as a separately managed private service. Do not expose its TCP port publicly. Keep signatures updated, monitor daemon health and capacity, and test with the standard EICAR test file in a non-production environment.

## Storage and encryption

The S3-compatible disk configuration is prepared in `config/filesystems.php`. To select it, set `PRIVATE_FILESYSTEM_DISK=s3` and provide region, bucket, endpoint (if applicable), credentials/role and `AWS_KMS_KEY_ID`. The storage guard fails closed unless the Flysystem AWS S3 adapter is installed and SSE-KMS with an explicit customer-managed key is configured.

**Adapter status:** `league/flysystem-aws-s3-v3` is now a required and locked Composer dependency. The S3 disk is exercised by a storage-fake integration test, including the private-disk selection and KMS configuration guard. A real cloud bucket, customer-managed KMS key policy, IAM least-privilege policy, bucket public-access block, TLS, versioning/lifecycle and region/residency configuration still require infrastructure provisioning and a real isolated cloud integration test; configuration and faked storage are not production deployment proof.

## Deletion and retention

- Owners/admins may request deletion using `DELETE /api/v1/workspace/files/{fileId}`. The file immediately becomes inaccessible (`DELETION_PENDING`) and remains recoverable only by authorized operators during the configured retention window.
- Quarantined objects default to 7 days; deletion-pending objects default to 30 days.
- `profitlens:files-purge` deletes expired private objects and retains the metadata row as `PURGED`. It is scheduled daily at 02:30 and can be run manually.
- Purge failures are logged with file/workspace IDs and exception class only; command exits non-zero if any deletion fails.
- Legal holds, export-before-erasure, per-workspace retention policies, customer data-subject request workflows and immutable backup expiry remain separate privacy/legal release gates.
