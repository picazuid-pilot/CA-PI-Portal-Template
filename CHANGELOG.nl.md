# Wat is er nieuw

De belangrijkste updates van het PI Werkportaal-sjabloon, nieuwste bovenaan. Alles zit in `htdocs-nl/` (Nederlands) en `htdocs/` (Engels). English version: [CHANGELOG.md](CHANGELOG.md).

## December 2026

### ✉ E-mailbouwer: bouwen, exporteren of versturen

Een blokkeneditor in de stijl van Laposta onder **Campagnes → Online → E-mail bouwen**, zodat een district nieuwsbrieven kan maken zonder het portaal te verlaten.

- **Blokken:** titel, tekst (vet, links, lijsten), afbeelding, tekst + afbeelding, kolommen, knop, lijn, witruimte, videolink, sociale iconen en een **standaardtekst-blok** (C.A.-slogan met ™ of ®, 6e Traditie, disclaimer; Nederlands en Engels).
- **Slepen** (of ↑ ↓), live voorbeeld voor **computer en mobiel**, testmail naar jezelf.
- **Huisstijl:** kleuren met hex-veld en snelle kleurvakjes, achtergrond-, tekst- en knopkleur per blok, standaard **Open Sans** of elk Google-lettertype, logo en voettekst.
- **C.A.-logokiezer:** kies uit de officiële logo-finder (216 logo's, 18 talen); het gekozen logo wordt naar je eigen server gekopieerd, zodat mails niet van een derde afhangen.
- **E-mailveilige uitvoer:** tabellen met inline CSS, geschikt voor telefoons, alle invoer wordt op de server opgeschoond.
- **Kies je mailtool** (IT stelt dit één keer in onder *E-mailkoppeling*, of met `MAIL_PROVIDER` in `district.php`):
  | Keuze | Wat het doet |
  |---|---|
  | **Laposta** | Zet de e-mail als concept door of plant hem in op datum en tijd (meerdere lijsten). |
  | **Mailchimp** | Maakt de campagne, uploadt de HTML en plant hem desgewenst in (hele kwartieren, één lijst per campagne). |
  | **Brevo** | Maakt de campagne met HTML, ontvangers en optionele planning. |
  | **Alleen HTML-export** | Geen koppeling: download de `.html` of kopieer hem, opgemaakt voor Laposta, Mailchimp, Brevo, MailerLite of "andere tool" (de juiste afmeldtag zit erin). |
- **Agenda:** de uitvoerdatum komt automatisch in de gezamenlijke agenda (alleen lezen).
- **Veilig ontworpen:** API-sleutels staan alleen op de server en zijn nooit meer zichtbaar; alleen de vaste IT-beheerder kan ze instellen.
- **Status:** Laposta, Mailchimp en Brevo zijn gebouwd op hun openbare API-documentatie en getest met nepservers. Probeer eerst één keer een concept met je eigen account voordat je op inplannen vertrouwt. Je hebt de gebruikelijke voorwaarden van de dienst nodig (bij Laposta: getekende verwerkersovereenkomst, goedgekeurd afzenderadres, API-sleutel).

### 📦 Promotiemiddelen en reserveringssysteem

- De voorraad heeft twee hoofdcategorieën, **Drukwerk** en **Promotiemiddelen**, elk met eigen subcategorieën.
- Leden reserveren promotiemiddelen (banners, tafelkleden, roll-ups…) onder **Planning → Reserveren**, met beschikbaarheidscontrole per dag zodat niets dubbel wordt geboekt.
- Reserveringen staan alleen-lezen in de gezamenlijke agenda en de kaart Planning & Agenda op het dashboard heeft een directe knop **Reserveren**.

### 💶 Declaraties

- **Markeer uitbetaald** voor de penningmeester en IT bij elke goedgekeurde declaratie, voor declaraties die buiten het portaal zijn betaald (bijvoorbeeld via Tikkie).

### 🔒 Beveiliging

- Een `.htaccess` in de hoofdmap blokkeert verborgen bestanden (`.git`, `.env`), back-ups, dumps en testpagina's; `data/` is niet via het web bereikbaar.
- Kaart- en CSV-bibliotheken zijn **zelf gehost** (`vendor/`), zodat er geen script van een derde onder je pagina's kan worden geschoven.
- Muterende API-aanroepen worden centraal bewaakt: GET kan niets wijzigen, het demo-account kan niets aanpassen en gevoelige acties hebben een snelheidslimiet.

## Eerder

- **Ideeontwikkeling** — fysieke en online ideeën, campagnes en targets, met bijlagen.
- **Tijdelijke IT-rechten** — een commissielid kan IT-rechten aanvragen als IT niet beschikbaar is; IT keurt goed via een e-maillink met een duur van 15 minuten tot 4 uur, en de rechten verlopen vanzelf.
- **Ledenuploads** — leden kunnen binnen een quotum uploaden naar de Drive-database.
- **Drive-database** — gecategoriseerde, downloadbare bestanden met hover-voorbeeld, met een door de secretaris beheerd gedeelte Notulen & Agenda's.
- **Alleen-lezen demo-account** — standaard uit (`DEMO_ACCOUNT_ENABLED`).

## Bijwerken

Kopieer de gewijzigde bestanden via FTP over je installatie (toon verborgen bestanden zodat `.htaccess` meegaat) en houd je eigen `district.php` en `data/`. Nieuwe optionele instellingen staan toegelicht in `district.php` (`MAIL_PROVIDER`, `MAILCHIMP_API_KEY`, `BREVO_API_KEY`, `MAIL_TIMEZONE`).
