<?php
namespace amap;

class Membership extends MembershipElement {

	const CUSTOMIZE_RENEW = 'amap-membership-renew';

	/**
	 * Le règlement d'un adhérent dans la liste du bureau (`MembershipLib::fillPaymentForCustomers()`) :
	 * une cotisation reste à régler, l'adhésion retenue est réglée, ou elle n'a pas de cotisation à
	 * percevoir (pas de vente, montant nul, vente annulée, « Ne sera pas payée »).
	 */
	const PAYMENT_DUE = 'due';
	const PAYMENT_PAID = 'paid';
	const PAYMENT_NONE = 'none';

	public static function getSelection(): array {

		return parent::getSelection() + [
			'customer' => ['firstName', 'lastName', 'name', 'type', 'destination'],
			'method' => ['fqn', 'name'],
			'sale' => [
				'structure' => \structure\StructureElement::getSelection(),
				'profile', 'preparationStatus', 'secured', 'closed', 'imported', 'invoice', 'priceIncludingVat', 'paymentStatus', 'paymentAmount', 'paidAt',
				'cPayment' => \payment\PaymentTransactionLib::delegateBySale()
			]
		];

	}

	public function canRead(): bool {

		$this->expects(['amap']);
		return $this['amap']->canManage();

	}

	/** Le produit laisse NULL sur une vente sans règlement (`PaymentTransactionLib::recalculate()`) : elle reste due. */
	public function getSalePaymentStatus(): string {

		$this->expects(['sale' => ['paymentStatus']]);

		return $this['sale']['paymentStatus'] ?? \selling\Sale::NOT_PAID;

	}

	/**
	 * Une adhésion qui n'a pas commencé : valide avant sa date de début. Elle court à cette date sans
	 * que rien ne l'écrive, la période faisant foi.
	 */
	public function isUpcoming(): bool {

		$this->expects(['status', 'startAt']);

		return (
			$this['status'] === Membership::VALID and
			$this['startAt'] > \Clock::date()
		);

	}

	/**
	 * Une adhésion échue : expirée, ou valide après sa fin, la nuit qui la passe expirée
	 * (`MembershipLib::expire()`) n'étant pas encore venue.
	 */
	public function isEnded(): bool {

		$this->expects(['status', 'endAt']);

		return (
			$this['status'] === Membership::EXPIRED or
			$this['endAt'] < \Clock::date()
		);

	}

	/** Une AMAP fermée n'enregistre plus d'adhésion : adhérer est un engagement nouveau. */
	public function acceptCreate(): bool {

		$this->expects(['amap' => ['type', 'status'], 'eConfiguration']);

		return (
			$this['amap']->isAmap() and
			$this['amap']->active() and
			$this['eConfiguration']->hasFeature('membership')
		);

	}

	public function acceptUpdate(): bool {

		$this->expects(['status']);

		return (
			$this['status'] !== Membership::EXPIRED and
			$this['status'] !== Membership::CANCELED
		);

	}

	/**
	 * La vente de la cotisation n'engage encore aucun argent : aucun règlement reçu, aucune facture.
	 * C'est la frontière du montant modifiable (`MembershipLib::getPropertiesUpdate()`) et de la
	 * suppression, et seul l'argent la ferme (décision du 23/09) : une adhésion échue se supprime aux
	 * mêmes conditions qu'une active.
	 *
	 * `acceptDeletePaymentStatus()` répond à « un règlement a-t-il été reçu sur cette vente » : le
	 * socle pose déjà cette frontière sous ce nom, et la retaper dans `amap` la ferait diverger.
	 */
	public function acceptSaleChange(): bool {

		$this->expects(['sale']);

		if($this['sale']->empty()) {
			return TRUE;
		}

		$this['sale']->expects(['invoice', 'paymentStatus']);

		return (
			$this['sale']['invoice']->empty() and
			$this['sale']->acceptDeletePaymentStatus()
		);

	}

	/**
	 * Explicite, et sans passer par `acceptWrite()` : `acceptCreate()` en hériterait, et une règle qui
	 * lit l'état d'une adhésion existante ferait tomber la création.
	 */
	public function acceptDelete(): bool {

		$this->expects(['status']);

		return (
			$this['status'] !== Membership::CANCELED and
			$this->acceptSaleChange()
		);

	}

	/**
	 * « Marquer réglées », sur la liste des adhérents : une cotisation due dont la vente se pointe à la main,
	 * avec un moyen connu (`getPayMethod()`).
	 */
	public function acceptPay(): bool {

		$this->expects(['due']);

		return (
			$this['due'] and
			$this->getPayMethod()->notEmpty() and
			$this->acceptPaySumup()
		);

	}

	/**
	 * Une carte SumUp d'une AMAP reliée à SumUp ne se marque pas payée d'un geste de masse : sa
	 * transaction se cherche (`PaymentTransactionLib::searchPaid()`), et une transaction introuvable,
	 * ou plusieurs, se tranchent dans le formulaire des règlements de la vente.
	 */
	public function acceptPaySumup(): bool {
		return $this->acceptSumupMethod($this->getPayMethod());
	}

