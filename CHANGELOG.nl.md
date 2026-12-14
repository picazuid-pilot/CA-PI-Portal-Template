# Wat is er nieuw

De belangrijkste updates van het PI Werkportaal-sjabloon, nieuwste bovenaan. Alles zit in `htdocs-nl/` (Nederlands) en `htdocs/` (Engels). English version: [CHANGELOG.md](CHANGELOG.md).

## December 2026

### 📦 Pakbonnen en een picklijst voor drukwerkaanvragen

Voor wie de drukwerkaanvragen pickt en inpakt (Drukwerk → *Aanvragen*).

- **Pakbon:** klik op een aanvraag (of ga er met Tab naartoe en druk op Enter) voor een printbare pakbon: aanvraagnummer, datum, status, aanvrager (bij een externe aanvraag ook instantie, e-mail en telefoon), het afleveradres groot, elk item met aantal en gewicht (bijvoorbeeld 100 folders à 500 g per 100 = 500 g), het totaalgewicht, een afvinkvakje per regel, de toelichting van de aanvrager en de opmerking van de coördinator, en lijnen voor "ingepakt door" en "ontvangen door". *Afdrukken* drukt alleen de pakbon af, op A4. De knoppen in de rij (*Beoordelen*, *Corrigeren*, *Verwijderen*) werken zoals altijd.
- **Picklijst:** de nieuwe knop *🖨 Picklijst* neemt meerdere aanvragen tegelijk. Vink de aanvragen aan (goedgekeurde van de afgelopen 30 dagen staan al aangevinkt; knoppen *Alle goedgekeurde*, *Alle open* en *Niets*). Pagina 1 telt alle items op met totaal aantal, gewicht en voor wie, in de volgorde van de voorraadlijst zodat je de planken één keer afloopt, plus een lijst van de aanvragen met hun afleveradres. Daarna volgt per aanvraag een pakbon op een eigen pagina (uit te zetten). Eén printopdracht voor alles.
- Gewichten komen uit de voorraadlijst (*Gewicht* en *per hoeveel stuks*); items zonder bekend gewicht staan er met — en het totaal meldt hoeveel er ontbreken.
- Gewijzigd: alleen `drukwerk.php`.

### 📥 Bulk-import: Excel, OpenDocument en gewoon ja/nee

Het tabblad *Bulk-import* bij PI Locaties neemt nu meer dan CSV aan.

- **Rechtstreeks een spreadsheet uploaden:** `.xlsx` / `.xlsm` (Excel), `.xls` (Excel 97–2003), `.ods` / `.ots` (LibreOffice en andere OpenDocument-programma's) en nog steeds `.csv`. Alleen het eerste zichtbare blad wordt gelezen; de eerste rij is de kopregel uit het sjabloon. Het bestand wordt in de browser gelezen door een eigen kleine lezer (`spreadsheet_reader.js`, geen externe bibliotheek; formules en macro's worden nooit uitgevoerd; een bestand met wachtwoord wordt met een duidelijke melding geweigerd), tot 5.000 rijen per keer en 15 MB voor een spreadsheet.
- **ja/nee in plaats van true/false:** vul `ja`/`nee` (Nederlands portaal) of `yes`/`no` (Engels portaal) in; beide portalen lezen beide, plus `true`/`false`, `waar`/`onwaar`, `1`/`0` en `x`. Voorheen telden alleen `true`, `yes`, `1` en `on` als ja en werd al het andere (ook `ja`) stilletjes als nee gelezen. Een waarde die niet te herkennen is, wordt nu als nee gelezen én na het importeren gemeld.
- **Nieuwe sjablonen:** een Excel-sjabloon (`.xlsx`) en een OpenDocument-sjabloon (`.ods`) met keuzelijstjes bij de ja/nee- en keuzekolommen en kolommen die als tekst zijn opgemaakt (een telefoonnummer houdt zo zijn nul), naast het CSV-sjabloon. Het CSV-sjabloon gebruikt nu ja/nee (het Engelse yes/no, met Engelse voorbeeldtekst) en alle drie hebben de kolom `infoPakketGeleverd`.
- **Toleranter:** kolomnamen in de kopregel mogen andere hoofdletters, spaties of streepjes hebben (`Flyers Toegestaan` werkt), decimaalkomma's bij `lat`/`lng` (`51,9225`) werken, datums als `D-M-JJJJ` (of `M-D-JJJJ` als de datumnotatie van het portaal maand-eerst is) worden omgezet, voor de keuzelijsten worden ook Engelse namen (`phone`, `landscape`, `visit`, …) geaccepteerd, en onbekende of genegeerde kolommen worden vóór het importeren getoond.
- **Veiliger:** de importknop kan niet meer twee keer worden ingedrukt, bij een serverfout verschijnt een melding en kun je het opnieuw proberen, en waarschuwingen en fouten worden als gewone tekst getoond met het rijnummer zoals je dat in je spreadsheet ziet. De server stopt bij 5.000 rijen per verzoek.
- Nieuwe bestanden: `spreadsheet_reader.js`, `templates/locaties_bulk_sjabloon.xlsx` en `templates/locaties_bulk_sjabloon.ods`; gewijzigd: `locaties.php`, `api_locaties.php` en `templates/locaties_bulk_sjabloon.csv`. Het onderdeel kan nog steeds uit bij *IT-Instellingen*.

