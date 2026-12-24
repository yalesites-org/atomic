<?php

namespace Drupal\Tests\atomic\Unit;

use Drupal\Tests\UnitTestCase;
use JsonSchema\Validator;
use Symfony\Component\Yaml\Yaml;

/**
 * Validates SDC component prop schemas against sample data.
 *
 * This is the lightweight, mechanical schema-validation pattern every wave of
 * the SDC migration (epic #1351) reuses: valid data passes, invalid data (wrong
 * enum / missing required) fails predictably. It uses justinrainbow/json-schema
 * (available via drupal/core-dev) directly against the props schema authored in
 * each *.component.yml, so it needs no Drupal bootstrap and runs fast in CI.
 *
 * Render-level enforcement (that SDC actually applies these schemas when
 * assertions are on) is covered by the Kernel test.
 *
 * @group yalesites
 * @group sdc
 */
class SdcSchemaValidationTest extends UnitTestCase {

  /**
   * Loads the props schema from a component's *.component.yml.
   */
  private function propsSchema(string $name): object {
    $file = __DIR__ . "/../../../components/$name/$name.component.yml";
    $this->assertFileExists($file, "component.yml for $name should exist");
    $meta = Yaml::parseFile($file);
    // Convert the parsed props array to the stdClass shape json-schema expects.
    return json_decode(json_encode($meta['props']));
  }

  /**
   * Validates $data against a component's props schema; returns error array.
   */
  private function validate(string $name, array $data): array {
    $validator = new Validator();
    // Cast to object so an empty prop set encodes as {} (a JSON object) rather
    // than [] (a JSON array), which would fail the schema's "type: object".
    $subject = json_decode(json_encode((object) $data));
    $validator->validate($subject, $this->propsSchema($name));
    return $validator->getErrors();
  }

  /**
   * Divider: the cheap case. Valid width/position pass.
   */
  public function testDividerValidData(): void {
    $this->assertSame([], $this->validate('divider', [
      'divider__width' => '50',
      'divider__position' => 'Left',
    ]));
  }

  /**
   * Divider: an out-of-enum width fails predictably.
   */
  public function testDividerInvalidWidthFails(): void {
    $this->assertNotEmpty($this->validate('divider', [
      'divider__width' => '999',
    ]));
  }

  /**
   * Divider: thickness is the field_style_thickness key, or null on blocks
   * saved before the field existed.
   */
  public function testDividerThickness(): void {
    $this->assertSame([], $this->validate('divider', [
      'divider__thickness' => '4',
    ]));
    $this->assertSame([], $this->validate('divider', [
      'divider__thickness' => NULL,
    ]));
  }

  /**
   * Callout: a valid dial value passes.
   */
  public function testCalloutValidDial(): void {
    $this->assertSame([], $this->validate('callout', [
      'callout__background_color' => 'three',
      'callout__alignment' => 'left',
    ]));
  }

  /**
   * Callout: an invalid dial value fails.
   *
   * This is the no-drift enforcement, proven at the schema level (render-level
   * enforcement is covered separately).
   */
  public function testCalloutInvalidDialFails(): void {
    $this->assertNotEmpty($this->validate('callout', [
      'callout__background_color' => 'not-a-real-theme',
      'callout__alignment' => 'center',
    ]));
  }

  /**
   * Accordion: a valid dial value passes.
   */
  public function testAccordionValidDial(): void {
    $this->assertSame([], $this->validate('accordion', [
      'accordion__theme' => 'default',
      'accordion__alignment' => 'left',
      'accordion__width' => 'content',
    ]));
  }

  /**
   * Text atom (Wave 1): a valid wrapper element passes.
   */
  public function testTextValidData(): void {
    $this->assertSame([], $this->validate('text', ['text__element' => 'p']));
  }

  /**
   * Heading atom (Wave 1): a valid level passes.
   */
  public function testHeadingValidLevel(): void {
    $this->assertSame([], $this->validate('heading', ['heading__level' => '3']));
  }

  /**
   * Heading atom (Wave 1): an out-of-range level fails.
   */
  public function testHeadingInvalidLevelFails(): void {
    $this->assertNotEmpty($this->validate('heading', ['heading__level' => '9']));
  }

