# ManaLeague

A **Magic: The Gathering** platform for players and playgroups. ManaLeague lets you run championships and tournaments, challenge friends, climb the Ranked ladder and keep your decks and collection in one place, built mobile-first.

**Live:** [manaleague.com.br](https://manaleague.com.br) (the interface is in Brazilian Portuguese)

The project started as an academic **SSDLC** (Secure Software Development Life Cycle) project, so security is part of the whole cycle, from requirements to deploy.

## Features

| Area | What you can do |
|---|---|
| **Account** | e-mail confirmation for new accounts, signed expiring links and resend with cooldown; existing accounts keep access; e-mail consent at sign-up; "Notificações" in Edit profile chooses, per category, what arrives in the app and by e-mail (today events are the only category with e-mail); delete your own account from Edit profile, which erases personal data and keeps opponents' match history as "Jogador removido"; public privacy policy at `/privacidade` |
| **Events** | every event is a **championship** (points: round-robin league with finals and third-place match, Swiss or Commander pods) or a **tournament** (knockout brackets: single or double elimination and [Commander pod elimination](docs/pod-elimination.md), with 3/4-seat multiplayer phases, explicit organizer confirmation and optional consolation); the type comes from the chosen system, is picked first when creating the event and filters the Events page; standard format rules or custom house rules; repeat a tournament with the same settings; prizes per placement (boosters and a trophy or medal, with an optional image stored as a 512×512 square), handed out automatically when the tournament ends; e-mail to the top three with their placement, record, win rate and prizes |
| **Safety** | block a player (ends the friendship and stops friend requests, challenges and search between you; events still pair you) and report a profile, photo or club notice to an admin-only review queue |
| **Event day** | sign-up by invite link or QR code, player check-in on the event day, round timer and removal of no-shows |
| **Live** | players submit scores from their phones, with confirmation or dispute; public event page (no account needed) and TV mode; pairings, scores, the round timer and notifications show up in real time (WebSocket) |
| **Challenges** | 1v1 matches between friends, casual or ranked: the Challenges page has the ones in progress, answered right on their cards (accept, send the score, confirm or dispute), and your rivalries; finished series live in My matches. A score the opponent does not confirm or dispute within 7 days is confirmed automatically |
| **Ranked** | seasons with ELO/PDL, rank on the profile and moderation ([rules](docs/ranked.md)) |
| **Life counter** | life counter for tournament matches, challenges and Ranked, shared between the players' phones in real time (works offline and syncs back); counters are only available from their registered match. Matches played with it get a life chart of each game, with misclicks filtered out. Clicking a played match in My matches opens its summary: players, decks, score, winner, the ELO each player won or lost in ranked matches, and the life chart, which can be collapsed |
| **Decks** | deck building with Scryfall search, a short description written by the owner and shown to everyone who can see the deck, import and export (Arena format and ManaBox CSV), foils, Commander decks where any eligible card in the list can be set as commander, swapped or moved back, a Tokens section listing the tokens and emblems the deck's cards create (plus the ones the owner adds, with how many to bring and how many they own), banned-card tag, Pauper legality check (cards never printed at common are tagged and blocked from official-rules tournaments), a card view with the images stacked by mana cost, opening-hand simulator, version history and deck comparison; share a deck through a link that anyone can open, even without an account, and turn it off at any time |
| **Collection** | ManaBox CSV import, search only your own cards and see what is missing to build a deck; a token search (switch, or type "token"/"ficha") and a Token type filter |
| **Profile** | personal address (`/p/your-handle`), photo or emoji, showcase, stats, recent form, achievements (some of them secret) and a shelf with the trophies and medals won in events, up to 3 of them highlighted; "Meus prêmios" lists the boosters still to be collected |
| **Year in review** | Wrapped-style recap of the year in story screens (matches, busiest month, deck of the year, rival, events, Ranked peak, achievements, time on the life counter) and a 1080×1920 stories-format image to share from the phone or download; announced on the dashboard in December and January |
| **Community** | friends, dashboard, feed, notifications and clubs |
| **Patch notes** | an in-app tab with what changed in each version, published from GitHub Releases |

## Stack

- **Back end:** Laravel 12 and PHP 8.4, with business rules in `app/Services/`.
- **Front end:** Blade, plain CSS and JavaScript, with no build step. The design system lives in `public/css/ui.css`.
- **Database:** PostgreSQL 17. Tests run on in-memory SQLite.
- **Infrastructure:**
  - Docker Compose, with the same runtime locally and in production;
  - Caddy (TLS) and a WAF: Nginx + ModSecurity with the OWASP CRS;
  - Laravel Reverb for real time (WebSocket), with a polling fallback;
  - AWS: EC2, S3 for profile photos and SES for e-mail;
  - Cloudflare at the edge.
- **Integrations:** the [Scryfall API](https://scryfall.com/docs/api) for card data, images and ban lists.
- **Delivery:** GitHub Actions, SonarQube Cloud and Terraform.

```text
Internet → Cloudflare → Caddy (TLS) → Nginx + ModSecurity/OWASP CRS → PHP-FPM/Laravel → PostgreSQL
                               └→ /app/* (WebSocket) → Laravel Reverb
```

Details and past decisions are in [docs/architecture.md](docs/architecture.md).

## Running locally

You need Docker with Compose.

```bash
cp .env.example .env
# in .env, fill in:
#   APP_KEY=base64:<output of: openssl rand -base64 32>
#   DB_PASSWORD=<output of: openssl rand -hex 24>
docker compose up -d --build --wait --wait-timeout 300
```

- The app runs at [http://localhost:8080](http://localhost:8080). Migrations run automatically on startup.
- After changing code, run the same `docker compose up` again to update it.
- To see the e-mails the app sends (account confirmation, password reset, podium), set `MAIL_MAILER=smtp` in `.env` and start the stack with `docker compose --profile mail up -d --build --wait`. [Mailpit](https://mailpit.axllent.org) catches every message at [http://localhost:8025](http://localhost:8025); nothing leaves your machine. The `mail` profile never runs in production.

Demo data (it **never** runs in production):

```bash
docker compose exec app php artisan db:seed --class=DemoSeeder
```

- Organizer login: `demo@manaleague.test`, password `manaleague123`.
- Friends with the same password: Ajani, Chandra, Jace and Liliana.

## Tests and quality

```bash
php artisan test                           # PHPUnit suite (feature and unit)
php artisan test --filter TestName         # a single file or method
node --test "tests/js/*.test.cjs"          # JS tests
composer lint                              # Pint in check mode
```

Every behavior a player can notice has a test. See [docs/testing.md](docs/testing.md).

## CI/CD

The pipeline in `.github/workflows/pipeline.yml` runs on every pull request to `main` and every push to `main` (deploy only happens on push):

1. **Automated tests:** the full suite on PostgreSQL.
2. **Dependency and filesystem scan:** Composer Audit and Trivy.
3. **SonarQube Cloud:** a required Quality Gate.
4. **WAF:**
   - builds the app image once, tagged with the commit SHA, and starts app/Reverb from that same image without rebuilding;
   - checks legitimate traffic, classic attacks (SQLi, XSS, LFI, RCE...), forged IP headers and the Reverb WebSocket;
   - after all smoke tests pass, exports that image with a SHA256 checksum as `app-image-<commit SHA>` (also on pull requests; retained for one day).
5. **Deploy to EC2:**
   - SSH is opened only during the deploy, only for the runner's IP;
   - downloads the tested image artifact from the same workflow run and transfers it alongside the source and production environment;
   - checks SHA256, imports the image and verifies the expected commit tag before switching the release symlink;
   - starts Compose with `--no-build`: no PHP extension or Composer compilation runs on EC2, and no new registry or secret is needed;
   - patch notes are synced.

A second workflow, `.github/workflows/daily-tasks.yml`, runs the production routines every day at 06:00 (Brasília) and on demand (**Actions → Daily tasks → Run workflow**): it refreshes the ban list of each format the Pauper legality of every deck card and the tokens older deck cards create from Scryfall, confirms challenge scores left unanswered for 7 days, retries podium e-mails that failed to send, and erases the IPs of ranked scores older than 90 days. The deploy also runs the card checks. The run fails, and GitHub notifies the team, when a task fails (for example, Scryfall does not answer).

A third workflow, `.github/workflows/ios.yml`, compiles the iOS app on a macOS runner when `mobile/` changes, opens it on the simulator against a throwaway site with demo data and keeps the screenshots for 7 days. It does not sign or publish anything.

Publishing, editing or deleting a GitHub Release only syncs the patch notes. It does not test or redeploy code. Each published release becomes a card in the Patch notes tab and a notification for every account ([docs/patch-notes.md](docs/patch-notes.md)).

Deployment regression checks run in the WAF job and can also run locally (Bash and Node.js required):

```bash
bash docker/deploy/test-load-image.sh
node --test tests/js/deploy-pipeline.test.cjs
```

## Project structure

| Folder | Contents |
|---|---|
| `app/Services/` | business rules (subfolders `Community/`, `Decks/`, `Ranked/`); controllers stay thin |
| `routes/` | one file per module: `competition`, `live`, `deck-tools`, `community`, `challenges`, `ranked`, `life` |
| `resources/views/` | Blade views, components (`<x-avatar>`, `<x-icon>`, `<x-ui.*>`) and partials |
| `public/css/`, `public/js/` | design system (`ui.css`), per-module CSS and page scripts |
| `database/migrations/` | database schema |
| `tests/` | PHPUnit tests (`Feature/`, `Unit/`) and JS tests |
| `docker/`, `deploy/` | entrypoint, Caddy and WAF configuration |
| `mobile/` | iOS app (Capacitor): native project, offline page and icon |
| `terraform/` | EC2, S3, SES and Cloudflare |
| `docs/` | architecture, development rules and security |

## Documentation

The docs are written in Portuguese.

- **Architecture and modules:** [architecture.md](docs/architecture.md)
- **iOS app:** [architecture, diagrams and how to build](docs/ios-app.md) and [App Store publishing](docs/app-store.md)
- **Development rules:** [UI](docs/ui-rules.md) · [back end](docs/backend-rules.md) · [testing](docs/testing.md)
- **Account verification:** [ML-102 flow and mail configuration](docs/email-verification.md)
- **Ranked:** [ELO/PDL and rules](docs/ranked.md)
- **Security:** [SSDLC](docs/ssdlc.md) · [requirements](docs/requirements.md) · [threat model](docs/threat-model.md)
- **Releases:** [patch notes](docs/patch-notes.md)

## Contributing

- **Branches:** `<ticket>-<type>-<english-description>`, for example `ML-102-feat-email-verification`; one ticket per branch, reaching `main` through a pull request.
- **Commits:** `<ticket> - <type>: <English description>`, for example `ML-102 - feat: require email verification for new accounts`; one commit per topic.
- **Before opening a PR:**
  - the full test suite passes;
  - UI changes are checked on desktop (1280px) and mobile (390px), in dark and light themes;
  - this README is updated when the change adds or alters something it describes.
- **Working with Claude Code:** project rules are in [CLAUDE.md](CLAUDE.md), and skills in `.claude/skills/`.

## Team

| Name | Role | GitHub |
|---|---|---|
| Vinicius Vitório Rodrigues | Owner · Engineer | [@viniciusVitorio](https://github.com/viniciusVitorio) |
| Vinícius Salvador | Contributor · Engineer | [@viniciusslvdor](https://github.com/viniciusslvdor) |

## License

Code released under the [MIT](LICENSE) license © 2026 Vinicius Vitório Rodrigues. Composer dependencies use permissive licenses (MIT, BSD, Apache-2.0); `nette/*` is dual-licensed and used under BSD-3-Clause.

**Magic: The Gathering** and card names, symbols and images are property of Wizards of the Coast. ManaLeague is unofficial Fan Content permitted under the [Fan Content Policy](https://company.wizards.com/en/legal/fancontentpolicy). Not approved/endorsed by Wizards. Portions of the materials used are property of Wizards of the Coast. © Wizards of the Coast LLC.

Card data and images come from the [Scryfall API](https://scryfall.com/docs/api), following its guidelines (no charge for access to the data, images without cropping the artist credit). ManaLeague is not affiliated with Scryfall.
