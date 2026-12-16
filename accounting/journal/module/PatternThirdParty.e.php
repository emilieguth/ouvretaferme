<?php
namespace journal;

class PatternThirdParty extends PatternThirdPartyElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

}
?>