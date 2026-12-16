<?php
namespace bank;

class QueueObserverLib {

	public static function getConsumers(): array {

		return [
			StatementReadLib::TREAT => fn(\queue\Task $eTask) => StatementReadLib::treatByTask($eTask),
		];

	}

}
?>
