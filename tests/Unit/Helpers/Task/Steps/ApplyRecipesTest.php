<?php

namespace AcquiaCMS\Cli\Tests\Unit\Helpers\Task\Steps;

use AcquiaCMS\Cli\Exception\AcmsCliException;
use AcquiaCMS\Cli\Helpers\Task\Steps\ApplyRecipes;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Filesystem\Filesystem;

class ApplyRecipesTest extends TestCase {

  private Filesystem $filesystem;
  private string $root;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    $this->filesystem = new Filesystem();
    $path = $this->filesystem->tempnam(sys_get_temp_dir(), 'acms-recipes-');
    $this->filesystem->remove($path);
    $this->filesystem->mkdir($path);
    $this->root = realpath($path);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $this->filesystem->remove($this->root);
  }

  /**
   * Tests the command order, multisite URI and non-interactive flag.
   */
  public function testAppliesRecipesInOrder(): void {
    $core = "$this->root/docroot/core";
    $script = "$core/scripts/dr";
    $this->filesystem->dumpFile($script, '<?php echo basename(end($argv)) . PHP_EOL;');
    $this->filesystem->dumpFile("$core/lib/Drupal/Core/Recipe/Command/RecipeCommand.php", '');
    $this->filesystem->dumpFile("$this->root/recipes/base/recipe.yml", 'name: Base');
    $this->filesystem->dumpFile("$this->root/recipes/custom/recipe.yml", 'name: Custom');
    $step = new ApplyRecipes($this->root);
    $commands = $step->prepare(['recipes/base', 'recipes/custom'], 'https://example.test', FALSE);
    $base = [PHP_BINARY, $script, 'recipe:apply', '--url=https://example.test', '--no-interaction', '--'];
    self::assertSame([
      [...$base, "$this->root/recipes/base"],
      [...$base, "$this->root/recipes/custom"],
    ], $commands);
    $output = new BufferedOutput();
    $step->execute($commands, $output, FALSE);
    self::assertSame('base' . PHP_EOL . 'custom' . PHP_EOL, $output->fetch());
  }

  /**
   * Tests invoking the older recipe command and rejecting multisite there.
   */
  public function testLegacyRecipeCommandOnlySupportsDefaultSite(): void {
    $core = "$this->root/web/core";
    $this->filesystem->dumpFile("$core/scripts/drupal", '');
    $this->filesystem->dumpFile("$core/lib/Drupal/Core/Recipe/RecipeCommand.php", '');
    $this->filesystem->dumpFile("$this->root/recipes/base/recipe.yml", 'name: Base');
    $step = new ApplyRecipes($this->root);
    self::assertSame([[PHP_BINARY, "$core/scripts/drupal", 'recipe', '--', "$this->root/recipes/base"]], $step->prepare(['recipes/base'], 'default', TRUE));
    $this->expectException(AcmsCliException::class);
    $this->expectExceptionMessage('Multisite recipe installation requires');
    $step->prepare(['recipes/base'], 'https://example.test', TRUE);
  }

  /**
   * Tests detecting incomplete recipes before running the installer.
   */
  public function testRejectsMissingRecipe(): void {
    $core = "$this->root/docroot/core";
    $this->filesystem->dumpFile("$core/scripts/dr", '');
    $this->filesystem->dumpFile("$core/lib/Drupal/Core/Recipe/Command/RecipeCommand.php", '');
    $this->expectException(AcmsCliException::class);
    $this->expectExceptionMessage('must contain recipe.yml');
    (new ApplyRecipes($this->root))->prepare(['recipes/missing'], 'default', FALSE);
  }

}
