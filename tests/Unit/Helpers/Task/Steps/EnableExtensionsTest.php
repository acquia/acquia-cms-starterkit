<?php

namespace AcquiaCMS\Cli\Tests\Unit\Helpers\Task\Steps;

use AcquiaCMS\Cli\Helpers\Process\Commands\Drush;
use AcquiaCMS\Cli\Helpers\Task\Steps\EnableModules;
use AcquiaCMS\Cli\Helpers\Task\Steps\EnableThemes;
use AcquiaCMS\Cli\Helpers\Task\Steps\ToggleModules;
use PHPUnit\Framework\TestCase;

class EnableExtensionsTest extends TestCase {

  /**
   * Tests extension arguments for both console implementations.
   */
  public function testExtensionCommands(): void {
    foreach ([FALSE, TRUE] as $is_dr) {
      $commands = [];
      $runner = $this->createMock(Drush::class);
      $runner->method('isDr')->willReturn($is_dr);
      $runner->method('isModuleEnabled')->with('node')->willReturn(FALSE);
      $runner->expects($this->exactly(4))->method('prepare')->willReturnCallback(static function (array $command) use (&$commands, $runner): Drush {
        $commands[] = $command;
        return $runner;
      });
      $runner->method('run')->willReturn(0);

      (new EnableModules($runner))->execute(['modules' => []]);
      (new EnableModules($runner))->execute(['modules' => ['media', 'key']]);
      (new EnableThemes($runner))->execute(['themes' => ['admin' => 'claro', 'default' => 'olivero']]);

      $this->assertSame(
        $is_dr ? ['ex:install', '--yes', 'media,key'] : ['en', '--yes', 'media', 'key'],
        $commands[0],
      );
      $this->assertSame(
        $is_dr ? ['ex:install', '--yes', 'claro,olivero'] : ['theme:enable', '--yes', 'claro', 'olivero'],
        $commands[1],
      );
      $this->assertSame(['config:set', 'system.theme', 'admin', '--yes', 'claro'], $commands[2]);
      $this->assertSame(['config:set', 'system.theme', 'default', '--yes', 'olivero'], $commands[3]);
    }
  }

  /**
   * Tests that a kit without Acquia CMS Common does not call its command.
   */
  public function testToggleSkippedWithoutAcquiaCmsCommon(): void {
    $runner = $this->createMock(Drush::class);
    $runner->expects($this->once())->method('isModuleEnabled')->with('acquia_cms_common')->willReturn(FALSE);
    $runner->expects($this->never())->method('prepare');
    $this->assertSame(0, (new ToggleModules($runner))->execute());
  }

}
