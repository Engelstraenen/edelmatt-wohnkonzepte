<?php
declare(strict_types=1);

/** HTML-Eingriffe: Element finden, Felder schreiben, Bereinigung, CSP-Hashes, Farben. Verändert nur, was geändert wurde. */

const PEX_TAG_BODY = '(?:[^>"\']|"[^"]*"|\'[^\']*\')*';
const PEX_ALLOWED_INLINE = ['b', 'strong', 'em', 'i', 'u', 'small', 'sub', 'sup', 'mark', 'br', 'wbr', 'span', 'abbr', 'time', 'a'];
const PEX_ALLOWED_ATTR = ['class', 'lang', 'title', 'datetime', 'dir', 'translate', 'aria-label', 'style', 'href', 'target', 'rel'];

function pex_href_ok(string $href): bool {
    $href = trim($href);
    if ($href === '') {
        return true;
    }
    if (preg_match('/[\x00-\x1f\x7f<>"\']/', $href)) {
        return false;
    }
    if (preg_match('#^(https?://|mailto:|tel:|\#|/|\.\./|\./|[a-z0-9_\-./]+(\.html?)?(\#[\w-]*)?$)#i', $href)) {
        return !preg_match('#^\s*(javascript|data|vbscript):#i', $href);
    }
    return false;
}

function pex_style_ok(string $s): bool {
    return !preg_match('/expression\s*\(|url\s*\(|@import|javascript:|behavior|binding|[<>\\\\]/i', $s) && strlen($s) < 400;
}

