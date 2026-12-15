<?php

namespace Drupal\Tests\ableplayer_extend\Kernel;

use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Form\FormState;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the formatter settings, field preprocessing and library alter.
 *
 * The Able Player formatters render a file field of an entity_test entity
 * here. The video formatter needs the ableplayer_sign_language field that
 * Able Player adds to video media types, so the entity has it too.
 *
 * @group ableplayer_extend
 */
#[RunTestsInSeparateProcesses]
class AbleplayerExtendKernelTest extends KernelTestBase {

  use UserCreationTrait;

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
   * The entity with an audio and a video file.
   *
   * @var \Drupal\entity_test\Entity\EntityTest
   */
  protected EntityTest $entity;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('entity_test');
    $this->installSchema('file', ['file_usage']);
    // Uninstalling a module deletes its rows from users_data.
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['system', 'field', 'file']);

    // The extensions make the Able Player formatters applicable.
    $fields = [
      'field_audio' => 'mp3',
      'field_video' => 'mp4',
      'ableplayer_sign_language' => 'mp4',
    ];
    foreach ($fields as $field_name => $extensions) {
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
    // Public files are shown to users with "access content".
    $this->setUpCurrentUser([], ['access content']);
    $audio = File::create([
      'uri' => 'public://sample.mp3',
      'filename' => 'sample.mp3',
      'filemime' => 'audio/mpeg',
      'status' => 1,
    ]);
    $audio->save();
    $video = File::create([
      'uri' => 'public://sample.mp4',
      'filename' => 'sample.mp4',
      'filemime' => 'video/mp4',
      'status' => 1,
    ]);
    $video->save();
    $this->entity = EntityTest::create([
      'name' => 'Recording',
      'field_audio' => $audio,
      'field_video' => $video,
    ]);
    $this->entity->save();
  }

  /**
   * Saves the default display with the given field components.
   *
   * @param array $components
   *   Component options keyed by field name.
   */
  protected function setDisplay(array $components): void {
    $display = EntityViewDisplay::load('entity_test.entity_test.default')
      ?? EntityViewDisplay::create([
        'targetEntityType' => 'entity_test',
        'bundle' => 'entity_test',
        'mode' => 'default',
        'status' => TRUE,
      ]);
    foreach (['field_audio', 'field_video', 'ableplayer_sign_language'] as $field_name) {
      $display->removeComponent($field_name);
    }
    foreach ($components as $field_name => $options) {
      $display->setComponent($field_name, $options);
    }
    $display->save();
  }

  /**
   * Renders the entity and returns its attachments and markup.
   *
   * @return array
   *   An array with the bubbled #attached array and the markup.
   */
  protected function renderEntity(): array {
    $this->container->get('entity.memory_cache')->deleteAll();
    $entity = EntityTest::load($this->entity->id());
    $build = $this->container->get('entity_type.manager')
      ->getViewBuilder('entity_test')
      ->view($entity, 'default');
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    return [$build['#attached'] ?? [], $html];
  }

  /**
   * Tests the settings shown to the audio formatter, filled from the display.
   */
  public function testAudioPlayerSettings(): void {
    $this->setDisplay([
      'field_audio' => [
        'type' => 'ableplayer_audio',
        'third_party_settings' => [
          'ableplayer_extend' => [
            'display_ableplayer_transcript_audio' => TRUE,
            'show_timestamp_audio' => FALSE,
          ],
        ],
      ],
    ]);
    [$attached, $html] = $this->renderEntity();
    $this->assertStringContainsString('<audio data-able-player', $html);
    $this->assertStringContainsString('sample.mp3', $html);
    $this->assertContains('ableplayer_extend/ableplayer_extend.transcript_position', $attached['library']);
    $this->assertSame(1, $attached['drupalSettings']['display_ableplayer_transcript']);
    $this->assertSame(0, $attached['drupalSettings']['show_timestamp']);
  }

  /**
   * Tests the settings shown to the video formatter, filled from the display.
   */
  public function testVideoPlayerSettings(): void {
    $this->setDisplay([
      'field_video' => [
        'type' => 'ableplayer_video',
        'third_party_settings' => [
          'ableplayer_extend' => [
            'display_ableplayer_transcript_video' => FALSE,
            'show_timestamp_video' => TRUE,
          ],
        ],
      ],
    ]);
    [$attached, $html] = $this->renderEntity();
    $this->assertStringContainsString('<video data-able-player', $html);
    $this->assertStringContainsString('sample.mp4', $html);
    $this->assertContains('ableplayer_extend/ableplayer_extend.transcript_position', $attached['library']);
    $this->assertSame(0, $attached['drupalSettings']['display_ableplayer_transcript']);
    $this->assertSame(1, $attached['drupalSettings']['show_timestamp']);
  }

  /**
   * Tests a player whose formatter has no settings from this module.
   */
  public function testPlayerWithoutSettings(): void {
    $this->setDisplay(['field_audio' => ['type' => 'ableplayer_audio']]);
    [$attached] = $this->renderEntity();
    $this->assertContains('ableplayer_extend/ableplayer_extend.transcript_position', $attached['library']);
    $this->assertArrayNotHasKey('display_ableplayer_transcript', $attached['drupalSettings'] ?? []);
    $this->assertArrayNotHasKey('show_timestamp', $attached['drupalSettings'] ?? []);
  }

  /**
   * Tests that other formatters get nothing from this module.
   */
  public function testOtherFormatter(): void {
    $this->setDisplay(['field_audio' => ['type' => 'file_audio']]);
    [$attached, $html] = $this->renderEntity();
    $this->assertStringContainsString('<audio', $html);
    $this->assertNotContains('ableplayer_extend/ableplayer_extend.transcript_position', $attached['library'] ?? []);
    $this->assertArrayNotHasKey('display_ableplayer_transcript', $attached['drupalSettings'] ?? []);
  }

  /**
   * Tests a player field with no file, or whose file is gone.
   */
  public function testMissingFile(): void {
    $this->setDisplay([
      'field_audio' => [
        'type' => 'ableplayer_audio',
        'third_party_settings' => [
          'ableplayer_extend' => [
            'display_ableplayer_transcript_audio' => TRUE,
            'show_timestamp_audio' => TRUE,
          ],
        ],
      ],
    ]);
    File::load($this->entity->field_audio->target_id)->delete();
    [$attached, $html] = $this->renderEntity();
    $this->assertStringNotContainsString('<audio', $html);
    $this->assertNotContains('ableplayer_extend/ableplayer_extend.transcript_position', $attached['library'] ?? []);

    $this->entity->set('field_audio', NULL)->save();
    [, $html] = $this->renderEntity();
    $this->assertStringNotContainsString('<audio', $html);
  }

  /**
   * Tests a video formatter that kept the audio formatter's settings.
   *
   * Field UI keeps a formatter's third-party settings when only its type is
   * changed, so a field switched from Ableplayer Audio to Ableplayer Video
   * has this module's audio keys and none of the video keys.
   */
  public function testSettingsOfTheOtherFormatter(): void {
    $this->setDisplay([
      'field_video' => [
        'type' => 'ableplayer_video',
        'third_party_settings' => [
          'ableplayer_extend' => [
            'display_ableplayer_transcript_audio' => TRUE,
            'show_timestamp_audio' => TRUE,
          ],
        ],
      ],
    ]);
    [$attached, $html] = $this->renderEntity();
    $this->assertStringContainsString('<video data-able-player', $html);
    $this->assertContains('ableplayer_extend/ableplayer_extend.transcript_position', $attached['library']);
    $this->assertSame(0, $attached['drupalSettings']['display_ableplayer_transcript']);
    $this->assertSame(0, $attached['drupalSettings']['show_timestamp']);
  }

  /**
   * Tests the checkboxes this module adds to the Able Player formatters.
   */
  public function testThirdPartySettingsForm(): void {
    $manager = $this->container->get('plugin.manager.field.formatter');
    $form_state = new FormState();

    $expected = [
      'ableplayer_audio' => ['display_ableplayer_transcript_audio', 'show_timestamp_audio'],
      'ableplayer_video' => ['display_ableplayer_transcript_video', 'show_timestamp_video'],
    ];
    foreach ($expected as $formatter => [$transcript, $timestamp]) {
      $field_name = $formatter === 'ableplayer_audio' ? 'field_audio' : 'field_video';
      $field_definition = FieldConfig::loadByName('entity_test', 'entity_test', $field_name);
      $this->assertSame($formatter, $manager->getInstance([
        'field_definition' => $field_definition,
        'view_mode' => 'default',
        'configuration' => ['type' => $formatter],
      ])->getPluginId());
      $plugin = $manager->getInstance([
        'field_definition' => $field_definition,
        'view_mode' => 'default',
        'configuration' => [
          'type' => $formatter,
          'third_party_settings' => [
            'ableplayer_extend' => [$transcript => TRUE, $timestamp => FALSE],
          ],
        ],
      ]);
      $element = ableplayer_extend_field_formatter_third_party_settings_form($plugin, $field_definition, 'default', [], $form_state);
      $this->assertSame([$transcript, $timestamp], array_keys($element), $formatter);
      $this->assertSame('checkbox', $element[$transcript]['#type']);
      $this->assertSame('Display Transcript Container by Default', (string) $element[$transcript]['#title']);
      $this->assertTrue($element[$transcript]['#default_value']);
      $this->assertSame('checkbox', $element[$timestamp]['#type']);
      $this->assertSame('Display Cue Timestamp', (string) $element[$timestamp]['#title']);
      $this->assertFalse($element[$timestamp]['#default_value']);
    }

    // A formatter without settings yet, and a formatter of another module.
    $field_definition = FieldConfig::loadByName('entity_test', 'entity_test', 'field_audio');
    $plugin = $manager->getInstance([
      'field_definition' => $field_definition,
      'view_mode' => 'default',
      'configuration' => ['type' => 'ableplayer_audio'],
    ]);
    $element = ableplayer_extend_field_formatter_third_party_settings_form($plugin, $field_definition, 'default', [], $form_state);
    $this->assertNull($element['display_ableplayer_transcript_audio']['#default_value']);
    $plugin = $manager->getInstance([
      'field_definition' => $field_definition,
      'view_mode' => 'default',
      'configuration' => ['type' => 'file_audio'],
    ]);
    $this->assertSame([], ableplayer_extend_field_formatter_third_party_settings_form($plugin, $field_definition, 'default', [], $form_state));
  }

  /**
   * Tests the fixes added to Able Player's library, and the own one.
   */
  public function testLibraries(): void {
    $discovery = $this->container->get('library.discovery');
    $path = $this->container->get('extension.list.module')->getPath('ableplayer_extend');

    $library = $discovery->getLibraryByName('ableplayer', 'ableplayer');
    $files = array_column($library['js'], 'data');
    $this->assertContains($path . '/js/ableplayer_speech_init.js', $files);
    $ableplayer_js = $this->container->get('extension.list.module')->getPath('ableplayer') . '/js/ableplayer.min.js';
    $this->assertContains($ableplayer_js, $files);
    // The fix wraps AblePlayer, so it must load after ableplayer.min.js.
    $this->assertGreaterThan(array_search($ableplayer_js, $files), array_search($path . '/js/ableplayer_speech_init.js', $files));
    $this->assertContains($path . '/js/ableplayer_vtt_line_endings.js', $files);
    $this->assertGreaterThan(array_search($ableplayer_js, $files), array_search($path . '/js/ableplayer_vtt_line_endings.js', $files));

    // Able Player's other libraries are unchanged.
    $vimeo = $discovery->getLibraryByName('ableplayer', 'ableplayer-vimeo');
    $this->assertSame(['https://player.vimeo.com/api/player.js'], array_column($vimeo['js'], 'data'));

    $own = $discovery->getLibraryByName('ableplayer_extend', 'ableplayer_extend.transcript_position');
    $this->assertSame([$path . '/js/ableplayer_transcript_placement.js'], array_column($own['js'], 'data'));
    $this->assertSame([$path . '/css/ableplayer_transcript.css'], array_column($own['css'], 'data'));
    $this->assertSame(['core/drupal', 'core/jquery', 'core/once'], $own['dependencies']);
  }

  /**
   * Tests uninstalling the module drops its settings and keeps the display.
   */
  public function testUninstall(): void {
    $this->setDisplay([
      'field_audio' => [
        'type' => 'ableplayer_audio',
        'third_party_settings' => [
          'ableplayer_extend' => [
            'display_ableplayer_transcript_audio' => TRUE,
            'show_timestamp_audio' => TRUE,
          ],
        ],
      ],
    ]);
    $display = EntityViewDisplay::load('entity_test.entity_test.default');
    $this->assertContains('ableplayer_extend', $display->getDependencies()['module']);

    $this->container->get('module_installer')->uninstall(['ableplayer_extend']);
    $display = EntityViewDisplay::load('entity_test.entity_test.default');
    $this->assertNotNull($display);
    $component = $display->getComponent('field_audio');
    $this->assertSame('ableplayer_audio', $component['type']);
    $this->assertArrayNotHasKey('ableplayer_extend', $component['third_party_settings']);
  }

}
