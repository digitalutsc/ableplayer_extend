<?php

namespace Drupal\Tests\ableplayer_extend\Kernel;

use Drupal\Core\Config\Schema\SchemaCheckTrait;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Entity\Entity\EntityViewMode;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the post update that fixes the types of stored formatter settings.
 *
 * @group ableplayer_extend
 */
#[RunTestsInSeparateProcesses]
class FormatterSettingsUpdateTest extends KernelTestBase {

  use SchemaCheckTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'entity_test',
    'ableplayer',
    'ableplayer_extend',
  ];

  /**
   * {@inheritdoc}
   *
   * The test stores settings that don't match the schema, as old sites do.
   */
  // phpcs:ignore DrupalPractice.Objects.StrictSchemaDisabled.StrictConfigSchema
  protected $strictConfigSchema = FALSE;

  /**
   * Displays saved before the schema are valid after the update.
   */
  public function testUpdate(): void {
    $this->installEntitySchema('entity_test');
    foreach (['field_audio' => 'mp3', 'field_video' => 'mp4', 'field_other' => 'mp3'] as $field_name => $extensions) {
      FieldStorageConfig::create([
        'field_name' => $field_name,
        'entity_type' => 'entity_test',
        'type' => 'file',
      ])->save();
      FieldConfig::create([
        'field_name' => $field_name,
        'entity_type' => 'entity_test',
        'bundle' => 'entity_test',
        'settings' => ['file_extensions' => $extensions],
      ])->save();
    }
    EntityViewDisplay::create([
      'targetEntityType' => 'entity_test',
      'bundle' => 'entity_test',
      'mode' => 'default',
      'status' => TRUE,
    ])
      ->setComponent('field_audio', ['type' => 'ableplayer_audio'])
      ->setComponent('field_video', ['type' => 'ableplayer_video'])
      ->save();
    // A display without this module's settings.
    EntityViewMode::create([
      'id' => 'entity_test.full',
      'targetEntityType' => 'entity_test',
      'label' => 'Full',
    ])->save();
    EntityViewDisplay::create([
      'targetEntityType' => 'entity_test',
      'bundle' => 'entity_test',
      'mode' => 'full',
      'status' => TRUE,
    ])->setComponent('field_other', ['type' => 'file_audio'])->save();

    // The values as the sites store them: '1' for checked boxes (most
    // sites), 0 for unchecked ones (fjt, griot).
    $name = 'core.entity_view_display.entity_test.entity_test.default';
    $data = $this->config($name)->getRawData();
    $data['content']['field_audio']['third_party_settings']['ableplayer_extend'] = [
      'display_ableplayer_transcript_audio' => '1',
      'show_timestamp_audio' => '1',
    ];
    $data['content']['field_video']['third_party_settings']['ableplayer_extend'] = [
      'display_ableplayer_transcript_video' => 0,
      'show_timestamp_video' => '1',
    ];
    $this->config($name)->setData($data)->save(TRUE);
    $typed = $this->container->get('config.typed');
    $this->assertIsArray($this->checkConfigSchema($typed, $name, $this->config($name)->getRawData()));
    $other = 'core.entity_view_display.entity_test.entity_test.full';
    $other_data = $this->config($other)->getRawData();

    $this->container->get('module_handler')->loadInclude('ableplayer_extend', 'php', 'ableplayer_extend.post_update');
    ableplayer_extend_post_update_formatter_settings_schema_types();

    $data = $this->config($name)->getRawData();
    $this->assertSame([
      'display_ableplayer_transcript_audio' => TRUE,
      'show_timestamp_audio' => TRUE,
    ], $data['content']['field_audio']['third_party_settings']['ableplayer_extend']);
    $this->assertSame([
      'display_ableplayer_transcript_video' => FALSE,
      'show_timestamp_video' => TRUE,
    ], $data['content']['field_video']['third_party_settings']['ableplayer_extend']);
    $this->assertTrue($this->checkConfigSchema($typed, $name, $data));
    $this->assertSame($other_data, $this->config($other)->getRawData());
  }

}