	/**
	 * La règle de `acceptPaySumup()` sur un moyen donné : « Réglée » du panneau d'enregistrement la pose
	 * sur le moyen choisi (étape `method.sumup`), avant que la vente existe.
	 */
	public function acceptSumupMethod(\payment\Method $eMethod): bool {

		$this->expects(['eConfiguration' => ['sumupTransactions']]);

		return (
			$this['eConfiguration']['sumupTransactions'] === FALSE or
			$eMethod->empty() or
			$eMethod['fqn'] !== \payment\MethodLib::SUMUP_CARD
		);

	}

	/**
	 * Le moyen sous lequel « Marquer payées » règle la cotisation : celui du règlement que la vente
	 * attend, comme le pointage d'une vente seule (`Sale::acceptPayPayment()`), ou, quand la vente
	 * n'attend aucun règlement, le moyen annoncé à l'adhésion, s'il est toujours accepté et se pointe
	 * à la main (étape `method.manual`). Un règlement partiel ou en échec ne se solde pas d'un geste
	 * de masse, il se reprend sur la vente.
	 */
	public function getPayMethod(): \payment\Method {

		$this->expects(['method', 'sale', 'eConfiguration' => ['cMethodAccepted']]);

		if($this['sale']->empty()) {
			return new \payment\Method();
		}

		$ePayment = $this->getSalePaymentNotPaid();

		if($ePayment->notEmpty()) {
			return $this['sale']->acceptPayPayment() ? $ePayment['method'] : new \payment\Method();
		}

		if(
			$this['sale']->acceptUpdatePayment() === FALSE or
			in_array($this['sale']['paymentStatus'], [NULL, \selling\Sale::NOT_PAID], TRUE) === FALSE or
			$this['method']->empty() or
			$this['eConfiguration']['cMethodAccepted']->offsetExists($this['method']['id']) === FALSE
		) {
			return new \payment\Method();
		}

		$eMethod = $this['eConfiguration']['cMethodAccepted'][$this['method']['id']];

		return $eMethod->acceptManualUpdate() ? $eMethod : new \payment\Method();

	}

	/**
	 * « Changer le moyen de règlement », sur la liste des adhérents : le règlement attendu d'une cotisation
	 * due se remplace tant qu'aucune part n'en est reçue, sous la règle de la vente
	 * (`PaymentTransactionLib::updateNotPaidMethod()`), et par un moyen qui se pose à la main.
	 */
	public function acceptUpdateMethod(): bool {

		$this->expects(['due', 'sale', 'eConfiguration' => ['cMethodAccepted']]);

		return (
			$this['due'] and
			$this['eConfiguration']->hasMethodManual() and
			$this['sale']->notEmpty() and
			$this['sale']->acceptUpdatePayment() and
			in_array($this['sale']['paymentStatus'], [NULL, \selling\Sale::NOT_PAID, \selling\Sale::FAILED], TRUE)
		);

	}

	/** Le règlement que la vente de la cotisation attend encore, vide quand elle n'en attend aucun. */
	public function getSalePaymentNotPaid(): \payment\Payment {

		$this->expects(['sale' => ['cPayment']]);

		return $this['sale']['cPayment']->find(fn(\payment\Payment $ePayment) => $ePayment['status'] === \payment\Payment::NOT_PAID)->first() ?? new \payment\Payment();

	}

