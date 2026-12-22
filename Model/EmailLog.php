<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\ProfileNotification\Model;

use Magento\Framework\Model\AbstractModel;
use Byte8\ProfileNotification\Model\ResourceModel\EmailLog as EmailLogResource;

/**
 * One row per distinct error: how often it was seen and emailed.
 */
class EmailLog extends AbstractModel
{
    /**
     * @var string
     */
    protected $_eventPrefix = 'byte8_profile_notification_email_log';

    /**
     * @inheritdoc
     */
    protected function _construct()
    {
        $this->_init(EmailLogResource::class);
    }
}
