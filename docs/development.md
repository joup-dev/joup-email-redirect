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

From the Joup.dev repository’s `docker` folder:

| Command | Runtime |
| --- | --- |
| `./docker.ps1 minimum` | WordPress 5.9, PHP 7.4, MySQL 5.6 |
| `./docker.ps1 recommended` | Latest stable WordPress, PHP 8.3, MySQL 8.4, HTTPS |
| `./docker.ps1 prerelease` | Latest published WordPress beta or release candidate, PHP 8.3, MySQL 8.4, HTTPS |

Setup mounts all Joup plugins, creates the local `admin` / `admin` account, and configures WP Mail SMTP, [MailHog](http://127.0.0.1:8225), [phpMyAdmin](http://127.0.0.1:8281), and cron. Each profile uses its own volumes. Joup plugins with higher PHP or WordPress requirements stay inactive on the minimum profile.

Every profile serves WordPress at [localhost:8180](http://localhost:8180).

With the desired profile running, run the integration suite from the `docker` folder. This example uses the minimum profile:

```sh
docker compose -p maildirector-minimum-mysql56 -f test-stack.yaml -f minimum/compose.yaml \
  exec -T -u www-data wordpress wp --skip-themes eval 'require "/var/www/plugin-tests/joup-email-redirect/tests/integration-mailhog.php";'
```

For a modern profile, use project `maildirector-recommended` or `maildirector-prerelease`, the matching `recommended/compose.yaml` or `prerelease/compose.yaml` before `exec`.