	/** Une vente déjà annulée sur l'écran des ventes n'a plus rien à suivre de la suppression. */
	public function hasSaleToCancel(): bool {

		$this->expects(['sale']);

		if($this['sale']->empty()) {
			return FALSE;
		}

		$this['sale']->expects(['preparationStatus']);

		return ($this['sale']['preparationStatus'] !== \selling\Sale::CANCELED);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('customer')
			->addAfterCheck('owned', function(\selling\Customer $eCustomer): bool {

				$this->expects(['amap']);

				$eCustomer = \selling\CustomerLib::getById($eCustomer['id'], ['structure', 'status', 'mergedTo']);

				return (
					$eCustomer['structure']->is($this['amap']) and
					$eCustomer['status'] === \selling\Customer::ACTIVE and
					$eCustomer['mergedTo']->empty()
				);

			});

		$l->property('amount')
			->addAfterCheck('expected', function(?float $amount): bool {

				$this->expects(['eConfiguration' => ['cMembershipPrice']]);

				return ($this['eConfiguration']->hasMembershipPrice() === ($amount !== NULL));

			})
			->addAfterCheck('saleable', function(?float $amount): bool {

				if($amount === NULL or $amount <= 0.0) {
					return TRUE;
				}

				return new \selling\Sale(['structure' => $this['amap']])->acceptCreate();

			})
			// La cotisation se vend sur le produit d'adhésion, dont la ligne s'écrirait sans taux
			->addAfterCheck('vat', function(?float $amount): bool {

				if($amount === NULL or $amount <= 0.0) {
					return TRUE;
				}

				$this->expects(['eConfiguration' => ['membershipProduct']]);

				return \product\ProductLib::getById($this['eConfiguration']['membershipProduct']['id'], \product\Product::getSelection())->acceptVatRate();

			})
			// La vente de la cotisation porte le montant de l'adhésion et ne se supprime pas d'ici :
			// l'annuler demanderait d'annuler la vente, geste que cet écran n'offre pas.
			->addAfterCheck('sold', function(?float $amount): bool {

				$this->expects(['sale']);

				if($this['sale']->empty()) {
					return TRUE;
				}

				return ($amount !== NULL and $amount > 0.0);

			});

		// Le tarif et le moyen choisis par l'adhérent qui renouvelle en signant (`SubscriptionLib::sign()`),
		// et le tarif que le bureau choisit en enregistrant une adhésion, sous les mêmes règles que ceux du
		// formulaire public (`MembershipRequest::properties()`) : le tarif se poste par son identifiant et
		// l'adhésion en fige le nom, le moyen est l'un des acceptés.
		$l->property('priceName')
			->replaceArgument(fn() => 'price')
			->addBeforeCast('offered', function(mixed &$value): bool {

				$this->expects(['eConfiguration' => ['cMembershipPrice']]);

				// Une AMAP sans tarif n'a aucun nom à figer.
				if(
					$value === NULL and
					$this['eConfiguration']->hasMembershipPrice() === FALSE
				) {
					return TRUE;
				}

				if(
					is_string($value) === FALSE or
					ctype_digit($value) === FALSE or
					$this['eConfiguration']['cMembershipPrice']->offsetExists((int)$value) === FALSE
				) {
					return FALSE;
				}

				$value = $this['eConfiguration']['cMembershipPrice'][(int)$value]['name'];

				return TRUE;

			});

		// « Réglée » ou « À encaisser », le oui ou non du bureau qui enregistre une adhésion. Rien ne le
		// stocke : la page marque la cotisation payée après l'enregistrement, comme « Marquer payées »
		// (`MembershipLib::payCollection()`), qui ne règle qu'une cotisation due. Les deux étapes refusent
		// d'avance ce que ce geste refuserait une fois l'adhésion écrite.
		$l->property('paid')
			->replaceCast(function(mixed &$paid): bool {

				$paid = ($paid === '1');

				return TRUE;

			})
			->replaceSet(function(bool $paid): void {
				$this['paid'] = $paid;
			})
			->addAfterCheck('amount', fn(bool $paid): bool => (
				$paid === FALSE or
				($this['amount'] !== NULL and $this['amount'] > 0.0)
			))
			// Une adhésion déjà terminée s'enregistre expirée (`MembershipLib::create()`), et sa cotisation
			// n'est plus due (`MembershipLib::whereDue()`).
			->addAfterCheck('expired', fn(bool $paid): bool => (
				$paid === FALSE or
				$this['endAt'] >= \Clock::date()
			));

		$l->property('method')
			// Les étapes de « Réglée » ne jouent que dans le `build()` qui construit `paid` : le renouvellement
			// et « Changer le moyen de règlement » construisent le moyen sans lui.
			->addAfterCheck('paid', fn(\payment\Method $eMethod, \PropertyList $l): bool => (
				$l->isBuilt('paid') === FALSE or
				$this['paid'] === FALSE or
				$eMethod->notEmpty()
			))
			->addAfterCheck('accepted', function(\payment\Method $eMethod): bool {

				$this->expects(['eConfiguration' => ['cMethodAccepted']]);

				return (
					$eMethod->notEmpty() and
					$this['eConfiguration']['cMethodAccepted']->offsetExists($eMethod['id'])
				);

			})
			// La vente refuse d'attendre un moyen qui ne se pointe pas à la main
			// (`PaymentTransactionLib::updateNotPaidMethod()`). Le moyen se lit parmi ceux qu'`accepted`
			// vient de trouver : `build()` n'en pose que l'identifiant.
			->addAfterCheck('manual', fn(\payment\Method $eMethod): bool => $this['eConfiguration']['cMethodAccepted'][$eMethod['id']]->acceptManualUpdate())
			->addAfterCheck('sumup', fn(\payment\Method $eMethod, \PropertyList $l): bool => (
				$l->isBuilt('paid') === FALSE or
				$this['paid'] === FALSE or
				$this->acceptSumupMethod($this['eConfiguration']['cMethodAccepted'][$eMethod['id']])
			));

		$l->property('endAt')
			->addAfterCheck('consistency', function(string $endAt, \PropertyList $l): bool {

				$l->skipIfInvalid(['startAt']);
				$l->expectsBuilt('startAt');

				return ($endAt >= $this['startAt']);

			});

	}

}
?>
