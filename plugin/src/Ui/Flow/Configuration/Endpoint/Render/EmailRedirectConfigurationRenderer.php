<?php

/**
 * Joup Email Redirect
 *
 * Render email redirection configuration and the allowed-role selection table.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\Ui\Flow\Configuration\Endpoint\Render;

use JOUP\EmailRedirect\Application\Settings\EmailRedirectSettings;

/** Render settings without depending on WordPress functions. */
final class EmailRedirectConfigurationRenderer {

    /**
     * @param array{enabled:bool,address:string,allowed_emails?:list<string>,allowed_roles?:list<string>} $settings Saved configuration.
     * @param string $action Settings submission URL.
     * @param string $fields Trusted Settings API nonce fields.
     * @param array<string,string> $roles Registered member roles, including Ultimate Member types.
     * @return string Settings form markup.
     */
    public function render(array $settings, string $action, string $fields, array $roles = []): string {
        $e = static fn(string $value): string => \htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $name = EmailRedirectSettings::OPTION;
        $allowStyle = 'width:1%; white-space:nowrap; text-align:center; padding:8px 12px;';
        $roleStyle = 'text-align:left; padding:8px 12px;';
        $roleRows = '';
        foreach ($roles as $slug => $label) {
            $id = 'joup-email-redirect-role-' . $slug;
            $roleRows .= '<tr><td style="' . $allowStyle . '"><input type="checkbox" id="' . $e($id) . '" name="' . $name . '[allowed_roles][]" value="' . $e($slug) . '"'
                    . (\in_array($slug, $settings['allowed_roles'] ?? [], true) ? ' checked' : '')
                    . ' aria-label="' . $e('Allow email to ' . $label) . '"></td>'
                    . '<td style="' . $roleStyle . '"><label for="' . $e($id) . '">' . $e($label) . '</label></td></tr>';
        }
        if ($roleRows === '') {
            $roleRows = '<tr><td colspan="2">No roles are available.</td></tr>';
        }
        return '<p>Redirect WordPress email to a test address, or leave it blank to suppress delivery. Allowed recipients receive email at their original addresses. All other To, Cc, and Bcc recipients are replaced. Your existing mail transport is used.</p>'
                . '<form method="post" action="' . $e($action) . '">' . $fields
                . '<table class="form-table" role="presentation">'
                . '<tr><th scope="row">Email Redirection</th><td><label for="joup-email-redirect-enabled">'
                . '<input id="joup-email-redirect-enabled" type="checkbox" name="' . $name . '[enabled]" value="1"'
                . ($settings['enabled'] ? ' checked' : '') . '> Enable redirection</label><p class="description">When Email Redirection is enabled, emails are sent to the address you enter in Redirect To. Recipients listed in Allowed Emails or belonging to Allowed Roles always receive email normally.</p></td></tr>'
                . '<tr><th scope="row"><label for="joup-email-redirect-address">Redirect To</label></th><td>'
                . '<input id="joup-email-redirect-address" class="regular-text" type="email" name="' . $name . '[address]" value="'
                . $e($settings['address']) . '"><p class="description">If this field is blank, emails are discarded and not sent. Recipients listed in Allowed Emails or belonging to Allowed Roles always receive email normally.</p></td></tr>'
                . '<tr><th scope="row"><label for="joup-email-redirect-allowed-emails">Allowed Emails</label></th><td>'
                . '<textarea id="joup-email-redirect-allowed-emails" class="large-text" rows="6" name="' . $name . '[allowed_emails]">'
                . $e(\implode("\n", $settings['allowed_emails'] ?? [])) . '</textarea>'
                . '<p class="description">Recipients listed in Allowed Emails receive email normally. Separate email addresses with semicolons or new lines. Email matching is case insensitive.</p></td></tr>'
                . '<tr><th scope="row">Allowed Roles</th><td>'
                . '<table class="widefat striped"><thead><tr><th scope="col" style="' . $allowStyle . '">Allow</th><th scope="col" style="' . $roleStyle . '">Role</th></tr></thead>'
                . '<tbody>' . $roleRows . '</tbody></table>'
                . '<p class="description">Recipients belonging to Allowed Roles receive email normally. Other recipients are redirected unless listed in Allowed Emails.</p></td></tr></table>'
                . '<p class="submit"><button type="submit" class="button button-primary">Save Changes</button></p></form>';
    }

