<?php

namespace Drupal\views_geojson_testbed\Plugin\views\field;

use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * Outputs view->row_index, or UNSET if it's missing at render time.
 *
 * @ViewsField("vgj_row_index")
 */
class RowIndexProbe extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  public function query() {}

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    return isset($this->view->row_index) ? 'row' . $this->view->row_index : 'UNSET';
  }

}
