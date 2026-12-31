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
 */?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>Generador de Acordes PNG</title>
  <style>
    :root { --bg: #f6f7f9; --card: #fff; --ink: #1a1d21; --muted: #5f6672; --accent: #1a1d21; --zip: #2d6a4f; }
    body { font-family: system-ui, -apple-system, sans-serif; background: var(--bg); color: var(--ink); max-width: 960px; margin: 2rem auto; padding: 0 1rem; }
    h1 { font-size: 1.4rem; margin-bottom: 1rem; }
    .panel { background: var(--card); padding: 1rem; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,.05); display: flex; flex-wrap: wrap; gap: .75rem; align-items: end; }
    label { display: flex; flex-direction: column; font-size: .8rem; color: var(--muted); gap: .25rem; }
    input, select, button { font-size: .95rem; padding: .45rem .65rem; border: 1px solid #d0d5dd; border-radius: 6px; }
    input:disabled, select:disabled { background: #f0f2f5; color: #8c95a2; cursor: not-allowed; }
    button { background: var(--accent); color: #fff; border: none; cursor: pointer; font-weight: 600; }
    button:hover:not(:disabled) { opacity: .9; }
    #clearCache { background: #9a3412; }
    #dlZip { background: var(--zip); }
    button:disabled { background: #98a2b3; cursor: not-allowed; }
    .section-title { margin: 1.5rem 0 .5rem; font-size: .95rem; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; }
    .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 1rem; }
    .card { background: var(--card); border: 1px solid #e4e7ec; border-radius: 10px; padding: .75rem; text-align: center; display: flex; flex-direction: column; align-items: center; gap: .5rem; }
    .card img { max-width: 100%; height: auto; }
    .err { font-size: .78rem; color: #991b1b; background: #fef2f2; border: 1px solid #fecaca; padding: .5rem; border-radius: 6px; text-align: left; width: 100%; box-sizing: border-box; white-space: pre-wrap; word-break: break-word; }
    .dl { font-size: .8rem; color: var(--ink); text-decoration: none; border: 1px solid #d0d5dd; padding: .25rem .6rem; border-radius: 5px; }
    .dl:hover { background: #f0f2f5; }
    .hidden { display: none; }
    .status { margin-top: .6rem; font-size: .85rem; color: var(--muted); }
  </style>
</head>
<body>
  <h1>Generador de Acordes (Cuerdas + Piano → PNG)</h1>

  <div class="panel">
    <label>Preset
      <select id="preset">
        <option value="E2,A2,D3,G3,B3,E4">Guitarra (6c estándar)</option>
        <option value="A4,D4,F#4,B3">Cuatro venezolano (reentrante)</option>
        <option value="E1,A1,D2,G2">Bajo (4c estándar)</option>
        <option value="B0,E1,A1,D2,G2">Bajo (5c)</option>
        <option value="G4,C4,E4,A4">Ukulele (reentrante)</option>
        <option value="__piano__">Piano (teclado)</option>
        <option value="custom">Personalizada...</option>
      </select>
    </label>
    <label>Modo
      <select id="mode">
        <option value="voicings">Variaciones de 1 tipo</option>
        <option value="all">Todas las alteraciones</option>
      </select>
    </label>
    <label>Raíz
      <select id="root">
        <option selected>C</option><option>C#</option><option>D</option><option>Eb</option>
        <option>E</option><option>F</option><option>F#</option><option>G</option>
        <option>Ab</option><option>A</option><option>Bb</option><option>B</option>
      </select>
    </label>
    <label>Tipo
      <select id="quality">
        <option value="maj">Mayor (natural)</option>
        <option value="m">Menor (m)</option>
        <option value="aug">Aumentado (aug)</option>
        <option value="dim">Disminuido (dim)</option>
        <option value="sus2">Suspendido 2 (sus2)</option>
        <option value="sus4">Suspendido 4 (sus4)</option>
        <option value="6">Sexta (6)</option>
        <option value="m6">Menor 6 (m6)</option>
        <option value="7">Séptima (7)</option>
        <option value="maj7">Maj7</option>
        <option value="m7">Menor 7 (m7)</option>
        <option value="m7b5">Semidisminuido (m7b5)</option>
        <option value="add9">Add9</option>
        <option value="9">Novena (9)</option>
        <option value="7#9">7#9</option>
        <option value="7b9">7b9</option>
      </select>
    </label>
    <label id="tuningWrap">Afinación (grave → aguda o visual)
      <input id="tuning" value="E2,A2,D3,G3,B3,E4" size="24">
    </label>
    <button id="go" type="button">Generar PNGs</button>
    <button id="dlZip" type="button" disabled>Descargar ZIP</button>
    <button id="clearCache" type="button">Vaciar caché</button>
  </div>

  <div id="status" class="status"></div>

  <div id="pianoSection" class="hidden">
    <div id="pianoTitle" class="section-title">Piano (1 mano)</div>
    <div id="piano" class="card" style="max-width: 560px;"></div>
  </div>

  <div id="stringsSection">
    <div id="stringsTitle" class="section-title">Variaciones de cuerdas (1ª posición + cejilla)</div>
    <div id="voicings" class="grid"></div>
  </div>

  <script src="script.js" language="javascript" type="text/jscript"></script>
</body>
</html>