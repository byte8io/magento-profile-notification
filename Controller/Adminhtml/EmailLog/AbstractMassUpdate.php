<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\ProfileNotification\Controller\Adminhtml\EmailLog;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Ui\Component\MassAction\Filter;
use Byte8\ProfileNotification\Model\ResourceModel\EmailLog as EmailLogResource;
use Byte8\ProfileNotification\Model\ResourceModel\EmailLog\CollectionFactory;

/**
 * Base for email log mass actions (mute, unmute, reset).
 */
abstract class AbstractMassUpdate extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Byte8_ProfileNotification::notification_email_log';

    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly CollectionFactory $collectionFactory,
        private readonly EmailLogResource $emailLogResource
    ) {
        parent::__construct($context);
    }

    /**
     * Columns to set on the selected rows.
     *
     * @return array
     */
    abstract protected function getUpdateData(): array;

    /**
     * Success message, %1 = number of rows.
     *
     * @return string
     */
    abstract protected function getSuccessMessage(): string;

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        try {
            $collection = $this->filter->getCollection($this->collectionFactory->create());
            $ids = $collection->getAllIds();
            $this->emailLogResource->updateByIds($ids, $this->getUpdateData());
            $this->messageManager->addSuccessMessage(__($this->getSuccessMessage(), count($ids)));
        } catch (\Exception $e) {
            $this->messageManager->addExceptionMessage($e, __('The email log could not be updated.'));
        }

        return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)->setPath('*/*/');
    }
}
