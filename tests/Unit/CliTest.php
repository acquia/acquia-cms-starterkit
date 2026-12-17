<?php

namespace AcquiaCMS\Cli\Tests\Unit;

use AcquiaCMS\Cli\Cli;
use AcquiaCMS\Cli\Helpers\Packages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

class CliTest extends TestCase {
  use ProphecyTrait;

  /**
   * Holds the symfony console output object.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy<\Symfony\Component\Console\Output\OutputInterface>
   */
  protected $output;

  /**
   * An absolute directory to project.
   *
   * @var string
   */
  protected $projectDirectory;


  /**
   * An absolute directory to project.
   *
   * @var string
   */
  protected $rootDirectory;

  /**
   * An acquia minimal client object.
   *
   * @var \AcquiaCMS\Cli\Cli
   */
  protected $acquiaCli;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    $this->output = $this->prophesize(OutputInterface::class);
    $output = $this->output->reveal();
    $this->projectDirectory = getcwd();
    $this->rootDirectory = $this->projectDirectory;
    $container = $this->createStub(ContainerInterface::class);
    $package = $this->createStub(Packages::class);
    $this->acquiaCli = new Cli($this->projectDirectory, $this->rootDirectory, $output, $container, $package);
  }

  /**
   * Test the welcome message that display when running command acms:install.
   */
  public function testExecute(): void {
    $this->assertEquals("Welcome to Acquia CMS Starter Kit installer", $this->acquiaCli->headline);
    $this->assertEquals($this->projectDirectory . "/assets/acquia_cms.icon.ascii", $this->acquiaCli->getLogo());
    $actual = $this->acquiaCli->getAcquiaCmsFile($this->projectDirectory . '/acms/acms.yml');
    // The local Drupal 12 compatibility kit is not part of the default kits.
    unset($actual['starter_kits']['drupal_12_site']);
    $this->assertEquals(self::getAcmsFileContents(), $actual);
  }

  /**
   * Test the alteration of modules and theme.
   *
   * @dataProvider alterModuleThemesDataProvider
   */
  #[DataProvider('alterModuleThemesDataProvider')]
  public function testAlterModuleThemes(string $bundle, array $userValues, array $expected, string $message = ''): void {
    $starter_kit = self::getAcmsFileContents()['starter_kits'][$bundle];

    $expected = array_replace_recursive($starter_kit, ...$expected);
    $this->acquiaCli->alterModulesAndThemes($starter_kit, $userValues);
    $this->assertEquals($starter_kit, $expected, $message);
  }

  /**
   * Test the low code package.
   */
  public function testAlterPackagesForLowCode(): void {
    $container = $this->createStub(ContainerInterface::class);
    $package = $this->createStub(Packages::class);
    $starter_kit = [
      "name" => "Acquia CMS Enterprise Low-code",
      "description" => "The low-code starter kit will install Acquia CMS with Site Studio and a UIkit",
      "modules" => [
        "require" => [
          "acquia_cms_site_studio",
          "acquia_cms_page",
          "acquia_cms_search",
          "acquia_cms_tour",
          "acquia_cms_toolbar",
          "google_tag",
          "honeypot",
          "mnsami/composer-custom-directory-installer",
          "recaptcha",
          "reroute_email",
          "shield",
          "sitestudio_gin",
        ],
        "install" => [
          "acquia_cms_site_studio",
          "acquia_cms_page",
          "acquia_cms_search",
          "acquia_cms_tour",
          "acquia_cms_toolbar",
          "sitestudio_gin",
          "gin_toolbar",
        ],
      ],
      "themes" => [
        "require" => ["gin"],
        "install" => ["gin"],
        "admin" => "gin",
        "default" => "cohesion_theme",
      ],
    ];
    $package->method('getInstalledPackages')->willReturnCallback(function ($reset) {
      return [
        "acquia/cohesion" => $this->createPackage([
          "name" => "acquia/cohesion",
          "version" => "7.4.3",
        ]),
        "drupal/core" => $this->createPackage([
          "name" => "drupal/core",
          "version" => "10.1.2",
        ]),
      ];
    });
    $cli = new Cli($this->projectDirectory, $this->rootDirectory, $this->output->reveal(), $container, $package);
    $expected = unserialize(serialize($starter_kit), ['allowed_classes' => FALSE]);
    $expected['themes']['require'] = ["acquia_claro"];
    $expected['themes']['install'] = ["acquia_claro"];
    $expected['themes']['admin'] = "acquia_claro";
    unset($expected['modules']['require'][11]);
    unset($expected['modules']['install'][6]);
    $expected['modules']['install'][5] = "sitestudio_claro";
    $this->assertEquals($expected, $cli->alterModulesAndThemes($starter_kit, []));

    $package->method('getInstalledPackages')->willReturnCallback(function ($reset) {
      return [
        "acquia/cohesion" => $this->createPackage([
          "name" => "acquia/cohesion",
          "version" => "7.5.0",
        ]),
        "drupal/core" => $this->createPackage([
          "name" => "drupal/core",
          "version" => "10.1.2",
        ]),
      ];
    });
    $cli = new Cli($this->projectDirectory, $this->rootDirectory, $this->output->reveal(), $container, $package);
    $expected = unserialize(serialize($starter_kit), ['allowed_classes' => FALSE]);
    $this->assertEquals($expected, $cli->alterModulesAndThemes($starter_kit, []));
  }

  /**
   * Returns a package object.
   *
   * @param array $data
   *   An array of data for package.
   */
  private function createPackage(array $data): object {
    $obj = new \stdClass();
    foreach ($data as $key => $value) {
      $obj->$key = $value;
    }
    return $obj;
  }

  /**
   * An array of default contents for acms/acms.yml file.
   */
  public static function getAcmsFileContents(): array {
    return [
      "starter_kits" => [
        "acquia_cms_enterprise_low_code" => [
          "name" => "Acquia CMS Enterprise Low-code",
          "description" => "The low-code starter kit will install Acquia CMS with Site Studio and a UIkit. It provides drag and drop content authoring and low-code site building. An optional content model can be added in the installation process.",
          "modules" => [
            "require" => [
              "acquia_cms_site_studio",
              "acquia_cms_page",
              "acquia_cms_search",
              "acquia_cms_tour",
              "acquia_cms_toolbar",
              "google_tag",
              "honeypot",
              "mnsami/composer-custom-directory-installer",
              "recaptcha",
              "reroute_email",
              "shield",
              "sitestudio_gin",
            ],
            "install" => [
              "acquia_cms_site_studio",
              "acquia_cms_page",
              "acquia_cms_search",
              "acquia_cms_tour",
              "acquia_cms_toolbar",
              "sitestudio_gin",
              "gin_toolbar",
            ],
          ],
          "themes" => [
            "require" => ["gin"],
            "install" => ["gin"],
            "admin" => "gin",
            "default" => "cohesion_theme",
          ],
        ],
        "acquia_cms_community" => [
          "name" => "Acquia CMS Community",
          "description" => "The community starter kit will install Acquia CMS. An optional content model can be added in the installation process.",
          "modules" => [
            "require" => [
              "acquia_cms_search",
              "acquia_cms_tour",
              "acquia_cms_toolbar",
              "google_tag",
              "honeypot",
              "mnsami/composer-custom-directory-installer",
              "recaptcha",
              "reroute_email",
              "shield",
            ],
            "install" => [
              "acquia_cms_search",
              "acquia_cms_tour",
              "acquia_cms_toolbar",
              "gin_toolbar",
            ],
          ],
          "themes" => [
            "require" => ["gin"],
            "install" => ["gin"],
            "admin" => "gin",
            "default" => "olivero",
          ],
        ],
        "acquia_cms_headless" => [
          "name" => "Acquia CMS Headless",
          "description" => "The headless starter kit preconfigures Drupal for serving structured, RESTful \ncontent to 3rd party content displays such as mobile apps, smart displays and \nfrontend driven websites (e.g. React or Next.js).",
          "modules" => [
            "require" => [
              "acquia_cms_headless",
              "acquia_cms_search",
              "acquia_cms_tour",
              "acquia_cms_toolbar",
              "consumer_image_styles",
              "mnsami/composer-custom-directory-installer",
              "reroute_email",
              "shield",
            ],
            "install" => [
              "acquia_cms_headless_ui",
              "acquia_cms_search",
              "acquia_cms_tour",
              "acquia_cms_toolbar",
              "consumer_image_styles",
              "gin_toolbar",
            ],
          ],
          "themes" => [
            "require" => ["gin"],
            "install" => ["gin"],
            "admin" => "gin",
            "default" => "olivero",
          ],
        ],
      ],
      "questions" => [
        "build" => array_merge(
          self::getContentModel(),
          self::getDemoContent(),
          self::getDamIntegration(),
          self::getGdprIntegration()
        ),
        "install" => array_merge(
          self::getNextjsApp(),
          self::getNextjsAppSiteUrl(),
          self::getNextjsAppSiteName(),
          self::getNextjsAppEvnFile(),
          self::getGmapsKey(),
          self::getSiteStudioApiKey(),
          self::getSiteStudioOrgKey(),
        ),
      ],
    ];
  }

  /**
   * Returns the test data for content_model Question.
   *
   * @return array[]
   *   Returns an array of question.
   */
  public static function getContentModel(): array {
    return [
      'content_model' => [
        'dependencies' => [
          'starter_kits' => 'acquia_cms_enterprise_low_code || acquia_cms_headless || acquia_cms_community',
          'questions' => ['${demo_content} == "no"'],
        ],
        'question' => "Do you want to enable the content model (yes/no) ?",
        'allowed_values' => [
          'options' => ['yes', 'no'],
        ],
        'default_value' => 'no',
        'skip_on_value' => FALSE,
      ],
    ];
  }

  /**
   * Returns the test data for demo_content Question.
   *
   * @return array[]
   *   Returns an array of question.
   */
  public static function getDemoContent(): array {
    return [
      'demo_content' => [
        'dependencies' => [
          'starter_kits' => 'acquia_cms_enterprise_low_code || acquia_cms_headless || acquia_cms_community',
        ],
        'question' => "Do you want to enable demo content (yes/no) ?",
        'allowed_values' => [
          'options' => ['yes', 'no'],
        ],
        'default_value' => 'no',
        'skip_on_value' => FALSE,
      ],
    ];
  }

  /**
   * Returns the test data for dam_integration Question.
   *
   * @return array[]
   *   Returns an array of question.
   */
  public static function getDamIntegration(): array {
    return [
      'dam_integration' => [
        'dependencies' => [
          'starter_kits' => 'acquia_cms_enterprise_low_code || acquia_cms_headless || acquia_cms_community',
        ],
        'question' => "Would you like to enable the Acquia DAM modules (configuration will need to be done manually later after site installation) ?",
        'allowed_values' => [
          'options' => ['yes', 'no'],
        ],
        'skip_on_value' => FALSE,
        'default_value' => 'no',
      ],
    ];
  }

  /**
   * Returns the test data for dam_integration Question.
   *
   * @return array[]
   *   Returns an array of question.
   */
  public static function getGdprIntegration(): array {
    return [
      'gdpr_integration' => [
        'dependencies' => [
          'starter_kits' => 'acquia_cms_enterprise_low_code || acquia_cms_community',
        ],
        'question' => "Would you like to add GDPR functionality to the site (Yes/No) ?",
        'allowed_values' => [
          'options' => ['yes', 'no'],
        ],
        'skip_on_value' => FALSE,
        'default_value' => 'no',
      ],
    ];
  }

  /**
   * Returns the test data for demo_content Question.
   *
   * @return array[]
   *   Returns an array of question.
   */
  public static function getNextjsApp(): array {
    return [
      'nextjs_app' => [
        'dependencies' => [
          'starter_kits' => 'acquia_cms_headless',
        ],
        'question' => "Would you like to preconfigure a next.js site (yes/no) ?",
        'allowed_values' => [
          'options' => ['yes', 'no'],
        ],
        'skip_on_value' => FALSE,
        'default_value' => 'no',
      ],
    ];
  }

  /**
   * Returns the test data for demo_content Question.
   *
   * @return array[]
   *   Returns an array of question.
   */
  public static function getNextjsAppSiteUrl(): array {
    return [
      'nextjs_app_site_url' => [
        'dependencies' => [
          'starter_kits' => 'acquia_cms_headless',
          'questions' => ['${nextjs_app} == "yes"'],
        ],
        'question' => "Please provide the Next.js site url",
        'default_value' => 'http://localhost:3000',
        'skip_on_value' => FALSE,
        'warning' => "The site url is not set. Using default: 'http://localhost:3000'.\nYou can set the site url later from: /admin/config/services/next.",
      ],
    ];
  }

  /**
   * Returns the test data for demo_content Question.
   *
   * @return array[]
   *   Returns an array of question.
   */
  public static function getNextjsAppSiteName(): array {
    return [
      'nextjs_app_site_name' => [
        'dependencies' => [
          'starter_kits' => 'acquia_cms_headless',
          'questions' => ['${nextjs_app} == "yes"'],
        ],
        'question' => "Please provide the Site Name",
        'default_value' => 'Headless Site',
        'skip_on_value' => FALSE,
        'warning' => "The Site Name is not set. Site Name is set to 'Headless Site'.\nYou can set the site url later from: /admin/config/services/next.",
      ],
    ];
  }

  /**
   * Returns the test data for demo_content Question.
   *
   * @return array[]
   *   Returns an array of question.
   */
  public static function getNextjsAppEvnFile(): array {
    return [
      'nextjs_app_env_file' => [
        'dependencies' => [
          'starter_kits' => 'acquia_cms_headless',
          'questions' => ['${nextjs_app} == "yes"'],
        ],
        'question' => "Please provide the .env.local file path",
      ],
    ];
  }

  /**
   * Returns the test data for SITESTUDIO_API_KEY Question.
   *
   * @return array[]
   *   Returns an array of question.
   */
  public static function getSiteStudioApiKey(): array {
    return [
      'SITESTUDIO_API_KEY' => [
        'dependencies' => [
          'starter_kits' => 'acquia_cms_enterprise_low_code',
        ],
        'question' => "Please provide the Site Studio API Key",
        'warning' => "The Site Studio API key is not set. The Site Studio packages won't get imported.\nYou can set the key later from: /admin/cohesion/configuration/account-settings to import Site Studio packages.",
      ],
    ];
  }

  /**
   * Returns the test data for SITESTUDIO_ORG_KEY Question.
   *
   * @return array[]
   *   Returns an array of question.
   */
  public static function getSiteStudioOrgKey(): array {
    return [
      'SITESTUDIO_ORG_KEY' => [
        'dependencies' => [
          'starter_kits' => 'acquia_cms_enterprise_low_code',
        ],
        'question' => "Please provide the Site Studio Organization Key",
        'warning' => "The Site Studio Organization key is not set. The Site Studio packages won't get imported.\nYou can set the key later from: /admin/cohesion/configuration/account-settings to import Site Studio packages.",
      ],
    ];
  }

  /**
   * Returns the test data for GMAPS_KEY Question.
   *
   * @return array[]
   *   Returns an array of question.
   */
  public static function getGmapsKey(): array {
    return [
      'GMAPS_KEY' => [
        'dependencies' => [
          'starter_kits' => 'acquia_cms_enterprise_low_code || acquia_cms_community || acquia_cms_headless',
        ],
        'question' => "Please provide the Google Maps API Key",
        'warning' => "The Google Maps API key is not set. So, you might see errors, during enable modules step. They are technically harmless, but the maps will not work.\nYou can set the key later from: /admin/tour/dashboard and resave your starter content to generate them.",
      ],
    ];
  }

  /**
   * Function to return data provider for method: alterModulesAndThemes().
   *
   * @return array[]
   *   Returns the list of modules and theme.
   */
  public static function alterModuleThemesDataProvider(): array {
    foreach (['acquia_cms_enterprise_low_code', 'acquia_cms_community', 'acquia_cms_headless'] as $bundle) {
      $returnArray = [
        [
          $bundle,
          [
            'demo_content' => 'yes',
          ],
          [
            [
              "modules" => [
                "require" => array_unique(array_merge(
                  self::getAcmsFileContents()['starter_kits'][$bundle]['modules']['require'],
                  self::getUpdatedModulesThemesArray($bundle, 'demo_content'),
                )),
                "install" => array_unique(array_merge(
                  self::getAcmsFileContents()['starter_kits'][$bundle]['modules']['install'],
                  self::getUpdatedModulesThemesArray($bundle, 'demo_content'),
                )),
              ],
            ],
            [
              'themes' => ['default' => 'olivero'],
            ],
          ],
          "$bundle with Content Model & Demo Content",
        ],
        [
          $bundle,
          [
            'content_model' => 'yes',
            'demo_content' => 'no',
          ],
          [
            [
              "modules" => [
                "require" => array_unique(array_merge(
                  self::getAcmsFileContents()['starter_kits'][$bundle]['modules']['require'],
                  self::getUpdatedModulesThemesArray($bundle, 'content_model'),
                )),
                "install" => array_unique(array_merge(
                  self::getAcmsFileContents()['starter_kits'][$bundle]['modules']['install'],
                  self::getUpdatedModulesThemesArray($bundle, 'content_model'),
                )),
              ],
            ],
            [
              'themes' => ['default' => 'olivero'],
            ],
          ],
          "$bundle with Content Model",
        ],
        [
          $bundle,
          [
            'content_model' => 'no',
            'demo_content' => 'no',
          ],
          [
            [
              "modules" => [
                "require" => self::getAcmsFileContents()['starter_kits'][$bundle]['modules']['require'],
                "install" => self::getAcmsFileContents()['starter_kits'][$bundle]['modules']['install'],
              ],
            ],
            [
              'themes' => ['default' => 'olivero'],
            ],
          ],
          "$bundle with No Content Model & No Demo Content",
        ],
      ];
    }

    return $returnArray;
  }

  /**
   * Function to return modules/themes needed for different starter-kits.
   *
   * @param string $bundle
   *   A starter-kit machine name.
   * @param string $question_type
   *   A question machine_name.
   */
  public static function getUpdatedModulesThemesArray(string $bundle, string $question_type = ''): array {
    switch ($question_type) :
      case 'content_model':
        $packages = [
          "acquia_cms_article",
          "acquia_cms_page",
          "acquia_cms_event",
        ];
        break;

      case 'demo_content':
        $packages = [
          "acquia_cms_article",
          "acquia_cms_page",
          "acquia_cms_event",
          "acquia_cms_starter",
        ];
        break;

      default:
        $packages = [];
        break;
    endswitch;
    return $packages;
  }

}
