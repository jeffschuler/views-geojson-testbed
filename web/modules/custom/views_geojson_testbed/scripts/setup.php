<?php

/**
 * @file
 * Creates the temporary content that scenarios need. Take a snapshot first.
 *
 * The bbox displays filter on Colorado, roughly -109.06,36.99,-102.04,41.00,
 * so each data source has content inside and outside it.
 */

use Drupal\node\Entity\Node;

$nodes = [
  // Geofield.
  ['place_with_geofield', 'TEMP no body', ['field_geofield' => 'POINT (-105 40)']],
  ['place_with_geofield', '42', ['body' => ['value' => 'Has body', 'format' => 'plain_text'], 'field_geofield' => 'LINESTRING (-105 40, -104 41)']],
  // Overlaps Colorado but its centroid is outside, so point logic excludes it
  // and full-geometry logic includes it.
  ['place_with_geofield', 'Straddles border', ['field_geofield' => 'POLYGON ((-102.5 38, -99 38, -99 39, -102.5 39, -102.5 38))']],
  ['place_with_geofield', 'Outside Colorado', ['field_geofield' => 'POINT (-93 45)']],
  // Lat/lon.
  ['lat_lon_points', 'TEMP latlon', ['field_latitude' => 39.7, 'field_longitude' => -105.2]],
  ['lat_lon_points', 'Outside Colorado latlon', ['field_latitude' => 45, 'field_longitude' => -93]],
  // Geolocation.
  ['geolocation_place', 'Geolocation inside', ['field_geolocation' => ['lat' => 39.7, 'lng' => -105.2]]],
  ['geolocation_place', 'Geolocation outside', ['field_geolocation' => ['lat' => 45, 'lng' => -93]]],
  // WKT. The module splits WKT on commas for multivalue fields (#3099605),
  // which breaks linestrings and polygons (#3332457).
  ['wkt_place', 'WKT point', ['field_wkt' => ['POINT (-105 40)']]],
  ['wkt_place', 'WKT linestring', ['field_wkt' => ['LINESTRING (-105 40, -104 41)']]],
  ['wkt_place', 'WKT multivalue', ['field_wkt' => ['POINT (-105 40)', 'POINT (-93 45)']]],
  ['wkt_place', 'WKT invalid', ['field_wkt' => ['NOT WKT']]],
];

foreach ($nodes as [$type, $title, $values]) {
  Node::create(['type' => $type, 'title' => $title, 'status' => 1] + $values)->save();
}
echo "nodes: ", \Drupal::entityQuery('node')->accessCheck(FALSE)->count()->execute(), "\n";