  /**
   * CTA atom (Wave 1): a valid fill style passes; an invalid one fails.
   */
  public function testCtaStyle(): void {
    $this->assertSame([], $this->validate('cta', ['cta__style' => 'outline']));
    $this->assertNotEmpty($this->validate('cta', ['cta__style' => 'bogus']));
  }

  /**
   * Text Link atom (Wave 1): a valid type passes; an invalid one fails.
   */
  public function testTextLinkType(): void {
    $this->assertSame([], $this->validate('text-link', ['link__type' => 'external']));
    $this->assertNotEmpty($this->validate('text-link', ['link__type' => 'bogus']));
  }

  /**
   * Text Copy Button atom (Wave 1): valid data (with an optional tag) passes.
   */
  public function testTextCopyButtonValid(): void {
    $this->assertSame([], $this->validate('text-copy-button', [
      'text_copy_button__pre_text' => 'copy me',
      'text_copy_button__pre_text_tag' => 'span',
    ]));
  }

  /**
   * Lists atom (Wave 1, codegen-seeded): a valid type passes; invalid fails.
   */
  public function testListsType(): void {
    $this->assertSame([], $this->validate('lists', ['list__type' => 'ol']));
    $this->assertNotEmpty($this->validate('lists', ['list__type' => 'table']));
  }

  /**
   * Date Time atom (Wave 1): a valid format passes; an invalid one fails.
   */
  public function testDateTimeFormat(): void {
    $this->assertSame([], $this->validate('date-time', [
      'date_time__start' => 1700000000,
      'date_time__format' => 'date',
    ]));
    $this->assertNotEmpty($this->validate('date-time', [
      'date_time__start' => 1700000000,
      'date_time__format' => 'bogus',
    ]));
    // Omitting the required date_time__start fails.
    $this->assertNotEmpty($this->validate('date-time', ['date_time__format' => 'date']));
  }

  /**
   * Skip Link atom (Wave 1): valid data passes.
   */
  public function testLinkSkipValid(): void {
    $this->assertSame([], $this->validate('link-skip', ['link_skip__url' => '#main']));
  }

  /**
   * Read Time atom (Wave 1): valid data passes.
   */
  public function testReadTimeValid(): void {
    $this->assertSame([], $this->validate('read-time', ['read_time__label' => 'Read time']));
  }

  /**
   * Taxonomy Display (Wave 1): a valid theme passes; an invalid one fails.
   */
  public function testTaxonomyDisplayTheme(): void {
    $this->assertSame([], $this->validate('taxonomy-display', ['taxonomy_display__theme' => 'one']));
    $this->assertNotEmpty($this->validate('taxonomy-display', ['taxonomy_display__theme' => 'nope']));
  }

  /**
   * Image atom (Wave 1): valid data (with an optional caption) passes.
   */
  public function testImageValid(): void {
    $this->assertSame([], $this->validate('image', ['figure__caption' => 'A caption']));
    $this->assertSame([], $this->validate('image', ['figure__caption' => NULL]));
  }

  /**
   * Basic Meta (Wave 1): the (prop-less) schema accepts an empty prop set.
   */
  public function testBasicMetaValid(): void {
    $this->assertSame([], $this->validate('basic-meta', []));
  }

  /**
   * Inline Message (Wave 2): a valid theme/type passes; an invalid theme fails.
   */
  public function testInlineMessage(): void {
    $this->assertSame([], $this->validate('inline-message', [
      'inline_message__theme' => 'two',
      'inline_message__type' => 'marketing',
    ]));
    $this->assertNotEmpty($this->validate('inline-message', [
      'inline_message__theme' => 'nope',
    ]));
  }

  /**
   * Pull Quote (Wave 2): a valid style passes; an invalid one fails.
   */
  public function testPullQuoteStyle(): void {
    $this->assertSame([], $this->validate('pull-quote', ['pull_quote__style' => 'quote-left']));
    $this->assertNotEmpty($this->validate('pull-quote', ['pull_quote__style' => 'nope']));
  }

  /**
   * Wrapped Image (Wave 2): valid dials pass; an invalid style fails.
   */
  public function testWrappedImage(): void {
    $this->assertSame([], $this->validate('wrapped-image', [
      'wrapped_image__style' => 'floated',
      'wrapped_image__alignment' => 'right',
    ]));
    $this->assertNotEmpty($this->validate('wrapped-image', ['wrapped_image__style' => 'nope']));
  }

