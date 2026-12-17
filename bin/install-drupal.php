<?php

/**
 * @file
 * Runs Drupal's installer with an existing site's settings.
 */

use Drupal\Core\Database\Database;
use Drupal\Core\DrupalKernel;
use Drupal\Core\Site\Settings;
use Symfony\Component\HttpFoundation\Request;

$root = getcwd();
[, $uri, $name, $langcode, $existing_config, $operation] = $argv;
$class_loader = require $root . '/autoload.php';
$url = $uri === 'default' ? 'http://localhost' : $uri;
if (!str_contains($url, '://')) {
  $url = 'http://' . $url;
}
$site_path = getenv('DRUPAL_DEV_SITE_PATH') ?: DrupalKernel::findSitePath(Request::create($url), TRUE, $root);
// Initialize settings through the kernel so database driver namespaces load.
$kernel = new DrupalKernel('prod', $class_loader, FALSE, $root);
$kernel->setSitePath($site_path);
Settings::initialize($root, $site_path, $class_loader);
$configured = !empty(Database::getConnectionInfo());
$existing_config = $existing_config === '1';

if ($existing_config) {
  $sync = Settings::get('config_sync_directory');
  if (!$configured || !$sync || !is_readable($sync . '/system.site.yml') || !is_readable($sync . '/core.extension.yml')) {
    throw new \RuntimeException('Installing existing configuration requires database settings and a configuration sync directory.');
  }
}

$installed = $configured && Database::getConnection()->schema()->tableExists('key_value');
if ($operation === 'probe') {
  echo json_encode(['path' => $site_path, 'configured' => $configured, 'installed' => $installed], JSON_THROW_ON_ERROR);
  exit(0);
}
if ($operation !== 'install' || !$configured || $installed) {
  throw new \RuntimeException('The configured Drupal database is not ready for installation.');
}

$password = getenv('ACMS_INSTALL_PASSWORD');
if ($password === FALSE) {
  throw new \RuntimeException('The installer password was not provided.');
}

require_once $root . '/core/includes/install.core.inc';
install_drupal($class_loader, [
  'interactive' => FALSE,
  'site_path' => $site_path,
  'parameters' => [
    'profile' => 'minimal',
    'langcode' => $langcode,
    'existing_config' => $existing_config,
  ],
  'forms' => [
    'install_configure_form' => [
      'site_name' => $name,
      'site_mail' => 'drupal@example.com',
      'account' => [
        'name' => 'admin',
        'mail' => 'admin@example.com',
        'pass' => ['pass1' => $password, 'pass2' => $password],
      ],
      'enable_update_status_module' => TRUE,
      'enable_update_status_emails' => NULL,
    ],
  ],
]);
