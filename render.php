<?php
/*
 * SPDX-License-Identifier: GPL-3.0-or-later
 * Generador de Acordes PNG (Cuerdas y Piano)
 * Copyright (C) 2026 [Tu Nombre o Alias]
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 * Nota sobre salidas: Los diagramas PNG generados por este software se
 * ponen a entero uso público (CC0 1.0); ver LICENSE-OUTPUTS.md.
 */
declare(strict_types=1);

function injectPngTextChunk(string $pngBytes, string $keyword, string $text): string
{
    $iendPos = strpos($pngBytes, "\x00\x00\x00\x00IEND");
    if ($iendPos === false) {
        return $pngBytes;
    }

    $keyword = substr(preg_replace('/[^\x20-\x7E]/', '', $keyword), 0, 79);
    $data = $keyword . "\x00" . $text;
    $len = pack('N', strlen($data));
    $type = 'tEXt';
    $crc = pack('N', crc32($type . $data));
    $chunk = $len . $type . $data . $crc;

    return substr($pngBytes, 0, $iendPos) . $chunk . substr($pngBytes, $iendPos);
}

$raw = file_get_contents('php://input');
$data = $raw ? json_decode($raw, true) : null;

if (!$data) {
    $data = [
        'type'      => 'strings',
        'title'     => 'F',
        'tuning'    => ['E2', 'A2', 'D3', 'G3', 'B3', 'E4'],
        'frets'     => [1, 3, 3, 2, 1, 1],
        'fingers'   => [1, 3, 4, 2, 1, 1],
        'barres'    => [['fret' => 1, 'fromString' => 0, 'toString' => 5, 'finger' => 1]],
        'baseFret'  => 1,
        'fretCount' => 4,
    ];
}

$cacheVersion = 'v2';
$cacheDir = __DIR__ . '/cache';
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0775, true);
}
$hash = sha1($cacheVersion . '|' . json_encode($data, JSON_UNESCAPED_UNICODE));
$cacheFile = $cacheDir . '/' . $hash . '.png';

if (is_file($cacheFile) && empty($_GET['nocache'])) {
    header('Content-Type: image/png');
    header('Cache-Control: no-cache, must-revalidate');
    readfile($cacheFile);
    exit;
}

if (!function_exists('imagecreatetruecolor')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'GD (imagecreatetruecolor) no está disponible en este proceso de PHP.';
    exit;
}

$img = (($data['type'] ?? 'strings') === 'piano')
    ? renderPiano($data)
    : renderStrings($data);

imagepng($img, $cacheFile);
header('Content-Type: image/png');
header('Cache-Control: no-cache, must-revalidate');
imagepng($img);
imagedestroy($img);

function drawChordTitle($img, int $w, string $title, int $fontSize = 56, int $baselineY = 74): void
{
    if ($title === '') {
        return;
    }

    $ink = imagecolorallocate($img, 18, 18, 18);
    $fontPath = __DIR__ . '/DejaVuSans.ttf';
    $hasTtf = is_file($fontPath) && function_exists('imagettftext');

    if ($hasTtf) {
        $box = imagettfbbox($fontSize, 0, $fontPath, $title);
        $tw = $box[2] - $box[0];
        $x = max(8, (int)(($w - $tw) / 2));
        imagettftext($img, $fontSize, 0, $x, $baselineY, $ink, $fontPath, $title);
        return;
    }

    // Fallback escalado si no existe DejaVuSans.ttf
    $scale = 4;
    $tmpW = max(1, imagefontwidth(5) * strlen($title));
    $tmpH = max(1, imagefontheight(5));
    $tmp = imagecreatetruecolor($tmpW, $tmpH);
    $tBg = imagecolorallocate($tmp, 255, 255, 255);
    $tFg = imagecolorallocate($tmp, 18, 18, 18);
    imagefill($tmp, 0, 0, $tBg);
    imagestring($tmp, 5, 0, 0, $title, $tFg);

    $dstW = $tmpW * $scale;
    $dstH = $tmpH * $scale;
    $x = max(8, (int)(($w - $dstW) / 2));
    $y = max(4, (int)($baselineY - $dstH * 0.8));
    imagecopyresampled($img, $tmp, $x, $y, 0, 0, $dstW, $dstH, $tmpW, $tmpH);
    imagedestroy($tmp);
}