  /**
   * Block Wrapper (Wave 5): every padding option passes; an invalid one fails.
   */
  public function testBlockWrapperPadding(): void {
    foreach (['padding-default', 'padding-no-top', 'padding-no-bottom', 'padding-no-padding'] as $padding) {
      $this->assertSame([], $this->validate('block-wrapper', [
        'block_wrapper__label' => 'Contact Info',
        'block_wrapper__heading__level' => '3',
        'block_wrapper__extra_classes' => $padding,
      ]), $padding);
    }
    $this->assertNotEmpty($this->validate('block-wrapper', ['block_wrapper__extra_classes' => 'padding-huge']));
  }

  /**
   * Wrapped Callout (Wave 2): valid dials pass; an invalid theme fails.
   */
  public function testWrappedCallout(): void {
    $this->assertSame([], $this->validate('wrapped-callout', [
      'wrapped_callout__theme' => 'two',
      'wrapped_callout__alignment' => 'right',
    ]));
    $this->assertNotEmpty($this->validate('wrapped-callout', ['wrapped_callout__theme' => 'nope']));
  }

  /**
   * Link Grid (Wave 2): valid themes (incl. "inherit") pass; invalid fails.
   */
  public function testLinkGrid(): void {
    $this->assertSame([], $this->validate('link-grid', ['link_grid__theme' => 'three']));
    $this->assertSame([], $this->validate('link-grid', ['link_grid__theme' => 'inherit']));
    $this->assertNotEmpty($this->validate('link-grid', ['link_grid__theme' => 'nope']));
  }

  /**
   * Related Content (Wave 5): a valid width passes; an invalid one fails.
   */
  public function testRelatedContentWidth(): void {
    $this->assertSame([], $this->validate('related-content', ['related_content__width' => 'content']));
    $this->assertNotEmpty($this->validate('related-content', ['related_content__width' => 'nope']));
  }

  /**
   * Quick Links (Wave 2): a valid variation passes; an invalid one fails.
   */
  public function testQuickLinks(): void {
    $this->assertSame([], $this->validate('quick-links', ['quick_links__variation' => 'subtle']));
    $this->assertNotEmpty($this->validate('quick-links', ['quick_links__variation' => 'nope']));
  }

  /**
   * Embed (Wave 3): valid data passes.
   */
  public function testEmbed(): void {
    $this->assertSame([], $this->validate('embed', ['embed__width' => 'site']));
  }

  /**
   * Video (Wave 3): a valid alignment passes; an invalid one fails.
   */
  public function testVideo(): void {
    $this->assertSame([], $this->validate('video', ['video__alignment' => 'center']));
    $this->assertNotEmpty($this->validate('video', ['video__alignment' => 'nope']));
  }

  /**
   * Video Embed atom (Wave 1): no props, so an empty prop set is valid.
   */
  public function testVideoEmbed(): void {
    $this->assertSame([], $this->validate('video-embed', []));
  }

  /**
   * Video Background atom (Wave 1): valid data passes; bad data fails.
   */
  public function testVideoBackground(): void {
    $this->assertSame([], $this->validate('video-background', [
      'video_background__content' => 'https://example.com/clip.mp4',
      'video_background__playback' => 'once',
      'video_background__button__background_color' => 'two',
    ]));
    $this->assertSame([], $this->validate('video-background', [
      'video_background__content' => 'https://example.com/clip.mp4',
      'video_background__playback' => NULL,
    ]));
  }

  /**
   * Video Background atom: a missing source or unknown playback fails.
   */
  public function testVideoBackgroundInvalidFails(): void {
    $this->assertNotEmpty($this->validate('video-background', []));
    $this->assertNotEmpty($this->validate('video-background', [
      'video_background__content' => 'https://example.com/clip.mp4',
      'video_background__playback' => 'bounce',
    ]));
  }

  /**
   * Tabs (Wave 3): valid data passes.
   */
  public function testTabs(): void {
    $this->assertSame([], $this->validate('tabs', ['tabs__id' => 'abc', 'tabs__theme' => 'one']));
  }

