<?php
declare(strict_types=1);

/**
 * pex-backend 1.0 – Kern: Pfade, geschützte JSON-Dateien, Sitzung, Anmeldung, CSRF, Protokoll, Mail.
 * Läuft auf PHP 8.1 bis 8.3, ohne Datenbank und ohne Shell.
 */

const PEX_VERSION = '1.0';
const PEX_GUARD = "<?php http_response_code(404); exit; ?>\n";


/* mbstring ist auf manchen Webspaces nicht aktiv: kleine Ersatzfunktionen */
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $s, ?string $enc = null): int { return (int)preg_match_all('/./su', $s); }
}
if (!function_exists('mb_substr')) {
    function mb_substr(string $s, int $start, ?int $len = null, ?string $enc = null): string {
        $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return implode('', array_slice($chars, $start, $len));
    }
}

function pex_root(): string {
    $r = realpath(dirname(__DIR__));
    if ($r === false) {
        throw new RuntimeException('Seitenordner nicht gefunden');
    }
    return $r;
}

function pex_data(): string {
    $d = realpath(pex_root() . '/data/pex');
    if ($d === false) {
        throw new RuntimeException('data/pex fehlt');
    }
    return $d;
}

/** Pfad innerhalb von $root erzwingen (Path-Traversal-Schutz). */
function pex_within(string $root, string $path): string {
    $real = realpath($path);
    if ($real === false) {
        $parent = realpath(dirname($path));
        $base = basename($path);
        if ($parent === false || $base === '' || $base === '.' || $base === '..') {
            throw new RuntimeException('Pfad ungültig');
        }
        $real = $parent . DIRECTORY_SEPARATOR . $base;
    }
    $rootN = rtrim($root, DIRECTORY_SEPARATOR);
    if ($real !== $rootN && !str_starts_with($real, $rootN . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Pfad nicht erlaubt');
    }
    return $real;
}

/** Dateiname innerhalb von data/pex (nur [a-z0-9._-], keine Ordner). */
function pex_data_file(string $name): string {
    if (!preg_match('/^[a-z0-9][a-z0-9._-]*$/i', $name)) {
        throw new RuntimeException('Dateiname ungültig');
    }
    return pex_data() . '/' . $name;
}

function pex_jread(string $name, $default = []) {
    $path = pex_data_file($name . '.php');
    if (!is_file($path)) {
        return $default;
    }
    $raw = file_get_contents($path);
    if ($raw === false) {
        return $default;
    }
    $nl = strpos($raw, "\n");
    $json = $nl === false ? '' : substr($raw, $nl + 1);
    $data = json_decode($json, true);
    return is_array($data) ? $data : $default;
}

function pex_atomic_write(string $path, string $data): void {
    $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (file_put_contents($tmp, $data, LOCK_EX) === false) {
        throw new RuntimeException('Schreiben fehlgeschlagen');
    }
    if (!rename($tmp, $path)) {
        @unlink($tmp);
        throw new RuntimeException('Schreiben fehlgeschlagen');
    }
}

function pex_jwrite(string $name, $data): void {
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        throw new RuntimeException('JSON fehlgeschlagen');
    }
    pex_atomic_write(pex_data_file($name . '.php'), PEX_GUARD . $json . "\n");
}

/** Globale Sperre für schreibende Vorgänge (Veröffentlichen, Wiederherstellen). */
function pex_lock() {
    $h = fopen(pex_data() . '/.lock', 'c');
    if ($h === false || !flock($h, LOCK_EX)) {
        throw new RuntimeException('Sperre nicht möglich');
    }
    return $h;
}

function pex_unlock($h): void {
    flock($h, LOCK_UN);
    fclose($h);
}

function pex_h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function pex_config(): array {
    static $c = null;
    if ($c === null) {
        $c = pex_jread('config.json');
    }
    return $c;
}

function pex_cfg_set(string $key, $value): void {
    $c = pex_jread('config.json');
    $c[$key] = $value;
    pex_jwrite('config.json', $c);
}

function pex_firma(): string {
    return (string)(pex_config()['firma'] ?? 'PROJEKT EX');
}

/** URL-Pfad vor /admin/ (leer, wenn die Seite im Hauptverzeichnis liegt). */
function pex_base_path(): string {
    $p = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $i = strpos($p, '/admin');
    return $i === false ? '' : rtrim(substr($p, 0, $i), '/');
}

