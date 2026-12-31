<?php

declare(strict_types=1);

namespace Drupal\meck_ai_canvas\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\ai\Exception\AiQuotaException;
use Drupal\ai\Exception\AiRateLimitException;
use Drupal\meck_ai_canvas\Drafter;
use Drupal\meck_ai_canvas\Placeholders;
use Drupal\meck_ai_canvas\Sources;
use Drupal\meck_ai_core\Gate;
use Drupal\meck_ai_core\GateDeniedException;
use Drupal\meck_canvas\ContentHealth;
use Drupal\meck_canvas\PageTemplates;
use Drupal\meck_canvas\TemplateBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Draft a page with AI (A03): describe it, approve the outline, open it.
 */
final class DraftPageForm extends FormBase {

  /**
   * Protected and not readonly: the form is kept between its steps, and
   * Drupal can only put services like these back afterward.
   */
  public function __construct(
    protected Drafter $drafter,
    protected Sources $sources,
    protected PageTemplates $templates,
    protected Gate $gate,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('meck_ai_canvas.drafter'),
      $container->get('meck_ai_canvas.sources'),
      $container->get('meck_canvas.page_templates'),
      $container->get('meck_ai_core.gate'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'meck_ai_canvas_draft';
  }

  /**
   * The page types this person may draft: ID => definition.
   */
  private function types(): array {
    return array_intersect_key($this->templates->available($this->currentUser()), Drafter::TYPES);
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $this->restore($form_state);
    $form['#attached']['library'][] = 'meck_ai_canvas/draft';
    $form['#attributes']['class'][] = 'meck-ai-draft';
    return match ($form_state->get('step') ?? 'describe') {
      'outline' => $this->outline($form, $form_state),
      'done' => $this->done($form, $form_state),
      default => $this->describe($form, $form_state),
    };
  }

  /**
   * Keeps what the editor has so far, for the browser's Back button.
   *
   * Drupal forgets a step once it is submitted. A page the browser goes back
   * to sends its "draft" ID, and the step is put together again from here.
   */
  private function remember(FormStateInterface $form_state): void {
    $id = $form_state->get('draft') ?: \Drupal::service('uuid')->generate();
    $form_state->set('draft', $id);
    \Drupal::service('tempstore.private')->get('meck_ai_canvas')->set($id, [
      'given' => $form_state->get('given'),
      'page' => $form_state->get('page'),
      'plan' => $form_state->get('plan'),
    ]);
  }

  /**
   * Brings back a step Drupal has forgotten.
   */
  private function restore(FormStateInterface $form_state): void {
    $input = $form_state->getUserInput();
    $id = $input['draft'] ?? '';
    if ($form_state->get('step') !== NULL || !is_string($id) || $id === '' || !isset($input['outline'])) {
      return;
    }
    $kept = \Drupal::service('tempstore.private')->get('meck_ai_canvas')->get($id);
    if (is_array($kept) && !empty($kept['plan'])) {
      $form_state->set('draft', $id)->set('given', $kept['given'])->set('page', $kept['page'])->set('plan', $kept['plan'])->set('step', 'outline');
    }
  }

  /**
   * Step 1: the page type, the description and any source.
   */
  private function describe(array $form, FormStateInterface $form_state): array {
    $types = $this->types();
    if ($types === []) {
      $form['none'] = ['#markup' => '<p>' . $this->t('Your account cannot create the kinds of pages AI can draft. Ask a web administrator.') . '</p>'];
      return $form;
    }
    $given = (array) $form_state->get('given');
    $form['intro'] = ['#markup' => '<p>' . $this->t('Describe the page you need. You will approve an outline first. Then the page opens in Canvas as an unpublished draft for you to edit. AI uses only the facts you give it. Anything missing is marked, such as "[Add phone number]," and must be filled in before the page can be published.') . '</p>'];
    $form['type'] = [
      '#type' => 'radios',
      '#title' => $this->t('Page type'),
      '#options' => array_map(static fn(array $d): string => $d['label'], $types),
      '#default_value' => $given['type'] ?? array_key_first($types),
      '#required' => TRUE,
    ];
    foreach ($types as $id => $definition) {
      $form['type'][$id]['#description'] = $definition['description'];
    }
    $form['request'] = [
      '#type' => 'textarea',
      '#title' => $this->t('What is the page for?'),
      '#description' => $this->t('Say who it helps, what they need to do and every fact you know: cost, hours, phone number, deadlines. For example: "A page for residents who need a copy of a birth certificate. Explain who can ask, the cost, and how to apply by mail or in person."'),
      '#default_value' => $given['request'] ?? '',
      '#rows' => 6,
      '#maxlength' => 4000,
      '#required' => TRUE,
    ];
    $form['source'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Source text (optional)'),
      '#description' => $this->t('Paste a flyer, an email or notes. Do not paste personal information about residents.'),
      '#default_value' => $given['source'] ?? '',
      '#rows' => 6,
      '#maxlength' => 12000,
    ];
    $form['address'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Existing County page to work from (optional)'),
      '#description' => $this->t('A path on this site, such as /services/permits, or an address on mecknc.gov. That page is not changed.'),
      '#default_value' => $given['address'] ?? '',
      '#maxlength' => 500,
    ];
    $form['actions'] = ['#type' => 'actions'];
    if ($form_state->get('plan')) {
      $form['actions']['resume'] = ['#type' => 'submit', '#name' => 'resume', '#value' => $this->t('Return to my outline'), '#submit' => ['::submitResume'], '#limit_validation_errors' => []];
    }
    $form['actions']['plan'] = $this->button($form_state->get('plan') ? $this->t('Make a new outline') : $this->t('Make an outline'), 'plan') + ['#submit' => ['::submitPlan'], '#validate' => ['::validatePlan']];
    $form['actions']['wait'] = ['#markup' => '<span>' . ($form_state->get('plan') ? $this->t('Your outline is saved. A new one replaces it and can take up to a minute.') : $this->t('This can take up to a minute.')) . '</span>'];
    return $form;
  }

  public function validatePlan(array &$form, FormStateInterface $form_state): void {
    if (!isset($this->types()[$form_state->getValue('type')])) {
      $form_state->setErrorByName('type', $this->t('Pick one of the page types.'));
    }
    $page = '';
    $address = trim((string) $form_state->getValue('address'));
    if ($address !== '') {
      try {
        $page = $this->sources->read($address);
      }
      catch (\InvalidArgumentException $e) {
        $form_state->setErrorByName('address', $e->getMessage());
      }
    }
    $form_state->set('page', $page);
  }

  public function submitPlan(array &$form, FormStateInterface $form_state): void {
    $given = array_map(static fn($v) => trim((string) $v), array_intersect_key($form_state->getValues(), array_flip(['type', 'request', 'source', 'address'])));
    $form_state->set('given', $given)->setRebuild();
    try {
      $plan = $this->drafter->plan($given['type'], $given['request'], $this->source($form_state));
    }
    catch (\Throwable $e) {
      $this->failed($e);
      return;
    }
    // Page fields from step 1 must not show up as step 2 input.
    $form_state->setUserInput([]);
    foreach ($plan['outline'] as $i => $row) {
      $plan['outline'][$i] += ['keep' => TRUE, 'edited' => FALSE];
    }
    // The AI's own title: a number in it is not a fact the editor gave.
    $form_state->set('plan', $plan + ['answers' => [], 'ai_title' => $plan['title']])->set('step', 'outline');
    $this->remember($form_state);
  }

  public function submitResume(array &$form, FormStateInterface $form_state): void {
    $form_state->setUserInput([]);
    $form_state->set('step', 'outline')->setRebuild();
  }

  /**
   * Step 2: the questions and the outline.
   */
  private function outline(array $form, FormStateInterface $form_state): array {
    $plan = $form_state->get('plan');
    $form['draft'] = ['#type' => 'hidden', '#value' => $form_state->get('draft')];
    $form['title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Page title'),
      '#default_value' => $plan['title'],
      '#maxlength' => 255,
      '#required' => TRUE,
    ];
    if ($plan['questions']) {
      $form['answers'] = ['#type' => 'fieldset', '#title' => $this->t('Missing facts'), '#tree' => TRUE, '#description' => $this->t('Leave one blank if you do not know. The draft will show a placeholder.')];
      foreach ($plan['questions'] as $i => $question) {
        $form['answers'][$i] = ['#type' => 'textfield', '#title' => $question, '#default_value' => $plan['answers'][$i] ?? '', '#maxlength' => 500];
      }
    }
    $components = array_map(static fn(array $c): string => $c[0], Drafter::COMPONENTS);
    $form['outline'] = [
      '#type' => 'table',
      '#caption' => $this->t('Outline. Change, reorder or remove sections, or add up to two at the end.'),
      '#header' => [$this->t('Heading'), $this->t('Component'), $this->t('What it covers'), $this->t('Keep'), $this->t('Order')],
      '#tabledrag' => [['action' => 'order', 'relationship' => 'sibling', 'group' => 'meck-ai-draft-weight']],
    ];
    $rows = [...$plan['outline'], ...array_fill(0, 2, ['component' => '', 'heading' => '', 'purpose' => '', 'keep' => TRUE])];
    foreach ($rows as $i => $row) {
      $n = ['@n' => $i + 1];
      $new = $row['component'] === '';
      $form['outline'][$i] = [
        '#attributes' => ['class' => ['draggable']],
        '#weight' => $i,
        'heading' => ['#type' => 'textfield', '#title' => $this->t('Heading of section @n', $n), '#title_display' => 'invisible', '#default_value' => $row['heading'], '#maxlength' => 80, '#size' => 30],
        'component' => ['#type' => 'select', '#title' => $this->t('Component of section @n', $n), '#title_display' => 'invisible', '#options' => ($new ? ['' => $this->t('Add a section')] : []) + $components, '#default_value' => $row['component']],
        'purpose' => ['#type' => 'textfield', '#title' => $this->t('What section @n covers', $n), '#title_display' => 'invisible', '#default_value' => $row['purpose'], '#maxlength' => 250, '#size' => 40],
        'keep' => ['#type' => 'checkbox', '#title' => $this->t('Keep section @n', $n), '#title_display' => 'invisible', '#default_value' => $row['keep']],
        'weight' => ['#type' => 'weight', '#title' => $this->t('Order of section @n', $n), '#title_display' => 'invisible', '#default_value' => $i, '#delta' => 20, '#attributes' => ['class' => ['meck-ai-draft-weight']]],
      ];
    }
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['write'] = $this->button($this->t('Write the draft'), 'write') + ['#submit' => ['::submitWrite'], '#validate' => ['::validateWrite']];
    $form['actions']['back'] = ['#type' => 'submit', '#name' => 'back', '#value' => $this->t('Back'), '#submit' => ['::submitBack'], '#limit_validation_errors' => []];
    $form['actions']['wait'] = ['#markup' => '<span>' . $this->t('Writing can take a minute or two.') . '</span>'];
    return $form;
  }

