<?php
namespace financialYear;

class QueueObserverLib {

	public static function getConsumers(): array {

		return [
			ImportLib::TREAT => fn(\queue\Task $eTask) => ImportLib::treatByTask($eTask),
			ImportLib::ATTACH => fn(\queue\Task $eTask) => ImportLib::attachByTask($eTask),
			DocumentLib::GENERATE => fn(\queue\Task $eTask) => DocumentLib::generateByTask($eTask)
		];

	}

}
?>
