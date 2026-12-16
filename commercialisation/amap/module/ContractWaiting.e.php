<?php
namespace amap;

/**
 * Une place attendue sur un contrat complet. L'adhérent s'inscrit et quitte la liste lui-même ; le
 * producteur et le collectif lisent la liste du contrat, dans l'ordre où l'on s'y est inscrit.
 */
class ContractWaiting extends ContractWaitingElement {

	/** Les jours pendant lesquels une place proposée se prend, sans réglage sur le contrat (H4). */
	const OFFER_DAYS = 7;

	public static function getSelection(): array {

		return parent::getSelection() + [
			'contract' => Contract::getSelection(),
			'customer' => ['user', 'firstName', 'lastName', 'name', 'status', 'email']
		];

	}

	/** Ceux qui lisent le contrat lisent sa liste, et l'adhérent lit sa ligne. */
	public function canRead(): bool {

		$this->expects(['contract', 'customer']);

		return (
			$this['contract']->canRead() or
			$this['customer']->canPublic()
		);

	}

	/**
	 * ⚠️ Épinglé et non hérité : `canWrite()` retomberait sur `canRead()`, qui s'ouvre au producteur et
	 * au collectif. Seul l'adhérent s'inscrit et quitte la liste : personne ne s'engage à sa place à
	 * attendre une place.
	 */
	public function canWrite(): bool {

		$this->expects(['customer']);

		return $this['customer']->canPublic();

	}

	/**
	 * ⚠️ Épinglé, l'héritage coupé : `acceptCreate()` retombe sur `acceptWrite()`, et une ligne neuve ne
	 * porte pas encore de `status`.
	 *
	 * On ne s'inscrit que sur un contrat qu'on pourrait souscrire s'il restait une place, et qui n'en a
	 * plus : un contrat sans plafond n'a pas de liste, un contrat qui a encore une place se souscrit.
	 * Le reste est ce que `ContractWaitingLib::prepareCreate()` a posé sur l'élément : l'adhésion,
	 * une souscription déjà en cours sur le contrat, une ligne déjà active dans sa liste.
	 */
	public function acceptCreate(): bool {

		$this->expects(['subscribable', 'placesLeft', 'membershipMissing', 'subscribed', 'eContractWaitingActive']);

		return (
			$this['subscribable'] and
			$this['placesLeft'] !== NULL and
			$this['placesLeft'] <= 0 and
			$this['membershipMissing'] === FALSE and
			$this['subscribed'] === FALSE and
			$this['eContractWaitingActive']->empty()
		);

	}

	/** Une place proposée ne se quitte pas par ce geste : elle se décline, ce qui a sa propre issue. */
	public function acceptLeave(): bool {

		$this->expects(['status']);

		return ($this['status'] === ContractWaiting::LISTED);

	}

	/**
	 * Proposer la place : celui qui prépare le contrat, c'est-à-dire le producteur, le bureau ou le
	 * référent de ce producteur. Le collectif qui ne fait que lire voit la liste sans pouvoir la
	 * mouvoir.
	 */
	public function canOffer(): bool {

		$this->expects(['contract']);

		return $this['contract']->canPrepare();

	}

	/**
	 * Une place libre, offres en cours déduites (`ContractWaitingLib::prepareOffer()`), sur un contrat
	 * encore ouvert, à quelqu'un qui attend son tour. Le bureau choisit qui, dans l'ordre ou non.
	 *
	 * Proposer la place invite à souscrire, et le contrat doit encore pouvoir prendre cette
	 * souscription (`Contract::acceptNewSubscription()`) : l'invitation mènerait sinon à un refus.
	 */
	public function acceptOffer(): bool {

		$this->expects(['status', 'contract' => ['status'], 'placesLeft']);

		return (
			$this['status'] === ContractWaiting::LISTED and
			$this['contract']['status'] === Contract::OPEN and
			$this['contract']->acceptNewSubscription() and
			$this['placesLeft'] !== NULL and
			$this['placesLeft'] > 0
		);

	}

	/** Les deux questions d'un coup, pour la porte de l'onglet. */
	public function assertOffer(): bool {
		return ($this->acceptOffer() and $this->canOffer());
	}

	/** Une place proposée se refuse tant que son échéance n'est pas passée. */
	public function acceptDecline(): bool {

		return $this->isOfferRunning();

	}

	/*
	 * Une offre échue se lit comme une sortie de la liste dès le lendemain de `offeredUntil`, puis la
	 * tâche du matin l'écrit `EXPIRED` (`ContractWaitingLib::expire()`) : la lecture ne dépend pas du
	 * passage de la tâche. Cette échéance ne se lit qu'ici, une fois pour l'élément et une fois pour le
	 * modèle, et toute lecture d'une place proposée passe par l'une ou l'autre : un `OFFERED` lu seul
	 * compterait encore, entre minuit et la tâche, la personne sortie.
	 */

	public function isOfferRunning(): bool {

		$this->expects(['status', 'offeredUntil']);

		return (
			$this['status'] === ContractWaiting::OFFERED and
			$this['offeredUntil'] >= \Clock::date()
		);

	}

	public static function whereOfferRunning(ContractWaitingModel $mContractWaiting): ContractWaitingModel {

		return $mContractWaiting
			->whereStatus(ContractWaiting::OFFERED)
			->whereOfferedUntil('>=', \Clock::date());

	}

}
?>
