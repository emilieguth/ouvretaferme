<?php
namespace loan;

class QueueObserverLib {

	public static function getConsumers(): array {

		return [
			ReadLib::TREAT => fn(\queue\Task $eTask) => ReadLib::treatByTask($eTask),
		];

	}

}
?>
