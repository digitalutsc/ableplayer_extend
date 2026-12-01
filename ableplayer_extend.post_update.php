<?php

/**
 * @file
 * Post update functions for Ableplayer Extend.
 */

/**
 * Store the formatter settings with the types of the new config schema.
 */
function ableplayer_extend_post_update_formatter_settings_schema_types() {
  // Displays saved before the module had a schema store the checkboxes as
  // '1' strings or 0 integers. Saving a display casts them to booleans.
  // ConfigEntityUpdater is not used: on Drupal 10 it saves entities as
  // trusted data, which skips the cast.
  $storage = \Drupal::entityTypeManager()->getStorage('entity_view_display');
  foreach ($storage->loadMultiple() as $display) {
    foreach ($display->getComponents() as $component) {
      if (isset($component['third_party_settings']['ableplayer_extend'])) {
        $display->save();
        break;
      }
    }
  }
}
