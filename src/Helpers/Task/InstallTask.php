<?php

namespace AcquiaCMS\Cli\Helpers\Task;

use AcquiaCMS\Cli\Cli;
use AcquiaCMS\Cli\Helpers\Parsers\JsonParser;
use AcquiaCMS\Cli\Helpers\Process\Commands\Drush;
use AcquiaCMS\Cli\Helpers\Task\Steps\ApplyRecipes;
use AcquiaCMS\Cli\Helpers\Task\Steps\EnableModules;
use AcquiaCMS\Cli\Helpers\Task\Steps\EnableThemes;
use AcquiaCMS\Cli\Helpers\Task\Steps\InitNextjsApp;
use AcquiaCMS\Cli\Helpers\Task\Steps\SiteInstall;
use AcquiaCMS\Cli\Helpers\Task\Steps\ToggleModules;
use AcquiaCMS\Cli\Helpers\Traits\StatusMessageTrait;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Executes the task needed to run site:install command.
 */
class InstallTask {

  use StatusMessageTrait;

  /**
   * Holds the Acquia CMS cli object.
   *
   * @var \AcquiaCMS\Cli\Cli
   */
  protected $acquiaCmsCli;

  /**
   * Holds an array of defined starter kits.
   *
   * @var mixed
   */
  protected $starterKits;

  /**
   * Holds the Validate Drupal step object.
   *
   * @var \AcquiaCMS\Cli\Helpers\Task\Steps\ValidateDrupal
   */
  protected $validateDrupal;

  /**
   * Holds the validate Drupal step object.
   *
   * @var \AcquiaCMS\Cli\Helpers\Task\Steps\DownloadDrupal
   */
  protected $downloadDrupal;

  /**
   * Holds the Drupal site install step object.
   *
   * @var \AcquiaCMS\Cli\Helpers\Task\Steps\SiteInstall
   */
  protected $siteInstall;

  /**
   * Holds the enable drupal modules step object.
   *
   * @var \AcquiaCMS\Cli\Helpers\Task\Steps\EnableModules
   */
  protected $enableModules;

  /**
   * Holds the enable drupal modules step object.
   *
   * @var \AcquiaCMS\Cli\Helpers\Task\Steps\EnableThemes
   */
  protected $enableThemes;

  /**
   * Holds the symfony console command object.
   *
   * @var \Symfony\Component\Console\Command\Command
   */
  protected $command;

  /**
   * Holds the symfony console input object.
   *
   * @var \Symfony\Component\Console\Input\InputInterface
   */
  protected $input;

  /**
   * Holds the symfony console output object.
   *
   * @var \Symfony\Component\Console\Output\OutputInterface
   */
  protected $output;

  /**
   * Holds the download modules & themes step object.
   *
   * @var \AcquiaCMS\Cli\Helpers\Task\Steps\DownloadModules
   */
  protected $downloadModules;

  /**
   * The toggle modules step object.
   *
   * @var \AcquiaCMS\Cli\Helpers\Task\Steps\ToggleModules
   */
  protected $toggleModules;

  /**
   * The site studio package import step object.
   *
   * @var \AcquiaCMS\Cli\Helpers\Task\Steps\InitNextjsApp
   */
  protected $initNextjsApp;

  /**
   * User selected bundle.
   *
   * @var string
   */
  protected $bundle;

  /**
   * The site uri.
   *
   * @var string
   */
  protected $siteUri;

  /**
   * An absolute directory path to project.
   *
   * @var string
   */
  protected $projectDirectory;

  /**
   * An absolute root directory path of the project.
   *
   * @var string
   */
  protected $rootDirectory;

  /**
   * Holds build information.
   *
   * @var mixed
   */
  protected $buildInformation;

  /**
   * A drush command object.
   *
   * @var \AcquiaCMS\Cli\Helpers\Process\Commands\Drush
   */
  protected $drushCommand;

  /**
   * The recipe application step.
   */
  protected ApplyRecipes $applyRecipes;

