<?php

namespace Drupal\Tests\ableplayer_extend\Functional;

use Drupal\Core\Config\Schema\SchemaCheckTrait;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Url;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests Able Player audio and video media pages with this module's settings.
 *
 * As on the sites, the audio and video media types exist before Able Player
 * is installed, so Able Player adds its caption, chapter, description, sign
 * language and poster fields to them.
 *
 * @group ableplayer_extend
 */
#[RunTestsInSeparateProcesses]
class AbleplayerExtendMediaTest extends BrowserTestBase {

  use MediaTypeCreationTrait;
  use SchemaCheckTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['field_ui', 'media', 'file'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   *
   * Able Player's install hook switches the video form display's caption
   * widget to media_library_widget but keeps the autocomplete widget's
   * settings, which fails the schema check. That is Able Player's config;
   * this module's own config is checked in testManageDisplay() and in the
   * kernel tests, which keep strict checking.
   */
  // phpcs:ignore DrupalPractice.Objects.StrictSchemaDisabled.StrictConfigSchema
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['audio' => 'audio_file', 'video' => 'video_file'] as $id => $source) {
      $this->createMediaType($source, ['id' => $id, 'label' => ucfirst($id)]);
      EntityViewDisplay::create([
        'targetEntityType' => 'media',
        'bundle' => $id,
        'mode' => 'default',
        'status' => TRUE,
      ])->setComponent("field_media_{$id}_file", ['type' => "file_{$id}"])->save();
    }
    $this->container->get('module_installer')->install(['ableplayer_extend']);
    $this->rebuildContainer();
    $this->config('media.settings')->set('standalone_url', TRUE)->save();
    $this->container->get('router.builder')->rebuild();
    // The media pages and their files are public.
    Role::load(RoleInterface::ANONYMOUS_ID)
      ->grantPermission('view media')
      ->grantPermission('access content')
      ->save();
  }

  /**
   * Creates a public file.
   *
   * @param string $filename
   *   The file name.
   * @param string $content
   *   The file content.
   *
   * @return \Drupal\file\FileInterface
   *   The saved, permanent file.
   */
  protected function createFile(string $filename, string $content = 'x'): FileInterface {
    file_put_contents('public://' . $filename, $content);
    $file = File::create(['uri' => 'public://' . $filename, 'status' => 1]);
    $file->save();
    return $file;
  }

  /**
   * Creates a media item of a type with its source file.
   *
   * @param string $type
   *   The media type: audio or video.
   * @param string $filename
   *   The source file name.
   * @param array $values
   *   Other field values.
   *
   * @return \Drupal\media\MediaInterface
   *   The saved media item.
   */
  protected function createMediaItem(string $type, string $filename, array $values = []): MediaInterface {
    $media = Media::create($values + [
      'bundle' => $type,
      'name' => ucfirst($type) . ' item',
      "field_media_{$type}_file" => $this->createFile($filename),
    ]);
    $media->save();
    return $media;
  }

  /**
   * Sets the Able Player formatter and this module's settings on a type.
   *
   * @param string $type
   *   The media type: audio or video.
   * @param array $settings
   *   The third-party settings of this module, as stored on the sites.
   */
  protected function setPlayerSettings(string $type, array $settings): void {
    $display = EntityViewDisplay::load("media.$type.default");
    $component = $display->getComponent("field_media_{$type}_file");
    $component['type'] = "ableplayer_$type";
    $component['third_party_settings']['ableplayer_extend'] = $settings;
    $display->setComponent("field_media_{$type}_file", $component)->save();
  }

  /**
   * Returns the drupalSettings of the current page.
   *
   * @return array
   *   The decoded settings.
   */
  protected function getDrupalSettingsOfPage(): array {
    $element = $this->getSession()->getPage()->find('css', 'script[data-drupal-selector="drupal-settings-json"]');
    $this->assertNotNull($element, 'The page has drupalSettings.');
    return json_decode($element->getText(), TRUE);
  }

  /**
   * Asserts that the page loads this module's scripts and style.
   */
  protected function assertPlayerAssets(): void {
    $html = $this->getSession()->getPage()->getContent();
    $this->assertMatchesRegularExpression('#ableplayer/js/ableplayer\.min\.js.*ableplayer_extend/js/ableplayer_speech_init\.js#s', $html);
    $this->assertMatchesRegularExpression('#ableplayer/js/ableplayer\.min\.js.*ableplayer_extend/js/ableplayer_vtt_line_endings\.js#s', $html);
    $this->assertStringContainsString('ableplayer_extend/js/ableplayer_transcript_placement.js', $html);
    $this->assertStringContainsString('ableplayer_extend/css/ableplayer_transcript.css', $html);
  }

  /**
   * Visits a media item's page as an anonymous user.
   *
   * @param \Drupal\Core\Entity\EntityInterface $media
   *   The media item.
   */
  protected function visit(EntityInterface $media): void {
    $this->drupalGet($media->toUrl());
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * Tests an audio page with the settings stored as on the sites.
   */
  public function testAudio(): void {
    // Most sites store '1' strings for checked boxes.
    $this->setPlayerSettings('audio', [
      'display_ableplayer_transcript_audio' => '1',
      'show_timestamp_audio' => 0,
    ]);
    $media = $this->createMediaItem('audio', 'talk.mp3');
    $this->visit($media);
    $this->assertSession()->elementExists('css', 'audio[data-able-player] source[src$="talk.mp3"]');
    $this->assertPlayerAssets();
    $settings = $this->getDrupalSettingsOfPage();
    $this->assertSame(1, $settings['display_ableplayer_transcript']);
    $this->assertSame(0, $settings['show_timestamp']);
  }

  /**
   * Tests a video page with a caption track and both settings on.
   */
  public function testVideoWithCaptions(): void {
    $this->setPlayerSettings('video', [
      'display_ableplayer_transcript_video' => '1',
      'show_timestamp_video' => '1',
    ]);
    $caption = Media::create([
      'bundle' => 'able_player_caption',
      'name' => 'Captions',
      'ableplayer_caption' => $this->createFile('captions.vtt', "WEBVTT\n\n00:00.000 --> 00:01.000\nHello\n"),
    ]);
    $caption->save();
    $media = $this->createMediaItem('video', 'clip.mp4', [
      'field_ableplayer_media_caption' => $caption,
    ]);
    $this->visit($media);
    $this->assertSession()->elementExists('css', 'video[data-able-player] source[src$="clip.mp4"]');
    $track = $this->assertSession()->elementExists('css', 'video[data-able-player] track[kind="captions"]');
    $this->assertStringEndsWith('captions.vtt', $track->getAttribute('src'));
    $this->assertSame('en', $track->getAttribute('srclang'));
    $this->assertSame('English', $track->getAttribute('label'));
    $this->assertPlayerAssets();
    $settings = $this->getDrupalSettingsOfPage();
    $this->assertSame(1, $settings['display_ableplayer_transcript']);
    $this->assertSame(1, $settings['show_timestamp']);
  }

  /**
   * Tests a video page whose settings are off, and one without settings.
   */
  public function testVideoSettingsOff(): void {
    $this->setPlayerSettings('video', [
      'display_ableplayer_transcript_video' => 0,
      'show_timestamp_video' => 0,
    ]);
    $media = $this->createMediaItem('video', 'clip.mp4');
    $this->visit($media);
    $this->assertSession()->elementExists('css', 'video[data-able-player]');
    $settings = $this->getDrupalSettingsOfPage();
    $this->assertSame(0, $settings['display_ableplayer_transcript']);
    $this->assertSame(0, $settings['show_timestamp']);

    // Able Player without this module's settings still gets the scripts.
    $display = EntityViewDisplay::load('media.video.default');
    $component = $display->getComponent('field_media_video_file');
    unset($component['third_party_settings']['ableplayer_extend']);
    $display->setComponent('field_media_video_file', $component)->save();
    $this->visit($media);
    $this->assertSession()->elementExists('css', 'video[data-able-player]');
    $this->assertPlayerAssets();
    $settings = $this->getDrupalSettingsOfPage();
    $this->assertArrayNotHasKey('display_ableplayer_transcript', $settings);
    $this->assertArrayNotHasKey('show_timestamp', $settings);
  }

  /**
   * Tests media whose file is missing.
   */
  public function testMissingFile(): void {
    $this->setPlayerSettings('audio', [
      'display_ableplayer_transcript_audio' => '1',
      'show_timestamp_audio' => '1',
    ]);
    $media = $this->createMediaItem('audio', 'gone.mp3');
    $file = $media->get('field_media_audio_file')->entity;
    unlink($file->getFileUri());
    // The file still exists as an entity: the player points at it.
    $this->visit($media);
    $this->assertSession()->elementExists('css', 'audio[data-able-player] source[src$="gone.mp3"]');

    // The file entity is gone: no player, no scripts of this module.
    $file->delete();
    $this->visit($media);
    $this->assertSession()->elementNotExists('css', 'audio');
    $this->assertSession()->responseNotContains('ableplayer_transcript_placement.js');
  }

  /**
   * Tests the settings in the media type's Manage display form.
   */
  public function testManageDisplay(): void {
    $this->setPlayerSettings('audio', []);
    $this->drupalLogin($this->drupalCreateUser(['administer media display']));
    // Drupal 11 moved the default display from /display to /display/default.
    $display_url = Url::fromRoute('entity.entity_view_display.media.default', [
      'media_type' => 'audio',
    ]);
    $this->drupalGet($display_url);
    $this->submitForm([], 'field_media_audio_file_settings_edit');
    $prefix = 'fields[field_media_audio_file][settings_edit_form][third_party_settings][ableplayer_extend]';
    $this->assertSession()->fieldExists("{$prefix}[display_ableplayer_transcript_audio]");
    $this->assertSession()->pageTextContains('Display Transcript Container by Default');
    $this->assertSession()->pageTextContains('Display Cue Timestamp');
    $this->submitForm([
      "{$prefix}[display_ableplayer_transcript_audio]" => TRUE,
      "{$prefix}[show_timestamp_audio]" => FALSE,
    ], 'Update');
    $this->submitForm([], 'Save');
    $this->assertSession()->pageTextContains('Your settings have been saved.');

    $component = $this->container->get('entity_type.manager')
      ->getStorage('entity_view_display')
      ->loadUnchanged('media.audio.default')
      ->getComponent('field_media_audio_file');
    $this->assertEquals([
      'display_ableplayer_transcript_audio' => TRUE,
      'show_timestamp_audio' => FALSE,
    ], $component['third_party_settings']['ableplayer_extend']);
    $name = 'core.entity_view_display.media.audio.default';
    $this->assertTrue($this->checkConfigSchema(
      $this->container->get('config.typed'),
      $name,
      $this->config($name)->getRawData(),
    ));

    // The form shows the saved values.
    $this->drupalGet($display_url);
    $this->submitForm([], 'field_media_audio_file_settings_edit');
    $this->assertSession()->checkboxChecked("{$prefix}[display_ableplayer_transcript_audio]");
    $this->assertSession()->checkboxNotChecked("{$prefix}[show_timestamp_audio]");

    $this->drupalLogout();
    $this->visit($this->createMediaItem('audio', 'talk.mp3'));
    $settings = $this->getDrupalSettingsOfPage();
    $this->assertSame(1, $settings['display_ableplayer_transcript']);
    $this->assertSame(0, $settings['show_timestamp']);
  }

}
