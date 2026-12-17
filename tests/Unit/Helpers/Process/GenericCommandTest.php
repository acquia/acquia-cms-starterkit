<?php

namespace AcquiaCMS\Cli\Tests\Unit\Helpers\Process;

use AcquiaCMS\Cli\Helpers\Process\Commands\Generic;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

class GenericCommandTest extends TestCase {
  /**
   * A process manager object.
   *
   * @var \AcquiaCMS\Cli\Helpers\Process\Commands\Generic
   */
  protected $genericCommand;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    $this->genericCommand = new Generic(getcwd(), new NullOutput(), new ArrayInput([]));
  }

  /**
   * Test exception for generic command.
   */
  public function testExceptionCommand(): void {
    $this->expectExceptionMessage("Command can not be empty. Provide command name. Ex: drush, php etc.");
    $this->genericCommand->prepare()->run();
  }

  public function testExecuteCommand() :void {
    $this->genericCommand->setCommand('echo');
    $status = $this->genericCommand->prepare([""])->run();
    $this->assertEquals(0, $status);
  }

  public function testExecuteCommandQuietly() :void {
    $this->genericCommand->setCommand('echo');
    $output = $this->genericCommand->prepare(["Command Runs"])->runQuietly();
    $this->assertEquals("Command Runs" . PHP_EOL, $output);
  }

  /**
   * Execute the php having environment variables.
   *
   * @param array $actual
   *   An actual array of command to execute.
   * @param string $expected
   *   An expected string output command.
   *
   * @dataProvider dataProviderWithEnvVariable
   */
  #[DataProvider('dataProviderWithEnvVariable')]
  public function testExecuteCommandWithEnvironmentVariables(array $actual, string $expected): void {
    $this->genericCommand->setCommand('php');
    $output = $this->genericCommand->prepare([
      '-r',
      'echo "' . $actual[0] . '";',
    ])->runQuietly($actual[1]);
    $this->assertEquals($expected, $output);
  }

  /**
   * An array of some commands to execute.
   */
  public static function dataProviderWithEnvVariable(): array {
    return [
      [
        [
          'The Project: " . getenv("PROJECT") . " is awesome.',
          [
            'PROJECT' => 'acquia/acquia-cms-starterkit',
          ],
        ],
        'The Project: acquia/acquia-cms-starterkit is awesome.',
      ],
      [
        [
          'Site Studio credentials are: " . getenv("API_KEY") . ":" . getenv("API_SECRET") . ".',
          [
            'API_KEY' => 'internal-294849',
            'API_SECRET' => 'xiUkj94&uDvfGeRT',
          ],
        ],
        'Site Studio credentials are: internal-294849:xiUkj94&uDvfGeRT.',
      ],
    ];
  }

}