function pex_is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function pex_send_headers(): void {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; media-src 'self' blob:; font-src 'self'; connect-src 'self'; frame-src 'self'; form-action 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'self'");
    header('X-Robots-Tag: noindex, nofollow');
}

function pex_boot(): void {
    pex_send_headers();
    $dir = pex_data() . '/sessions';
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    session_name('PEXSESS');
    session_save_path($dir);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => pex_base_path() . '/admin/',
        'secure' => pex_is_https(),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
    $idle = max(5, (int)(pex_config()['session_idle_minutes'] ?? 60)) * 60;
    if (!empty($_SESSION['uid']) && isset($_SESSION['last']) && time() - (int)$_SESSION['last'] > $idle) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['flash_err'] = 'Aus Sicherheitsgründen wurden Sie abgemeldet. Bitte erneut anmelden.';
    }
    $_SESSION['last'] = time();
    if (mt_rand(1, 40) === 1) {
        foreach (glob($dir . '/sess_*') ?: [] as $f) {
            if (filemtime($f) < time() - 86400 * 2) {
                @unlink($f);
            }
        }
    }
}

function pex_csrf(): string {
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function pex_fail(int $code, string $msg): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

/** Prüft CSRF-Token (Feld oder Header) und – falls vorhanden – den Origin. */
function pex_require_csrf(bool $json = false): void {
    $sent = $_POST['csrf'] ?? ($_SERVER['HTTP_X_PEX_CSRF'] ?? '');
    $need = $_SESSION['csrf'] ?? '';
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $bad = !is_string($sent) || !is_string($need) || $need === '' || !hash_equals($need, $sent);
    if (!$bad && $origin !== '') {
        $oh = parse_url($origin, PHP_URL_HOST);
        $op = parse_url($origin, PHP_URL_PORT);
        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        $oHost = strtolower((string)$oh) . ($op ? ':' . $op : '');
        if ($oHost !== $host) {
            $bad = true;
        }
    }
    if ($bad) {
        if ($json) {
            pex_fail(403, 'Sitzung abgelaufen oder ungültige Anfrage. Bitte Seite neu laden.');
        }
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo '403 CSRF';
        exit;
    }
}

/* ---------- Anmeldung, Sperre ---------- */

function pex_client_key(): string {
    return hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? '0'));
}

function pex_guard_locked(string $bucket = 'login'): bool {
    $g = pex_jread('login-guard.json');
    $row = $g[$bucket . ':' . pex_client_key()] ?? null;
    return $row && (int)($row['until'] ?? 0) > time();
}

function pex_guard_fail(string $bucket = 'login'): void {
    $cfg = pex_config();
    $max = max(3, (int)($cfg['lock_after_fails'] ?? 5));
    $min = max(1, (int)($cfg['lock_minutes'] ?? 15));
    $g = pex_jread('login-guard.json');
    $k = $bucket . ':' . pex_client_key();
    $row = $g[$k] ?? ['fails' => 0, 'until' => 0, 'first' => time()];
    if (time() - (int)($row['first'] ?? 0) > 3600) {
        $row = ['fails' => 0, 'until' => 0, 'first' => time()];
    }
    $row['fails'] = (int)$row['fails'] + 1;
    if ($row['fails'] >= $max) {
        $row['until'] = time() + $min * 60;
        $row['fails'] = 0;
    }
    foreach ($g as $key => $r) {
        if ((int)($r['until'] ?? 0) < time() && time() - (int)($r['first'] ?? 0) > 7200) {
            unset($g[$key]);
        }
    }
    $g[$k] = $row;
    pex_jwrite('login-guard.json', $g);
    usleep(400000);
}

function pex_guard_ok(string $bucket = 'login'): void {
    $g = pex_jread('login-guard.json');
    $k = $bucket . ':' . pex_client_key();
    if (isset($g[$k])) {
        unset($g[$k]);
        pex_jwrite('login-guard.json', $g);
    }
}

function pex_users(): array {
    return pex_jread('users.json', ['users' => []])['users'] ?? [];
}

function pex_find_user(string $name): ?array {
    foreach (pex_users() as $u) {
        if (hash_equals(strtolower((string)($u['name'] ?? '')), strtolower($name))) {
            return $u;
        }
    }
    return null;
}

