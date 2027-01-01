<?php

declare(strict_types=1);

namespace Drupal\meck_publish_checks\Form;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\meck_ai_core\Style;
use Drupal\meck_component_base\ApDate;
use Drupal\meck_publish_checks\Fingerprint;
use Drupal\meck_publish_checks\PublishGate;
use Drupal\meck_publish_checks\Rules;
use Drupal\meck_publish_checks\Runner;
use Drupal\meck_publish_checks\Store;
use Drupal\node\NodeInterface;
use Drupal\user\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * A page's two approvals: what is left, what was changed, and Publish.
 */
final class ChecksForm extends FormBase {

  use AutowireTrait;

  public function __construct(
    #[Autowire(service: 'meck_publish_checks.gate')]
    private readonly PublishGate $gate,
    #[Autowire(service: 'meck_publish_checks.runner')]
    private readonly Runner $runner,
    #[Autowire(service: 'meck_publish_checks.store')]
    private readonly Store $store,
  ) {}

  public function getFormId(): string {
    return 'meck_publish_checks_page';
  }

  public static function title(NodeInterface $node): TranslatableMarkup {
    return new TranslatableMarkup('Publishing checks: @title', ['@title' => $node->label()]);
  }

  public static function access(NodeInterface $node): AccessResultInterface {
    return AccessResult::allowedIf(\Drupal::service('meck_publish_checks.gate')->applies($node))->setCacheMaxAge(0);
  }

  public static function names(): array {
    return ['accessibility' => new TranslatableMarkup('Accessibility (WCAG)'), 'editorial' => new TranslatableMarkup('Editorial')];
  }

  /**
   * One approval as a word with a color: never by color alone.
   */
  public static function badge(?array $approval, string $check, bool $busy): array {
    [$class, $text] = match (TRUE) {
      $busy => ['busy', new TranslatableMarkup('Checking…')],
      $approval === NULL => ['none', new TranslatableMarkup('Not checked')],
      $check === 'editorial' && !empty($approval[$check]['pass']) && Store::skipped($approval) => ['pass', new TranslatableMarkup('✓ Approved without AI')],
      !empty($approval[$check]['pass']) => ['pass', new TranslatableMarkup('✓ Approved')],
      !empty($approval['override']) => ['override', new TranslatableMarkup('Let through')],
      $check === 'editorial' && !empty($approval[$check]['waiting']) && count($approval[$check]['problems']) === 1 => ['wait', new TranslatableMarkup('… Waiting for AI')],
      default => ['fail', new TranslatableMarkup('✕ Not approved')],
    };
    return ['#type' => 'html_tag', '#tag' => 'span', '#value' => $text, '#attributes' => ['class' => ['meck-checks__badge', 'meck-checks__badge--' . $class]]];
  }

