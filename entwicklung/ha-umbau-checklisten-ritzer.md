# Umbau Home Assistant Ritzer: Checklisten → MaStunden

**Erledigt am 06.12.2026:** Ansicht „Checklisten“ ist eine Panel-Ansicht mit der Tablet-Anzeige (iframe, `aspect_ratio: 62%`). Die 4 Automationen, das Skript und die 11 Helfer sind gelöscht, und das Dashboard hat keine verwaisten Verweise. `PIN-Liste.md` bleibt auf Wunsch in der Nextcloud.

Ziel: Die Checklisten in Home Assistant (Schalter, PIN-Tastatur, Automationen) werden abgebaut. Abgehakt wird nur noch am Handy in MaStunden. Am Tablet zeigt eine Webseiten-Karte den Stand an.

## Voraussetzungen

- MaStunden auf dem Server aktualisiert (Menüpunkt „Checklisten“ sichtbar).
- Link aus MaStunden → Checklisten → das Ritzer → „Anzeige fürs Tablet“ (`https://zeit.wohlbekannt.at/index.php?check_display=ritzer&k=…`).
- Home-Assistant-Zugang in der Claude-Sitzung verbunden.

## Bestand in Home Assistant (Stand 07.11.2026)

**Dashboard:** `ritzer-steuerzentrale`, Ansicht „Checklisten“ (Pfad `checklisten`) mit PIN-Ziffernfeld, Anzeige „angemeldet als …“ und den beiden Listen.

**Automationen:**
- „Checkliste Ritzer – PIN prüfen“ (`automation.checkliste_ritzer_pin_prufen`, enthält die PINs)
- „Checkliste Ritzer – automatisch abmelden“
- „Checkliste Ritzer – Punkt abgehakt“
- „Checklisten Ritzer – täglicher Reset“ (03:00)

**Skript:** `script.checkliste_pin_taste` („Checkliste – PIN-Taste“), ggf. weitere „Checkliste …“-Skripte

**Helfer:**
- `input_boolean.fruhdienst_tische_auf_sauberkeit_prufen`
- `input_boolean.fruhdienst_toiletten_checken`
- `input_boolean.fruhdienst_vitrine_einraumen`
- `input_boolean.spatdienst_kuhlvitrine_desinfizieren`
- `input_boolean.spatdienst_schankreinigung`
- `input_boolean.spatdienst_kaffeemaschine_reinigen`
- `input_boolean.spatdienst_glaserspuler_regenerieren_bei_bedarf`
- `input_boolean.spatdienst_tagesabschluss`
- `input_text.checkliste_pin`, `input_text.checkliste_pin_eingabe`, `input_text.checkliste_angemeldet`

**Nextcloud:** `Personal/xx_Intern/PIN-Liste.md` (wird nur von dieser HA-Lösung genutzt)

## Ablauf

1. **Bestand prüfen:** Dashboard-Konfiguration lesen und als JSON sichern. Alle Automationen, Skripte und Helfer mit „checkliste“ suchen und mit der Liste oben abgleichen. Abweichungen melden, nichts Unbekanntes löschen.
2. **Dashboard:** Inhalt der Ansicht „Checklisten“ ersetzen durch eine Karte
   ```yaml
   type: iframe
   url: <Tablet-Link aus MaStunden>
   aspect_ratio: 75%
   ```
   Ansicht als Abschnitt in voller Breite (`max_columns: 1`). QR-Karte zum Stempeln bleibt unverändert.
3. **Bestätigen lassen,** dann löschen: die 4 Automationen, das Skript bzw. die Skripte, die 11 Helfer.
4. **Prüfen:** Dashboard lädt ohne „Entität nicht verfügbar“, keine verwaisten Verweise (Konfiguration nach `checkliste` durchsuchen), Anzeige zeigt heutigen Stand.
5. **Nextcloud:** `PIN-Liste.md` nach Bestätigung löschen.

Die Logbuch-Einträge der alten Häkchen bleiben in Home Assistant, bis die Recorder-Aufbewahrung sie entfernt.
