# `script.js` — Documentación Técnica del Cliente

`script.js` es el motor del lado del cliente del **Generador de Acordes PNG (Cuerdas y Piano)**. Concentra la teoría musical, el cálculo de posturas e inversiones, la convención de nombres compatible con el visor externo, la comunicación con los endpoints PHP (`render.php`, `zip.php`, `clear_cache.php`) y la gestión reactiva de la interfaz.

## Tabla de contenidos

1. [Arquitectura y flujo](#arquitectura-y-flujo)

2. [Constantes y diccionarios musicales](#constantes-y-diccionarios-musicales)

3. [Estado en memoria](#estado-en-memoria)

4. [Funciones utilitarias y nomenclatura](#funciones-utilitarias-y-nomenclatura)

5. [Motor de acordes](#motor-de-acordes)

6. [Renderizado y sincronización de UI](#renderizado-y-sincronización-de-ui)

7. [Eventos y ciclo de ejecución](#eventos-y-ciclo-de-ejecución)

8. [Dependencias del DOM](#dependencias-del-dom)

## Arquitectura y flujo

```
Usuario (controles UI)
   │
   ▼
script.js
   ├── Calcula voicings (cuerdas) o inversiones (piano)
   ├── Construye nombre compatible: acorde_inicial.png
   ├── POST JSON ──► render.php ──► Blob PNG (<img> + descarga)
   ├── POST JSON ──► zip.php    ──► Descarga lote .zip
   └── POST      ──► clear_cache.php ──► Limpia cache/

```

## Constantes y diccionarios musicales

| Constante | Tipo | Descripción | 
| ----- | ----- | ----- | 
| `NOTE_TO_PC` | `Object` | Mapa cromático de nombres de nota (incluye enarmónicos `#` y `b`) a *pitch class* (`0` = `C` … `11` = `B`). | 
| `PC_TO_NOTE` | `Array<string>` | Arreglo inverso de 12 posiciones para convertir un *pitch class* a etiqueta textual. | 
| `CHORD_DEFS` | `Object` | Diccionario de **16 tipos de acordes** con su sufijo visible (`suffix`) y fórmula en semitonos (`iv`). | 
| `ALL_QUALITIES` | `Array<string>` | Lista ordenada de claves de `CHORD_DEFS` con `'maj'` al inicio para el modo *"Todas las alteraciones"*. | 

| Clave | Sufijo | Intervalos (`iv`) | 
| ----- | ----- | ----- | 
| `maj` | *(vacío)* | `[0, 4, 7]` | 
| `m` | `m` | `[0, 3, 7]` | 
| `aug` | `aug` | `[0, 4, 8]` | 
| `dim` | `dim` | `[0, 3, 6]` | 
| `sus2` | `sus2` | `[0, 2, 7]` | 
| `sus4` | `sus4` | `[0, 5, 7]` | 
| `6` | `6` | `[0, 4, 7, 9]` | 
| `m6` | `m6` | `[0, 3, 7, 9]` | 
| `7` | `7` | `[0, 4, 7, 10]` | 
| `maj7` | `maj7` | `[0, 4, 7, 11]` | 
| `m7` | `m7` | `[0, 3, 7, 10]` | 
| `m7b5` | `m7b5` | `[0, 3, 6, 10]` | 
| `add9` | `add9` | `[0, 4, 7, 14]` | 
| `9` | `9` | `[0, 4, 7, 10, 14]` | 
| `7#9` | `7#9` | `[0, 4, 7, 10, 15]` | 
| `7b9` | `7b9` | `[0, 4, 7, 10, 13]` | 

## Estado en memoria

* **`lastExportItems`**: arreglo de `{ payload, filename }` con los últimos diagramas renderizados correctamente; alimenta el envío a `zip.php`.

* **`lastZipName`**: nombre base del archivo comprimido (`<raiz>-<modo>-<inicial>`).

* **`activeBlobUrls`**: registro de URLs temporales creadas con `URL.createObjectURL(blob)` para revocarlas con `clearBlobUrls()` antes de cada regeneración.

## Funciones utilitarias y nomenclatura

| Función | Responsabilidad | 
| ----- | ----- | 
| `getChordIntervals(q)` | Devuelve la fórmula de semitonos (`iv`) del acorde o hace *fallback* a `maj`. | 
| `getChordTitle(root, q)` | Construye el cifrado legible (ej. `Bm`, `D/F#`, `Cmaj7`). | 
| `getInstrumentInitial()` | Mapea el preset seleccionado a su inicial en minúsculas (`g`, `c`, `b`, `u`, `p`). En afinación personalizada toma la primera letra de `#tuning`. | 
| `buildChordFilename(acorde, inst, tag)` | Normaliza el nombre para compatibilidad con el visor externo: reemplaza `#` por `s`, pasa a minúsculas y agrega `_{inst}.png`. | 
| `safeSlug(s)` | Sanitiza identificadores para el nombre del archivo `.zip`. | 
| `noteToMidi(s)` | Convierte una nota con octava (ej. `E2`, `F#4`) a número MIDI (`(octava + 1) * 12 + pitchClass`). | 
| `clearBlobUrls()` | Revoca todas las Blob URLs activas para evitar fugas de memoria. | 

> \[!TIP\]
> **Convención de nombres de archivo**
>
> * **Sin variante:** `Bm` en guitarra → `bm_g.png` · `D#` en piano → `ds_p.png`
>
> * **Con variante:** `C` (1ª inversión en piano) → `c-inv1_p.png` · `Bm` (2ª postura en guitarra) → `bm-v2_g.png`

## Motor de acordes

### Instrumentos de cuerda

* **`detectBarreAndFingers(frets)`**
  Inspecciona los trastes pisados (`> 0`), detecta posibles cejillas cuando existen 2 o más cuerdas en el traste mínimo sin cuerdas muteadas o al aire intermedias, y sugiere digitación (`1`–`4` o `null`).

* **`generateStringVoicings(root, quality, tuningNotes, maxFret = 4, limit = 8)`**

  1. Calcula las opciones válidas por cuerda (trastes `0..maxFret` y `-1` muteada) según su afinación MIDI.

  2. Explora combinaciones mediante búsqueda en profundidad (`dfs`) acotada a 350 candidatos.

  3. Puntúa cada postura con `score(frets)`: descarta posturas sin raíz o con más de la mitad de cuerdas muteadas; premia cobertura de notas, cuerdas al aire y cejillas; penaliza trastes altos y muteos.

  4. Ordena por puntuación, elimina duplicados y devuelve hasta `limit` variaciones.

### Piano (teclado)

* **`generatePianoKeys(root, quality, octaves = 2, inversion = 0)`**

  * Construye las notas base deduplicando clases de altura.

  * Si `inversion > 0`, sube una octava (`+12` semitonos) las primeras `maxInv` notas para formar la 1ª o 2ª inversión.

  * Retorna `{ keys, bassNote, inversion }`, donde `keys` contiene índices en `0..(octaves * 12 - 1)` y `bassNote` se usa para titular acordes con barra (ej. `C/E`).

## Renderizado y sincronización de UI

* **`renderCard(payload, filename, container, trackExport = true)`**
  Envía un `POST` JSON a `render.php`. Si responde `image/png`, inserta la imagen `<img>` junto al enlace de descarga individual y guarda el ítem en `lastExportItems`. Ante un error HTTP o respuesta no-PNG, renderiza el detalle en un contenedor `.err`.

* **`syncPresetUI()`**

  * Deshabilita `#tuning` cuando el instrumento es Piano (`__piano__`).

  * Deshabilita `#quality` en modo `all`.

  * Alterna la visibilidad entre `#pianoSection` y `#stringsSection`.

  * Rellena `#tuning` con el valor del preset seleccionado cuando no es personalizado.

## Eventos y ciclo de ejecución

| Disparador | Acción | 
| ----- | ----- | 
| `#preset.onchange` / `#mode.onchange` | Ejecuta `syncPresetUI()` y dispara automáticamente `#go.click()`. | 
| `#go.onclick` | Limpia resultados y Blob URLs previos, genera las tarjetas según instrumento y modo (`voicings` o `all`) y al finalizar (`finally`) habilita `#dlZip` si hay ítems exportables. | 
| `#dlZip.onclick` | Envía `{ zipName: lastZipName, items: lastExportItems }` por `POST` JSON a `zip.php` y descarga el archivo `.zip`. | 
| `#clearCache.onclick` | Envía un `POST` a `clear_cache.php`, interpreta `{ ok, deleted }` y actualiza `#status`. | 
| **Carga inicial** | Ejecuta `syncPresetUI()` y `document.getElementById('go').click()`. | 

> \[!NOTE\]
> En el modo **Variaciones de 1 tipo (`voicings`)**:
>
> * **Piano** genera hasta 3 tarjetas: posición fundamental, `inv1` (`Acorde/3ª`) e `inv2` (`Acorde/5ª`).
>
> * **Cuerdas** genera hasta 8 posturas ordenadas por puntuación (`v2`–`v8` en los nombres de archivo).

## Dependencias del DOM

El script requiere los siguientes `id` presentes en `index.php`:

```
#preset         #mode           #root           #quality
#tuning         #go             #dlZip          #clearCache
#status         #pianoSection   #pianoTitle     #piano
#stringsSection #stringsTitle   #voicings

```