  /**
   * Back keeps the outline as the editor left it.
   */
  public function submitBack(array &$form, FormStateInterface $form_state): void {
    $input = $form_state->getUserInput();
    $plan = $form_state->get('plan');
    $text = static fn(mixed $value, int $max): string => is_string($value) ? mb_substr(trim($value), 0, $max) : '';
    $plan['title'] = $text($input['title'] ?? '', 255) ?: $plan['title'];
    foreach (array_keys($plan['questions']) as $i) {
      $plan['answers'][$i] = $text($input['answers'][$i] ?? '', 500);
    }
    $rows = [];
    foreach (is_array($input['outline'] ?? NULL) ? $input['outline'] : [] as $i => $row) {
      $component = is_array($row) ? $text($row['component'] ?? '', 40) : '';
      if (!isset(Drafter::COMPONENTS[$component])) {
        continue;
      }
      $before = $plan['outline'][$i] ?? NULL;
      $item = ['component' => $component, 'heading' => $text($row['heading'] ?? '', 80), 'purpose' => $text($row['purpose'] ?? '', 250), 'keep' => !empty($row['keep'])];
      $item['edited'] = !$before || !empty($before['edited']) || $before['heading'] !== $item['heading'] || $before['purpose'] !== $item['purpose'];
      $rows[] = [(int) ($row['weight'] ?? 0), $item];
    }
    if ($rows) {
      usort($rows, static fn($a, $b) => $a[0] <=> $b[0]);
      $plan['outline'] = array_column($rows, 1);
    }
    $form_state->set('plan', $plan);
    $this->remember($form_state);
    $form_state->setUserInput([]);
    $form_state->set('step', 'describe')->setRebuild();
  }

