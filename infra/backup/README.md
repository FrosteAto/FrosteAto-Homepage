# Backups

Every night, the server sends an encrypted backup of the whole site to off-site storage. If the server dies, you can rebuild it from the backup on a new one in about an hour.

**What's in it:** the database, every uploaded image, `.env` and the Compose files, and Caddy's HTTPS certificates.
**How long it's kept:** the last 7 days, the last 4 weeks, and the last 6 months.
**How it works:** [restic](https://restic.net) encrypts everything on the server before it leaves, so the storage provider can't read it. Unchanged files are stored only once, so nightly runs are small.

You'll run all of this from your own computer, in this repo's folder. `<server>` below means your server's IP address.

## What you need

- Somewhere to store it, reachable over SFTP:
  - a **[Hetzner Storage Box](https://www.hetzner.com/storage/storage-box)** (the setup below assumes this), or
  - **[rsync.net](https://www.rsync.net)**.

  The site itself is only a few GB, so the smallest plan is plenty.
- A password manager. The setup gives you a password that you **must** keep, and the backups can't be read without it.

## Set it up (about 15 minutes)

1. **Create a login just for this server.** In the Hetzner Console, open your Storage Box → **Sub-accounts** → **Create**:
   - Base directory: `website`
   - Turn on **SSH support** and **external reachability**.
   - Set a password and save it in your password manager.
   - Note its username (e.g. `u123456-sub1`) and hostname (e.g. `u123456-sub1.your-storagebox.de`).

   With a separate login, a hacked server can only touch its own backups.
2. **Copy the scripts to the server:**
   ```sh
   scp -r infra/backup root@<server>:/root/
   ```
3. **Run the setup:**
   ```sh
   ssh -t root@<server> 'bash /root/backup/setup.sh <username> <hostname> 23'
   ```
   It asks three things:
   - **"Press Enter once it's added"**: it shows a command for adding the server's key to your Storage Box. Open a second terminal, `ssh root@<server>`, run that command (it asks for the sub-account password), then come back and press Enter.
   - **"Does it match?"**: compare the fingerprint it shows with [Hetzner's published ones](https://docs.hetzner.com/storage/storage-box/general/#ssh-host-keys). Type `y` only if it's in that list.
   - **"Paste your saved restic password"**: just press Enter. That creates a new one.
4. **Save the restic password** it prints at the end in your password manager, straight away.
5. **Turn on automatic snapshots** for the Storage Box in the Hetzner Console. They're a second safety net that nothing on the server can delete.

For rsync.net, use their username and hostname, leave off the `23` (they use port 22), and paste the server's key into their account manager when step 3 asks.

## Check it's working

```sh
ssh root@<server> 'systemctl start 0brien-backup'   # back up now (the first run takes a while)
ssh root@<server> '0brien-restic snapshots'         # one row per backup, newest last
ssh root@<server> '0brien-restic check'             # should end with "no errors were found"
```

Nothing alerts you if a nightly backup fails. Run the `snapshots` command once a month and check the newest date is recent.

## Restoring

Run all of these on the server: `ssh root@<server>` first. Each one works from the newest backup (`latest`). To go further back, run `0brien-restic snapshots` and use a snapshot ID instead.

### A deleted image or file

1. Find it:
   ```sh
   0brien-restic ls latest | grep <part of the filename>
   ```
   Uploaded photos are under `/var/lib/docker/volumes/0brien_backend_media/_data/`.
2. Restore it into a temporary folder:
   ```sh
   0brien-restic restore latest --target /tmp/restore --include '<full path from step 1>'
   ```
3. Put it back where it was, then tidy up:
   ```sh
   cp -a '/tmp/restore<full path>' '<full path>' && rm -rf /tmp/restore
   ```

### Undo a bad change to the content (the database)

This replaces the whole database with the backed-up copy, so anything added since that backup is lost.

1. Save the current state first, just in case:
   ```sh
   cd /opt/0brien
   docker compose exec -T postgres sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB"' > /root/before-restore.sql
   ```
2. Get the backed-up copy:
   ```sh
   0brien-restic restore latest --target /tmp/restore --include /var/lib/0brien-backup/db.sql
   ```
3. Stop the site, load the copy, start the site again:
   ```sh
   docker compose stop backend frontend
   docker compose exec -T postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"' < /tmp/restore/var/lib/0brien-backup/db.sql
   docker compose start backend frontend && rm -rf /tmp/restore
   ```

### The whole server is gone

You need the **restic password** and the **sub-account password** from your password manager.

1. **Make a new server:** on DigitalOcean, the **Docker on Ubuntu** Marketplace image, with your SSH key. Note its IP.
2. **Reconnect it to the backups**, the same as steps 2–3 of the setup, using the new server's IP:
   ```sh
   scp -r infra/backup root@<new server>:/root/
   ssh -t root@<new server> 'bash /root/backup/setup.sh <username> <hostname> 23'
   ```
   This time, **paste your saved restic password** when it asks. It should say "Repository exists, reusing it."
3. **Rebuild the site from the backup.** This restores the settings, images, certificates and database, then starts everything:
   ```sh
   ssh root@<new server> 'bash /root/backup/restore.sh'
   ```
4. **Point your DNS** (the `@`, `www` and `admin` A records) at the new IP. HTTPS works as soon as DNS does, because the certificates came back with the backup.
5. **Reconnect deploys:** run `infra/droplet-setup.sh` on the new server (see the top of that file). Then update the `DEPLOY_HOST` and `DEPLOY_KNOWN_HOSTS` repository secrets with what it prints.

`restore.sh` refuses to run on a server where the site is already running, so it can't overwrite a live site by accident.