function pex_user(): ?array {
    if (empty($_SESSION['uid'])) {
        return null;
    }
    foreach (pex_users() as $u) {
        if (($u['id'] ?? '') === $_SESSION['uid']) {
            return $u;
        }
    }
    return null;
}

function pex_save_user(array $user): void {
    $all = pex_jread('users.json', ['users' => []]);
    foreach ($all['users'] as $i => $u) {
        if (($u['id'] ?? '') === $user['id']) {
            $all['users'][$i] = $user;
        }
    }
    pex_jwrite('users.json', $all);
}

function pex_password_problem(string $pw, string $name = ''): ?string {
    if (mb_strlen($pw) < 10) {
        return 'Das Passwort muss mindestens 10 Zeichen haben.';
    }
    if ($name !== '' && strtolower($pw) === strtolower($name)) {
        return 'Das Passwort darf nicht der Benutzername sein.';
    }
    $lp = strtolower($pw);
    if ($name !== '' && mb_strlen($name) >= 4 && str_contains($lp, strtolower($name))) {
        return 'Das Passwort darf den Benutzernamen nicht enthalten.';
    }
    if (preg_match('/^\d+$/', $pw) || preg_match('/^(.)\1+$/su', $pw)) {
        return 'Dieses Passwort ist zu einfach. Mischen Sie Buchstaben und Zahlen.';
    }
    foreach (['passwort', 'password', '12345678', 'qwertz', 'qwerty', 'abcdefg'] as $bad) {
        if (str_contains($lp, $bad) && strlen(str_replace($bad, '', $lp)) < 8) {
            return 'Dieses Passwort ist zu einfach zu erraten. Bitte wählen Sie etwas Eigenes.';
        }
    }
    $weak = ['passwort123', 'password123', '1234567890', 'qwertzuiop', 'passwort1234', '0123456789'];
    if (in_array(strtolower($pw), $weak, true)) {
        return 'Dieses Passwort ist zu einfach.';
    }
    return null;
}

function pex_login_session(array $u): void {
    session_regenerate_id(true);
    $_SESSION['uid'] = $u['id'];
    $_SESSION['uname'] = $u['name'];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    $_SESSION['last'] = time();
}

function pex_audit(string $user, string $action, array $detail = [], bool $legal = false): void {
    $line = json_encode([
        'ts' => gmdate('c'), 'user' => $user, 'action' => $action, 'legal' => $legal, 'detail' => $detail,
        'ip' => substr(pex_client_key(), 0, 8),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $path = pex_data_file('audit.log.php');
    if (!is_file($path)) {
        file_put_contents($path, PEX_GUARD);
    }
    file_put_contents($path, $line . "\n", FILE_APPEND | LOCK_EX);
}

function pex_audit_read(int $limit = 80): array {
    $path = pex_data_file('audit.log.php');
    if (!is_file($path)) {
        return [];
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    array_shift($lines);
    $out = [];
    foreach (array_slice(array_reverse($lines), 0, $limit) as $l) {
        $d = json_decode($l, true);
        if (is_array($d)) {
            $out[] = $d;
        }
    }
    return $out;
}

/* ---------- Mail (Passwort vergessen) ---------- */

function pex_public_url(): string {
    $cfg = pex_config();
    if (!empty($cfg['public_url'])) {
        return rtrim((string)$cfg['public_url'], '/');
    }
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $host)) {
        $host = 'localhost';
    }
    return (pex_is_https() ? 'https' : 'http') . '://' . $host . pex_base_path();
}

function pex_send_mail(string $to, string $subject, string $body): bool {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to . $subject)) {
        return false;
    }
    $cfg = pex_config();
    if (($cfg['mail_mode'] ?? 'mail') === 'file') {
        $p = pex_data_file('outbox.txt.php');
        if (!is_file($p)) {
            file_put_contents($p, PEX_GUARD);
        }
        file_put_contents($p, "TO: $to\nSUBJECT: $subject\n$body\n----\n", FILE_APPEND | LOCK_EX);
        return true;
    }
    $host = preg_replace('/^www\./', '', (string)parse_url(pex_public_url(), PHP_URL_HOST));
    $from = (string)($cfg['mail_from'] ?? '');
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
        $from = 'no-reply@' . $host;
    }
    $headers = "From: " . pex_firma() . " <" . $from . ">\r\nContent-Type: text/plain; charset=utf-8\r\nX-Mailer: pex-backend";
    return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
}
