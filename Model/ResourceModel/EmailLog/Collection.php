<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\ProfileNotification\Model\ResourceModel\EmailLog;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Byte8\ProfileNotification\Model\EmailLog;
use Byte8\ProfileNotification\Model\ResourceModel\EmailLog as EmailLogResource;

class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'log_id';

    /**
     * @inheritdoc
     */
    protected function _construct()
    {
        $this->_init(EmailLog::class, EmailLogResource::class);
    }
}
