# Phase 23 — PostgreSQL backup and recovery

## Daily operation

Windows Task Scheduler runs **InstaFeedback Daily Database Backup** at 9 PM local time using the signed-in Windows account. Keep the PC on and the account signed in. A missed run can start when available. The task does not start the site. PostgreSQL must be available. The task is already registered on the hosting PC. On a replacement PC, run deploy/schedule-backup.ps1 once after setup.

Sign in as an administrator and open /admin. Refresh to see the newest archive time in Malaysia, archive count and status. An archive older than 26 hours is overdue. A failed creation can set a failure marker. A task that never runs may only show as overdue. Check Last Run Result in Task Scheduler if needed.

Run these commands in PowerShell on the hosting PC.

~~~powershell
Set-Location C:\xampp\htdocs\InstaFeedback_AI
php artisan backup:database
php artisan backup:database verify
Get-ChildItem "$env:LOCALAPPDATA\InstaFeedback\Backups" -Filter *.ifb
~~~

Creation checks the full custom dump using pg_restore and checks the encrypted file by decrypting it before publication. After a successful save it removes matching archives older than seven days. Verification restores the latest archive to a disposable database, reads key application tables and removes that copy. This checks recoverability without replacing live data. Use verify periodically and after PostgreSQL upgrades.

## Preserve recovery materials

- Keep an encrypted copy of a verified .ifb archive on a separate trusted device. This installation only creates local backups. Disk loss can destroy both the site and the local copies.
- Save BACKUP_KEY and APP_KEY from the private .env in a separate password manager. BACKUP_KEY decrypts the archive. APP_KEY is needed for the application's encrypted fields. Retain the matching keys for each archive. Never post them in chat, email, source control or public storage.
- Use the original application version and PostgreSQL 18 client tools. BACKUP_PATH selects the private folder and BACKUP_PG_BIN can override the PostgreSQL bin directory. BACKUP_KEY is a base64-encoded 32-byte random key. Do not regenerate it during recovery.
- The archive contains student data, account records, essays, queued reviews and UAT responses. Session rows, reset tokens, cache and cache locks are excluded. The site code, .env, PostgreSQL roles, AI models and vector files need independent copies. The command limits compressed dumps to 32 MiB for memory safety. A failed creation leaves earlier archives in place.

## Recover without overwriting production

1. If possible, save a fresh backup before switching databases. Store older recovery points separately before retention runs. Use only a trusted archive created by this application.
2. Place the archive in BACKUP_PATH with its original name. Run the following commands from the project directory. Omit --file to use the newest archive or replace the example with the required filename.

~~~powershell
php artisan backup:database verify --file=instafeedback-20261226T031034Z-02cd5876.ifb
php artisan backup:database restore --file=instafeedback-20261226T031034Z-02cd5876.ifb
~~~

3. Restore creates a new instafeedback_recovery_ database and prints its exact name. It never selects that database for the live site. Inspect the recovered records in pgAdmin. Check users, grades, UAT responses and pending jobs. A recovery point can reintroduce deleted data or old account permissions. Reconcile these before use.
4. For an intentional cutover, record the previous DB_DATABASE privately. Run php artisan down and php artisan queue:restart. Wait for the worker to finish and exit. Change only DB_DATABASE in .env to the printed database name. Ensure DB_URL does not override it. Run php artisan config:clear and php artisan migrate:status. Check that the schema matches the deployed application.
5. Run php artisan up and then the normal manual deploy/start.ps1 launcher. Check sign-in, history, administration and the queue. To roll back, repeat the maintenance sequence with the previous database name. Keep both databases until the change has been validated. A kept recovery database contains real student data and is outside archive retention.

A failed or interrupted restore may leave an isolated copy. Review the exact printed database name before removing any leftover copy. Never delete the active database.