/** Inline-HTML auf erlaubte Tags und Attribute reduzieren (reiner PHP-Tokenizer, ohne dom-Erweiterung). */
function pex_sanitize_inline(string $html): string {
    if (!preg_match('/[<&]/', $html)) {
        return $html;
    }
    $html = preg_replace('#<(script|style|iframe|object|embed|svg|math|template|noscript|textarea)\b.*?</\1\s*>#is', '', $html) ?? '';
    $html = preg_replace('#<!--.*?-->#s', '', $html) ?? '';
    $parts = preg_split('/(<\/?[a-zA-Z][a-zA-Z0-9]*' . PEX_TAG_BODY . '>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
    $out = '';
    $stack = [];
    foreach ($parts as $i => $part) {
        if ($i % 2 === 0) {
            // Text: einzelne spitze Klammern und lose & entschärfen, gültige Entitäten behalten
            $out .= str_replace(['<', '>'], ['&lt;', '&gt;'], (string)preg_replace('/&(?!#?[a-zA-Z0-9]{1,10};)/', '&amp;', $part));
            continue;
        }
        if (!preg_match('/^<(\/?)([a-zA-Z][a-zA-Z0-9]*)(.*?)\/?>$/s', $part, $m)) {
            continue;
        }
        $closing = $m[1] === '/';
        $tag = strtolower($m[2]);
        if (!in_array($tag, PEX_ALLOWED_INLINE, true)) {
            continue; // Tag fällt weg, Text bleibt
        }
        $void = in_array($tag, ['br', 'wbr'], true);
        if ($closing) {
            if ($void) {
                continue;
            }
            $pos = array_search($tag, $stack, true);
            if ($pos === false) {
                continue;
            }
            // dazwischen offene Tags zuerst schließen
            while (($top = array_pop($stack)) !== null) {
                $out .= '</' . $top . '>';
                if ($top === $tag) {
                    break;
                }
            }
            continue;
        }
        $attrs = '';
        $seen = [];
        if (preg_match_all('/\s+([^\s"\'>\/=]+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?/', $m[3], $am, PREG_SET_ORDER)) {
            foreach ($am as $a) {
                $an = strtolower($a[1]);
                $av = isset($a[2]) ? html_entity_decode(trim($a[2], "\"'"), ENT_QUOTES, 'UTF-8') : '';
                $isData = (bool)preg_match('/^data-[a-z0-9-]{1,40}$/', $an);
                if (isset($seen[$an]) || (!$isData && !in_array($an, PEX_ALLOWED_ATTR, true))) {
                    continue;
                }
                if ($an === 'href' && ($tag !== 'a' || !pex_href_ok($av))) {
                    continue;
                }
                if ($an === 'style' && !pex_style_ok($av)) {
                    continue;
                }
                if (($an === 'target' && !in_array($av, ['_blank', '_self'], true)) || strlen($av) > 600) {
                    continue;
                }
                $seen[$an] = true;
                $attrs .= ' ' . $an . '="' . htmlspecialchars($av, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
            }
        }
        if ($tag === 'a' && isset($seen['target']) && !isset($seen['rel'])) {
            $attrs .= ' rel="noopener"';
        }
        $out .= '<' . $tag . $attrs . '>';
        if (!$void) {
            $stack[] = $tag;
        }
    }
    while (($top = array_pop($stack)) !== null) {
        $out .= '</' . $top . '>';
    }
    return $out;
}

/** Klartext (mit Zeilenumbrüchen) in HTML. */
function pex_text_to_html(string $text): string {
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $lines = explode("\n", $text);
    return implode('<br>', array_map(fn($l) => htmlspecialchars($l, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'), $lines));
}

function pex_find_open(string $html, string $id): ?array {
    $re = '/<([a-zA-Z][a-zA-Z0-9]*)\s+data-pex-id="' . preg_quote($id, '/') . '"(' . PEX_TAG_BODY . ')>/';
    if (!preg_match($re, $html, $m, PREG_OFFSET_CAPTURE)) {
        return null;
    }
    return ['start' => $m[0][1], 'end' => $m[0][1] + strlen($m[0][0]), 'tag' => strtolower($m[1][0]), 'text' => $m[0][0]];
}

function pex_find_close(string $html, string $tag, int $from): ?int {
    $re = '/<(\/?)' . preg_quote($tag, '/') . '\b' . PEX_TAG_BODY . '>/i';
    $depth = 1;
    $pos = $from;
    while (preg_match($re, $html, $m, PREG_OFFSET_CAPTURE, $pos)) {
        $isClose = $m[1][0] === '/';
        $depth += $isClose ? -1 : (str_ends_with($m[0][0], '/>') ? 0 : 1);
        if ($depth === 0) {
            return $m[0][1];
        }
        $pos = $m[0][1] + strlen($m[0][0]);
    }
    return null;
}

/** Attribut im Start-Tag setzen (oder entfernen bei null). Andere Attribute bleiben unverändert. */
function pex_set_attr(string $openTag, string $name, ?string $value): string {
    $lt = strpos($openTag, '<');
    preg_match('/^<[a-zA-Z][a-zA-Z0-9]*/', $openTag, $tm);
    $head = $tm[0];
    $rest = substr($openTag, strlen($head));
    $selfClose = str_ends_with(rtrim($rest), '/>');
    $body = substr($rest, 0, strlen($rest) - ($selfClose ? 2 : 1));
    $found = false;
    $pat = '/(\s+)([^\s"\'>\/=]+)(?:(\s*=\s*)("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?/';
    $body2 = preg_replace_callback($pat, function ($m) use ($name, $value, &$found) {
        if (strcasecmp($m[2], $name) !== 0) {
            return $m[0];
        }
        $found = true;
        if ($value === null) {
            return '';
        }
        return $m[1] . $m[2] . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
    }, $body) ?? $body;
    if (!$found && $value !== null) {
        $body2 = rtrim($body2) . ' ' . $name . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
    }
    return $head . $body2 . ($selfClose ? '/>' : '>');
}

function pex_get_attr(string $openTag, string $name): ?string {
    $pat = '/\s' . preg_quote($name, '/') . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i';
    if (preg_match($pat, $openTag, $m)) {
        return html_entity_decode($m[1] !== '' ? $m[1] : ($m[2] ?? $m[3] ?? ''), ENT_QUOTES, 'UTF-8');
    }
    return null;
}

function pex_replace_range(string $html, int $start, int $end, string $new): string {
    return substr($html, 0, $start) . $new . substr($html, $end);
}

function pex_tel_href(string $display): ?string {
    $d = preg_replace('/[^0-9+]/', '', $display) ?? '';
    if (str_contains(substr($d, 1), '+')) {
        $d = ($d[0] ?? '') . str_replace('+', '', substr($d, 1));
    }
    if (str_starts_with($d, '00')) {
        $d = '+' . substr($d, 2);
    } elseif (str_starts_with($d, '0')) {
        $d = '+49' . substr($d, 1);
    }
    return strlen($d) >= 7 && strlen($d) <= 17 ? 'tel:' . $d : null;
}

function pex_field_changed(array $d, array $l): bool {
    foreach (['value', 'href', 'alt', 'src'] as $k) {
        if (($d[$k] ?? null) !== ($l[$k] ?? null)) {
            return true;
        }
    }
    return false;
}

/** Ein Feld in den HTML-Text schreiben. Gibt [html, ok] zurück. */
function pex_apply_field(string $html, array $f, array $live): array {
    $open = pex_find_open($html, (string)$f['id']);
    if (!$open) {
        return [$html, false];
    }
    $type = (string)($f['type'] ?? 'text');
    $tag = $open['tag'];
    if ($tag === 'meta') {
        $new = pex_set_attr($open['text'], 'content', (string)$f['value']);
        return [pex_replace_range($html, $open['start'], $open['end'], $new), true];
    }
    if ($type === 'image') {
        $new = $open['text'];
        $src = (string)($f['src'] ?? '');
        $dataImg = (string)($f['data_img'] ?? '');
        $origSrc = (string)($f['orig_src'] ?? '');
        if (($f['src'] ?? '') !== ($live['src'] ?? '') && $src !== '') {
            $srcOk = (bool)preg_match('#^(media/pex/[a-f0-9]{16,40}(-m)?\.(webp|jpg|png)|assets/[A-Za-z0-9_./-]+)$#', $src);
            if (!$srcOk) {
                return [$html, false];
            }
            $depth = (int)($f['depth'] ?? 0);
            $pre = str_repeat('../', $depth);
            if ($dataImg !== '') {
                if ($src === $origSrc) {
                    $new = pex_set_attr(pex_set_attr($new, 'data-pex-src', null), 'data-pex-src-m', null);
                } else {
                    $m = preg_replace('/\.(webp|jpg|png)$/', '-m.$1', $src);
                    $new = pex_set_attr($new, 'data-pex-src', $pre . $src);
                    $new = pex_set_attr($new, 'data-pex-src-m', $pre . $m);
                }
            } else {
                $new = pex_set_attr($new, 'src', $pre . $src);
                $new = pex_set_attr($new, 'srcset', null);
            }
        }
        if (($f['alt'] ?? '') !== ($live['alt'] ?? '')) {
            $new = pex_set_attr($new, 'alt', (string)$f['alt']);
        }
        return [pex_replace_range($html, $open['start'], $open['end'], $new), true];
    }

    $new = $open['text'];
    if ($type === 'link' && !empty($f['href_edit']) && ($f['href'] ?? '') !== ($live['href'] ?? '')) {
        $href = (string)$f['href'];
        if (pex_href_ok($href) && $href !== '') {
            $new = pex_set_attr($new, 'href', $href);
        }
    }
    if (($f['value'] ?? '') !== ($live['value'] ?? '')) {
        $isHtml = $type === 'html' || (($f['html'] ?? false) === true);
        $inner = $isHtml ? pex_sanitize_inline((string)$f['value']) : pex_text_to_html((string)$f['value']);
        $close = pex_find_close($html, $tag, $open['end']);
        if ($close === null) {
            return [$html, false];
        }
        $html = pex_replace_range($html, $open['end'], $close, $inner);
    }
    return [pex_replace_range($html, $open['start'], $open['end'], $new), true];
}

/** Weiße Bereiche: JSON-LD (Strukturierte Daten) mit Ersetzungen aktuell halten. */
function pex_apply_replacements_jsonld(string $html, array $pairs): string {
    if (!$pairs) {
        return $html;
    }
    return preg_replace_callback('#(<script\b[^>]*type\s*=\s*["\']application/ld\+json["\'][^>]*>)(.*?)(</script>)#is', function ($m) use ($pairs) {
        $body = $m[2];
        foreach ($pairs as $p) {
            [$old, $new] = $p;
            $jo = substr((string)json_encode($old, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1);
            $jn = substr((string)json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1);
            $body = str_replace($jo, $jn, $body);
            $body = str_replace(str_replace('/', '\\/', $jo), str_replace('/', '\\/', $jn), $body);
        }
        return $m[1] . $body . $m[3];
    }, $html) ?? $html;
}

/** CSP-Hashes in <meta http-equiv="Content-Security-Policy"> nach Änderungen neu berechnen (wie tools/csp.py). */
function pex_csp_refresh(string $html): string {
    $re = '/<meta\b(?=[^>]*http-equiv\s*=\s*["\']Content-Security-Policy["\'])[^>]*>/i';
    if (!preg_match($re, $html, $m, PREG_OFFSET_CAPTURE)) {
        return $html;
    }
    $meta = $m[0][0];
    if (!preg_match('/\scontent\s*=\s*"([^"]*)"/i', $meta, $cm) || !str_contains($cm[1], "'sha256-")) {
        return $html;
    }
    $hashes = [];
    if (preg_match_all('#<script(?P<a>[^>]*)>(?P<b>.*?)</script>#is', $html, $sm, PREG_SET_ORDER)) {
        foreach ($sm as $s) {
            if (str_contains($s['a'], 'src=') || str_contains($s['a'], 'application/ld+json') || str_contains($s['a'], 'text/plain')) {
                continue;
            }
            $hashes["'sha256-" . base64_encode(hash('sha256', $s['b'], true)) . "'"] = true;
        }
    }
    $hs = array_keys($hashes);
    sort($hs);
    $policy = preg_replace_callback('/(^|;\s*)script-src\s+([^;]*)/', function ($pm) use ($hs) {
        $keep = array_filter(preg_split('/\s+/', trim($pm[2])) ?: [], fn($t) => $t !== '' && !str_starts_with($t, "'sha256-"));
        return $pm[1] . 'script-src ' . implode(' ', array_merge($keep, $hs));
    }, $cm[1], 1);
    $newMeta = str_replace($cm[1], (string)$policy, $meta);
    return substr($html, 0, $m[0][1]) . $newMeta . substr($html, $m[0][1] + strlen($meta));
}

function pex_color_ok(string $v): bool {
    return (bool)preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $v);
}

/** Nur geänderte Farben werden als :root-Überschreibung geschrieben. */
function pex_overrides_css(array $tokens): string {
    $lines = ["/* pex-backend: Farbänderungen des Kunden */"];
    $body = [];
    foreach ($tokens as $t) {
        $key = (string)($t['key'] ?? '');
        $val = (string)($t['value'] ?? '');
        if (!preg_match('/^--[a-zA-Z0-9-]+$/', $key) || !pex_color_ok($val) || strcasecmp($val, (string)($t['orig'] ?? '')) === 0) {
            continue;
        }
        $body[] = "  {$key}: {$val};";
        if (!empty($t['rgb'])) {
            $hex = strlen($val) === 4 ? preg_replace('/(.)/', '$1$1', substr($val, 1)) : substr($val, 1);
            $body[] = "  {$key}-rgb: " . hexdec(substr($hex, 0, 2)) . ', ' . hexdec(substr($hex, 2, 2)) . ', ' . hexdec(substr($hex, 4, 2)) . ';';
        }
    }
    if ($body) {
        $lines[] = ':root {';
        $lines = array_merge($lines, $body);
        $lines[] = '}';
    }
    return implode("\n", $lines) . "\n";
}
