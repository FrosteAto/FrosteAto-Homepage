# frosteato.com

My personal site and portfolio: Home, Software Development, Khione, Photography, Music, Recipes and Blog.

**Live at [frosteato.com](https://frosteato.com).**

| Folder | What it is |
|---|---|
| `frontend/` | Next.js: the whole public site |
| `backend/` | Symfony + API Platform: the admin panel and content API for Photography, Blog, Music and Recipes |
| `infra/` | The production setup: Docker Compose, Caddy, and the deploy, backup and CrowdSec scripts |
| `.github/workflows/` | CI/CD: checks every pull request, and deploys every push to `main` |

## How it fits together

```mermaid
%%{init: {"theme": "base", "fontFamily": "Helvetica Neue, Helvetica, Arial, sans-serif", "themeVariables": {
  "fontFamily": "Helvetica Neue, Helvetica, Arial, sans-serif",
  "fontSize": "14px",
  "primaryColor": "#f5eed8",
  "primaryTextColor": "#283618",
  "primaryBorderColor": "#8bb862",
  "lineColor": "#8a9a5b",
  "titleColor": "#283618",
  "edgeLabelBackground": "#f5eed8"
}, "flowchart": {"nodeSpacing": 18, "rankSpacing": 26, "wrappingWidth": 600, "padding": 12, "subGraphTitleMargin": {"top": 6, "bottom": 10}}}}%%
flowchart TD
    VISITOR("<b>Visitors</b><br/>frosteato.com")
    ADMIN("<b>Me, adding content</b><br/>admin.frosteato.com")
    PUSH("<b>Me, changing code</b><br/>git push to main")

    subgraph EDGE["<b>FRONT DOOR</b>"]
        CROWDSEC("<b>CrowdSec</b><br/>bans IPs attacking SSH or the<br/>site, plus a shared blocklist")
        CADDY("<b>Caddy</b><br/>TLS 1.3 only, post-quantum,<br/>strict security headers")
        CROWDSEC ==> CADDY
    end

    subgraph SHIP["<b>DEPLOYING</b>"]
        ACTIONS("<b>GitHub Actions</b><br/>runs the checks, then builds<br/>images tagged by commit")
        DEPLOY("<b>deploy.sh</b><br/>commits on main only,<br/>rolls back on failure")
        ACTIONS ==>|"SSH key that can only<br/>send a commit ID"| DEPLOY
    end

    subgraph SITE["<b>THE SITE</b>"]
        direction LR
        FE("<b>Next.js frontend</b><br/>every public page")
        BE("<b>Symfony backend</b><br/>admin panel (password + 2FA),<br/>images + read-only API")
        FE -->|"API, internal<br/>network only"| BE
    end

    subgraph DATA["<b>DATA</b>"]
        DB("<b>PostgreSQL</b><br/>posts, albums,<br/>recipes, music")
        MEDIA("<b>Uploaded images</b><br/>private metadata<br/>stripped")
    end

    STORAGE("<b>Hetzner Storage Box</b><br/>off-site backups, encrypted before they leave")

    VISITOR ==> EDGE
    ADMIN ==> EDGE
    PUSH ==> SHIP
    EDGE ==> SITE
    SHIP ==> SITE
    SITE --> DATA
    DATA -.->|"restic, nightly"| STORAGE

    %% Same palette as the Khione server diagram
    classDef external fill:#f5eed8,stroke:#704d2c,color:#704d2c,stroke-width:1px,stroke-dasharray: 4 3;
    classDef edgeNode fill:#d8f0f5,stroke:#40c4db,color:#1c5a66,stroke-width:1.5px;
    classDef shipNode fill:#e6defa,stroke:#5d4799,color:#3d2e63,stroke-width:1.5px;
    classDef siteNode fill:#e1f0d2,stroke:#8bb862,color:#3c5424,stroke-width:1.5px;
    classDef dataNode fill:#f6e6b8,stroke:#c9a23d,color:#6b5420,stroke-width:1.5px;
    class VISITOR,ADMIN,PUSH,STORAGE external
    class CROWDSEC,CADDY edgeNode
    class ACTIONS,DEPLOY shipNode
    class FE,BE siteNode
    class DB,MEDIA dataNode

    style EDGE fill:#f1fafc,stroke:#40c4db,color:#1c5a66,rx:10,ry:10
    style SHIP fill:#f6f3fd,stroke:#5d4799,color:#3d2e63,rx:10,ry:10
    style SITE fill:#f4faee,stroke:#8bb862,color:#3c5424,rx:10,ry:10
    style DATA fill:#fdf8e8,stroke:#c9a23d,color:#6b5420,rx:10,ry:10
```

CrowdSec, Caddy, `deploy.sh`, both apps and the data all run on one DigitalOcean droplet.

## Run it locally

1. **Install the prerequisites:**
   - Node.js and npm
   - PHP 8.4+ and Composer, with `pdo_pgsql`, `pgsql`, `intl`, `gd`, `ctype`, `iconv` and `zip`
   - PostgreSQL

   On Arch, for example:
   ```bash
   sudo pacman -S postgresql php composer php-pgsql php-gd
   sudo -iu postgres initdb --locale=C.UTF-8 -D /var/lib/postgres/data
   sudo systemctl enable --now postgresql
   ```
2. **Run the setup script.** It's safe to re-run any time:
   ```bash
   ./setup.sh
   ```
   It:
   - checks your PHP extensions, and prints the exact fix if one is off
   - creates `backend/.env.local` and `frontend/.env.local`
   - creates the local database, and a second one for the tests
   - installs the dependencies
   - runs the migrations
3. **Create an admin user.** Two-factor login is required, so do both:
   ```bash
   cd backend
   php bin/console app:create-admin-user you@example.com   # asks for a password
   php bin/console app:admin-totp you@example.com          # prints a key for your authenticator app
   ```
   Re-run `app:admin-totp` any time to reset 2FA, e.g. after losing your phone.
4. **Start it**, either natively:
   ```bash
   cd backend && php -S localhost:8000 -t public   # terminal 1: API + admin
   cd frontend && npm run dev                      # terminal 2: site
   ```
   or with `docker compose up --build`. That works on Linux only, reuses your local `vendor/`, `node_modules/` and Postgres, and is meant for development only. If its networking fails to start, run `sudo modprobe nf_tables`.

| What | Where |
|---|---|
| Site | http://localhost:3000 |
| Admin panel | http://localhost:8000/admin |
| API | http://localhost:8000/api |

## Tests

```bash
cd backend && php bin/phpunit   # needs PostgreSQL running; uses its own database, never your local data
cd frontend && npm test         # `npm run test:watch` re-runs as you edit
```

Both also run on every pull request and before every deploy. Tests run in a random order each time; the seed is printed, so a failure can be repeated with `--random-seed` (PHPUnit) or `--seed` (Jest).

## Editing content

**Static pages** are React components that hot-reload when you save:

| Page | File |
|---|---|
| Home | `frontend/src/app/page.tsx` |
| Software Development | `frontend/src/app/software/page.tsx` |
| Khione | `frontend/src/app/khione/page.tsx` |
| Shared UI, styles, fonts | `frontend/src/components/`, `frontend/src/app/globals.css`, `frontend/src/fonts/` |

**Blog, Photography, Music and Recipes** come from the admin panel. Changes appear on the site within a minute, with no rebuild.

| In the admin | What it does |
|---|---|
| Photo upload | Reads camera, date and settings (aperture, shutter, ISO, focal length) from the JPEG, then strips GPS, serial numbers and other private metadata from the file |
| Bulk Upload | Many photos at once, with one album and one set of tags (and optionally one camera). Titles come from the filenames |
| Albums | Optional date (controls ordering) and lens (picked by hand). **Manage Photos** sets the cover photo and which photos are featured |
| Featured photos | Shown as large tiles at the top of their album, as well as in the grid |
| Backfill pages | **Generate Thumbnails**, **Backfill Camera Settings** and **Strip Private Metadata** catch up photos uploaded before each feature existed |
| Music Albums | Title, cover and a Bandcamp link. A blank link shows "Coming soon" |
| Blog posts and Recipes | Stay drafts until `Published at` is set |

The admin colours live in `backend/public/admin/theme.css`.

## Security

| Area | What's in place |
|---|---|
| HTTPS | TLS 1.3 only, with post-quantum key exchange (X25519MLKEM768). HSTS, an enforced Content-Security-Policy, no third-party scripts, and no headers revealing the server software |
| Admin panel | On its own subdomain. Password plus TOTP two-factor, with lockouts after 5 failed tries per IP and per account. Signed-out visitors reach only the sign-in pages, and can send those at most 1 MB |
| API | Read-only, and reachable only from inside the server's Docker network |
| Uploads | File types are checked from the file's contents. Private metadata is stripped from images |
| Server | SSH is key-only and post-quantum-only. The deploy key can run nothing but `infra/deploy.sh`. Automatic security updates, and CrowdSec bans for attacking IPs |
| Supply chain | Actions pinned to exact commits, read-only workflow tokens, and no npm install scripts. Dependabot waits 7 days after a release and auto-merges patch updates only |
| Backups | Nightly, encrypted before they leave the server, kept in a login separate from everything else. Restores are tested |

Found a vulnerability? Please report it privately through the repo's **Security** tab. Details are in [`security.txt`](frontend/public/.well-known/security.txt).

## Deployment

Every push to `main`:
1. runs the checks (tests, lint, types, build, container wiring) - if any fail, nothing is deployed
2. builds both images, tagged with the commit
3. SSHes into the server with a key that can only send that commit ID
4. `deploy.sh` checks the commit is on `main`, validates the new config, deploys, and rolls back if anything fails

One-time server setup:

| Script | Does |
|---|---|
| [`infra/droplet-setup.sh`](infra/droplet-setup.sh) | Deploy user, SSH hardening, automatic updates |
| [`infra/backup/`](infra/backup/README.md) | Nightly backups, and how to restore them |
| [`infra/crowdsec-setup.sh`](infra/crowdsec-setup.sh) | CrowdSec |

In production, the admin panel is at `https://admin.<your domain>/admin`. It needs an `admin` DNS record pointing at the server.

## Maintenance

| When | What |
|---|---|
| Automatic | Security updates, nightly backups, HTTPS certificate renewal, Dependabot patch updates |
| Monthly | Merge any Dependabot pull requests waiting for you. Then on the server: `0brien-restic snapshots` (is the newest backup recent?), `cscli decisions list` (who's banned) and `df -h /` (disk space). Reboot if `/var/run/reboot-required` exists |
| Every 3 months | `0brien-restic check`, and test-restore one file using [the backup guide](infra/backup/README.md) |
| Yearly | Renew the `Expires` date in `security.txt` |

## Built with

- **Frontend:** [Next.js](https://nextjs.org), [Tailwind CSS](https://tailwindcss.com), [Framer Motion](https://www.framer.com/motion/)
- **Backend:** [Symfony](https://symfony.com), [API Platform](https://api-platform.com), [Doctrine](https://www.doctrine-project.org), [EasyAdmin](https://symfony.com/bundles/EasyAdminBundle), PostgreSQL
- **Infrastructure:** Docker, [Caddy](https://caddyserver.com), GitHub Actions, [CrowdSec](https://www.crowdsec.net), [restic](https://restic.net)
