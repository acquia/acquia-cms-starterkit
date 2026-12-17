<?php

namespace AcquiaCMS\Cli\Helpers\Task\Steps;

use AcquiaCMS\Cli\Exception\AcmsCliException;
use AcquiaCMS\Cli\Helpers\Process\Commands\Drush;
use AcquiaCMS\Cli\Helpers\Task\SharedFactory;
use Symfony\Component\Process\Process;

/**
 * Run the drush or Drupal core CLI command to install Drupal site.
 */
class SiteInstall {

  /**
   * A drush command object.
   *
   * @var \AcquiaCMS\Cli\Helpers\Process\Commands\Drush
   */
  public $drushCommand;

  /**
   * Site name.
   *
   * @var string
   */
  public string $siteName;

  /**
   * Account password.
   *
   * @var string
   */
  protected string $password;

  /**
   * Constructs an object.
   *
   * @param \AcquiaCMS\Cli\Helpers\Process\Commands\Drush $drush
   *   Holds the drush command class object.
   */
  public function __construct(Drush $drush) {
    $this->drushCommand = $drush;
    SharedFactory::setData('password');
    $this->password = SharedFactory::getData('password');
  }

  /**
   * Run the drush or dr commands to install Drupal.
   *
   * @param array $args
   *   An array of params argument to pass.
   * @param callable|null $confirm
   *   Asks the user a yes/no question; receives the question text.
   */
  public function execute(array $args = [], ?callable $confirm = NULL): int {
    // Handle the account password.
    if (array_key_exists('account-pass', $args)) {
      $this->password = $args['account-pass'];
      unset($args['account-pass']);
    }

    $this->siteName = array_key_exists('site-name', $args) ?
      $args['site-name'] : $args['name'];
    unset($args['name']);
    unset($args['site-name']);

    // Remove without-product-info from argument as it is only used internally.
    unset($args['without-product-info']);

    // Support Drupal core's `dr install` CLI (Drupal 11.4+ / 12 + Drush 15).
    if ($this->drushCommand->isDr()) {
      $siteInstallCommand = [
        'install',
        'minimal',
        "--site-name=$this->siteName",
        "--password=$this->password",
        '--no-interaction',
      ];

      if (!empty($args['locale'])) {
        $siteInstallCommand[] = '--langcode=' . $args['locale'];
      }
      return $this->installWithDr($siteInstallCommand, $args, $confirm);
    }

    // Prepare site install command data for Drush 11–13.
    $siteInstallCommand = [
      "site:install",
      "minimal",
      "--site-name=$this->siteName",
      "--account-pass=$this->password",
    ];

    // Iterate arguments i.e options to prepare for site install.
    foreach ($args as $key => $value) {
      if ($value != "true") {
        $siteInstallCommand[] = "--" . $key . "=" . $value;
      }
      else {
        $siteInstallCommand[] = "--" . $key;
      }
    }

    return $this->drushCommand->prepare($siteInstallCommand)->run();
  }

  /**
   * Installs with core, preserving configured database and multisite settings.
   *
   * @param array $command
   *   Arguments for a fresh Core CLI installation.
   * @param array $args
   *   The install options.
   * @param callable|null $confirm
   *   Asks the user a yes/no question; receives the question text.
   */
  protected function installWithDr(array $command, array $args, ?callable $confirm = NULL): int {
    $root = $this->drushCommand->getDrRoot();
    if ($root === NULL) {
      throw new \RuntimeException('The Drupal Core CLI target is missing.');
    }

    $existingConfig = !empty($args['existing-config']);
    $helper = [
      PHP_BINARY,
      dirname(__DIR__, 4) . '/bin/install-drupal.php',
      $args['uri'] ?? 'default',
      $this->siteName,
      $args['locale'] ?? 'en',
      $existingConfig ? '1' : '0',
    ];
    $site = $this->probeSite($helper, $root);
    if ($site['installed']) {
      $this->confirmReinstall($args, $confirm);
    }

    $env = ['DRUPAL_DEV_SITE_PATH' => $site['path']];
    $restoreModes = [];
    try {
      foreach ([$root . '/' . $site['path'], $root . '/' . $site['path'] . '/settings.php'] as $path) {
        if (file_exists($path) && !is_writable($path)) {
          $mode = fileperms($path);
          if ($mode === FALSE || !chmod($path, ($mode & 0777) | 0200)) {
            throw new \RuntimeException("Could not make $path writable for installation.");
          }
          $restoreModes[$path] = $mode & 0777;
        }
      }

      if ($site['installed']) {
        // Core's sql:drop has no --yes option; use --no-interaction.
        $this->drushCommand->prepare(['sql:drop', '--no-interaction'])->run($env);
      }
      if ($site['configured'] || $existingConfig) {
        // `dr install` only installs to SQLite and treats any configured
        // database connection (e.g. DDEV, Acquia Cloud) as an installed site,
        // so run core's installer against the configured connection instead.
        $this->runInstaller($helper, $root, $env + [
          'ACMS_INSTALL_PASSWORD' => $this->password,
        ]);
        return 0;
      }

      return $this->drushCommand->prepare($command)->run($env);
    }
    finally {
      foreach (array_reverse($restoreModes, TRUE) as $path => $mode) {
        chmod($path, $mode);
      }
    }
  }

  /**
   * Asks whether an already installed site should be dropped.
   *
   * @param array $args
   *   The install options.
   * @param callable|null $confirm
   *   Asks the user a yes/no question; receives the question text.
   *
   * @throws \AcquiaCMS\Cli\Exception\AcmsCliException
   *   Thrown when the existing site should be kept.
   */
  protected function confirmReinstall(array $args, ?callable $confirm): void {
    $cancelled = 'Drupal is already installed. Installation cancelled; the existing site was kept.';
    if (!empty($args['no'])) {
      throw new AcmsCliException($cancelled);
    }
    if (!empty($args['yes']) || !empty($args['no-interaction'])) {
      return;
    }
    $question = 'Drupal is already installed. Do you want to drop the existing site and start fresh? (y/N) ';
    if ($confirm === NULL || !$confirm($question)) {
      throw new AcmsCliException($cancelled);
    }
  }

  /**
   * Returns the site path and whether it has a database and is installed.
   *
   * @param array $helper
   *   The installer helper command.
   * @param string $root
   *   The Drupal root.
   *
   * @return array{path: string, configured: bool, installed: bool}
   *   The site information.
   */
  protected function probeSite(array $helper, string $root): array {
    $probe = new Process([...$helper, 'probe'], $root);
    $probe->mustRun();
    return json_decode($probe->getOutput(), TRUE, 512, JSON_THROW_ON_ERROR);
  }

  /**
   * Runs core's installer against the configured database.
   *
   * @param array $helper
   *   The installer helper command.
   * @param string $root
   *   The Drupal root.
   * @param array $env
   *   Environment variables.
   */
  protected function runInstaller(array $helper, string $root, array $env): void {
    $process = new Process([...$helper, 'install'], $root, $env, NULL, NULL);
    $process->mustRun();
  }

}
