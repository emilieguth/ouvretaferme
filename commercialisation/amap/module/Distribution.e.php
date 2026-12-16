<?php
namespace amap;

class Distribution extends DistributionElement {

	/**
	 * Les deux termes de la chaîne d'une saison, dans l'ordre où ils se posent, rendus par
	 * `DistributionLib::getCollectionMissing()` et traduits par chaque UI qui les affiche.
	 *
	 * Ce ne sont pas des valeurs d'enum : rien de tout cela n'est en base, la chaîne se recalcule à
	 * chaque rendu depuis les points de retrait et les réglages du calendrier.
	 */
	const MISSING_POINT = 'point';
	const MISSING_DAY = 'day';

	/**
	 * La date de la boutique voyage avec la distribution : l'écran, le panneau et `acceptWrite()` la
	 * lisent tous, et rien ne tient la paire en base (aucune clé étrangère, tout se tient en PHP).
	 *
	 * Pas d'`id` dans la sous-sélection : l'id d'un délégué **est** la valeur de la colonne portée
	 * par la ligne, il est toujours là.
	 */
	public static function getSelection(): array {

		return parent::getSelection() + [
			'shopDate' => ['shop', 'structure', 'type', 'status', 'deliveryDate', 'orderStartAt', 'orderEndAt', 'points']
		];

	}

	/**
	 * Une distribution est la date **du collectif** (R-10) : elle se lit par ceux qui entrent
	 * dans le menu d'une AMAP, le bureau et le référent.
	 *
	 * Le producteur désigné n'a pas de porte ici : aucun écran du produit ne l'emprunte encore, et un
	 * droit qu'aucun écran n'emprunte est un droit sans raison écrite. Elle s'ouvrira avec l'écran qui
	 * en aura besoin, et sa raison s'écrira à ce moment-là.
	 */
	public function canRead(): bool {

		$this->expects(['amap']);
		return $this['amap']->canAmapCollective();

	}

	/**
	 * ⚠️ Épinglé et non hérité : `canWrite()` retombe sur `canRead()`, qui s'ouvre au référent.
	 * Poser et retirer une date engage tout le collectif, c'est le geste du bureau.
	 */
	public function canWrite(): bool {

		$this->expects(['amap']);
		return $this['amap']->canManage();

	}

	/**
	 * L'état, et rien que lui : une date passée ne se règle plus. `ModuleApi` n'appelant que les
	 * `accept*`, une règle d'état rangée dans un `can*` lui serait invisible.
	 */
	public function acceptWrite(): bool {

		$this->expects(['shopDate' => ['deliveryDate']]);
		return ($this['shopDate']->isPast() === FALSE);

	}

	/**
	 * Coupe l'héritage d'`acceptWrite()` : une distribution qui naît n'a pas de `shopDate` chargée, et
	 * n'a rien à refuser. Même coupure que `shop\Date::acceptCreate()`.
	 */
	public function acceptCreate(): bool {

		return TRUE;

	}

	/**
	 * Qui tient la date ne se règle que tant qu'elle est vivante : une date annulée n'a plus personne
	 * à désigner, et la rétablir rend les désignations qu'elle portait.
	 *
	 * La règle est une méthode et non un terme d'`acceptWrite()` parce qu'elle ne vaut que pour ce
	 * geste : le créneau et le point de retrait, eux, se corrigent encore sur une date annulée.
	 * `acceptWrite()` porte déjà la date passée, qui vaut pour tous les gestes de la distribution.
	 *
	 * La désignation se règle depuis la fiche du producteur, où la liste désignable, bornée à `ACTIVE`
	 * et aux dates à venir, tient la garde du chemin web, et depuis la date (« Choisir des
	 * producteurs », `assertUpdateHolders()` et les routes `updateHolders` et `doUpdateHolders`).
	 * Cette méthode reste la règle du module, que `DistributionHolder::acceptWrite()` applique à
	 * toute écriture d'une désignation, et non celle d'un écran.
	 */
	public function acceptUpdateHolder(): bool {

		$this->expects(['status']);
		return ($this['status'] === Distribution::ACTIVE);

	}