    public function renderTabs(string $activeTab): string {
        $tabs = '<h1>Joup MailDirector</h1><nav class="nav-tab-wrapper" aria-label="MailDirector settings">';
        foreach (['status' => 'Status', 'global-copies' => 'Copy', 'redirection' => 'Redirect', 'test-email' => 'Test Email'] as $tab => $label) {
            $active = $tab === $activeTab;
            $tabs .= '<a href="?page=joup-email-redirect&amp;tab=' . $tab . '" class="nav-tab'
                    . ($active ? ' nav-tab-active" aria-current="page' : '') . '">' . $label . '</a>';
        }
        return $tabs . '</nav>';
    }

    /** @param array{cc:list<string>,bcc:list<string>,cc_enabled:bool,bcc_enabled:bool} $settings Saved global copy recipients. */
    public function renderGlobalCopies(array $settings, string $action, string $fields): string {
        $e = static fn(string $value): string => \htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<form method="post" action="' . $e($action) . '">' . $fields
                . '<table class="form-table" role="presentation">';
        foreach (['cc' => 'Global CC', 'bcc' => 'Global BCC'] as $role => $label) {
            $id = 'joup-email-redirect-global-' . $role;
            $enabledName = EmailRedirectSettings::COPIES_OPTION . '[' . $role . '_enabled]';
            $html .= '<tr><th scope="row"><label for="' . $id . '">' . $label . '</label></th><td>'
                    . '<input type="hidden" name="' . $enabledName . '" value="0">'
                    . '<div style="margin-bottom:12px;"><label><input type="checkbox" name="' . $enabledName . '" value="1"'
                    . ($settings[$role . '_enabled'] ? ' checked' : '') . '> Enable ' . $label . '</label></div>'
                    . '<textarea id="' . $id . '" class="large-text" rows="6" aria-describedby="' . $id . '-description" name="'
                    . EmailRedirectSettings::COPIES_OPTION . '[' . $role . ']">'
                    . $e(\implode("\n", $settings[$role])) . '</textarea>'
                    . '<p class="description" id="' . $id . '-description">'
                    . ($role === 'cc' ? 'These addresses are visible to recipients.' : 'These addresses are hidden from other recipients.')
                    . ' Enter one address per line or separate addresses with commas or semicolons.</p></td></tr>';
        }
        return $html . '</table><p class="submit"><button type="submit" class="button button-primary">Save Changes</button></p></form>';
    }

