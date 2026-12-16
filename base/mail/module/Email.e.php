<?php
namespace mail;

class Email extends EmailElement {

	/**
	 * ERROR_SPAM n'en est pas : le destinataire a reçu l'e-mail avant de le signaler comme indésirable.
	 */
	public function isBlocked(): bool {
		return in_array($this['status'], [Email::ERROR_BLOCKED, Email::ERROR_BOUNCE, Email::ERROR_PROVIDER, Email::ERROR_INVALID]);
	}

	/**
	 * Un e-mail adressé à un client ou parti d'une campagne se lit par qui vend. Les autres envois gardés
	 * avec la structure (télédéclaration, invitation, contact du site) se lisent par qui la gère (décidé le 2026-11-20).
	 */
	public function canRead(): bool {

		$this->expects(['structure', 'customer', 'campaign']);

		if($this['customer']->notEmpty() or $this['campaign']->notEmpty()) {
			return $this['structure']->canSelling();
		}

		return $this['structure']->canManage();

	}

	public function canWrite(): bool {

		$this->expects(['structure']);

		return $this['structure']->canWriteSelling();

	}

}
?>