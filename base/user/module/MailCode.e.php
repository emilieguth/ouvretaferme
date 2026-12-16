<?php
namespace user;

class MailCode extends MailCodeElement {

	// Un code ne se lit que par le compte qui l'a reçu
	public function canRead(): bool {

		$this->expects(['user']);

		return $this['user']->is(ConnectionLib::getOnline());

	}

}
?>
