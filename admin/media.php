<?php
declare(strict_types=1);

/** Bild-Upload: prüfen, ausrichten, zuschneiden, verkleinern, als WebP speichern. Videos und Skripte werden nie angenommen. */

function pex_fmt_bytes(int $n): string {
    return $n < 1024 ? $n . ' B' : ($n < 1048576 ? round($n / 1024) . ' KB' : round($n / 1048576, 1) . ' MB');
}

function pex_gd_load(string $path, int $type) {
    return match ($type) {
        IMAGETYPE_JPEG => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($path) : false,
        IMAGETYPE_PNG => function_exists('imagecreatefrompng') ? @imagecreatefrompng($path) : false,
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
        default => false,
    };
}

function pex_gd_resize_save($img, int $maxLong, float $cropRatio, string $dest, int $quality, bool $alpha): array {
    $w = imagesx($img);
    $h = imagesy($img);
    if ($cropRatio > 0) {
        $r = $w / $h;
        if (abs($r - $cropRatio) / $cropRatio > 0.02) {
            if ($r > $cropRatio) {
                $nw = (int)round($h * $cropRatio);
                $x = intdiv($w - $nw, 2);
                $c = imagecrop($img, ['x' => $x, 'y' => 0, 'width' => $nw, 'height' => $h]);
            } else {
                $nh = (int)round($w / $cropRatio);
                $y = intdiv($h - $nh, 2);
                $c = imagecrop($img, ['x' => 0, 'y' => $y, 'width' => $w, 'height' => $nh]);
            }
            if ($c !== false) {
                $img = $c;
                $w = imagesx($img);
                $h = imagesy($img);
            }
        }
    }
    $long = max($w, $h);
    if ($long > $maxLong) {
        $s = $maxLong / $long;
        $img = imagescale($img, max(1, (int)round($w * $s)), max(1, (int)round($h * $s)), IMG_BICUBIC);
        $w = imagesx($img);
        $h = imagesy($img);
    }
    if ($alpha) {
        imagealphablending($img, false);
        imagesavealpha($img, true);
    }
    $ext = pathinfo($dest, PATHINFO_EXTENSION);
    $ok = false;
    if ($ext === 'webp' && function_exists('imagewebp')) {
        $ok = imagewebp($img, $dest, $quality);
    } elseif ($ext === 'png') {
        $ok = imagepng($img, $dest, 7);
    } elseif ($ext === 'jpg') {
        $ok = imagejpeg($img, $dest, $quality);
    }
    if (!$ok) {
        throw new RuntimeException('Bild konnte nicht gespeichert werden.');
    }
    return ['w' => $w, 'h' => $h, 'bytes' => (int)filesize($dest)];
}

