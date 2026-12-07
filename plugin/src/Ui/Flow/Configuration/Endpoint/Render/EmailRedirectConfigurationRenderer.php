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

    private const ACCEPTED_MESSAGE = 'Mail was sent but delivery cannot be confirmed.';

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
                . $e($settings['address']) . '"><p class="description">If this field is blank, mail for recipients outside the allowed lists is blocked. Recipients listed in Allowed Emails or belonging to Allowed Roles always receive email normally.</p></td></tr>'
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
        foreach (['status' => 'Status', 'global-copies' => 'Copy', 'redirection' => 'Redirect', 'test-email' => 'Test Email', 'support' => 'Support'] as $tab => $label) {
            $active = $tab === $activeTab;
            $tabs .= '<a href="?page=joup-email-redirect&amp;tab=' . $tab . '" class="nav-tab'
                    . ($active ? ' nav-tab-active" aria-current="page' : '') . '">' . $label . '</a>';
        }
        return $tabs . '</nav>';
    }

    /** Display the minimum versions alongside the actual server versions. */
    public function renderSupport(string $wordpressVersion, string $phpVersion, string $databaseServer): string {
        $e = static fn(string $value): string => \htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $isMariaDb = \stripos($databaseServer, 'MariaDB') !== false;
        if ($isMariaDb) {
            // Some MySQL clients prefix MariaDB's version with a compatibility version.
            $databaseServer = \preg_replace('/^5\.5\.5-/', '', $databaseServer);
        }
        \preg_match('/^\d+\.\d+(?:\.\d+)?/', $databaseServer, $databaseMatch);
        $requirements = [
            'WordPress' => ['5.9', $wordpressVersion],
            'PHP' => ['7.4', $phpVersion],
            ($isMariaDb ? 'MariaDB' : 'MySQL') => [$isMariaDb ? '10.6' : '5.6', $databaseMatch[0] ?? ''],
        ];

        $allPass = true;
        $rows = '';
        foreach ($requirements as $component => [$minimum, $current]) {
            $passes = $current !== '' && \version_compare($current, $minimum, '>=');
            $allPass = $allPass && $passes;
            $icon = $passes ? 'yes' : 'no';
            $color = $passes ? '#008a20' : '#b32d2e';
            $rows .= '<tr><th scope="row">' . $e($component) . '</th><td>' . $e($minimum) . '</td><td>'
                    . $e($current !== '' ? $current : 'Unavailable') . '</td>'
                    . '<td><span class="dashicons dashicons-' . $icon . '" style="color:' . $color . ';" aria-hidden="true"></span> '
                    . ($passes ? 'Pass' : 'Fail') . '</td></tr>';
        }

        $html = '<h2>Minimum requirements</h2>';
        if (!$allPass) {
            $html .= '<div class="notice notice-error inline"><p><strong>This system does not meet MailDirector’s minimum requirements and is not supported.</strong></p></div>';
        }
        return $html . '<table class="widefat striped" aria-label="Minimum requirements">'
                . '<thead><tr><th scope="col">Component</th><th scope="col">Minimum version</th>'
                . '<th scope="col">Current version</th><th scope="col">Result</th></tr></thead>'
                . '<tbody>' . $rows . '</tbody></table>'
                . '<p>Before requesting support, verify that your system meets all minimum requirements.</p>';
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
                    . ($role === 'cc'
                        ? 'CC (carbon copy) sends a copy of each outgoing WordPress email to these addresses. Other recipients can see them.'
                        : 'BCC (blind carbon copy) sends a copy of each outgoing WordPress email to these addresses. The addresses are hidden from other recipients, which is useful for an archive inbox.')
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
        $redirectEnabled = $settings['enabled'];
        $destination = $settings['address'];
        $allowedEmails = $settings['allowed_emails'];
        $allowedRoles = \array_map(static fn(string $slug): string => $roles[$slug] ?? $slug, $settings['allowed_roles']);
        if (!$redirectEnabled) {
            [$summary, $tone, $blocksAll] = ['Mail is allowed.', 'success', false];
        } elseif ($destination !== '' && !EmailRedirectSettings::isValidAddress($destination)) {
            [$summary, $tone, $blocksAll] = ['Mail is blocked because Redirect To contains an invalid address.', 'error', true];
        } elseif ($destination !== '') {
            [$summary, $tone, $blocksAll] = ['Mail is redirected to ' . $destination . '.', 'warning', false];
        } elseif ($allowedEmails !== [] || $allowedRoles !== []) {
            [$summary, $tone, $blocksAll] = ['Mail is blocked except for allowed recipients.', 'error', false];
        } else {
            [$summary, $tone, $blocksAll] = ['Mail is blocked.', 'error', true];
        }
        $addressLists = ['Allowed Emails' => \implode(', ', $allowedEmails)];
        $activeCopies = [];
        foreach (['cc' => 'Global CC', 'bcc' => 'Global BCC'] as $role => $label) {
            if ($copies[$role] === []) {
                continue;
            }
            $enabled = $copies[$role . '_enabled'];
            $addressLists[$label . ($enabled ? '' : ' (off)')] = \implode(', ', $copies[$role]);
            if ($enabled) {
                $activeCopies[] = $label;
            }
        }

        $html = '<h2>Current mail rules</h2><div class="notice notice-' . $tone . ' inline">'
                . '<p><strong>' . $e($summary) . '</strong></p>';
        if ($redirectEnabled && !$blocksAll) {
            if ($allowedEmails !== []) {
                $html .= '<p>Mail is allowed for recipients in <strong>Allowed Emails</strong>.</p>';
            }
            if ($allowedRoles !== []) {
                $html .= '<p>Mail is allowed for recipients in <strong>Allowed Roles</strong>: '
                        . $e(\implode(', ', $allowedRoles)) . '.</p>';
            }
        }
        if ($activeCopies === []) {
            $html .= '<p>Allowed mail is not copied.</p>';
        } else {
            $copyLists = \implode(' and ', \array_map(
                static fn(string $label): string => '<strong>' . $e($label) . '</strong>',
                $activeCopies
            ));
            $html .= '<p>' . ($blocksAll ? 'Blocking also stops copies to the enabled ' : 'Allowed mail is also copied to the ')
                    . $copyLists . (\count($activeCopies) === 1 ? ' list.' : ' lists.') . '</p>';
        }
        $html .= '</div>';
        $addressLists = \array_filter($addressLists, static fn(string $addresses): bool => $addresses !== '');
        if ($addressLists !== []) {
            $html .= '<details><summary>View addresses</summary><dl>';
            foreach ($addressLists as $label => $addresses) {
                $html .= '<dt><strong>' . $e($label) . '</strong></dt><dd>' . $e($addresses) . '</dd>';
            }
            $html .= '</dl></details>';
        }
        return $html;
    }

    /**
     * @param list<array{time:string,outcome:string,details:string,activity_id:?string,recipients:array<string,list<string>>}> $rows
     * @param array<string,string> $outcomes Filter values and labels.
     */
    public function renderActivity(array $rows, array $outcomes, string $filter): string {
        $e = static fn(string $value): string => \htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<h2>Recent Email Activity</h2><p>MailDirector keeps the last 100 recorded results.</p>'
                . '<form method="get"><input type="hidden" name="page" value="joup-email-redirect">'
                . '<input type="hidden" name="tab" value="status">'
                . '<label for="joup-mail-outcome">Result</label> <select id="joup-mail-outcome" name="mail_outcome">';
        foreach (['' => 'All'] + $outcomes as $value => $label) {
            $html .= '<option value="' . $e($value) . '"' . ($filter === $value ? ' selected' : '') . '>' . $e($label) . '</option>';
        }
        $html .= '</select> <button type="submit" class="button">Filter</button></form>';
        if ($rows === []) {
            return $html . '<p>No matching email activity.</p>';
        }
        $html .= '<table class="widefat striped" style="margin-top:12px;" aria-label="Recent Email Activity">'
                . '<thead><tr><th scope="col">Time</th><th scope="col">Result<sup>*</sup></th><th scope="col">Details</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr><td>' . $e($row['time']) . '</td><td><strong>' . $e($row['outcome']) . '</strong>';
            if ($row['outcome'] === 'Accepted' && (!empty($row['recipients']['CC']) || !empty($row['recipients']['BCC']))) {
                $html .= '<br>Copied';
            }
            $html .= '</td><td>' . $e($row['outcome'] === 'Accepted' ? 'Mail was sent.' : $row['details']);
            foreach (['To', 'CC', 'BCC'] as $role) {
                if (!empty($row['recipients'][$role])) {
                    $html .= '<br><strong>' . $e($role) . ':</strong> ' . $e(\implode(', ', $row['recipients'][$role]));
                }
            }
            if ($row['activity_id'] !== null) {
                $html .= '<br>Activity ID <code>' . $e($row['activity_id']) . '</code>';
            }
            $html .= '</td></tr>';
        }
        return $html . '</tbody></table>'
                . '<p class="description" style="margin-top:16px;">* Accepted means the configured sending mail server accepted the mail from WordPress. MailDirector cannot confirm delivery to the recipient’s inbox.</p>';
    }

    /**
     * @param array{status?:string,recipients?:list<string>,original_to?:string,original_gets_copy?:bool,activity_id?:string,copied?:bool} $result Most recent test outcome.
     * @param array{to?:string,subject?:string,message?:string} $values Saved test fields.
     */
    public function renderTestEmail(string $action, string $actionName, string $fields, string $siteName, array $result, array $values): string {
        $e = static fn(string $value): string => \htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $status = $result['status'] ?? '';
        $notices = [
            'accepted' => ['success', self::ACCEPTED_MESSAGE],
            'blocked' => ['info', 'The test email was blocked before sending.'],
            'failed' => ['error', 'WordPress could not send the test email. Check your mail settings or logs.'],
            'invalid' => ['error', 'Enter one valid email address, a subject, and a message.'],
        ];
        $html = '';
        if (isset($notices[$status])) {
            [$kind, $notice] = $notices[$status];
            $html .= '<div class="notice notice-' . $kind . '"><p>' . $e($notice) . '</p>';
            if (isset($result['activity_id'])) {
                $html .= '<p>Activity ID <code>' . $e($result['activity_id']) . '</code></p>';
            }
            if (isset($result['original_to'])) {
                $routing = !empty($result['original_gets_copy'])
                        ? 'The test email was redirected. The original To address (%s) was included as a copy.'
                        : 'The test email was redirected. Mail to the original To address (%s) was blocked.';
                $html .= '<p><strong>' . $e(\sprintf($routing, $result['original_to'])) . '</strong></p>';
            }
            if (!empty($result['copied'])) {
                $html .= '<p><strong>Copied</strong> to the CC or BCC recipients listed below.</p>';
            }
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
                . '<input id="joup-test-to" name="test_to" type="email" class="regular-text" value="'
                . $e($values['to'] ?? '') . '" required></td></tr>'
                . '<tr><th scope="row"><label for="joup-test-subject">Subject</label></th><td>'
                . '<input id="joup-test-subject" name="test_subject" type="text" class="regular-text" value="'
                . $e($values['subject'] ?? 'Test email from ' . $siteName) . '" required></td></tr>'
                . '<tr><th scope="row"><label for="joup-test-message">Message</label></th><td>'
                . '<textarea id="joup-test-message" name="test_message" class="large-text" rows="6" required>'
                . $e($values['message'] ?? '') . '</textarea></td></tr>'
                . '</table><p class="submit"><button type="submit" class="button button-primary">Send Test Email</button></p></form>';
    }
}
