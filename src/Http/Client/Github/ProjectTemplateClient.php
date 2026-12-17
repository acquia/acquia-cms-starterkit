<?php

namespace AcquiaCMS\Cli\Http\Client\Github;

use AcquiaCMS\Cli\Exception\AcmsCliException;
use Composer\Semver\Semver;
use Composer\Semver\VersionParser;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Fetches Composer manifests from configurable GitHub project templates.
 */
class ProjectTemplateClient {

  /**
   * Constructs the client.
   */
  public function __construct(private HttpClientInterface $httpClient) {}

  /**
   * Fetches the manifest at an explicit ref, the latest release or tag, or HEAD.
   */
  public function getManifest(string $template): string {
    if (!preg_match('~\A([a-z0-9_-]+/[a-z0-9_.-]+)(?:@([a-z0-9_][a-z0-9_./-]*))?\z~i', $template, $matches)
      || preg_match('~(?:^|/)\.{1,2}(?:/|@|$)~', $template)) {
      throw new AcmsCliException('project_template must be a GitHub owner/repository, optionally followed by @ref.');
    }

    $repository = $matches[1];
    $ref = $matches[2] ?? NULL;
    try {
      if ($ref === NULL) {
        $release = $this->httpClient->request('GET', "https://api.github.com/repos/$repository/releases/latest");
        if ($release->getStatusCode() === 404) {
          $ref = $this->getLatestStableTag($repository) ?? 'HEAD';
        }
        else {
          $ref = $release->toArray()['tag_name'] ?? NULL;
          if (!is_string($ref) || $ref === '') {
            throw new AcmsCliException("GitHub did not return a release tag for $repository.");
          }
        }
      }

      $ref = implode('/', array_map('rawurlencode', explode('/', $ref)));
      return $this->httpClient->request('GET', "https://raw.githubusercontent.com/$repository/$ref/composer.json")->getContent();
    }
    catch (ExceptionInterface $e) {
      throw new AcmsCliException("Could not fetch the Composer manifest for $template: " . $e->getMessage(), 0, $e);
    }
  }

  /**
   * Returns the newest stable tag for repositories without GitHub releases.
   */
  private function getLatestStableTag(string $repository): ?string {
    $tags = $this->httpClient->request('GET', "https://api.github.com/repos/$repository/tags?per_page=100")->toArray();
    $parser = new VersionParser();
    $stable = [];
    foreach ($tags as $tag) {
      $name = $tag['name'] ?? NULL;
      if (!is_string($name)) {
        continue;
      }
      try {
        $parser->normalize($name);
      }
      catch (\UnexpectedValueException) {
        continue;
      }
      if (VersionParser::parseStability($name) === 'stable') {
        $stable[] = $name;
      }
    }
    return Semver::rsort($stable)[0] ?? NULL;
  }

}
