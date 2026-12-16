<?php
namespace proof;

class QueueObserverLib {

	public static function getConsumers(): array {

		return [
			ReadLib::TREAT => fn(\queue\Task $eTask) => ReadLib::treatByTask($eTask),
			MatchLib::TREAT => fn(\queue\Task $eTask) => MatchLib::treatByTask($eTask),
			MatchLib::THIRD_PARTIES => fn(\queue\Task $eTask) => MatchLib::matchCreatedThirdPartiesByTask($eTask),
			BankStatementLib::TREAT => fn(\queue\Task $eTask) => BankStatementLib::treatByTask($eTask),
		];

	}

}
?>
