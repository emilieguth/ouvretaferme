<?php
namespace company;

class ProofAddress extends ProofAddressElement {

	// L'adresse se lit par ceux qui voient la comptabilité de sa structure, et ne s'écrit que par
	// `ProofAddressLib`, jamais par un geste.
	public function canRead(): bool {

		$this->expects(['structure']);

		return $this['structure']->canObserveAccounting();

	}

	public function getEmail(): string {

		$this->expects(['name', 'code']);

		return ($this['name'] === NULL ? '' : $this['name'].'-').$this['code'].'@'.\proof\ProofSetting::EMAIL_DOMAIN;

	}

	public function isExpired(): bool {

		$this->expects(['expiresAt']);

		return ($this['expiresAt'] <= \Clock::datetime());

	}

}
?>
