#!/usr/bin/env bash
#
# Rehace los íconos de public/ a partir de resources/marca/logo.svg.
#
#   bash resources/marca/generar-iconos.sh
#
# Rasteriza con Chrome headless (GD no lee SVG) y empaqueta el .ico con PHP.
# Si cambian los íconos, hay que subirles el ?v= en app.blade.php y en el
# manifest (public/manifest.webmanifest): el CDN de Hostinger cachea 7 días los
# estáticos de URL fija.
set -euo pipefail

cd "$(dirname "$0")/../.."
LOGO="$(pwd -W 2>/dev/null || pwd)/resources/marca/logo.svg"
FONDO='#1F1530'

CHROME="${CHROME:-/c/Program Files/Google/Chrome/Application/chrome.exe}"
[ -x "$CHROME" ] || CHROME="$(command -v google-chrome || command -v chromium)"

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
TMPW="$(cd "$TMP" && (pwd -W 2>/dev/null || pwd))"

# render <lado> <salida.png> <fondo|transparente> <aire en px>
render() {
    local lado=$1 salida=$2 fondo=$3 aire=$4
    local caja=$((lado - 2 * aire))
    local bg='transparent'
    [ "$fondo" != transparente ] && bg="$fondo"

    cat > "$TMP/i.html" <<HTML
<html><body style="margin:0;width:${lado}px;height:${lado}px;background:${bg};display:flex;align-items:center;justify-content:center">
<img src="file:///${LOGO}" width="${caja}" height="${caja}">
</body></html>
HTML
    "$CHROME" --headless=new --disable-gpu --hide-scrollbars \
        --default-background-color=00000000 \
        --window-size="${lado},${lado}" \
        --screenshot="$TMPW/out.png" "file:///$TMPW/i.html" 2>/dev/null
    mv "$TMP/out.png" "$salida"
}

cp resources/marca/logo.svg public/favicon.svg
# El logo a color, para usar donde haga falta (mails, documentos, otras webs).
mkdir -p public/img
cp resources/marca/logo.svg public/img/logo.svg

# Apple no respeta la transparencia: le pone fondo negro. Va con el fondo de la marca.
render 180 public/apple-touch-icon.png "$FONDO" 16

# Los de la PWA (manifest). El maskable lleva aire: Android lo recorta en
# círculo o en «squircle», y lo que quede fuera del 80 % central se pierde.
mkdir -p public/icons
render 192 public/icons/icon-192.png "$FONDO" 14
render 512 public/icons/icon-512.png "$FONDO" 36
render 512 public/icons/icon-maskable-512.png "$FONDO" 80

render 32 "$TMP/32.png" transparente 0
render 16 "$TMP/16.png" transparente 0

# Un .ico es un directorio de imágenes; desde Vista acepta PNG adentro tal cual.
php -r '
$pngs = array_slice($argv, 2);
$dir = pack("vvv", 0, 1, count($pngs));
$datos = "";
$offset = 6 + 16 * count($pngs);
foreach ($pngs as $png) {
    $b = file_get_contents($png);
    [$w, $h] = getimagesize($png);
    $dir .= pack("CCCCvvVV", $w % 256, $h % 256, 0, 0, 1, 32, strlen($b), $offset);
    $datos .= $b;
    $offset += strlen($b);
}
file_put_contents($argv[1], $dir.$datos);
' public/favicon.ico "$TMP/32.png" "$TMP/16.png"

echo "Listo: public/favicon.svg, public/favicon.ico, public/apple-touch-icon.png y public/icons/*"
