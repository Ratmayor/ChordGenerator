# Generador de Acordes PNG (Cuerdas y Piano)

Herramienta web en PHP (GD + ZipArchive) para generar diagramas de acordes en PNG y descargarlos en lote como `.zip`, con soporte para afinaciones de cuerda, inversiones de piano y vaciado de caché.

- index.php — Interfaz, lógica de acordes (cuerdas y piano) y exportación ZIP.
- render.php — Renderizado GD con caché y títulos en TTF.
- zip.php — Empaquetado masivo en ZIP.
- clear_cache.php — Limpieza manual de cache/.
- DejaVuSans.ttf — Fuente usada para títulos y cifrados (revisa que su propia licencia permita redistribuirla en el repo).   

LICENSE — Texto oficial de GNU GPL v3.LICENSE-OUTPUTS.md (o sección dedicada en README.md) — Declaración de uso público / CC0 para los PNG generados..gitignore — Para no subir basura local ni archivos generados.

## Requisitos
- PHP 7.3+ con extensiones `gd` y `zip` habilitadas.
- Servidor web (Apache / AppServ o similar).

## Uso rápido
1. Copia los archivos a la carpeta de tu servidor web.
2. Verifica que `cache/` tenga permisos de escritura para el servidor[cite: 1, 2].
3. Abre `index.php` en el navegador[cite: 3].

## Licencias
- **Código fuente:** GNU GPL v3.0 (`LICENSE`).
- **Imágenes / PNG generados:** Entero uso público / CC0 1.0 (`LICENSE-OUTPUTS.md`).

## Referencia de usorender.php
Es el endpoint interno que recibe la definición de un diagrama de acorde en JSON por POST, genera el PNG con GD y DejaVuSans.ttf, gestiona la caché en disco y devuelve image/png (o un error HTTP/texto si falta algo).

## Endpoint y cabeceras
- **Método: POST
- **Ruta: render.php (mismo directorio que index.php y zip.php)
- **Request Content-Type: application/json
- **Response exitosa: 200 OK con Content-Type: image/png (bytes PNG, idealmente con chunk tEXt de licencia si lo activaste)   - **Response de error: código 4xx/5xx con mensaje de texto (el frontend lo muestra en .err)

## Payloads JSON soportados.
- **Diagrama de cuerdas (type: "strings")
Usado para guitarra, cuatro venezolano, bajo, ukulele o afinaciones personalizadas.

{
  "type": "strings",
  "title": "Bm",
  "tuning": ["E2", "A2", "D3", "G3", "B3", "E4"],
  "frets": [-1, 2, 4, 4, 3, 2],
  "fingers": [null, 1, 3, 4, 2, 1],
  "barres": [
    { "fret": 2, "fromString": 1, "toString": 5, "finger": 1 }
  ],
  "baseFret": 1,
  "fretCount": 4
}

- **type: "strings"title: texto dibujado en el encabezado del PNG (por ejemplo, "Bm" o "D/F#").
- **tuning: arreglo de notas de grave a aguda (o en el orden visual configurado en index.php).
- **frets: traste por cuerda; -1 muteada/X, 0 al aire, 1..N traste pisado.
- **fingers: dedo sugerido por cuerda (1–4 o null).
- **barres: cejillas (fret, fromString, toString, finger).
- **baseFret / fretCount: traste inicial y cantidad de trastes visibles (4 en la vista estándar).

##2. Diagrama de piano (type: "piano")
Usado para posición fundamental e inversiones (inv1, inv2).

{
  "type": "piano",
  "title": "C/E",
  "octaves": 2,
  "keys": [4, 7, 12, 16, 19]
}

- **type: "piano"title: etiqueta superior del teclado.
- **octaves: octavas renderizadas (2 en index.php).
- **keys: índices de teclas activas dentro del rango de octavas (0 a octaves * 12 - 1).

##Caché, colores y reutilización interna
- **Clave de caché: en tu flujo se calcula un hash a partir de la versión de caché y el payload JSON serializado, guardando el PNG en cache/<hash>.png.
- **Invalidación tras editar colores: si cambias el color de las teclas en renderPiano() (RGB/HEX), incrementa la versión de caché o ejecuta clear_cache.php para no servir PNGs viejos.
- **Modo de pruebas sin pisar caché: si añadiste el interruptor por query/flag (nocache / color), evita escribir o leer cache/ durante las pruebas de tonalidad.
- **Reutilización desde zip.php: zip.php lee los archivos ya cacheados o invoca las funciones de renderizado (renderStrings / renderPiano) para completar los faltantes antes de cerrar el ZIP.

##Ejemplos rápidos de invocación
curl (prueba directa desde consola)

Bash:
curl -sS -X POST http://localhost/chords/render.php \
  -H "Content-Type: application/json" \
  -d '{"type":"piano","title":"D#","octaves":2,"keys":[3,7,10,15,19]}' \
  --output ds_p.png

fetch (desde el navegador) JavaScrip:

tconst res = await fetch('render.php', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify({ type: 'piano', title: 'A', octaves: 2, keys: [9, 13, 16, 21] })
});
const blob = await res.blob();

##Notas operativas y de mantenimiento
- **Permisos y rutas: cache/ debe existir y tener permisos de escritura para el usuario de Apache/PHP; DejaVuSans.ttf debe ser legible en la ruta esperada por GD.
- **Sin acoplamiento al nombre de salida: render.php no decide el nombre final bm_g.png o ds_p.png; ese mapeo ocurre en el cliente (buildChordFilename) y al empaquetar en zip.php.
- **Pendiente de verificar en tu copia local: como no pegué el render.php íntegro en este chat, confirma los nombres exactos de las claves de color/versión y si tu zip.php ya importa las funciones desde una librería compartida en vez de recortar render.php
