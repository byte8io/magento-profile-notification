<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\ProfileNotification\Controller\Adminhtml\EmailLog;

class MassMute extends AbstractMassUpdate
{
    /**
     * @inheritdoc
     */
    protected function getUpdateData(): array
    {
        return ['is_muted' => 1];
    }

    /**
     * @inheritdoc
     */
    protected function getSuccessMessage(): string
    {
        return 'A total of %1 error(s) will no longer be emailed.';
    }
}
