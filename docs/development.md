# MailDirector development

## Structure and wiring

The plugin entry file loads Composer and calls `Bootstrap\Wiring::create()`.
The factory selects `WP\Bootstrap\WpWiring` for platform bootstrap tasks.
Shared wiring creates one `EmailRedirectSettings` object for mail routing and
the settings UI. It creates the top-level `UI` and passes it to
`EmailRedirectSettingsUI` before calling `addSettingsPage()`. It uses
`Events::filter()` to bind the outgoing mail and delivery decision filters.

`WpUI::createSettingsMenu()` constructs the administrator menu. The UI uses
`Events` to register the Test Email form callback during startup.
The controller creates the renderer when the page is requested. On the Status
tab, it uses the shared Activity action to query recent mail outcomes.

- `Application/Mail/MailRedirectPolicy.php` applies the recipient allowlists,
  redirection, blocking, and global copy rules. It uses a callback to look up
  recipient roles.
- `WP/Events/WpEvents.php` maps the MailDirector filters to `wp_mail` and
  `pre_wp_mail`. `WpEmailRedirect` supplies the role lookup and publishes
  blocked-mail activity.
- `WP/Mail/Activity/WpEmailActivity.php` records mail outcomes and handles
  WordPress privacy erasure.
- `Ui/Flow/Configuration/EmailRedirectSettingsUIController.php` selects the
  settings tab and calls the shared renderer. `WpEmailRedirectSettingsUI`
  handles WordPress permissions, form fields, settings notices, and test mail.
- `Infrastructure/Persistence/Options/Options.php` provides option storage to
  `EmailRedirectSettings`. `WpOptions` implements the contract under `WP`.

The platform factories select WordPress when `JOUP_EMAIL_REDIRECT_PLATFORM` is
unset or set to `'wp'`. An unsupported value raises a configuration error. Tests
can set `JOUP_EMAIL_REDIRECT_OPTIONS_IMPLEMENTATION` to an `Options` subclass.

## Package installation

MailDirector checks the installed schema and source package versions on startup.
Matching versions skip installation. An older Activity schema runs through the
registered migration path. The WordPress schema installer preserves existing
Activity records and imports legacy records on a fresh schema installation.

Deactivate and reactivate MailDirector to reapply the schema and overwrite the
packaged source files. The source package currently installs `package.txt`
at the plugin root. The PHP process needs write access to the plugin directory
when installing or updating the source package.

## Startup failures

Initialization errors propagate to the host. Missing or broken autoloading and unsupported platforms are not caught or retried. There is no fallback autoloader or emergency mail-blocking filter.

## Tests

Run these from the MailDirector plugin repository:

```sh
php tests/redirection.php
php tests/options.php
php tests/startup-failures.php
php tests/factories.php
```

### Local delivery integration test

Start the local Docker environment and activate **Joup MailDirector** and **WP Mail SMTP**. WP Mail SMTP must use the local MailHog transport (`mailhog:1025`). From the MailDirector plugin repository, run:

```sh
bash tests/integration-mailhog.sh
```

The test uses real WordPress settings validation/persistence and WP Mail SMTP delivery, then verifies the SMTP envelopes, headers, subjects, and bodies captured by MailHog. It covers redirection, allowed email addresses, allowed roles, disabled redirect, invalid configuration, and the configuration form's security fields. When an Officer role exists, it also verifies name-to-slug resolution for that role.

Settings are saved to a disposable option visible only to this test request. Existing configuration and user roles are not changed. Only messages carrying the test's unique token are deleted during cleanup. The test refuses delivery unless the configured and actual SMTP transport is local MailHog.

### Test WordPress compatibility

From the Joup.dev repository’s `docker` folder, start a stack with `./docker.ps1 up -Stack <name>`. Use a full stack name or a unique prefix.

| Command | Runtime |
| --- | --- |
| `./docker.ps1 up -Stack joup-maildirector-min` | MailDirector minimum, WordPress 5.9, PHP 7.4, MySQL 5.6 |
| `./docker.ps1 up -Stack wp-5.9` | WordPress 5.9, PHP 7.4, MySQL 8.0 |
| `./docker.ps1 up -Stack wp-7.1.5` | WordPress 7.1.5, PHP 8.3, MySQL 8.4 |
| `./docker.ps1 up -Stack wp-7.2-rc6` | WordPress 7.2 RC6, PHP 8.3, MySQL 8.4 |

Setup mounts all Joup plugins, creates the local `admin` / `admin` account, and configures WP Mail SMTP, [MailHog](http://127.0.0.1:8225), [phpMyAdmin](http://127.0.0.1:8281), and cron. Each stack uses its own volumes. Joup plugins with higher PHP or WordPress requirements stay inactive on the MailDirector minimum stack.

Each stack serves WordPress at [localhost:8180](http://localhost:8180).

Run the integration suite from the `docker` folder after the selected stack starts. Use the `compose.yaml` generated for that stack.

```sh
docker compose -f compose.yaml \
  exec -T -u www-data wordpress wp --skip-themes eval 'require "/var/www/plugin-tests/joup-email-redirect/tests/integration-mailhog.php";'
```