  /**
   * The outline as the editor left it.
   */
  private function approved(FormStateInterface $form_state): array {
    $before = $form_state->get('plan')['outline'];
    $rows = (array) $form_state->getValue('outline');
    uasort($rows, static fn($a, $b) => (int) $a['weight'] <=> (int) $b['weight']);
    $out = [];
    foreach ($rows as $i => $row) {
      if (empty($row['keep']) || !isset(Drafter::COMPONENTS[$row['component']])) {
        continue;
      }
      $item = ['component' => $row['component'], 'heading' => trim((string) $row['heading']), 'purpose' => trim((string) $row['purpose'])];
      // Facts the editor typed here count; the AI's own outline does not.
      $item['edited'] = !isset($before[$i]) || !empty($before[$i]['edited']) || $before[$i]['heading'] !== $item['heading'] || $before[$i]['purpose'] !== $item['purpose'];
      $out[] = $item;
    }
    return $out;
  }

  public function validateWrite(array &$form, FormStateInterface $form_state): void {
    $outline = $this->approved($form_state);
    if (!$outline) {
      $form_state->setErrorByName('outline', $this->t('Keep at least one section.'));
    }
    if (count(array_keys(array_column($outline, 'component'), 'hero', TRUE)) > 1) {
      $form_state->setErrorByName('outline', $this->t('Use one hero banner at most.'));
    }
  }

