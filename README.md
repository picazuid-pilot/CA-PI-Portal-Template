# C.A. Public Information Work Portal — Template

[Demo](https://gyration-finale-flatterer.ngrok-free.dev/login.php)

A self-hosted web portal built for **Cocaine Anonymous Public Information (PI) committees**, covering the day-to-day work described in the official [C.A. World Service Conference Public Information (WSCPI) Handbook](https://pi.ca.org/wp-content/uploads/2025/12/2025-Revised-PI-Handbook.pdf): member/customer records, print materials & inventory, outreach requests, finances, a shared calendar, a document archive, and role-based access matching the committee structure suggested in the Handbook.

This repository is a **template**: it was extracted from a real, working district deployment (Region South, Netherlands) so that other districts, areas, or regions anywhere in the world can adopt it, translate it into their own language, and configure it for their own committee.

> **Live example**: this template started life as a Dutch-language deployment. Some parts of this English version are still mid-translation — see [Translation status](#translation-status) below before you deploy it.

---

<img width="360" height="200" alt="Screenshot from 2026-09-13 15-45-30" src="https://github.com/user-attachments/assets/5ed6991a-2ada-4538-9689-eec3ada1abc4" />
<img width="360" height="200" alt="Screenshot from 2026-09-13 15-45-52" src="https://github.com/user-attachments/assets/e92fcf1d-755c-49cd-a0d8-32bb3c83719e" />

Screenshots from the Dutch Portal:

<img width="360" height="200" alt="dashboard" src="https://github.com/user-attachments/assets/f5ff034a-7c85-44e4-9c47-d337b81e1436" />
<img width="360" height="200" alt="finance" src="https://github.com/user-attachments/assets/3f0cede7-e6c6-4e6b-9ac1-6dbecd15b6d4" />
<img width="360" height="200" alt="leveranciersvergelijking" src="https://github.com/user-attachments/assets/ced21ea2-ed5b-4f6d-8580-78c0b93f2479" />
<img width="360" height="200" alt="funding" src="https://github.com/user-attachments/assets/f17b8ed1-9ccb-4a16-92ec-b0b113b26e86" />
<img width="360" height="200" alt="accounting" src="https://github.com/user-attachments/assets/d52ffed9-bc86-4574-bd6e-2957b43260fd" />
<img width="360" height="200" alt="reserveren" src="https://github.com/user-attachments/assets/54afe792-a161-4b14-9da7-cf6de10a021a" />
<img width="360" height="200" alt="mailcampagne" src="https://github.com/user-attachments/assets/faaf26c6-68c8-45f6-a1b4-dd5ff00cc963" />
<img width="360" height="200" alt="filelinking" src="https://github.com/user-attachments/assets/ec1b86ff-00bf-4511-9986-069f08683a0f" />
<img width="360" height="200" alt="agenda" src="https://github.com/user-attachments/assets/ac98fa7c-e256-4163-b3ca-3151294d0baa" />
<img width="360" height="200" alt="voorraad" src="https://github.com/user-attachments/assets/b902afe7-a20c-4914-9fba-bf3598aef24d" />
<img width="360" height="200" alt="servicediscriptions" src="https://github.com/user-attachments/assets/32f3b3c8-20a1-4c08-afd2-a2a29dc8bc9b" />
<img width="360" height="200" alt="external order link" src="https://github.com/user-attachments/assets/8bd29f56-9cb9-43a8-9ef6-a1f812c1bae7" />


Video's from the English Portal (offline installation):

[![Flyer-Creator](https://img.youtube.com/vi/TqXTO-TgfaY/0.jpg)](https://www.youtube.com/watch?v=TqXTO-TgfaY)

Video's from the Dutch Portal:

[![Flyer-Creator](https://img.youtube.com/vi/qDnl0q6-w2M/0.jpg)](https://www.youtube.com/watch?v=qDnl0q6-w2M)

[![Flyer-Creator](https://img.youtube.com/vi/40qS-KH2h50/0.jpg)](https://www.youtube.com/watch?v=40qS-KH2h50)


## What this portal does

Organised around the roles in the WSCPI Handbook (see [`docs/roles.md`](docs/roles.md) for the full list with suggested sobriety/experience guidelines per role):

- **PI Locations** — a customer/contact database of institutions you do outreach with (hospitals, schools, treatment centres, etc.), with activity tracking, a status map, campaigns, "targets" for media outreach, and campaign ideas split into **physical** (print/press/media) and **online** (social media) workflows, each approved and carried out by the matching coordinator role.
- **Print** — regional stock/inventory (with photo/video/PDF previews), fixed literature packages, suppliers & pricing, and an order-approval workflow.
- **Planning & Agenda** — a shared calendar (with a visual month view), outreach/professional-presentation scheduling, and a simple shared to-do list.
- **Finance** — transactions, balance, reimbursement requests, resale/on-account tracking, joint-purchase splitting, CSV export, and configurable local or cloud (Google Drive / Infomaniak kDrive) attachment storage.
- **Drive Database** — a curated, downloadable-file catalogue with hover-preview thumbnails (image, video, or PDF), split into a general archive and a Secretary-managed Minutes & Agendas section.
- **Members** — self-service profiles (with photo, contact info, and an optional "coverage region" shown on a map), a full member directory, and IT-only role/account management.
- **Promotional items & reservations** — stock has two main categories, *Print* and *Promotional items*, each with its own subcategories. Promotional items (banners, table cloths, roll-ups…) can be reserved by any member under Planning → Reserve; the system prevents double-booking and shows reservations in the shared calendar.
- **Email builder (Laposta, Mailchimp, Brevo or HTML export)** — under Campaigns → *Email campaigns*, *Build email* opens a block editor (title, text, image, text + image, columns, button, divider, video link, social media, C.A. standard texts and logo picker; drag and drop, live desktop/mobile preview, house style with colours and fonts, test email to yourself). Push it as a draft or schedule it via **Laposta**, **Mailchimp** or **Brevo**, or use the **HTML export** for any other mail tool (with the right unsubscribe tag for Laposta, Mailchimp, Brevo or MailerLite). The send date appears in the shared calendar automatically. The mail tool does the sending, the lists and the unsubscribe link. API keys are entered once by IT and stored on the server only. Available to the chair, IT and the PI Social Media Coordinator.
- **Social planner (BrightBean, Postiz or manual)** — under Campaigns → *Social posts*, *Social planner* prepares one post for several networks at once (Facebook, Instagram, LinkedIn, X, Threads, Bluesky, Mastodon, TikTok, YouTube, Pinterest, Google Business Profile) with photos and video, a live check per network (text length, required media, YouTube title) and an optional separate text per network. Push it as a draft or schedule it through **BrightBean** (its free hosted workspace includes API access) or **Postiz** (paid cloud or self-hosted); both do the publishing, or work **manually**: the planner keeps the plan and the calendar entry and you post yourself. Posts with a date appear in the shared calendar. Failed accounts can be retried without posting twice, and a pushed post can be withdrawn. With hosted BrightBean the planner also reads back the status per account (draft, waiting for approval, scheduled, published with a link, failed with the reason) and the numbers per post and per channel. API keys are entered once by IT and stored on the server only. Available to the chair, IT and the PI Social Media Coordinator.
- **Campaign statistics & activity log** — in the button row at the top of the Campaigns tab, *📊 Campaign statistics* lists every online campaign with its status, the emails and social posts that belong to it and their numbers, plus a log of everything that was done (building, pushing, scheduling, sending, withdrawing, approving) and manual entries for things done outside the portal, in the same spirit as the activities per PI Location. Link an email or post to a campaign with one drop-down; *Update numbers* reads sent, opened, clicked and unsubscribed from Laposta, Mailchimp or Brevo and the numbers per network from hosted BrightBean. Available to the chair, IT and the PI Social Media Coordinator; permanent IT can also erase single log lines or clear the whole log.
- **Flyer editor** — *🎨 Flyer editor* in the button row of the Campaigns tab, open to every logged-in member: a simple editor for making a flyer or social image without Photoshop. Text, shapes, lines and your own pictures; the official C.A. logo range and the 6th Tradition sentence can be dragged onto the flyer; export is **PNG or PDF only** (A3–A6 and DL at 300 dpi, plus 1080 × 1080 / 1080 × 1920 px for social media), after which it points to the CA Drukwerk Checker and the Print-Ready-Maker for the print check, bleed and CMYK. Built on Konva (hosted locally in `vendor/`). Also: 21 built-in free fonts plus your own (`.ttf`/`.otf`/`.woff`/`.woff2`/`.zip`, e.g. from DaFont, kept in your browser), outline and drop shadow on text, layers you can reorder, proportional-only logos with a flat-background notice, a *Photos* tab with free Pixabay images (IT enters a free API key; stored on the server only) and a **guest link** so people outside the committee can use the editor without an account (every member, so every PI liaison too, can create links and manage their own; IT, chair, Media Coordinator and PI Social Media Coordinator see and revoke all links). Only Dutch and English have a verified 6th Tradition sentence; add more in `district.php` with `FLYER_TRADITIEZINNEN` once the wording is verified.
- **Monthly targets** — on the *Targets* tab of PI Locations, the chair posts the task of the month for the roles of their choice (for example: *all PI liaisons: find 3 new places where you may leave flyers…*). Fields: an optional message above, the task description, an optional message below and attachments (documents and photos). Posting it sends a portal message plus **one e-mail with the attachments** to everyone holding the chosen roles, shows it as a month-long item in the shared agenda (and the calendar feed) and writes it to its own log. Every target is a compact tile you fold open. The chair can also forward a target to individual people, for example a new member who joined later. Everyone can read the targets and the log; only the chair can post, edit, send again, forward or delete.
- **Modules & IT Settings** — part of the portal is standard, part is optional. Permanent IT can switch ten optional parts on or off with checkboxes under *IT Settings* (dashboard → *Members and IT Settings*): *Bulk import*, *Campaigns*, *Targets* and *Idea development* (PI Locations), *Orders* and *Suppliers & pricing* (Print), *To-do* and *Reserve* (Planning & Calendar), *Resales* and *Joint purchases* (Finance). Everything is on by default, so a district can start small (say: customer directory, stock and simple finance) and grow. Off means the buttons, tabs and calendar items disappear and the pages and APIs of that part are closed; the data is kept, so switching a part back on restores everything. New parts that are thought of later arrive as loose files plus a small `modules/<id>.json` and show up in IT Settings, off by default (see `htdocs/modules/README.txt`).
- **Bulk import of locations** — under PI Locations → *Bulk import*, upload a filled-in template as Excel (`.xlsx`, `.xls`), OpenDocument (`.ods`, `.ots`) or CSV. The file is read in the browser by a small built-in reader (no extra library) and only the first sheet is used. Yes/no columns accept `yes`/`no` or `ja`/`nee` (and `true`/`false`, `1`/`0`), dates `YYYY-MM-DD` or real spreadsheet dates, and coordinates with a comma or a dot. Values the import cannot read are reported as warnings afterwards instead of being lost silently.
- **Hardened by default** — a root `.htaccess` blocks hidden files (`.git`, `.env`), backups, dumps and the `test_*.php` pages (delete those from the server when you're done testing mail/drive; to use them temporarily, comment out that rule). MapLibre, PapaParse and Konva are hosted locally in `vendor/`, so no external CDN script can be tampered with.
- **Idea development** — physical and online ideas, campaigns and targets, each with file attachments.
- **Temporary IT rights** — a committee member can request IT rights when IT is unavailable; IT gets an email with a link to approve (and pick the duration: 15 minutes to 4 hours) or reject. The rights expire on their own and never include granting IT roles or touching IT accounts.
- **An optional read-only demo account** (`dummy` / `dummy`) that can browse every page but cannot create, edit, delete, or submit anything — handy for presentations. It is **off by default**; switch it on in `district.php` (`DEMO_ACCOUNT_ENABLED`).

> **What's new:** see [CHANGELOG.md](CHANGELOG.md) ([Nederlands](CHANGELOG.nl.md)) for the latest highlights, such as the reservation system, the email builder and the social planner.

## Requirements

- Standard shared PHP hosting (PHP 8+, no special extensions, no database). This has been tested and runs on free hosting (InfinityFree) with real usage.
- No build step, no Composer, no Node — it's plain PHP + vanilla JavaScript. Copy the files up via FTP and it works.
- Data is stored as flat JSON files under `data/`, which is protected from direct web access via `.htaccess`. No database server needed.
- Optional, all free-tier friendly:
  - A [MapTiler](https://cloud.maptiler.com/) account (free, 100k map loads/month) for a proper street map instead of the bare demo style.
  - An email account for SMTP notifications (e.g. a free Gmail address with an [app password](https://myaccount.google.com/apppasswords)).
  - A Google Drive or Infomaniak kDrive account if you want attachments backed up off-host.

## Getting started (5-minute version)

1. **Copy** the contents of `htdocs/` (English) or `htdocs-nl/` (Dutch / Nederlands) to your hosting's web root.
2. **Edit `district.php`** — this is the *only* file you need to change. It has inline comments for every setting: your committee's name, colours, map location, invite code, email, and (optionally) cloud storage.
3. **Upload**, then visit `yoursite.com/login.php`, click "Create account", enter the invite code you set, and create the first account.
4. **Make yourself admin**: the very first account is not automatically an admin — open `data/users.json` on your hosting (via FTP/file manager) and add `"admin"` to that user's `roles` array. After that, all further role management happens in the portal itself (Members → Member Management).

<img width="807" height="309" alt="Screenshot from 2026-09-13 13-53-40" src="https://github.com/user-attachments/assets/f42a27b4-ac8d-4819-b6de-d2b70159acde" />

5. Explore the dashboard and start customising. (Want a read-only demo login for presentations? Enable `DEMO_ACCOUNT_ENABLED` in `district.php` — it is off by default.)

See [`docs/setup.md`](docs/setup.md) for a more detailed walkthrough (hosting quirks, SMTP setup, storage backends, backups), and [`docs/personalization-checklist.md`](docs/personalization-checklist.md) for an in-order checklist of everything worth personalizing for your own district (invite code, email provider setup, and — importantly — how to route the right notifications to the right committee roles).

## Repository structure

```
htdocs/                  → everything you upload to your web host (English)
htdocs-nl/               → the same portal in Dutch (Nederlandse versie) — same features, Dutch UI
  district.php           → THE file you edit — all per-district settings
  config.php             → shared core logic (leave alone)
  api_*.php              → backend endpoints, one per module
  *.php                  → the actual pages (index.php is the dashboard)
  partials/              → shared page fragments (e.g. the top bar)
  modules/               → optional: module files (modules/<id>.json) for loose parts, see modules/README.txt
  templates/             → Excel, OpenDocument and CSV templates for the bulk-import features
  data/                  → created automatically; all your district's data lives here
docs/                    → setup guide, personalization checklist, role descriptions, translation notes
```

## Translation status

This template is being translated from its original Dutch codebase into English **file by file**, precisely because most files call shared functions defined in `config.php`, and renaming those functions requires updating every caller in the same pass to avoid breaking things silently.

| Layer | Status |
|---|---|
| `district.php` (the file you actually edit) | ✅ Fully English text, comments, and role **keys** (e.g. `chair`, `treasurer`) |
| `config.php` (shared core functions) | ✅ Comments fully English. Internal function/variable names and data-folder names are intentionally kept as their original Dutch identifiers (e.g. `heeft_rol()`, `read_json()`, `DATA_DIR . '/locaties'`) — every other file calls these by these exact names, so they're treated like the role keys: stable internal identifiers, invisible to end users, not part of the translation |
| `auth.php`, `login.php`, `reset_password.php` (was `reset_wachtwoord.php`), `partials/topbar.php` | ✅ Translated **and locally tested** (register, login, logout, demo account, forgot-password all confirmed working) |
| `index.php`, `style.css.php` | ✅ Translated — ready for you to test locally |
| `api_members.php` (was `api_leden.php`), `member_management.php` (was `ledenbeheer.php`), `members.php` (was `ledenoverzicht.php`), `profile.php` (was `profiel.php`), `committee_roles.php` (was `committee_rollen.php`) | ✅ Translated — ready for you to test locally |
| `api_locations.php` (was `api_locaties.php`), `locations.php` (was `locaties.php`), `external_request.php` (was `extern_bestellen.php`) | ✅ Translated — ready for you to test locally |
| `api_print.php` (was `api_drukwerk.php`), `print.php` (was `drukwerk.php`) | ✅ Translated — ready for you to test locally |
| `api_outreach.php` (was `api_voorlichting.php`), `outreach.php` (was `voorlichting.php`) | ✅ Translated — ready for you to test locally |
| `api_finance.php` (was `api_financien.php`), `finance.php` (was `financien.php`) | ✅ Translated **and locally tested** |
| `api_drive.php`, `drive_files.php` (was `drive_database.php`), `minutes_agendas.php` (was `notulen_agenda.php`) | ✅ Translated — ready for you to test locally |
| `lib_drive.php`, `lib_kdrive.php`, `storage.php` | ✅ Translated, including internal function names (e.g. `drive_available()`, `kdrive_upload_file()`) — every caller updated in the same pass |
| `test_drive.php`, `test_email.php`, `test_kdrive.php` (dev/debug utilities) | ✅ Translated |
| All other `.php` files (pages + API endpoints) | 🔴 Not yet translated — still the original Dutch UI text, code, and comments |

**In practice this means:** the portal is now **fully translated** — every page, API endpoint, shared library, and dev utility runs in English. See [`docs/translation-plan.md`](docs/translation-plan.md) for the file-by-file history of how this was done, and the naming conventions used (which internal identifiers changed vs. which stayed as-is).

If you'd like to help translate this template into your own language for your district, see [`CONTRIBUTING.md`](CONTRIBUTING.md).

## Roles

Role keys used internally (now `admin`, `chair`, `treasurer`, `secretary`, `coordinator_distribution`, `coordinator_outreach`, `coordinator_literature`, `media_coordinator`, `social_media_coordinator`, `liaison` — renamed to English ahead of schedule, see [Translation status](#translation-status)) never change once you're using the app with real data — the *labels* shown to your members are what you translate/customise. Full descriptions, based directly on the WSCPI Handbook, are in [`docs/roles.md`](docs/roles.md) and are also shown in-app under **Members → Committee Service Roles**.

## License

See [`LICENSE`](LICENSE). Contributions and forks for other districts, areas, and regions are actively encouraged — that's the whole point of this repository.

## Credit

Originally built for Cocaine Anonymous Public Information, Region South (Netherlands). Content and role structure follow the C.A. World Service Conference Public Information Committee's Handbook; this project is not an official CAWS product.
