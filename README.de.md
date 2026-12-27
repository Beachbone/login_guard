# Login Guard (WBCE CMS)

[English version](README.md)

Zweite Anmeldestufe nach dem Passwort für Backend und Website: Passkeys,
Authenticator-Apps und Wiederherstellungscodes. Läuft unter WBCE 1.6.11+ und
1.7.x, ohne Änderungen am Kern.

Status: **alpha** – alle Funktionen sind fertig und auf beiden WBCE-Versionen
automatisch getestet; die Tests auf echten Geräten laufen noch (siehe
[GERAETETEST-COMMUNITY.md](GERAETETEST-COMMUNITY.md)). Bitte zuerst auf einer
Testinstallation ausprobieren.

Rückmeldungen, Testergebnisse und Fehler: [GitHub-Issues](https://github.com/Beachbone/login_guard/issues).

## Voraussetzungen

- WBCE CMS 1.6.11 oder 1.7.x, PHP 8.1 oder neuer
- **HTTPS** für Passkeys (Browser erlauben WebAuthn nur dort)
- PHP-Erweiterung **sodium** für Authenticator-Apps und Wiederherstellungscodes
- PHP-Erweiterung **openssl** zum Prüfen der Passkey-Signaturen
- Ohne HTTPS und ohne sodium lässt sich nichts einrichten; das Modul macht dann
  nie eine zweite Stufe zur Pflicht

## Anmeldewege

| Weg | Hinweise |
|---|---|
| Passkey | im Gerät (Windows Hello, Android, Apple), in einem Passwortmanager, auf einem FIDO-Sicherheitsschlüssel oder auf einem Handy in der Nähe per QR-Code; mehrere pro Person |
| Authenticator-App | TOTP (RFC 6238): 30 s, 6 Stellen, ein Zeitschritt Toleranz, jeder Code nur einmal |
| Wiederherstellungscodes | 10 Codes, jeder einmal nutzbar; werden nur einmal angezeigt und müssen als gespeichert bestätigt werden, bevor es weitergeht |

Ein Passkey mit Fingerabdruck oder PIN gilt als vollständige zweite Stufe. Anmelden
nur mit Passkey (ohne Passwort) gehört nicht zu dieser Version. Keine SMS, keine
Codes per Mail, keine externen Dienste.

## Ablauf

`initialize.php` läuft bei jedem Seitenaufruf. Wer angemeldet ist und eine zweite
Stufe eingerichtet hat, kommt auf die Bestätigungsseite (`verify.php`), bis sie in
dieser Sitzung bestätigt ist; nur Abmelden und die Hilfe bleiben erreichbar.
AJAX-Anfragen bekommen `401` statt einer Weiterleitung. Nach der Bestätigung geht
es zur ursprünglich aufgerufenen Seite. Lässt sich die Datenbank nicht lesen,
bleibt die Sperre zu.

Jede Person verwaltet ihre Wege selbst auf der Seite *Anmeldesicherheit*
(`account.php`) – erreichbar über eine Karte auf der Backend-Startseite und einen
Kasten auf der Website-Seite *Meine Daten*. Das Droplet `[[LoginGuard]]` (oder
`[[LoginGuard?text=…]]`) setzt einen Link neben den Abmelde-Link eines Templates.

## Admin-Werkzeug

*Admin-Tools → Login Guard*, Reiter:

- **Personen** – wer welche Wege hat, übrige Codes, letzte Bestätigung, gemerkte
  Geräte, Sperre; Filter nach Gruppe. Aktionen: *Einrichtung verlangen*,
  *Ausnahme* bis zu einem Datum (mit Grund), *Zurücksetzen* (löscht alle Wege,
  Codes und Geräte, verlangt eine neue Einrichtung, schickt eine Mail). Nicht für
  das eigene Konto.
- **Protokoll** – jede Einrichtung, Bestätigung, jeder Fehlversuch, abgebrochene
  Browser-Dialog und jede Admin-Aktion; sortierbar, vollständig anzeigbar,
  CSV-Download. Standardmäßig 90 Tage aufbewahrt (7–730, Reiter *Einstellungen*).
- **Status** – Version, Domain (rpId) und Origin, HTTPS, OpenSSL, sodium,
  Schlüsseldatei, Notschalter, „Angemeldet bleiben“ des Kerns; die Schritte für
  den Notfall.
- **Hilfe** – Hilfe für Administratoren. Alle anderen finden ihre Hilfe auf
  `help.php`.
- **Einstellungen** – pro Gruppe:
  - Stufe: Aus, Empfohlen, Pflicht mit Schonfrist (Tage, Anmeldungen oder bis
    zu einem Datum), Pflicht
  - ein globaler Stichtag, ab dem die angehakten Gruppen Pflicht haben, mit
    Erinnerungen 30, 7 und 1 Tag vorher (Hinweis bei der Anmeldung und Mail)
  - „Gerät merken“ für 0–365 Tage (Administratoren: standardmäßig aus)

  Wer in mehreren Gruppen ist, bekommt die strengste Regel.

Ändern können nur Mitglieder der Gruppe *Administratoren*; andere mit
Werkzeug-Berechtigung können nur ansehen.

## Sicherheit

- **Sperre:** 5 fehlgeschlagene Bestätigungen sperren das Konto für 15 Minuten;
  jede weitere Sperre innerhalb von 24 Stunden verdoppelt sich, höchstens 24
  Stunden. Die Kontoinhaberin bzw. der Kontoinhaber bekommt bei jeder Sperre eine
  Mail.
- **Mails** an die Kontoinhaber bei jeder Änderung: Weg hinzugefügt oder
  entfernt, neue Codes, Code benutzt, Zurücksetzen durch einen Admin.
- **Speicherung:** Passkeys als öffentliche Schlüssel; App-Geheimnisse
  verschlüsselt (libsodium secretbox); Wiederherstellungscodes als HMAC. Der
  Schlüssel liegt in `var/login_guard/key.php` außerhalb der Datenbank – ein
  Datenbank-Dump allein verrät kein Geheimnis.
- **Gerät merken:** Cookie `id.token` (httpOnly, Secure, SameSite=Lax),
  gespeichert wird nur der SHA-256 des Tokens. Die Gruppeneinstellung wird bei
  jeder Nutzung geprüft.
- Die Kern-Option „Angemeldet bleiben“ (`SMART_LOGIN`) überspringt das Passwort;
  zusammen mit einem gemerkten Gerät wird gar nichts mehr abgefragt. Der Reiter
  *Status* zeigt, ob sie eingeschaltet ist.

## Datensicherung

**`var/login_guard/key.php` zusammen mit der Datenbank sichern.** Ohne diese Datei
lassen sich Authenticator-Apps und Wiederherstellungscodes nicht mehr prüfen.
Passkeys funktionieren weiter, und Apps und Codes kann jede Person neu
einrichten.

## Notfall

Wenn niemand mehr hineinkommt (Handy verloren, Schlüsseldatei kaputt), mit
Serverzugriff:

1. Leere Datei `var/login_guard.off` im WBCE-Verzeichnis anlegen. Dann reicht
   das Passwort; jede Backend-Seite zeigt eine rote Warnung, und das Protokoll
   hält es fest.
2. Anmelden, die Ursache beheben (z. B. das Konto unter *Personen*
   zurücksetzen).
3. Die Datei wieder löschen.

Ohne Dateizugriff zeigt der Reiter *Status* die SQL-Befehle, die in phpMyAdmin
die Wege und die Sperre eines Kontos entfernen.

## Installation

`login_guard-<Version>.zip` aus den
[Releases](https://github.com/Beachbone/login_guard/releases) herunterladen und
unter *Erweiterungen → Module* installieren.

ZIP selbst bauen: `python3 build.py`, oder den **Inhalt** des Ordners
`login_guard/` packen (Dateien direkt im Archiv, kein umschließender Ordner –
sonst entpackt der Installer von WBCE 1.6 nach `modules/`).

WBCE spielt eine ZIP mit gleicher Versionsnummer nicht noch einmal ein (ohne
Meldung). Für jede Änderung die Version erhöhen.

## Deinstallation

Entfernt alle Tabellen und die Schlüsseldatei. Alle Administratoren bekommen
vorher eine Mail. Danach schützt nur noch das Passwort jedes Konto; Passkeys,
Apps und Codes müssen nach einer Neuinstallation neu eingerichtet werden (die
Passkeys bleiben in den Geräten und Passwortmanagern und lassen sich dort
löschen).

## Sprachen

Deutsch und Englisch (Texte in `lang/`, Hilfe in `help/`). Andere Sprachen
fallen auf Englisch zurück.

## Backend-Layout

Folgt dem Design System „WBCE 1.7 Backend“ (`cp-*`-Klassen, Farb-Tokens).
WBCE 1.6 kennt beides nicht; `css/fallback16.css` bringt es mit, beschränkt auf
das Modul, und wird nur dort geladen.

## Lizenz

GNU GPL 2 oder jede spätere Version, siehe [LICENSE](LICENSE).
Enthält den QR-Code-Generator `qrcode.js` von Kazuhiko Arase unter der [MIT-Lizenz](login_guard/js/vendor/qrcode.LICENSE.txt).
Copyright und Hinweise zu Drittanbieter-Code: [NOTICE.txt](login_guard/NOTICE.txt).
