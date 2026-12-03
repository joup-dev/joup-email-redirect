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
        $name = 'UpEmailRedirect_settings';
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
        return '<h1>Joup MailDirector</h1>'
                . '<p>Redirect WordPress email to a test address, or leave it blank to suppress delivery. Allowed recipients receive email at their original addresses. All other To, Cc, and Bcc recipients are replaced. Your existing mail transport is used.</p>'
                . '<form method="post" action="' . $e($action) . '">' . $fields
                . '<table class="form-table" role="presentation">'
                . '<tr><th scope="row">Email Redirection</th><td><label for="joup-email-redirect-enabled">'
                . '<input id="joup-email-redirect-enabled" type="checkbox" name="' . $name . '[enabled]" value="1"'
                . ($settings['enabled'] ? ' checked' : '') . '> Enable redirection</label><p class="description">When Email Redirection is enabled, emails are sent to the Redirect Email instead of the original recipients. Recipients listed in Allowed Emails or belonging to Allowed Roles always receive email normally.</p></td></tr>'
                . '<tr><th scope="row"><label for="joup-email-redirect-address">Redirect Email</label></th><td>'
                . '<input id="joup-email-redirect-address" class="regular-text" type="email" name="' . $name . '[address]" value="'
                . $e($settings['address']) . '"><p class="description">If Redirect Email is blank, emails are discarded and not sent. Recipients listed in Allowed Emails or belonging to Allowed Roles always receive email normally.</p></td></tr>'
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
}
