# Generador de Acordes PNG (Cuerdas y Piano)

Herramienta web en PHP (GD + ZipArchive) para generar diagramas de acordes en PNG y descargarlos en lote como `.zip`, con soporte para afinaciones de cuerda, inversiones de piano y vaciado de caché.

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
