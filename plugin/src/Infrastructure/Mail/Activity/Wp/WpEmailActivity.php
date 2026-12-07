<?php

/**
 * Joup MailDirector
 *
 * Record recent mail outcomes and recipient details.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */

declare(strict_types=1);

namespace JOUP\EmailRedirect\Infrastructure\Mail\Activity\Wp;

final class WpEmailActivity {

    public const TABLE_SUFFIX = 'joup_mail_director_activity';

    public const SCHEMA_OPTION = 'joup_mail_director_activity_schema';

    public const BLOCKED_HOOK = 'joup_maildirector_mail_blocked';

    public const OUTCOMES = ['accepted' => 'Accepted', 'failed' => 'Failed', 'blocked' => 'Blocked'];

    private const LIMIT = 100;

    private const ID_HEADER = 'X-Joup-Email-Director-Activity-ID';

    private const SCHEMA_VERSION = 2;

    private array $attempts = [];

    private array $pending = [];

    public function register(): void {
        \add_filter('wp_privacy_personal_data_erasers', [$this, 'registerPersonalDataEraser']);
        \add_filter('wp_mail', [$this, 'assignAttemptId'], PHP_INT_MIN);
        \add_action('phpmailer_init', [$this, 'removeAttemptHeader'], PHP_INT_MIN);
        \add_filter('pre_wp_mail', [$this, 'observe'], PHP_INT_MAX, 2);
        \add_action('wp_mail_succeeded', [$this, 'accepted']);
        \add_action('wp_mail_failed', [$this, 'failed']);
        \add_action(self::BLOCKED_HOOK, [$this, 'blocked'], 10, 2);
        \add_action('shutdown', [$this, 'flush'], PHP_INT_MAX);
    }

    public function registerPersonalDataEraser(array $erasers): array {
        $erasers['joup-maildirector-activity'] = [
            'eraser_friendly_name' => \__('Joup MailDirector email activity', 'joup-email-redirect'),
            'callback' => [$this, 'erasePersonalData'],
        ];
        return $erasers;
    }

    /** Remove a requested address from the activity log while preserving each mail outcome. */
    public function erasePersonalData(string $emailAddress): array {
        global $wpdb;
        $result = ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];
        $emailAddress = \trim($emailAddress);
        if ($emailAddress === '') {
            return $result;
        }

        $table = $wpdb->prefix . self::TABLE_SUFFIX;
        $previous = $wpdb->suppress_errors(true);
        try {
            if (!$this->ensureTable($table)) {
                throw new \RuntimeException('Activity table unavailable.');
            }
            $entries = $wpdb->get_results("SELECT id, recipients FROM `$table` WHERE recipients IS NOT NULL");
            if ($wpdb->last_error !== '') {
                throw new \RuntimeException('Activity table could not be read.');
            }
            foreach ($entries as $entry) {
                $recipients = \json_decode($entry->recipients, true);
                $changed = false;
                foreach (['To', 'CC', 'BCC'] as $role) {
                    if (!isset($recipients[$role]) || !\is_array($recipients[$role])) {
                        continue;
                    }
                    $remaining = \array_filter($recipients[$role], static function ($address) use ($emailAddress): bool {
                        return !\is_string($address) || \strcasecmp(\trim($address), $emailAddress) !== 0;
                    });
                    if (\count($remaining) !== \count($recipients[$role])) {
                        $recipients[$role] = \array_values($remaining);
                        $changed = true;
                    }
                }
                if (!$changed) {
                    continue;
                }

                $updated = \wp_json_encode($recipients);
                // Keep changes made by another erasure request after this row was read.
                $saved = $updated !== false && $wpdb->query($wpdb->prepare(
                    "UPDATE `$table` SET recipients = %s WHERE id = %d AND BINARY recipients = BINARY %s",
                    $updated,
                    $entry->id,
                    $entry->recipients
                )) === 1;
                $result['items_removed'] = $result['items_removed'] || $saved;
                $result['items_retained'] = $result['items_retained'] || !$saved;
            }
        } catch (\Throwable $error) {
            $result['items_retained'] = true;
        } finally {
            $wpdb->suppress_errors($previous);
        }