	/**
	 * « Choisir des producteurs » d'une date (`DistributionUi::updateHolders()`) : le bureau, celui à qui
	 * `Producer::canUpdateDates()` ouvre le panneau des dates de chaque producteur, sur une date à venir
	 * et active, les deux états que la liste désignable de ce panneau retient
	 * (`DistributionLib::getUpcomingByAmap()`).
	 */
	public function assertUpdateHolders(): bool {
		return ($this->acceptUpdate() and $this->acceptUpdateHolder() and $this->canUpdate());
	}

	/**
	 * Une date annulée ne se déplace pas : ses paniers sont déduits ou reportés, plus personne n'y est
	 * attendu, et la déplacer annoncerait aux adhérents un jour où rien ne se tient. Elle se rétablit
	 * d'abord, puis se déplace.
	 *
	 * Une méthode et non un terme d'`acceptWrite()`, pour la raison écrite sur `acceptUpdateHolder()` :
	 * le créneau d'une date annulée se corrige encore par le même panneau.
	 */
	public function acceptUpdateDay(): bool {

		$this->expects(['status']);
		return ($this['status'] === Distribution::ACTIVE);

	}

	/**
	 * Annuler et rétablir sont deux transitions du seul `status`, et leur paire est neuve plutôt que
	 * `canUpdate()`/`acceptUpdate()` : `acceptWrite()` refuse une date passée, et il continue de la
	 * refuser : une saison écoulée se corrige, elle ne se règle plus.
	 */
	public function canCancel(): bool {

		$this->expects(['amap']);
		return $this['amap']->canManage();

	}

	public function acceptCancel(): bool {

		$this->expects(['status']);
		return ($this['status'] === Distribution::ACTIVE);

	}

	/**
	 * Les deux questions d'un coup, pour l'écran : un geste qui s'affiche là où l'action refusera fait
	 * porter la règle à l'utilisateur, après coup.
	 */
	public function assertCancel(): bool {
		return ($this->acceptCancel() and $this->canCancel());
	}

	/**
	 * Une date passée que livre un contrat archivé ne s'annule ni ne se rétablit plus : le bilan que
	 * l'archivage a arrêté en dépend (chantier sans saison, lot 3). `hasContractArchived` est posée
	 * par `BalanceLib::fillArchivedByDistributions()`.
	 *
	 * Un `accept*` à part et non un terme d'`acceptCancel()` ou d'`acceptRestore()` : l'annulation
	 * relit chaque date sous verrou (`DistributionLib::cancelCollection()`) et y rejuge
	 * `acceptCancel()`, sur une ligne qui ne porte que ses colonnes. Le refus se pose par la page,
	 * avant l'écriture.
	 */
	public function acceptContractsOpen(): bool {

		$this->expects(['hasContractArchived']);
		return ($this['hasContractArchived'] === FALSE);

	}

	/**
	 * R12 : une date dont une vente bloque (`SaleLib::getBlocking()`) ne s'annule ni ne se déplace, et
	 * le refus nomme ces ventes. `cSaleBlocking` est posée par `DistributionLib::fillSalesAttached()`.
	 *
	 * Un `accept*` à part et non un terme d'`acceptCancel()` : l'écran appelle `assertCancel()` pour
	 * proposer le geste sans lire les ventes de chaque date, et masquer « Annuler » rendrait le refus
	 * muet. Le geste reste proposé, et c'est l'action qui dit quelles ventes l'empêchent.
	 */
	public function acceptSales(): bool {

		$this->expects(['cSaleBlocking']);
		return $this['cSaleBlocking']->empty();

	}

	/**
	 * Les ventes de la date se créent depuis l'écran du producteur : sur la date ouverte
	 * (`DistributionHolderLib::getSalesOpen()`), et une fois passée la date limite de ses adhérents
	 * (`isSalesDeadlineAhead()`), sans quoi la vente fermerait des lignes que l'écran laisse encore
	 * modifier. `salesOpen` et `salesDeadline` sont posées par `DistributionHolderLib::fillSalesOpen()`.
	 *
	 * Pas de `canCreateSales()` ni d'`assertCreateSales()` : le droit est celui de la structure du
	 * producteur, que la page tient déjà par `canWrite()`, `acceptWrite()` et `canSelling()`, et le
	 * pli montre le geste éteint avec sa raison à celui que l'écran admet.
	 */
	public function acceptCreateSales(): bool {

		$this->expects(['salesOpen']);

		return ($this['salesOpen'] and $this->isSalesDeadlineAhead() === FALSE);

	}

