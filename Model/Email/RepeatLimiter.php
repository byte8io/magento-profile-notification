<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\ProfileNotification\Model\Email;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Byte8\ProfileNotification\Api\Data\NotificationInterface;
use Byte8\ProfileNotification\Model\ResourceModel\EmailLog as EmailLogResource;

/**
 * Limits how often the same error appears in batch summary emails.
 *
 * Each notification is reduced to a fingerprint (profile, severity, entity ID and
 * the title with numbers stripped). An error is emailed when first seen, then
 * again at most every "repeat interval" hours, up to "max emails per error" in
 * total. An error not seen for "reset after" days counts as new when it returns.
 * Every decision is recorded in byte8_profile_notification_email_log.
 */
class RepeatLimiter
{
    private const XML_PATH_MAX_EMAILS = 'byte8_profile_notification/email/max_emails_per_error';
    private const XML_PATH_REPEAT_HOURS = 'byte8_profile_notification/email/repeat_interval_hours';
    private const XML_PATH_RESET_DAYS = 'byte8_profile_notification/email/reset_after_days';

    public function __construct(
        private readonly EmailLogResource $emailLogResource,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Whether a per-error email limit is configured (0 = unlimited).
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return (int) $this->getConfig(self::XML_PATH_MAX_EMAILS) > 0;
    }

    /**
     * Split notifications into those to email now and those held back.
     *
     * Updates the "seen" columns of the email log. Call markSent() with the
     * returned fingerprints once the email has actually gone out.
     *
     * @param NotificationInterface[] $notifications
     * @return array{send: NotificationInterface[], fingerprints: string[], suppressed: int}
     */
    public function filter(array $notifications): array
    {
        $now = date('Y-m-d H:i:s');
        $nowTs = strtotime($now);
        $maxEmails = max(0, (int) $this->getConfig(self::XML_PATH_MAX_EMAILS));
        $repeatSeconds = max(0, (int) $this->getConfig(self::XML_PATH_REPEAT_HOURS)) * 3600;
        $resetSeconds = max(0, (int) $this->getConfig(self::XML_PATH_RESET_DAYS)) * 86400;

        $groups = $this->groupByFingerprint($this->dropCoveredGenericErrors($notifications));
        $existing = $this->emailLogResource->getByFingerprints(array_keys($groups));

        $send = [];
        $dueFingerprints = [];
        $suppressed = 0;

        foreach ($groups as $fingerprint => $items) {
            /** @var NotificationInterface $latest */
            $latest = end($items);
            $row = $existing[$fingerprint] ?? null;
            $sendCount = (int) ($row['send_count'] ?? 0);
            $lastSentAt = $row['last_sent_at'] ?? null;

            // Quiet long enough: treat as a new error.
            $lastSeenAt = $row['last_seen_at'] ?? null;
            if ($row && $resetSeconds > 0 && $lastSeenAt && strtotime($lastSeenAt) < $nowTs - $resetSeconds) {
                $sendCount = 0;
                $lastSentAt = null;
            }

            $isDue = match (true) {
                $row && (bool) $row['is_muted'] => false,
                $sendCount === 0 => true,
                $maxEmails > 0 && $sendCount >= $maxEmails => false,
                $lastSentAt && strtotime($lastSentAt) > $nowTs - $repeatSeconds => false,
                default => true,
            };

            $data = [
                'fingerprint' => $fingerprint,
                'profile_id' => $latest->getProfileId() ?: null,
                'severity' => (string) $latest->getSeverity(),
                'entity_id' => $latest->getEntityId() ?: null,
                'title' => mb_substr((string) $latest->getTitle(), 0, 255),
                'occurrences' => (int) ($row['occurrences'] ?? 0) + count($items),
                'send_count' => $sendCount,
                'first_seen_at' => $row['first_seen_at'] ?? $now,
                'last_seen_at' => $now,
            ];
            if ($row && $sendCount === 0) {
                $data['first_sent_at'] = null;
                $data['last_sent_at'] = null;
            }
            $this->emailLogResource->saveRow($data);

            if ($isDue) {
                array_push($send, ...$items);
                $dueFingerprints[] = $fingerprint;
            } else {
                $suppressed++;
            }
        }

        return ['send' => $send, 'fingerprints' => $dueFingerprints, 'suppressed' => $suppressed];
    }

    /**
     * Record that an email went out for these fingerprints.
     *
     * @param string[] $fingerprints
     * @return void
     */
    public function markSent(array $fingerprints): void
    {
        $this->emailLogResource->markSent($fingerprints, date('Y-m-d H:i:s'));
    }

    /**
     * Fingerprint of a notification.
     *
     * @param NotificationInterface $notification
     * @return string
     */
    public function getFingerprint(NotificationInterface $notification): string
    {
        return sha1(implode('|', [
            (int) $notification->getProfileId(),
            (string) $notification->getSeverity(),
            (string) $notification->getEntityId(),
            $this->normaliseTitle((string) $notification->getTitle()),
        ]));
    }

    /**
     * @param NotificationInterface[] $notifications
     * @return array<string, NotificationInterface[]>
     */
    private function groupByFingerprint(array $notifications): array
    {
        $groups = [];
        foreach ($notifications as $notification) {
            $groups[$this->getFingerprint($notification)][] = $notification;
        }

        return $groups;
    }

    /**
     * Drop entity-less notifications whose message is already part of an
     * entity-specific one from the same profile in this batch, e.g.
     * "Unable to process the PayPal transaction…" next to
     * "Import failed (PM:228442): Unable to process the PayPal transaction…".
     *
     * @param NotificationInterface[] $notifications
     * @return NotificationInterface[]
     */
    private function dropCoveredGenericErrors(array $notifications): array
    {
        $specific = [];
        foreach ($notifications as $notification) {
            if ($notification->getEntityId()) {
                $specific[(int) $notification->getProfileId()][] = $this->normaliseTitle(
                    (string) $notification->getTitle()
                );
            }
        }

        return array_values(array_filter(
            $notifications,
            function (NotificationInterface $notification) use ($specific): bool {
                if ($notification->getEntityId()) {
                    return true;
                }
                $title = $this->normaliseTitle((string) $notification->getTitle());
                if ($title === '') {
                    return true;
                }
                foreach ($specific[(int) $notification->getProfileId()] ?? [] as $specificTitle) {
                    if (str_contains($specificTitle, $title)) {
                        return false;
                    }
                }
                return true;
            }
        ));
    }

    /**
     * Lower-case, numbers replaced by "#", whitespace collapsed.
     *
     * @param string $title
     * @return string
     */
    private function normaliseTitle(string $title): string
    {
        $title = mb_strtolower(trim($title));
        $title = (string) preg_replace('/\d+/', '#', $title);

        return (string) preg_replace('/\s+/', ' ', $title);
    }

    /**
     * @param string $path
     * @return mixed
     */
    private function getConfig(string $path): mixed
    {
        return $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE);
    }
}
