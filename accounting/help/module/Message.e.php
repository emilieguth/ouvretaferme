<?php
namespace help;

class Message extends MessageElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function isDraft(): bool {

		$this->expects(['sentAt']);

		return ($this['sentAt'] === NULL);

	}

	public function acceptUpdate(): bool {

		$this->expects(['side']);

		return ($this['side'] === Message::TEAM and $this->isDraft());

	}

	public function acceptDelete(): bool {
		return $this->acceptUpdate();
	}

}
?>