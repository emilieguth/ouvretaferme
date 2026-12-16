<?php
namespace pass;

class Delivery extends DeliveryElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'structure' => \structure\StructureElement::getSelection(),
			'sale' => ['document', 'preparationStatus', 'deliveredAt'],
		];

	}

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canSelling();

	}

	/**
	 * « Marquer livrée », décaler, remettre à livrer et créer les ventes d'une date écrivent la vente de la livraison :
	 * le droit d'écrire une vente, sans la fonctionnalité Abonnements, qui ne ferme que la naissance.
	 */
	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canWriteSelling();

	}

	// Annuler une livraison rend au client une part de l'abonnement : le droit de le résilier
	public function canManage(): bool {

		$this->expects(['pass' => ['structure']]);
		return $this['pass']->canWrite();

	}

	// À livrer à une date passée
	public function isLate(): bool {

		$this->expects(['status', 'date']);

		return (
			$this['status'] === Delivery::PLANNED and
			$this['date'] !== NULL and
			DeliveryLib::isLate($this['date'])
		);

	}

	// À livrer aujourd'hui ou à une date passée
	public function isDue(): bool {

		$this->expects(['status', 'date']);

		return (
			$this['status'] === Delivery::PLANNED and
			$this['date'] !== NULL and
			DeliveryLib::isDue($this['date'])
		);

	}

	/**
	 * La date du geste tombe dans un exercice clos, dont la clôture a compté cette livraison
	 * (`DeliveryLib::isFrozen()`). Faite, c'est sa date ; à faire, la date qu'elle prendra, le jour du geste sur un
	 * nombre de livraisons, sa date prévue sur une offre à dates.
	 */
	public function isFrozen(): bool {

		$this->expects(['structure', 'date']);
		return DeliveryLib::isFrozen($this['structure'], $this['date'] ?? \Clock::date());

	}

	// Les états se relisent sous le verrou du `Pass` (`DeliveryLib`), et non seulement sur l'élément chargé par la page.
	public function acceptDone(): bool {

		$this->expects(['status']);

		return (
			$this['status'] === Delivery::PLANNED and
			$this->isFrozen() === FALSE
		);

	}

	/**
	 * Remise à livrer, la livraison peut faire de nouveau courir son abonnement (`Pass::isRunning()`) : sur un abonnement
	 * en cours ou terminé (`acceptUndoState()`), ou sur le résilié que le marquage de sa dernière livraison a clos
	 * (`acceptUndoCanceled()`). Refusé quand le carnet suivant est déjà pris (`renewed`, `PassLib::fillRenew()`), le
	 * client en aurait deux en cours sur l'offre. Refusé aussi quand la fiche du client est passée pro :
	 * `\selling\Customer::properties()` (étape `category.pass`) l'a laissée faire sur un abonnement terminé, que la
	 * livraison remise à livrer rouvrirait (`PassLib::updateStatus()`), et sa vente comme son avoir prendraient le type pro.
	 */
	public function acceptUndo(): bool {

		return (
			($this->acceptUndoState() or $this->acceptUndoCanceled()) and
			$this->acceptUndoWallet()
		);

	}

	/**
	 * Remise à livrer sur un abonnement résilié : seulement la livraison dont le marquage l'a clos. La résiliation l'a
	 * gardée (`canceledAt` avant son `doneAt`), et c'est la dernière faite (`eDeliveryLastDone`, `PassLib::fillRenew()`).
	 * L'abonnement redevient en cours, résilié, cette livraison à faire, comme avant le marquage : la facture finale,
	 * l'avoir des livraisons annulées et la carte arrêtée ne bougent pas. Hors cagnotte, son réglé doit tenir sous la
	 * règle d'un abonnement en cours (`paidAcceptedActive`) ; en cagnotte, `undo()` rend la part. La formule de `renewed`
	 * d'`acceptUndoState()` n'est pas reprise : sans livraison à faire, elle laisserait rouvrir l'abonnement à côté d'un
	 * carnet suivant en cours.
	 */
	public function acceptUndoCanceled(): bool {

		$this->expects(['status', 'doneAt', 'pass' => ['status', 'canceledAt', 'renewed', 'customer' => ['type'], 'eDeliveryLastDone', 'paidAcceptedActive']]);

		return (
			$this['status'] === Delivery::DONE and
			$this['pass']['status'] === Pass::CANCELED and
			$this['pass']['canceledAt'] !== NULL and
			$this['pass']['canceledAt'] < $this['doneAt'] and
			$this['pass']['eDeliveryLastDone']->is($this) and
			$this['pass']['renewed'] === FALSE and
			$this['pass']['customer']->isPrivate() and
			$this['pass']['paidAcceptedActive'] and
			$this->isFrozen() === FALSE
		);

	}

	/**
	 * La livraison remise à livrer rouvre son abonnement, dont la cagnotte du client règlerait la part à la livraison
	 * refaite : désactivée, elle ne la débiterait pas (`\payment\WalletLib::debitSale()`), et la part resterait due sans
	 * rien qui la règle. Elle ne se réactive pas sans le producteur.
	 */
	public function acceptUndoWallet(): bool {

		$this->expects(['pass' => ['offer' => ['paymentMode'], 'customer' => ['wallet']]]);

		return (
			$this['pass']['offer']->isWallet() === FALSE or
			$this['pass']['customer']->acceptWallet()
		);

	}

	// Ce que « Remettre à livrer » et la correction de la date d'une livraison faite (`acceptUpdateDate()`) demandent
	// tous deux à la livraison et à son abonnement, ni l'un ni l'autre sur un résilié. Corriger une date ne rouvre
	// rien, la cagnotte n'y compte pas, et elle reste fermée sur la livraison que `acceptUndoCanceled()` remet.
	private function acceptUndoState(): bool {

		$this->expects(['status', 'pass' => ['status', 'renewed', 'planned', 'done', 'customer' => ['type']]]);

		// Après le geste : une livraison à faire de plus, une faite de moins
		$running = ($this['pass']['planned'] > 0 or $this['pass']['done'] === 1);

		return (
			$this['status'] === Delivery::DONE and
			$this['pass']['status'] !== Pass::CANCELED and
			$this['pass']['customer']->isPrivate() and
			($this['pass']['renewed'] === FALSE or $running === FALSE) and
			$this->isFrozen() === FALSE
		);

	}

	/**
	 * « Annuler la livraison » : à faire, sur un abonnement en cours dont la souscription a sa facture finale, que
	 * l'avoir corrige (`PassLib::refund()`), ou qui est réglé par la cagnotte, dont la souscription n'a jamais de
	 * facture et dont la livraison annulée n'est pas débitée (`DeliveryLib::cancel()`). Résilié à une livraison à venir,
	 * l'abonnement court encore jusqu'à elle (`PassLib::cancel()`), et chaque livraison laissée à faire s'annule comme
	 * une autre : une date fermée ne la décale pas (`acceptMove()`), le producteur ne doit pas être obligé de la faire.
	 */
	public function acceptCancel(): bool {

		$this->expects(['status', 'pass' => ['status', 'offer' => ['paymentMode'], 'sale' => ['invoice']]]);

		return (
			$this['status'] === Delivery::PLANNED and
			$this['pass']['status'] === Pass::ACTIVE and
			($this['pass']['sale']['invoice']->notEmpty() or $this['pass']['offer']->isWallet()) and
			$this->isFrozen() === FALSE
		);

	}

	public function assertCancel(): bool {
		return ($this->acceptCancel() and $this->canManage());
	}

	/**
	 * Corriger la date d'une livraison faite, remise un autre jour que celui que « Marquer livrée » a posé : le jour du
	 * clic sur un nombre de livraisons, la date prévue sur une offre à dates. La règle est celle de « Remettre à livrer »,
	 * proposée à côté sur la même ligne, et une autre date que la sienne doit être permise : faite le jour de la
	 * souscription, il n'y en a pas. La route refuse ce que l'écran ne propose pas.
	 */
	public function acceptUpdateDate(): bool {

		$this->expects(['date', 'pass' => ['sale' => ['deliveredAt']]]);

		return (
			$this['date'] !== NULL and
			$this->acceptUndoState() and
			DeliveryLib::hasOtherDeliveredDate($this['pass'], $this['date'])
		);

	}

	// Résilié à une livraison à venir, l'abonnement a réglé son compte à ses dates : la livraison laissée à faire
	// s'annule (`acceptCancel()`), elle ne se décale pas
	public function acceptMove(): bool {

		$this->expects(['status', 'date', 'pass' => ['canceledAt']]);

		return (
			$this['status'] === Delivery::PLANNED and
			$this['date'] !== NULL and
			$this['pass']['canceledAt'] === NULL
		);

	}

	public function acceptCreateSale(): bool {

		$this->expects(['status', 'date', 'sale']);

		return (
			$this['status'] === Delivery::PLANNED and
			$this['date'] !== NULL and
			$this['sale']->empty()
		);

	}

	/**
	 * La date que la ligne de cette livraison porte au XML de la facture finale (BG-26, `PassLib::getInvoiceLines()`),
	 * ou `NULL` quand elle n'en porte pas :
	 * - faite ou à venir, sa date, prévue pour la seconde (décidé le 2026-12-10). BG-26 est la période que la ligne
	 *   facture, il n'affirme pas que la livraison a eu lieu ;
	 * - annulée, aucune : la finale facture le contrat entier, et l'avoir retire cette livraison ;
	 * - d'un carnet et pas encore faite, aucune, elle n'est pas déterminée (CGI, annexe II, art. 242 nonies A, I, 10°).
	 *
	 * `$issuedAt` est l'instant où la facture a été émise, `NULL` tant qu'elle ne l'est pas. La facture émise ne change
	 * plus : une livraison annulée depuis, que date son avoir, garde sa date, et une livraison de carnet faite depuis n'en
	 * prend pas. Une date décalée ou corrigée depuis l'émission n'a pas d'historique, et c'est la nouvelle qui sort.
	 *
	 * Ces limites ne valent que pour l'UBL d'une facture sans CII lisible, qui se rebâtit avec les données du jour : le CII
	 * émis garde sinon les dates de l'émission. Ainsi, une livraison de carnet faite avant l'émission puis remise à livrer
	 * perd sa date, et une date décalée sort sous sa nouvelle valeur.
	 */
	public function getInvoiceDate(?string $issuedAt): ?string {

		$this->expects(['status', 'date', 'doneAt', 'creditNote', 'pass' => ['offer' => ['type']]]);

		if(
			$this['status'] === Delivery::CANCELED and
			($issuedAt === NULL or $this['creditNote']->empty() or $this['creditNote']['createdAt'] <= $issuedAt)
		) {
			return NULL;
		}

		if(
			$this['status'] === Delivery::DONE and
			$this['pass']['offer']->isCount() and
			$issuedAt !== NULL and $this['doneAt'] > $issuedAt
		) {
			return NULL;
		}

		return $this['date'];

	}

	public static function properties(\PropertyList $l): void {

		// Une date que la livraison à faire peut prendre : jamais avant aujourd'hui, et sur une offre à liste de dates,
		// une date de la liste (`DeliveryLib::getMoveDates()`). Une livraison faite prend sa date corrigée : entre la
		// souscription et aujourd'hui, hors d'un exercice clos.
		$l->property('date')
			->addAfterCheck('offered', function(?string $date): bool {

				$this->expects(['status', 'pass' => ['offer']]);

				if($this['status'] !== Delivery::PLANNED) {
					return TRUE;
				}

				return (
					$date !== NULL and
					in_array($date, DeliveryLib::getMoveDates($this), TRUE)
				);

			})
			->addAfterCheck('delivered', function(?string $date): bool {

				$this->expects(['status', 'pass' => ['sale' => ['deliveredAt']]]);

				if($this['status'] !== Delivery::DONE) {
					return TRUE;
				}

				return DeliveryLib::isDeliveredDate($this['pass'], $date);

			})
			->addAfterCheck('frozen', function(?string $date): bool {

				$this->expects(['status', 'structure']);

				return (
					$this['status'] !== Delivery::DONE or
					$date === NULL or
					DeliveryLib::isFrozen($this['structure'], $date) === FALSE
				);

			});

	}

}
?>
