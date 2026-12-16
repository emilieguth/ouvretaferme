<?php
namespace taxReturn;

class Deposit extends DepositElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function acceptCreate(): bool {
		return ($this['financialYear']['endDate'] <= \Clock::date());
	}

	public function acceptUpdate(): bool {
		return ($this['withdrawnAt'] === NULL);
	}

	/**
	 * La liasse de la 2065 et de ses annexes 2033, ou celle de la 2143, part aux impôts en EDI-TDFC (TaxReturnLib::FORMS_EDI),
	 * pour un exercice terminé, une seule fois tant qu'un envoi attend sa réponse ou qu'une liasse est acceptée, et de
	 * nouveau après un refus, qui remplace le dépôt en cours (R-121). L'élément est celui que l'envoi créerait : la page y
	 * pose le dépôt en cours (`eDepositCurrent`) et l'état des envois de l'exercice
	 * (`\company\TeletransmissionLib::fillTaxReturnTransmissions()`), que l'envoi relit sous verrou.
	 */
	public function acceptSend(): bool {

		$this->expects(['form', 'eDepositCurrent', 'hasTransmissionPending', 'hasTransmissionAccepted', 'isTransmissionRejected']);

		return (
			in_array($this['form'], TaxReturnLib::FORMS_EDI, TRUE) and
			\company\TeletransmissionLib::isSendOpen() and
			$this->acceptCreate() and
			$this['hasTransmissionPending'] === FALSE and
			$this['hasTransmissionAccepted'] === FALSE and
			($this['eDepositCurrent']->empty() or $this['isTransmissionRejected'])
		);

	}

	public function assertSend(): bool {
		return $this->acceptSend() and $this->canWrite();
	}

	/**
	 * Une liasse qui attend la réponse des impôts ne revient pas au brouillon : sa réponse porterait sur une photo qui
	 * n'existe plus.
	 */
	public function acceptWithdraw(): bool {

		$this->expects(['hasTransmissionPending']);

		return (
			$this->acceptUpdate() and
			$this['hasTransmissionPending'] === FALSE
		);

	}

	public function assertWithdraw(): bool {
		return $this->acceptWithdraw() and $this->canUpdate();
	}

	public function isWithdrawn(): bool {
		return ($this['withdrawnAt'] !== NULL);
	}

	/**
	 * Le formulaire de la liasse déposée, que la sélection lit dans la photo (DepositLib::getFormSelection()).
	 * Seule la 2139 se déposait avant que la photo ne porte son formulaire : une photo qui n'en dit rien en est une.
	 */
	public function getForm(): string {

		$this->expects(['form']);

		return $this['form'] ?? \taxReturn\TaxReturnLib::FORM_2139;

	}

	public static function properties(\PropertyList $l): void {

		$l->property('depositedOn')
			->addAfterCheck('period', function(string $depositedOn): bool {
				return (
					$depositedOn >= $this['financialYear']['endDate'] and
					$depositedOn <= \Clock::date()
				);
			});

	}

}
?>
