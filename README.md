# tiket.ku - Centralized Event & Ticketing Platform

Event ticketing web app (PHP MVC + MySQL) shared by the Faculty of AI student organizations **PUFA** and **PUMA IS**.
Built for the ISAPMD Final Project.

## Roles

| Role | Can do |
| --- | --- |
| `user` (student) | Browse events, buy and cancel own tickets |
| `organizer` | Everything a user can, plus create / edit / delete **events of their own organization only** |
| `admin` (Faculty Admin) | Everything: all events, users, payments |

Details and test matrix: [docs/ROLE_ACCESS.md](docs/ROLE_ACCESS.md).

## Requirements
PHP 8.0+ with PDO MySQL, MySQL/MariaDB.

## Setup
1. Clone the repo and put the folder where your web server can serve it as `/event_ticketing/` (for XAMPP: `htdocs/event_ticketing`).
2. Create a database, then import in this order:
   ```bash
   mysql -u root -p tiketku < database/tiketku.sql
   mysql -u root -p tiketku < database/migrations/001_add_role_based_access.sql
   mysql -u root -p tiketku < database/migrations/002_align_organizers_with_charter.sql
   mysql -u root -p tiketku < database/migrations/003_ticket_category_and_expiry.sql
   mysql -u root -p tiketku < database/migrations/004_payment_proof_and_review.sql
   mysql -u root -p tiketku < database/migrations/005_sprint3_approval_and_checkin.sql
   ```
3. Copy `config/local.example.php` to `config/local.php` and fill in your DB credentials
   (or set env vars `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`).
4. Make sure `public/uploads/events/` is writable.
5. Open `http://localhost/event_ticketing/public/index.php`.

## Demo accounts
| Role | Email | Password |
| --- | --- | --- |
| admin | admin@tiketku.com | admin123 |
| organizer (PUFA, owns events 1 and 3) | organizer.pufa@tiketku.com | organizer123 |
| organizer (PUMA IS, owns events 2 and 4) | organizer.pumais@tiketku.com | organizer123 |
| user | budi@example.com | budi123 |

Seed passwords are upgraded to bcrypt hashes automatically on first login. Change these before any real deployment.

## Branching strategy
- `main`: stable, release-ready. Only updated by merging `dev` through a Pull Request.
- `dev`: integration branch. All work lands here through Pull Requests.
- `feature/<short-name>`, `fix/<short-name>`, `chore/<short-name>`: branch from `dev`, open a PR back into `dev`.
- Never push directly to `main` or `dev`. CI must pass before merging.

Commit messages follow `type: short description`, with types `feat`, `fix`, `docs`, `chore`, `test`, `refactor`.
Example: `feat: restrict event editing to owning organizer`.

## CI
`.github/workflows/ci.yml` runs a PHP syntax check on every push and pull request to `main` and `dev`.

## Team
| Role | Name |
| --- | --- |
| Product Owner / Business Analyst | Alvionita Nurul Kusuma |
| Scrum Master + DevOps / Release Coordinator | Naurah Ilvina |
| DevOps / Release Coordinator | Abdan Syakura |
| Development Lead | Citra Ramadhani Arisandi |
| QA / UAT Lead | Nelly Marito Sihombing |

## Sprint 3 features

| Story | Where |
|---|---|
| US-16 Event approval | Admin: **Approvals**. Organizer events start as *Pending*; only *Approved* events are in the catalog. |
| US-17 Duplicate order warning | Buy page: a confirmation checkbox is required for a second active order of the same event. |
| US-18 Organizer accounts | Admin: **Users → + Organizer account** (max 5 per organization). |
| US-10 Organizer report | Organizer: **My Events** → event → participants (search by name or ticket code). |
| US-11 Admin recap | Admin: **Recap** (per organization and per event). |
| US-13 CSV export | Event report → **Export CSV**. |
| US-12 QR check-in | Event report → **QR check-in** (scanner, camera or typed code). |
| US-14 Confirmation email | Sent when a payment is confirmed. Gmail SMTP (PHPMailer) when `helpers/mail_config.php` exists (copy `helpers/mail_config.example.php`, never commit it), otherwise PHP `mail()`. |
| Sales close at event start | Events that already started are hidden from the buy form, a direct buy link is refused ("Ticket sales for this event are closed.") and the detail page shows a disabled button. |

Database: run `database/migrations/005_sprint3_approval_and_checkin.sql` once (new columns `events.approval_status/approval_note/decided_at`, `tickets.checked_in_at`).
