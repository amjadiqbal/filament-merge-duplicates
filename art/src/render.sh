#!/bin/zsh
# Rebuild every image in art/ from these sources (Playwright + Chrome; fonts in fonts/, OFL).
cd "${0:A:h}"
export PLAYWRIGHT_CORE=${PLAYWRIGHT_CORE:-$(npm root -g)/@playwright/mcp/node_modules/playwright-core}
cp icon.svg ../icon.svg
node shot.cjs icon.svg ../icon.png 512 512 t
node shot.cjs 'art.html#hero' ../hero.png 2560 1280
cp ../hero.png ../banner-light.png
node shot.cjs 'art.html#banner-dark' ../banner-dark.png 2560 1280
node shot.cjs 'art.html#strip' ../banner-strip-light.png 1200 300
node shot.cjs 'art.html#strip-dark' ../banner-strip-dark.png 1200 300
node shot.cjs 'art.html#social' ../social-preview.png 1280 640
node shot.cjs 'art.html#dir' ../filament-directory.jpg 2560 1440
for f in ../*.png ../*.jpg; do echo "$f $(magick identify -format '%wx%h %b' $f)"; done
python3 -I brown_scan.py ../*.png ../*.jpg