  /**
   * Text With Image / Content Spotlight (Wave 4): valid data passes.
   */
  public function testTextWithImage(): void {
    $this->assertSame([], $this->validate('text-with-image', [
      'text_with_image__position' => 'image-left',
      'text_with_image__theme' => 'one',
    ]));
  }

  /**
   * Tiles (Wave 5): valid dials pass; an invalid grid count fails.
   */
  public function testTiles(): void {
    $this->assertSame([], $this->validate('tiles', [
      'tiles__alignment' => 'center',
      'tiles__grid_count' => 'three',
      'tiles__vertical_alignment' => 'top',
    ]));
    $this->assertNotEmpty($this->validate('tiles', ['tiles__grid_count' => 'five']));
  }

  /**
   * Card Collection (Wave 5): valid dials pass; invalid type and size fail.
   */
  public function testCardCollection(): void {
    $this->assertSame([], $this->validate('card-collection', [
      'card_collection__type' => 'list',
      'card_collection__card_size' => 'small',
      'card_collection__featured' => 'false',
    ]));
    $this->assertNotEmpty($this->validate('card-collection', ['card_collection__type' => 'masonry']));
    $this->assertNotEmpty($this->validate('card-collection', ['card_collection__card_size' => 'medium']));
  }

  /**
   * Reference Card embeds Card Collection and must pass every non-nullable prop.
   *
   * An embed does not apply schema defaults, so a prop the wrapper leaves out
   * reaches validation as NULL and the whole block throws at render time.
   */
  public function testReferenceCardPassesRequiredCardCollectionProps(): void {
    $twig = file_get_contents(__DIR__ . '/../../../components/reference-card/reference-card.twig');
    preg_match("/embed 'atomic:card-collection' with \{(.*?)\} only/s", $twig, $m);
    $this->assertNotEmpty($m, 'reference-card.twig should embed atomic:card-collection.');
    preg_match_all('/^\s*(\w+):/m', $m[1], $keys);
    $passed = $keys[1];
    foreach ($this->propsSchema('card-collection')->properties as $prop => $def) {
      $types = (array) $def->type;
      if (!in_array('null', $types, TRUE)) {
        $this->assertContains($prop, $passed, "reference-card.twig must pass $prop to card-collection.");
      }
    }
  }

  /**
   * Alert (Wave 3): valid types and NULLs pass; an unknown type fails.
   */
  public function testAlert(): void {
    foreach (['announcement', 'marketing', 'emergency'] as $type) {
      $this->assertSame([], $this->validate('alert', [
        'alert__id' => 1,
        'alert__type' => $type,
        'alert__heading' => 'Heading',
        'alert__content' => '<p>Body</p>',
        'alert__link__content' => 'Read more',
        'alert__link__url' => 'https://example.com',
      ]));
    }
    $this->assertSame([], $this->validate('alert', [
      'alert__id' => 'abc',
      'alert__type' => NULL,
      'alert__heading' => NULL,
      'alert__content' => NULL,
      'alert__link__content' => NULL,
      'alert__link__url' => NULL,
    ]));
    $this->assertNotEmpty($this->validate('alert', ['alert__type' => 'banner']));
  }

  /**
   * Breadcrumbs (Wave 7, global chrome): a valid item trail passes.
   *
   * A missing required item field, or the absent required items array, fails.
   */
  public function testBreadcrumbs(): void {
    $this->assertSame([], $this->validate('breadcrumbs', [
      'breadcrumbs__items' => [
        ['title' => 'Home', 'url' => '/'],
        ['title' => 'Chemistry', 'url' => '/chem', 'is_active' => TRUE],
      ],
    ]));
    // Omitting the required breadcrumbs__items fails.
    $this->assertNotEmpty($this->validate('breadcrumbs', [
      'breadcrumbs__modifiers' => 'collapsible',
    ]));
    // An item missing its required title fails.
    $this->assertNotEmpty($this->validate('breadcrumbs', [
      'breadcrumbs__items' => [['url' => '/no-title']],
    ]));
  }

  /**
   * Profile Meta (Wave 1): valid image dials pass; bad orientation fails.
   */
  public function testProfileMetaValid(): void {
    $this->assertSame([], $this->validate('profile-meta', [
      'profile_meta__heading' => 'Jane Doe',
      'profile_meta__image_orientation' => 'portrait',
      'profile_meta__image_style' => 'outdent',
      'profile_meta__image_alignment' => 'right',
    ]));
    $this->assertNotEmpty($this->validate('profile-meta', [
      'profile_meta__heading' => 'Jane Doe',
      'profile_meta__image_orientation' => 'diagonal',
    ]));
  }

