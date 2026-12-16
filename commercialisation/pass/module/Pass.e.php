<?php
namespace pass;

class Pass extends PassElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'structure' => \structure\StructureElement::getSelection(),
			'offer' => Offer::getSelection(),
			'customer' => \selling\CustomerElement::getSelection(),
			'sale' => ['structure', 'document', 'deliveredAt', 'priceIncludingVat', 'paymentStatus', 'invoice' => ['number', 'paymentStatus', 'date']],
		];

	}

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canSelling();

	}

	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	// Le client de l'abonnement, connecté, comme le client d'une vente (`\selling\Sale::canCustomer()`)
	public function canCustomer(): bool {

		$this->expects(['customer' => ['user']]);

		$eUserOnline = \user\ConnectionLib::getOnline();

		return (
			$eUserOnline->notEmpty() and
			$this['customer']['user']->notEmpty() and
			$this['customer']['user']->is($eUserOnline)
		);

	}

	/**
	 * Enregistrer une carte pour le débit des échéances, lu par `PassLib::fillCard()` puis relu sous le verrou de
	 * l'abonnement à l'enregistrement : un abonnement en cours réglé par échéances, dont une reste à venir et non
	 * réglée, sur une structure dont la connexion débite une carte enregistrée. Ni pendant un débit, qui doit se
	 * reprendre avec la même carte, ni tant que le retrait d'une carte précédente attend chez le prestataire.
	 */
	public function acceptCard(): bool {

		$this->expects(['structure', 'status', 'cardExternalId', 'cardStoppedAt', 'offer' => ['paymentMode'], 'cPaymentCard', 'cardProcessing', 'cardUnlinked']);

		return (
			PassSetting::isActive($this['structure']) and
			$this['status'] === Pass::ACTIVE and
			$this['offer']->isWallet() === FALSE and
			$this['cPaymentCard']->notEmpty() and
			$this['cardProcessing'] === FALSE and
			$this['cardUnlinked'] === FALSE and
			$this->hasCardStopping() === FALSE
		);

	}

	public function assertCard(): bool {
		return ($this->acceptCard() and $this->canCustomer());
	}

	// Une carte est enregistrée et débite les échéances
	public function hasCard(): bool {

		$this->expects(['cardExternalId', 'cardStoppedAt']);

		return (
			$this['cardExternalId'] !== NULL and
			$this['cardStoppedAt'] === NULL
		);

	}

	// Demander sa carte au client : l'abonnement pourrait l'enregistrer, et n'en a pas ; le client a un compte, sans
	// lequel la page de la carte le refuse (`canCustomer()`)
	public function acceptRequestCard(): bool {

		$this->expects(['customer' => ['user']]);

		return (
			$this->acceptCard() and
			$this->hasCard() === FALSE and
			$this['customer']['user']->notEmpty()
		);

	}

	// Une carte est retirée, et son retrait chez le prestataire attend encore
	public function hasCardStopping(): bool {

		$this->expects(['cardExternalId', 'cardStoppedAt']);

		return (
			$this['cardExternalId'] !== NULL and
			$this['cardStoppedAt'] !== NULL
		);

	}

	/**
	 * Retirer la carte : seulement qu'elle soit posée. Ni un débit en cours, ni un abonnement clos ou résilié, ni une
	 * connexion perdue n'empêchent le client de retirer son accord (code monétaire et financier, art. L133-7).
	 */
	public function acceptStopCard(): bool {
		return $this->hasCard();
	}

	public function assertStopCard(): bool {
		return ($this->acceptStopCard() and $this->canWrite());
	}

	// La souscription est réglée quand sa vente l'est : sans mode noté à l'ajout, elle reste à régler.
	public function isPaid(): bool {

		$this->expects(['sale' => ['paymentStatus']]);
		return in_array($this['sale']['paymentStatus'], [\selling\Sale::PAID, \selling\Sale::OVERPAID], TRUE);

	}

	/**
	 * La pastille « Reste dû » de la console sans filtre : l'abonnement n'est pas soldé, échéances à venir comprises
	 * (décidé le 2026-12-08). Le filtre « Reste dû » et son total ne comptent que l'échu (`owed`, `PaymentLib::fillLate()`).
	 */
	public function isUnsettled(): bool {

		$this->expects(['isSettled']);
		return ($this['isSettled'] === FALSE);

	}

	// Ce que l'abonnement doit encore, lu comme sur la fiche (`PaymentLib::fillSettled()`)
	public function getSettledRemaining(): float {

		$this->expects(['settledPaid', 'settledDue']);

		return max(0.0, round($this['settledDue'] - $this['settledPaid'], 2));

	}

	// La prochaine livraison à faire est d'une date passée
	public function isNextLate(): bool {

		$this->expects(['next']);

		return (
			$this['next'] !== NULL and
			DeliveryLib::isLate($this['next'])
		);

	}

	public function acceptCreate(): bool {

		$this->expects(['offer']);
		return $this['offer']->acceptSubscribe();

	}

	/**
	 * L'abonnement court tant qu'il lui reste plus d'une livraison à faire, ou qu'aucune n'est faite : un client n'a
	 * qu'un abonnement en cours par offre, et le carnet suivant se prend quand il ne reste que la dernière livraison.
	 */
	public function isRunning(): bool {

		$this->expects(['status', 'planned', 'done']);

		return (
			$this['status'] === Pass::ACTIVE and
			($this['planned'] > 1 or $this['done'] === 0)
		);

	}

	/**
	 * L'abonnement que celui-ci renouvelle, posé par les panneaux d'ajout avant `build()` après son bornage. Vide hors
	 * d'un renouvellement : la souscription se construit aussi ailleurs (groupe, tests), sans rien savoir de lui.
	 */
	public function getFrom(): Pass {
		return $this['from'] ?? new Pass();
	}

	// Le carnet suivant, sur la fiche du plus récent abonnement du client à l'offre (`PassLib::fillRenew()`), s'il n'est
	// pas résilié, et pour un client resté particulier : la souscription refuserait le pro (étape `private`)
	public function acceptRenew(): bool {

		$this->expects(['status', 'canceledAt', 'planned', 'done', 'renewed', 'renewStarts', 'offer' => ['type'], 'customer' => ['type']]);

		return (
			in_array($this['status'], [Pass::ACTIVE, Pass::CLOSED], TRUE) and
			$this['canceledAt'] === NULL and
			$this['customer']->isPrivate() and
			$this->isRunning() === FALSE and
			$this['renewed'] === FALSE and
			$this['offer']->acceptSubscribe() and
			($this['offer']->isCount() or $this['renewStarts'] !== [])
		);

	}

	// Une facture manque à la souscription réglée (`PassLib::fillInvoiceMissing()`)
	public function acceptInvoice(): bool {

		$this->expects(['invoiceMissing']);
		return $this['invoiceMissing'];

	}

	/**
	 * « Résilier » : l'abonnement a encore des livraisons à faire, et n'est pas déjà résilié à sa dernière livraison
	 * prise. Les états se relisent sous le verrou de l'abonnement (`PassLib::cancel()`).
	 */
	public function acceptCancel(): bool {

		$this->expects(['status', 'planned', 'canceledAt']);

		return (
			in_array($this['status'], [Pass::ACTIVE, Pass::CLOSED], TRUE) and
			$this['canceledAt'] === NULL and
			$this['planned'] > 0
		);

	}

	public function assertCancel(): bool {
		return ($this->acceptCancel() and $this->canWrite());
	}

	/**
	 * L'e-mail de cagnotte basse part une fois, puis un crédit de la cagnotte le réarme : il repart quand le dernier
	 * crédit est postérieur au dernier envoi (`\pass\PaymentLib::emailWalletLowByStructure()`).
	 */
	public function acceptWalletEmail(): bool {

		$this->expects(['walletEmailedAt', 'offer' => ['paymentMode'], 'customer' => ['walletLastCreditAt']]);

		if($this['offer']->isWallet() === FALSE) {
			return FALSE;
		}

		return (
			$this['walletEmailedAt'] === NULL or
			(
				$this['customer']['walletLastCreditAt'] !== NULL and
				$this['customer']['walletLastCreditAt'] > $this['walletEmailedAt']
			)
		);

	}

	// « Annuler un règlement » : un acompte noté sur la souscription s'annule encore (`PassLib::fillDepositsToCancel()`),
	// relu sous les verrous par `PassLib::cancelPayment()`
	public function acceptCancelPayment(): bool {

		$this->expects(['cInvoiceDepositCancel']);

		return $this['cInvoiceDepositCancel']->notEmpty();

	}

	public function assertCancelPayment(): bool {
		return ($this->acceptCancelPayment() and $this->canWrite());
	}

	// « Noter le remboursement » du trop-perçu, résilié ou en cours (`PaymentLib::getOverpaid()`)
	public function acceptRefund(): bool {

		$this->expects(['overpaid']);

		return ($this['overpaid'] > 0.0);

	}

	public function assertRefund(): bool {
		return ($this->acceptRefund() and $this->canWrite());
	}

	public static function properties(\PropertyList $l): void {

		$l->property('customer')
			->addAfterCheck('owned', function(\selling\Customer $eCustomer): bool {

				$this->expects(['structure']);

				$eCustomer = \selling\CustomerLib::getById($eCustomer['id'], ['structure', 'status', 'mergedTo']);

				return (
					$eCustomer->notEmpty() and
					$eCustomer['structure']->is($this['structure']) and
					$eCustomer['status'] === \selling\Customer::ACTIVE and
					$eCustomer['mergedTo']->empty()
				);

			})
			// Le prix d'une offre est celui des particuliers, TTC : une vente à un client professionnel le lirait HT
			->addAfterCheck('private', function(\selling\Customer $eCustomer): bool {

				return \selling\CustomerLib::getById($eCustomer['id'], ['type'])->isPrivate();

			})
			// Réglé par la cagnotte, l'abonnement active celle du client qui n'en a pas (`PassLib::subscribe()`), et un point
			// de vente n'en a pas (`\selling\Customer::acceptHasWallet()`)
			->addAfterCheck('wallet', function(\selling\Customer $eCustomer): bool {

				$this->expects(['offer' => ['paymentMode']]);

				return (
					$this['offer']->isWallet() === FALSE or
					\selling\CustomerLib::getById($eCustomer['id'], ['type', 'destination'])->acceptHasWallet()
				);

			})
			->addAfterCheck('duplicate', function(\selling\Customer $eCustomer): bool {

				$this->expects(['offer']);
				return (PassLib::countRunningByCustomer($this['offer'], $eCustomer) === 0);

			})
			// Le renouvellement d'un abonnement (`from`) garde son client
			->addAfterCheck('renewed', function(\selling\Customer $eCustomer): bool {

				$ePassFrom = $this->getFrom();
				return ($ePassFrom->empty() or $eCustomer->is($ePassFrom['customer']));

			});

		// La première livraison est une des dates que l'offre propose à partir d'aujourd'hui, après la dernière livraison
		// de l'abonnement renouvelé (`from`, `PassLib::fillRenew()`).
		$l->property('startAt')
			->addAfterCheck('offered', function(?string $startAt): bool {

				$this->expects(['offer']);

				$ePassFrom = $this->getFrom();

				if($this['offer']->isCount()) {
					return ($startAt === NULL);
				}

				return (
					$startAt !== NULL and
					OfferLib::getDates($this['offer'], $startAt) !== [] and
					in_array($startAt, OfferLib::getStarts($this['offer'], $ePassFrom->empty() ? NULL : $ePassFrom['lastDate']), TRUE)
				);

			});

		// Seule une offre à liste de dates laisse changer le prix, proposé au prorata des dates restantes.
		$l->property('price')
			->addAfterCheck('fixed', function(?float $price): bool {

				$this->expects(['offer']);
				return ($this['offer']->isList() or $price === $this['offer']['price']);

			})
			// Une souscription à 0 € n'aurait rien à facturer ni à répartir sur ses livraisons
			->addAfterCheck('empty', fn(?float $price): bool => ($price > 0.0));

	}

}
?>
