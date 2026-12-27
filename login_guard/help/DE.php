<?php
/**
 * Login Guard — Help texts (German), rendered by lg_help_body().
 *
 * @category    module
 * @package     login_guard
 * @author      Jürgen Auerbach
 * @copyright   2026 Jürgen Auerbach
 * @license     GNU GPL2 (or any later version), see LICENSE.txt and NOTICE.txt
 * @link        https://github.com/Beachbone/login_guard
 * @platform    WBCE CMS 1.6.11+ and 1.7
 */
defined('WB_PATH') or die('No direct access');

return [
    'title'       => 'Hilfe zur Anmeldesicherheit',
    'intro'       => 'Nach dem Passwort fragt die Anmeldung zusätzlich nach einem zweiten Weg: einem Passkey, einem Code aus einer Authenticator-App oder einem Wiederherstellungscode. Wer nur dein Passwort kennt, kommt damit nicht hinein.',
    'toc'         => 'Inhalt',
    'part_user'   => 'Für alle',
    'part_admin'  => 'Für Administratoren',
    'back_account'=> 'Zur Anmeldesicherheit',
    'back_verify' => 'Zurück zur Bestätigung',
    'admin_link'  => 'Hilfe für Administratoren',
    'admin_intro' => 'Wie du Login Guard für deine Website einstellst und was im Notfall zu tun ist. Die Hilfe für alle Nutzer (Einrichten, Probleme mit Geräten) steht auf einer eigenen Seite, die auch vor der Bestätigung erreichbar ist.',
    'user_hint'   => 'Auf diese Seite kannst du Nutzer bei Fragen zum Einrichten verweisen.',
    'user_link'   => 'Hilfe für alle öffnen',
    'top'         => 'Nach oben',

    'user' => [
        ['id' => 'wege', 'title' => 'Welcher Weg passt zu mir?', 'body' => [
            'Du kannst mehrere Wege einrichten und bei jeder Anmeldung einen davon benutzen. Richte mindestens zwei ein, damit du nicht ausgesperrt bist, wenn ein Gerät fehlt.',
            [
                'Sicherheitsschlüssel (FIDO-Stick für USB oder NFC): am zuverlässigsten, funktioniert an jedem Rechner. Der Passkey bleibt auf dem Stick.',
                'Passkey im Handy oder Passwortmanager (Google, Apple, Samsung, Bitwarden, 1Password …): bequem, wird oft auf deine anderen Geräte übertragen.',
                'Passkey im Rechner (z. B. Windows Hello): bleibt auf diesem einen Rechner.',
                'Authenticator-App (Aegis, 2FAS, Google oder Microsoft Authenticator …): zeigt alle 30 Sekunden einen neuen sechsstelligen Code. Gut als zweiter Weg.',
                'Wiederherstellungscodes: zehn Einmal-Codes für den Notfall, kein Weg für jeden Tag.',
            ],
            'Jedes Gerät darf seinen eigenen Passkey haben – zum Beispiel einen im Handy und einen auf dem Sicherheitsschlüssel.',
            'Nicht jeder Browser und jedes Betriebssystem bietet jeden Weg an: Linux hat zum Beispiel keinen eingebauten Passkey-Speicher, und Firefox bietet dort nur den Sicherheitsschlüssel an. Was wo geht, steht unter „Wenn etwas nicht klappt“. Die Authenticator-App und die Wiederherstellungscodes funktionieren überall.',
        ]],
        ['id' => 'passkey', 'title' => 'Passkey einrichten', 'body' => [
            ['#ol',
                'Seite „Anmeldesicherheit“ öffnen (Link auf der Startseite des Backends oder unter „Meine Daten“).',
                'Auf „Passkey hinzufügen“ klicken.',
                'Der Browser fragt, wo der Passkey gespeichert werden soll: in diesem Gerät (wenn es das unterstützt), im Handy (QR-Code) oder auf einem Sicherheitsschlüssel. Danach mit Fingerabdruck, Gesicht, PIN oder Geräte-Sperre bestätigen.',
                'Der Passkey erscheint in der Liste. Mit „Umbenennen“ kannst du ihm einen Namen geben, den du wiedererkennst.',
                'Beim ersten Anmeldeweg erzeugt die Seite deine Wiederherstellungscodes – sicher ablegen und „Ich habe die Codes sicher gespeichert“ ankreuzen.',
            ],
            'Mit „Passkey prüfen“ kannst du jederzeit testen, ob ein Passkey noch funktioniert.',
        ]],
        ['id' => 'handy', 'title' => 'Am Rechner mit dem Handy anmelden (QR-Code)', 'body' => [
            'Wenn der Passkey im Handy liegt, zeigt der Browser am Rechner einen QR-Code.',
            [
                'Bluetooth an Rechner und Handy einschalten. Eine Kopplung ist nicht nötig – Bluetooth prüft nur, dass das Handy in der Nähe ist.',
                'Beide Geräte brauchen Internet.',
                'QR-Code mit der Kamera-App oder Google Lens scannen. Manche Scanner der Hersteller (z. B. Xiaomi) zeigen nur den Text „FIDO:/…“ – dann die Kamera-App oder Google Lens nehmen.',
            ],
        ]],
        ['id' => 'app', 'title' => 'Authenticator-App einrichten', 'body' => [
            ['#ol',
                'Eine App auf dem Handy installieren, z. B. Aegis, 2FAS, Google oder Microsoft Authenticator.',
                'Auf der Seite „Anmeldesicherheit“ bei „Authenticator-App“ auf „App einrichten“ klicken.',
                'In der App ein neues Konto hinzufügen und den QR-Code scannen. Geht das nicht, den Schlüssel unter dem QR-Code abtippen oder kopieren.',
                'Den sechsstelligen Code aus der App eingeben und „App bestätigen“ klicken.',
            ],
            'Passt der Code nicht, geht meist die Uhr des Handys falsch: In den Einstellungen „Uhrzeit automatisch“ einschalten.',
        ]],
        ['id' => 'codes', 'title' => 'Wiederherstellungscodes', 'body' => [
            [
                'Du bekommst zehn Codes. Jeder funktioniert genau einmal.',
                'Ausdrucken oder im Passwortmanager speichern – nicht im selben Handy, das auch der Passkey oder die App ist.',
                'Die Codes werden nur ein einziges Mal angezeigt. Sie bleiben stehen, bis du „Ich habe die Codes sicher gespeichert“ ankreuzt und auf „Fertig“ klickst – vorher lässt dich die Seite nicht weiter (Abmelden und Hilfe gehen). Hast du dich vorher abgemeldet, holst du die Bestätigung auf der Seite „Anmeldesicherheit“ nach – oder erzeugst neue Codes, wenn du sie nicht mehr hast.',
                '„Neue Codes erzeugen“ macht alle bisherigen ungültig.',
                'Benutzt du einen Code, bekommst du eine Mail. Werden es wenige, erzeuge neue.',
            ],
            'Anmelden mit Code: Auf der Bestätigungsseite „Kein Zugriff auf Passkey oder App?“ öffnen und den Code eingeben (Groß- und Kleinschreibung und der Bindestrich sind egal).',
        ]],
        ['id' => 'merken', 'title' => 'Gerät merken', 'body' => [
            'Auf eigenen Geräten kannst du den zweiten Schritt für einige Tage überspringen: beim Bestätigen „Dieses Gerät … Tage merken“ ankreuzen, beim Anlegen eines Passkeys oder einer App, oder auf der Seite „Anmeldesicherheit“ bei „Gemerkte Geräte“. Das Passwort bleibt nötig.',
            'Nur auf Geräten, die nur du benutzt. Ob und wie lange das geht, legt die Administration je Gruppe fest. Unter „Gemerkte Geräte“ kannst du einzelne oder alle wieder vergessen.',
        ]],
        ['id' => 'probleme', 'title' => 'Wenn etwas nicht klappt', 'body' => [
            [
                'Android: Der Passkey-Dialog braucht auf manchen Geräten über 10 Sekunden. Meldet er „unbekannter Fehler“, einfach noch einmal versuchen – oft klappt es beim zweiten oder dritten Mal. Hilft das nicht: Google Play-Dienste aktualisieren, Energiesparen für den Passwortmanager ausschalten, in den Einstellungen den Passkey-Anbieter prüfen.',
                'Linux: Es gibt keinen eingebauten Passkey-Speicher. Für einen Sicherheitsschlüssel braucht das System udev-Regeln (Paket libfido2-1 bzw. libu2f-udev). Browser als Flatpak oder Snap sehen USB-Schlüssel und Bluetooth oft nicht.',
                'Linux mit Handy: Der QR-Code erscheint nur in Chromium-Browsern (Chrome, Vivaldi, Edge …) und nur, wenn Bluetooth läuft. Firefox bietet unter Linux nur den Sicherheitsschlüssel an.',
                'Chrome mit Google-Konto kann Passkeys aus dem Google-Passwortmanager direkt anbieten. Vivaldi und Firefox können das nicht – dort den Weg über das Handy wählen.',
                'Abgebrochen oder Zeit abgelaufen: Der Dialog wurde geschlossen oder nicht rechtzeitig bestätigt. Einfach noch einmal.',
                'Nach fünf falschen Versuchen wird das Konto gesperrt, zuerst für 15 Minuten, bei Wiederholung länger. Du bekommst dann eine Mail. Warst du das nicht, kennt jemand dein Passwort – ändere es.',
            ],
        ]],
        ['id' => 'verloren', 'title' => 'Handy oder Schlüssel verloren', 'body' => [
            ['#ol',
                'Mit einem anderen eingerichteten Weg oder einem Wiederherstellungscode anmelden.',
                'Auf der Seite „Anmeldesicherheit“ den verlorenen Passkey oder die App löschen und einen neuen Weg einrichten.',
                'Hast du keinen Weg und keinen Code mehr: die Administration bitten, deine Anmeldesicherheit zurückzusetzen. Danach richtest du bei der nächsten Anmeldung alles neu ein.',
            ],
            'Bei jeder Änderung an deiner Anmeldesicherheit bekommst du eine Mail. Kommt eine, die nicht von dir stammt: sofort das Passwort ändern und die Administration informieren.',
        ]],
    ],

    'admin' => [
        ['id' => 'pflicht', 'title' => 'Pflicht pro Gruppe', 'body' => [
            'Reiter „Einstellungen“. Für jede Gruppe eine Stufe:',
            [
                'Aus: kein Hinweis.',
                'Empfohlen: Hinweis auf der Startseite und unter „Meine Daten“.',
                'Pflicht mit Schonfrist: nach der Anmeldung wird die Einrichtung angeboten, mit „Später“. Die Frist läuft nach Tagen oder Anmeldungen ab der ersten Anmeldung nach dem Einschalten, oder bis zu einem Datum. Danach ist es Pflicht.',
                'Pflicht: nach der Anmeldung geht es direkt zur Einrichtung, ohne Umweg ins Backend oder auf die Website.',
            ],
            'Stichtag: Ab diesem Tag ist der zweite Weg für die angehakten Gruppen Pflicht. Vorher gibt es Erinnerungen 30, 7 und 1 Tag vorher – bei der Anmeldung und per Mail.',
            'Gehört jemand zu mehreren Gruppen, gilt die strengste Regel. Ohne HTTPS oder ohne libsodium kann das Modul höchstens empfehlen.',
            'Tipp: Mit „Empfohlen“ oder einer großzügigen Schonfrist beginnen und erst später auf Pflicht stellen.',
        ]],
        ['id' => 'personen', 'title' => 'Personen: Ausnahmen, Einrichtung verlangen, Zurücksetzen', 'body' => [
            'Reiter „Personen“. Ein roter Zähler am Reiter zeigt, wie viele aktive Personen einen Pflicht-Weg noch nicht eingerichtet haben.',
            [
                'Ausnahme …: Grund und Enddatum eintragen. Bis einschließlich zu diesem Tag wird nichts verlangt. Wird protokolliert. Für das eigene Konto nicht möglich.',
                'Einrichtung verlangen: Die Person muss bei der nächsten Anmeldung einen Weg einrichten, unabhängig von der Gruppe und auch bei einer Ausnahme.',
                'Zurücksetzen (Gerät verloren): löscht alle Anmeldewege, Wiederherstellungscodes und gemerkten Geräte, hebt eine Sperre auf und verlangt die Einrichtung. Die Person bekommt eine Mail; eine laufende Sitzung muss spätestens nach 15 Sekunden neu bestätigen. Das eigene Konto kann nur ein anderer Administrator zurücksetzen.',
            ],
            'Vor dem Zurücksetzen sicherstellen, dass wirklich die Person selbst fragt – zum Beispiel per Rückruf.',
        ]],
        ['id' => 'geraete', 'title' => 'Gerät merken einstellen', 'body' => [
            'Reiter „Einstellungen“, Spalte „Gerät merken“: so viele Tage fragt ein gemerktes Gerät nicht nach dem zweiten Weg; 0 = nicht erlaubt. Bei mehreren Gruppen gilt der kleinste Wert. Für Administratoren ist 0 voreingestellt.',
            'Achtung, wenn „Angemeldet bleiben“ des Kerns eingeschaltet ist (siehe Reiter „Status“): Ein Browser mit diesem Cookie und einem gemerkten Gerät fragt dann weder Passwort noch zweiten Weg.',
        ]],
        ['id' => 'notweg', 'title' => 'Notweg und Sicherung', 'body' => [
            'Was bei einem ausgesperrten Konto zu tun ist, steht im Reiter „Status“ unter „Ausgesperrt – was tun?“: Wiederherstellungscode, Zurücksetzen durch einen anderen Admin, Notschalter per FTP (leere Datei var/login_guard.off) oder SQL für phpMyAdmin.',
            [
                'Den Ordner var/login_guard (Schlüsseldatei) bei jeder Sicherung mitsichern. Ohne ihn funktionieren Authenticator-Apps und Wiederherstellungscodes nach einer Wiederherstellung nicht mehr; Passkeys schon.',
                'Am besten haben mindestens zwei Personen Administratorrechte mit eingerichtetem zweiten Weg.',
                'Beim Deinstallieren bekommen alle Administratoren eine Mail; danach schützt nur noch das Passwort.',
            ],
        ]],
        ['id' => 'protokoll', 'title' => 'Protokoll', 'body' => [
            'Reiter „Protokoll“: Anmeldungen, Fehlversuche, Sperren, Änderungen an Anmeldewegen, Mails und Änderungen der Regeln. Zuerst stehen die letzten 50 Einträge da, „Alle“ zeigt das ganze Protokoll, „CSV herunterladen“ speichert es als Tabelle (z. B. für LibreOffice oder Excel). Ein Klick auf einen Spaltenkopf sortiert.',
            'Wie lange Einträge aufbewahrt werden (7 bis 730 Tage, Standard 90), stellst du im Reiter „Einstellungen“ ein. IP-Adressen werden gekürzt gespeichert.',
        ]],
    ],
];