  /**
   * Page Title (Wave 1): a valid display value passes; an invalid one fails.
   */
  public function testPageTitleValid(): void {
    $this->assertSame([], $this->validate('page-title', [
      'page_title__heading' => 'About',
      'page_title__display' => 'visually-hidden',
      'page_title__show_social_media_sharing_links' => 'true',
    ]));
    $this->assertNotEmpty($this->validate('page-title', [
      'page_title__heading' => 'About',
      'page_title__display' => 'nope',
    ]));
  }

  /**
   * Event Meta (Wave 1): a valid heading + array/object props pass.
   */
  public function testEventMetaValid(): void {
    $this->assertSame([], $this->validate('event-meta', [
      'event_title__heading' => 'Reception',
      'event_dates' => [['formatted_start_date' => 'Jan 1']],
      'event_types' => [['name' => 'Talk', 'url' => '/t']],
      'event_meta__with_calendar' => TRUE,
    ]));
  }

  /**
   * Publication Meta (Wave 1): a valid heading + typed props pass.
   */
  public function testPublicationMetaValid(): void {
    $this->assertSame([], $this->validate('publication-meta', [
      'publication_detail__heading' => 'Policy Brief',
      'publication_detail__resource_type' => 'document',
      'publication_detail__authors' => [['label' => 'A. Author', 'url' => '/a']],
    ]));
  }

  /**
   * Facts and Figures (Wave 2): valid dials pass; a bad grid count fails.
   */
  public function testFactsValid(): void {
    $this->assertSame([], $this->validate('facts', [
      'facts_and_figures__group__grid_count' => 'three',
      'facts_and_figures__group__theme' => 'two',
      'facts_and_figures__group__alignment' => 'center',
      'facts_and_figures__group__bg_image' => 'true',
    ]));
    $this->assertNotEmpty($this->validate('facts', [
      'facts_and_figures__group__grid_count' => 'five',
    ]));
  }

  /**
   * Quote Callout (Wave 2): a valid style/theme passes; a bad style fails.
   */
  public function testQuoteCalloutValid(): void {
    $this->assertSame([], $this->validate('quote-callout', [
      'quote_callout__style' => 'quote',
      'quote_callout__accent_theme' => 'three',
      'quote_callout__quote_alignment' => 'right',
    ]));
    $this->assertNotEmpty($this->validate('quote-callout', [
      'quote_callout__style' => 'nope',
    ]));
  }

  /**
   * Content Spotlight Portrait (Wave 2): valid dials pass; bad position fails.
   */
  public function testContentSpotlightPortraitValid(): void {
    $this->assertSame([], $this->validate('content-spotlight-portrait', [
      'content_spotlight_portrait__position' => 'image-right',
      'content_spotlight_portrait__style' => 'offset',
      'content_spotlight_portrait__theme' => 'two',
      'content_spotlight_portrait__vertical_align' => 'top',
    ]));
    $this->assertNotEmpty($this->validate('content-spotlight-portrait', [
      'content_spotlight_portrait__position' => 'image-top',
    ]));
  }

  /**
   * CTA Banner (Wave 4): valid dials pass; a bad content layout fails.
   */
  public function testCtaBannerValid(): void {
    $this->assertSame([], $this->validate('cta-banner', [
      'banner__content__background' => 'two',
      'banner__content__layout' => 'left',
    ]));
    $this->assertNotEmpty($this->validate('cta-banner', [
      'banner__content__layout' => 'top',
    ]));
  }

  /**
   * Image Banner (Wave 4): a valid size + video flag pass; a bad size fails.
   */
  public function testImageBannerValid(): void {
    $this->assertSame([], $this->validate('image-banner', [
      'image_banner__size' => 'short',
      'image_banner__video' => 'true',
    ]));
    $this->assertNotEmpty($this->validate('image-banner', [
      'image_banner__size' => 'huge',
    ]));
  }

