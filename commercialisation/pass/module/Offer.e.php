<?php
namespace pass;

class Offer extends OfferElement {

	// Au-delà, le contenu ne liste plus les produits et les ajoute par une recherche, comme un contrat d'AMAP
	const PRODUCTS_LISTED = 10;

	// Pourquoi une boutique ne peut pas encore vendre l'offre en ligne (`OfferLib::getShops()`)
	const REFUSED_CARD = 'card';
	const REFUSED_PARTNER = 'partner';

	public static function getSelection(): array {

		return parent::getSelection() + [
			'structure' => \structure\StructureElement::getSelection(),
			'product' => ['name', 'vat', 'status']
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

	/**
	 * Une offre naît sous la fonctionnalité Abonnements et l'offre Gestion (`Structure::acceptContracts()`), qui ne
	 * ferment que la naissance : ce qui est souscrit se sert jusqu'au bout.
	 */
	public function acceptCreate(): bool {

		$this->expects(['structure']);
		return $this['structure']->acceptContracts();

	}

	public function acceptSubscribe(): bool {

		$this->expects(['structure', 'status']);

		return (
			$this['status'] === Offer::ACTIVE and
			$this['structure']->acceptContracts() and
			$this->isOpen()
		);

	}

	// « Modifier » : une offre archivée se réactive d'abord. Ce que le panneau change dépend des abonnements
	// (`OfferLib::getPropertiesUpdate()`).
	public function acceptUpdate(): bool {

		$this->expects(['status']);
		return ($this['status'] === Offer::ACTIVE);

	}

	/**
	 * Les livraisons (forme, nombre, rythme, dates) sont lues en direct pour décaler, fermer et renouveler les
	 * abonnements : elles ne changent plus dès qu'un abonnement a été souscrit, résilié ou terminé compris.
	 * `subscribed` est posé par `OfferLib::fillPasses()`.
	 */
	public function acceptUpdateDeliveries(): bool {

		$this->expects(['subscribed']);
		return ($this['subscribed'] === FALSE);

	}

	/**
	 * Le mode de règlement est lu à chaque livraison faite (`PassLib::debitWallet()`) et à chaque règlement
	 * (`PassLib::invoiceOnPayment()`) : il ne change plus dès qu'un abonnement a été souscrit, comme les livraisons.
	 */
	public function acceptUpdatePaymentMode(): bool {

		$this->expects(['subscribed']);
		return ($this['subscribed'] === FALSE);

	}

	/**
	 * Une offre archivée se réactive tant qu'un abonné neuf peut y démarrer : un nombre de livraisons toujours, une
	 * liste ou un rythme tant qu'une première livraison reste à venir dans sa période.
	 */
	public function acceptReactivate(): bool {

		$this->expects(['status']);

		return (
			$this['status'] === Offer::ARCHIVED and
			($this->isCount() or OfferLib::getStarts($this) !== [])
		);

	}

	public function assertReactivate(): bool {
		return ($this->canWrite() and $this->acceptReactivate());
	}

	/**
	 * Une offre à rythme est fermée aux nouveaux abonnés quand aucune première livraison ne tombe plus dans sa période,
	 * délai compté. Une liste de dates et un nombre de livraisons ne se ferment pas ici.
	 */
	public function isOpen(): bool {

		return (
			$this->isRhythm() === FALSE or
			OfferLib::getStarts($this) !== []
		);

	}

	public function assertSubscribe(): bool {
		return ($this->canWrite() and $this->acceptSubscribe());
	}

	/**
	 * Fermer une date et la rouvrir reportent les livraisons de ses abonnés, comme « Décaler » chacune : le droit
	 * d'écrire une vente (`Delivery::canWrite()`), sans la fonctionnalité Abonnements, qui ne ferme que la naissance.
	 */
	public function canCloseDate(): bool {

		$this->expects(['structure']);
		return $this['structure']->canWriteSelling();

	}

	// Une offre à dates, rythme ou liste : un nombre de livraisons n'a pas de date à fermer.
	public function acceptCloseDate(): bool {

		$this->expects(['status']);

		return (
			$this['status'] === Offer::ACTIVE and
			$this->isCount() === FALSE
		);

	}

	public function assertCloseDate(): bool {
		return ($this->canCloseDate() and $this->acceptCloseDate());
	}

	public function acceptReopenDate(string $date): bool {
		return $this->isClosedDate($date);
	}

	// La colonne reste vide tant qu'aucune date n'est fermée
	public function getClosedDates(): array {

		$this->expects(['closedDates']);
		return $this['closedDates'] ?? [];

	}

	public function isClosedDate(string $date): bool {
		return in_array($date, $this->getClosedDates(), TRUE);
	}

	// Les dates fermées d'aujourd'hui ou plus tard, que la console nomme sous l'offre.
	public function getClosedDatesNext(): array {
		return array_values(array_filter($this->getClosedDates(), fn(string $date) => $date >= \Clock::date()));
	}

	public function isCount(): bool {

		$this->expects(['type']);
		return ($this['type'] === Offer::COUNT);

	}

	// Réglée par la cagnotte du client : chaque livraison faite débite sa part (`PassLib::debitWallet()`)
	public function isWallet(): bool {

		$this->expects(['paymentMode']);
		return ($this['paymentMode'] === Offer::WALLET);

	}

	/** Une offre à liste de dates : l'abonné reçoit les dates restantes, à un prix au prorata qu'on peut changer. */
	public function isList(): bool {

		$this->expects(['type', 'frequency']);
		return ($this['type'] === Offer::DATES and $this['frequency'] === NULL);

	}

	public function isRhythm(): bool {

		$this->expects(['type', 'frequency']);
		return ($this['type'] === Offer::DATES and $this['frequency'] !== NULL);

	}

	public static function properties(\PropertyList $l): void {

		// Lu avant l'étape `set` : `status` est encore celui de l'offre en base
		$l->property('status')
			->addAfterCheck('reactivate', function(string $status): bool {

				$this->expects(['status']);

				return (
					$status === Offer::ARCHIVED or
					$this['status'] === Offer::ACTIVE or
					$this->acceptReactivate()
				);

			});

		// La forme (`type`, puis `frequency`) décide de ce que les champs suivants veulent dire : refusée ou absente,
		// elle n'est pas posée sur l'offre, son refus est déjà dit, et les étapes qui la lisent passent leur tour.
		// Un nombre de livraisons n'a ni rythme ni dates, « Personnaliser » n'a pas de rythme : ce qui est posté de
		// l'autre forme est oublié, le formulaire gardant les champs des deux.
		$l->property('frequency')
			->addBeforeCast('form', function(mixed &$frequency, \PropertyList $l): bool {

				$l->skipIfInvalid(['type']);

				$this->expects(['type']);

				if($this['type'] === Offer::COUNT or $frequency === '') {
					$frequency = NULL;
				}

				return TRUE;

			});

		$l->property('weekday')
			->addAfterCast('form', function(?int &$weekday, \PropertyList $l): bool {

				$l->skipIfInvalid(['type', 'frequency']);

				$this->expects(['frequency']);

				if($this['frequency'] === NULL) {
					$weekday = NULL;
				}

				return TRUE;

			})
			->addAfterCheck('expected', function(?int $weekday, \PropertyList $l): bool {

				$l->skipIfInvalid(['type', 'frequency']);

				$this->expects(['frequency']);
				return (($this['frequency'] === NULL) === ($weekday === NULL));

			});

		// Chaque boutique postée est relue parmi celles où l'offre peut se vendre (`OfferLib::getShops()`) : le formulaire
		// n'en propose pas d'autre, mais l'envoi se rejoue à la main. Une boutique que l'offre porte déjà y reste quand
		// elle perd la carte : l'offre n'y paraît plus (`OfferLib::getPublicByShop()`) et revient avec la carte.
		$l->property('shops')
			->addAfterCast('list', function(mixed &$shops): bool {

				$shops = is_array($shops) ? array_values(array_unique(array_map(intval(...), array_filter($shops, is_numeric(...))))) : [];
				sort($shops);

				return TRUE;

			})
			->addAfterCheck('wallet', function(array $shops, \PropertyList $l): bool {

				$l->skipIfInvalid(['paymentMode']);

				$this->expects(['paymentMode']);

				return ($shops === [] or $this['paymentMode'] !== Offer::WALLET);

			})
			->addAfterCheck('owned', function(array $shops): bool {

				if($shops === []) {
					return TRUE;
				}

				$this->expects(['structure']);

				$cShop = OfferLib::getShops($this['structure']);

				// La vérification précède l'écriture : sur une offre enregistrée, `shops` porte encore ses boutiques
				$shopsKept = $this->exists() ? $this['shops'] : [];

				foreach($shops as $shop) {

					if(
						$cShop->offsetExists($shop) === FALSE or
						(
							$cShop[$shop]['passRefused'] !== NULL and
							in_array($shop, $shopsKept, TRUE) === FALSE
						)
					) {
						return FALSE;
					}

				}

				return TRUE;

			});

		// Les dates cochées, une fois chacune et dans l'ordre : la liste se range avant d'être comptée.
		$l->property('dates')
			->replaceCast(function(mixed &$dates, \PropertyList $l): bool {

				$l->skipIfInvalid(['type', 'frequency']);

				if($this->isList() === FALSE) {
					$dates = NULL;
					return TRUE;
				}

				if(is_array($dates) === FALSE) {
					$dates = [];
				}

				$dates = array_values(array_unique(array_filter($dates, fn($date) => is_string($date) and \util\DateLib::isValid($date))));
				sort($dates);

				return TRUE;

			})
			->addAfterCheck('count', function(?array $dates, \PropertyList $l): bool {

				$l->skipIfInvalid(['type', 'frequency', 'deliveries']);

				$this->expects(['type', 'frequency', 'deliveries']);

				return (
					$this->isList() === FALSE or
					count($dates) === $this['deliveries']
				);

			})
			->addAfterCheck('future', function(?array $dates): bool {

				return (
					$dates === NULL or
					$dates === [] or
					$dates[0] >= \Clock::date()
				);

			});

		// La période et le délai d'une offre à rythme bornent la première livraison de l'abonné. Hors d'un rythme, ce
		// qui est posté est oublié.
		foreach(['startsStartAt', 'startsEndAt', 'startsDelay'] as $property) {

			$l->property($property)
				->addAfterCast('form', function(mixed &$value, \PropertyList $l): bool {

					$l->skipIfInvalid(['type', 'frequency']);

					if($this->isRhythm() === FALSE) {
						$value = NULL;
					}

					return TRUE;

				});

		}

		$l->property('startsEndAt')
			->addAfterCheck('order', function(?string $startsEndAt, \PropertyList $l): bool {

				if($startsEndAt === NULL or $l->isInvalid('startsStartAt')) {
					return TRUE;
				}

				$this->expects(['startsStartAt']);

				return ($this['startsStartAt'] === NULL or $startsEndAt >= $this['startsStartAt']);

			})
			->addAfterCheck('weekday', function(?string $startsEndAt, \PropertyList $l): bool {

				$l->skipIfInvalid(['type', 'frequency', 'weekday', 'startsStartAt']);

				if($startsEndAt === NULL) {
					return TRUE;
				}

				$this->expects(['startsStartAt']);

				if($this['startsStartAt'] === NULL) {
					return TRUE;
				}

				return (OfferLib::getRhythmDates($this, $this['startsStartAt'], 1)[0] <= $startsEndAt);

			});

		// Une offre qui naîtrait ou deviendrait close : plus aucune première livraison ne tomberait dans la période, une
		// fois le délai compté. Jugé en dernier, sur la période et le délai construits.
		$l->property('startsDelay')
			->addAfterCheck('open', function(?int $startsDelay, \PropertyList $l): bool {

				// Un refus plus haut est déjà dit, et laisse sans valeur ce que l'étape lirait
				$l->skipIfInvalid(['type', 'frequency', 'deliveries', 'weekday', 'dates', 'startsStartAt', 'startsEndAt']);

				$this->expects(['type', 'frequency', 'weekday', 'dates', 'startsStartAt', 'startsEndAt']);

				// Posé avant l'étape `set`, qui reposera la même valeur : `getStarts()` lit le délai sur l'offre.
				$this['startsDelay'] = $startsDelay;

				// Une offre qui naît n'a aucune date fermée, que `getStarts()` saute
				if($this->exists() === FALSE) {
					$this['closedDates'] = NULL;
				}

				return $this->isOpen();

			});

	}

}
?>
