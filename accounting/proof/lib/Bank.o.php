<?php
namespace proof;

class BankObserverLib {

	public static function cashflowImported(\structure\Structure $eStructure, \Collection $cCashflow): void {

		MatchLib::push($eStructure);

	}

}
?>
