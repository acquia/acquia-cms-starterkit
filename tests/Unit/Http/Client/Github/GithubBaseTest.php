<?php

namespace AcquiaCMS\Cli\Tests\Unit\Http\Client\Github;

use AcquiaCMS\Cli\Http\Client\Github\GithubBase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class GithubBaseTest extends TestCase {

  /**
   * Tests returning the GitHub repository name.
   */
  public function testGetRepoName(): void {
    $client = new class(new MockHttpClient()) extends GithubBase {

      /**
       * {@inheritdoc}
       */
      public function getRepoName(): string {
        return 'acquia/acquia_cms';
      }

    };

    $this->assertSame('acquia/acquia_cms', $client->getRepoName());
  }

  /**
   * Tests fetching the latest release tag and its manifest.
   */
  public function testGetLatestReleaseTagAndFileContents(): void {
    $release = new MockResponse('{"tag_name":"1.4.6"}');
    $manifest = new MockResponse('{"name":"acquia/acquia_cms"}');
    $client = new class(new MockHttpClient([$release, $manifest])) extends GithubBase {

      /**
       * {@inheritdoc}
       */
      public function getRepoName(): string {
        return 'acquia/acquia_cms';
      }

    };

    $this->assertSame('1.4.6', $client->getLatestReleaseTag());
    $this->assertSame('{"name":"acquia/acquia_cms"}', $client->getFileContents('composer.json'));
  }

}
