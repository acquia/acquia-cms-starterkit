<?php

namespace AcquiaCMS\Cli\Helpers\Task\Steps;

use AcquiaCMS\Cli\Enum\StatusCodes;
use AcquiaCMS\Cli\Helpers\Process\Commands\Drush;

/**
 * Run the drush command to enable Drupal modules.
 */
class EnableModules {

  /**
   * A drush command object.
   *
   * @var \AcquiaCMS\Cli\Helpers\Process\Commands\Drush
   */
  protected $drushCommand;

  /**
   * Constructs an object.
   *
   * @param \AcquiaCMS\Cli\Helpers\Process\Commands\Drush $drush
   *   Holds the drush command class object.
   */
  public function __construct(Drush $drush) {
    $this->drushCommand = $drush;
  }

  /**
   * Run the drush commands to enable Drupal modules.
   *
   * @param array $args
   *   An array of params argument to pass.
   */
  public function execute(array $args = []) :int {
    $modules = $args['modules'];
    if (!$modules) {
      return StatusCodes::OK;
    }
    if ($this->drushCommand->isDr()) {
      $command = ['ex:install', '--yes', implode(',', $modules)];
    }
    else {
      $command = array_merge(['en', '--yes'], $modules);
    }
    $this->drushCommand->prepare($command)->run($args['keys'] ?? []);
    return StatusCodes::OK;
  }

}