### 🧩 Modules en IT-Instellingen: groei in je eigen tempo

Een deel van het portaal is nu **standaard** en een deel is **optioneel**. Vaste IT zet de optionele onderdelen met vinkjes aan of uit, zodat een district kan beginnen met bijvoorbeeld alleen het klantenbestand, de voorraad en simpel financieel beheer, en later meer erbij zet.

- **Waar:** op het dashboard heet de kaart *Leden* voor vaste IT voortaan *Leden en IT-Instellingen* (iedereen anders ziet nog steeds *Leden*), met een nieuwe knop *IT-Instellingen*. Alleen **vaste IT** kan dat openen en wijzigen: niet iemand met tijdelijke IT-rechten en niet het demo-account. Er verandert niets voor een district zolang IT niets uitzet.
- **Standaard (altijd aan):** Klantenbestand en Nieuwe locatie; Voorraad, Aanvragen en Pakketten; Gezamenlijke agenda en Voorlichting; Overzicht, Declaraties, Boekhouding, Balans en Bijlagen; Drive-database; Profielen, Comité service rollen en Ledenbeheer.
- **Optioneel (tien, na de update allemaal aan, dus er verdwijnt niets):** *Bulk-import*, *Campagnes* (met e-mail bouwen, social plannen, flyer-editor, statistieken en gastlinks), *Targets* (maand- en mediatargets) en *Ideeontwikkeling* bij PI Locaties; *Bestellingen* en *Leveranciers & prijzen* bij Drukwerk; *To-Do* en *Reserveren* bij Planning & Agenda; *Doorverkopen* en *Gezamenlijke inkoop* bij Financiën.
- **Uit is uit:** de knoppen en tabbladen verdwijnen (ook van het dashboard), een link naar het tabblad van een uitgezet onderdeel valt terug op het eerste tabblad, een losse pagina toont een nette melding "dit onderdeel staat uit", en de API's weigeren de acties van dat onderdeel (HTTP 403, ook voor wie het adres kent). Agenda-items van een uitgezet onderdeel (targets, reserveringen, e-mail en social posts) verdwijnen uit de gezamenlijke agenda en de agenda-link, en de gastlinks van de flyer-editor werken niet meer als Campagnes uit staat.
- **Je gegevens blijven bewaard:** er wordt niets verwijderd. Zet je het onderdeel weer aan, dan staat alles er weer. Boekingen die aan een uitgezette doorverkoop of gezamenlijke inkoop hangen, houden hun koppeling, ook als je ze bewerkt.
- **Volgorde op het dashboard:** eerst de standaardknoppen, daarna de optionele. De kaart *Financiën* krijgt *Boekhouding*, *Balans* en *Bijlagen* als vaste knoppen (*Overzicht* en *Balans* openen hetzelfde scherm).
- **Logboek:** IT-Instellingen toont de laatste wijzigingen: wie, wanneer en welk onderdeel aan of uit ging.
- **Later extra's als losse bestanden:** een nieuw onderdeel komt als pagina's en API's plus een klein bestand `modules/<id>.json` (naam, uitleg, dashboardknoppen, kaart). Het staat daarna in IT-Instellingen met een vinkje, **standaard uit**; een fout modulebestand wordt overgeslagen en daar gemeld. Zie `modules/README.txt`; de pagina's en API's van een nieuw onderdeel beveiligen zichzelf met één regel (`module_bewaak_pagina('id')` of `module_bewaak_api('id')`).
- Nieuwe bestanden: `lib_modules.php`, `api_modules.php`, `it_instellingen.php` en `modules/README.txt`; gewijzigd: `index.php`, `locaties.php`, `drukwerk.php`, `financien.php`, `voorlichting.php` en één bewakerregel in `api_locaties.php`, `api_drukwerk.php`, `api_financien.php`, `api_voorlichting.php`, `api_reserveringen.php`, `api_mailbouwer.php`, `mailbouwer.php`, `api_social.php`, `social.php`, `flyereditor.php`, `api_flyereditor.php`, `campagnestatistieken.php`, `api_campagnestatistieken.php`, `api_maandtargets.php` en `lib_maandtargets.php`. De instellingen komen in `data/modules.json` (en een klein logboek in `data/modules_log.json`).

