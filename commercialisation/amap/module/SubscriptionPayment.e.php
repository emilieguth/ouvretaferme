<?php
namespace amap;

/**
 * Une échéance d'une souscription : la date à laquelle l'adhérent règle une part de son montant. Une
 * souscription réglée par la cagnotte libre n'en a pas, chaque distribution livrée se débitant d'elle.
 *
 * Le montant est écrit, et chaque geste qui fait bouger celui de la souscription le refait
 * (`SubscriptionPaymentLib::recalculateBySubscriptions()`).
 */
class SubscriptionPayment extends SubscriptionPaymentElement {

	public static function properties(\PropertyList $l): void {

		// La date de réception n'est pas une colonne de l'échéance : la feuille la poste, et
		// `SubscriptionPaymentLib::redate()` la juge et l'écrit sur le règlement de sa ligne de cagnotte.
		// Le règlement refuse aussi une date future, mais sous son propre nom (`paidAt`), qu'aucun champ
		// de la feuille ne porte : le refus se dit ici pour paraître sous le champ.
		$l->property('receivedAt')
			->addAfterCheck('future', fn(?string $receivedAt): bool => (
				// Une date mal formée passe, pour que le règlement la refuse comme telle
				\Filter::check('date', $receivedAt) === FALSE or
				$receivedAt <= \Clock::date()
			))
			->replaceSet(function(?string $receivedAt): void {
				$this['receivedAt'] = $receivedAt;
			});

	}

	/**
	 * Une échéance se lit partout où se lit l'engagement qui la porte, comme une date engagée
	 * (`SubscriptionDistribution::canRead()`) et pour la même raison : une seule règle, à un seul
	 * endroit.
	 */
	public function canRead(): bool {

		$this->expects(['subscription']);

		return $this['subscription']->canRead();

	}

	public function canWrite(): bool {

		$this->expects(['subscription']);

		return $this['subscription']->canWrite();

	}

	/**
	 * ⚠️ Épinglé et non hérité de `canWrite()`, qui s'ouvre à l'adhérent : seul le producteur dit qu'il
	 * a reçu ce que l'adhérent lui doit.
	 */
	public function canPay(): bool {

		$this->expects(['subscription' => ['contract' => ['producer' => ['producer']]]]);

		return $this['subscription']['contract']['producer']['producer']->canManage();

	}

	/**
	 * Une échéance ne se note réglée que sous l'échéancier : à la distribution ou sur facture, elle ne
	 * donne qu'une date, et c'est la vente ou la facture qui dit ce qui est réglé.
	 * Une souscription annulée qui doit encore de l'argent garde ses échéances à noter, d'où l'absence
	 * d'`acceptWrite()`. Un brouillon ne doit rien : ses échéances partent avec lui s'il est supprimé,
	 * et une échéance réglée ne doit jamais disparaître.
	 */
	public function acceptPay(): bool {

		$this->expects(['paidAt', 'subscription' => ['status', 'paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']]]);

		return (
			$this['paidAt'] === NULL and
			$this['subscription']['status'] !== Subscription::DRAFT and
			Contract::isScheduleMode(SubscriptionLib::getPaymentMode($this['subscription'])[0])
		);

	}

	/**
	 * Une note ne s'annule pas d'ici quand le règlement de sa ligne de cagnotte est repris ailleurs, par
	 * la recharge par carte qui l'a payé, le prestataire en ligne qui l'a encaissé, la banque qui le
	 * rapproche, la comptabilité qui l'a importé, un cahier de caisse ou la plateforme qui l'a reçu : le
	 * crédit qu'elle reprendrait leur laisserait dire un argent que la cagnotte ne dit plus. Ce sont les
	 * reprises qui ferment aussi la correction de sa date (`\payment\Payment::acceptUpdatePaidAt()`), le
	 * règlement d'une note étant toujours un règlement de cagnotte payé (`\payment\WalletLib::create()`).
	 * L'interrupteur de l'onglet annule d'un clic, et ne doit rien défaire de ce qu'ils tiennent.
	 */
	public function acceptUnpay(): bool {

		$this->expects(['paidAt', 'wallet', 'subscription' => ['paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']]]);

		return (
			$this['paidAt'] !== NULL and
			Contract::isScheduleMode(SubscriptionLib::getPaymentMode($this['subscription'])[0]) and
			(
				$this['wallet']->empty() or
				$this->acceptWalletUpdate()
			)
		);

	}

	/**
	 * La date de réception d'une note se corrige sur le règlement de sa ligne de cagnotte, que rien n'a
	 * repris ailleurs (`acceptUnpay()`). Une note sans ligne, écrite avant que la note crédite la
	 * cagnotte, n'a pas de règlement : elle garde le jour de son geste.
	 */
	public function acceptRedate(): bool {

		$this->expects(['paidAt', 'wallet']);

		return (
			$this['paidAt'] !== NULL and
			$this['wallet']->notEmpty() and
			$this->acceptWalletUpdate()
		);

	}

	// Une note sans ligne de cagnotte n'a rien d'autre à dire : `expects()` ne descend dans la ligne que si
	// elle existe, un élément vide ne portant aucune clé.
	private function acceptWalletUpdate(): bool {
		return $this['wallet']->expects(['payment'])['payment']->acceptUpdatePaidAt();
	}

	/**
	 * Le chèque d'une échéance se note reçu tant qu'elle se note réglée : réglée, elle ne dit plus
	 * que son règlement.
	 */
	public function acceptReceiveCheck(): bool {

		$this->expects(['checkReceivedAt']);

		return (
			$this['checkReceivedAt'] === NULL and
			$this->acceptPay()
		);

	}

	public function acceptUnreceiveCheck(): bool {

		$this->expects(['paidAt', 'checkReceivedAt']);

		return (
			$this['paidAt'] === NULL and
			$this['checkReceivedAt'] !== NULL
		);

	}

	/**
	 * Le report sert le chèque qui manque : une échéance dont le chèque est reçu se dépose à sa date, et
	 * une échéance déjà reportée s'annule avant de repartir. L'échéance suivante, qui le reçoit, se
	 * cherche au geste (`SubscriptionPaymentLib::getPostponeAt()`).
	 */
	public function acceptPostpone(): bool {

		$this->expects(['postponedFrom', 'checkReceivedAt']);

		return (
			$this['postponedFrom'] === NULL and
			$this['checkReceivedAt'] === NULL and
			$this->acceptPay()
		);

	}

	public function acceptUnpostpone(): bool {

		$this->expects(['paidAt', 'postponedFrom']);

		return (
			$this['paidAt'] === NULL and
			$this['postponedFrom'] !== NULL
		);

	}

	public function assertPay(): bool {
		return ($this->acceptPay() and $this->canPay());
	}

	public function assertReceiveCheck(): bool {
		return ($this->acceptReceiveCheck() and $this->canPay());
	}

	public function assertUnreceiveCheck(): bool {
		return ($this->acceptUnreceiveCheck() and $this->canPay());
	}

	public function assertPostpone(): bool {
		return ($this->acceptPostpone() and $this->canPay());
	}

	public function assertUnpostpone(): bool {
		return ($this->acceptUnpostpone() and $this->canPay());
	}

	public function assertUnpay(): bool {
		return ($this->acceptUnpay() and $this->canPay());
	}

	public function assertRedate(): bool {
		return ($this->acceptRedate() and $this->canPay());
	}

}
?>