  public static function badges(?array $approval, bool $busy): array {
    $items = [];
    foreach (self::names() as $check => $name) {
      $items[] = ['name' => ['#type' => 'html_tag', '#tag' => 'span', '#value' => $name . ': '], 'badge' => self::badge($approval, $check, $busy)];
    }
    return ['#theme' => 'item_list', '#items' => $items, '#attributes' => ['class' => ['meck-checks__badges']]];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?NodeInterface $node = NULL): array {
    $nid = (int) $node->id();
    $form_state->set('nid', $nid);
    $run = $this->store->run($nid) ?? ['status' => '', 'canvas' => FALSE, 'message' => ''];
    $this->runner->retry($nid);
    $busy = $this->store->busy($nid);
    $retry = !$busy && $this->runner->retries($nid);
    $canvas = $this->runner->workingCopy($nid) !== NULL;
    $changed = $canvas && $this->runner->changedInCanvas($nid);
    $subject = $this->runner->subject($nid, $canvas);
    $form_state->set('canvas', $canvas);
    $approval = $this->store->approval($nid, Fingerprint::of($subject));
    $passed = Store::passed($approval);
    $live = $this->gate->goesLive($subject) && !$canvas;
    $ready = $this->gate->isWaiting($subject);
    $record = Style::isOfficial($subject);

    $form['#attributes']['class'][] = 'meck-checks';
    $form['#attached']['library'][] = 'meck_publish_checks/checks';
    $form['#cache']['max-age'] = 0;
    if ($busy || $retry) {
      $form['#attached']['drupalSettings']['meckPublishChecks'] = ['status' => Url::fromRoute('meck_publish_checks.status', ['node' => $nid])->toString(), 'retry' => $retry];
    }

    $form['state'] = ['#type' => 'container', '#attributes' => ['class' => ['meck-checks__state'], 'role' => 'status', 'tabindex' => '-1']];
    $form['state']['text'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => match (TRUE) {
      $busy => $this->t('Checking and fixing the page. This usually takes a minute or two. You can leave this page: the checks go on.'),
      $live && $approval === NULL => $this->t('This version is live. The checks run on the next change, when the page is submitted.'),
      $live => $this->t('This version is live.'),
      $run['status'] === Store::FAILED && $approval === NULL => $this->t('The checks stopped: @why', ['@why' => $run['message']]),
      $approval === NULL => $canvas ? $this->t('This version has not been checked yet. Submit it to start the checks.') : ($ready ? $this->t('This version has not been checked yet.') : $this->t('This version is a draft. Submit it to start the checks.')),
      !empty($approval['override']) => $this->t('@name let this version through on @date without passing. Reason: @reason', [
        '@name' => User::load($approval['override']['uid'])?->getDisplayName() ?? $this->t('Someone'),
        '@date' => ApDate::dateTime((int) $approval['override']['time']),
        '@reason' => $approval['override']['reason'],
      ]),
      $passed => $this->gate->mayPublish($subject) ? $this->t('Both checks have passed. You can publish the page now.') : $this->t('Both checks have passed. A webmaster can publish the page now.'),
      Store::waits($approval) => $retry
        ? $this->t('The page is fine so far, but AI has not answered yet. The editorial check is tried again by itself, and you can leave this page.')
        : $this->t('The page is fine so far, but AI did not answer. Press "Check again" to try once more.'),
      !$changed && $this->gate->state($subject) === 'draft' => $this->t('The page went back to Draft. Fix what is listed below, then submit it again.'),
      $changed => $this->t('The page cannot be published yet. Fix what is listed below in Canvas, then submit it again.'),
      default => $this->t('The page cannot be published yet. Fix what is listed below. The checks run again when you save.'),
    }];
    if (!$live || $approval) {
      $form['state']['badges'] = self::badges($approval, $busy);
    }
    if ($approval && !$busy) {
      $form['state']['time'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Checked @date.', ['@date' => ApDate::dateTime((int) $approval['time'])]), '#attributes' => ['class' => ['meck-checks__small']]];
    }

    if (Store::skipped($approval) && !$busy && !$live) {
      $form['state']['skipped'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Spelling and grammar were not checked, because AI is off. Read the page before you publish it.'), '#attributes' => ['class' => ['meck-checks__skipped']]];
    }

    if ($changed) {
      $form['state']['canvas'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('This is about the version with your changes in Canvas, not the version that was saved before.')];
    }

    $edit = $canvas ? Url::fromRoute('canvas.boot.entity', ['entity_type' => 'node', 'entity' => $nid]) : $node->toUrl('edit-form');
    $form['actions'] = ['#type' => 'actions'];
    if (!$busy) {
      if ($passed && !$live && $this->gate->mayPublish($subject)) {
        $form['actions']['publish'] = ['#type' => 'submit', '#value' => $this->t('Publish'), '#name' => 'publish', '#button_type' => 'primary', '#submit' => ['::publish']];
      }
      $saved = $canvas ? $this->runner->subject($nid, FALSE) : $subject;
      if ($canvas && $saved && !Store::waits($approval) && $this->gate->maySubmit($saved) && !($passed && $this->gate->mayPublish($saved))) {
        $form['actions']['submit_page'] = ['#type' => 'submit', '#value' => $approval && !$passed ? $this->t('Submit again') : $this->t('Submit'), '#name' => 'submit_page', '#button_type' => 'primary', '#submit' => ['::submitPage']];
      }
      elseif (!$live && ($ready || $canvas || Store::waits($approval))) {
        $form['actions']['check'] = ['#type' => 'submit', '#value' => $approval ? $this->t('Check again') : $this->t('Start the checks'), '#name' => 'check', '#submit' => ['::check']] + ($approval ? [] : ['#button_type' => 'primary']);
      }
      elseif (!$live && $this->gate->maySubmit($subject)) {
        $form['actions']['submit_page'] = ['#type' => 'submit', '#value' => $approval ? $this->t('Submit again') : $this->t('Submit'), '#name' => 'submit_page', '#button_type' => 'primary', '#submit' => ['::submitPage']];
      }
    }
    $form['actions']['edit'] = ['#type' => 'link', '#title' => $canvas ? $this->t('Back to Canvas') : $this->t('Edit the page'), '#url' => $edit, '#attributes' => ['class' => ['button']]];

    $note = (string) ($run['note'] ?? '');
    if ($note !== '' && !$busy) {
      $form['state']['note'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => htmlspecialchars($note)];
    }
    $grade = $approval ? max([0, ...array_map(static fn(array $a): int => (int) ($a['grade'] ?? 0), $approval['editorial']['advice'] ?? [])]) : 0;
    if ($grade && !$busy && !$live) {
      $publisher = $this->gate->mayPublish($subject);
      $form['reading'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['meck-checks__reading']],
        'title' => ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $this->t('Reading level: grade @n', ['@n' => $grade])],
        'text' => ['#type' => 'html_tag', '#tag' => 'p', '#value' => $publisher
          ? (\Drupal::service('meck_ai_core.gate')->stopped() ? $this->t('County pages aim for grade 8 or lower. This is a warning and does not stop the page. Publish it as it is, or edit it yourself. New words are checked again.') : $this->t('County pages aim for grade 8 or lower. This is a warning and does not stop the page. Publish it as it is, have AI make it easier to read, or edit it yourself. New words are checked again.'))
          : $this->t('County pages aim for grade 8 or lower. This is a warning and does not stop the page. Shorter sentences help most.')],
        'simplify' => ['#type' => 'submit', '#value' => $this->t('Simplify with AI'), '#name' => 'simplify', '#attributes' => ['data-meck-ai' => ''], '#submit' => ['::simplify'], '#access' => $publisher && !$record],
        'edit' => ['#type' => 'link', '#title' => $this->t('Edit it yourself'), '#url' => $edit, '#attributes' => ['class' => ['button']]],
      ];
    }

    if ($approval && !$busy) {
      foreach (self::names() as $check => $name) {
        $problems = $approval[$check]['problems'] ?? [];
        $advice = array_filter($approval[$check]['advice'] ?? [], static fn(array $a): bool => empty($a['grade']) && $a['what'] !== Store::SKIPPED);
        if (!$problems && !$advice) {
          continue;
        }
        $form[$check] = ['#type' => 'container', 'title' => ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $name]];
        if ($problems) {
          $form[$check]['problems'] = ['#theme' => 'item_list', '#title' => $check === 'editorial' && Store::waits($approval) ? $this->t('Still missing') : $this->t('Fix these before the page can be published'), '#items' => array_map(self::line(...), $problems), '#attributes' => ['class' => ['meck-checks__problems']]];
        }
        if ($advice) {
          $form[$check]['advice'] = [
            '#type' => 'details',
            '#title' => $this->formatPlural(count($advice), 'Good to know (1)', 'Good to know (@count)'),
            '#open' => FALSE,
            'text' => ['#markup' => '<p>' . $this->t('These do not stop the page.') . '</p>'],
            'list' => ['#theme' => 'item_list', '#items' => array_map(self::line(...), $advice)],
          ];
        }
      }
    }