	/** La date limite des adhérents de la date n'est pas encore passée. */
	public function isSalesDeadlineAhead(): bool {

		$this->expects(['salesDeadline']);

		return ($this['salesDeadline'] !== NULL and \Clock::datetime() <= $this['salesDeadline']);

	}

	public function canRestore(): bool {

		$this->expects(['amap']);
		return $this['amap']->canManage();

	}

	/**
	 * Seule une date annulée se rétablit. Elle rentre dans la saison sans défaire ce que l'annulation a
	 * réglé : un panier reporté reste sur sa date d'accueil, un panier déduit reste déduit
	 * (`DistributionLib::restoreCollection()`).
	 */
	public function acceptRestore(): bool {

		$this->expects(['status']);
		return ($this['status'] === Distribution::CANCELED);

	}

	public function assertRestore(): bool {
		return ($this->acceptRestore() and $this->canRestore());
	}

	/**
	 * Le créneau d'un point de retrait à cette date, en paire d'heures : celui que la distribution pose
	 * quand elle en pose un, qui vaut pour tous les points de la date, et sinon celui du point.
	 *
	 * @return array{0: ?string, 1: ?string}
	 */
	public function getPointSlot(\shop\Point $ePoint): array {

		$this->expects(['slotStart', 'slotEnd']);

		if($this['slotStart'] !== NULL) {
			return [$this['slotStart'], $this['slotEnd']];
		}

		if($ePoint->empty()) {
			return [NULL, NULL];
		}

		return [$ePoint['slotStart'], $ePoint['slotEnd']];

	}

	/**
	 * Les créneaux différents des points de la date (`cPoint`, posé par `DistributionLib::fillPoints()`),
	 * dans l'ordre des points : un seul quand la distribution pose le sien ou que ses points ouvrent aux
	 * mêmes heures, aucun quand rien n'en pose.
	 *
	 * @return list<array{0: string, 1: string}>
	 */
	public function getSlots(): array {

		$this->expects(['cPoint']);

		$slots = [];

		foreach($this['cPoint'] as $ePoint) {

			$slot = $this->getPointSlot($ePoint);

			if($slot[0] !== NULL and in_array($slot, $slots, TRUE) === FALSE) {
				$slots[] = $slot;
			}

		}

		if($slots === [] and $this['slotStart'] !== NULL) {
			$slots[] = [$this['slotStart'], $this['slotEnd']];
		}

		return $slots;

	}

	/**
	 * Le créneau de la distribution entière, du premier point qui ouvre au dernier qui ferme : ce que lit
	 * un écran qui ne nomme pas les points (le tableau de bord, la carte du producteur, les courriels des
	 * permanences), là où l'heure d'un seul point dirait à celui de l'autre qu'il arrive trop tard.
	 *
	 * @return array{0: ?string, 1: ?string}
	 */
	public function getSlot(): array {

		$slots = $this->getSlots();

		if($slots === []) {
			return [NULL, NULL];
		}

		return [
			min(array_column($slots, 0)),
			max(array_column($slots, 1))
		];

	}

	/**
	 * Tous les points de la date se tiennent aux mêmes heures : le créneau se dit une fois pour la date,
	 * et non sur chaque point.
	 */
	public function hasSlotShared(): bool {
		return (count($this->getSlots()) <= 1);
	}

