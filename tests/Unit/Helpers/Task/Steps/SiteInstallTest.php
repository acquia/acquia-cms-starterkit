<?php

namespace AcquiaCMS\Cli\Tests\Unit\Helpers\Task\Steps;

use AcquiaCMS\Cli\Exception\AcmsCliException;
use AcquiaCMS\Cli\Helpers\Process\Commands\Drush;
use AcquiaCMS\Cli\Helpers\Task\Steps\SiteInstall;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

#[CoversClass(SiteInstall::class)]
#[Group('acquia_cms_starterkit')]
class SiteInstallTest extends TestCase {

  /**
   * Commands passed to the console runner.
   *
   * @var array
   */
  protected array $commands = [];

  /**
   * Creates a console runner stub that records prepared commands.
   */
  protected function createRunner(bool $is_dr): Drush&Stub {
    $runner = $this->createStub(Drush::class);
    $runner->method('isDr')->willReturn($is_dr);
    $runner->method('getDrRoot')->willReturn(sys_get_temp_dir());
    $runner->method('prepare')->willReturnCallback(function (array $command) use ($runner): Drush {
      $this->commands[] = $command;
      return $runner;
    });
    $runner->method('run')->willReturn(0);
    return $runner;
  }

  /**
   * Creates the step with a stubbed site probe and installer.
   */
  protected function createStep(Drush $runner, array $site, array &$installed): SiteInstall {
    return new class($runner, $site, $installed) extends SiteInstall {

      public function __construct(Drush $drush, private array $site, private array &$installed) {
        parent::__construct($drush);
      }

      protected function probeSite(array $helper, string $root): array {
        return $this->site;
      }

      protected function runInstaller(array $helper, string $root, array $env): void {
        $this->installed[] = $helper;
      }

    };
  }

  /**
   * Tests the Drush 11–13 site:install command.
   */
  public function testDrushSiteInstall(): void {
    $installed = [];
    $step = $this->createStep($this->createRunner(FALSE), [], $installed);
    $step->execute([
      'name' => 'Test',
      'account-pass' => 'secret',
      'uri' => 'default',
      'yes' => 'true',
      'without-product-info' => TRUE,
    ]);
    $this->assertSame([[
      'site:install',
      'minimal',
      '--site-name=Test',
      '--account-pass=secret',
      '--uri=default',
      '--yes',
    ],
    ], $this->commands);
    $this->assertSame([], $installed);
  }

  /**
   * Tests `dr install` on a site without a configured database.
   */
  public function testDrInstallFreshSite(): void {
    $installed = [];
    $site = ['path' => 'sites/default', 'configured' => FALSE, 'installed' => FALSE];
    $step = $this->createStep($this->createRunner(TRUE), $site, $installed);
    $step->execute(['name' => 'Test', 'account-pass' => 'secret', 'locale' => 'fr']);
    $this->assertSame([[
      'install',
      'minimal',
      '--site-name=Test',
      '--password=secret',
      '--no-interaction',
      '--langcode=fr',
    ],
    ], $this->commands);
    $this->assertSame([], $installed);
  }

  /**
   * Tests installing into a configured database that is still empty.
   */
  public function testDrInstallConfiguredDatabase(): void {
    $installed = [];
    $site = ['path' => 'sites/default', 'configured' => TRUE, 'installed' => FALSE];
    $confirm = fn (): bool => $this->fail('An empty database must not ask to drop it.');
    $step = $this->createStep($this->createRunner(TRUE), $site, $installed);
    $step->execute(['name' => 'Test', 'account-pass' => 'secret'], $confirm);
    $this->assertSame([], $this->commands);
    $this->assertCount(1, $installed);
  }

  /**
   * Tests replacing an installed site once confirmed.
   */
  #[DataProvider('providerConfirmedReinstall')]
  public function testDrReinstallConfirmed(array $args, bool $answer): void {
    $installed = [];
    $site = ['path' => 'sites/default', 'configured' => TRUE, 'installed' => TRUE];
    $step = $this->createStep($this->createRunner(TRUE), $site, $installed);
    $step->execute($args + ['name' => 'Test', 'account-pass' => 'secret'], fn (): bool => $answer);
    $this->assertSame([['sql:drop', '--no-interaction']], $this->commands);
    $this->assertCount(1, $installed);
  }

  /**
   * Data provider for testDrReinstallConfirmed().
   */
  public static function providerConfirmedReinstall(): array {
    return [
      'answered yes' => [[], TRUE],
      '--yes option' => [['yes' => TRUE], FALSE],
      '--no-interaction option' => [['no-interaction' => TRUE], FALSE],
    ];
  }

  /**
   * Tests keeping an installed site when the reinstall is declined.
   */
  #[DataProvider('providerDeclinedReinstall')]
  public function testDrReinstallDeclined(array $args, bool $answer): void {
    $installed = [];
    $site = ['path' => 'sites/default', 'configured' => TRUE, 'installed' => TRUE];
    $step = $this->createStep($this->createRunner(TRUE), $site, $installed);
    try {
      $step->execute($args + ['name' => 'Test', 'account-pass' => 'secret'], fn (): bool => $answer);
      $this->fail('The installation must be cancelled.');
    }
    catch (AcmsCliException $e) {
      $this->assertStringContainsString('existing site was kept', $e->getMessage());
    }
    $this->assertSame([], $this->commands);
    $this->assertSame([], $installed);
  }

  /**
   * Data provider for testDrReinstallDeclined().
   */
  public static function providerDeclinedReinstall(): array {
    return [
      'answered no' => [[], FALSE],
      '--no option' => [['no' => TRUE], TRUE],
    ];
  }

}
