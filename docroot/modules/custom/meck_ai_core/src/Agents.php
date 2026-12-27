<?php

declare(strict_types=1);

namespace Drupal\meck_ai_core;

/**
 * The agent catalog (Enterprise AI Web Platform v3.1, chapter 5).
 *
 * Each agent has a narrow purpose, a priority, an owner, the highest
 * authority tier it may ever reach, and the tools it may use with the tier
 * of each. The gate checks these independently of any model (chapter 4):
 * a tool that is not listed here is refused.
 *
 * Tiers: A0 observe, A1 recommend, A2 draft, A3 bounded automation,
 * A4 restricted (only a person or the deployment process; never granted to
 * an agent).
 */
final class Agents {

  public const TIERS = [
    'A0' => 'Observe',
    'A1' => 'Recommend',
    'A2' => 'Draft',
    'A3' => 'Bounded automation',
    'A4' => 'Restricted (people only)',
  ];

  /**
   * Agent ID => definition.
   *
   * - label, priority (P1-P3), owner, mode
   * - tools: tool ID => tier needed
   * - tags: AI module request tags that belong to this agent (contributed
   *   modules call the model directly; the gate ties their calls to an
   *   agent by these tags).
   * - built: whether this site has code for it yet.
   */
  public const CATALOG = [
    'A01' => [
      'label' => 'Editorial and plain-language assistant',
      'priority' => 'P1',
      'owner' => 'PIO, department writers',
      'mode' => 'User-invoked bounded task',
      'tools' => ['model.chat' => 'A1', 'draft.propose' => 'A1'],
      'tags' => ['ai_ckeditor'],
      'built' => TRUE,
    ],
    'A02' => [
      'label' => 'Translation and localization service',
      'priority' => 'P1',
      'owner' => 'Web Services, language reviewers',
      'mode' => 'Publication-triggered orchestrator',
      'tools' => ['model.chat' => 'A1', 'model.translate' => 'A1', 'translation.save' => 'A3'],
      'tags' => ['ai_translate', 'ai_tmgmt', 'canvas_translate', 'canvas_translate_ai', 'chat_translation', 'meck_canvas'],
      'built' => TRUE,
    ],
    'A03' => [
      'label' => 'Canvas page planning and building',
      'priority' => 'P2',
      'owner' => 'Content editors, Web Services',
      'mode' => 'Interactive tool-using agent',
      'tools' => ['model.chat' => 'A1', 'draft.propose' => 'A1', 'content.draft' => 'A2'],
      // Canvas's own assistant is not A03: see A04.
      'tags' => [],
      'built' => TRUE,
    ],
    'A04' => [
      'label' => 'Canvas AI for developers (County styles)',
      'priority' => 'P3',
      'owner' => 'Web Services developers',
      'mode' => 'Canvas\'s own AI assistant, developers only, with the County rules added and checked by code',
      'tools' => ['model.chat' => 'A1'],
      // Canvas's own assistant. It is refused until A04 is on, also when A03
      // is on. The rules are in meck_ai_canvas (0.2.0).
      'tags' => ['canvas_ai', 'ai_agents'],
      'built' => TRUE,
    ],
    'A05' => [
      'label' => 'Accessibility assurance assistant',
      'priority' => 'P1',
      'owner' => 'Accessibility lead, Web Services',
      'mode' => 'Scheduled scan with findings',
      'tools' => ['site.read' => 'A0', 'findings.write' => 'A1', 'model.chat' => 'A1', 'optimize.read' => 'A0'],
      'tags' => [],
      'built' => TRUE,
    ],
    'A06' => [
      'label' => 'Media and DAM metadata assistant',
      'priority' => 'P2',
      'owner' => 'Digital asset managers, editors',
      'mode' => 'User-invoked bounded task',
      'tools' => ['model.chat' => 'A1'],
      'tags' => ['ai_image_alt_text'],
      'built' => TRUE,
    ],
    'A07' => [
      'label' => 'Metadata and SEO assistant',
      'priority' => 'P1',
      'owner' => 'Web Services, content owners',
      'mode' => 'User-invoked bounded task',
      'tools' => ['model.chat' => 'A1', 'draft.propose' => 'A1'],
      'tags' => [],
      'built' => TRUE,
    ],
    'A08' => [
      'label' => 'Content lifecycle and governance',
      'priority' => 'P2',
      'owner' => 'Web Services, department PIOs',
      'mode' => 'Daily checks, lists for page owners',
      'tools' => ['site.read' => 'A0', 'analytics.read' => 'A0', 'model.chat' => 'A1'],
      'tags' => [],
      'built' => TRUE,
    ],
    'A09' => [
      'label' => 'Search intelligence',
      'priority' => 'P2',
      'owner' => 'Search administrator',
      'mode' => 'Monthly list',
      'tools' => ['analytics.read' => 'A0', 'search.read' => 'A0', 'findings.write' => 'A1', 'model.chat' => 'A1'],
      'tags' => [],
      'built' => TRUE,
    ],
    'A10' => [
      'label' => 'Website QA',
      'priority' => 'P1',
      'owner' => 'Web Services operations',
      'mode' => 'Scheduled scan, draft fixes',
      'tools' => [
        'site.read' => 'A0',
        'links.check' => 'A0',
        'optimize.read' => 'A0',
        'findings.write' => 'A1',
        // Dec. 19, 2026 (Mike): evidence-backed link replacements saved as
        // draft revisions; a person publishes.
        'content.draft' => 'A2',
        'model.chat' => 'A1',
      ],
      'tags' => [],
      'built' => TRUE,
    ],
    'A11' => [
      'label' => 'Analytics and resident journey advisor',
      'priority' => 'P2',
      'owner' => 'Web Services analytics, PIOs',
      'mode' => 'Scheduled summaries',
      'tools' => ['analytics.read' => 'A0', 'findings.write' => 'A1', 'model.chat' => 'A1'],
      'tags' => [],
      'built' => TRUE,
    ],
    'A12' => [
      'label' => 'Operations and performance advisor',
      'priority' => 'P2',
      'owner' => 'Platform engineers',
      'mode' => 'Scheduled read-only analysis',
      'tools' => ['speed.read' => 'A0', 'health.read' => 'A0', 'findings.write' => 'A1'],
      'tags' => [],
      'built' => TRUE,
    ],
    'A13' => [
      'label' => 'Emergency communications assistant',
      'priority' => 'P3',
      'owner' => 'Authorized PIO, emergency communications',
      'mode' => 'Explicit invocation, expedited human review',
      'tools' => [],
      'tags' => [],
      'built' => FALSE,
    ],
    'A14' => [
      'label' => 'Developer QA and release advisor',
      'priority' => 'P3',
      'owner' => 'Development team',
      'mode' => 'Development only',
      'tools' => [],
      'tags' => [],
      'built' => FALSE,
    ],
    'A15' => [
      'label' => 'Staff knowledge and policy assistant',
      'priority' => 'P3',
      'owner' => 'Web Services training',
      'mode' => 'Staff-only retrieval assistant',
      'tools' => [],
      'tags' => [],
      'built' => FALSE,
    ],
    'A16' => [
      'label' => 'Document accessibility agent',
      'priority' => 'P2',
      'owner' => 'Web Services accessibility, content owners',
      'mode' => 'Scheduled checks, drafts on request',
      'tools' => ['documents.read' => 'A0', 'findings.write' => 'A1', 'model.chat' => 'A1', 'content.draft' => 'A2'],
      'tags' => [],
      'built' => TRUE,
    ],
  ];

  /**
   * The agent a set of AI module request tags belongs to, or NULL.
   *
   * An explicit "meck_ai:A07" tag wins; otherwise the first agent whose
   * tags match.
   */
  public static function fromTags(array $tags): ?string {
    $flat = [];
    foreach ($tags as $key => $value) {
      foreach ([$key, $value] as $tag) {
        if (is_string($tag) && $tag !== '') {
          $flat[] = $tag;
        }
      }
    }
    foreach ($flat as $tag) {
      if (preg_match('/^meck_ai:(A\d\d)$/', $tag, $m) && isset(self::CATALOG[$m[1]])) {
        return $m[1];
      }
    }
    foreach (self::CATALOG as $id => $agent) {
      if (array_intersect($agent['tags'], $flat)) {
        return $id;
      }
    }
    return NULL;
  }

  /**
   * Whether tier $have is at least tier $need (A0 < A1 < ... < A4).
   */
  public static function tierAtLeast(string $have, string $need): bool {
    $order = array_keys(self::TIERS);
    $a = array_search($have, $order, TRUE);
    $b = array_search($need, $order, TRUE);
    return $a !== FALSE && $b !== FALSE && $a >= $b;
  }

}