	/**
	 * L'instant où la distribution commence, `NULL` quand aucun créneau n'est connu : le jour de
	 * livraison à l'heure que la distribution pose, et sinon à celle du point actif qui ouvre le plus
	 * tôt, la règle de `getPointSlot()`. Passé cet instant, rien ne se commande plus sur la date (`applySlotDeadline()`).
	 *
	 * ⚠️ Les points sont ceux de la date entière (`shopDate['cPoint']`, posé par
	 * `\shop\PointLib::applyToDates()`), jamais `cPoint` de la distribution, qui ne garde que les
	 * points actifs (`DistributionLib::fillPoints()`) : la limite est celle de la date, la même pour
	 * l'adhérent, le bureau et chaque producteur.
	 */
	public function getSlotDeadline(): ?string {

		$this->expects([
			'slotStart',
			'shopDate' => ['deliveryDate', 'cPoint']
		]);

		$slotStart = NULL;

		foreach($this['shopDate']['cPoint'] as $ePoint) {

			if($ePoint->isActive() === FALSE) {
				continue;
			}

			$pointSlotStart = $this->getPointSlot($ePoint)[0];

			if(
				$pointSlotStart !== NULL and
				($slotStart === NULL or $pointSlotStart < $slotStart)
			) {
				$slotStart = $pointSlotStart;
			}

		}

		// Une date sans point actif garde le créneau que la distribution pose, comme dans `getSlots()`.
		if($slotStart === NULL) {
			$slotStart = $this['slotStart'];
		}

		if($slotStart === NULL) {
			return NULL;
		}

		// Le schéma `time` admet HH:MM et HH:MM:SS, et la limite se compare en chaîne à un datetime.
		return $this['shopDate']['deliveryDate'].' '.substr($slotStart, 0, 5).':00';

	}

	/**
	 * Une date limite ramenée au début de la distribution quand elle tombe après : sans créneau connu
	 * elle reste ce qu'elle est, et une date sans limite prend le début du créneau pour limite.
	 */
	public function applySlotDeadline(?string $deadline): ?string {

		$slotDeadline = $this->getSlotDeadline();

		if($slotDeadline === NULL) {
			return $deadline;
		}

		if($deadline === NULL) {
			return $slotDeadline;
		}

		return min($deadline, $slotDeadline);

	}

	/**
	 * La fermeture des commandes de la date, celle que les écrans annoncent : `orderEndAt` de la date
	 * de boutique, bornée par le début de la distribution (`applySlotDeadline()`). L'AMAP écrit déjà la
	 * colonne bornée à chacun de ses gestes (`DistributionLib::getOrderEndWritten()`), mais un créneau
	 * de point changé depuis les écrans de la boutique ne la réécrit pas : la borne se repose donc à la
	 * lecture, et la fermeture peut tomber plus tôt que la colonne.
	 */
	public function getOrderEndAt(): ?string {

		$this->expects([
			'shopDate' => ['orderEndAt']
		]);

		return $this->applySlotDeadline($this['shopDate']['orderEndAt']);

	}

	/**
	 * L'heure de la fermeture que la date porte (`shop\Date.orderEndAt`), `23:59:59` sans elle : celle
	 * qu'un contrat à délai reporte sur son propre jour (`Contract::getOrderDeadline()`), et que sa fiche
	 * annonce (`DistributionLib::getOrderEndTime()`). C'est l'heure de la colonne, sans la borne du
	 * créneau que pose `getOrderEndAt()` : un délai d'un jour ou plus ferme un autre jour que la
	 * distribution, que le créneau ne borne pas.
	 */
	public function getOrderEndTime(): string {

		$this->expects([
			'shopDate' => ['orderEndAt']
		]);

		return ($this['shopDate']['orderEndAt'] === NULL) ? '23:59:59' : substr($this['shopDate']['orderEndAt'], 11);

	}

	/**
	 * La fermeture que la date de boutique porte est passée (`shop\Date::isExpired()`), une date sans
	 * fermeture ne l'étant jamais. L'AMAP ne la réécrit plus (`DistributionLib::prepareOrderEnd()`), si
	 * bien qu'elle peut garder l'heure d'une configuration ou d'un créneau d'avant : la fiche d'un
	 * contrat ne la lit pas (`DistributionLib::getOrderEndTime()`).
	 */
	public function isOrderEndPassed(): bool {

		$this->expects([
			'shopDate' => ['orderEndAt']
		]);

		return (
			$this['shopDate']['orderEndAt'] !== NULL and
			$this['shopDate']->isExpired()
		);

	}

