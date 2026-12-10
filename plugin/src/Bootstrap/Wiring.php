<?php

/**
 * Joup Email Redirect
 *
 * Select the platform wiring after the autoloader is available.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\Bootstrap;

use JOUP\EmailRedirect\Application\Settings\EmailRedirectSettings;
use JOUP\EmailRedirect\Events\Events;
use JOUP\EmailRedirect\Infrastructure\Mail\Redirect\EmailRedirect;
use JOUP\EmailRedirect\Installer\Package\MailDirectorInstaller;
use JOUP\EmailRedirect\UI;
use JOUP\EmailRedirect\Ui\Flow\Configuration\EmailRedirectSettingsUI;
use JOUP\EmailRedirect\Ui\Flow\Configuration\EmailRedirectSettingsUIController;
use JOUP\EmailRedirect\WP\Bootstrap\WpWiring;

abstract class Wiring {

    public static function create(): self {
        $platform = \defined('JOUP_EMAIL_REDIRECT_PLATFORM') ? \constant('JOUP_EMAIL_REDIRECT_PLATFORM') : 'wp';
        if ($platform === 'wp') {
            return new WpWiring();
        }

        throw new \RuntimeException('Unsupported JOUP_EMAIL_REDIRECT_PLATFORM for MailDirector wiring.');
    }

    final public function register(string $pluginFile): void {
        $installer = MailDirectorInstaller::forPluginDirectory(\dirname($pluginFile));
        $this->registerActivation($pluginFile, static function () use ($installer): void {
            $installer->run(true);
        });
        $installer->run();

        $ui = UI::create();
        $events = $ui->events();
        $settings = new EmailRedirectSettings();
        $redirect = EmailRedirect::create($settings);
        $events->filter(Events::OUTGOING_MAIL, [$redirect, 'redirect']);
        $events->filter(Events::MAIL_DELIVERY_DECISION, [$redirect, 'suppress']);

        $this->registerMailActivity();

        $controller = new EmailRedirectSettingsUIController($settings);
        EmailRedirectSettingsUI::create($settings, $controller, $ui)->addSettingsPage();

        $this->registerPluginLinks($pluginFile);
    }

    abstract protected function registerActivation(string $pluginFile, callable $activate): void;

    abstract protected function registerMailActivity(): void;

    abstract protected function registerPluginLinks(string $pluginFile): void;
}
