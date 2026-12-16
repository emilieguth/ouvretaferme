<?php
namespace portability;

class QueueObserverLib {

	public static function getConsumers(): array {

		return [
			PortabilitySetting::ARCHIVE => fn(\queue\Task $eTask) => RequestLib::buildByTask($eTask),
		];

	}

}
?>
