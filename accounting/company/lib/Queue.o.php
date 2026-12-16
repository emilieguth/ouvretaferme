<?php
namespace company;

class QueueObserverLib {

	public static function getConsumers(): array {

		return [
			DictionaryItemLib::CLASSIFY => fn(\queue\Task $eTask) => DictionaryItemLib::classifyByTask($eTask),
		];

	}

}
?>