  public function submitWrite(array &$form, FormStateInterface $form_state): void {
    $form_state->setRebuild();
    // Several AI calls of up to a minute each.
    @set_time_limit(600);
    $given = $form_state->get('given');
    $plan = $form_state->get('plan');
    $definition = $this->types()[$given['type']] ?? NULL;
    if (!$definition) {
      $this->messenger()->addError($this->t('Your account can no longer create this type of page.'));
      return;
    }
    $answers = [];
    foreach ($plan['questions'] as $i => $question) {
      $answers[$question] = trim((string) $form_state->getValue(['answers', $i]));
    }
    $title = trim((string) $form_state->getValue('title'));
    $source = $this->source($form_state);
    // A number in a title the AI wrote is not a fact the editor gave.
    $request = $given['request'] . ($title !== $plan['ai_title'] ? "\n$title" : '');
    try {
      $outline = $this->approved($form_state);
      $about = implode("\n", array_map(static fn(array $o): string => $o['heading'] . ' ' . $o['purpose'], $outline));
      $draft = $this->drafter->write($given['type'], $title, $request, $source, $answers, $outline, $this->sources->links("$title\n$request\n$source\n" . implode("\n", $answers) . "\n$about"));
      $this->gate->require(Drafter::AGENT, 'content.draft');
      $node = \Drupal::entityTypeManager()->getStorage('node')->create([
        'type' => $definition['bundle'],
        'title' => mb_substr($draft['title'], 0, 255),
        'uid' => $this->currentUser()->id(),
        'status' => 0,
        TemplateBuilder::FIELD => $draft['tree'],
      ]);
      if ($node->hasField('moderation_state')) {
        $node->set('moderation_state', 'draft');
      }
      $node->setRevisionLogMessage('Drafted from a description (A03, ' . Drafter::PROMPT_VERSION . ').');
      $node->save();
    }
    catch (\Throwable $e) {
      $this->failed($e);
      return;
    }
    \Drupal::keyValue(Placeholders::DRAFTS)->set((string) $node->id(), ['time' => \Drupal::time()->getRequestTime(), 'uid' => (int) $this->currentUser()->id()]);
    $this->gate->record(Drafter::AGENT, 'content.draft', 'draft saved', ['entity_type' => 'node', 'entity_id' => $node->id(), 'revision_id' => $node->getRevisionId(), 'detail' => count($draft['notes']) . ' note(s)']);
    $form_state->set('nid', (int) $node->id())->set('notes', $draft['notes'])->set('step', 'done');
  }

