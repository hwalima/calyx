# Deploying Calyx to cPanel

GitHub Actions can't deploy to the host, and cPanel's web Terminal is disabled,
so deploys run **from your PC over SSH**:

```
your PC ──git push──▶ GitHub (hwalima/calyx)
   │                        ▲
   └──ssh──▶ cPanel server ─┘ git fetch + fast-forward, composer (if needed), artisan
```

Day to day:

```powershell
.\deploy\deploy.ps1            # push + pull on server + clear caches
.\deploy\deploy.ps1 -Migrate   # also run migrations (maintenance mode during)
.\deploy\deploy.ps1 -Assets    # also npm run build and upload public/build
```

The script refuses to run with uncommitted changes or from a branch other than `main`.
On the server it only fast-forwards, so it stops if files were edited there directly.

---

## One-time setup

### 1. SSH key for your PC → server

```powershell
ssh-keygen -t ed25519 -f $HOME\.ssh\calyx_cpanel -C "calyx deploy"
```

In cPanel → **SSH Access → Manage SSH Keys → Import Key**, paste the contents of
`~/.ssh/calyx_cpanel.pub`, then click **Manage → Authorize**.

Add a host alias to `~/.ssh/config` (cPanel hosts often use a non-standard port):

```
Host calyx
    HostName <server hostname or IP>
    Port <ssh port>
    User <cpanel username>
    IdentityFile ~/.ssh/calyx_cpanel
    IdentitiesOnly yes
```

Test: `ssh calyx "pwd && php -v && git --version"`

### 2. Server → GitHub (only if the repo is private)

On the server (`ssh calyx`):

```bash
ssh-keygen -t ed25519 -f ~/.ssh/github_calyx -N ""
cat ~/.ssh/github_calyx.pub
cat >> ~/.ssh/config <<'EOF'
Host github.com
    IdentityFile ~/.ssh/github_calyx
    IdentitiesOnly yes
EOF
```

Add the printed key on GitHub → repo **Settings → Deploy keys** (read-only).
Test: `ssh -T git@github.com`

### 3. Put the checkout on the server

If the live app already exists (e.g. `~/calyx`), turn it into a checkout
**without touching `.env`, `storage/` or `vendor/`** (all gitignored):

```bash
cd ~/calyx
cp -a . ~/calyx-backup-$(date +%F)     # safety copy first
git init
git remote add origin git@github.com:hwalima/calyx.git   # or https:// if public
git fetch origin
git reset origin/main          # adopt history, keep files as they are
git status                     # review what differs from the repo
git checkout -- .              # make files match the repo
git branch -u origin/main
```

For a fresh install instead: `git clone git@github.com:hwalima/calyx.git ~/calyx`,
then copy in `.env`, run `composer install --no-dev`, and point the domain's
document root at `~/calyx/public`.

### 4. Local config

```powershell
Copy-Item deploy\deploy.config.example.psd1 deploy\deploy.config.psd1
```

Set `SshHost`, `AppDir` and, if `php -v` on the server isn't the site's PHP
version (8.0+), `PhpBin` (e.g. `/opt/cpanel/ea-php81/root/usr/bin/php`).

## Notes

- `composer.lock` is currently gitignored, so the server only runs composer when
  `composer.json` changes or `vendor/` is missing. Committing a lock file would
  make installs reproducible.
- Caches are cleared, not rebuilt: the app decides which routes/config to load
  from database state (addons), so `route:cache`/`config:cache` would freeze it.
- Migrations are opt-in (`-Migrate`): the live DB may have been created by the
  vendor installer, so check `php artisan migrate:status` on the server first.
