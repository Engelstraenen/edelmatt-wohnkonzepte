<?php
declare(strict_types=1);
require __DIR__ . '/core.php';
require __DIR__ . '/html.php';
require __DIR__ . '/store.php';

pex_boot();

$view = (string)($_GET['view'] ?? 'app');
$flash = (string)($_SESSION['flash'] ?? '');
$flashErr = (string)($_SESSION['flash_err'] ?? '');
unset($_SESSION['flash'], $_SESSION['flash_err']);
$error = '';
$info = '';
$newKey = '';

function pex_normalize_key(string $k): string {
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $k) ?? '');
}

function pex_recovery_new(): array {
    $alpha = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $parts = [];
    for ($i = 0; $i < 4; $i++) {
        $p = '';
        for ($j = 0; $j < 5; $j++) {
            $p .= $alpha[random_int(0, strlen($alpha) - 1)];
        }
        $parts[] = $p;
    }
    $key = implode('-', $parts);
    return [$key, password_hash(pex_normalize_key($key), PASSWORD_DEFAULT)];
}

function pex_resets(): array {
    $r = pex_jread('resets.json', ['t' => []])['t'] ?? [];
    return array_values(array_filter($r, fn($x) => (int)($x['exp'] ?? 0) > time()));
}

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        pex_require_csrf();
        $act = (string)($_POST['action'] ?? '');
        if ($act === 'login') {
            $view = 'login';
            if (pex_guard_locked()) {
                $error = 'Zu viele falsche Versuche. Bitte in ' . (int)(pex_config()['lock_minutes'] ?? 15) . ' Minuten erneut versuchen.';
            } else {
                $u = pex_find_user(trim((string)($_POST['name'] ?? '')));
                $hash = (string)($u['password_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuMeqmUvB0y3Q6pL6wG2w0LgC8E8bYQ3W');
                $ok = password_verify((string)($_POST['password'] ?? ''), $hash);
                if ($u && $ok) {
                    pex_login_session($u);
                    pex_guard_ok();
                    pex_audit($u['name'], 'login');
                    header('Location: ./', true, 303);
                    exit;
                }
                pex_guard_fail();
                pex_audit('?', 'login_failed');
                $error = pex_guard_locked() ? 'Zu viele falsche Versuche. Der Zugang ist für kurze Zeit gesperrt.' : 'Benutzername oder Passwort stimmt nicht.';
            }
        } elseif ($act === 'logout') {
            pex_audit((string)($_SESSION['uname'] ?? '?'), 'logout');
            $_SESSION = [];
            session_destroy();
            header('Location: ./?view=login', true, 303);
            exit;
        } elseif ($act === 'forgot') {
            $view = 'forgot';
            if (pex_guard_locked('forgot')) {
                $error = 'Zu viele Anfragen. Bitte später erneut versuchen.';
            } else {
                pex_guard_fail('forgot');
                $q = trim((string)($_POST['who'] ?? ''));
                $u = $q === '' ? null : pex_find_user($q);
                if (!$u && $q !== '') {
                    foreach (pex_users() as $cand) {
                        if (!empty($cand['email']) && strtolower((string)$cand['email']) === strtolower($q)) {
                            $u = $cand;
                        }
                    }
                }
                if ($u && !empty($u['email'])) {
                    $token = bin2hex(random_bytes(24));
                    $list = pex_resets();
                    $list[] = ['uid' => $u['id'], 'hash' => hash('sha256', $token), 'exp' => time() + 1800];
                    pex_jwrite('resets.json', ['t' => $list]);
                    $link = pex_public_url() . '/admin/?view=reset&token=' . $token;
                    pex_send_mail((string)$u['email'], pex_firma() . ': Passwort zurücksetzen',
                        "Guten Tag,\n\nüber diesen Link können Sie ein neues Passwort für den Editor von " . pex_firma() . " festlegen (30 Minuten gültig):\n\n$link\n\nWenn Sie das nicht angefordert haben, ignorieren Sie diese Nachricht.\n");
                    pex_audit($u['name'], 'reset_requested');
                }
                $info = 'Wenn zu dieser Angabe eine E-Mail-Adresse hinterlegt ist, haben wir einen Link geschickt (30 Minuten gültig). Sonst nutzen Sie den Notfall-Schlüssel.';
            }
        } elseif ($act === 'reset') {
            $view = 'reset';
            $token = (string)($_POST['token'] ?? '');
            $pw = (string)($_POST['password'] ?? '');
            $list = pex_resets();
            $hit = null;
            foreach ($list as $i => $r) {
                if (hash_equals((string)$r['hash'], hash('sha256', $token))) {
                    $hit = $i;
                }
            }
            if (pex_guard_locked('reset')) {
                $error = 'Zu viele Versuche. Bitte später erneut versuchen.';
            } elseif ($hit === null) {
                pex_guard_fail('reset');
                $error = 'Der Link ist abgelaufen oder ungültig. Bitte einen neuen anfordern.';
            } elseif ($pw !== (string)($_POST['password2'] ?? '')) {
                $error = 'Die beiden Passwörter sind nicht gleich.';
            } else {
                $uid = $list[$hit]['uid'];
                $u = null;
                foreach (pex_users() as $c) {
                    if ($c['id'] === $uid) {
                        $u = $c;
                    }
                }
                $prob = $u ? pex_password_problem($pw, (string)$u['name']) : 'Benutzer nicht gefunden.';
                if ($prob) {
                    $error = $prob;
                } else {
                    $u['password_hash'] = password_hash($pw, PASSWORD_DEFAULT);
                    $u['pw_changed'] = gmdate('c');
                    pex_save_user($u);
                    unset($list[$hit]);
                    pex_jwrite('resets.json', ['t' => array_values($list)]);
                    pex_audit($u['name'], 'password_reset_mail');
                    $_SESSION['flash'] = 'Das neue Passwort ist gespeichert. Bitte anmelden.';
                    header('Location: ./?view=login', true, 303);
                    exit;
                }
            }
        } elseif ($act === 'recover') {
            $view = 'recover';
            if (pex_guard_locked('recover')) {
                $error = 'Zu viele falsche Versuche. Bitte später erneut versuchen.';
            } else {
                $u = pex_find_user(trim((string)($_POST['name'] ?? '')));
                $key = pex_normalize_key((string)($_POST['key'] ?? ''));
                $okKey = $u && password_verify($key, (string)(pex_config()['recovery_hash'] ?? 'x'));
                $pw = (string)($_POST['password'] ?? '');
                if (!$okKey) {
                    pex_guard_fail('recover');
                    $error = 'Benutzername oder Notfall-Schlüssel stimmt nicht.';
                } elseif ($pw !== (string)($_POST['password2'] ?? '')) {
                    $error = 'Die beiden Passwörter sind nicht gleich.';
                } elseif (($prob = pex_password_problem($pw, (string)$u['name'])) !== null) {
                    $error = $prob;
                } else {
                    $u['password_hash'] = password_hash($pw, PASSWORD_DEFAULT);
                    $u['pw_changed'] = gmdate('c');
                    pex_save_user($u);
                    [$newKey, $newHash] = pex_recovery_new();
                    pex_cfg_set('recovery_hash', $newHash);
                    pex_guard_ok('recover');
                    pex_audit($u['name'], 'password_reset_key');
                    $info = 'Das neue Passwort ist gespeichert.';
                }
            }
        }
    }
} catch (Throwable $e) {
    $error = 'Das hat nicht geklappt: ' . $e->getMessage();
}