  /**
   * Step 3: what is left to do.
   */
  private function done(array $form, FormStateInterface $form_state): array {
    $node = \Drupal::entityTypeManager()->getStorage('node')->load($form_state->get('nid'));
    $missing = array_count_values(Placeholders::in($node));
    $items = [];
    foreach ($missing as $placeholder => $count) {
      $items[] = $count > 1 ? $this->t('@fact (@count places)', ['@fact' => $placeholder, '@count' => $count]) : $placeholder;
    }
    $grade = ContentHealth::grade(ContentHealth::text($node));
    $form['saved'] = ['#markup' => '<p>' . $this->t('"@title" is saved as an unpublished draft. Visitors see nothing until you publish it.', ['@title' => $node->label()]) . '</p>'];
    if ($items) {
      $form['missing'] = ['#theme' => 'item_list', '#title' => $this->t('Fill in before you publish'), '#items' => $items];
    }
    $form['todo'] = ['#theme' => 'item_list', '#title' => $this->t('Check before you publish'), '#items' => array_merge([
      $this->t('Read every line. AI can get names and rules wrong, even when the numbers are right.'),
      $this->t('Choose photos for the banner and cards, with alt text.'),
    ], $grade !== NULL && $grade > 8 ? [$this->t('The text reads at grade @grade. Aim for 8 or lower.', ['@grade' => $grade])] : [], $form_state->get('notes'))];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['open'] = [
      '#type' => 'link',
      '#title' => $this->t('Open in Canvas'),
      '#url' => Url::fromRoute('canvas.boot.entity', ['entity_type' => 'node', 'entity' => $node->id()]),
      '#attributes' => ['class' => ['meck-button', 'meck-button--solid', 'meck-button--blue']],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {}

  /**
   * The pasted text and the existing page together.
   */
  private function source(FormStateInterface $form_state): string {
    return trim(($form_state->get('given')['source'] ?? '') . "\n\n" . $form_state->get('page'));
  }

  private function button($label, string $name): array {
    return ['#type' => 'submit', '#name' => $name, '#value' => $label, '#attributes' => ['data-meck-ai' => '', 'class' => ['meck-button', 'meck-button--solid', 'meck-button--blue']]];
  }

  /**
   * Says why nothing was drafted. Nothing has been saved.
   */
  private function failed(\Throwable $e): void {
    $message = $e->getMessage();
    // Never an API key, if a service ever quotes one.
    $message = (string) preg_replace('/\bsk-[\w-]{8,}/', '[key]', $message);
    $this->logger('meck_ai_canvas')->warning('A03: @type: @m', ['@type' => get_class($e), '@m' => $message]);
    $this->messenger()->addError($e instanceof GateDeniedException
      ? $this->t('AI drafting cannot run now: @reason. A web administrator can change this in the County AI Center.', ['@reason' => $e->getMessage()])
      : $this->t('@why Nothing was saved, and what you entered is still here. Reason: @reason', ['@why' => $this->why($e), '@reason' => mb_strimwidth($message, 0, 4000, '…')]));
  }

  /**
   * What went wrong and what to do, for the editor.
   */
  private function why(\Throwable $e): string {
    $m = $e->getMessage();
    return (string) match (TRUE) {
      $e instanceof AiQuotaException || str_contains($m, 'quota') => $this->t('The AI account has no credit left. Tell a web administrator.'),
      $e instanceof AiRateLimitException || stripos($m, 'rate limit') !== FALSE => $this->t('The AI service is busy, or the AI account is out of credit. Wait a minute, then try again.'),
      (bool) preg_match('/timed? ?out|cURL error 28/i', $m) => $this->t('The AI service took too long. Try again, or remove a section or two.'),
      (bool) preg_match('/API key|No AI chat provider|401/i', $m) => $this->t('The AI service is not set up correctly. Tell a web administrator.'),
      $e instanceof \UnexpectedValueException => $this->t('The AI service answered, but the page could not be built from it. Try again.'),
      default => $this->t('Something went wrong while making the draft. If it happens again, tell a web administrator.'),
    };
  }

}
