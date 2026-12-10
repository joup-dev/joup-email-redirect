<?php

/**
 * Joup Email Redirect
 *
 * Select the settings tab and compose its HTML.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\Ui\Flow\Configuration;

use JOUP\EmailRedirect\Application\Mail\Activity\EmailActivityQuery;
use JOUP\EmailRedirect\Application\Settings\EmailRedirectSettings;
use JOUP\EmailRedirect\Ui\Flow\Configuration\Endpoint\Action\EmailActivityAction;
use JOUP\EmailRedirect\Ui\Flow\Configuration\Endpoint\Render\EmailRedirectConfigurationRenderer;

final class EmailRedirectSettingsUIController {

    private EmailRedirectSettings $settings;
    private ?EmailActivityAction $activity;

    public function __construct(EmailRedirectSettings $settings, ?EmailActivityAction $activity = null) {
        $this->settings = $settings;
        $this->activity = $activity;
    }

    public function selectTab($input): string {
        return \in_array($input, ['redirection', 'test-email', 'global-copies', 'support'], true) ? $input : 'status';
    }

    /** @param array<string,mixed> $view Host data for the selected tab. */
    public function render(string $tab, array $view): string {
        $renderer = new EmailRedirectConfigurationRenderer();
        switch ($tab) {
            case 'test-email':
                $content = $renderer->renderTestEmail(
                    $view['action'], $view['actionName'], $view['fields'], $view['siteName'], $view['result'], $view['values']
                );
                break;
            case 'support':
                $content = $renderer->renderSupport($view['wordpressVersion'], PHP_VERSION, $view['databaseServer']);
                break;
            case 'status':
                $this->activity ??= new EmailActivityAction(EmailActivityQuery::create());
                $activity = $this->activity->handleActionRequest($view['filter'] ?? null);
                $content = $renderer->renderStatus($this->settings->get(), $this->settings->getGlobalCopies(), $view['roles'])
                    . $renderer->renderActivity($activity['rows'], $activity['outcomes'], $activity['filter']);
                break;
            case 'global-copies':
                $content = $renderer->renderGlobalCopies($this->settings->getGlobalCopies(), $view['action'], $view['fields']);
                break;
            default:
                $content = $renderer->render($this->settings->get(), $view['action'], $view['fields'], $view['roles']);
        }
        return $renderer->renderTabs($tab) . $content;
    }
}