  /**
   * Grand Hero (Wave 4): valid dials pass; a bad overlay variation fails.
   */
  public function testGrandHeroValid(): void {
    $this->assertSame([], $this->validate('grand-hero', [
      'grand_hero__overlay_variation' => 'contained',
      'grand_hero__size' => 'reduced',
      'grand_hero__content__background' => 'two',
      'grand_hero__replace_heading' => 'Yes',
      'grand_hero__video' => 'false',
      'grand_hero__has_overlay_image' => TRUE,
    ]));
    $this->assertNotEmpty($this->validate('grand-hero', [
      'grand_hero__overlay_variation' => 'wide',
    ]));
  }

  /**
   * Video Banner (Wave 4): a valid width passes; a bad width fails.
   */
  public function testVideoBannerValid(): void {
    $this->assertSame([], $this->validate('video-banner', [
      'video_banner__width' => 'full',
    ]));
    $this->assertNotEmpty($this->validate('video-banner', [
      'video_banner__width' => 'tiny',
    ]));
  }

  /**
   * Media Grid (Wave 3): a valid variation passes; a bad one fails.
   */
  public function testMediaGridValid(): void {
    $this->assertSame([], $this->validate('media-grid', [
      'media_grid__variation' => 'interactive',
      'media_grid__width' => 'site',
    ]));
    $this->assertNotEmpty($this->validate('media-grid', [
      'media_grid__variation' => 'carousel',
    ]));
  }

  /**
   * Custom Cards (Wave 5): a valid heading/width passes.
   */
  public function testCustomCardsValid(): void {
    $this->assertSame([], $this->validate('custom-cards', [
      'custom_card_collection__heading' => 'Featured',
      'custom_card_collection__width' => 'site',
    ]));
  }

  /**
   * Custom Cards: the card size prop accepts large and small, nothing else.
   */
  public function testCustomCardsCardSize(): void {
    foreach (['large', 'small'] as $size) {
      $this->assertSame([], $this->validate('custom-cards', [
        'custom_card_collection__card_size' => $size,
      ]));
    }
    $this->assertNotEmpty($this->validate('custom-cards', [
      'custom_card_collection__card_size' => 'huge',
    ]));
  }

  /**
   * Reference Card (Wave 5): a valid featured flag passes; a bad one fails.
   */
  public function testReferenceCardValid(): void {
    $this->assertSame([], $this->validate('reference-card', [
      'card_collection__source_type' => 'page',
      'card_collection__featured' => 'true',
    ]));
    $this->assertNotEmpty($this->validate('reference-card', [
      'card_collection__featured' => 'yes',
    ]));
  }

  /**
   * Component Wrapper (Wave 5): a valid width/alignment passes.
   */
  public function testComponentWrapperValid(): void {
    $this->assertSame([], $this->validate('component-wrapper', [
      'component_wrapper__width' => 'site',
      'component_wrapper__alignment' => 'center',
      'component_wrapper__label' => 'Section',
    ]));
  }

  /**
   * Component Wrapper (Wave 5): component__modifiers takes an array of strings.
   */
  public function testComponentWrapperModifiers(): void {
    $this->assertSame([], $this->validate('component-wrapper', [
      'component__modifiers' => ['no-top-margin'],
    ]));
    $this->assertSame([], $this->validate('component-wrapper', [
      'component__modifiers' => NULL,
    ]));
    $this->assertNotEmpty($this->validate('component-wrapper', [
      'component__modifiers' => 'no-top-margin',
    ]));
    $this->assertNotEmpty($this->validate('component-wrapper', [
      'component__modifiers' => [1],
    ]));
  }

  /**
   * Custom Cards (Wave 5): a wrong-typed prop fails.
   *
   * The schema has no enums, so the invalid case is a type violation.
   */
  public function testCustomCardsInvalidTypeFails(): void {
    $this->assertNotEmpty($this->validate('custom-cards', [
      'custom_card_collection__width' => 12,
    ]));
    $this->assertNotEmpty($this->validate('custom-cards', [
      'custom_card_collection__heading' => ['not', 'a', 'string'],
    ]));
  }

  /**
   * Reference Card (Wave 5): wrong-typed featured and type props fail.
   */
  public function testReferenceCardInvalidFails(): void {
    $this->assertNotEmpty($this->validate('reference-card', [
      'card_collection__featured' => TRUE,
    ]));
    $this->assertNotEmpty($this->validate('reference-card', [
      'card_collection__type' => 5,
    ]));
  }

