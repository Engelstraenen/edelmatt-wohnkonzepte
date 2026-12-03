<?php
declare(strict_types=1);
require __DIR__ . '/core.php';
require __DIR__ . '/html.php';
require __DIR__ . '/store.php';
require __DIR__ . '/media.php';

pex_boot();
$user = pex_user();
if (!$user) {
    pex_fail(401, 'Bitte neu anmelden.');
}
$a = (string)($_GET['a'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'POST') {
    pex_require_csrf(true);
}

function out(array $d): void {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true] + $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function body(): array {
    $raw = file_get_contents('php://input');
    $d = json_decode($raw ?: '', true);
    return is_array($d) ? $d : [];
}

function find_idx(array $draft, string $id): ?array {
    foreach ($draft['pages'] as $pi => $p) {
        foreach ($p['fields'] as $fi => $f) {
            if (($f['id'] ?? '') === $id) {
                return [$pi, $fi];
            }
        }
    }
    return null;
}

function clean_text(string $s, int $max = 20000): string {
    $s = str_replace("\0", '', $s);
    $s = preg_replace('/[\x01-\x08\x0b\x0c\x0e-\x1f\x7f]/', '', $s) ?? $s;
    return mb_strlen($s) > $max ? mb_substr($s, 0, $max) : $s;
}

try {
    $live = pex_live();
    switch ($a) {
        case 'state': {
            $draft = pex_draft();
            $pages = array_map(fn($p) => ['slug' => $p['slug'], 'title' => $p['title'], 'legal' => !empty($p['legal']), 'n' => count($p['fields'])], $draft['pages']);
            out([
                'firma' => pex_firma(), 'user' => $user['name'], 'csrf' => pex_csrf(), 'base' => pex_base_path(), 'pages' => $pages,
                'changes' => count(pex_changes($draft, $live)), 'tokens' => $draft['tokens'] ?? [],
                'contacts' => pex_contacts($draft), 'versions' => count(pex_versions()),
                'caps' => ['gd' => function_exists('imagecreatetruecolor') && function_exists('imagewebp'), 'zip' => class_exists('ZipArchive'),
                    'max_upload' => (int)(pex_config()['upload_max_bytes'] ?? 0), 'php_limit' => ini_get('upload_max_filesize')],
                'email' => (string)($user['email'] ?? ''), 'v' => PEX_VERSION,
            ]);
        }
        case 'page': {
            $draft = pex_draft();
            $slug = (string)($_GET['slug'] ?? '');
            $di = pex_page_index($draft, $slug);
            $li = pex_page_index($live, $slug);
            if ($di === null || $li === null) {
                pex_fail(404, 'Seite nicht gefunden');
            }
            $lf = [];
            foreach ($live['pages'][$li]['fields'] as $f) {
                $lf[$f['id']] = $f;
            }
            $fields = [];
            foreach ($draft['pages'][$di]['fields'] as $f) {
                $l = $lf[$f['id']] ?? [];
                $f['changed'] = $l ? pex_field_changed($f, $l) : false;
                $f['live'] = ['value' => $l['value'] ?? null, 'href' => $l['href'] ?? null, 'alt' => $l['alt'] ?? null, 'src' => $l['src'] ?? null];
                $fields[] = $f;
            }
            out(['slug' => $slug, 'title' => $draft['pages'][$di]['title'], 'legal' => !empty($draft['pages'][$di]['legal']), 'fields' => $fields]);
        }
        case 'save': {
            $in = body();
            $lock = pex_lock();
            try {
                $draft = pex_draft();
                foreach ((array)($in['changes'] ?? []) as $id => $ch) {
                    $ix = find_idx($draft, (string)$id);
                    if ($ix === null || !is_array($ch)) {
                        continue;
                    }
                    $f = &$draft['pages'][$ix[0]]['fields'][$ix[1]];
                    $type = $f['type'] ?? 'text';
                    if (isset($ch['value']) && is_string($ch['value']) && $type !== 'image') {
                        $v = clean_text($ch['value'], $type === 'textarea' || $type === 'html' ? 20000 : 3000);
                        if ($type === 'html' || !empty($f['html'])) {
                            $v = pex_sanitize_inline($v);
                        } elseif (!in_array($type, ['textarea'], true) && ($f['tag'] ?? '') !== 'meta') {
                            $v = str_replace(["\r\n", "\r"], "\n", $v);
                        }
                        if (in_array($f['tag'] ?? '', ['title', 'meta'], true)) {
                            $v = trim(preg_replace('/\s+/', ' ', $v) ?? $v);
                        }
                        $f['value'] = $v;
                    }
                    if (isset($ch['href']) && is_string($ch['href']) && !empty($f['href_edit'])) {
                        $h = trim($ch['href']);
                        if ($h !== '' && pex_href_ok($h)) {
                            $f['href'] = $h;
                        }
                    }
                    if (isset($ch['alt']) && is_string($ch['alt']) && ($type === 'image')) {
                        $f['alt'] = clean_text($ch['alt'], 250);
                    }
                    if (($ch['reset_image'] ?? false) === true && $type === 'image') {
                        $f['src'] = $f['orig_src'] ?? $f['src'];
                    }
                    unset($f);
                }
                foreach ((array)($in['tokens'] ?? []) as $key => $val) {
                    if (!is_string($val) || !pex_color_ok($val)) {
                        continue;
                    }
                    foreach ($draft['tokens'] as $ti => $t) {
                        if ($t['key'] === $key) {
                            $draft['tokens'][$ti]['value'] = $val;
                        }
                    }
                }
                pex_write_draft($draft, $live);
                out(['changes' => count(pex_changes($draft, $live))]);
            } finally {
                pex_unlock($lock);
            }
        }
        case 'upload': {
            $id = (string)($_POST['field'] ?? '');
            $lock = pex_lock();
            try {
                $draft = pex_draft();
                $ix = find_idx($draft, $id);
                if ($ix === null || ($draft['pages'][$ix[0]]['fields'][$ix[1]]['type'] ?? '') !== 'image') {
                    pex_fail(400, 'Bildfeld nicht gefunden');
                }
                $f = &$draft['pages'][$ix[0]]['fields'][$ix[1]];
                if (empty($_FILES['file'])) {
                    pex_fail(400, 'Keine Datei empfangen (eventuell zu groß für den Server: ' . ini_get('upload_max_filesize') . ').');
                }
                $res = pex_process_upload($_FILES['file'], $f, ($_POST['crop'] ?? '1') !== '0');
                $f['src'] = $res['src'];
                pex_write_draft($draft, $live);
                pex_audit($user['name'], 'upload', ['src' => $res['src'], 'bytes' => $res['bytes']]);
                out(['src' => $res['src'], 'url' => pex_base_path() . '/' . $res['src'], 'w' => $res['w'], 'h' => $res['h'], 'bytes' => $res['bytes'],
                    'orig_bytes' => $res['orig_bytes'], 'hints' => $res['hints'], 'changes' => count(pex_changes($draft, $live))]);
            } finally {
                pex_unlock($lock);
            }
        }
        case 'contact': {
            $in = body();
            $oldHref = (string)($in['href'] ?? '');
            $new = trim((string)($in['value'] ?? ''));
            $lock = pex_lock();
            try {
                $draft = pex_draft();
                $match = null;
                foreach (pex_contacts($draft) as $c) {
                    if (strtolower($c['href']) === strtolower($oldHref)) {
                        $match = $c;
                    }
                }
                if (!$match) {
                    pex_fail(400, 'Eintrag nicht gefunden');
                }
                $pairs = [];
                if ($match['kind'] === 'tel') {
                    $newHref = pex_tel_href($new);
                    if (!$newHref) {
                        pex_fail(400, 'Das sieht nicht wie eine Telefonnummer aus.');
                    }
                    $pairs[] = [$match['href'], $newHref];
                    $pairs[] = [substr($match['href'], 4), substr($newHref, 4)];
                    foreach ($match['texts'] as $t) {
                        if (mb_strlen($t) >= 5) {
                            $pairs[] = [$t, $new];
                        }
                    }
                } else {
                    if (!filter_var($new, FILTER_VALIDATE_EMAIL) || strlen($new) > 120) {
                        pex_fail(400, 'Das sieht nicht wie eine E-Mail-Adresse aus.');
                    }
                    $oldMail = explode('?', substr($match['href'], 7))[0];
                    $pairs[] = [$oldMail, $new];
                }
                $n = pex_replace_everywhere($draft, $pairs);
                pex_write_draft($draft, $live);
                pex_audit($user['name'], 'contact', ['kind' => $match['kind'], 'fields' => $n]);
                out(['replaced' => $n, 'changes' => count(pex_changes($draft, $live)), 'contacts' => pex_contacts($draft)]);
            } finally {
                pex_unlock($lock);
            }
        }
        case 'diff': {
            out(['changes' => pex_changes(pex_draft(), $live)]);
        }
        case 'publish': {
            if (empty($user['pw_changed'])) {
                pex_fail(403, 'Bitte legen Sie zuerst unter „Mehr“ ein eigenes Passwort fest.');
            }
            $r = pex_publish($user['name']);
            out($r);
        }
        case 'discard': {
            pex_discard($user['name']);
            out([]);
        }
        case 'versions': {
            out(['versions' => pex_versions()]);
        }
        case 'restore': {
            if (empty($user['pw_changed'])) {
                pex_fail(403, 'Bitte legen Sie zuerst unter „Mehr“ ein eigenes Passwort fest.');
            }
            $in = body();
            $id = (string)($in['id'] ?? '');
            if ($id === 'latest') {
                $v = pex_versions();
                if (!$v) {
                    pex_fail(400, 'Es gibt noch nichts, was rückgängig gemacht werden könnte.');
                }
                $id = $v[0]['id'];
            }
            pex_restore_version($id, $user['name']);
            out(['restored' => $id]);
        }
        case 'audit': {
            out(['log' => pex_audit_read(60)]);
        }
        case 'password': {
            $in = body();
            if (pex_guard_locked('pw')) {
                pex_fail(429, 'Zu viele Versuche. Bitte später erneut.');
            }
            if (!password_verify((string)($in['current'] ?? ''), (string)$user['password_hash'])) {
                pex_guard_fail('pw');
                pex_fail(400, 'Das aktuelle Passwort stimmt nicht.');
            }
            $new = (string)($in['new'] ?? '');
            $prob = pex_password_problem($new, (string)$user['name']);
            if ($prob) {
                pex_fail(400, $prob);
            }
            $user['password_hash'] = password_hash($new, PASSWORD_DEFAULT);
            $user['pw_changed'] = gmdate('c');
            if (isset($in['email']) && is_string($in['email'])) {
                $em = trim($in['email']);
                $user['email'] = ($em === '' || filter_var($em, FILTER_VALIDATE_EMAIL)) ? $em : ($user['email'] ?? '');
            }
            pex_save_user($user);
            pex_guard_ok('pw');
            pex_audit($user['name'], 'password_change');
            out([]);
        }
        case 'email': {
            $in = body();
            $em = trim((string)($in['email'] ?? ''));
            if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) {
                pex_fail(400, 'Das sieht nicht wie eine E-Mail-Adresse aus.');
            }
            if (!password_verify((string)($in['current'] ?? ''), (string)$user['password_hash'])) {
                pex_fail(400, 'Das aktuelle Passwort stimmt nicht.');
            }
            $user['email'] = $em;
            pex_save_user($user);
            pex_audit($user['name'], 'email_change');
            out([]);
        }
        case 'backup': {
            if ($method !== 'GET') {
                pex_fail(405, 'GET erforderlich');
            }
            $tmp = pex_backup_zip();
            pex_audit($user['name'], 'backup');
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="sicherung-' . date('Y-m-d') . '.zip"');
            header('Content-Length: ' . filesize($tmp));
            readfile($tmp);
            @unlink($tmp);
            exit;
        }
        default:
            pex_fail(404, 'Unbekannte Anfrage');
    }
} catch (Throwable $e) {
    pex_fail(400, $e->getMessage());
}
