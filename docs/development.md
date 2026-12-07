# MailDirector development

## Structure and wiring

Each platform contract is an abstract class with a `create()` factory beside its implementations. Factories select the implementation using `JOUP_EMAIL_REDIRECT_PLATFORM`, defaulted to `wp` by the WordPress entry point. Missing or unsupported platforms raise clear configuration errors.

- `Infrastructure/Persistence/Options/Options.php` defines option reading/writing and selects `Options/Wp/WpOptions`.
- `Application/Settings/EmailRedirectSettings.php` constructs its option persistence through `Options::create()` and reads through Options and validates configuration without WordPress dependencies.
- `Infrastructure/Mail/Redirect/EmailRedirect.php` selects `Adapter/Wp/WpEmailRedirect`.
- `Ui/Flow/Configuration/EmailRedirectConfiguration.php` selects `Settings/Wp/WpEmailRedirectSettingsAdapter`. The implementation registers the settings page and Settings API, translates validation errors to WordPress notices, and supplies the admin wrapper. Rendering stays in `Endpoint/Render/EmailRedirectConfigurationRenderer`.

Bootstrap calls `EmailRedirect::create($settings)` and `EmailRedirectConfiguration::create($settings)`. Each factory selects and registers its adapter internally, returning an initialized instance. Registration is protected so callers cannot accidentally repeat it. Bootstrap does not name concrete implementations. Settings form saves use the WordPress Settings API; other option writes use Options. Callers construct settings with `new EmailRedirectSettings()` and never pass persistence into it. Tests can define `JOUP_EMAIL_REDIRECT_OPTIONS_IMPLEMENTATION` as the class name of an Options subclass; the Options factory owns this override as well as normal `JOUP_EMAIL_REDIRECT_PLATFORM` selection.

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
