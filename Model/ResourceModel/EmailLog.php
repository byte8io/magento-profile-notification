<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\ProfileNotification\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * Email log resource: one row per error fingerprint.
 */
class EmailLog extends AbstractDb
{
    /**
     * @inheritdoc
     */
    protected function _construct()
    {
        $this->_init('byte8_profile_notification_email_log', 'log_id');
    }

    /**
     * Load rows for the given fingerprints, keyed by fingerprint.
     *
     * @param string[] $fingerprints
     * @return array<string, array>
     */
    public function getByFingerprints(array $fingerprints): array
    {
        if (empty($fingerprints)) {
            return [];
        }

        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('fingerprint IN (?)', array_values($fingerprints));

        $rows = [];
        foreach ($connection->fetchAll($select) as $row) {
            $rows[$row['fingerprint']] = $row;
        }

        return $rows;
    }

    /**
     * Insert or update one row.
     *
     * @param array $data Must contain 'fingerprint'.
     * @return void
     */
    public function saveRow(array $data): void
    {
        $columns = array_keys($data);
        $update = array_values(array_diff($columns, ['fingerprint', 'first_seen_at']));

        $this->getConnection()->insertOnDuplicate($this->getMainTable(), $data, $update);
    }

    /**
     * Record that an email included these fingerprints.
     *
     * @param string[] $fingerprints
     * @param string $sentAt
     * @return void
     */
    public function markSent(array $fingerprints, string $sentAt): void
    {
        if (empty($fingerprints)) {
            return;
        }

        $connection = $this->getConnection();
        $connection->update(
            $this->getMainTable(),
            [
                'send_count' => new \Zend_Db_Expr('send_count + 1'),
                'last_sent_at' => $sentAt,
                'first_sent_at' => new \Zend_Db_Expr(
                    $connection->quoteInto('IFNULL(first_sent_at, ?)', $sentAt)
                ),
            ],
            ['fingerprint IN (?)' => array_values($fingerprints)]
        );
    }

    /**
     * Update the mute flag / reset the counter for the given log IDs.
     *
     * @param int[] $logIds
     * @param array $data
     * @return int Affected rows
     */
    public function updateByIds(array $logIds, array $data): int
    {
        if (empty($logIds)) {
            return 0;
        }

        return $this->getConnection()->update(
            $this->getMainTable(),
            $data,
            ['log_id IN (?)' => array_map('intval', $logIds)]
        );
    }

    /**
     * Delete rows not seen since the cut-off (muted rows are kept).
     *
     * @param string $cutoff
     * @return int
     */
    public function deleteNotSeenSince(string $cutoff): int
    {
        return $this->getConnection()->delete(
            $this->getMainTable(),
            ['last_seen_at < ?' => $cutoff, 'is_muted = ?' => 0]
        );
    }
}
