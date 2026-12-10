<?php

/**
 * Joup Email Redirect
 *
 * Verify platform factories and automatic adapter registration without loading WordPress.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

require __DIR__ . '/compat.php';

/** Run with: php plugins/joup-email-redirect/tests/factories.php */
if (!isset($argv[1])) {
    foreach (['wp', 'missing', 'unsupported'] as $mode) {
        passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . $mode, $status);
        if ($status !== 0) {
            exit($status);
        }
    }
    exit;
}
require dirname(__DIR__) . '/plugin/vendor/autoload.php';

use JOUP\EmailRedirect\Application\Settings\EmailRedirectSettings;
use JOUP\EmailRedirect\Bootstrap\Wiring;
use JOUP\EmailRedirect\Events\Events;
use JOUP\EmailRedirect\UI;
use JOUP\EmailRedirect\Infrastructure\Persistence\Options\Options;
use JOUP\EmailRedirect\Infrastructure\Mail\Redirect\EmailRedirect;
use JOUP\EmailRedirect\Ui\Flow\Configuration\EmailRedirectSettingsUI;
use JOUP\EmailRedirect\Ui\Flow\Configuration\EmailRedirectSettingsUIController;

/** Capture registration performed internally by the public factories. */
function add_filter(string $hook, callable $callback, int $priority = 10, int $accepted = 1): void {
    $GLOBALS['registeredFilters'][$hook][] = $callback;
}

/** Capture host page and settings initialization hooks. */
function add_action(string $hook, callable $callback, int $priority = 10, int $accepted = 1): void {
    $GLOBALS['registeredActions'][$hook][] = $callback;
}

/** Simulate initialization before the administrator menu event. */
function did_action(string $hook): int {
    return 0;
}

function register_activation_hook(string $file, callable $callback): void {
    $GLOBALS['registeredActivation'] = $callback;
}

function plugin_basename(string $file): string {
    return basename($file);
}

function current_user_can(string $capability): bool {
    return $capability === 'manage_options' && ($GLOBALS['allowAdminForm'] ?? false);
}

function wp_die(string $message, string $title, array $args): void {
    $GLOBALS['adminFormError'] = $args['response'];
}

function check_admin_referer(string $action): void {
    throw new LogicException($action);
}

/** Capture the settings registration reached through the factory-installed hook. */
function register_setting(string $group, string $option, array $arguments): void {
    $GLOBALS['registeredSetting'] = [$group, $option, $arguments];
}

/** Capture the menu page reached through the factory-installed hook. */
function add_options_page(...$arguments): void {
    $GLOBALS['registeredPage'] = $arguments;
}

/** Supply alternative option persistence without WordPress. */
class FactoryTestOptions extends Options {
    /** @inheritDoc */
    public function get(string $name, $default = null) {
        switch ($name) {
            case \JOUP\EmailRedirect\Info\Version::SCHEMA_OPTION:
                return \JOUP\EmailRedirect\Installer\Package\Info\Version::getSchemaVersion();
            case \JOUP\EmailRedirect\Info\Version::PLUGIN_OPTION:
                return \JOUP\EmailRedirect\Installer\Package\Info\Version::getPluginVersion();
        }
        return $default;
    }
    /** @inheritDoc */
    public function set(string $name, $value): bool { return false; }
    /** @inheritDoc */
    public function delete(string $name): bool { return false; }
}
define('JOUP_EMAIL_REDIRECT_OPTIONS_IMPLEMENTATION', FactoryTestOptions::class);
$settings = new EmailRedirectSettings();
$valid = $settings->sanitize(['enabled' => 1, 'address' => 'test@example.com', 'allowed_emails' => 'Officer@example.com']);
if ($settings->sanitize($valid) !== $valid) {
    throw new RuntimeException('Configuration must support repeated Settings API validation.');
}
echo "PASS: Configuration validation works without WordPress and supports already-normalized settings\n";
if ($argv[1] !== 'missing') {
    define('JOUP_EMAIL_REDIRECT_PLATFORM', $argv[1]);
}
$factories = [
    UI::class => static fn() => UI::create(),
    Events::class => static fn() => Events::create(),
    Wiring::class => static fn() => Wiring::create(),
    Options::class => static fn() => Options::create(),
    EmailRedirect::class => static fn() => EmailRedirect::create($settings),
    EmailRedirectSettingsUI::class => static fn() => EmailRedirectSettingsUI::create($settings, new EmailRedirectSettingsUIController($settings), UI::create()),
];
foreach ($factories as $contract => $create) {
    if (\in_array($argv[1], ['wp', 'missing'], true)) {
        if (!$create() instanceof $contract) {
            throw new RuntimeException('Factory did not return its contract: ' . $contract);
        }
        echo 'PASS: WordPress factory returns ' . $contract . PHP_EOL;
    } elseif ($contract === Options::class) {
        if (!$create() instanceof FactoryTestOptions) {
            throw new RuntimeException('Options factory did not honor its test override.');
        }
        echo "PASS: Options factory honors test selection independently of the host platform\n";
    } else {
        try {
            $create();
            throw new LogicException('Factory accepted an unconfigured platform.');
        } catch (RuntimeException $error) {
            if (!str_contains($error->getMessage(), 'JOUP_EMAIL_REDIRECT_PLATFORM')) {
                throw $error;
            }
            echo 'PASS: ' . $contract . ' rejects ' . $argv[1] . ' platform' . PHP_EOL;
        }
    }
}

