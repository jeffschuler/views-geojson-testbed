<?php

/**
 * @file
 * Renders view displays under test scenarios and writes out/<VGJ_TAG>.json.
 *
 * Views are changed in memory only and never saved. Run through capture.sh.
 */

use Drupal\Core\Render\RenderContext;
use Drupal\views\Views;

$tag = getenv('VGJ_TAG');

function vgj_run($view_id, $display, array $ds = [], ?callable $mod = NULL, ?callable $alter = NULL, array $deny = []) {
  \Drupal::entityTypeManager()->getStorage('view')->resetCache();
  \Drupal::service('cache_tags.invalidator')->invalidateTags(['entity_field_info']);
  $GLOBALS['vgj_alter'] = $alter;
  $GLOBALS['vgj_deny'] = $deny;
  $db = \Drupal::database();
  $wid = (int) $db->query('SELECT MAX(wid) FROM {watchdog}')->fetchField();
  $errs = [];
  set_error_handler(function ($no, $msg, $file, $line) use (&$errs) {
    if ($no & (E_DEPRECATED | E_USER_DEPRECATED)) { return TRUE; }
    // Line numbers are left out because they change with unrelated edits.
    $errs[] = basename($file) . ": $msg";
    return TRUE;
  });
  try {
    // A view ID, or an unsaved view entity built by a scenario.
    $view = is_string($view_id) ? Views::getView($view_id) : Views::executableFactory()->get($view_id);
    $view->setDisplay($display);
    $style = $view->display_handler->getOption('style');
    $style['options']['data_source'] = $ds + $style['options']['data_source'];
    $view->display_handler->setOption('style', $style);
    if ($mod) { $mod($view); }
    $build = \Drupal::service('renderer')->executeInRenderContext(new RenderContext(), function () use ($view) {
      $view->preExecute();
      $view->execute();
      return $view->render();
    });
    $out = ['json' => (string) ($build['#markup'] ?? '')];
  }
  catch (\Throwable $e) {
    $out = ['fatal' => get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile())];
  }
  restore_error_handler();
  $GLOBALS['vgj_alter'] = NULL;
  $GLOBALS['vgj_deny'] = [];
  if ($errs) { $out['errors'] = array_values(array_unique($errs)); }
  // Messages the run logged, such as the module's "Invalid WKT" error.
  $log = [];
  foreach ($db->query('SELECT type, message, variables FROM {watchdog} WHERE wid > :wid ORDER BY wid', [':wid' => $wid]) as $entry) {
    $vars = @unserialize($entry->variables, ['allowed_classes' => FALSE]);
    $log[] = $entry->type . ': ' . strip_tags(strtr($entry->message, is_array($vars) ? $vars : []));
  }
  if ($log) { $out['log'] = $log; }
  return $out;
}

$counter = function ($view) {
  $f = $view->display_handler->getOption('fields');
  $f['vgj_row_index'] = ['id' => 'vgj_row_index', 'table' => 'views', 'field' => 'vgj_row_index', 'plugin_id' => 'vgj_row_index', 'label' => 'probe', 'exclude' => FALSE];
  $view->display_handler->setOption('fields', $f);
};
$ws = function ($view) {
  $f = $view->display_handler->getOption('fields');
  $f['title']['alter'] = ['alter_text' => TRUE, 'text' => "  \n   "];
  $view->display_handler->setOption('fields', $f);
};
$emptyProps = function (&$d) { foreach ($d['features'] as &$x) { $x['properties'] = []; } };
$addObj = function (&$d) { $d['features'][] = json_decode('{"type":"Feature","geometry":null,"properties":{"a":1}}'); };
$dropFeatures = function (&$d) { unset($d['features']); };

$r = [];
// Every GeoJSON display of every test view, unchanged. Bbox displays share
// one parsed bbox per request because BBoxArgument caches it in a static, so
// in this single process they all filter on the first bbox parsed.
$views = \Drupal::entityTypeManager()->getStorage('view')->loadMultiple();
ksort($views);
foreach ($views as $v => $view) {
  if (!str_starts_with($v, 'geojson')) { continue; }
  $displays = $view->get('display');
  ksort($displays);
  foreach ($displays as $d => $display) {
    if (in_array($display['display_plugin'], ['geojson_export', 'rest_export'], TRUE)) {
      $r["plain:$v:$d"] = vgj_run($v, $d);
    }
  }
}
$g = ['geojson', 'geojson_export_1'];
$r['counter_unmapped'] = vgj_run(...[...$g, ['name_field' => '', 'description_field' => ''], $counter]);
$r['counter_mapped'] = vgj_run(...[...$g, [], $counter]);
$r['alter_empty_props'] = vgj_run(...[...$g, [], NULL, $emptyProps]);
$r['alter_add_object'] = vgj_run(...[...$g, [], NULL, $addObj]);
$r['alter_unset_features'] = vgj_run(...[...$g, [], NULL, $dropFeatures]);
$r['denied_body'] = vgj_run(...[...$g, [], NULL, NULL, ['body']]);

