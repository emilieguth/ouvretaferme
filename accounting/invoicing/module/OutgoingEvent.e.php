<?php
namespace invoicing;

class OutgoingEvent extends OutgoingEventElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

}
?>