### 🎯 Maandelijkse targets door de voorzitter

De voorzitter kan nu een **maandelijkse target** plaatsen: de opdracht van de maand voor de rollen die hij of zij kiest, bijvoorbeeld *Target januari voor alle PI liaisons: zoek 3 nieuwe locaties waar je flyers mag neerzetten of een poster mag hangen; zoek 1 bestaande locatie waar je voorlichting mag doen; …*

- **Waar:** een nieuw blok bovenaan het tabblad *Targets* (PI Locaties), boven de bestaande mediatargets. Iedereen die is ingelogd kan de targets en het logboek lezen; **alleen de voorzitter kan plaatsen, wijzigen, opnieuw versturen, nasturen en verwijderen** (IT kan alleen lezen; wil je dat IT ze ook beheert, dan is dat één regel in `lib_maandtargets.php`, functie `maandtarget_mag_beheren()`). Meer dan één target per maand kan.
- **Het formulier:** maand en jaar, een optionele titel (standaard *"Target <maand> <jaar>"*), de rollen (vink elke combinatie aan, PI liaison staat standaard aan en het aantal personen wordt getoond), daarna **Extra optioneel bericht**, **Opdracht omschrijving**, **Extra optioneel bericht** en **Bijlagen**, in die volgorde. Links en e-mailadressen in de tekst worden aanklikbaar.
- **Versturen:** *Meteen versturen* (bij een nieuwe target aangevinkt) zet een bericht in het portaal voor iedereen met een van de gekozen rollen en stuurt **één e-mail** naar al deze mensen in één SMTP-sessie (BCC-stijl: niemand ziet de andere ontvangers; 50 per bericht). *Opnieuw versturen* stuurt een herinnering en een wijziging kan opnieuw worden verstuurd als *bijgewerkt*. Het resultaat (verstuurd, gedeeltelijk, mislukt, e-mail niet ingesteld) wordt bij de target bewaard en aan de voorzitter getoond; versturen is beperkt tot 12 keer per uur per persoon. E-mail heeft dezelfde `SMTP_*`-instellingen in `district.php` nodig als alle andere portaalmail; zonder die instellingen wordt het portaalbericht toch gemaakt en meldt de target dat e-mail uit staat.
- **Compacte tegels:** elke target is een tegel die je openklapt. De kop toont de titel, *Voor jou* als hij voor jou is, *Niet verstuurd* (alleen voor de voorzitter), het aantal bijlagen en één regel met de maand en de rollen; één klik toont de tekst, de bijlagen en de knoppen. De target van de huidige maand staat standaard open, komende en eerdere maanden staan compact. Je keuze blijft bewaard terwijl je werkt (een target die je net hebt opgeslagen, gewijzigd of verstuurd blijft open) en *Alles uitklappen* / *Alles inklappen* doet alles in één keer.
- **Nasturen aan personen:** met *Nasturen aan personen* stuurt de voorzitter een bestaande target na aan één of meer personen, bijvoorbeeld een nieuwe PI liaison die na de eerste verzending kwam. Het venster toont alle leden met een zoekveld (naam of rol). Leden met een van de rollen van de target die hem nog niet kregen staan als *Nieuw: nog niet ontvangen* en zijn alvast aangevinkt; leden die hem al kregen staan als *Ontvangen*. Ze krijgen een bericht in het portaal en de e-mail met de bijlagen. De eerste verzending blijft zoals hij was; het nasturen staat onder de target en in het logboek (*stuurde de target na*, met de namen). Het telt mee voor dezelfde grens van 12 verzendingen per uur. Targets die vóór deze update zijn verstuurd hebben geen lijst met ontvangers; daar markeert de app iedereen die na die verzending kwam en een van de rollen heeft als nieuw.
- **Bijlagen:** tot 6 documenten (PDF, Word, Excel, PowerPoint, OpenDocument, tekst, CSV) en foto's (JPG, PNG, WebP, GIF), standaard 12 MB samen (aanpassen met `define('MAANDTARGET_BIJLAGEN_MB', 20);` in `district.php`; de serverlimieten `upload_max_filesize` en `post_max_size` gelden ook). Bestanden worden op hun echte inhoud gecontroleerd, onder willekeurige namen in de beschermde map `data/` bewaard en alleen door ingelogde leden gedownload. Grote foto's worden verkleind tot 2000 px en goed gedraaid; foto's die zo worden bewerkt verliezen ook hun ingebedde locatiegegevens (EXIF). Ze gaan als echte bijlagen mee in de e-mail en zijn ook in het portaal te openen of te downloaden.
- **In de agenda:** elke target is één alleen-lezen punt dat de hele maand duurt: een balk door alle dagen van de maand in de kalender (klik op een dag om de volledige tekst te lezen), *Hele maand* met een uitklapbare *Opdracht lezen* in de lijst, en een hele-dag-punt over meerdere dagen in de agenda-feed (als "beschikbaar", dus het blokkeert je agenda niet).
- **Logboek:** *📜 Logboek* toont elke plaatsing, wijziging, verzending en verwijdering met wie en wanneer, welke velden zijn gewijzigd en welke bijlagen erbij kwamen of weggingen. Het logboek is voor iedereen leesbaar; technische foutcodes van de mailserver ziet alleen de voorzitter.
- **Ook in deze update:** de legenda onder de agendakalender toont elk type nu in zijn eigen kleur, en de regels van de agenda-feed worden gevouwen op 75 bytes inclusief de spatie aan het begin, zoals de standaard vraagt.
- Nieuwe bestanden: `lib_maandtargets.php`, `api_maandtargets.php` en `maandtargets_blok.php`; gewijzigd: `locaties.php`, `api_voorlichting.php`, `voorlichting.php` en `agenda.ics.php`. De gegevens komen in `data/maandtargets.json`, `data/maandtargets_log.json` en `data/maandtargets_bijlagen/` (alles wordt aangemaakt bij gebruik).