        if ($result['items_retained']) {
            $result['messages'][] = \__('MailDirector could not finish clearing the email address from its activity log. Run the erasure again.', 'joup-email-redirect');
        }
        return $result;
    }

    public function assignAttemptId(array $mail): array {
        $headers = $mail['headers'] ?? [];
        $wasArray = \is_array($headers);
        $clean = [];
        foreach ((array) $headers as $header) {
            $clean[] = \preg_replace('/^' . self::ID_HEADER . ':[^\r\n]*(?:\r\n|\n|\r|$)/im', '', (string) $header);
        }
        $clean[] = self::ID_HEADER . ': ' . \wp_generate_uuid4();
        $mail['headers'] = $wasArray ? $clean : \implode("\r\n", $clean);
        return $mail;
    }

    /** Remove the tracking header from PHPMailer while WordPress retains its hook arguments. */
    public function removeAttemptHeader(\PHPMailer\PHPMailer\PHPMailer $mailer): void {
        $headers = $mailer->getCustomHeaders();
        foreach ($headers as [$name, $value]) {
            if (\strcasecmp($name, self::ID_HEADER) === 0) {
                $mailer->clearCustomHeaders();
                foreach ($headers as [$name, $value]) {
                    if (\strcasecmp($name, self::ID_HEADER) !== 0) {
                        $mailer->addCustomHeader($name, $value);
                    }
                }
                return;
            }
        }
    }

    /** Read both the raw filter headers and WordPress's parsed outcome headers. */
    public static function attemptId(array $mail): ?string {
        foreach ((array) ($mail['headers'] ?? []) as $name => $header) {
            if (\is_string($name) && \strcasecmp($name, self::ID_HEADER) === 0) {
                $id = \trim((string) $header);
                return \wp_is_uuid($id, 4) ? $id : null;
            }
            if (\preg_match('/^' . self::ID_HEADER . ':[ \t]*([a-f0-9-]+)[ \t]*\r?$/im', (string) $header, $match)
                    && \wp_is_uuid($match[1], 4)) {
                return $match[1];
            }
        }
        return null;
    }

    public function observe(?bool $decision, array $mail): ?bool {
        $id = self::attemptId($mail);
        if ($decision === null && $id !== null) {
            $this->attempts[$id] = self::recipients($mail);
            if (\count($this->attempts) > self::LIMIT) {
                \array_shift($this->attempts);
            }
        }
        return $decision;
    }

    public function accepted(array $mail): void {
        $recipients = $this->takeRecipients($mail);
        $mailer = $GLOBALS['phpmailer'] ?? null;
        if ($mailer instanceof \PHPMailer\PHPMailer\PHPMailer) {
            $recipients = [
                'To' => \array_column($mailer->getToAddresses(), 0),
                'CC' => \array_column($mailer->getCcAddresses(), 0),
                'BCC' => \array_column($mailer->getBccAddresses(), 0),
            ];
        }
        $this->record('accepted', 'The mailer completed the send.', $recipients, self::attemptId($mail));
    }

    public function failed(\WP_Error $error): void {
        $message = \wp_strip_all_tags($error->get_error_message(), true);
        $message = \preg_replace('/[\w.!#$%&\'*+\/=?^_`{|}~-]+@[^\s<>;,]+/u', '[address]', $message) ?? '';
        $details = $message === '' ? 'WordPress reported a mailer error.' : \wp_html_excerpt($message, 240, '…');
        $mail = $error->get_error_data();
        $mail = \is_array($mail) ? $mail : [];
        $this->record('failed', $details, $this->takeRecipients($mail), self::attemptId($mail));
    }

    public function blocked(array $recipients, ?string $id): void {
        $this->record('blocked', 'No allowed recipients or redirect address.', $recipients, $id);
    }

    /** @return array{To:list<string>,CC:list<string>,BCC:list<string>} */
    public static function recipients(array $mail): array {
        $roles = ['To' => (array) ($mail['to'] ?? []), 'CC' => [], 'BCC' => []];
        foreach ((array) ($mail['headers'] ?? []) as $header) {
            $header = \preg_replace('/(?:\r\n|\r|\n)[ \t]+(?![ \t]*(?:to|cc|bcc)\s*:)/i', ' ', (string) $header);
            foreach (\preg_split('/\r\n|\r|\n/', $header) as $line) {
                if (\preg_match('/^[ \t]*(to|cc|bcc)\s*:\s*(.+)$/i', $line, $match)) {
                    $role = \strtolower($match[1]) === 'to' ? 'To' : \strtoupper($match[1]);
                    $roles[$role][] = $match[2];
                }
            }
        }
        foreach ($roles as $role => $lists) {
            $roles[$role] = [];
            foreach ($lists as $list) {
                foreach (\str_getcsv((string) $list, ',', '"', '') as $recipient) {
                    $recipient = \trim((string) $recipient);
                    if (\preg_match('/<([^<>]+)>$/', $recipient, $match)) {
                        $recipient = \trim($match[1]);
                    }
                    if ($recipient !== '') {
                        $roles[$role][] = $recipient;
                    }
                }
            }
        }
        return $roles;
    }

    private function takeRecipients(array $mail): array {
        $id = self::attemptId($mail);
        $recipients = $this->attempts[$id] ?? self::recipients($mail);
        unset($this->attempts[$id]);
        return $recipients;
    }

    /** @return list<array{time:string,outcome:string,details:string,activity_id:?string,recipients:array<string,list<string>>}> */
    public function recent(string $outcome): array {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SUFFIX;
        if (!$this->ensureTable($table)) {
            return [];
        }
        $where = isset(self::OUTCOMES[$outcome]) ? $wpdb->prepare('WHERE outcome = %s', $outcome) : '';
        $rows = [];
        foreach ($wpdb->get_results("SELECT recorded_at, outcome, details, recipients, joup_email_director_activity_id FROM `$table` $where ORDER BY id DESC LIMIT " . self::LIMIT) ?? [] as $entry) {
            $recipients = \json_decode($entry->recipients ?? '', true);
            $rows[] = [
                'time' => \get_date_from_gmt($entry->recorded_at, 'Y-m-d H:i:s'),
                'outcome' => self::OUTCOMES[$entry->outcome],
                'details' => $entry->details,
                'activity_id' => $entry->joup_email_director_activity_id,
                'recipients' => \is_array($recipients) ? $recipients : [],
            ];
        }
        return $rows;
    }

    private function record(string $outcome, string $details, array $recipients, ?string $id): void {
        $this->pending[] = [
            'recorded_at' => \gmdate('Y-m-d H:i:s'),
            'outcome' => $outcome,
            'details' => $details,
            'recipients' => $recipients,
            'joup_email_director_activity_id' => $id,
        ];
        if (\count($this->pending) > self::LIMIT) {
            \array_shift($this->pending);
        }
    }

    /** Persist activity after mail callers have received their results. */
    public function flush(): void {
        if ($this->pending === []) {
            return;
        }
        $pending = $this->pending;
        $this->pending = [];

        try {
            $this->writePending($pending);
        } catch (\Throwable $error) {
            // Activity is best effort and must never propagate a storage error.
        }
    }

    private function writePending(array $pending): void {
        global $wpdb;
        $previous = $wpdb->suppress_errors(true);
        try {
            $table = $wpdb->prefix . self::TABLE_SUFFIX;
            if (!$this->ensureTable($table)) {
                return;
            }
            $inserted = false;
            foreach ($pending as $event) {
                $event['recipients'] = \wp_json_encode($event['recipients']) ?: null;
                if ($wpdb->insert($table, $event, ['%s', '%s', '%s', '%s', '%s'])) {
                    $inserted = true;
                }
            }
            if ($inserted) {
                $this->prune($table);
            }
        } finally {
            $wpdb->suppress_errors($previous);
        }
    }

    private function ensureTable(string $table): bool {
        global $wpdb;
        $version = (int) \get_option(self::SCHEMA_OPTION);
        if ($version >= self::SCHEMA_VERSION) {
            return true;
        }
        $collation = $wpdb->get_charset_collate();
        if ($wpdb->query("CREATE TABLE IF NOT EXISTS `$table` (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            recorded_at datetime NOT NULL,
            outcome varchar(12) NOT NULL,
            details text NOT NULL,
            recipients longtext NULL,
            legacy_post_id bigint unsigned NULL,
            joup_email_director_activity_id char(36) NULL,
            PRIMARY KEY (id),
            KEY outcome_id (outcome, id),
            UNIQUE KEY legacy_post_id (legacy_post_id),
            UNIQUE KEY joup_email_director_activity_id (joup_email_director_activity_id)
        ) $collation") === false) {
            return false;
        }
        $column = $wpdb->get_var("SHOW COLUMNS FROM `$table` WHERE Field = 'joup_email_director_activity_id'");
        if ($column === null && $wpdb->query("ALTER TABLE `$table`
            ADD COLUMN joup_email_director_activity_id char(36) NULL,
            ADD UNIQUE KEY joup_email_director_activity_id (joup_email_director_activity_id)") === false) {
            return false;
        }
        $posts = $wpdb->posts;
        if ($version < 1 && $wpdb->query("INSERT IGNORE INTO `$table` (recorded_at, outcome, details, legacy_post_id)
            SELECT post_date_gmt, post_title, post_content, ID
            FROM (
                SELECT ID, post_date_gmt, post_title, post_content FROM `$posts`
                WHERE post_type = 'joup_mail_activity' AND post_status = 'private'
                  AND post_title IN ('accepted', 'failed', 'blocked')
                ORDER BY ID DESC LIMIT " . self::LIMIT . "
            ) AS legacy ORDER BY ID ASC") === false) {
            return false;
        }
        $this->prune($table);
        \update_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION, false);
        return true;
    }

    private function prune(string $table): void {
        global $wpdb;
        $cutoff = (int) $wpdb->get_var("SELECT id FROM `$table` ORDER BY id DESC LIMIT 1 OFFSET " . (self::LIMIT - 1));
        if ($cutoff > 0) {
            $wpdb->query($wpdb->prepare("DELETE FROM `$table` WHERE id < %d", $cutoff));
        }
    }
}
