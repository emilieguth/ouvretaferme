<?php
namespace proof;

class Email extends EmailElement {

	// Un e-mail reçu ne s'écrit que par la réception, jamais par un geste.
	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

}
?>
