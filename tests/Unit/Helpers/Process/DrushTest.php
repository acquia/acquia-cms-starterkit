<?php

namespace AcquiaCMS\Cli\Tests\Unit\Helpers\Process;

use AcquiaCMS\Cli\Helpers\Process\Commands\Drush;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Filesystem\Filesystem;

class DrushTest extends TestCase {

  /**
   * Tests command selection, routing flags, and stale Composer proxies.
   */
  public function testSelectsWorkingCli(): void {
    $filesystem = new Filesystem();
    $root = $filesystem->tempnam(sys_get_temp_dir(), 'acms-dr-');
    $filesystem->remove($root);
    $dr = $root . '/vendor/bin/dr';
    $drush = $root . '/vendor/bin/drush';
    $cwd = getcwd();
    try {
      $filesystem->dumpFile($dr, "<?php\nreturn include __DIR__ . '/../../docroot/core/scripts/dr';");
      $filesystem->dumpFile($drush, "#!/bin/sh\nexit 0\n");
      $filesystem->chmod([$dr, $drush], 0755);
      // Resolve the relative ./vendor/bin paths against the fixture root.
      chdir($root);
      $adapter = new class($root, new NullOutput(), new ArgvInput(['acms', '--uri=https://example.test'])) extends Drush {

        /**
         * Exposes the command line for testing without running it.
         */
        public function arguments(array $command): array {
          return $this->getCommand($command);
        }

      };
      $filesystem->dumpFile($root . '/web/core/scripts/dr', '<?php');
      $this->assertNull($adapter->getDrRoot());
      $this->assertFalse($adapter->isDr());
      $filesystem->dumpFile($root . '/docroot/core/scripts/dr', '<?php');
      $this->assertFalse($adapter->isDr());
      $this->assertSame(
        ['./vendor/bin/drush', 'config:set', '--yes', '--uri=https://example.test'],
        $adapter->arguments(['config:set', '--yes']),
      );

      $filesystem->dumpFile($root . '/vendor/drush/drush/drush', 'Instead of calling drush, call dr. See https://weitzman.github.io/blog/drush-15');
      $this->assertTrue($adapter->isDr());
      $this->assertSame(
        ['./vendor/bin/dr', 'config:set', '--no-interaction', '--url=https://example.test'],
        $adapter->arguments(['config:set', '--yes', '-y']),
      );
      $adapter->setInput(new ArgvInput(['acms', '--uri=default']));
      $this->assertSame(
        ['./vendor/bin/dr', 'ex:install', '--yes', 'node,user'],
        $adapter->arguments(['ex:install', '--yes', 'node,user']),
      );
    }
    finally {
      if ($cwd !== FALSE) {
        chdir($cwd);
      }
      $filesystem->remove($root);
    }
  }

}
