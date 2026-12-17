<?php

namespace AcquiaCMS\Cli\Helpers\Task\Steps;

use AcquiaCMS\Cli\Exception\AcmsCliException;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * Applies ordered Drupal recipes to the installed site.
 */
class ApplyRecipes {

  /**
   * Constructs the step.
   */
  public function __construct(private string $root_dir) {}

  /**
   * Validates recipe configuration and builds the commands before site install.
   *
   * @return list<list<string>>
   *   The recipe commands, in the order they should be executed.
   */
  public function prepare(mixed $recipes, string $uri, bool $interactive, string $siteSubdirectory = ''): array {
    if (!is_array($recipes) || !array_is_list($recipes)) {
      throw new AcmsCliException('recipes.install must be an ordered list of project-relative recipe directories.');
    }
    if ($recipes === []) {
      return [];
    }

    $root = realpath($this->root_dir);
    if ($root === FALSE) {
      throw new AcmsCliException('Could not locate the project root for recipe installation.');
    }
    $command = $this->getBaseCommand($root, $uri, $siteSubdirectory);
    if (!$interactive) {
      $command[] = '--no-interaction';
    }
    $commands = [];
    foreach ($recipes as $directory) {
      if (!is_string($directory) || $directory === '' || Path::isAbsolute($directory)) {
        throw new AcmsCliException('Each recipes.install entry must be a project-relative directory.');
      }
      $path = realpath($root . '/' . $directory);
      if ($path === FALSE || !Path::isBasePath($root, $path) || !is_file($path . '/recipe.yml')) {
        throw new AcmsCliException("Recipe directory '$directory' must contain recipe.yml and be inside the project.");
      }
      $commands[] = [...$command, '--', $path];
    }
    return $commands;
  }

  /**
   * Runs the prepared recipe commands and stops on the first failure.
   */
  public function execute(array $commands, OutputInterface $output, bool $interactive): void {
    foreach ($commands as $command) {
      $process = new Process($command, $this->root_dir, ['DRUPAL_DEV_SITE_PATH' => FALSE], NULL, NULL);
      if ($interactive && Process::isTtySupported()) {
        $process->setTty(TRUE);
      }
      elseif ($interactive) {
        $process->setInput(STDIN);
      }
      try {
        $process->mustRun(static fn (string $type, string $buffer) => $output->write($buffer, FALSE, OutputInterface::OUTPUT_RAW));
      }
      catch (ProcessFailedException $e) {
        $path = end($command);
        throw new AcmsCliException("Could not apply recipe '$path' (exit status {$process->getExitCode()}).", 0, $e);
      }
    }
  }

  /**
   * Selects the recipe command supported by the installed version of core.
   */
  private function getBaseCommand(string $root, string $uri, string $siteSubdirectory): array {
    foreach (['docroot', 'web'] as $directory) {
      $core = "$root/$directory/core";
      if (is_file("$core/scripts/dr") && is_file("$core/lib/Drupal/Core/Recipe/Command/RecipeCommand.php")) {
        if ($siteSubdirectory !== '' && $uri === 'default') {
          throw new AcmsCliException('Recipe installation on a multisite requires --uri.');
        }
        $command = [PHP_BINARY, "$core/scripts/dr", 'recipe:apply'];
        if ($uri !== 'default') {
          $command[] = "--url=$uri";
        }
        return $command;
      }
      if (is_file("$core/scripts/drupal") && is_file("$core/lib/Drupal/Core/Recipe/RecipeCommand.php")) {
        if ($uri !== 'default' || $siteSubdirectory !== '') {
          throw new AcmsCliException('Multisite recipe installation requires the Drupal core dr CLI.');
        }
        return [PHP_BINARY, "$core/scripts/drupal", 'recipe'];
      }
    }
    throw new AcmsCliException('Recipe installation requires Drupal core 10.3 or later.');
  }

}
