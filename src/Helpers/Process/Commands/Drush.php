<?php

namespace AcquiaCMS\Cli\Helpers\Process\Commands;

/**
 * Executes Drush (<=13) or Drupal Core CLI `dr` (Drupal 11.4+ / 12 + Drush 15).
 */
class Drush extends CommandBase {

  /**
   * Determines if Drupal core's `dr` CLI should be used instead of `drush`.
   */
  public function isDr(): bool {
    $drushPath = $this->rootDir . '/vendor/bin/drush';
    if ($this->getDrRoot() === NULL) {
      return FALSE;
    }
    if (!file_exists($drushPath)) {
      return TRUE;
    }

    // Check both the Composer proxy and the actual Drush entry point.
    $pathsToCheck = array_unique(array_filter([
      $drushPath,
      realpath($drushPath) ?: NULL,
      $this->rootDir . '/vendor/drush/drush/drush',
    ]));

    foreach ($pathsToCheck as $path) {
      if (is_file($path)) {
        $script = @file_get_contents($path);
        if (is_string($script) && str_contains($script, 'weitzman.github.io/blog/drush-15')) {
          return TRUE;
        }
      }
    }

    return FALSE;
  }

  /**
   * Returns the Drupal root targeted by the executable Core CLI proxy.
   */
  public function getDrRoot(): ?string {
    $proxy = $this->rootDir . '/vendor/bin/dr';
    if (!is_file($proxy) || !is_executable($proxy)) {
      return NULL;
    }

    $script = is_link($proxy) ? '' : file_get_contents($proxy);
    foreach (['docroot', 'web'] as $directory) {
      $root = $this->rootDir . '/' . $directory;
      $target = $root . '/core/scripts/dr';
      if (is_file($target) && (realpath($proxy) === realpath($target)
        || (is_string($script) && str_contains($script, '/' . $directory . '/core/scripts/dr')))) {
        return $root;
      }
    }
    return NULL;
  }

  /**
   * Checks the active site's module state, including installed dependencies.
   */
  public function isModuleEnabled(string $module): bool {
    $code = 'echo \Drupal::moduleHandler()->moduleExists(' . var_export($module, TRUE) . ') ? "1" : "0";';
    return trim($this->prepare(['php:eval', $code])->runQuietly()) === '1';
  }

  /**
   * {@inheritdoc}
   */
  public function getBaseCommand(): string {
    return $this->isDr() ? './vendor/bin/dr' : './vendor/bin/drush';
  }

  /**
   * {@inheritdoc}
   */
  protected function getCommand(array $commands): array {
    $uri = $this->input->getParameterOption(['--uri', '-l']);
    $isDr = $this->isDr();

    if ($isDr && isset($commands[0]) && $commands[0] === 'config:set') {
      $confirmed = in_array('--yes', $commands, TRUE) || in_array('-y', $commands, TRUE);
      $commands = array_values(array_filter(
        $commands,
        static fn ($arg) => !in_array($arg, ['--yes', '-y'], TRUE)
      ));
      if ($confirmed && !in_array('--no-interaction', $commands, TRUE)) {
        $commands[] = '--no-interaction';
      }
    }

    $commands = parent::getCommand($commands);

    if ($uri && (!$isDr || $uri !== 'default')) {
      $flag = $isDr ? '--url=' . $uri : '--uri=' . $uri;
      $commands = array_unique(array_merge($commands, [$flag]));
    }

    return $commands;
  }

}
