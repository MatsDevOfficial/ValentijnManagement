# ValentijnManagement

PHP-app voor de administratie van een Valentijnsactie met rozen en lolly's.
De gegevens staan in SQLite; de database wordt bij het eerste verzoek aangemaakt
en bestaande databases worden met behoud van hun records gemigreerd.

## Benodigdheden

- PHP 8.1 of hoger
- PHP-extensies: `sqlite3`, `mbstring`, `iconv` en `curl` (voor de functionele tests)
- Een webserver met de document root op `public/`

## Lokaal starten

1. Stel waar mogelijk `VALENTIJN_DB_PATH` in op een bestand buiten de webroot.
   Standaard wordt `data/valentijn.sqlite` gebruikt.
2. Stel `VALENTIJN_SECRET` in op een willekeurige waarde van minimaal 32 tekens.
   Zonder omgevingsvariabele maakt de applicatie een lokaal geheim in `data/app.secret`.
   Stel voor betrouwbare absolute uitnodigingslinks ook `VALENTIJN_BASE_URL` in,
   bijvoorbeeld `https://actie.school.nl`.
3. Maak de eerste beheerder aan met `php bin/create_admin.php "Voornaam" "Achternaam"`.
   Het script vraagt daarna interactief om een wachtwoord; plaats wachtwoorden niet
   in shell-geschiedenis of procesargumenten.
4. Start voor lokaal gebruik de PHP-server: `php -S 127.0.0.1:8000 -t public`.
5. Open `http://127.0.0.1:8000`.

## Installeren op een Apache-server

De installer ondersteunt Debian 12+ en Ubuntu 22.04+. Hij installeert Apache,
PHP en de SQLite-/mbstring-extensies, haalt de `dev`-branch op, stelt een
Apache-virtual host in en bewaart de database buiten de webroot in
`/var/lib/valentijn/`. Op een nieuwe installatie vraagt hij interactief om de
eerste beheerdersnaam en om een wachtwoord dat niet op het scherm verschijnt.

Zorg bij HTTPS eerst dat de domeinnaam naar de server wijst en dat poort 80
bereikbaar is. Laat daarna de installer desgewenst ook een Let's Encrypt-
certificaat configureren:

```sh
sudo bash bin/install_apache.sh \
  --domain actie.school.nl \
  --https-email beheer@school.nl
```

Voor een bestaande installatie controleert de installer eerst of de Git-checkout
geen lokale wijzigingen bevat. Alleen een schone checkout van dezelfde repository
wordt bijgewerkt; bestaande niet-Git-mappen of lokale wijzigingen worden niet
overschreven. De database en beheerdersaccounts blijven bij een update behouden.
Veranderingen aan de Apache-site worden alleen toegepast op een sitebestand dat
door deze installer zelf is aangemaakt.

Een andere branch of applicatiemap kan expliciet worden gekozen:

```sh
sudo bash bin/install_apache.sh \
  --branch dev \
  --app-dir /opt/valentijn
```

Als het eerste beheerderaccount al via een andere installatie is aangemaakt, kan
dezelfde opdracht opnieuw worden uitgevoerd voor een code-update; de installer
maakt dan geen extra beheerder aan.

Gebruik voor productie een HTTPS-webserver, houd PHP en het besturingssysteem
actueel en maak versleutelde back-ups van de SQLite-database. Plaats de
databasebestanden en `app.secret` nooit in versiebeheer of de webroot.

## Accounts

- Beheerders maken vanuit **Accounts** een uitnodigingslink voor verkopers.
- De link bevat een cryptografisch willekeurig token, is eenmalig te gebruiken,
  verloopt na zeven dagen en kan door een beheerder worden ingetrokken.
- Alleen een hash van het uitnodigingstoken wordt in SQLite bewaard.
- Een aanmelding bevat voornaam, achternaam, optioneel klas en een eigen wachtwoord.
  Een beheerder keurt het account goed voordat inloggen mogelijk is.
- Maak een tweede beheerder aan via **Accounts → Nieuw account**. Beheerders kunnen
  ook hun eigen wachtwoord wijzigen; voor die wijziging is het huidige wachtwoord nodig.

## Kaartjes, privacy en administratie

- Verkopers nemen papieren kaartjes over en voeren product, ontvanger, optionele klas,
  bericht en de keuze **Anoniem** in.
- De afzender wordt bij invoer gevalideerd maar niet opgeslagen, ook niet tijdelijk
  in een foutmelding of sessie.
- Kaartjes gericht aan de ingelogde gebruiker worden op basis van naamvarianten
  verborgen uit overzichten, details, bewerkingen, afvinkacties, prints, rapporten en exports.
- Bezorglijsten per klas bevatten alleen de ontvanger, het product en een afvinkvakje;
  ze bevatten geen bericht of afzender.
- Alleen beheerders kunnen kaartjes printen, de kas bekijken, CSV exporteren,
  uitnodigingen en accounts beheren, prijzen/deadlines instellen en actiegegevens wissen.
- Nieuwe kaartjes kunnen pas worden ingevoerd nadat een beheerder beide productprijzen heeft ingesteld.
- De sluitingstijd voorkomt nieuwe bestellingen; bezorgstatussen blijven daarna beheerbaar.
- Het kasoverzicht berekent bedragen met de huidige ingestelde productprijzen.
  De inkooplijst telt niet-tegengehouden kaartjes. Tegen­gehouden kaartjes tellen
  dus niet mee in de kas of in de inkooptotalen.
- Beheerders stellen de beschikbare voorraad van rozen en lolly's in via
  **Kas & actie-instellingen → Voorraad beheren**. Een nieuw kaartje boekt direct
  één stuk af; tegenhouden en verwijderen boeken het terug, en vrijgeven boekt het
  opnieuw af. Als een product op nul staat of de voorraad nog niet is ingesteld,
  wordt de bestelling geweigerd. Alle voorraadwijzigingen gebeuren atomair met de
  bijbehorende kaartwijziging.
- Bij bestaande databases wordt geen voorraad uit oude kaartjes afgeleid. Stel na
  installatie de actuele, fysiek beschikbare voorraad in; de voorraadinstelling is
  bewust apart van prijs- en deadline-instellingen.
- CSV-cellen die als spreadsheetformule kunnen worden geïnterpreteerd, worden veilig
  gemaakt bij export.
- De knop **Actiegegevens wissen** verwijdert kaartjes, verkopers, uitnodigingen,
  mislukte inlogpogingen en actie-instellingen. Beheerdersaccounts blijven behouden.
  De beheerder moet bovendien `WISSEN` intypen.

## Beveiliging

SQL-invoer gebruikt voorbereide statements; dynamische HTML wordt ge-escaped.
Alle wijzigende verzoeken vereisen een CSRF-token. Sessiecookies zijn `HttpOnly`,
`SameSite=Strict` en bij HTTPS `Secure`. De applicatie gebruikt
`password_hash()`/`password_verify()`, login-rate-limiting en beveiligingsheaders.

## Tests

Voer de functionele tests uit met:

```sh
php tests/run_tests.php
```

De tests maken een tijdelijke SQLite-database en starten de ingebouwde PHP-webserver.
De bestaande testdatabase en gebruikersrecords worden niet gebruikt of aangepast.