$user = pex_user();
if ($user && in_array($view, ['login', 'forgot', 'recover', 'reset'], true) && $newKey === '') {
    $view = 'app';
}
if (!$user && $view === 'app') {
    $view = 'login';
}
$firma = pex_firma();
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="dark">
<title><?= pex_h($firma) ?> · Seiten-Editor</title>
<link rel="stylesheet" href="admin.css">
</head>
<?php if ($view !== 'app'): ?>
<body class="auth">
<main class="card">
  <p class="brand"><?= pex_h($firma) ?></p>
  <?php if ($flash): ?><p class="msg ok" role="status"><?= pex_h($flash) ?></p><?php endif; ?>
  <?php if ($flashErr): ?><p class="msg err" role="alert"><?= pex_h($flashErr) ?></p><?php endif; ?>
  <?php if ($error): ?><p class="msg err" role="alert"><?= pex_h($error) ?></p><?php endif; ?>
  <?php if ($info): ?><p class="msg ok" role="status"><?= pex_h($info) ?></p><?php endif; ?>

  <?php if ($newKey !== ''): ?>
    <h1>Neuer Notfall-Schlüssel</h1>
    <p>Bitte jetzt notieren und sicher aufbewahren. Er wird nur dieses eine Mal angezeigt:</p>
    <p class="key" data-testid="new-key"><?= pex_h($newKey) ?></p>
    <p><a class="btn primary" href="./?view=login">Zur Anmeldung</a></p>

  <?php elseif ($view === 'forgot'): ?>
    <h1>Passwort vergessen</h1>
    <p>Geben Sie Ihren Benutzernamen oder Ihre E-Mail-Adresse ein. Wir schicken einen Link zum Zurücksetzen.</p>
    <form method="post" action="?view=forgot">
      <input type="hidden" name="csrf" value="<?= pex_h(pex_csrf()) ?>">
      <input type="hidden" name="action" value="forgot">
      <label>Benutzername oder E-Mail<input type="text" name="who" required autocomplete="username"></label>
      <button class="btn primary" type="submit">Link anfordern</button>
    </form>
    <p class="alt">Keine E-Mail erhalten? <a href="?view=recover">Mit Notfall-Schlüssel zurücksetzen</a></p>
    <p class="alt"><a href="./?view=login">Zurück zur Anmeldung</a></p>

  <?php elseif ($view === 'recover'): ?>
    <h1>Mit Notfall-Schlüssel zurücksetzen</h1>
    <p>Den Schlüssel haben Sie bei der Einrichtung bekommen (Format XXXXX-XXXXX-XXXXX-XXXXX).</p>
    <form method="post" action="?view=recover" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= pex_h(pex_csrf()) ?>">
      <input type="hidden" name="action" value="recover">
      <label>Benutzername<input type="text" name="name" required autocomplete="username"></label>
      <label>Notfall-Schlüssel<input type="text" name="key" required autocomplete="off" autocapitalize="characters" spellcheck="false"></label>
      <label>Neues Passwort (mindestens 10 Zeichen)<input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
      <label>Neues Passwort wiederholen<input type="password" name="password2" required minlength="10" autocomplete="new-password"></label>
      <button class="btn primary" type="submit">Passwort setzen</button>
    </form>
    <p class="alt"><a href="./?view=login">Zurück zur Anmeldung</a></p>

  <?php elseif ($view === 'reset'): ?>
    <h1>Neues Passwort festlegen</h1>
    <form method="post" action="?view=reset">
      <input type="hidden" name="csrf" value="<?= pex_h(pex_csrf()) ?>">
      <input type="hidden" name="action" value="reset">
      <input type="hidden" name="token" value="<?= pex_h((string)($_GET['token'] ?? $_POST['token'] ?? '')) ?>">
      <label>Neues Passwort (mindestens 10 Zeichen)<input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
      <label>Neues Passwort wiederholen<input type="password" name="password2" required minlength="10" autocomplete="new-password"></label>
      <button class="btn primary" type="submit">Passwort speichern</button>
    </form>

  <?php else: ?>
    <h1>Anmelden</h1>
    <form method="post" action="?view=login">
      <input type="hidden" name="csrf" value="<?= pex_h(pex_csrf()) ?>">
      <input type="hidden" name="action" value="login">
      <label>Benutzername<input type="text" name="name" required autocomplete="username" autocapitalize="none" spellcheck="false"></label>
      <label>Passwort<input type="password" name="password" required autocomplete="current-password"></label>
      <button class="btn primary" type="submit">Anmelden</button>
    </form>
    <p class="alt"><a href="?view=forgot">Passwort vergessen?</a></p>
  <?php endif; ?>