  /**
   * Constructs an object.
   *
   * @param string $project_dir
   *   Returns an absolute path to project.
   * @param string $root_dir
   *   Returns an absolute root path to project.
   * @param \AcquiaCMS\Cli\Cli $cli
   *   An Acquia CMS cli class object.
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   A Symfony container class object.
   */
  public function __construct(
    string $project_dir,
    string $root_dir,
    Cli $cli,
    ContainerInterface $container,
  ) {
    $this->projectDirectory = $project_dir;
    $this->rootDirectory = $root_dir;
    $this->acquiaCmsCli = $cli;
    $this->starterKits = $this->acquiaCmsCli->getStarterKits();
    $this->drushCommand = $container->get(Drush::class);
    $this->applyRecipes = $container->get(ApplyRecipes::class);
    $this->enableModules = $container->get(EnableModules::class);
    $this->enableThemes = $container->get(EnableThemes::class);
    $this->siteInstall = $container->get(SiteInstall::class);
    $this->toggleModules = $container->get(ToggleModules::class);
    $this->initNextjsApp = $container->get(InitNextjsApp::class);
  }

  /**
   * Configures the InstallTask class object.
   *
   * @param \Symfony\Component\Console\Input\InputInterface $input
   *   A Symfony input interface object.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   A Symfony output interface object.
   * @param string $bundle
   *   The starter kit machine name.
   * @param string $site_uri
   *   The site uri.
   */
  public function configure(
    InputInterface $input,
    OutputInterface $output,
    string $bundle,
    string $site_uri,
  ): void {
    $this->bundle = $bundle;
    $this->input = $input;
    $this->output = $output;
    $this->siteUri = $site_uri;
  }