    $this->changes($form, $nid, $busy);

    if (!$busy && !$live && !$passed && $this->currentUser()->hasPermission('override meck publishing checks') && ($canvas || $this->gate->mayPublish($subject))) {
      $form['override'] = [
        '#type' => 'details',
        '#title' => $this->t('Publish without passing'),
        'text' => ['#markup' => '<p>' . $this->t('For emergencies, or when the AI service is down. Your name and the reason are kept in the audit log.') . '</p>'],
        'reason' => ['#type' => 'textarea', '#title' => $this->t('Reason'), '#rows' => 2, '#maxlength' => 500],
        'go' => ['#type' => 'submit', '#value' => $canvas ? $this->t('Let this version through') : $this->t('Publish without passing'), '#name' => 'override', '#validate' => ['::validateOverride'], '#submit' => ['::override'], '#attributes' => ['class' => ['button--danger']]],
      ];
    }
    $form['about'] = ['#type' => 'html_tag', '#tag' => 'p', '#attributes' => ['class' => ['meck-checks__small']], '#value' => $record
      ? $this->t('This is official text. Its words are only checked, and never changed. Color contrast, keyboard use and screen reader use need a person to test.')
      : $this->t('The accessibility check covers what a program can tell for certain. Color contrast, keyboard use and screen reader use need a person to test.')];
    return $form;
  }

  /**
   * A problem, and what to do about it.
   */
  private static function line(array $line): array {
    $out = ['what' => ['#type' => 'html_tag', '#tag' => 'span', '#value' => htmlspecialchars($line['what'])]];
    if (($line['how'] ?? '') !== '') {
      $out['how'] = ['#type' => 'html_tag', '#tag' => 'span', '#value' => htmlspecialchars($line['how']), '#attributes' => ['class' => ['meck-checks__how']]];
    }
    return $out;
  }

  /**
   * Before and after, for each change since the page was last published.
   */
  private function changes(array &$form, int $nid, bool $busy): void {
    $fixes = $this->store->fixes($nid);
    if (!$fixes) {
      return;
    }
    $form['changes'] = [
      '#type' => 'container',
      'title' => ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $this->t('What was changed (@n)', ['@n' => count($fixes)])],
      'text' => ['#markup' => '<p>' . $this->t('These changes are in the version that waits to be published. Put back any that you do not want.') . '</p>'],
    ];
    foreach (self::names() as $check => $name) {
      $mine = array_filter($fixes, static fn(array $f): bool => $f['check'] === $check);
      if (!$mine) {
        continue;
      }
      $form['changes'][$check] = ['#type' => 'details', '#title' => $name . ' (' . count($mine) . ')', '#open' => TRUE];
      foreach ($mine as $id => $f) {
        [$before, $after] = self::words($f);
        $item = ['#type' => 'container', '#attributes' => ['class' => ['meck-checks__change', ...(empty($f['undone']) ? [] : ['is-undone'])]]];
        $item['why'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => htmlspecialchars((string) $f['reason']), '#attributes' => ['class' => ['meck-checks__why']]];
        if ($before === $after) {
          $item['same'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => htmlspecialchars(mb_strimwidth($after, 0, 300, '…'))];
        }
        else {
          $item['words'] = ['#type' => 'inline_template', '#template' => '<dl><dt>{{ b }}</dt><dd><del>{{ before }}</del></dd><dt>{{ a }}</dt><dd><ins>{{ after }}</ins></dd></dl>', '#context' => [
            'b' => $this->t('Before'), 'a' => $this->t('After'),
            'before' => $before === '' ? $this->t('(nothing)') : mb_strimwidth($before, 0, 600, '…'),
            'after' => $after === '' ? $this->t('(removed)') : mb_strimwidth($after, 0, 600, '…'),
          ]];
        }
        if (!empty($f['undone'])) {
          $item['done'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Put back.'), '#attributes' => ['class' => ['meck-checks__small']]];
        }
        elseif (!$busy && $f['after'] !== '') {
          $item['undo'] = [
            '#type' => 'submit',
            '#value' => $this->t('Put back'),
            '#name' => 'undo_' . $id,
            '#fix' => $id,
            '#submit' => ['::undo'],
            '#attributes' => ['class' => ['button--small'], 'aria-label' => $this->t('Put back: @text', ['@text' => mb_strimwidth($before ?: $after, 0, 80, '…')])],
          ];
        }
        $form['changes'][$check][$id] = $item;
      }
    }
  }

  /**
   * What a fix changed, in words.
   */
  public static function words(array $f): array {
    if (isset($f['show'])) {
      return $f['show'];
    }
    if ($f['rule'] === 'img-empty') {
      return [(string) t('A picture with no file'), ''];
    }
    $words = [Rules::plain((string) $f['before']), Rules::plain((string) $f['after'])];
    if ($f['rule'] === 'heading-order' && preg_match('~^<h([1-6])~i', $f['before'], $a) && preg_match('~^<h([1-6])~i', $f['after'], $b)) {
      return [(string) t('@text (heading level @n)', ['@text' => $words[0], '@n' => $a[1]]), (string) t('@text (heading level @n)', ['@text' => $words[1], '@n' => $b[1]])];
    }
    return $words;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {}

  private function current(FormStateInterface $form_state): ?NodeInterface {
    return $this->runner->subject((int) $form_state->get('nid'), (bool) $form_state->get('canvas'));
  }

  public function check(array &$form, FormStateInterface $form_state): void {
    $nid = (int) $form_state->get('nid');
    if (!$this->store->busy($nid)) {
      $this->runner->request($nid);
    }
  }

  /**
   * Draft to "Submitted". Saving starts the checks.
   */
  public function submitPage(array &$form, FormStateInterface $form_state): void {
    foreach ($this->runner->submit((int) $form_state->get('nid')) ?? [] as $line) {
      $this->messenger()->addError(trim($line['what'] . ' ' . $line['how']));
    }
  }

  /**
   * Asks AI for easier words. The checks run again after it.
   */
  public function simplify(array &$form, FormStateInterface $form_state): void {
    $nid = (int) $form_state->get('nid');
    if (!$this->store->busy($nid)) {
      $this->runner->request($nid, TRUE);
    }
  }

  public function undo(array &$form, FormStateInterface $form_state): void {
    $problem = $this->runner->undo((int) $form_state->get('nid'), (string) $form_state->getTriggeringElement()['#fix']);
    $problem === '' ? $this->messenger()->addStatus($this->t('Put back. The page was checked again.')) : $this->messenger()->addWarning($problem);
  }

  public function publish(array &$form, FormStateInterface $form_state): void {
    $node = $this->current($form_state);
    $copy = $node ? $this->runner->workingCopy((int) $node->id()) : NULL;
    if (!$node || ($copy !== NULL) !== (bool) $form_state->get('canvas') || !$this->gate->mayPublish($node) || !$this->gate->allowed($node)) {
      $this->messenger()->addError($this->t('The page has changed since it was checked, so it was not published.'));
      return;
    }
    if ($copy) {
      $blockers = $this->runner->blockers($copy);
      foreach ($blockers as $line) {
        $this->messenger()->addError($line['what'] . ' ' . $line['how']);
      }
      if ($blockers) {
        return;
      }
      $this->gate->publishCopy($copy);
      $this->runner->closeCopy($node);
    }
    else {
      $this->gate->move($node, 'published', 'Published after both publishing checks passed.');
    }
    $this->messenger()->addStatus($this->t('"@title" is published.', ['@title' => $node->label()]));
    $form_state->setRedirectUrl($node->toUrl());
  }

  public function validateOverride(array &$form, FormStateInterface $form_state): void {
    if (mb_strlen(trim((string) $form_state->getValue('reason'))) < 10) {
      $form_state->setErrorByName('reason', $this->t('Write the reason in a few words.'));
    }
  }

  public function override(array &$form, FormStateInterface $form_state): void {
    $node = $this->current($form_state);
    $canvas = (bool) $form_state->get('canvas');
    if (!$node || !$this->currentUser()->hasPermission('override meck publishing checks') || (!$canvas && !$this->gate->mayPublish($node))) {
      return;
    }
    $reason = trim((string) $form_state->getValue('reason'));
    $this->gate->override($node, $reason);
    if ($canvas) {
      $this->messenger()->addStatus($this->t('This version may be published now. Go back to Canvas to publish.'));
      return;
    }
    $this->gate->move($node, 'published', 'Published without passing the publishing checks. Reason: ' . $reason);
    $this->messenger()->addStatus($this->t('"@title" is published. The reason is in the audit log.', ['@title' => $node->label()]));
    $form_state->setRedirectUrl($node->toUrl());
  }

}
