<?php

namespace AcquiaCMS\Cli\Tests\Unit\Helpers\Task\Steps;

use AcquiaCMS\Cli\Helpers\Process\Commands\Composer;
use AcquiaCMS\Cli\Helpers\Task\Steps\DownloadDrupal;
use AcquiaCMS\Cli\Http\Client\Github\AcquiaRecommendedClient;
use AcquiaCMS\Cli\Http\Client\Github\ProjectTemplateClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class DownloadDrupalTest extends TestCase {

  /**
   * Tests the fallback, release discovery and explicitly pinned templates.
   */
  #[DataProvider('templates')]
  public function testImportsTemplate(?string $template, array $urls, array $responses): void {
    $http = new MockHttpClient();
    $http->setResponseFactory(static function (string $method, string $url) use (&$urls, &$responses): MockResponse {
      self::assertSame('GET', $method);
      self::assertSame(array_shift($urls), $url);
      $response = array_shift($responses);
      return $response instanceof MockResponse ? $response : new MockResponse($response);
    });
    $composer = $this->createMock(Composer::class);
    $commands = [];
    $composer->expects(self::exactly(6))->method('prepare')->willReturnCallback(static function (array $command) use (&$commands, $composer): Composer {
      $commands[] = $command;
      return $composer;
    });
    $composer->expects(self::exactly(6))->method('run')->willReturn(0);
    $step = new DownloadDrupal($composer, new AcquiaRecommendedClient($http), new ProjectTemplateClient($http));
    self::assertSame(0, $step->execute($template));
    self::assertSame([], $urls);
    $scaffold = json_decode($commands[1][3], TRUE);
    self::assertSame('docroot/', $scaffold['locations']['web-root']);
    self::assertSame(['[web-root]/example.gitignore' => FALSE], $scaffold['file-mapping']);
    self::assertSame(['docroot/core' => ['type:drupal-core'], 'recipes/{$name}' => ['type:drupal-recipe']], json_decode($commands[2][3], TRUE));
    self::assertSame(['config', '--no-plugins', 'allow-plugins.composer/installers', 'true'], $commands[3]);
    self::assertSame(['config', '--no-plugins', 'allow-plugins.symfony/runtime', 'true'], $commands[4]);
    self::assertSame(['require', '-W', 'drupal/core-recommended:^11'], $commands[5]);
  }

  /**
   * Provides sample GitHub templates and their responses.
   */
  public static function templates(): array {
    $manifest = static fn (string $root): string => json_encode([
      'repositories' => [['type' => 'composer', 'url' => 'https://packages.drupal.org/8']],
      'extra' => [
        'drupal-scaffold' => [
          'locations' => ['web-root' => "$root/"],
          'file-mapping' => [
            '.dockerignore' => ['append' => '.gitignore'],
            '[web-root]/robots.txt' => 'assets/robots.txt',
            '[web-root]/example.gitignore' => FALSE,
          ],
        ],
        'installer-paths' => ["$root/core" => ['type:drupal-core'], 'recipes/{$name}' => ['type:drupal-recipe']],
      ],
      'config' => ['allow-plugins' => ['composer/installers' => TRUE]],
      'require' => ['drupal/core-recommended' => '^11', 'acquia/acquia-cms-starterkit' => '^1'],
    ], JSON_THROW_ON_ERROR);
    return [
      'default' => [NULL, ['https://raw.githubusercontent.com/acquia/drupal-recommended-project/master/composer.json'], [$manifest('docroot')]],
      'latest release' => ['acquia/drupal-cms-project', ['https://api.github.com/repos/acquia/drupal-cms-project/releases/latest', 'https://raw.githubusercontent.com/acquia/drupal-cms-project/2.1.0/composer.json'], ['{"tag_name":"2.1.0"}', $manifest('docroot')]],
      'pinned Drupal template' => ['drupal/recommended-project@11.4.0', ['https://raw.githubusercontent.com/drupal/recommended-project/11.4.0/composer.json'], [$manifest('web')]],
      'no releases' => ['drupal/recommended-project', ['https://api.github.com/repos/drupal/recommended-project/releases/latest', 'https://api.github.com/repos/drupal/recommended-project/tags?per_page=100', 'https://raw.githubusercontent.com/drupal/recommended-project/12.0.1/composer.json'], [new MockResponse('', ['http_code' => 404]), new MockResponse('[{"name":"12.0.1"}]'), $manifest('web')]],
    ];
  }

}
