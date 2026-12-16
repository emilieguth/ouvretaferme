<?php
namespace preaccounting;

class QueueObserverLib {

	public static function getConsumers(): array {

		return [
			SuggestionLib::RECONCILIATE => fn(\queue\Task $eTask) => SuggestionLib::calculateByTask($eTask)
		];

	}

}
?>
