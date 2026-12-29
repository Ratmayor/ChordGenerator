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

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
    exit;
}

$cacheDir = __DIR__ . '/cache';
if (!is_dir($cacheDir)) {
    echo json_encode(['ok' => true, 'deleted' => 0]);
    exit;
}

$deleted = 0;
$failed  = 0;

foreach (glob($cacheDir . '/*.png') ?: [] as $file) {
    if (!is_file($file)) {
        continue;
    }
    if (@unlink($file)) {
        $deleted++;
    } else {
        $failed++;
    }
}

echo json_encode([
    'ok'      => $failed === 0,
    'deleted' => $deleted,
    'failed'  => $failed,
]);