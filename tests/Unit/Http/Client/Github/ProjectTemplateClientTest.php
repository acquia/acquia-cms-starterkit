<?php

namespace AcquiaCMS\Cli\Tests\Unit\Http\Client\Github;

use AcquiaCMS\Cli\Exception\AcmsCliException;
use AcquiaCMS\Cli\Http\Client\Github\ProjectTemplateClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(ProjectTemplateClient::class)]
#[Group('acquia_cms_starterkit')]
class ProjectTemplateClientTest extends TestCase {

  /**
   * Tests that the latest release is used when one exists.
   */
  public function testUsesLatestRelease(): void {
    $urls = [];
    $client = $this->createClient([
      new MockResponse('{"tag_name":"2.1.0"}'),
      new MockResponse('{"name":"acquia/drupal-cms-project"}'),
    ], $urls);
    $this->assertSame('{"name":"acquia/drupal-cms-project"}', $client->getManifest('acquia/drupal-cms-project'));
    $this->assertSame('https://raw.githubusercontent.com/acquia/drupal-cms-project/2.1.0/composer.json', $urls[1]);
  }

  /**
   * Tests that the newest stable tag is used when there are no releases.
   */
  public function testFallsBackToLatestStableTag(): void {
    $urls = [];
    $client = $this->createClient([
      new MockResponse('{}', ['http_code' => 404]),
      new MockResponse('[{"name":"12.1.0-rc1"},{"name":"11.3.9"},{"name":"12.0.1"},{"name":"not-a-version"}]'),
      new MockResponse('{}'),
    ], $urls);
    $client->getManifest('drupal/recommended-project');
    $this->assertSame('https://raw.githubusercontent.com/drupal/recommended-project/12.0.1/composer.json', $urls[2]);
  }

  /**
   * Tests that HEAD is used when there are no releases or stable tags.
   */
  public function testFallsBackToHead(): void {
    $urls = [];
    $client = $this->createClient([
      new MockResponse('{}', ['http_code' => 404]),
      new MockResponse('[]'),
      new MockResponse('{}'),
    ], $urls);
    $client->getManifest('example/project');
    $this->assertSame('https://raw.githubusercontent.com/example/project/HEAD/composer.json', $urls[2]);
  }

  /**
   * Tests that an explicit ref skips release lookup.
   */
  public function testUsesExplicitRef(): void {
    $urls = [];
    $client = $this->createClient([new MockResponse('{}')], $urls);
    $client->getManifest('drupal/recommended-project@11.3.0');
    $this->assertSame(['https://raw.githubusercontent.com/drupal/recommended-project/11.3.0/composer.json'], $urls);
  }

  /**
   * Tests that invalid template names are rejected.
   */
  public function testRejectsInvalidTemplate(): void {
    $urls = [];
    $this->expectException(AcmsCliException::class);
    $this->createClient([], $urls)->getManifest('../project');
  }

  /**
   * Creates a client that records requested URLs.
   *
   * @param \Symfony\Component\HttpClient\Response\MockResponse[] $responses
   *   The responses to return in order.
   * @param string[] $urls
   *   Receives the requested URLs.
   */
  private function createClient(array $responses, array &$urls): ProjectTemplateClient {
    return new ProjectTemplateClient(new MockHttpClient(static function (string $method, string $url) use (&$responses, &$urls): MockResponse {
      $urls[] = $url;
      return array_shift($responses);
    }));
  }

}
