<?php
declare(strict_types=1);

/** Inhalt (live), Entwurf, Veröffentlichen, Versionen, Sicherung. */

function pex_live(): array {
    return pex_jread('content.json', ['pages' => [], 'tokens' => [], 'replacements' => []]);
}

function pex_draft(): array {
    $d = pex_jread('draft.json', []);
    if (!isset($d['pages'])) {
        $d = pex_live() + ['dirty' => false];
    }
    $d['replacements'] = $d['replacements'] ?? [];
    return $d;
}

function pex_page_index(array $c, string $slug): ?int {
    foreach ($c['pages'] as $i => $p) {
        if (($p['slug'] ?? '') === $slug) {
            return $i;
        }
    }
    return null;
}

function pex_page_path(array $page): string {
    $file = (string)($page['file'] ?? '');
    if ($file === '' || str_contains($file, '..') || !preg_match('/\.html?$/i', $file) || str_starts_with($file, 'admin/') || str_starts_with($file, 'data/')) {
        throw new RuntimeException('Seite ungültig');
    }
    return pex_within(pex_root(), pex_root() . '/' . $file);
}

/** Liste der Änderungen Entwurf gegenüber live. */
function pex_changes(array $draft, array $live): array {
    $out = [];
    $liveFields = [];
    foreach ($live['pages'] as $p) {
        foreach ($p['fields'] as $f) {
            $liveFields[$f['id']] = $f;
        }
    }
    foreach ($draft['pages'] as $p) {
        foreach ($p['fields'] as $f) {
            $l = $liveFields[$f['id']] ?? null;
            if ($l && pex_field_changed($f, $l)) {
                $kind = ($f['type'] ?? '') === 'image' ? 'image' : 'text';
                $out[] = [
                    'page' => $p['title'] ?? $p['slug'], 'slug' => $p['slug'], 'id' => $f['id'], 'kind' => $kind,
                    'label' => $f['label'] ?? '', 'legal' => !empty($f['legal']),
                    'old' => $kind === 'image' ? ($l['src'] ?? '') : ($l['value'] ?? ''),
                    'new' => $kind === 'image' ? ($f['src'] ?? '') : ($f['value'] ?? ''),
                    'old_href' => $l['href'] ?? null, 'new_href' => $f['href'] ?? null,
                ];
            }
        }
    }
    $lt = [];
    foreach ($live['tokens'] ?? [] as $t) {
        $lt[$t['key']] = $t['value'];
    }
    foreach ($draft['tokens'] ?? [] as $t) {
        if (isset($lt[$t['key']]) && strcasecmp($lt[$t['key']], $t['value']) !== 0) {
            $out[] = ['page' => 'Farben', 'slug' => '', 'id' => $t['key'], 'kind' => 'color', 'label' => $t['label'] ?? $t['key'],
                'legal' => false, 'old' => $lt[$t['key']], 'new' => $t['value'], 'old_href' => null, 'new_href' => null];
        }
    }
    return $out;
}

function pex_write_draft(array $draft, array $live): void {
    $draft['dirty'] = count(pex_changes($draft, $live)) > 0;
    $draft['updated'] = gmdate('c');
    pex_jwrite('draft.json', $draft);
}

/** Entwurf einer Seite als HTML (für Vorschau) – wendet nur Änderungen auf den Live-Text an. */
function pex_render_page(array $draft, array $live, string $slug, ?string &$warn = null): string {
    $di = pex_page_index($draft, $slug);
    $li = pex_page_index($live, $slug);
    if ($di === null || $li === null) {
        throw new RuntimeException('Seite nicht gefunden');
    }
    $html = (string)file_get_contents(pex_page_path($live['pages'][$li]));
    $liveFields = [];
    foreach ($live['pages'][$li]['fields'] as $f) {
        $liveFields[$f['id']] = $f;
    }
    $depth = substr_count((string)$live['pages'][$li]['file'], '/');
    $miss = 0;
    foreach ($draft['pages'][$di]['fields'] as $f) {
        $l = $liveFields[$f['id']] ?? null;
        if (!$l || !pex_field_changed($f, $l)) {
            continue;
        }
        $f['depth'] = $depth;
        [$html, $ok] = pex_apply_field($html, $f, $l);
        $miss += $ok ? 0 : 1;
    }
    $html = pex_apply_replacements_jsonld($html, $draft['replacements'] ?? []);
    $html = pex_csp_refresh($html);
    $warn = $miss ? "$miss Änderung(en) konnten nicht eingesetzt werden." : null;
    return $html;
}

/* ---------- Versionen ---------- */

function pex_versions_dir(): string {
    $d = pex_data() . '/versions';
    if (!is_dir($d)) {
        mkdir($d, 0700, true);
    }
    return $d;
}

