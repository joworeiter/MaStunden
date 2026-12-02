# MaStunden – wohlbekannt-Fork

Fork von [MJnms1980/MaStunden](https://github.com/MJnms1980/MaStunden) (MIT-Lizenz) für die RS wohlbekannt OG.
Branch `wohlbekannt` = Upstream-Release + diese Anpassungen:

| Commit | Anpassung |
|---|---|
| MariaDB | Installer erlaubt MariaDB ab 10.6 (All-Inkl hat kein MySQL 8) |
| Wochensoll | Arbeitszeitmodell als „Soll pro Woche“, minutengenau auf Mo–So verteilt (Wochensumme exakt) |
| QR-Stempeln | Rotierender QR-Code am Lokal-Bildschirm. Ohne frischen Scan kein „Arbeit starten/beenden“. Der Standort wird im Eintrag vermerkt. |
| Außer Haus | Pro Mitarbeiter erlaubbar: Stempeln ohne QR, Arbeitsblock wird als „Außer Haus“ gekennzeichnet (Übersicht, Eintrag, Monatszettel, PDF, CSV). Stempel-Vermerke kann nur ein Admin ändern. |
| Formular | „Arbeitszeit nachtragen“ behält die Eingaben nach einem Fehler |
| Stundenübersicht | Admin-Ansicht (Verwaltung → Stundenübersicht): alle Mitarbeiter mit Wochensoll, Saldo bis gestern / inkl. heute, Resturlaub, Status |
| Deutsches Datum | Datumsangaben in Ansichten, Monatszettel, PDF und CSV als TT.MM.JJJJ bzw. „Oktober 2026“ |
| Eigene Zeiterfassung ausblenden | Mein Konto (nur Admins): Übersicht zeigt nur Team-Infos, Admin erscheint nicht in der Stundenübersicht |

| Kleinigkeiten | Eingaben bleiben nach Fehler beim Nachtragen erhalten, Datumsangaben im Format TT.MM.JJJJ |
| Stundenübersicht | Admin-Ansicht aller Mitarbeiter mit Saldo und Resturlaub; Admins können die eigene Zeiterfassung ausblenden (Mein Konto) |
| Auto-Pause | Mehr als 6 Std. am Tag ohne gestempelte Pause: 30 Min. bezahlte Pause werden automatisch ausgewiesen, Ist-Zeit bleibt gleich |
| Urlaub in Stunden | Anspruch wächst täglich mit dem Soll, Resturlaub wird ins Folgejahr übertragen, Korrekturen in Stunden (2:26 oder 2,43) |
| Checklisten | Früh-/Spätdienst je Standort, Abhaken am Handy nach QR-Einstempeln, Protokoll und 14-Tage-Übersicht, Tablet-Anzeige |
| E-Mail | Benachrichtigungen zusätzlich per E-Mail (Anträge, Freigaben, Monatsabschluss). Pro Person in „Mein Konto“ abbestellbar |

## E-Mail-Benachrichtigungen

- Aktivieren unter **Unternehmen → E-Mail-Benachrichtigungen**, Absender-Adresse muss beim Hoster existieren (z. B. `zeit@wohlbekannt.at`). Mit „Test-E-Mail senden“ prüfen.
- Versand über PHP `mail()` erst nach erfolgreichem Speichern. Fehler landen im Fehlerprotokoll des geschützten Speichers.
- Jeder kann E-Mails unter **Mein Konto** abbestellen; die Hinweise in der App bleiben.

## Urlaub in Stunden

- Feld „Urlaubsanspruch · Tage pro Jahr“ bleibt (35 = 5 Wochen bei 7-Tage-Woche). Daraus wird täglich erworben: 35 ÷ 365 × Soll des Tages. Ganzes Jahr mit 30 Std./Woche = 150:00 Std.
- Eintritt im laufenden Jahr wird automatisch anteilig gerechnet. Ändert sich das Wochensoll, bleibt bisher erworbener Urlaub gleich.
- Der Urlaubsanspruch hängt am Arbeitszeitmodell: Team → Mitarbeiter bearbeiten → Arbeitszeitmodell mit „Gültig ab“ und neuem Urlaubsanspruch hinterlegen. Gilt ab dem Stichtag, bisher erworbener Urlaub bleibt. Der Wert am Mitarbeiterkonto ist nur der Startwert für Modelle ohne eigenen Anspruch.
- Ein Urlaubstag zieht das Soll dieses Tages ab, stundenweiser Urlaub die eingegebenen Stunden.
- Resturlaub wird automatisch ins nächste Jahr übertragen (keine Verfallslogik).
- Korrekturbuchung: Zeitkonto und Urlaub in Stunden, Eingabe `2:26`, `2,43` oder `-1:30`.
- Code: `vacation()`, `vacation_year()`, `parse_hm()` in `web/lib/time.php`.

## Automatische Pause

- Gilt pro Tag: Ist-Zeit über 6 Std., keine Pause gestempelt und keine Lücke von mind. 30 Min. zwischen zwei Blöcken → 30 Min. Pause gelten als genommen und bezahlt.
- Die Ist-Zeit wird nicht gekürzt (10 Std. anwesend = 10 Std. Ist, davon 30 Min. Pause). Ausweis in Spalte „Pause“ und Hinweis „Pause (auto.)“ in Übersicht, Monatszettel, PDF und CSV.
- Wird eine Pause gestempelt, gilt nur diese (kürzer als 30 Min. → Hinweis „Pause prüfen“).
- Dauer = Einstellung „Pausenhinweis nach mehr als 6 Std.“. Code: `auto_break()` in `web/lib/time.php`.

## QR-Stempeln

- Aktivieren unter **Unternehmen → QR-Stempeln**. Dort werden Standorte gepflegt und die Bildschirm-Links angezeigt.
- Der Bildschirm-Link (`index.php?qr_display=…&k=…`) zeigt einen QR-Code, der alle 30 s wechselt. Er lässt sich einbetten, z. B. als Home-Assistant-Webseiten-Karte (`type: iframe`). Der Link ist geheim; mit „Neuen QR-Schlüssel erzeugen“ werden alle alten Links ungültig.
- Mitarbeiter scannen mit der Handy-Kamera. Danach dürfen sie 5 Minuten lang kommen bzw. gehen. Codes älter als 90 s werden abgelehnt.
- **Außer Haus:** Unter Mitarbeiter → Bearbeiten → „Stempeln außer Haus“ pro Person erlauben (mit Begründung, steht im Änderungsprotokoll). Diese Person kann dann ohne Scan stempeln; der Block wird als „Außer Haus“ markiert. Mit Scan wird normal der Standort vermerkt.
- Die Vermerke „per QR“ und „außer Haus“ in der Bemerkung sind geschützt: Mitarbeiter können sie beim Bearbeiten weder entfernen noch selbst eintragen.
- Ausgenommen: Administratoren, Pausen, Nachträge und Korrekturen (diese stehen im Änderungsprotokoll und werden beim Monatsabschluss geprüft).
- iPhone: den Link als Lesezeichen in Safari verwenden, nicht als Home-Bildschirm-App. Die App hat einen eigenen Login, beim Scannen öffnet sich aber Safari.
- Grenze: Wer den Code vor Ort abfotografiert und sofort weiterschickt, kann ihn 90 s lang nutzen.

Code: `web/lib/qr.php`, `web/assets/qr-display.js|css`, `web/assets/qrcode.js` (qrcode-generator 1.4.4, Kazuhiko Arase, MIT).
Eingriffe in Upstream-Dateien: je eine Zeile in `index.php`, `lib/actions.php` (clock_start/stop), `lib/admin.php`, `lib/admin_views.php`, `lib/layout.php`, CSS in `assets/app.css`.

## Checklisten

- Seite **Checklisten** im Menü (alle). Pro Standort aus „QR-Stempeln“ je eine Liste für Früh- und Spätdienst.
- **Abhaken:** nur am Standort, an dem man per QR eingestempelt ist, oder bis 5 Min. nach einem frischen Scan. Ein Tipp = erledigt, gespeichert mit Person und Uhrzeit. Eigene Haken lassen sich am selben Tag zurücknehmen (steht im Änderungsprotokoll). Administratoren dürfen überall abhaken.
- **Betriebstag** wechselt um 5:00 Uhr: Schließen nach Mitternacht zählt noch zum Vortag. Es gibt keinen nächtlichen Reset, jeder Tag beginnt leer.
- **Pflege (Admins):** unten auf der Seite „Punkte bearbeiten“, ein Punkt pro Zeile, Reihenfolge = Zeilenfolge. Gelöschte Punkte werden ausgeblendet, das Protokoll bleibt.
- **Auswertung (Admins):** „Letzte 14 Tage“ mit erledigt/gesamt je Dienst, Tag antippen für das Protokoll (wer, wann, was offen blieb).
- **Tablet-Anzeige:** geheimer Link je Standort unter „Anzeige fürs Tablet“, als Home-Assistant-Webseiten-Karte (`type: iframe`) einbinden. Nur Anzeige, lädt jede Minute neu. Ungültig mit „Neuen QR-Schlüssel erzeugen“.
- Übersicht: Hinweis „Checkliste …: n Punkte offen“ im Kasten „Ihr Arbeitstag“.
- Tabellen `checkitems`, `checkmarks` werden bei bestehenden Installationen beim ersten Aufruf automatisch angelegt; Ritzer startet mit den bisherigen Home-Assistant-Punkten. Ältere Backups ohne diese Tabellen lassen sich weiter einspielen.

Code: `web/lib/checklist.php`, `web/assets/check-display.css`, CSS am Ende von `assets/app.css`. Eingriffe: `index.php` (require, Tabellen anlegen, Anzeige-Route, Seitentitel, Parameter), `lib/layout.php` (Menü, Seite, Hinweis), `lib/actions.php`, `lib/schema.php`, `lib/backup.php` (Restore-Prüfung).

## Neue Upstream-Version übernehmen

```bash
git fetch upstream --tags
git checkout wohlbekannt
git rebase vX.Y.Z      # oder: git merge vX.Y.Z
# Konflikte lösen, testen, pushen
git push --force-with-lease origin wohlbekannt
```

## Server (All-Inkl) aktualisieren

Der Server hat einen Klon unter `/www/htdocs/w01bda3d/mastunden-git`. Die Website liegt unter `/www/htdocs/w01bda3d/zeit`.

```bash
cd /www/htdocs/w01bda3d/mastunden-git && git pull
rsync -a --exclude config.php web/ /www/htdocs/w01bda3d/zeit/
```

Vorher in MaStunden ein Backup erstellen (Backup & Wiederherstellung). `config.php` und der private Speicher werden nie überschrieben.
