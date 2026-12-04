# What's new

Highlights of the PI Work Portal template, newest first. Everything below is in both `htdocs/` (English) and `htdocs-nl/` (Dutch). Dutch version: [CHANGELOG.nl.md](CHANGELOG.nl.md).

## December 2026

### ✉ Email builder — build, export or send

A Laposta-style block editor inside **Campaigns → Online → Build email**, so a district can design newsletters without leaving the portal.

- **Blocks:** title, text (bold, links, lists), image, text + image, columns, button, divider, spacer, video link, social icons, and a **standard-text block** (C.A. slogan with ™ or ®, Tradition Six, disclaimer — Dutch and English).
- **Drag and drop** (or ↑ ↓), live **desktop / mobile preview**, test email to yourself.
- **House style:** colours with hex fields and quick swatches, per-block background / text / button colours, **Open Sans** by default or any Google Font, logo and footer text.
- **C.A. logo picker:** choose from the official logo-finder catalogue (216 logos, 18 languages); the chosen logo is copied to your own server, so mails don't depend on a third party.
- **Email-safe output:** tables plus inline CSS, responsive on phones, every input sanitised on the server.
- **Pick your mail tool** (IT sets it once under *Email connection*, or `MAIL_PROVIDER` in `district.php`):
  | Option | What it does |
  |---|---|
  | **Laposta** | Pushes the email as a draft or schedules it for a date and time (several lists). |
  | **Mailchimp** | Creates the campaign, uploads the HTML, optionally schedules it (whole quarter hours, one list per campaign). |
  | **Brevo** | Creates the campaign with the HTML, recipients and optional schedule. |
  | **HTML export only** | No connection: download the `.html` or copy it, formatted for Laposta, Mailchimp, Brevo, MailerLite or "other tool" (the right unsubscribe tag is included). |
- **Calendar:** the send date shows up in the shared agenda automatically (read-only).
- **Safe by design:** API keys are stored on the server only and are never shown again; only the permanent IT admin can set them.
- **Status:** Laposta, Mailchimp and Brevo are built against their public API documentation and tested against mock servers. Please try your own account once with a draft before relying on scheduling. You need an account with the usual prerequisites (e.g. Laposta: signed data processing agreement, approved sender address, API key).

### 📦 Promotional items & reservation system

- Stock now has two main categories, **Print** and **Promotional items**, each with its own subcategories.
- Members reserve promotional items (banners, table cloths, roll-ups…) under **Planning → Reserve**, with per-day availability checks so nothing is double-booked.
- Reservations appear read-only in the shared agenda, and the dashboard's Planning & Agenda card has a direct **Reserve** button.

### 💶 Reimbursements

- **Mark as paid** for the treasurer and IT on every approved claim, for reimbursements paid outside the portal (for example by payment request).

### 🔒 Security hardening

- A root `.htaccess` blocks hidden files (`.git`, `.env`), backups, dumps and test pages; `data/` is not reachable from the web.
- Map and CSV libraries are **self-hosted** (`vendor/`), so no third-party script can be swapped in under your pages.
- Mutating API calls are guarded centrally: GET can't change data, the demo account can't change anything, and sensitive actions are rate-limited.

## Earlier

- **Idea development** — physical and online ideas, campaigns and targets, with file attachments.
- **Temporary IT rights** — a committee member can request IT rights when IT is unavailable; IT approves by email link with a duration from 15 minutes to 4 hours, and the rights expire on their own.
- **Member uploads** — members can upload to the Drive Database within a quota.
- **Drive Database** — categorised, downloadable files with hover previews, including a Secretary-managed Minutes & Agendas section.
- **Read-only demo account** — off by default (`DEMO_ACCOUNT_ENABLED`).

## Upgrading

Copy the changed files over your installation via FTP (show hidden files so `.htaccess` goes along) and keep your own `district.php` and `data/`. New optional settings are documented in `district.php` (`MAIL_PROVIDER`, `MAILCHIMP_API_KEY`, `BREVO_API_KEY`, `MAIL_TIMEZONE`).
