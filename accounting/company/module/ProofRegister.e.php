<?php
namespace company;

class ProofRegister extends ProofRegisterElement {

	// Le registre ne se lit que depuis l'administration de Ouvretaferme, et ne s'écrit que par la lecture
	// et la passe horaire, jamais par un geste.
	public function canRead(): bool {

		return \user\ConnectionLib::isSuper();

	}

	// Une devise que la lecture n'a pas dite est l'euro, comme sur le justificatif (`Proof::getCurrency()`)
	public function getCurrency(): string {

		$this->expects(['currency']);

		return $this['currency'] ?? 'EUR';

	}

	public function isCashMovement(): bool {

		$this->expects(['nature']);

		return \proof\Proof::isCashMovementNature($this['nature']);

	}

}
?>