### 🎨 Flyer-editor: lettertypen, teksteffecten, lagen, Pixabay-foto's en een gastlink

Meer mogelijkheden in de flyer-editor, nog steeds zonder Photoshop.

- **Lettertypen:** 21 gratis lettertypen zitten er standaard in (SIL Open Font License / Apache 2.0, lokaal gehost in `vendor/fonts/` met hun licenties, hiervoor is geen Google Fonts nodig) en staan gegroepeerd in de lijst: Huisstijl, Systeem, Meer lettertypen en *Mijn lettertypen*. **Eigen lettertypen:** het nieuwe tabblad *Lettertypen* (of een bestand op de flyer slepen) neemt `.ttf`, `.otf`, `.woff`, `.woff2` en hele `.zip`-bestanden aan, zoals DaFont ze levert. Ze blijven in je eigen browser bewaard, staan in de lettertypelijst en worden gebruikt bij het exporteren naar PNG/PDF. **DaFont zelf is niet te doorzoeken vanuit de editor** (DaFont heeft geen API); het tabblad verwijst naar dafont.com en waarschuwt dat veel DaFont-lettertypen alleen gratis zijn voor persoonlijk gebruik, dus check de licentie voor een openbare flyer.
- **Tekst:** vulling en rand net als bij vlakken (ook "geen vulling" voor letters met alleen een rand) en een slagschaduw met kleur, vervaging, afstand en dekking. Schaduw alleen bij tekst, nooit bij logo's.
- **Logo's:** een transparant logo toont de melding dat de achtergrond erachter een egale kleur moet zijn, met een live ✓/✗-controle. Logo's kunnen alleen in verhouding worden geschaald (hoekgrepen of een breedte in mm/px), dus niet worden uitgerekt, en zijn altijd volledig dekkend: een logo heeft geen schuif *Dekking*, en oudere flyers met een doorzichtig logo openen en exporteren het nu volledig dekkend. Foto's krijgen de optie *Verhouding vasthouden* en een knop om de oorspronkelijke verhouding te herstellen.
- **Lagen:** een lijst van alles op de flyer. Verplaats een laag naar voren of achteren met ▲▼ of door te slepen, en klik op een laag om hem te selecteren, ook als hij achter iets anders zit.
- **Foto's via Pixabay:** het nieuwe tabblad *Foto's* zoekt foto's, illustraties en vectoren die Pixabay vrij mag worden gebruikt (ook commercieel, zonder bronvermelding). Daarvoor is een gratis Pixabay API-sleutel nodig, die **IT in dat tabblad invoert**; de sleutel staat alleen op de server en wordt daarna niet meer getoond. Resultaten worden 24 uur gecachet, veilig zoeken staat aan, de browser praat alleen met Pixabay om miniaturen te tonen, en de auteur en Pixabay-pagina blijven bij de afbeelding bewaard. De gratis API geeft afbeeldingen tot 1280 px breed; de editor toont de afdrukkwaliteit. Het tabblad waarschuwt voor de regels van Pixabay (niet misleidend gebruiken, geen herkenbare mensen tonen op een manier die een aandoening zoals verslaving suggereert) en voor Traditie 11 en 12. Zonder sleutel legt het tabblad uit hoe je zelf een gedownloade foto toevoegt.
- **Gastlink voor mensen buiten het comité:** *🔗 Gastlink* in de editor maakt een link per persoon of groep, met een naam en een geldigheid van 7, 30 of 90 dagen (IT, voorzitter, Media Coördinator en PI Coördinator Social Media kunnen ook 1 jaar of onbeperkt kiezen). **Elk lid kan dit, dus ook een PI liaison kan iemand anders aan het werk zetten voor een flyer-ontwerp**; een liaison ziet en beheert alleen de eigen links (maximaal 10 tegelijk actief), terwijl die vier rollen alle links zien en kunnen intrekken (maximaal 100 actief in totaal). Links die meer dan 180 dagen geleden verlopen of ingetrokken zijn, worden automatisch opgeruimd. De link wordt maar één keer getoond; de server bewaart alleen een hash. Wie de link heeft, kan de editor, het logo-assortiment en het zoeken in Pixabay gebruiken zonder account, en niets anders in het portaal. Het ontwerp blijft in de eigen browser (zij exporteren het als PNG of PDF). De lijst toont wie de link maakte, wanneer hij het laatst is gebruikt en hoe vaak hij is geopend; links zijn altijd in te trekken of te verwijderen. Ongeldige, verlopen en ingetrokken links krijgen dezelfde neutrale pagina en te veel foute pogingen worden geblokkeerd.
- **Eigen foto's blijven makkelijk te vinden:** het tabblad *Foto's* begint nu met een knop *Kies van je computer* voor je eigen foto's en afbeeldingen (dezelfde bestandskiezer als *Eigen foto* in het tabblad *Toevoegen*; een bestand op de flyer slepen en Ctrl+V werken nog steeds), met daaronder het zoeken bij Pixabay.
- Nieuwe bestanden: `lib_flyer.php` en `vendor/fonts/` (met `LICENSES.txt`); `data/pixabay_sleutel.php`, `data/flyer_gasten.json` en `data/flyer_pixabay_cache/` ontstaan bij gebruik. De Pixabay-sleutel kan ook in `district.php` met `PIXABAY_API_KEY`.

