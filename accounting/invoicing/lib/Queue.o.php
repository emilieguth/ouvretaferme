<?php
namespace invoicing;

class QueueObserverLib {

	public static function getConsumers(): array {

		return [
			InvoicingLib::SYNCHRONIZE => fn(\queue\Task $eTask) => InvoicingLib::synchronizeByTask($eTask),
			NotifyLib::NOTIFY => fn(\queue\Task $eTask) => NotifyLib::notifyByTask($eTask),
			OutgoingEventLib::RETRY => fn(\queue\Task $eTask) => OutgoingEventLib::retryByTask($eTask)
		];

	}

}
?>