// Claims from the issue drafts in the module repo's docs/ folder.
// A data source field removed from the view while the style still uses it.
$dropField = fn(string $field) => function ($view) use ($field) {
  $f = $view->display_handler->getOption('fields');
  unset($f[$field]);
  $view->display_handler->setOption('fields', $f);
};
$r['missing_field:geofield'] = vgj_run('geojson', 'geojson_export_1', [], $dropField('field_geofield'));
$r['missing_field:latlon'] = vgj_run('geojson_lat_lons', 'geojson_export_1', [], $dropField('field_latitude'));
$r['missing_field:geolocation'] = vgj_run('geojson_geolocation', 'geojson_export_1', [], $dropField('field_geolocation'));
$r['missing_field:wkt'] = vgj_run('geojson_wkt', 'geojson_export_1', [], $dropField('field_wkt'));
// The lat/lon view's Counter field as the name, and inside a rewrite.
$r['counter_as_name'] = vgj_run('geojson_lat_lons', 'geojson_export_1', ['name_field' => 'counter']);
$r['counter_in_rewrite'] = vgj_run('geojson_lat_lons', 'geojson_export_1', [], function ($view) {
  $f = $view->display_handler->getOption('fields');
  // Tokens only see earlier fields, so put the counter first.
  $f = ['counter' => $f['counter']] + $f;
  $f['title']['alter'] = ['alter_text' => TRUE, 'text' => '{{ counter }}: {{ title }}'];
  $view->display_handler->setOption('fields', $f);
});
// Invalid WKT in rows without an entity: an unsaved view of the dblog table,
// whose newest entry is a linestring that the WKT comma split breaks.
\Drupal::logger('vgj_testbed')->notice('LINESTRING (1 2, 3 4)');
$watchdog = \Drupal\views\Entity\View::load('geojson_wkt')->createDuplicate();
$watchdog->set('base_table', 'watchdog');
$watchdog->set('base_field', 'wid');
$r['wkt_no_entity'] = vgj_run($watchdog, 'geojson_export_1', ['wkt' => 'message', 'name_field' => '', 'description_field' => ''], function ($view) {
  $view->display_handler->setOption('fields', [
    'wid' => ['id' => 'wid', 'table' => 'watchdog', 'field' => 'wid', 'plugin_id' => 'standard', 'label' => 'wid'],
    'message' => ['id' => 'message', 'table' => 'watchdog', 'field' => 'message', 'plugin_id' => 'dblog_message', 'label' => 'message'],
  ]);
  $view->display_handler->setOption('filters', []);
  $view->display_handler->setOption('arguments', []);
  $view->display_handler->setOption('relationships', []);
  $view->display_handler->setOption('sorts', ['wid' => ['id' => 'wid', 'table' => 'watchdog', 'field' => 'wid', 'order' => 'DESC', 'plugin_id' => 'standard']]);
  $view->display_handler->setOption('pager', ['type' => 'some', 'options' => ['items_per_page' => 1, 'offset' => 0]]);
});
// Options that only exist in versions of the module that define them.
$style_source = file_get_contents(\Drupal::service('extension.list.module')->getPath('views_geojson') . '/src/Plugin/views/style/GeoJson.php');
if (str_contains($style_source, 'omit_empty_main_fields')) {
  $L = ['use_field_labels' => TRUE]; $O = ['omit_empty_main_fields' => TRUE]; $B = $L + $O;
  $r['labels'] = vgj_run(...[...$g, $L]);
  $r['omit'] = vgj_run(...[...$g, $O]);
  $r['both'] = vgj_run(...[...$g, $B]);
  $r['omit_unmapped_no_attrs'] = vgj_run('geojson', 'geojson_export_1', $O + ['name_field' => '', 'description_field' => ''], function ($view) {
    $f = $view->display_handler->getOption('fields');
    foreach (['nid', 'title', 'body'] as $k) { $f[$k]['exclude'] = TRUE; }
    $view->display_handler->setOption('fields', $f);
  });
  $r['omit_whitespace_title'] = vgj_run(...[...$g, $O, $ws]);
  $r['labels_denied_body'] = vgj_run(...[...$g, $L, NULL, NULL, ['body']]);
  $r['omit_denied_body'] = vgj_run(...[...$g, $O, NULL, NULL, ['body']]);
  $r['both_multigeo'] = vgj_run('geojson', 'geojson_export_3', $B);
  $r['omit_alter_object'] = vgj_run(...[...$g, $O, NULL, $addObj]);
}
@mkdir(dirname(__DIR__) . '/out');
file_put_contents(dirname(__DIR__) . "/out/$tag.json", json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo "wrote " . count($r) . " scenarios\n";
