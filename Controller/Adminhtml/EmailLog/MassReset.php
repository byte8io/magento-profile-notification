<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\ProfileNotification\Controller\Adminhtml\EmailLog;

class MassReset extends AbstractMassUpdate
{
    /**
     * @inheritdoc
     */
    protected function getUpdateData(): array
    {
        return ['send_count' => 0, 'first_sent_at' => null, 'last_sent_at' => null];
    }

    /**
     * @inheritdoc
     */
    protected function getSuccessMessage(): string
    {
        return 'A total of %1 error(s) will be emailed again as new.';
    }
}
