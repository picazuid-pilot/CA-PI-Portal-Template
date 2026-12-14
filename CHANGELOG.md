# What's new

Highlights of the PI Work Portal template, newest first. Everything below is in both `htdocs/` (English) and `htdocs-nl/` (Dutch). Dutch version: [CHANGELOG.nl.md](CHANGELOG.nl.md).

## December 2026

### 📦 Packing slips and a pick list for print requests

For whoever picks and packs the print requests (Print → *Requests*).

- **Packing slip:** click a request (or select it with Tab and press Enter) to open a printable packing slip: request number, date, status, who requested it (for an external request also the organisation, e-mail and phone), the delivery address in large print, each item with its quantity and weight (for example 100 leaflets at 500 g per 100 = 500 g), the total weight, a tick box per line, the requester's note and the coordinator's comment, and lines for "packed by" and "received by". *Print* prints only the slip, on A4. Buttons in the row (*Assess*, *Correct*, *Delete*) still work as before.
- **Pick list:** the new *🖨 Pick list* button gathers several requests at once. Tick the requests (approved ones from the last 30 days are ticked already; buttons for *All approved*, *All open* and *None*). Page 1 adds up every item with its total quantity, weight and who it is for, in the order of the stock list so you walk the shelves once, plus a list of the requests with their delivery address. After it comes one packing slip per request, each on its own page (can be switched off). One print job for everything.
- Weights come from the stock list (*Weight* and *per how many*); items without a known weight are shown with — and the total says how many are missing.
- Changed: `print.php` only.

### 📥 Bulk import: Excel, OpenDocument and plain yes/no

The *Bulk import* tab under PI Locations now takes more than CSV.