    /**
     * @param array{enabled:bool,address:string,allowed_emails:list<string>,allowed_roles:list<string>} $settings
     * @param array{cc:list<string>,bcc:list<string>,cc_enabled:bool,bcc_enabled:bool} $copies
     * @param array<string,string> $roles Registered WordPress role labels.
     */
    public function renderStatus(array $settings, array $copies, array $roles): string {
        $e = static fn(string $value): string => \htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $hasAllowed = $settings['allowed_emails'] !== [] || $settings['allowed_roles'] !== [];
        [$summary, $summaryTone] = match (true) {
            !$settings['enabled'] => ['Mail goes to its original recipients.', 'info'],
            $settings['address'] !== '' && !EmailRedirectSettings::isValidAddress($settings['address']) =>
                ['Mail cannot send because Redirect To contains an invalid address.', 'error'],
            $settings['address'] !== '' && $hasAllowed =>
                ['Allowed recipients get mail as usual. Mail for other recipients goes to the Redirect To address.', 'info'],
            $settings['address'] !== '' => ['Mail goes to the Redirect To address.', 'info'],
            $hasAllowed => ['Mail goes to allowed recipients. Messages with no allowed recipients are discarded.', 'warning'],
            default => ['Outgoing WordPress mail is blocked.', 'error'],
        };
        $allowedRoles = \array_map(static fn(string $slug): string => $roles[$slug] ?? $slug, $settings['allowed_roles']);
        $rows = [
            'Redirect' => $settings['enabled'] ? 'On' : 'Off',
            'Redirect To' => $settings['address'] !== '' ? $settings['address'] : 'No address set',
            'Allowed Emails' => $settings['allowed_emails'] === [] ? 'None' : \implode(', ', $settings['allowed_emails']),
            'Allowed Roles' => $allowedRoles === [] ? 'None' : \implode(', ', $allowedRoles),
        ];
        foreach (['cc' => 'Global CC', 'bcc' => 'Global BCC'] as $role => $label) {
            $rows[$label] = match (true) {
                !$copies[$role . '_enabled'] => 'Off',
                $copies[$role] === [] => 'On (no addresses set)',
                default => 'On (' . \implode(', ', $copies[$role]) . ')',
            };
        }

        $html = '<h2>Current mail rules</h2><div class="notice notice-' . $summaryTone . ' inline">'
                . '<p><strong>' . $e($summary) . '</strong></p></div>'
                . '<table class="widefat striped" aria-label="Current mail rules"><tbody>';
        foreach ($rows as $label => $value) {
            $html .= '<tr><th scope="row">' . $e($label) . '</th><td>' . $e($value) . '</td></tr>';
        }
        return $html . '</tbody></table><p>Copies are added only to messages that go out.</p>';
    }

    /** @param array{status?:string,recipients?:list<string>} $result Most recent test outcome. */
    public function renderTestEmail(string $action, string $actionName, string $fields, string $siteName, array $result): string {
        $e = static fn(string $value): string => \htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $status = $result['status'] ?? '';
        $notice = match ($status) {
            'accepted' => 'WordPress accepted the test email. Check the listed inboxes or your mail logs.',
            'blocked' => 'The test email was blocked before sending. Check your redirection settings.',
            'failed' => 'WordPress could not send the test email. Check your mail settings or logs.',
            'invalid' => 'Enter one valid email address, a subject, and a message.',
            default => '',
        };
        $html = '';
        if ($notice !== '') {
            $kind = $status === 'accepted' ? 'success' : 'error';
            $html .= '<div class="notice notice-' . $kind . '"><p>' . $e($notice) . '</p>';
            if (!empty($result['recipients'])) {
                $html .= '<p>Recipients after mail rules</p><ul>';
                foreach ($result['recipients'] as $recipient) {
                    $html .= '<li>' . $e($recipient) . '</li>';
                }
                $html .= '</ul>';
            }
            $html .= '</div>';
        }
        return $html . '<p>Sends a real email using your current redirection and global copy settings.</p>'
                . '<form method="post" action="' . $e($action) . '">' . $fields
                . '<input type="hidden" name="action" value="' . $e($actionName) . '">'
                . '<table class="form-table" role="presentation">'
                . '<tr><th scope="row"><label for="joup-test-to">To</label></th><td>'
                . '<input id="joup-test-to" name="test_to" type="email" class="regular-text" required></td></tr>'
                . '<tr><th scope="row"><label for="joup-test-subject">Subject</label></th><td>'
                . '<input id="joup-test-subject" name="test_subject" type="text" class="regular-text" value="'
                . $e('Test email from ' . $siteName) . '" required></td></tr>'
                . '<tr><th scope="row"><label for="joup-test-message">Message</label></th><td>'
                . '<textarea id="joup-test-message" name="test_message" class="large-text" rows="6" required></textarea></td></tr>'
                . '</table><p class="submit"><button type="submit" class="button button-primary">Send Test Email</button></p></form>';
    }
}
