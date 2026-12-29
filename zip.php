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

if (!class_exists('ZipArchive')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Activa extension=zip en php.ini y reinicia Apache.';
    exit;
}

$raw = file_get_contents('php://input');
$req = $raw ? json_decode($raw, true) : null;

if (!$req || empty($req['items']) || !is_array($req['items'])) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No hay acordes para empaquetar.';
    exit;
}

$zipBase = preg_replace('/[^a-zA-Z0-9_\-#]+/', '_', (string)($req['zipName'] ?? 'acordes'));
$zipName = ($zipBase !== '' ? $zipBase : 'acordes') . '.zip';

$cacheDir = __DIR__ . '/cache';
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0775, true);
}

// Carga solo las funciones de render.php (evitando strict_types duplicado)
$renderSrc = (string)file_get_contents(__DIR__ . '/render.php');
$fnPos = strpos($renderSrc, 'function drawChordTitle');
if ($fnPos === false) {
    $fnPos = strpos($renderSrc, 'function renderStrings');
}
if ($fnPos === false || !function_exists('imagecreatetruecolor')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No se encontraron las funciones de renderizado en render.php.';
    exit;
}

$fnsOnly = preg_replace('/\?>\s*$/', '', substr($renderSrc, $fnPos));
$tmpLib = tempnam(sys_get_temp_dir(), 'chord_fn_');
file_put_contents($tmpLib, "<?php\n" . $fnsOnly);
require_once $tmpLib;
@unlink($tmpLib);

$tmpZip = tempnam(sys_get_temp_dir(), 'chord_zip_');
$zip = new ZipArchive();
if ($zip->open($tmpZip, ZipArchive::OVERWRITE) !== true) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No se pudo crear el ZIP.';
    exit;
}

$count = 0;
foreach ($req['items'] as $item) {
    $payload  = $item['payload'] ?? null;
    $filename = basename((string)($item['filename'] ?? 'acorde.png'));
    if (!is_array($payload) || $filename === '') {
        continue;
    }

    $hash = sha1('v2|' . json_encode($payload, JSON_UNESCAPED_UNICODE));
    $cacheFile = $cacheDir . '/' . $hash . '.png';

    if (!is_file($cacheFile)) {
        $img = (($payload['type'] ?? 'strings') === 'piano')
            ? renderPiano($payload)
            : renderStrings($payload);
        imagepng($img, $cacheFile);
        imagedestroy($img);
    }

    if (is_file($cacheFile)) {
        $zip->addFile($cacheFile, $filename);
        $count++;
    }
}
$zip->close();

if ($count === 0) {
    @unlink($tmpZip);
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No se pudo agregar ningun PNG al ZIP.';
    exit;
}

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $zipName . '"');
header('Content-Length: ' . filesize($tmpZip));
readfile($tmpZip);
@unlink($tmpZip);