<?php

namespace AcquiaCMS\Cli\Helpers\Task\Steps;

use AcquiaCMS\Cli\Cli;
use AcquiaCMS\Cli\Exception\AcmsCliException;
use AcquiaCMS\Cli\Helpers\Parsers\JsonParser;
use AcquiaCMS\Cli\Helpers\Process\Commands\Composer;

/**
 * Run the drush command to enable Drupal modules.
 */
class DownloadModules {

  /**
   * A composer command object.
   *
   * @var \AcquiaCMS\Cli\Helpers\Process\Commands\Composer
   */
  protected $composerCommand;

  /**
   * The AcquiaCMS Cli object.
   *
   * @var \AcquiaCMS\Cli\Cli
   */
  protected $acquiaCmsCli;

  /**
   * Constructs an object.
   *
   * @param \AcquiaCMS\Cli\Helpers\Process\Commands\Composer $composer
   *   Holds the composer command class object.
   * @param \AcquiaCMS\Cli\Cli $acquiaCmsCli
   *   Hold an Acquia CMS Cli object.
   */
  public function __construct(Composer $composer, Cli $acquiaCmsCli) {
    $this->acquiaCmsCli = $acquiaCmsCli;
    $this->composerCommand = $composer;
  }

  /**
   * Run the drush commands to download Drupal modules & themes.
   *
   * @param array $args
   *   An array of params argument to pass.
   */
  public function execute(array $args = []) :int {
    $composerContents = $this->acquiaCmsCli->getRootComposer();
    $composerContents = json_decode($composerContents);
    $composerContentsExtra = $composerContents->extra ?? new \stdClass();
    $recipes = $args['recipes']['require'] ?? [];
    if (!is_array($recipes) || !array_is_list($recipes)) {
      throw new AcmsCliException('recipes.require must be a list of Composer packages.');
    }
    $recipeNames = [];
    foreach ($recipes as $package) {
      if (!is_string($package) || !preg_match('~\A([a-z0-9_.-]+/[a-z0-9_.-]+)(?::.+)?\z~', $package, $matches)) {
        throw new AcmsCliException('recipes.require entries must use vendor/package, optionally followed by :version.');
      }
      $recipeNames[] = $matches[1];
    }
    if (!isset($composerContents->{'minimum-stability'}) || (isset($composerContents->{'minimum-stability'}) && $composerContents->{'minimum-stability'} != "dev")) {
      $this->composerCommand->prepare([
        "config",
        "minimum-stability",
        "dev",
      ])->run();
    }
    if (empty($composerContents->{'prefer-stable'})) {
      $this->composerCommand->prepare([
        "config",
        "prefer-stable",
        "true",
      ])->run();
    }
    if (!isset($composerContentsExtra->{'enable-patching'}) || (isset($composerContentsExtra->{'enable-patching'}) && !$composerContentsExtra->{'enable-patching'})) {
      $this->composerCommand->prepare([
        "config",
        "extra.enable-patching",
        "true",
      ])->run();
    }
    $packages = array_merge($args['modules']['require'], $args['themes']['require']);

    // Update allow plugin section for php-http/discovery. The acquia_cms_place
    // module has indirect dependency to plugin php-http/discovery. So, below
    // check we've added for the acquia_cms_article module, as the module
    // acquia_cms_place is not directly getting installed by an starter-kit.
    $allowedPlugins = (array) ($composerContents->config->{'allow-plugins'} ?? []);
    if (in_array('acquia_cms_article', $args['modules']['require']) && !array_key_exists('php-http/discovery', $allowedPlugins)) {
      $this->composerCommand->prepare([
        "config",
        "--no-plugins",
        "allow-plugins.php-http/discovery",
        "true",
      ])->run();
    }
    // Add nnnick/chartjs, swagger-api/swagger-ui library in installer paths.
    $webRoot = rtrim($composerContentsExtra->{'drupal-scaffold'}->locations->{'web-root'} ?? 'docroot', '/');
    $paths = (array) ($composerContentsExtra->{'installer-paths'} ?? []);
    $libraryPath = $this->findInstallerPath($paths, 'drupal-library') ?? $webRoot . '/libraries/{$name}';
    $libraryPackages = ['nnnick/chartjs'];
    if ($args['name'] == 'Acquia CMS Headless') {
      $libraryPackages[] = 'swagger-api/swagger-ui';
    }
    $paths[$libraryPath] = array_values(array_unique([
      ...($paths[$libraryPath] ?? ['type:drupal-library']),
      ...$libraryPackages,
    ]));
    if ($recipeNames !== []) {
      if ($this->findInstallerPath($paths, 'drupal-recipe') === NULL) {
        $paths['recipes/{$name}'] = ['type:drupal-recipe'];
      }
      // Keep explicitly requested recipes installed and available to apply.
      $unpack = (array) ($composerContentsExtra->{'drupal-recipe-unpack'} ?? []);
      $unpack['ignore'] = array_values(array_unique([...($unpack['ignore'] ?? []), ...$recipeNames]));
      $this->composerCommand->prepare([
        'config', '--json', 'extra.drupal-recipe-unpack', json_encode($unpack, JSON_THROW_ON_ERROR),
      ])->run();
    }
    $this->composerCommand->prepare([
      'config', '--json', 'extra.installer-paths', json_encode((object) $paths, JSON_THROW_ON_ERROR),
    ])->run();
    // Add mnsami/composer-custom-directory-installer package.
    if (!array_key_exists('mnsami/composer-custom-directory-installer', $allowedPlugins)) {
      $this->composerCommand->prepare([
        "config",
        "--no-plugins",
        "allow-plugins.mnsami/composer-custom-directory-installer",
        "true",
      ])->run();
    }
    $packages = [...JsonParser::downloadPackages($packages), ...$recipes];
    if (!isset($composerContents->require->{'drush/drush'})) {
      $packages[] = 'drush/drush:^11 || ^12 || ^13 || ^15';
    }
    if ($packages !== []) {
      $this->composerCommand->prepare(['require', '-W', ...$packages])->run();
    }
    return $this->composerCommand->prepare(["update", "--lock"])->run();
  }

  /**
   * Finds the template's installer path for a package type.
   */
  private function findInstallerPath(array $paths, string $type): ?string {
    foreach ($paths as $path => $packages) {
      if (in_array("type:$type", $packages, TRUE)) {
        return $path;
      }
    }
    return NULL;
  }

}
