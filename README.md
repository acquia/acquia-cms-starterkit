# Acquia Drupal Starter toolkit
[![Build Status](https://github.com/acquia/acquia-cms-starterkit/actions/workflows/acms.yml/badge.svg)](https://github.com/acquia/acquia-cms-starterkit)

The official command-line tool for downloading and building drupal site with Acquia Drupal Starter Kit modules for different use cases.
Acquia Drupal Starter Kit cli tool helps you to quickly setup the Drupal sites based on your needs. Currently, the cli tool
will present you the following use cases:

| Name  | Description |
| ------------- | ------------- |
| Acquia Drupal Enterprise Low-code Starter kit | The low-code starter kit will install starter kit with Site Studio and a UIkit. It provides drag and drop content authoring and low-code site building. An optional content model can be added in the installation process.  |
| Acquia Drupal Community Starter kit | The community starter kit will get installed. An optional content model can be added in the installation process.  |
| Acquia Drupal Headless Starter kit | The headless starter kit preconfigures Drupal for serving structured, RESTful content to 3rd party content displays such as mobile apps, smart displays and frontend driven websites (e.g. React or Next.js).  |
- You can add your own cases and define the modules/themes that needs to be installed & enabled.
- You can edit/remove the default use cases provided by this cli tool.

# Installation
Composer is the recommended way to download this tool. In order to download this tool, run the below composer command:
```
composer require acquia/acquia-cms-starterkit
```

# Usage

Run the following command to to set up site:
```
./vendor/bin/acms acms:install
```

When Drush 15+ is installed, Drupal's `dr` CLI is used instead of `drush`.
If the site is already installed, you are asked whether to drop the existing
site and start fresh; answering no (or passing `--no`) exits and keeps it.
`--yes` or `--no-interaction` drops the site's database tables without asking,
so use them only on a disposable site or after backing up its database.

### Project templates

Set `project_template` on a starter kit in `acms/acms.yml` to import a
trusted public GitHub project's Composer dependencies, repositories, plugin
permissions, and `extra` settings. For example, use
`drupal/recommended-project` or `acquia/drupal-cms-project`. The CLI uses the
latest GitHub release, else the newest stable tag, else the default branch.
Pin a tag, branch, or commit with `owner/repository@ref` for a specific version.
If omitted, the template is `acquia/drupal-recommended-project`.

The template is used only when Drupal has not been downloaded yet. Templates
must use a Drupal scaffold root of `web/` or `docroot/`; fresh builds map
`web/` to `docroot/`. This imports Composer configuration, not the template's
files or `create-project` scripts, so scaffold file mappings sourced from the
template's own files are skipped. The `symfony/runtime` plugin (required by
Drupal 11.5+) is allowed unless the template disallows it.

Add the optional key under your starter kit (alongside `modules` and `themes`):

```yaml
project_template: drupal/cms
```

### Recipes

Add the optional `recipes` key under your starter kit (alongside `modules` and
`themes`):

```yaml
recipes:
  require:
    - 'drupal/drupal_cms_seo_tools:^2'
  install:
    - recipes/drupal_cms_seo_tools
    - recipes/custom/site_configuration
```

`recipes.require` installs Composer packages during `acms:build`.
`recipes.install` lists project-relative directories containing `recipe.yml`,
in the order they should be applied after normal site setup. Use the actual
installer path from the template (for example `recipes/` for
`acquia/drupal-cms-project` and `drupal/cms`) and list local recipes without
adding a package. Recipes require Drupal 10.3 or later; applying them to a
multisite requires the Drupal core `dr` CLI and `--uri`.

###### Note: Starter kit enable modules in bulk during installation which required minimum PHP memory limit to be 256M.

Check memory_limit using command `php -i | grep "memory_limit"`,If php memory limit is less than 256 then locate php.ini file and update memory_limit to 256