  /**
   * Executes all the steps needed for install task.
   *
   * @param array $args
   *   An array of params argument to pass.
   */
  public function run(array $args): void {
    $this->print("Installing Site:", 'headline');
    $starterkitName = 'Existing Site';
    if (isset($this->starterKits[$this->bundle])) {
      $starterkitName = $this->starterKits[$this->bundle]['name'];
    }
    $siteInstallArgs = array_filter($this->input->getOptions()) + [
      'name' => $starterkitName,
    ];
    $interactiveRecipes = $this->input->isInteractive() && empty($siteInstallArgs['yes']);
    $recipeCommands = $this->applyRecipes->prepare(
      $this->buildInformation['recipes'] ?? [],
      $this->siteUri,
      $interactiveRecipes,
      $siteInstallArgs['sites-subdir'] ?? '',
    );

    $this->siteInstall->execute(
      $siteInstallArgs,
      fn (string $question): bool => (bool) (new QuestionHelper())->ask(
        $this->input,
        $this->output,
        new ConfirmationQuestion($question, FALSE),
      ),
    );

    $bundleModules = $this->buildInformation['modules'] ?? [];
    // Get User password from shared factory or from option argument.
    $password = $siteInstallArgs['account-pass'] ?? SharedFactory::getData('password');
    $this->print("User name: admin, User password: $password", 'info');

    $this->print("Enabling modules for the starter-kit:", 'headline');
    $isDemoContent = FALSE;
    $modulesList = JsonParser::installPackages($bundleModules);
    // List of modules to be installed separately.
    $isolateInstallModules = [
      'sitestudio_gin',
      'sitestudio_claro',
      'gin_toolbar',
      'acquia_cms_starter',
    ];
    $dependencyModules = [];
    foreach ($isolateInstallModules as $mkey => $module) {
      if ($key = array_search($module, $modulesList)) {
        if ($module === 'acquia_cms_starter') {
          // Remove acquia_cms_starter module in the list of modules to install.
          // Because we install this module separately in the last.
          $isDemoContent = TRUE;
          unset($modulesList[$key]);
          unset($isolateInstallModules[$mkey]);
        }
        if (!empty($isolateInstallModules[$mkey]) && $isolateInstallModules[$mkey] === $module) {
          $dependencyModules[] = $isolateInstallModules[$mkey];
          unset($modulesList[$key]);
        }

      }
    }
    // Enable modules.
    $this->enableModules->execute([
      'modules' => $modulesList,
      'keys' => $args['keys'],
    ]);

    // Enable themes.
    $this->print("Enabling themes for the starter-kit:", 'headline');
    $this->enableThemes->execute([
      'themes' => $this->buildInformation['themes'],
      'starter_kit' => $this->bundle,
    ]);

    // Enable modules required by theme as sitestudio_claro, sitestudio_gin
    // and gin_toolbar having system requirements to install theme first.
    if (!empty($dependencyModules)) {
      $this->print("Enabling modules required for theme:", 'headline');
      $this->enableModules->execute([
        'modules' => $dependencyModules,
        'keys' => $args['keys'],
      ]);
    }

    // Toggle modules based on environments.
    if (!$this->drushCommand->isDr() && $this->drushCommand->isModuleEnabled('acquia_cms_common')) {
      $this->print("Toggle modules for the starter-kit:", 'headline');
      $this->toggleModules->execute([
        'no-interaction' => $this->input->getOption('no-interaction'),
      ]);
    }

    $siteStudioApiKey = $args['keys']['SITESTUDIO_API_KEY'] ?? '';
    $siteStudioOrgKey = $args['keys']['SITESTUDIO_ORG_KEY'] ?? '';
    // Trigger Site Studio Package import, if acquia_cms_site_studio module
    // is there in active bundle.
    if (in_array('acquia_cms_site_studio', $modulesList)) {
      if (!(($siteStudioApiKey && $siteStudioOrgKey) || (getenv('SITESTUDIO_API_KEY') && getenv('SITESTUDIO_ORG_KEY')))) {
        $this->print("Skipped importing Site Studio Packages." .
          PHP_EOL .
          "You can set the key later from: /admin/cohesion/configuration/account-settings & import Site Studio packages.",
          "warning",
              );
      }
    }

    // Enable: acquia_cms_site_studio_content (instead acquia_cms_starter), if
    // acquia_cms_starter module is in the list of module installation and any
    // content model module is not available in the list of module installation
    // like acquia_cms_article, acquia_cms_page etc.
    if ($isDemoContent) {
      $this->print("Enabling Starter module for the starter-kit:", 'headline');
      $this->enableModules->execute([
        'modules' => ['acquia_cms_starter'],
        'keys' => $args['keys'],
      ]);
    }

    $isNextjsApp = $args['keys']['nextjs_app'] ?? '';
    // Initialize: NextJs application, create consumer, create nextjs site,
    // write/display nextjs site environment variables.
    if ($isNextjsApp == "yes") {
      $this->print("Initiating NextJs App for the starter-kit:", 'headline');
      $isNextjsAppSiteUrl = $args['keys']['nextjs_app_site_url'] ?? '';
      $isNextjsAppSiteName = $args['keys']['nextjs_app_site_name'] ?? '';
      $isNextjsAppEnvFile = $args['keys']['nextjs_app_env_file'] ?? '';
      $this->initNextjsApp->execute([
        '--site-url' => $isNextjsAppSiteUrl,
        '--site-name' => $isNextjsAppSiteName,
        '--env-file' => $isNextjsAppEnvFile,
      ]);
    }

    // Add user selected starter-kit to config if acquia_cms_common installed.
    if ($this->drushCommand->isModuleEnabled('acquia_cms_common')) {
      $command = array_merge([
        "config:set",
        "acquia_cms_common.settings",
        "starter_kit_name",
        "--yes",
      ], [$this->bundle]);
      $this->drushCommand->prepare($command)->run();
    }
    if ($recipeCommands !== []) {
      $this->print("Applying recipes for the starter-kit:", 'headline');
      $this->applyRecipes->execute($recipeCommands, $this->output, $interactiveRecipes);
    }
  }

  /**
   * Function to print message on terminal.
   *
   * @param string $message
   *   Message to style.
   * @param string $type
   *   Type of styling the message.
   */
  protected function print(string $message, string $type): void {
    $this->output->writeln($this->style($message, $type));
  }

  /**
   * Function to return starterkit name from build file.
   *
   * @param string $site_uri
   *   The site URI.
   *
   * @return array
   *   Returns the starterkit name, machine name.
   */
  public function getStarterKitName(string $site_uri): array {
    $starter_kit_name = 'Existing Site';
    $this->buildInformation = $this->acquiaCmsCli->getBuildInformtaion($site_uri);
    if ($this->buildInformation['starter_kit'] != 'acquia_cms_existing_site') {
      $starter_kit_name = $this->starterKits[$this->buildInformation['starter_kit']]['name'];
    }
    return [
      $this->buildInformation['starter_kit'],
      $starter_kit_name,
    ];
  }

}
