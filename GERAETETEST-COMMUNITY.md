# Login Guard – Gerätetest (Mitmach-Checkliste)

Login Guard bringt WBCE eine zweite Anmeldestufe: Passkey, Authenticator-App oder
Wiederherstellungscode nach dem Passwort. Die Abläufe sind automatisch getestet
(WBCE 1.6.11 und 1.7, virtueller Passkey). Was fehlt, sind **echte Geräte**:
Wie verhalten sich Handys, Rechner, Browser, Sicherheitsschlüssel und Apps?

Jeder Beitrag hilft – auch nur eine Zeile der Tabelle in Block A.

## Vorbereitung

- Modul: `login_guard-<Version>.zip` aus dem
  [Releases](https://github.com/Beachbone/login_guard/releases).
- **Nur auf einer Testinstallation** mit HTTPS (Passkeys gehen nur mit HTTPS).
  WBCE 1.6.11 oder 1.7, PHP 8.1+, Modul `login_guard` installiert.
- Zwei Testkonten anlegen:
  - **Test-Admin** in der Gruppe *Administratoren* – für Block A–C, E, F
  - **Test-Nutzer** in einer anderen Gruppe – für Block D (Administratoren dürfen
    standardmäßig kein Gerät merken)
- Mit dem **eigenen** Admin-Konto bleibst du in einem zweiten Browser angemeldet:
  zum Zurücksetzen (Block E) und für den Blick ins Protokoll.
- Wenn du dich aussperrst: leere Datei `var/login_guard.off` im WBCE-Verzeichnis
  anlegen, dann reicht das Passwort (siehe Block G). Danach wieder löschen.

**Protokoll:** *Admin-Tools → Login Guard → Protokoll*. Jeder Abbruch und jeder Fehler
am Gerät steht dort mit Gerätename und Fehlername. Bei Problemen bitte diese Zeile
mitschicken (oder die CSV-Datei).

**Bewertung:** ✅ geht · ⚠️ geht mit Umweg (bitte beschreiben) · ❌ geht nicht
(Fehlermeldung notieren) · – wird nicht angeboten

---

## A. Passkey einrichten und anmelden

Pro Gerät und Browser:

1. [ ] Als Test-Admin anmelden → *Anmeldesicherheit* → **Passkey hinzufügen**.
       Welche Speicherorte bietet der Browser an (dieses Gerät, Handy per QR-Code,
       Sicherheitsschlüssel, Passwortmanager)? Wie lange braucht der Dialog?
2. [ ] Der vorgeschlagene Name passt zum Gerät; Umbenennen (Stift) klappt.
3. [ ] Abmelden, anmelden → Bestätigungsseite → **Mit Passkey bestätigen** →
       du landest auf der Seite, die du aufrufen wolltest.
4. [ ] Den Dialog einmal **abbrechen** → verständliche Meldung, kein Fehlversuch.
5. [ ] Der Wartekreis verschwindet nach Erfolg und nach Abbruch.

| System | Browser | Passkey im Gerät | Handy per QR | Sicherheits­schlüssel | Dialogdauer | Bemerkung |
|---|---|---|---|---|---|---|
| Windows 10/11 | Chrome / Edge | | | | | |
| Windows 10/11 | Firefox | | | | | |
| Windows 10/11 | Vivaldi / Brave / Opera | | | | | |
| macOS | Safari | | | | | |
| macOS | Chrome / Firefox | | | | | |
| Linux (Distribution: …) | Chromium-Browser | – | | | | |
| Linux (Distribution: …) | Firefox | – | | | | |
| Android (Gerät: …) | Chrome | | – | | | |
| Android (Gerät: …) | Firefox / Samsung Internet / … | | – | | | |
| iPhone / iPad | Safari | | – | | | |

**Bisher bekannt:**

| System / Browser | Schlüssel | Handy per QR | im Gerät |
|---|---|---|---|
| Windows 11 / Vivaldi | ✅ | ✅ | – |
| Linux MX / Vivaldi | ✅ | ❌ keine Verbindung (Bluetooth des Rechners?) | – |
| Linux MX / Firefox | ✅ | – | – |
| Android (Xiaomi Poco X7) / Chrome | – | – | ✅, Dialog erst nach 10–12 s |
| Android (Xiaomi Poco X7) / Vivaldi | – | – | ⚠️ beim 1. Versuch oft `NotReadableError`, 2. Versuch klappt |

Hinweise für QR-Code: Bluetooth an Rechner und Handy einschalten (keine Kopplung
nötig), beide mit Internet. QR-Code mit der Kamera-App oder Google Lens scannen –
manche Hersteller-Scanner zeigen nur den Text „FIDO:/…“.

## B. Authenticator-App

1. [ ] *App einrichten* → QR-Code mit der App scannen → ersten Code eingeben.
2. [ ] Klappt der Scan nicht: Schlüssel mit dem Kopierknopf übernehmen und in der App
       von Hand eintragen.
3. [ ] Abmelden, anmelden, mit App-Code bestätigen.
4. [ ] Denselben Code gleich noch einmal verwenden → wird abgelehnt (jeder Code nur einmal).

| App | Handy / Version | Scan | Von Hand | Anmeldung | Bemerkung |
|---|---|---|---|---|---|
| Google Authenticator | | | | | bekannt: mit einem Google-Konto ging es nicht, mit einem anderen schon – Ursache offen |
| Microsoft Authenticator | | | | | |
| Aegis / 2FAS / FreeOTP | | | | | |
| Buhl Authenticator | | ✅ | | | |
| Passwortmanager mit TOTP (Bitwarden, KeePassXC, 1Password, …) | | | | | |

## C. Wiederherstellungscodes

1. [ ] Nach dem ersten Weg erscheinen 10 Codes. **Kopieren**, **Herunterladen**,
       **Drucken** ausprobieren (Druckvorschau lesbar, eine Seite).
2. [ ] Ohne das Häkchen „sicher gespeichert“ eine andere Seite aufrufen (Adresszeile,
       Lesezeichen, Zurück) → du landest wieder bei den Codes. Abmelden und Hilfe gehen.
3. [ ] Häkchen → **Fertig** → weiter zur gewünschten Seite.
4. [ ] Abmelden, anmelden, mit einem Code bestätigen → „9 von 10 Codes übrig“, Mail kommt.
5. [ ] Auf dem Handy: Codes lesbar, Download landet als Datei.

## D. Gerät merken (Test-Nutzer)

1. [ ] Bestätigen mit Häkchen **„Dieses Gerät … Tage merken“** → abmelden, anmelden:
       nur Passwort.
2. [ ] Anderer Browser → Bestätigung wird verlangt.
3. [ ] *Gemerkte Geräte* → Eintrag **vergessen** → nächste Anmeldung fragt wieder.
4. [ ] Privates Fenster → fragt immer.

## E. Mails, Sperre, Zurücksetzen

1. [ ] Mails kommen an und sind verständlich (Handy und Rechner): neuer Weg, Weg
       gelöscht, Code benutzt, Sperre, Zurücksetzen.
2. [ ] Fünfmal einen falschen App-Code eingeben → Meldung mit Sperrdauer, Mail kommt.
3. [ ] Mit dem eigenen Admin-Konto unter *Personen* den Test-Admin **zurücksetzen** →
       dieser muss beim nächsten Seitenaufruf neu einrichten.

## F. Bildschirm, Tastatur, Website

1. [ ] Handy hochkant: Bestätigungsseite, *Anmeldesicherheit*, Hilfe – nichts
       abgeschnitten, kein seitliches Scrollen, Knöpfe gut zu treffen.
2. [ ] Admin-Werkzeug auf dem Handy bedienbar (das Protokoll darf Spalten weglassen).
3. [ ] Nur Tastatur (Tab, Enter, Leertaste): Bestätigung und *Anmeldesicherheit*
       vollständig bedienbar, Fokus immer sichtbar.
4. [ ] Anmeldung über die Website (Frontend) → Bestätigung → zurück zur Website.
       Kasten auf *Meine Daten* sichtbar und lesbar – bitte Template nennen, auch dunkle
       Templates.
5. [ ] Bildschirmleser (NVDA, VoiceOver, TalkBack), falls vorhanden: Meldungen werden
       vorgelesen.

## G. Notschalter (nur mit Serverzugriff)

1. [ ] Leere Datei `var/login_guard.off` im WBCE-Verzeichnis anlegen → Anmeldung nur
       mit Passwort, rote Warnleiste im Backend.
2. [ ] Datei löschen → Bestätigung wird wieder verlangt.
3. [ ] Ist die Anleitung im Reiter **Status** ohne Vorwissen verständlich?

---

## Rückmeldung

Bitte als **[Issue auf GitHub](https://github.com/Beachbone/login_guard/issues/new?template=geraetetest.yml)**
mit der Vorlage „Gerätetest“ (ein Issue pro Gerät oder Test-Sitzung).
Download des Moduls: [Releases](https://github.com/Beachbone/login_guard/releases).

Das Formular fragt Versionen, Gerät und Browser ab und enthält die Tabellen aus
Block A und B. Bei ❌ bitte die Fehlermeldung und die Zeile aus dem Protokoll
mitschicken, gern mit Bildschirmfoto. Keine Passwörter, Codes oder App-Schlüssel
einfügen.

Danach die Testkonten löschen oder unter *Personen* zurücksetzen.