function pex_snapshot(string $action, string $note = ''): string {
    $id = gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $dir = pex_versions_dir() . '/' . $id;
    mkdir($dir, 0700, true);
    $live = pex_live();
    copy(pex_data_file('content.json.php'), $dir . '/content.json.php');
    $css = pex_root() . '/assets/css/pex-overrides.css';
    if (is_file($css)) {
        copy($css, $dir . '/pex-overrides.css');
    }
    $files = [];
    foreach ($live['pages'] as $p) {
        $path = pex_page_path($p);
        if (is_file($path)) {
            $safe = 'page-' . str_replace('/', '__', (string)$p['file']);
            copy($path, $dir . '/' . $safe);
            $files[] = $p['file'];
        }
    }
    file_put_contents($dir . '/meta.json', json_encode(['ts' => gmdate('c'), 'action' => $action, 'note' => $note, 'files' => $files], JSON_UNESCAPED_UNICODE));
    $keep = max(5, (int)(pex_config()['keep_versions'] ?? 40));
    $all = glob(pex_versions_dir() . '/*', GLOB_ONLYDIR) ?: [];
    sort($all);
    while (count($all) > $keep) {
        pex_rmdir(array_shift($all));
    }
    return $id;
}

function pex_rmdir(string $dir): void {
    $dir = pex_within(pex_versions_dir(), $dir);
    foreach (glob($dir . '/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($dir);
}

function pex_versions(): array {
    $dirs = glob(pex_versions_dir() . '/*', GLOB_ONLYDIR) ?: [];
    rsort($dirs);
    $out = [];
    foreach ($dirs as $d) {
        $m = json_decode((string)@file_get_contents($d . '/meta.json'), true) ?: [];
        $out[] = ['id' => basename($d), 'ts' => $m['ts'] ?? '', 'action' => $m['action'] ?? '', 'note' => $m['note'] ?? ''];
    }
    return $out;
}

function pex_restore_version(string $id, string $user): void {
    if (!preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{6}$/', $id)) {
        throw new RuntimeException('Version ungültig');
    }
    $dir = pex_within(pex_versions_dir(), pex_versions_dir() . '/' . $id);
    if (!is_file($dir . '/content.json.php')) {
        throw new RuntimeException('Version nicht vollständig');
    }
    $lock = pex_lock();
    try {
        pex_snapshot('vor-wiederherstellen', 'Stand vor dem Wiederherstellen von ' . $id);
        $content = json_decode(substr((string)file_get_contents($dir . '/content.json.php'), strlen(PEX_GUARD)), true);
        if (!is_array($content) || !isset($content['pages'])) {
            throw new RuntimeException('Version beschädigt');
        }
        foreach ($content['pages'] as $p) {
            $src = $dir . '/page-' . str_replace('/', '__', (string)$p['file']);
            if (is_file($src)) {
                pex_atomic_write(pex_page_path($p), (string)file_get_contents($src));
            }
        }
        if (is_file($dir . '/pex-overrides.css')) {
            pex_atomic_write(pex_root() . '/assets/css/pex-overrides.css', (string)file_get_contents($dir . '/pex-overrides.css'));
        }
        pex_jwrite('content.json', $content);
        pex_jwrite('draft.json', $content + ['dirty' => false]);
        pex_audit($user, 'restore', ['version' => $id]);
    } finally {
        pex_unlock($lock);
    }
}

/* ---------- Veröffentlichen ---------- */

function pex_publish(string $user): array {
    $lock = pex_lock();
    try {
        $draft = pex_draft();
        $live = pex_live();
        $changes = pex_changes($draft, $live);
        if (!$changes && empty($draft['replacements'])) {
            return ['changes' => 0, 'warnings' => ['Es gibt nichts zu veröffentlichen.']];
        }
        $snap = pex_snapshot('publish', count($changes) . ' Änderung(en)');
        $warnings = [];
        foreach ($draft['pages'] as $di => $dp) {
            $li = pex_page_index($live, (string)$dp['slug']);
            if ($li === null) {
                continue;
            }
            $path = pex_page_path($live['pages'][$li]);
            $html = (string)file_get_contents($path);
            $orig = $html;
            $liveFields = [];
            foreach ($live['pages'][$li]['fields'] as $f) {
                $liveFields[$f['id']] = $f;
            }
            $depth = substr_count((string)$live['pages'][$li]['file'], '/');
            foreach ($dp['fields'] as $f) {
                $l = $liveFields[$f['id']] ?? null;
                if (!$l || !pex_field_changed($f, $l)) {
                    continue;
                }
                $f['depth'] = $depth;
                [$html, $ok] = pex_apply_field($html, $f, $l);
                if (!$ok) {
                    $warnings[] = 'Nicht eingesetzt: „' . mb_substr((string)($f['label'] ?? $f['id']), 0, 40) . '“ auf ' . ($dp['title'] ?? $dp['slug']);
                }
            }
            $html = pex_apply_replacements_jsonld($html, $draft['replacements'] ?? []);
            $html = pex_csp_refresh($html);
            if ($html !== $orig) {
                pex_atomic_write($path, $html);
            }
        }
        pex_atomic_write(pex_root() . '/assets/css/pex-overrides.css', pex_overrides_css($draft['tokens'] ?? []));
        $newLive = $draft;
        $newLive['replacements'] = [];
        unset($newLive['dirty'], $newLive['updated']);
        pex_jwrite('content.json', $newLive);
        pex_jwrite('draft.json', $newLive + ['dirty' => false]);
        $legal = array_values(array_filter($changes, fn($c) => $c['legal']));
        pex_audit($user, 'publish', [
            'version' => $snap, 'count' => count($changes),
            'legal' => array_map(fn($c) => ['page' => $c['page'], 'label' => $c['label'], 'old' => mb_substr((string)$c['old'], 0, 300), 'new' => mb_substr((string)$c['new'], 0, 300)], $legal),
        ], (bool)$legal);
        return ['changes' => count($changes), 'warnings' => $warnings, 'version' => $snap];
    } finally {
        pex_unlock($lock);
    }
}

function pex_discard(string $user): void {
    $lock = pex_lock();
    try {
        $live = pex_live();
        pex_jwrite('draft.json', $live + ['dirty' => false]);
        pex_audit($user, 'discard');
    } finally {
        pex_unlock($lock);
    }
}

/* ---------- Kontaktdaten überall ersetzen ---------- */

function pex_contacts(array $draft): array {
    $map = [];
    $add = function (string $href, string $text) use (&$map) {
        $kind = str_starts_with(strtolower($href), 'tel:') ? 'tel' : (str_starts_with(strtolower($href), 'mailto:') ? 'mail' : '');
        if ($kind === '') {
            return;
        }
        $key = strtolower($href);
        $map[$key] ??= ['kind' => $kind, 'href' => $href, 'texts' => [], 'count' => 0];
        $map[$key]['count']++;
        $t = trim(html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8'));
        if ($t !== '' && !in_array($t, $map[$key]['texts'], true)) {
            $map[$key]['texts'][] = $t;
        }
    };
    foreach ($draft['pages'] as $p) {
        foreach ($p['fields'] as $f) {
            if (($f['type'] ?? '') === 'link' && !empty($f['href'])) {
                $add((string)$f['href'], (string)($f['value'] ?? ''));
            }
            if (in_array($f['type'] ?? '', ['html'], true) && preg_match_all('#<a\b[^>]*\shref="((?:tel|mailto):[^"]+)"[^>]*>(.*?)</a>#is', (string)$f['value'], $mm, PREG_SET_ORDER)) {
                foreach ($mm as $m) {
                    $add(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'), $m[2]);
                }
            }
        }
    }
    return array_values($map);
}

/** Erste Spalte: gesuchte Zeichenkette, zweite: neue. Wirkt auf alle Felder des Entwurfs. */
function pex_replace_everywhere(array &$draft, array $pairs): int {
    $n = 0;
    foreach ($draft['pages'] as $pi => $p) {
        foreach ($p['fields'] as $fi => $f) {
            foreach (['value', 'href', 'alt'] as $k) {
                if (!isset($f[$k]) || !is_string($f[$k])) {
                    continue;
                }
                $v = $f[$k];
                foreach ($pairs as [$old, $new]) {
                    if ($old !== '' && str_contains($v, $old)) {
                        $v = str_replace($old, $new, $v);
                    }
                }
                if ($v !== $f[$k]) {
                    $draft['pages'][$pi]['fields'][$fi][$k] = $v;
                    $n++;
                }
            }
        }
    }
    foreach ($pairs as $pr) {
        $draft['replacements'][] = $pr;
    }
    return $n;
}

/* ---------- Sicherung als ZIP ---------- */

function pex_backup_zip(): string {
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('ZIP wird auf diesem Webspace nicht unterstützt.');
    }
    $tmp = tempnam(sys_get_temp_dir(), 'pexbk');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('ZIP konnte nicht erstellt werden.');
    }
    $live = pex_live();
    foreach ($live['pages'] as $p) {
        $path = pex_page_path($p);
        if (is_file($path)) {
            $zip->addFile($path, 'seite/' . $p['file']);
        }
    }
    $zip->addFile(pex_data_file('content.json.php'), 'daten/content.json.php');
    $css = pex_root() . '/assets/css/pex-overrides.css';
    if (is_file($css)) {
        $zip->addFile($css, 'seite/assets/css/pex-overrides.css');
    }
    foreach (glob(pex_root() . '/media/pex/*') ?: [] as $f) {
        if (is_file($f) && preg_match('/\.(webp|jpg|png)$/', $f)) {
            $zip->addFile($f, 'seite/media/pex/' . basename($f));
        }
    }
    $zip->addFromString('LIES-MICH.txt', "Sicherung von " . pex_firma() . " vom " . date('d.m.Y H:i') . "\nEnthält Texte, Seiten und Ihre hochgeladenen Bilder (ohne Passwörter).\nWiederherstellung: Wenden Sie sich an PROJEKT EX oder spielen Sie den Ordner „seite“ per FTP zurück.\n");
    $zip->close();
    return $tmp;
}