function renderStrings(array $d)
{
    $frets     = $d['frets'] ?? [];
    $fingers   = $d['fingers'] ?? [];
    $barres    = $d['barres'] ?? [];
    $baseFret  = max(1, (int)($d['baseFret'] ?? 1));
    $fretCount = max(4, (int)($d['fretCount'] ?? 4));
    $strings   = max(1, count($frets));

    $cellW = 44;
    $cellH = 48;
    $padX  = 54;
    $padTop = 148;
    $padBottom = 58;

    $gridW = ($strings - 1) * $cellW;
    $gridH = $fretCount * $cellH;
    $w = max(220, $gridW + $padX * 2);
    $h = $gridH + $padTop + $padBottom;

    $img = imagecreatetruecolor($w, $h);
    if (function_exists('imageantialias')) {
        imageantialias($img, true);
    }

    $bg  = imagecolorallocate($img, 255, 255, 255);
    $ink = imagecolorallocate($img, 18, 18, 18);
    imagefill($img, 0, 0, $bg);

    $fontPath = __DIR__ . '/DejaVuSans.ttf';
    $hasTtf = is_file($fontPath) && function_exists('imagettftext');

    // Título arriba al doble (56 pt)
    $title = (string)($d['title'] ?? '');
    drawChordTitle($img, $w, $title, 56, 74);

    // Cejuela física gruesa
    if ($baseFret === 1) {
        imagefilledrectangle($img, $padX - 2, $padTop - 7, $padX + $gridW + 2, $padTop + 2, $ink);
    } else {
        imagestring($img, 4, $padX - 42, $padTop + 14, $baseFret . 'fr', $ink);
    }

    // Trastes
    for ($f = 0; $f <= $fretCount; $f++) {
        $y = $padTop + $f * $cellH;
        imageline($img, $padX, $y, $padX + $gridW, $y, $ink);
    }

    // Cuerdas verticales
    for ($s = 0; $s < $strings; $s++) {
        $x = $padX + $s * $cellW;
        imageline($img, $x, $padTop, $x, $padTop + $gridH, $ink);
    }

    // Mapa de cuerdas cubiertas por cejilla para evitar duplicar puntos
    $coveredByBarre = [];
    foreach ($barres as $barre) {
        $bFret = (int)($barre['fret'] ?? 0);
        $fromS = (int)($barre['fromString'] ?? 0);
        $toS   = (int)($barre['toString'] ?? 0);
        $rel   = $bFret - $baseFret + 1;
        if ($rel < 1 || $rel > $fretCount || $toS <= $fromS) continue;

        $x1 = $padX + $fromS * $cellW;
        $x2 = $padX + $toS * $cellW;
        $cy = (int)($padTop + ($rel - 0.5) * $cellH);
        $r  = 13;

        imagefilledrectangle($img, $x1, $cy - $r, $x2, $cy + $r, $ink);
        imagefilledellipse($img, $x1, $cy, $r * 2, $r * 2, $ink);
        imagefilledellipse($img, $x2, $cy, $r * 2, $r * 2, $ink);

        for ($s = $fromS; $s <= $toS; $s++) {
            if (($frets[$s] ?? -1) === $bFret) {
                $coveredByBarre[$s] = true;
            }
        }
    }

    // X, O, puntos individuales y dedos abajo
    for ($s = 0; $s < $strings; $s++) {
        $x = $padX + $s * $cellW;
        $fret = (int)($frets[$s] ?? -1);

        if ($fret === -1) {
            $cy = $padTop - 26;
            imageline($img, $x - 9, $cy - 9, $x + 9, $cy + 9, $ink);
            imageline($img, $x - 9, $cy + 9, $x + 9, $cy - 9, $ink);
        } elseif ($fret === 0) {
            $cy = $padTop - 26;
            imageellipse($img, $x, $cy, 22, 22, $ink);
        } elseif (!isset($coveredByBarre[$s])) {
            $rel = $fret - $baseFret + 1;
            if ($rel >= 1 && $rel <= $fretCount) {
                $cy = (int)($padTop + ($rel - 0.5) * $cellH);
                imagefilledellipse($img, $x, $cy, 28, 28, $ink);
            }
        }

        $finger = $fingers[$s] ?? null;
        if ($finger !== null && $finger !== '') {
            $ftxt = (string)$finger;
            if ($hasTtf) {
                $box = imagettfbbox(16, 0, $fontPath, $ftxt);
                $tw = $box[2] - $box[0];
                imagettftext($img, 16, 0, (int)($x - $tw / 2), $padTop + $gridH + 34, $ink, $fontPath, $ftxt);
            } else {
                $tw = imagefontwidth(4) * strlen($ftxt);
                imagestring($img, 4, (int)($x - $tw / 2), $padTop + $gridH + 14, $ftxt, $ink);
            }
        }
    }

    return $img;
}