</main>
</body>
<?php else: ?>
<body class="app" data-csrf="<?= pex_h(pex_csrf()) ?>" data-must-change="<?= empty($user['pw_changed']) ? '1' : '0' ?>">
<header class="top">
  <strong class="firma"><?= pex_h($firma) ?></strong>
  <label class="pagesel"><span class="sr">Seite</span><select id="page" aria-label="Seite wählen"></select></label>
  <div class="seg" role="group" aria-label="Vorschau-Breite">
    <button type="button" data-w="desktop" aria-pressed="true">Computer</button>
    <button type="button" data-w="phone" aria-pressed="false">Handy</button>
  </div>
  <span class="status" id="status" role="status" aria-live="polite">Geladen</span>
  <button type="button" class="btn" id="undo">Rückgängig</button>
  <button type="button" class="btn primary" id="publish" disabled>Veröffentlichen</button>
</header>
<div class="work">
  <section class="stage" aria-label="Vorschau">
    <div class="stage-hint" id="stage-hint">Tippen Sie in der Vorschau auf einen Text oder ein Bild, um es zu ändern.</div>
    <div class="frame-wrap" id="frame-wrap"><iframe id="frame" title="Vorschau der Seite" referrerpolicy="same-origin"></iframe></div>
  </section>
  <aside class="panel" id="panel">
    <nav class="tabs" role="tablist" aria-label="Bereiche">
      <button role="tab" data-tab="edit" aria-selected="true">Bearbeiten</button>
      <button role="tab" data-tab="contact" aria-selected="false">Kontakt</button>
      <button role="tab" data-tab="colors" aria-selected="false">Farben</button>
      <button role="tab" data-tab="versions" aria-selected="false">Versionen</button>
      <button role="tab" data-tab="more" aria-selected="false">Mehr</button>
    </nav>
    <div class="tabbody" id="tabbody"></div>
  </aside>
</div>
<dialog id="dlg" aria-labelledby="dlg-title"><form method="dialog" id="dlg-form"><h2 id="dlg-title"></h2><div id="dlg-body"></div><div class="dlg-actions" id="dlg-actions"></div></form></dialog>
<form method="post" id="logout-form" hidden><input type="hidden" name="csrf" value="<?= pex_h(pex_csrf()) ?>"><input type="hidden" name="action" value="logout"></form>
<script src="admin.js"></script>
</body>
<?php endif; ?>
</html>
