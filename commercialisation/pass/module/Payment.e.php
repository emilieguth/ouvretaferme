<?php
namespace pass;

class Payment extends PaymentElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'structure' => \structure\StructureElement::getSelection(),
		];

	}

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canSelling();

	}

	// Relancer une échéance écrit sur l'abonnement de l'abonné, comme le résilier
	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	/**
	 * Le débit de l'échéance par la carte de l'abonnement, lu sous le verrou de l'abonnement (`PaymentLib::lockCard()`) :
	 * pas encore tenté, due ce matin et après l'accord du client, non réglée, sans e-mail parti qui dirait de la régler
	 * autrement, les précédentes réglées, sans lien de
	 * paiement actif sur la vente, que le client paierait aussi, et sur un abonnement réglé par échéances, en cours ou
	 * clos, dont la carte n'est pas retirée. Une sélection faite avant un retrait ne passe donc pas.
	 */
	public function acceptCardDebit(): bool {

		$this->expects([
			'card', 'paid', 'dueAt', 'emailedAt', 'previousPaid', 'cardAmount', 'saleLinked',
			'pass' => ['status', 'cardExternalId', 'cardConsentAt', 'cardStoppedAt', 'offer' => ['paymentMode']]
		]);

		$ePass = $this['pass'];

		return (
			$this['card'] === NULL and
			$this['emailedAt'] === NULL and
			$this['paid'] === FALSE and
			$this['previousPaid'] and
			$this['cardAmount'] > 0.0 and
			$this['saleLinked'] === FALSE and
			$this['dueAt'] <= \Clock::date() and
			in_array($ePass['status'], [Pass::ACTIVE, Pass::CLOSED], TRUE) and
			$ePass['offer']->isWallet() === FALSE and
			$ePass['cardExternalId'] !== NULL and
			$ePass['cardStoppedAt'] === NULL and
			$this['dueAt'] >= substr($ePass['cardConsentAt'], 0, 10)
		);

	}

	/**
	 * La carte enregistrée sur l'abonnement débitera l'échéance, au jour que `PassLib::fillCard()` lui a donné. Ce jour
	 * se calcule aussi sans carte, pour la page où le client en enregistre une (`SubscribeUi::getCardPayments()`) : la
	 * carte se lit donc ici.
	 */
	public function isCardDebitPlanned(): bool {

		$this->expects(['cardDebitAt', 'pass' => ['cardExternalId', 'cardStoppedAt']]);

		return (
			$this['cardDebitAt'] !== NULL and
			$this['pass']->hasCard()
		);

	}

	/**
	 * L'accord du client vaut pour les montants qu'il a vus : tant qu'une carte est enregistrée sur l'abonnement, une
	 * échéance ne monte pas et aucune ne s'ajoute (code monétaire et financier, art. L133-25). Une baisse passe, le débit ne dépassant jamais
	 * l'échéance.
	 */
	public function acceptUpdateAmount(): bool {

		$this->expects(['amount', 'amountBefore', 'pass' => ['cardExternalId', 'cardStoppedAt']]);

		return (
			$this['pass']['cardExternalId'] === NULL or
			$this['pass']['cardStoppedAt'] !== NULL or
			$this['amount'] <= $this['amountBefore']
		);

	}

	/**
	 * Relancer l'échéance, quand elle attend une relance et que la carte du client ne la prendra pas
	 * (`isCardDebitPlanned()`) : une relance lui dirait de régler une échéance que la carte débite ensuite.
	 */
	public function acceptRemind(): bool {

		return (
			$this->isCardDebitPlanned() === FALSE and
			$this->getPendingReminder() !== NULL
		);

	}

	/**
	 * La relance qu'attend l'échéance, `\selling\Invoice::REMINDER_FIRST` ou `REMINDER_SECOND`, ou `NULL`, sur la règle
	 * des relances de facture (`\selling\Invoice::getPendingReminder()`) : la 1re dès le lendemain de l'échéance, la 2e
	 * quand le délai des réglages des ventes est passé depuis la 1re, jamais si ce délai est vide. Lue sur une échéance
	 * passée par `PaymentLib::fill()`, qui dit si elle est réglée et lui donne son abonnement.
	 */
	public function getPendingReminder(): ?string {

		$this->expects(['paid', 'dueAt', 'remindedAt', 'secondRemindedAt', 'pass' => ['status', 'structure']]);

		if(
			$this['paid'] or
			$this['dueAt'] >= \Clock::date() or
			$this['pass']['status'] === Pass::CANCELED
		) {
			return NULL;
		}

		if($this['remindedAt'] === NULL) {
			return \selling\Invoice::REMINDER_FIRST;
		}

		$days = $this['pass']['structure']->conf(\selling\Configuration::class)['invoiceSecondReminderDays'];

		if(
			$days !== NULL and
			$this['secondRemindedAt'] === NULL and
			$this['remindedAt'] <= \selling\InvoiceLib::getSecondReminderDay($days)
		) {
			return \selling\Invoice::REMINDER_SECOND;
		}

		return NULL;

	}

}
?>
