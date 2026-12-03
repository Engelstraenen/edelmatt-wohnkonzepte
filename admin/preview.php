<?php
declare(strict_types=1);
require __DIR__ . '/core.php';
require __DIR__ . '/html.php';
require __DIR__ . '/store.php';

pex_boot();
if (!pex_user()) {
    http_response_code(401);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Bitte anmelden.';
    exit;
}
try {
    $slug = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['slug'] ?? '')) ?? '';
    $live = pex_live();
    $draft = pex_draft();
    $html = pex_render_page($draft, $live, $slug);
    $li = pex_page_index($live, $slug);
    $file = (string)$live['pages'][$li]['file'];
    $dir = dirname($file);
    $base = pex_base_path() . '/' . ($dir === '.' ? '' : $dir . '/');
    $css = pex_overrides_css($draft['tokens'] ?? []);
    $inject = '<base href="' . pex_h($base) . '"><style id="pex-draft-colors">' . str_replace('</', '<\/', $css) . '</style>';
    if (preg_match('/<head\b[^>]*>/i', $html)) {
        $html = preg_replace('/<head\b[^>]*>/i', '$0' . $inject, $html, 1) ?? $html;
    } else {
        $html = $inject . $html;
    }
    // Seiten-JS darf nicht aus dem Editor-Rahmen springen; der Editor-Bote kommt zuletzt
    $bridge = '<script src="' . pex_h(pex_base_path()) . '/admin/preview-bridge.js"></script>';
    $html = preg_match('#</body>#i', $html) ? preg_replace('#</body>#i', $bridge . '</body>', $html, 1) : $html . $bridge;
    header('Content-Type: text/html; charset=utf-8');
    echo $html;
} catch (Throwable $e) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Vorschau nicht verfügbar.';
}