if (\in_array($argv[1], ['wp', 'missing'], true)) {
    if (!empty($GLOBALS['registeredFilters']) || !empty($GLOBALS['registeredActions'])) {
        throw new RuntimeException('Selecting a platform adapter registered hooks before wiring.');
    }
    Wiring::create()->register('joup-email-redirect.php');
    if (count($GLOBALS['registeredFilters']['wp_mail'] ?? []) !== 2
            || count($GLOBALS['registeredFilters']['pre_wp_mail'] ?? []) !== 2
            || !is_callable($GLOBALS['registeredFilters']['wp_mail'][0] ?? null)
            || ($GLOBALS['registeredFilters']['pre_wp_mail'][0][1] ?? '') !== 'suppress'
            || count($GLOBALS['registeredFilters']['plugin_action_links_joup-email-redirect.php'] ?? []) !== 1
            || count($GLOBALS['registeredActions']['admin_menu'] ?? []) !== 1
            || count($GLOBALS['registeredActions']['admin_init'] ?? []) !== 1
            || count($GLOBALS['registeredActions']['admin_post_joup_maildirector_test'] ?? []) !== 1) {
        throw new RuntimeException('Wiring did not register the mail filters, settings page, and plugin link as expected.');
    }
    if (class_exists(\JOUP\EmailRedirect\Ui\Flow\Configuration\Endpoint\Render\EmailRedirectConfigurationRenderer::class, false)) {
        throw new RuntimeException('Registering the settings page loaded its renderer.');
    }
    ($GLOBALS['registeredActions']['admin_menu'][0])();
    ($GLOBALS['registeredActions']['admin_init'][0])();
    if ($GLOBALS['registeredSetting'][1] !== EmailRedirectSettings::OPTION
            || !is_callable($GLOBALS['registeredSetting'][2]['sanitize_callback'])
            || $GLOBALS['registeredPage'][2] !== 'manage_options') {
        throw new RuntimeException('The settings page did not register valid settings and permissions.');
    }
    $submit = $GLOBALS['registeredActions']['admin_post_joup_maildirector_test'][0];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $submit();
    if (($GLOBALS['adminFormError'] ?? null) !== 403) {
        throw new RuntimeException('The Test Email endpoint must reject unauthorized requests.');
    }
    $GLOBALS['allowAdminForm'] = true;
    try {
        $submit();
        throw new RuntimeException('The Test Email endpoint did not check its nonce.');
    } catch (LogicException $error) {
        if ($error->getMessage() !== 'joup_maildirector_test') {
            throw $error;
        }
    }
    echo "PASS: Test Email checks WordPress authorization and its nonce before dispatch\n";
    echo "PASS: Wiring binds mail filters and adds the settings page through their contracts\n";
}