- **Upload a spreadsheet directly:** `.xlsx` / `.xlsm` (Excel), `.xls` (Excel 97–2003), `.ods` / `.ots` (LibreOffice and other OpenDocument programs) and still `.csv`. Only the first visible sheet is read; the first row is the header row from the template. The file is read in the browser by a small reader of our own (`spreadsheet_reader.js`, no third-party library; formulas and macros are never run; a password-protected file is refused with a clear message), up to 5,000 rows at a time and 15 MB for a spreadsheet.
- **yes/no instead of true/false:** fill in `yes`/`no` (English portal) or `ja`/`nee` (Dutch portal); both portals read both, plus `true`/`false`, `waar`/`onwaar`, `1`/`0` and `x`. Before, only `true`, `yes`, `1` and `on` counted as yes and everything else (including `ja`) was silently read as no. A value that cannot be recognised is now read as no *and reported* after the import.
- **New templates:** an Excel template (`.xlsx`) and an OpenDocument template (`.ods`) with drop-down lists on the yes/no and pick-list columns and columns formatted as text (so a phone number keeps its leading zero), next to the CSV template. The CSV template now uses yes/no (the Dutch one ja/nee), the English one has English example text, and all three have the `infoPakketGeleverd` column.
- **More forgiving:** column names in the header may use other capitals, spaces or dashes (`Flyers Toegestaan` works), decimal commas in `lat`/`lng` (`51,9225`) work, dates as `D-M-YYYY` (or `M-D-YYYY` when the portal's date format is month-first) are converted, English names (`phone`, `landscape`, `visit`, …) are accepted for the pick-lists, and unknown or ignored columns are listed before you import.
- **Safer:** the import button can no longer be pressed twice, a server error shows a message and lets you try again, and warnings and errors are shown as plain text with the row number as you see it in your spreadsheet. The server stops at 5,000 rows per request.
- New files: `spreadsheet_reader.js`, `templates/locaties_bulk_sjabloon.xlsx` and `templates/locaties_bulk_sjabloon.ods`; changed: `locations.php`, `api_locations.php` and `templates/locaties_bulk_sjabloon.csv`. The part can still be switched off under *IT Settings*.

### 🧩 Modules and IT Settings: grow at your own pace

Part of the portal is now **standard** and part is **optional**. Permanent IT switches the optional parts on or off with checkboxes, so a district can start with, say, only the customer directory, stock and simple finance and add more when it is ready.

- **Where:** on the dashboard the *Members* card becomes *Members and IT Settings* for permanent IT (everyone else still sees *Members*), with a new *IT Settings* button. Only **permanent IT** can open and change it: not people with temporary IT rights and not the demo account. Nothing changes for a district until IT switches something off.
- **Standard (always on):** Customer directory and New location; Stock, Requests and Packages; Shared calendar and Outreach; Overview, Reimbursements, Bookkeeping and Balance sheet; Drive Database; Profiles, Committee Service Roles and Member Management.
- **Optional (ten, all on after the update, so nothing disappears):** *Bulk import*, *Campaigns* (with the e-mail builder, social planner, flyer editor, statistics and guest links), *Targets* (monthly and media targets) and *Idea development* under PI Locations; *Orders* and *Suppliers & pricing* under Print; *To-do* and *Reserve* under Planning & Calendar; *Resales* and *Joint purchases* under Finance.
- **Off means off:** the buttons and tabs disappear (also on the dashboard), a link to a tab of an off part falls back to the first tab, a separate page shows a tidy "this part is switched off" page, and the APIs refuse the actions of that part (HTTP 403, also for people who know the address). Calendar items of an off part (targets, reservations, e-mail and social posts) leave the shared calendar and the calendar feed, and guest links of the flyer editor stop working when Campaigns is off.
- **Your data is kept:** nothing is deleted. Switch the part on again and everything is back. Bookings that are linked to a switched-off resale or joint purchase keep their link, even when you edit them.
- **Dashboard order:** the standard buttons come first and the optional ones after them. The *Finance* card gets *Bookkeeping* and *Balance sheet* as standard buttons (*Overview* and *Balance sheet* open the same screen).
- **Log:** IT Settings lists the latest changes: who, when, and which part went on or off.
- **Later extras as loose files:** a new part arrives as its pages and APIs plus a small `modules/<id>.json` (name, explanation, dashboard buttons, card). It shows up in IT Settings with a checkbox, **off by default**, and a faulty module file is skipped and reported there. See `modules/README.txt`; pages and APIs of a new part protect themselves with one line (`module_bewaak_pagina('id')` or `module_bewaak_api('id')`).
- New files: `lib_modules.php`, `api_modules.php`, `it_settings.php` and `modules/README.txt`; changed: `index.php`, `locations.php`, `print.php`, `finance.php`, `outreach.php` and one guard line in `api_locations.php`, `api_print.php`, `api_finance.php`, `api_outreach.php`, `api_reservations.php`, `api_mail_builder.php`, `mail_builder.php`, `api_social_planner.php`, `social_planner.php`, `flyer_editor.php`, `api_flyer_editor.php`, `campaign_statistics.php`, `api_campaign_statistics.php`, `api_monthly_targets.php` and `lib_monthly_targets.php`. The settings go to `data/modules.json` (and a small log to `data/modules_log.json`).

### 🎯 Monthly targets set by the chair

The chair can now post a **monthly target**: the task of the month for the roles of their choice, for example *Target January for all PI liaisons: find 3 new locations where you may put flyers or hang a poster; find 1 existing location where you may give a presentation; …*

- **Where:** a new block at the top of the *Targets* tab (PI Locations), above the existing media targets. Everyone who is logged in can read the targets and the log; **only the chair can post, edit, send again, forward and delete** (IT can read only; if you want IT to manage them too, it is one line in `lib_monthly_targets.php`, function `maandtarget_mag_beheren()`). More than one target per month is possible.
- **The form:** month and year, an optional title (default *"<Month> <year> target"*), the roles (tick any combination, PI liaison is ticked by default and the number of people is shown), then **Extra optional message**, **Task description**, **Extra optional message** and **Attachments**, in that order. Links and e-mail addresses in the text become clickable.
- **Sending:** *Send straight away* (ticked for a new target) puts a message in the portal for everyone holding one of the chosen roles and sends **one e-mail** to all of them in a single SMTP session (BCC style: nobody sees the other recipients; 50 per message). *Send again* sends a reminder, and an edit can be sent again as *updated*. The result (sent, partly sent, failed, e-mail not set up) is kept with the target and shown to the chair; sending is limited to 12 times per hour per person. E-mail needs the same `SMTP_*` settings in `district.php` as all other portal mail; without them the portal message is still created and the target says that e-mail is off.
- **Compact tiles:** every target is a tile you fold open. The header shows the title, *For you* when it is meant for you, *Not sent* (chair only), the number of attachments and one line with the month and the roles; one click shows the text, the attachments and the buttons. The target of the current month starts open, coming and earlier months start compact. Your choice is kept while you work (a target you just saved, edited or sent stays open) and *Expand all* / *Collapse all* does everything at once.
- **Forwarding to individual people:** with *Forward to people* the chair sends an existing target on to one or more individuals, for example a new PI liaison who joined after the first send. The dialog lists all members with a search box (name or role). Members who hold one of the target's roles but have not received it yet are marked *New: not received yet* and ticked in advance; members who already got it are marked *Received*. They get a portal message and the e-mail with the attachments. The first send stays as it was; the forwarding is shown under the target and written to the log (*forwarded the target*, with the names). It counts towards the same limit of 12 sends per hour. Targets sent before this update have no list of recipients, so there the app marks as new everyone who joined after that send and holds one of the roles.
- **Attachments:** up to 6 documents (PDF, Word, Excel, PowerPoint, OpenDocument, text, CSV) and photos (JPG, PNG, WebP, GIF), 12 MB in total by default (change it with `define('MAANDTARGET_BIJLAGEN_MB', 20);` in `district.php`; the server limits `upload_max_filesize` and `post_max_size` also count). Files are checked on their real content, stored under random names in the protected `data/` folder, and downloadable only by logged-in members. Large photos are scaled down to 2000 px and turned the right way up; photos that are processed this way also lose their embedded location data (EXIF). They are sent as real attachments in the e-mail and can also be opened or downloaded in the portal.
- **In the agenda:** every target is one read-only item that lasts the whole month: a bar across all days of the month in the calendar (click a day to read the full text), *Whole month* with a *Read the assignment* fold-out in the list, and an all-day, multi-day event in the calendar feed (shown as free, so it does not block your agenda).
- **Log:** *📜 Log* lists every posting, change, send and removal with who and when, which fields changed and which attachments came or went. The log is readable for everyone; technical e-mail error codes are only visible to the chair.
- **Also in this update:** the legend under the agenda calendar now shows each type in its own colour, and the lines of the calendar feed are folded at 75 bytes including the leading space, as the standard asks.
- New files: `lib_monthly_targets.php`, `api_monthly_targets.php` and `monthly_targets_block.php`; changed: `locations.php`, `api_outreach.php`, `outreach.php` and `agenda.ics.php`. The data goes to `data/maandtargets.json`, `data/maandtargets_log.json` and `data/maandtargets_bijlagen/` (all created when used).

### 🎨 Flyer editor: fonts, text effects, layers, Pixabay photos and a guest link

More power for the flyer editor, still without Photoshop.

- **Fonts:** 21 free fonts are built in (SIL Open Font License / Apache 2.0, hosted locally in `vendor/fonts/` with their licences, no Google Fonts needed for these) and grouped in the font list: House style, System, More fonts and *My fonts*. **Your own fonts:** the new *Fonts* tab (or dragging a file onto the flyer) takes `.ttf`, `.otf`, `.woff`, `.woff2` and whole `.zip` files, the way DaFont delivers them. They are kept in your own browser, show up in the font list and are used in the PNG/PDF export. **DaFont cannot be searched from inside the editor** (DaFont has no API); the tab links to dafont.com and reminds you that many DaFont fonts are only free for personal use, so check the licence before a public flyer.
- **Text:** fill and outline just like shapes (also "no fill" for outline-only letters), and a drop shadow with colour, blur, distance and opacity. Shadows are for text only, never for logos.
- **Logos:** a transparent logo shows the notice that the background behind it must be a flat colour, with a live ✓/✗ check. Logos can only be scaled proportionally (corner handles or a width in mm/px), so they cannot be stretched, and they are always fully opaque: a logo has no *Opacity* slider, and older flyers with a see-through logo now open and export it fully opaque. Photos get a *Keep proportions* option and a button to restore the original proportions.
- **Layers:** a list of everything on the flyer. Move a layer forward or backward with ▲▼ or by dragging, and click a layer to select it even when it hides behind something else.
- **Photos via Pixabay:** the new *Photos* tab searches photos, illustrations and vectors that Pixabay licenses freely (also for commercial use, no attribution needed). It needs a free Pixabay API key, which **IT enters in that tab**; the key is stored on the server only and is never shown again. Results are cached for 24 hours, safe search is on, the browser never talks to Pixabay except to show thumbnails, and the author and Pixabay page stay with the image. The free API gives images up to 1280 px wide, and the editor shows the print quality. The tab warns about Pixabay's rules (no misleading use, no recognisable people shown in a way that suggests a condition such as addiction) and about Traditions 11 and 12. Without a key the tab explains how to add a downloaded photo by hand.
- **Guest link for people outside the committee:** *🔗 Guest link* in the editor creates a link per person or group, with a name and a validity of 7, 30 or 90 days (IT, chair, Media Coordinator and PI Social Media Coordinator can also choose 1 year or unlimited). **Every member can do this, so a PI liaison can put someone else to work on a flyer design**; a liaison sees and manages only their own links (at most 10 active at a time), while those four roles see and revoke all links (at most 100 active in total). Links that expired or were revoked more than 180 days ago are cleaned up automatically. The link is shown only once; the server keeps just a hash. Whoever has the link can use the editor, the logo range and the Pixabay search without an account, and nothing else in the portal. Their design stays in their own browser (they export it as PNG or PDF). The list shows who made each link, when it was last used and how often it was opened; links can be revoked or deleted at any time. Invalid, expired and revoked links get the same neutral page, and too many wrong attempts are blocked.
- **Your own photos stay easy to find:** the *Photos* tab now starts with a *Browse your computer* button for your own photos and images (the same picker as *Own photo* in the *Add* tab; dragging a file onto the flyer and Ctrl+V still work), with the Pixabay search below it.
- New files: `lib_flyer.php` and `vendor/fonts/` (with `LICENSES.txt`); `data/pixabay_sleutel.php`, `data/flyer_gasten.json` and `data/flyer_pixabay_cache/` are created when used. The Pixabay key can also be set in `district.php` with `PIXABAY_API_KEY`.

### 🎨 Flyer editor in Campaigns

New **🎨 Flyer editor** button in the button row on the Campaigns tab, open to every logged-in member (like the Photo Anonymizer button). A simple editor for making a flyer or a social media image quickly, without Photoshop or other heavy software.

- **Build it:** text (Open Sans, the font of the C.A. brand guidelines, plus a few safe fonts), rectangles, circles, lines and your own pictures (upload, drag in from your computer or paste a screenshot with Ctrl+V). Move, resize and rotate with the mouse; arrow keys, align to the page, forward/backward, duplicate, undo/redo (Ctrl+Z / Ctrl+Y) and snapping guides (hold Alt to switch them off). A dashed safe-margin line (5 mm) shows where to keep text; it is never exported. It opens with an example flyer; *New flyer…* gives a blank sheet.
- **C.A. logos by drag and drop:** the *Logos* tab shows the official logo range from the logo finder with filters for language, line colour and background. Click a logo or drag it onto the flyer; it is placed at full size (up to 3000 px wide) so it stays sharp in print.
- **6th Tradition sentence by drag and drop:** the *6th Tradition* tab shows the sentence exactly as the CA Drukwerk Checker verifies it. Drag it onto the flyer or add it at the bottom. **Only Dutch and English are available:** those are the only languages for which the Checker has a verified sentence. Other languages can be added in `district.php` with `FLYER_TRADITIEZINNEN` once the wording is verified; the editor never translates the sentence itself.
- **Export as PNG or PDF only:** A3, A4, A5, A6 and DL, portrait or landscape, at 300 dpi, plus 1080 × 1080 and 1080 × 1920 px for social media. The PNG carries its resolution; the PDF is one page at the exact paper size. After exporting, the editor points to the **CA Drukwerk Checker** (checks logo, sentence, anonymity and print-readiness) and the **Print-Ready-Maker** (adds bleed and converts for the printer). The editor itself exports without bleed or CMYK. Addresses can be changed with `DRUKWERK_CHECKER_URL` and `PRINT_READY_URL` in `district.php` (https only).
- The work is saved automatically in your own browser, not on the server, and comes back on your next visit.
- Built on [Konva](https://konvajs.org/) (MIT, hosted locally in `vendor/`, no external script). Canvix needs Node.js and a database and cannot run on this kind of hosting; this editor uses the same canvas library in a much lighter form.
- New files: `flyer_editor.php`, `api_flyer_editor.php`, `flyer_sentences.php` and `vendor/konva.min.js`; `lib_mail.php` can now also import logos at full size.

### 🗑 Delete campaigns, "Other online campaigns" and a button row on the Campaigns tab

- **Delete campaigns:** every campaign now has a 🗑 button. Allowed: IT, the chair, the coordinator who approves that type (Media Coordinator for physical, Social Media Coordinator for online) and the creator as long as the campaign has not been approved. The participants and attachments of the campaign are deleted with it; emails and social posts linked to it stay, but lose the link. Deleting an online campaign is recorded in the activity log, and the campaign stays recognisable there and in the campaign filter as "name (deleted)".
- **"Campaigns — Online" is now "Other online campaigns":** for online advertising (with budget and planning) and other online actions, because emails and social posts already have their own overview. A new online campaign starts with the channel "Online ad", with a list of suggestions (free text still works).
- **Button row on the Campaigns tab,** in the same place as the search bar in the customer directory: *📊 Campaign statistics* (moved here from the Online header) and the new *📷 Photo Anonymizer*, which opens the browser-based tool in a new tab (address can be changed with `FOTO_ANONYMIZER_URL` in `district.php`). New buttons for this tab go in this row, side by side.

### 📊 Campaign statistics and activity log (online campaigns)

New page **Campaigns → 📊 Campaign statistics** for the chair, IT and the PI Social Media Coordinator.

- **Activity log, like the activities per PI Location:** everything that happens with online campaigns is recorded with who did it, when, and for which campaign: building, saving, exporting, test-sending, pushing, scheduling and sending emails; creating, scheduling, pushing, withdrawing and deleting social posts; creating, editing, approving and rejecting online campaigns; connection changes. Saving the same item again within ten minutes is merged into one line. The log is stored in `data/campagnelog/<year>.jsonl` (append only; no API keys and no participant names in it).
- **Manual activities:** add things that happened outside the portal, such as a post someone placed themselves or a press release. The author or IT can delete one; the deletion stays visible in the log.
- **Statistics per campaign:** link an email or social post to an online campaign with the drop-down on the page, and see per campaign its status, whether it was executed, the emails and posts that belong to it and their numbers. *Update numbers* fetches them from the service: for emails (Laposta, Mailchimp or Brevo) sent, delivered, opened, clicked, unsubscribed, bounced and complaints; for posts (hosted BrightBean) the numbers per network. An email that the service reports as sent is marked *Sent*. Numbers are only fetched when you ask (at most 25 items at a time, 20 requests per 10 minutes).
- Filter the log on campaign, part, date and text, and show executed campaigns only.
- **Clean up the log (permanent IT only):** every log line has a *🗑 Erase* link that removes it for good (no trace), and *🗑 Clear the log* above the table empties the whole log after a confirmation. Clearing leaves one line behind that records who cleared it, when and how many entries were erased; that line can be erased too. Temporary IT access and the other roles do not get these buttons.
- Note: the Mailchimp and Brevo calls follow their public API documentation but have only been tested against a simulated service so far; compare the first numbers with the service itself.

### 🧹 Campaigns page tidied up

- The search / sort / clean up duplicates / new location row now only appears on the *Customers* tab; on the other tabs it did nothing.
- *Build email* and *Social planner* moved from the *Online* header to the headers of *Email campaigns* and *Social posts*, in the same style as the "+ New campaign" buttons. New buttons always go at the top right of the table they belong to.

### 🔒 Email builder and social planner: who may use them

Only the **chair**, **IT** and the **PI Social Media Coordinator** can use the email builder and the social planner. The PI Media Coordinator keeps the physical campaigns (approving and editing) but no longer sees the *Build email* and *Social planner* buttons or the *Email campaigns* and *Social posts* tables, and the pages and the API refuse access. Setting up the connections (Laposta, Mailchimp, Brevo, BrightBean, Postiz) stays with IT only.

Fixed in the English version: these two tools looked for the Dutch role key `voorzitter` instead of `chair`, so the chair had no access.

### 📣 Social planner — video and several networks at once

**Campaigns → Social posts → Social planner**: prepare one post for several networks at once, with photos and video, and plan it in the shared calendar.

- **One post, many networks:** pick the accounts (Facebook, Instagram, LinkedIn, X, Threads, Bluesky, Mastodon, TikTok, YouTube, Pinterest, Google Business Profile), write one text and optionally a separate text per network. A live check per network warns about text length, missing photo/video (Instagram, TikTok, YouTube, Pinterest) and a missing YouTube title before anything is sent.
- **Photos and video:** upload JPG, PNG, GIF, WebP, MP4, MOV or WebM with preview and reordering (up to 10 files per post). The real size limit is that of your hosting and is shown on screen. Files are recognised by their content, stored on your own server and only visible to logged-in coordinators.
- **Pick your tool** (IT sets it once under *Connection*, or `SOCIAL_PROVIDER` in `district.php`):
  | Option | What it does |
  |---|---|
  | **Manual** | No connection: the planner keeps the plan and the calendar entry; you post yourself (copy the text per network) and mark it as posted. |
  | **BrightBean** | The free hosted workspace includes API access (or run your own Studio server): uploads the media in parts, creates one draft per account and, when you schedule, sends it for the chosen time (or to BrightBean's Review list if the key may not publish directly). |
  | **Postiz** | Open source (cloud or self-hosted): uploads the media and creates a draft or scheduled post per channel through its public API. |
- **Partly failed? Try again:** per account you see what worked; "Try again" only repeats the accounts that failed, so nothing is posted twice. A pushed post can be withdrawn again.
- **Status and numbers (hosted BrightBean):** a pushed post shows per account whether it is still a draft, waiting for approval, scheduled, published (with a link) or failed (with the reason); once every channel is published the post turns to "posted". Numbers (views, likes, …) per post and per channel (last 30 days) can be fetched on demand; the API key needs "Read analytics" for that.
- **Calendar:** posts with a date appear in the shared calendar (read-only); withdrawn posts disappear.
- **Safe by design:** API keys are stored on the server only and are never shown again; only the permanent IT admin can set them. The tool's address must be `https` and may not point to an internal network; pushing the same post twice at once is blocked; the total size of the media is capped.
- **Status:** built against the public API documentation of hosted BrightBean (api-platform.brightbean.xyz) and Postiz and tested against mock servers only. Try your own account once with a draft before relying on scheduling, and leave "Publish and schedule without approval" off on the API key at first, so scheduled posts wait in BrightBean's Review list until you approve them. The tool itself does the publishing, so each network still has to be connected there (and approved by that network). **Cost and hosting (as of December 2026, according to the tools' own sites):** BrightBean has a free hosted workspace that includes API access (no server needed; leave the address empty) and Postiz Cloud is a paid subscription (from about $29 a month; its API allows 30 requests per hour). Both can also be self-hosted for free, but that needs your own server (not the PHP hosting of the portal) and a developer app per network.

### ✉ Email builder — build, export or send

A Laposta-style block editor inside **Campaigns → Email campaigns → Build email**, so a district can design newsletters without leaving the portal.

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

Copy the changed files over your installation via FTP (show hidden files so `.htaccess` goes along) and keep your own `district.php` and `data/`. New optional settings are documented in `district.php` (`MAIL_PROVIDER`, `MAILCHIMP_API_KEY`, `BREVO_API_KEY`, `MAIL_TIMEZONE`, `SOCIAL_PROVIDER`, `BRIGHTBEAN_URL`, `BRIGHTBEAN_API_KEY`, `POSTIZ_URL`, `POSTIZ_API_KEY`, `SOCIAL_TIMEZONE`, `SOCIAL_MEDIA_MAX_MB`, `SOCIAL_MEDIA_TOTAL_MB`).