  /**
   * Media Grid (Wave 3): an out-of-enum variation and a wrong-typed width fail.
   */
  public function testMediaGridInvalidFails(): void {
    $this->assertNotEmpty($this->validate('media-grid', [
      'media_grid__variation' => 'masonry',
    ]));
    $this->assertNotEmpty($this->validate('media-grid', [
      'media_grid__width' => 7,
    ]));
  }

  /**
   * Component Wrapper (Wave 5): wrong-typed props fail.
   *
   * The heading level is a string ("2"), so a bare integer is rejected.
   */
  public function testComponentWrapperInvalidFails(): void {
    $this->assertNotEmpty($this->validate('component-wrapper', [
      'component_wrapper__heading__level' => 2,
    ]));
    $this->assertNotEmpty($this->validate('component-wrapper', [
      'component_wrapper__alignment' => ['center'],
    ]));
  }

  /**
   * Slot contract: every slot a component's Twig reads is declared in its yml.
   *
   * Nested composition depends on these names. The expected slots come from
   * the block('...') calls in each .twig file, so renaming a slot in either
   * file without the other fails here.
   *
   * @dataProvider slotContractProvider
   */
  public function testSlotContract(string $name): void {
    $dir = __DIR__ . "/../../../components/$name";
    $meta = Yaml::parseFile("$dir/$name.component.yml");
    $twig = file_get_contents("$dir/$name.twig");
    $this->assertNotFalse($twig, "twig for $name should be readable");
    preg_match_all("/block\\('([A-Za-z0-9_]+)'\\)/", $twig, $matches);
    $rendered = array_values(array_unique($matches[1]));
    $this->assertNotEmpty($rendered, "$name twig should read at least one slot");
    $declared = array_keys($meta['slots'] ?? []);
    sort($rendered);
    sort($declared);
    $this->assertSame($rendered, $declared, "$name slots declared in yml should match the slots its twig renders");
  }

  /**
   * Components whose slot contract is checked.
   */
  public static function slotContractProvider(): array {
    return [
      'tiles' => ['tiles'],
      'facts' => ['facts'],
      'custom-cards' => ['custom-cards'],
      'reference-card' => ['reference-card'],
      'media-grid' => ['media-grid'],
      'component-wrapper' => ['component-wrapper'],
    ];
  }

  /**
   * View Embed (Wave 6): a fully-specified embed passes; null argument is ok.
   */
  public function testViewEmbedValid(): void {
    $this->assertSame([], $this->validate('view-embed', [
      'view_id' => 'post_list',
      'display_id' => 'full',
      'argument' => 'Latest posts',
    ]));
    // No block heading -> the contextual argument is null, which is allowed.
    $this->assertSame([], $this->validate('view-embed', [
      'view_id' => 'directory',
      'display_id' => 'block_1',
      'argument' => NULL,
    ]));
  }

  /**
   * View Embed (Wave 6): view_id and display_id are required.
   */
  public function testViewEmbedMissingRequiredFails(): void {
    $this->assertNotEmpty($this->validate('view-embed', [
      'display_id' => 'full',
    ]));
  }

  /**
   * Site Footer (Wave 7, global chrome): valid props pass; a bad variation fails.
   */
  public function testSiteFooterValid(): void {
    $this->assertSame([], $this->validate('site-footer', [
      'site_footer__variation' => 'mega',
      'site_footer__theme' => 'two',
      'site_footer__accent' => 'three',
      'site_footer__border_thickness' => '8',
    ]));
    // The theme dials are nullable (getThemeSetting can return NULL).
    $this->assertSame([], $this->validate('site-footer', ['site_footer__theme' => NULL]));
    // An out-of-enum variation fails.
    $this->assertNotEmpty($this->validate('site-footer', ['site_footer__variation' => 'jumbo']));
  }