function renderPiano(array $d)
{
    $octaves = max(1, (int)($d['octaves'] ?? 2));
    $active  = array_flip(array_map('intval', $d['keys'] ?? []));

    $whitePerOct = 7;
    $kw = 36;
    $kh = 148;
    $bkw = 22;
    $bkh = 92;

    $title = (string)($d['title'] ?? '');
    $titlePadTop = $title !== '' ? 96 : 2;

    $w = $octaves * $whitePerOct * $kw + 2;
    $h = $titlePadTop + $kh + 2;

    $img = imagecreatetruecolor($w, $h);
    if (function_exists('imageantialias')) {
        imageantialias($img, true);
    }

    $whiteCol = imagecolorallocate($img, 255, 255, 255);
    $blackCol = imagecolorallocate($img, 26, 26, 26);
    $redCol   = imagecolorallocate($img, 00, 200, 250);
    $border   = imagecolorallocate($img, 45, 45, 45);
    imagefill($img, 0, 0, $whiteCol);

    // Título del piano en el mismo tamaño (56 pt)
    drawChordTitle($img, $w, $title, 56, 70);

    $whiteSemis = [0, 2, 4, 5, 7, 9, 11];
    $blackMap   = [1 => 0, 3 => 1, 6 => 3, 8 => 4, 10 => 5];

    $totalWhite = $octaves * $whitePerOct;
    for ($i = 0; $i < $totalWhite; $i++) {
        $oct  = intdiv($i, 7);
        $semi = $oct * 12 + $whiteSemis[$i % 7];
        $x1 = 1 + $i * $kw;
        $x2 = $x1 + $kw;
        $fill = isset($active[$semi]) ? $redCol : $whiteCol;
        imagefilledrectangle($img, $x1, $titlePadTop, $x2, $titlePadTop + $kh, $fill);
        imagerectangle($img, $x1, $titlePadTop, $x2, $titlePadTop + $kh, $border);
    }

    for ($oct = 0; $oct < $octaves; $oct++) {
        foreach ($blackMap as $semiInOct => $wIdx) {
            $semi = $oct * 12 + $semiInOct;
            $cx = 1 + ($oct * 7 + $wIdx + 1) * $kw;
            $x1 = $cx - intdiv($bkw, 2);
            $x2 = $x1 + $bkw;
            $fill = isset($active[$semi]) ? $redCol : $blackCol;
            imagefilledrectangle($img, $x1, $titlePadTop, $x2, $titlePadTop + $bkh, $fill);
            imagerectangle($img, $x1, $titlePadTop, $x2, $titlePadTop + $bkh, $border);
        }
    }

    imagefilledrectangle($img, 0, $titlePadTop - 2, $w, $titlePadTop, $border);
    return $img;
}