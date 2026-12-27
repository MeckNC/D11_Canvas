<?php

declare(strict_types=1);

namespace Drupal\meck_ai_canvas\EventSubscriber;

use Drupal\ai_agents\Event\BuildSystemPromptEvent;
use Drupal\meck_ai_core\Style;
use Drupal\meck_colors\Palette;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds the County rules to Canvas AI's instructions (A04).
 *
 * Added on each run, so a Canvas update that replaces its own instructions
 * does not lose them. ComponentRules checks the result.
 */
final class CanvasAiRules implements EventSubscriberInterface {

  private const AGENTS = ['canvas_agent', 'canvas_component_agent', 'drupal_canvas_page_agent'];

  public function __construct(
    private readonly ?Palette $palette = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return class_exists(BuildSystemPromptEvent::class) ? [BuildSystemPromptEvent::EVENT_NAME => ['add', -50]] : [];
  }

  /**
   * Appends the rules.
   */
  public function add(BuildSystemPromptEvent $event): void {
    if (in_array($event->getAgentId(), self::AGENTS, TRUE)) {
      // The square brackets of a token would be replaced.
      $event->setSystemPrompt($event->getSystemPrompt() . "\n\n" . strtr($this->rules($event->getAgentId()), ['[' => '(', ']' => ')']));
    }
  }

  /**
   * The rules for an agent.
   */
  public function rules(string $agent): string {
    $out = "MECKLENBURG COUNTY RULES. These come before every rule above. Code checks them and refuses work that breaks them.\n"
      . Style::AP . "\n"
      . Style::RECORD . "\n"
      . "- Never invent a fact, such as a phone number, fee, date, address or link. Use a clear example value and say that it is one.\n";
    if ($agent === 'drupal_canvas_page_agent') {
      return $out . "- Use the County's own components first. Never center body text.\n";
    }
    $colors = [];
    $group = $this->palette?->defaultGroupId();
    foreach ($group ? $this->palette->colors($group) : [] as $key => $color) {
      $colors[] = $color->label() . ': ' . $this->palette->cssVar("$group/$key");
    }
    return $out
      . "- Colors: only these palette variables, with an inline style or in CSS. No hex, rgb or hsl values, and none of Tailwind's own colors (such as bg-blue-500). White and black are allowed.\n"
      . ($colors ? '  ' . implode("\n  ", $colors) . "\n" : '')
      . "- A color that the editor chooses always uses x-canvas-color-picker: kit-only. This replaces the kit-and-free rule above.\n"
      . "- Buttons: className=\"meck-button meck-button--solid meck-button--blue\". Never design another button. A plain link in text stays a link.\n"
      . "- Text is left-aligned. Never center body text.\n"
      . "- Start headings at H2; the page title is the H1. The site adds the accent bar to every H2, so do not draw one or hide it.\n"
      . "- Accessibility (WCAG 2.1 AA): alt text on every image, real buttons and links with a visible focus outline, a label on every field, and text at 4.5:1 contrast or better.\n"
      . "- Do not set a font family. The site's fonts apply.\n";
  }

}
