#!/usr/bin/env bash
# Records current module output under a tag: capture.sh <tag>
set -euo pipefail
tag="${1:?usage: capture.sh <tag>}"
cd "$(dirname "$0")/../../../../.."
rel=web/modules/custom/views_geojson_testbed
out="$rel/out/http-$tag"

ddev mutagen sync
ddev drush cr
# Every display has its own path. Each request is a separate PHP process, so
# unlike the harness, bbox displays don't share a cached bbox.
paths=(
  geojson/geofields.geojson
  geojson/multi-geofields.geojson
  rest/geofields.geojson
  geojson/geofields-bbox-colorado.geojson
  geojson/geofields-bbox-colorado-full.geojson
  geojson/geofields-bbox-query.geojson
  'geojson/geofields-bbox-query.geojson?bbox=-109.06,36.99,-102.04,41.00'
  geojson/latlons.geojson
  geojson/latlons-bbox-colorado.geojson
  rest/latlons.geojson
  geojson/wkt.geojson
  geojson/wkt-bbox-colorado.geojson
  geojson/geolocation.geojson
  geojson/geolocation-bbox-colorado.geojson
)
rm -rf "$out"
mkdir -p "$out"
for path in "${paths[@]}"; do
  name=$(echo "$path" | tr '/?=,' '____')
  resp=$(ddev exec "curl -s -w '\n%{http_code} %{content_type}' 'http://localhost/$path'")
  meta=${resp##*$'\n'}
  body=${resp%$'\n'*}
  # HTML error pages vary between requests, so keep only their status.
  case "$meta" in *json*) ;; *) body='(non-JSON body omitted)' ;; esac
  printf '%s\n%s\n' "$body" "$meta" > "$out/$name.txt"
done
ddev exec "VGJ_TAG=$tag vendor/bin/drush php:script $rel/scripts/harness.php"
ddev mutagen sync