### 🎨 Flyer-editor bij Campagnes

Nieuwe knop **🎨 Flyer-editor** in de knoppenrij bij het tabblad Campagnes, voor elk ingelogd lid (net als de knop Foto Anonymizer). Een eenvoudige editor om snel een flyer of social-afbeelding te maken, zonder Photoshop of ander zwaar programma.

- **Ontwerpen:** tekst (Open Sans, het lettertype uit de huisstijl van C.A., plus een paar veilige lettertypen), vierkanten, cirkels, lijnen en je eigen afbeeldingen (uploaden, vanaf je computer slepen of een schermafbeelding plakken met Ctrl+V). Verplaatsen, vergroten en draaien met de muis; pijltjestoetsen, uitlijnen op de pagina, naar voren/achteren, dupliceren, ongedaan maken/opnieuw (Ctrl+Z / Ctrl+Y) en magnetische hulplijnen (houd Alt ingedrukt om ze uit te zetten). Een gestippelde veilige rand (5 mm) laat zien waar je tekst moet houden; die komt nooit in de export. De editor opent met een voorbeeldflyer; *Nieuwe flyer…* geeft een leeg vel.
- **C.A.-logo's slepen:** het tabblad *Logo's* toont het officiële logo-assortiment uit de logo-finder met filters op taal, lijnkleur en achtergrond. Klik op een logo of sleep het op de flyer; het komt op volle grootte binnen (tot 3000 px breed), zodat het scherp blijft in druk.
- **Zin van de 6e Traditie slepen:** het tabblad *6e Traditie* toont de zin letterlijk zoals de CA Drukwerk Checker hem controleert. Sleep hem op de flyer of voeg hem onderaan toe. **Alleen Nederlands en Engels zijn beschikbaar:** alleen voor die twee talen heeft de Checker een gecontroleerde zin. Andere talen voeg je toe in `district.php` met `FLYER_TRADITIEZINNEN` zodra de tekst gecontroleerd is; de editor vertaalt de zin nooit zelf.
- **Exporteren alleen als PNG of PDF:** A3, A4, A5, A6 en DL, staand of liggend, op 300 dpi, plus 1080 × 1080 en 1080 × 1920 px voor social media. De PNG bevat zijn resolutie; de pdf is één pagina op de exacte papiermaat. Na het exporteren verwijst de editor naar de **CA Drukwerk Checker** (controleert logo, zin, anonimiteit en drukklaarheid) en de **Print-Ready-Maker** (voegt afloop toe en zet om voor de drukker). De editor zelf exporteert zonder afloop en zonder CMYK. De adressen zijn aan te passen met `DRUKWERK_CHECKER_URL` en `PRINT_READY_URL` in `district.php` (alleen https).
- Je werk wordt automatisch bewaard in je eigen browser, niet op de server, en staat er de volgende keer weer.
- Gebouwd op [Konva](https://konvajs.org/) (MIT, lokaal in `vendor/`, geen extern script). Canvix heeft Node.js en een database nodig en draait niet op dit soort hosting; deze editor gebruikt dezelfde canvas-bibliotheek, maar dan veel lichter.
- Nieuwe bestanden: `flyereditor.php`, `api_flyereditor.php`, `flyer_zinnen.php` en `vendor/konva.min.js`; `lib_mail.php` kan nu ook logo's op volle grootte ophalen.

### 🗑 Campagnes verwijderen, "Andere online campagnes" en een knoppenrij bij Campagnes

- **Campagnes verwijderen:** bij elke campagne staat nu een 🗑-knop. Mag: IT, de voorzitter, de coördinator die dat type goedkeurt (Media Coördinator bij fysiek, Coördinator Social Media bij online) en de maker zolang de campagne nog niet is goedgekeurd. De deelnemers en bijlagen van de campagne verdwijnen mee; e-mails en social posts die eraan gekoppeld waren blijven bestaan, maar zijn dan niet meer gekoppeld. Het verwijderen van een online campagne komt in het logboek, en de campagne blijft daar en in het campagnefilter herkenbaar als "naam (verwijderd)".
- **"Campagnes — Online" heet nu "Andere online campagnes":** voor online reclame (met budget en planning) en andere online acties, omdat e-mails en social posts al hun eigen overzicht hebben. Een nieuwe online campagne begint met het kanaal "Online advertentie", met een lijst suggesties (zelf typen kan ook).
- **Knoppenrij bij Campagnes,** op dezelfde plek als de zoekbalk bij het Klantenbestand: *📊 Campagne statistieken* (verhuisd uit de kop van Online) en de nieuwe *📷 Foto Anonymizer*, die de tool die in je browser draait in een nieuw tabblad opent (het adres is aan te passen met `FOTO_ANONYMIZER_URL` in `district.php`). Nieuwe knoppen voor dit tabblad komen in deze rij, naast elkaar.

### 📊 Campagne statistieken en logboek (online campagnes)

Nieuwe pagina **Campagnes → 📊 Campagne statistieken** voor de voorzitter, IT en de PI Coördinator Social Media.

- **Logboek, zoals de activiteiten per PI Locatie:** alles wat er met online campagnes gebeurt wordt vastgelegd met wie het deed, wanneer en bij welke campagne: e-mails bouwen, opslaan, exporteren, testen, doorzetten, inplannen en verzenden; social posts aanmaken, inplannen, doorzetten, intrekken en verwijderen; online campagnes aanmaken, aanpassen, goedkeuren en afwijzen; wijzigingen aan de koppelingen. Hetzelfde onderdeel binnen tien minuten opnieuw opslaan wordt samengevoegd tot één regel. Het logboek staat in `data/campagnelog/<jaar>.jsonl` (alleen toevoegen; geen API-sleutels en geen namen van deelnemers).
- **Handmatige activiteiten:** voeg dingen toe die buiten het portaal gebeurd zijn, zoals een bericht dat iemand zelf geplaatst heeft of een persbericht. De maker of IT kan een activiteit verwijderen; de verwijdering blijft zichtbaar in het logboek.
- **Statistieken per campagne:** koppel een e-mail of social post met de keuzelijst op de pagina aan een online campagne en zie per campagne de status, of hij uitgevoerd is, de bijbehorende e-mails en posts en hun cijfers. *Cijfers bijwerken* haalt ze op bij de dienst: bij e-mails (Laposta, Mailchimp of Brevo) verzonden, afgeleverd, geopend, geklikt, afgemeld, bounces en klachten; bij posts (gehost BrightBean) de cijfers per netwerk. Een e-mail die de dienst als verzonden meldt krijgt de status *Verzonden*. Cijfers worden alleen opgehaald als je erom vraagt (maximaal 25 onderdelen per keer, 20 verzoeken per 10 minuten).
- Filter het logboek op campagne, onderdeel, datum en tekst, en toon alleen uitgevoerde campagnes.
- **Logboek opschonen (alleen vaste IT):** elke logregel heeft een link *🗑 Wissen* die de regel definitief verwijdert (zonder spoor), en *🗑 Logboek leegmaken* boven de tabel maakt het hele logboek leeg na een bevestiging. Bij leegmaken blijft één regel achter die vastlegt wie het deed, wanneer en hoeveel regels er gewist zijn; ook die regel is te wissen. Tijdelijke IT-rechten en de andere rollen krijgen deze knoppen niet.
- Let op: de aanroepen voor Mailchimp en Brevo volgen hun openbare API-documentatie, maar zijn tot nu toe alleen getest tegen een nagebootste dienst; vergelijk de eerste cijfers met de dienst zelf.

### 🧹 Campagnepagina opgeruimd

- De rij met zoeken / sorteren / duplicaten opruimen / nieuwe locatie staat nu alleen op het tabblad *Klantenbestand*; op de andere tabbladen deed ze niets.
- *E-mail bouwen* en *Social plannen* staan niet meer in de kop van *Online* maar in de koppen van *E-mailcampagnes* en *Social posts*, in dezelfde stijl als de "+ Nieuwe campagne"-knoppen. Nieuwe knoppen komen altijd rechtsboven bij de tabel waar ze bij horen.

### 🔒 E-mailbouwer en social planner: wie mag ze gebruiken

Alleen de **voorzitter**, **IT** en de **PI Coördinator Social Media** kunnen de e-mailbouwer en de social planner gebruiken. De PI Media Coördinator houdt de fysieke campagnes (goedkeuren en bewerken), maar ziet de knoppen *E-mail bouwen* en *Social plannen* en de tabellen *E-mailcampagnes* en *Social posts* niet meer, en de pagina's en de API weigeren toegang. De koppelingen instellen (Laposta, Mailchimp, Brevo, BrightBean, Postiz) blijft alleen voor IT.

Opgelost in de Engelse versie: deze twee tools zochten naar de Nederlandse rolsleutel `voorzitter` in plaats van `chair`, waardoor de voorzitter geen toegang had.

### 📣 Social planner: video en meerdere netwerken tegelijk

**Campagnes → Social posts → Social plannen**: bereid één post voor meerdere netwerken tegelijk voor, met foto's en video, en plan hem in de Gezamenlijke agenda.

- **Eén post, meerdere netwerken:** kies de accounts (Facebook, Instagram, LinkedIn, X, Threads, Bluesky, Mastodon, TikTok, YouTube, Pinterest, Google Bedrijfsprofiel), schrijf één tekst en eventueel een eigen tekst per netwerk. Een controle per netwerk waarschuwt vooraf voor te lange tekst, ontbrekende foto of video (Instagram, TikTok, YouTube, Pinterest) en een ontbrekende YouTube-titel.
- **Foto's en video:** upload JPG, PNG, GIF, WebP, MP4, MOV of WebM met voorbeeld en volgorde (maximaal 10 bestanden per post). De echte maximumgrootte is die van je hosting en staat op het scherm. Bestanden worden herkend aan hun inhoud, staan op je eigen server en zijn alleen zichtbaar voor ingelogde coördinatoren.
- **Kies je tool** (IT stelt het eenmalig in onder *Koppeling*, of via `SOCIAL_PROVIDER` in `district.php`):
  | Optie | Wat het doet |
  |---|---|
  | **Handmatig** | Geen koppeling: de planner onthoudt het plan en het agendapunt; jij plaatst zelf (kopieer de tekst per netwerk) en markeert de post als geplaatst. |
  | **BrightBean** | De gratis gehoste werkruimte bevat API-toegang (of draai je eigen Studio-server): uploadt de media in delen, maakt per account een concept en stuurt dat bij inplannen door voor het gekozen tijdstip (of naar de Review-lijst van BrightBean als de sleutel niet direct mag plaatsen). |
  | **Postiz** | Open source (cloud of zelf gehost): uploadt de media en maakt per kanaal een concept of ingeplande post via de publieke API. |
- **Deels mislukt? Opnieuw proberen:** per account zie je wat gelukt is; "Opnieuw proberen" herhaalt alleen de mislukte accounts, zodat niets dubbel wordt geplaatst. Een doorgezette post kun je ook weer intrekken.
- **Status en cijfers (gehost BrightBean):** een doorgezette post toont per account of hij nog concept is, op goedkeuring wacht, is ingepland, gepubliceerd (met link) of mislukt (met de reden); zodra elk kanaal gepubliceerd is, springt de post op "geplaatst". Cijfers (weergaven, likes, …) per post en per kanaal (laatste 30 dagen) haal je op verzoek op; de API-sleutel heeft daarvoor “Read analytics” nodig.
- **Agenda:** posts met een datum staan als alleen-lezen punt in de Gezamenlijke agenda; ingetrokken posts verdwijnen.
- **Veilig opgezet:** API-sleutels staan alleen op de server en zijn daarna nooit meer zichtbaar; alleen de vaste IT-beheerder kan ze instellen. Het adres van de tool moet `https` zijn en mag niet naar een intern netwerk verwijzen; dezelfde post tegelijk twee keer doorzetten wordt geblokkeerd; de totale grootte van de media is begrensd.
- **Status:** gebouwd naar de publieke API-documentatie van het gehoste BrightBean (api-platform.brightbean.xyz) en Postiz en alleen getest tegen nagebootste servers. Probeer je eigen account eerst met een concept voordat je op het inplannen vertrouwt, en laat “Publish and schedule without approval” bij de API-sleutel eerst uit, zodat ingeplande posts in de Review-lijst van BrightBean wachten tot jij ze goedkeurt. De tool zelf doet het plaatsen, dus elk netwerk moet daar nog gekoppeld (en door dat netwerk goedgekeurd) worden. **Kosten en hosting (stand december 2026, volgens de sites van de tools zelf):** BrightBean heeft een gratis gehoste werkruimte met API-toegang (geen server nodig; laat het adres leeg) en Postiz Cloud is een betaald abonnement (vanaf ongeveer $29 per maand; de API staat 30 aanvragen per uur toe). Beide kun je ook gratis zelf hosten, maar dan heb je een eigen server nodig (niet de PHP-hosting van het portaal) en een eigen ontwikkelaars-app per netwerk.

### ✉ E-mailbouwer: bouwen, exporteren of versturen

Een blokkeneditor in de stijl van Laposta onder **Campagnes → E-mailcampagnes → E-mail bouwen**, zodat een district nieuwsbrieven kan maken zonder het portaal te verlaten.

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

Kopieer de gewijzigde bestanden via FTP over je installatie (toon verborgen bestanden zodat `.htaccess` meegaat) en houd je eigen `district.php` en `data/`. Nieuwe optionele instellingen staan toegelicht in `district.php` (`MAIL_PROVIDER`, `MAILCHIMP_API_KEY`, `BREVO_API_KEY`, `MAIL_TIMEZONE`, `SOCIAL_PROVIDER`, `BRIGHTBEAN_URL`, `BRIGHTBEAN_API_KEY`, `POSTIZ_URL`, `POSTIZ_API_KEY`, `SOCIAL_TIMEZONE`, `SOCIAL_MEDIA_MAX_MB`, `SOCIAL_MEDIA_TOTAL_MB`).
