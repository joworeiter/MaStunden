<?php
declare(strict_types=1);
/*
 * wohlbekannt-Erweiterung: Checklisten je Standort für Früh- und Spätdienst.
 * Mitarbeiter haken am Handy ab, sobald sie am Standort per QR eingestempelt sind (oder einen frischen Scan haben).
 * Jeder Haken wird mit Person und Uhrzeit gespeichert; offene Punkte ergeben sich aus fehlenden Haken.
 * Der Betriebstag wechselt um CHECK_DAY_START Uhr, damit Schließen nach Mitternacht noch zum Vortag zählt.
 * Administratoren pflegen die Punkte auf der Seite „Checklisten“ und sehen dort das Protokoll.
 */
const CHECK_DAY_START = 5;
const CHECK_SHIFTS = ['frueh' => 'Frühdienst', 'spaet' => 'Spätdienst'];

/** Tabellen bei bestehenden Installationen nachträglich anlegen (einmalig, außerhalb einer Transaktion). */
function checklist_ensure(): void {
    if (setting('checklist_schema') === '1') return;
    foreach (['checkitems', 'checkmarks'] as $name) {
        q('CREATE TABLE IF NOT EXISTS ' . table($name) . ' (' . schema()[$name] . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }
    if (!rows('checkitems', '1', [], 'LIMIT 1') && isset(qr_locations()['ritzer'])) {
        // Bisherige Punkte aus Home Assistant (Ritzer) übernehmen
        $defaults = ['frueh' => ['Tische auf Sauberkeit prüfen', 'Toiletten checken', 'Vitrine einräumen'],
                     'spaet' => ['Kühlvitrine desinfizieren', 'Schankreinigung', 'Kaffeemaschine reinigen', 'Gläserspüler regenerieren (bei Bedarf)', 'Tagesabschluss']];
        foreach ($defaults as $shift => $titles) foreach ($titles as $i => $t)
            insert('checkitems', ['location' => 'ritzer', 'shift' => $shift, 'title' => $t, 'sort' => $i, 'active' => 1, 'created_at' => now()]);
    }
    set_setting('checklist_schema', '1');
}

/** Betriebstag: vor CHECK_DAY_START Uhr zählt noch der Vortag. */
function checklist_day(): string {
    $n = new DateTimeImmutable('now', tz());
    return ((int)$n->format('G') < CHECK_DAY_START ? $n->modify('-1 day') : $n)->format('Y-m-d');
}

function checklist_items(string $loc, string $shift): array {
    return rows('checkitems', 'location=? AND shift=? AND active=1', [$loc, $shift], 'ORDER BY sort, id');
}

/** Haken eines Tages je Punkt, mit Vorname des Mitarbeiters. */
function checklist_marks(string $day): array {
    $out = [];
    foreach (q('SELECT m.*, u.name FROM ' . table('checkmarks') . ' m LEFT JOIN ' . table('users') . ' u ON u.id=m.user_id WHERE m.day=?', [$day])->fetchAll() as $m)
        $out[(int)$m['item_id']] = $m;
    return $out;
}

function checklist_first_name(?string $name): string { return explode(' ', trim((string)$name))[0] ?: '–'; }

/** Standort, an dem die angemeldete Person gerade arbeitet: frischer QR-Scan oder laufender Arbeitsblock mit QR-Vermerk. */
function checklist_location(): ?string {
    if (!user()) return null;
    if ($loc = qr_valid_scan()) return $loc;
    $e = one('entries', 'user_id=? AND end_at IS NULL', [(int)user()['id']]);
    if ($e && preg_match('/Kommen per QR: ([^()·]{1,80}) \(\d{2}:\d{2}\)/u', (string)$e['note'], $m)) {
        $loc = array_search(trim($m[1]), qr_locations(), true);
        return $loc === false ? null : (string)$loc;
    }
    return null;
}

function checklist_can_check(string $loc): bool {
    if (admin() || !qr_enabled()) return true;
    return checklist_location() === $loc;
}

function checklist_loc_param(): string {
    $locs = qr_locations();
    $loc = (string)($_POST['loc'] ?? $_GET['loc'] ?? '');
    if (!isset($locs[$loc])) $loc = checklist_location() ?? (string)array_key_first($locs);
    return $loc;
}

function checklist_action(string $a): void {
    if ($a === 'checklist_items') { checklist_items_action(); return; }
    $item = one('checkitems', 'id=? AND active=1', [(int)post('item_id')]);
    if (!$item) fail('Checklisten-Punkt nicht gefunden.');
    $day = checklist_day();
    if ($a === 'checklist_check') {
        if (!checklist_can_check($item['location'])) fail('Zum Abhaken bitte am Standort per QR-Code einstempeln oder den QR-Code im Lokal scannen.');
        $done = one('checkmarks', 'day=? AND item_id=?', [$day, (int)$item['id']]);
        if ($done) fail('Bereits erledigt von ' . checklist_first_name(one('users', 'id=?', [(int)$done['user_id']])['name'] ?? '') . ' um ' . local_time($done['checked_at'], 'H:i') . '.');
        insert('checkmarks', ['day' => $day, 'item_id' => (int)$item['id'], 'user_id' => (int)user()['id'], 'checked_at' => now()]);
        flash('✓ ' . $item['title']);
        return;
    }
    if ($a === 'checklist_undo') {
        $mark = one('checkmarks', 'day=? AND item_id=?', [$day, (int)$item['id']]);
        if (!$mark) fail('Dieser Punkt ist nicht abgehakt.');
        if (!admin() && (int)$mark['user_id'] !== (int)user()['id']) fail('Nur eigene Haken können zurückgenommen werden.');
        q('DELETE FROM ' . table('checkmarks') . ' WHERE id=?', [(int)$mark['id']]);
        audit('checklist_undo', 'checkmarks', (int)$mark['id'], $mark + ['title' => $item['title']], null, 'Haken zurückgenommen');
        flash('Haken bei „' . $item['title'] . '“ zurückgenommen.');
        return;
    }
    fail('Unbekannte Aktion.');
}

/** Punkte je Standort und Dienst pflegen: eine Zeile pro Punkt, Reihenfolge = Zeilenfolge. */
function checklist_items_action(): void {
    require_admin();
    $loc = checklist_loc_param();
    $before = $after = [];
    foreach (CHECK_SHIFTS as $shift => $label) {
        $lines = [];
        foreach (preg_split('/\R/', (string)($_POST['items_' . $shift] ?? '')) as $line) {
            $line = trim(preg_replace('/^[-•*☐✓]\s*/u', '', trim($line)));
            if ($line === '') continue;
            if (mb_strlen($line) > 150) fail('Ein Punkt darf höchstens 150 Zeichen lang sein.');
            if (!in_array($line, $lines, true)) $lines[] = $line;
        }
        if (count($lines) > 40) fail('Höchstens 40 Punkte je Dienst.');
        $before[$shift] = array_column(checklist_items($loc, $shift), 'title');
        $existing = rows('checkitems', 'location=? AND shift=?', [$loc, $shift], 'ORDER BY active DESC, id DESC');
        $byTitle = [];
        foreach ($existing as $e) $byTitle[$e['title']] ??= $e;
        $keep = [];
        foreach ($lines as $i => $title) {
            if (isset($byTitle[$title])) { update('checkitems', (int)$byTitle[$title]['id'], ['active' => 1, 'sort' => $i]); $keep[] = (int)$byTitle[$title]['id']; }
            else $keep[] = insert('checkitems', ['location' => $loc, 'shift' => $shift, 'title' => $title, 'sort' => $i, 'active' => 1, 'created_at' => now()]);
        }
        foreach ($existing as $e) if (!in_array((int)$e['id'], $keep, true) && (int)$e['active'] === 1) update('checkitems', (int)$e['id'], ['active' => 0]);
        $after[$shift] = $lines;
    }
    if (setting('qr_secret') === '') set_setting('qr_secret', bin2hex(random_bytes(32)));
    audit('checklist_items', 'settings', null, ['location' => $loc] + $before, ['location' => $loc] + $after, 'Checklisten-Punkte bearbeitet');
    flash('Checklisten für ' . qr_locations()[$loc] . ' gespeichert.');
}

/** Hinweis im Arbeitstag-Kasten der Übersicht. */
function checklist_dashboard_hint(): string {
    $loc = checklist_location();
    if (!$loc) return '';
    $marks = checklist_marks(checklist_day());
    $open = 0;
    foreach (CHECK_SHIFTS as $shift => $_) foreach (checklist_items($loc, $shift) as $it) if (!isset($marks[(int)$it['id']])) $open++;
    return '<p class="qr-hint' . ($open ? '' : ' ok') . '"><a href="index.php?page=checklist&loc=' . h($loc) . '">Checkliste ' . h(qr_locations()[$loc]) . ': ' . ($open ? $open . ' Punkt' . ($open === 1 ? '' : 'e') . ' offen →' : 'alles erledigt ✓') . '</a></p>';
}

/** Reihenfolge der Dienste: ab 14 Uhr zuerst der Spätdienst. */
function checklist_shift_order(): array {
    return (int)(new DateTimeImmutable('now', tz()))->format('G') >= 14 || (int)(new DateTimeImmutable('now', tz()))->format('G') < CHECK_DAY_START
        ? ['spaet' => CHECK_SHIFTS['spaet'], 'frueh' => CHECK_SHIFTS['frueh']] : CHECK_SHIFTS;
}

function view_checklist(): void {
    $locs = qr_locations();
    $loc = checklist_loc_param();
    $day = checklist_day();
    $can = checklist_can_check($loc);
    $marks = checklist_marks($day);
    $uid = (int)user()['id'];

    if (count($locs) > 1) {
        echo '<nav class="check-tabs">';
        foreach ($locs as $k => $name) echo '<a class="button' . ($k === $loc ? '' : ' secondary') . '" href="index.php?page=checklist&loc=' . h($k) . '">' . h($name) . '</a>';
        echo '</nav>';
    }
    if (!$can) {
        $here = checklist_location();
        echo '<p class="qr-hint">' . ($here ? 'Sie sind gerade in ' . h($locs[$here]) . ' eingestempelt. Hier nur ansehen.' : 'Zum Abhaken am Standort per QR-Code einstempeln oder den QR-Code im Lokal scannen.') . '</p>';
    }
    echo '<p class="muted">Betriebstag ' . h((new DateTimeImmutable($day))->format('d.m.Y')) . ' · Wechsel um ' . CHECK_DAY_START . ':00 Uhr</p>';

    $any = false;
    foreach (checklist_shift_order() as $shift => $label) {
        $items = checklist_items($loc, $shift);
        if (!$items) continue;
        $any = true;
        $done = count(array_filter($items, fn($i) => isset($marks[(int)$i['id']])));
        echo '<section class="card check-card"><div class="section-heading"><h2>' . h($label) . '</h2><span class="badge ' . ($done === count($items) ? 'done' : 'pending') . '">' . $done . ' / ' . count($items) . '</span></div><ul class="check-list">';
        foreach ($items as $it) {
            $m = $marks[(int)$it['id']] ?? null;
            echo '<li class="' . ($m ? 'is-done' : 'is-open') . '">';
            if ($m) {
                echo '<span class="check-title">✓ ' . h($it['title']) . '</span><span class="check-meta">' . h(checklist_first_name($m['name'])) . ' · ' . h(local_time($m['checked_at'], 'H:i')) . '</span>';
                if (admin() || (int)$m['user_id'] === $uid) { form_start('checklist_undo', ['item_id' => $it['id'], 'loc' => $loc]); submit('Rückgängig', 'text-button'); }
            } elseif ($can) {
                form_start('checklist_check', ['item_id' => $it['id'], 'loc' => $loc]); submit('☐ ' . $it['title'], 'check-button');
            } else {
                echo '<span class="check-title">☐ ' . h($it['title']) . '</span><span class="check-meta">offen</span>';
            }
            echo '</li>';
        }
        echo '</ul></section>';
    }
    if (!$any) empty_state('Noch keine Checkliste', admin() ? 'Unten unter „Punkte bearbeiten“ die Punkte für ' . $locs[$loc] . ' anlegen.' : 'Für ' . $locs[$loc] . ' sind noch keine Punkte hinterlegt.');
    if (admin()) checklist_admin_view($loc);
}

function checklist_admin_view(string $loc): void {
    $locs = qr_locations();
    // Protokoll eines Tages
    $date = (string)($_GET['date'] ?? '');
    if ($date !== '') {
        $date = date_ok($date);
        $marks = checklist_marks($date);
        echo '<section class="card"><div class="section-heading"><h2>Protokoll ' . h((new DateTimeImmutable($date))->format('d.m.Y')) . ' · ' . h($locs[$loc]) . '</h2><a class="subtle-link" href="index.php?page=checklist&loc=' . h($loc) . '">schließen</a></div><div class="table-wrap"><table><thead><tr><th>Dienst</th><th>Punkt</th><th>Erledigt von</th><th>Uhrzeit</th></tr></thead><tbody>';
        foreach (CHECK_SHIFTS as $shift => $label) {
            $items = checklist_items($loc, $shift);
            $ids = array_map(fn($i) => (int)$i['id'], $items);
            foreach (rows('checkitems', 'location=? AND shift=? AND active=0', [$loc, $shift]) as $old) if (isset($marks[(int)$old['id']])) $items[] = $old;
            foreach ($items as $it) {
                $m = $marks[(int)$it['id']] ?? null;
                echo '<tr><td>' . h($label) . '</td><td>' . h($it['title']) . '</td>' . ($m ? '<td>' . h($m['name'] ?? '–') . '</td><td>' . h(local_time($m['checked_at'], 'd.m. H:i')) . '</td>' : '<td colspan="2"><span class="badge rejected">offen</span></td>') . '</tr>';
            }
        }
        echo '</tbody></table></div></section>';
    }

    // Übersicht der letzten 14 Betriebstage
    $today = checklist_day();
    $from = (new DateTimeImmutable($today))->modify('-13 days')->format('Y-m-d');
    $items = [];
    foreach (CHECK_SHIFTS as $shift => $_) $items[$shift] = array_map(fn($i) => (int)$i['id'], checklist_items($loc, $shift));
    $counts = [];
    foreach (q('SELECT day, item_id FROM ' . table('checkmarks') . ' WHERE day BETWEEN ? AND ?', [$from, $today])->fetchAll() as $r) $counts[$r['day']][(int)$r['item_id']] = true;
    echo '<section class="card"><h2>Letzte 14 Tage · ' . h($locs[$loc]) . '</h2><p class="muted">Gezählt werden die aktuellen Punkte. Tage ohne einen einzigen Haken sind grau (vermutlich geschlossen). Tag antippen für das Protokoll.</p><div class="table-wrap"><table><thead><tr><th>Tag</th>';
    foreach (CHECK_SHIFTS as $label) echo '<th>' . h($label) . '</th>';
    echo '</tr></thead><tbody>';
    for ($d = new DateTimeImmutable($today); $d->format('Y-m-d') >= $from; $d = $d->modify('-1 day')) {
        $k = $d->format('Y-m-d');
        $dayMarks = $counts[$k] ?? [];
        echo '<tr><td><a href="index.php?page=checklist&loc=' . h($loc) . '&date=' . h($k) . '">' . h(de_weekday($d) . ' ' . $d->format('d.m.')) . '</a></td>';
        foreach (CHECK_SHIFTS as $shift => $_) {
            $n = count($items[$shift]);
            $done = count(array_filter($items[$shift], fn($id) => isset($dayMarks[$id])));
            $cls = !$dayMarks ? '' : ($done === $n ? 'done' : ($k === $today ? 'pending' : 'rejected'));
            echo '<td>' . ($n ? '<span class="badge ' . $cls . '">' . $done . ' / ' . $n . '</span>' : '–') . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div></section>';

    // Punkte bearbeiten
    echo '<details class="card editor"><summary>Punkte bearbeiten · ' . h($locs[$loc]) . '</summary><p class="muted">Ein Punkt pro Zeile, die Reihenfolge der Zeilen gilt auch in der Liste. Gelöschte Zeilen verschwinden aus der Liste, das Protokoll bleibt erhalten. Umbenennen zählt als neuer Punkt.</p>';
    form_start('checklist_items', ['loc' => $loc]);
    foreach (CHECK_SHIFTS as $shift => $label)
        echo '<label>' . h($label) . '<textarea name="items_' . h($shift) . '" rows="7">' . h(implode("\n", array_column(checklist_items($loc, $shift), 'title'))) . '</textarea></label>';
    submit('Checklisten speichern');
    echo '</details>';

    // Anzeige für das Tablet im Lokal
    if (setting('qr_secret') !== '') {
        $link = qr_base_url() . 'index.php?check_display=' . rawurlencode($loc) . '&k=' . checklist_display_key($loc);
        echo '<details class="card"><summary>Anzeige fürs Tablet · ' . h($locs[$loc]) . '</summary><p class="muted">Zeigt den heutigen Stand (erledigt / offen) ohne Anmeldung und lädt sich jede Minute neu. Im Home-Assistant-Dashboard als Webseiten-Karte einbinden. Abhaken geht dort nicht, nur am Handy. Den Link nicht weitergeben; „Neuen QR-Schlüssel erzeugen“ unter Unternehmen macht ihn ungültig.</p><p class="qr-links"><code>' . h($link) . '</code></p></details>';
    }
}

function de_weekday(DateTimeImmutable $d): string { return ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][(int)$d->format('w')]; }

function checklist_display_key(string $loc): string { return substr(hash_hmac('sha256', 'checklist:' . $loc, setting('qr_secret')), 0, 24); }

/** Öffentliche Statusanzeige (Tablet, Home-Assistant-Webseiten-Karte). */
function checklist_display(string $loc, string $key): never {
    if (setting('qr_secret') === '' || !isset(qr_locations()[$loc]) || !hash_equals(checklist_display_key($loc), $key)) { http_response_code(404); exit('Nicht gefunden.'); }
    $day = checklist_day();
    $marks = checklist_marks($day);
    header_remove('X-Frame-Options');
    header("Content-Security-Policy: default-src 'self'; script-src 'none'; style-src 'self'; img-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors *");
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="refresh" content="60">'
        . '<title>Checkliste · ' . h(qr_locations()[$loc]) . '</title><link rel="stylesheet" href="assets/check-display.css?v=1"><link rel="stylesheet" href="index.php?theme=1"></head><body class="check-display"><main>'
        . '<header><h1>Checkliste ' . h(qr_locations()[$loc]) . '</h1><p>' . h(de_weekday(new DateTimeImmutable($day)) . ' ' . (new DateTimeImmutable($day))->format('d.m.Y')) . ' · Abhaken am Handy in MaStunden</p></header><div class="cols">';
    foreach (checklist_shift_order() as $shift => $label) {
        $items = checklist_items($loc, $shift);
        if (!$items) continue;
        $done = count(array_filter($items, fn($i) => isset($marks[(int)$i['id']])));
        echo '<section><h2>' . h($label) . ' <span class="' . ($done === count($items) ? 'all' : '') . '">' . $done . '/' . count($items) . '</span></h2><ul>';
        foreach ($items as $it) {
            $m = $marks[(int)$it['id']] ?? null;
            echo '<li class="' . ($m ? 'done' : 'open') . '"><span>' . ($m ? '✓' : '○') . '</span>' . h($it['title']) . ($m ? '<small>' . h(checklist_first_name($m['name'])) . ' ' . h(local_time($m['checked_at'], 'H:i')) . '</small>' : '') . '</li>';
        }
        echo '</ul></section>';
    }
    echo '</div></main></body></html>';
    exit;
}