/** Gibt ['src' => 'media/pex/….webp', 'w','h','bytes','hints'=>[]] zurück. */
function pex_process_upload(array $file, array $field, bool $crop): array {
    $cfg = pex_config();
    $max = (int)($cfg['upload_max_bytes'] ?? 12582912);
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('Die Datei ist zu groß (Server-Grenze ' . ini_get('upload_max_filesize') . '). Bitte ein kleineres Foto wählen.');
    }
    if ($err !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload fehlgeschlagen. Bitte noch einmal versuchen.');
    }
    $tmp = (string)$file['tmp_name'];
    $size = (int)($file['size'] ?? 0);
    if (!is_uploaded_file($tmp) && !(defined('PEX_TEST_UPLOADS') && PEX_TEST_UPLOADS)) {
        throw new RuntimeException('Upload ungültig');
    }
    if ($size <= 0 || $size > $max) {
        throw new RuntimeException('Die Datei ist zu groß (höchstens ' . pex_fmt_bytes($max) . ').');
    }
    $info = @getimagesize($tmp);
    if (!is_array($info) || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        throw new RuntimeException('Bitte ein Foto als JPG, PNG oder WebP wählen.');
    }
    if (class_exists('finfo')) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new RuntimeException('Der Dateiinhalt ist kein gültiges Bild.');
        }
    }
    [$w, $h, $type] = [$info[0], $info[1], $info[2]];
    if ($w < 1 || $h < 1 || $w * $h > 64000000) {
        throw new RuntimeException('Das Bild hat zu viele Pixel (höchstens 64 Megapixel).');
    }
    $hints = [];
    $name = bin2hex(random_bytes(10));
    $dir = pex_within(pex_root(), pex_root() . '/media/pex');
    $ratio = ($crop && (int)($field['w'] ?? 0) > 0 && (int)($field['h'] ?? 0) > 0) ? (float)$field['w'] / (float)$field['h'] : 0.0;
    $gd = function_exists('imagecreatetruecolor') && pex_gd_load($tmp, $type) !== false;
    if ($gd) {
        @ini_set('memory_limit', '512M');
        $img = pex_gd_load($tmp, $type);
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $ex = @exif_read_data($tmp);
            $o = (int)($ex['Orientation'] ?? 1);
            $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($rot !== 0) {
                $img = imagerotate($img, $rot, 0) ?: $img;
            }
        }
        $alpha = $type !== IMAGETYPE_JPEG;
        $q = (int)($cfg['image_quality'] ?? 82);
        $ext = function_exists('imagewebp') ? 'webp' : ($alpha ? 'png' : 'jpg');
        $dest = $dir . '/' . $name . '.' . $ext;
        $res = pex_gd_resize_save($img, (int)($cfg['image_max_px'] ?? 2400), $ratio, $dest, $q, $alpha);
        $destM = $dir . '/' . $name . '-m.' . $ext;
        pex_gd_resize_save($img, (int)($cfg['image_max_px_mobile'] ?? 1400), $ratio, $destM, $q, $alpha);
        if ($ratio === 0.0 && (int)($field['w'] ?? 0) > 0) {
            $orig = (float)$field['w'] / (float)$field['h'];
            if (abs($res['w'] / $res['h'] - $orig) / $orig > 0.25) {
                $hints[] = 'Das Format weicht vom ursprünglichen Bild ab. Die Seite schneidet es eventuell anders zu.';
            }
        }
        if ($crop && $ratio > 0 && abs($w / $h - $ratio) / $ratio > 0.02) {
            $hints[] = 'Das Foto wurde mittig auf das Format der Seite zugeschnitten.';
        }
        if ($w < 1200) {
            $hints[] = 'Das Foto ist klein (' . $w . ' Pixel breit) und kann auf großen Bildschirmen unscharf wirken.';
        }
    } else {
        if ($size > 3 * 1048576) {
            throw new RuntimeException('Auf diesem Webspace fehlt die Bildbearbeitung (GD). Bitte ein Foto unter 3 MB wählen.');
        }
        $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$type];
        $dest = $dir . '/' . $name . '.' . $ext;
        if (!move_uploaded_file($tmp, $dest) && !(defined('PEX_TEST_UPLOADS') && copy($tmp, $dest))) {
            throw new RuntimeException('Bild konnte nicht gespeichert werden.');
        }
        $raw = (string)file_get_contents($dest);
        if ($type === IMAGETYPE_JPEG && ($e = strrpos($raw, "\xFF\xD9")) !== false) {
            $raw = substr($raw, 0, $e + 2);
        } elseif ($type === IMAGETYPE_PNG && ($e = strrpos($raw, 'IEND')) !== false) {
            $raw = substr($raw, 0, $e + 8);
        }
        file_put_contents($dest, $raw);
        copy($dest, $dir . '/' . $name . '-m.' . $ext);
        $res = ['w' => $w, 'h' => $h, 'bytes' => $size];
        $hints[] = 'Ohne Bildbearbeitung auf dem Server wurde das Foto unverändert übernommen.';
    }
    @chmod($dest, 0644);
    return ['src' => 'media/pex/' . $name . '.' . $ext] + $res + ['hints' => $hints, 'orig_w' => $w, 'orig_h' => $h, 'orig_bytes' => $size];
}