	/**
	 * Les commandes de la date sont ouvertes : la date de boutique est active, et la plus tardive des
	 * fermetures de ses contrats en commande par date (`ordersDeadline`,
	 * `ContractLib::fillOrdersDeadline()`) n'est pas passée, l'instant compris comme dans
	 * `shop\Date::acceptOrder()`. Chaque contrat ferme à son délai, plus tôt ou plus tard que
	 * l'AMAP : la fenêtre de l'AMAP ne dit plus quand les adhérents commandent. Une date qu'aucun de
	 * ces contrats ne couvre n'a pas de commandes à annoncer, ses paniers suivant la limite d'absence
	 * de chaque contrat. L'ouverture de la date n'y entre pas, boutique en ligne allumée ou non : la
	 * grille d'un contrat prend les commandes dès que la date existe
	 * (`SubscriptionDistributionProductLib::getClosed()`), et l'ouverture n'ouvre que la boutique.
	 */
	public function isOrderOpen(): bool {

		$this->expects([
			'ordersDeadline',
			'shopDate' => ['status']
		]);

		return (
			$this['ordersDeadline'] !== NULL and
			$this['shopDate']['status'] === \shop\Date::ACTIVE and
			\Clock::datetime() <= $this['ordersDeadline']
		);

	}

	public static function properties(\PropertyList $l): void {

		// Le créneau borne la fermeture des commandes de la date (`DistributionLib::getOrderEndWritten()`) :
		// commencé à l'ouverture ou avant, il ne laisse aucune fenêtre à la boutique. Le refus se juge
		// ici, sous le champ du créneau, avant que la date ne le refuse par sa fenêtre. Boutique en ligne
		// éteinte, il ne joue pas : l'ouverture n'ouvre rien, la grille d'un contrat et `isOrderOpen()`
		// l'ignorant, et l'écran ne la montre pas, donc aucun geste ne lèverait le refus. L'ouverture de
		// la date recule alors derrière la fermeture (`DistributionLib::getOrderStartWritten()`).
		//
		// ⚠️ La date est celle que le panneau a lue : un créneau posté avec un nouveau jour se juge sur la
		// fenêtre du jour quitté, que `updateDay()` recalcule ensuite depuis la configuration. Les deux
		// diffèrent quand la fenêtre de la date ne suit plus la configuration : configuration changée
		// depuis la naissance de la date, ou fenêtre saisie depuis les écrans de la boutique.
		$l->property('slotStart')
			->addAfterCheck('beforeOrderStart', function(?string $slotStart): bool {

				// Le créneau vidé rend la date au point de retrait, que ce geste ne juge pas.
				if($slotStart === NULL) {
					return TRUE;
				}

				$this->expects(['shopDate' => ['deliveryDate', 'orderStartAt']]);

				$eDate = $this['shopDate'];

				// La comparaison de `shop\Date::orderEndAt.consistency`, la fermeture devant tomber après l'ouverture.
				if(
					$eDate['orderStartAt'] === NULL or
					$eDate['deliveryDate'].' '.substr($slotStart, 0, 5).':00' > $eDate['orderStartAt']
				) {
					return TRUE;
				}

				$this->expects(['amap']);

				return ($this['amap']->conf(Configuration::class)->hasShop() === FALSE);

			});

		// Le créneau propre est une surcharge de celui du point de retrait : les deux heures ensemble,
		// ou aucune des deux, qui rend le point à sa place. La même forme que `Configuration` porte
		// pour la fenêtre de commande.
		$l->property('slotEnd')
			->addAfterCheck('incomplete', function(?string $slotEnd, \PropertyList $l): bool {

				// ⚠️ skipIfInvalid() d'abord : une heure refusée par le schéma n'est pas construite, et
				// expectsBuilt() ajouterait sinon un faux « incomplet » à son refus.
				$l->skipIfInvalid(['slotStart']);
				$l->expectsBuilt('slotStart');

				return (($this['slotStart'] === NULL) === ($slotEnd === NULL));

			})
			// Ne tourne qu'après un `incomplete` accepté : build() quitte la chaîne au premier refus
			// comme au premier saut, donc `slotStart` est ici valide et construit.
			->addAfterCheck('consistency', function(?string $slotEnd): bool {

				if($slotEnd === NULL) {
					return TRUE;
				}

				// Le schéma `time` admet HH:MM et HH:MM:SS, qui ne se comparent pas en chaîne.
				return (substr($this['slotStart'], 0, 5) < substr($slotEnd, 0, 5));

			});

	}

}
?>
