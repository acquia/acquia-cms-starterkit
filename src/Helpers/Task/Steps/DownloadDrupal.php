<?php

namespace AcquiaCMS\Cli\Helpers\Task\Steps;

use AcquiaCMS\Cli\Exception\AcmsCliException;
use AcquiaCMS\Cli\Helpers\Process\Commands\Composer;
use AcquiaCMS\Cli\Http\Client\Github\AcquiaRecommendedClient;
use AcquiaCMS\Cli\Http\Client\Github\ProjectTemplateClient;

/**
 * Imports Composer settings and dependencies from a Drupal project template.
 */
class DownloadDrupal {

  /**
   * A composer command object.
   *
   * @var \AcquiaCMS\Cli\Helpers\Process\Commands\Composer
   */
  protected $composerCommand;

  /**
   * The default project template client.
   *
   * @var \AcquiaCMS\Cli\Http\Client\Github\AcquiaRecommendedClient
   */
  protected $client;

  /**
   * Constructs an object.
   *
   * @param \AcquiaCMS\Cli\Helpers\Process\Commands\Composer $composer
   *   Holds the composer command class object.
   * @param \AcquiaCMS\Cli\Http\Client\Github\AcquiaRecommendedClient $client
   *   The Acquia recommended project client.
   * @param \AcquiaCMS\Cli\Http\Client\Github\ProjectTemplateClient $templateClient
   *   The configurable project template client.
   */
  public function __construct(Composer $composer, AcquiaRecommendedClient $client, private ProjectTemplateClient $templateClient) {
    $this->composerCommand = $composer;
    $this->client = $client;
  }

  /**
   * Run all the commands needed to download Drupal.
   *
   * @param mixed $projectTemplate
   *   The optional project_template value from the starter kit YAML.
   */
  public function execute(mixed $projectTemplate = NULL): int {
    if ($projectTemplate !== NULL && !is_string($projectTemplate)) {
      throw new AcmsCliException('project_template must be a GitHub owner/repository string.');
    }
    $manifest = $projectTemplate === NULL || $projectTemplate === ''
      ? $this->client->getFileContents('composer.json')
      : $this->templateClient->getManifest($projectTemplate);
    $jsonArray = json_decode($manifest);
    if (!is_object($jsonArray) || (!isset($jsonArray->require->{'drupal/core-recommended'}) && !isset($jsonArray->require->{'drupal/core'}))) {
      throw new AcmsCliException('The project template must have a valid composer.json requiring Drupal core.');
    }

    $this->normalizeWebRoot($jsonArray);
    $this->removeTemplateFileMappings($jsonArray);
    // Composer prepends repositories; import in reverse priority order.
    foreach (array_reverse((array) ($jsonArray->repositories ?? []), TRUE) as $repoName => $data) {
      $repoName = is_int($repoName) ? "acms-template-$repoName" : $repoName;
      $this->composerCommand->prepare([
        "config",
        "--json",
        "repositories.$repoName",
        json_encode($data),
      ])->run();
    }
    foreach ($jsonArray->extra ?? [] as $key => $data) {
      $this->composerCommand->prepare([
        "config",
        "--json",
        "extra.$key",
        json_encode($data),
      ])->run();
    }
    $allowPlugins = (array) ($jsonArray->config->{'allow-plugins'} ?? []);
    // Drupal core 11.5+ requires the symfony/runtime Composer plugin, which
    // older templates do not allow; non-interactive Composer would block it.
    $allowPlugins += ['symfony/runtime' => TRUE];
    foreach ($allowPlugins as $plugin => $value) {
      $this->composerCommand->prepare([
        "config",
        "--no-plugins",
        "allow-plugins.$plugin",
        $value ? 'true' : 'false',
      ])->run();
    }
    $requirePackages = (array) $jsonArray->require;
    $requirePackages = array_filter($requirePackages, function ($package) {
      return $package != "acquia/acquia-cms-starterkit";
    }, ARRAY_FILTER_USE_KEY);
    $packages = array_map(function ($key, $value) {
      return $key . ":" . $value;
    }, array_keys($requirePackages), $requirePackages);
    $requireCommand = array_merge(["require", "-W"], $packages);
    return $this->composerCommand->prepare($requireCommand)->run();
  }

  /**
   * Maps templates using web/ to the starter kit's docroot/ layout.
   */
  private function normalizeWebRoot(object $manifest): void {
    $scaffold = $manifest->extra->{'drupal-scaffold'} ?? NULL;
    $webRoot = $scaffold->locations->{'web-root'} ?? NULL;
    if ($webRoot === 'docroot' || $webRoot === 'docroot/') {
      return;
    }
    if ($webRoot !== 'web' && $webRoot !== 'web/') {
      throw new AcmsCliException('The project template must declare a Drupal scaffold web root of web/ or docroot/.');
    }

    foreach ($scaffold->locations as $key => $path) {
      if (is_string($path) && str_starts_with($path, 'web/')) {
        $scaffold->locations->{$key} = 'docroot/' . substr($path, 4);
      }
    }
    $scaffold->locations->{'web-root'} = 'docroot/';
    $paths = new \stdClass();
    foreach ($manifest->extra->{'installer-paths'} ?? [] as $path => $packages) {
      $path = str_starts_with($path, 'web/') ? 'docroot/' . substr($path, 4) : $path;
      $paths->{$path} = [...($paths->{$path} ?? []), ...$packages];
    }
    $manifest->extra->{'installer-paths'} = $paths;
  }

  /**
   * Removes scaffold mappings sourced from files in the template repository.
   *
   * Only the template's composer.json is imported, so files such as the
   * .gitignore used by drupal/cms would be missing and break scaffolding.
   */
  private function removeTemplateFileMappings(object $manifest): void {
    $mappings = $manifest->extra->{'drupal-scaffold'}->{'file-mapping'} ?? NULL;
    if (!is_object($mappings)) {
      return;
    }
    foreach (get_object_vars($mappings) as $key => $mapping) {
      if (is_string($mapping) || (is_object($mapping) && (isset($mapping->path) || isset($mapping->append) || isset($mapping->prepend)))) {
        unset($mappings->{$key});
      }
    }
  }

}
