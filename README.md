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