  /**
   * Primary Navigation (Wave 7, global chrome): a valid item tree passes; the
   * required items array is enforced.
   */
  public function testPrimaryNavValid(): void {
    $this->assertSame([], $this->validate('primary-nav', [
      'primary_nav__items' => [
        ['title' => 'Home', 'url' => '/', 'is_active' => TRUE],
        [
          'title' => 'About',
          'url' => '/about',
          'below' => [['title' => 'Team', 'url' => '/about/team']],
        ],
      ],
      'menu__variation' => 'mega',
    ]));
    // menu__variation is nullable (getHeaderSetting can return NULL).
    $this->assertSame([], $this->validate('primary-nav', [
      'primary_nav__items' => [['title' => 'Home', 'url' => '/']],
      'menu__variation' => NULL,
    ]));
    // Omitting the required primary_nav__items fails.
    $this->assertNotEmpty($this->validate('primary-nav', ['menu__variation' => 'basic']));
  }

  /**
   * Utility Navigation (Wave 7, global chrome): a valid item tree passes; the
   * required items array is enforced.
   */
  public function testUtilityNavValid(): void {
    $this->assertSame([], $this->validate('utility-nav', [
      'utility_nav__items' => [
        ['title' => 'Give', 'url' => '/give'],
        ['title' => 'Log in', 'url' => '/caslogin', 'is_cas' => TRUE],
      ],
    ]));
    // Omitting the required utility_nav__items fails.
    $this->assertNotEmpty($this->validate('utility-nav', []));
  }

  /**
   * In This Section (Wave 7, global chrome): a valid item tree passes; the
   * required items array is enforced.
   */
  public function testInThisSectionValid(): void {
    $this->assertSame([], $this->validate('in-this-section', [
      'in_this_section__items' => [
        ['title' => 'Section Home', 'url' => '/section', 'is_active' => TRUE],
        [
          'title' => 'Child',
          'url' => '/section/a',
          'below' => [['title' => 'Grandchild', 'url' => '/section/a/g']],
        ],
      ],
      'site_section_wrap__theme' => 'one',
    ]));
    // Omitting the required in_this_section__items fails.
    $this->assertNotEmpty($this->validate('in-this-section', ['site_section_wrap__theme' => 'one']));
  }

  /**
   * Site header: the global chrome header (Wave 7 / #1413).
   */
  public function testSiteHeaderValid(): void {
    $this->assertSame([], $this->validate('site-header', [
      'site_header__site_name' => 'Yale University',
      'site_header__site_link' => '/',
      'site_header__branding_name' => 'Yale University',
      'site_header__branding_link' => 'https://www.yale.edu',
      'site_header__border_thickness' => '8',
      'site_header__theme' => 'three',
      'site_header__accent' => 'one',
      'site_header__menu__variation' => 'mega',
      'site_header__nav_position' => 'left',
      'utility_nav__search' => 1,
      'utility_nav__dropdown_link__content' => 'Quick Links',
      'utility_nav__dropdown_link__url' => '#',
      'utility_nav__dropdown__items' => [
        ['title' => 'Faculty', 'url' => '/about-us', 'is_active' => FALSE],
        [
          'title' => 'Students',
          'url' => '/posts',
          'below' => [['title' => 'News', 'url' => '/posts']],
        ],
      ],
    ]));
    // The dials are nullable (getThemeSetting/getHeaderSetting can return
    // NULL); the header must not white-screen when they do.
    $this->assertSame([], $this->validate('site-header', [
      'site_header__theme' => NULL,
      'site_header__menu__variation' => NULL,
      'utility_nav__search' => NULL,
    ]));
    // A wrong-typed search flag (neither bool/int nor null) fails predictably.
    $this->assertNotEmpty($this->validate('site-header', [
      'utility_nav__search' => ['unexpected'],
    ]));
  }

  /**
   * Modal: id is required; title and calendar_events are optional.
   */
  public function testModalSchema(): void {
    $this->assertSame([], $this->validate('modal', [
      'id' => 'gallery-modal',
      'title' => 'Details',
    ]));
    $this->assertSame([], $this->validate('modal', [
      'id' => 'calendar-modal',
      'title' => NULL,
      'calendar_events' => TRUE,
    ]));
    // A modal with no id cannot be targeted by its trigger.
    $this->assertNotEmpty($this->validate('modal', ['title' => 'No id']));
    // A non-boolean calendar_events fails predictably.
    $this->assertNotEmpty($this->validate('modal', [
      'id' => 'm',
      'calendar_events' => 'yes',
    ]));
  }

}
