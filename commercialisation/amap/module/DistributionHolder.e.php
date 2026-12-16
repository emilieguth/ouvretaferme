<?php
namespace amap;

class DistributionHolder extends DistributionHolderElement {

	/**
	 * La distribution voyage entière, comme sur `Duty` : `expects()` lève dès qu'un droit lit une
	 * propriété que la sélection n'a pas chargée, et aucun appelant ne peut deviner cette liste. Le
	 * producteur descend avec la sous-sélection que `Referent` porte déjà, le rattachement étant le
	 * même objet des deux côtés.
	 */
	public static function getSelection(): array {

		return parent::getSelection() + [
			'distribution' => Distribution::getSelection(),
			'producer' => ['amap', 'producer', 'status']
		];

	}

	/**
	 * Une désignation se lit partout où se lit la date qu'elle porte : le collectif de l'AMAP. Une
	 * seule règle, celle de `Distribution`.
	 */
	public function canRead(): bool {

		$this->expects(['distribution']);
		return $this['distribution']->canRead();

	}

	/**
	 * ⚠️ Épinglé et non hérité : `canWrite()` retombe sur `canRead()`, qui vaut pour tout le collectif
	 * de l'AMAP, bureau et référent compris (même porte que `Distribution::canRead()`). Dire qui tient
	 * une date engage le collectif, c'est le geste du bureau seul.
	 */
	public function canWrite(): bool {

		$this->expects(['distribution' => ['amap']]);
		return $this['distribution']['amap']->canManage();

	}

	/**
	 * Les trois états qui refusent la désignation, ici et non dans `canWrite()` : `ModuleApi`
	 * n'appelle que les `accept*` (`framework/core/Api.php`), et une règle d'état rangée dans un
	 * `can*` lui serait invisible. Même partage que `Distribution::acceptWrite()`.
	 */
	public function acceptWrite(): bool {

		$this->expects([
			'distribution' => ['status', 'shopDate' => ['deliveryDate']],
			'producer' => ['status']
		]);

		return (
			$this['distribution']->acceptWrite() and
			$this['distribution']->acceptUpdateHolder() and
			$this['producer']['status'] === Producer::ACTIVE
		);

	}

	/**
	 * Les états où la date reste dans le contrat de ses souscriptions, donc dans leur montant : la
	 * livraison tenue, et celle que le producteur a reportée, dont les paniers sont servis ailleurs
	 * sans que rien ne change à ce qui est dû (G9-21, H1). Une livraison annulée en sort, ses paniers
	 * déduits. Une requête qui lit aussi la distribution passe par `getInContractSql()`.
	 */
	public static function getStatusesInContract(): array {
		return [DistributionHolder::ACTIVE, DistributionHolder::POSTPONED];
	}

	/**
	 * La condition d'une date au contrat de ses souscriptions, donc dans leur montant, sur les alias
	 * de la distribution et de la désignation que la requête joint. La date y reste quand son
	 * producteur la livre sur une distribution active, ou quand ses paniers sont servis ailleurs, que
	 * le report vienne de lui (G9-21, H1) ou du bureau qui annule la distribution en reportant
	 * (G9-19 T2) : un panier servi ailleurs ne se déduit pas, quel que soit celui qui l'a déplacé.
	 */
	public static function getInContractSql(string $distribution, string $holder): \Sql {

		return new \Sql('('.$holder.'.status = '.DistributionHolder::model()->format(DistributionHolder::POSTPONED).' OR ('.$holder.'.status = '.DistributionHolder::model()->format(DistributionHolder::ACTIVE).' AND '.$distribution.'.status = '.Distribution::model()->format(Distribution::ACTIVE).'))');

	}

	/**
	 * Le pendant de `getInContractSql()` : la date que le contrat a perdue, parce que son producteur a
	 * annulé sa livraison, ou parce que le collectif a annulé la distribution sans en reporter les
	 * paniers. `<=>` compare aussi l'absence de désignation, qu'une jointure à gauche rend `NULL`.
	 */
	public static function getWithdrawnSql(string $distribution, string $holder): \Sql {

		return new \Sql('('.$holder.'.status = '.DistributionHolder::model()->format(DistributionHolder::CANCELED).' OR ('.$distribution.'.status = '.Distribution::model()->format(Distribution::CANCELED).' AND NOT ('.$holder.'.status <=> '.DistributionHolder::model()->format(DistributionHolder::POSTPONED).')))');

	}

	/**
	 * Les états où le producteur reste désigné sur la date, quoi qu'il en ait fait : ce que le panneau
	 * de sa fiche coche et ce que la saison suivante reconduit. Une date proposée qu'il n'a pas encore
	 * acceptée, ou qu'il a refusée, ne l'est pas.
	 */
	public static function getStatusesDesignated(): array {
		return [DistributionHolder::ACTIVE, DistributionHolder::POSTPONED, DistributionHolder::CANCELED];
	}

	/**
	 * Le producteur annule sa livraison tant qu'il la tient, sur une distribution que le
	 * collectif n'a pas annulée, jusqu'au jour même : c'est le jour où le gel ou la panne se
	 * découvrent (planche glacon-9, thème 7). Le droit est celui de sa structure, que la page tient
	 * par `canWrite()`, `acceptWrite()` et `canSelling()`, comme pour la création des ventes.
	 */
	public function acceptCancel(): bool {

		$this->expects([
			'status',
			'distribution' => ['status', 'shopDate' => ['deliveryDate']]
		]);

		return (
			$this['status'] === DistributionHolder::ACTIVE and
			$this['distribution']['status'] === Distribution::ACTIVE and
			$this['distribution']['shopDate']['deliveryDate'] >= \Clock::date()
		);

	}

	/**
	 * La clé d'alerte d'une livraison que `acceptCancel()` refuse, lue sur la livraison telle que la
	 * page ou le verrou l'a relue : la distribution annulée par le bureau, puis la date passée, puis
	 * `$changed`, ce que le geste dit quand quelqu'un d'autre a annulé ou reporté la livraison. La page
	 * et `DistributionHolderLib` disent ainsi la même chose avant et sous le verrou.
	 *
	 * La distribution passe avant `$changed` : le bureau qui annule la distribution peut laisser la
	 * livraison telle quelle, et seul l'état de la distribution dit que le geste venait de lui.
	 */
	public function getCancelRefusal(string $changed): string {

		$this->expects([
			'distribution' => ['status', 'shopDate' => ['deliveryDate']]
		]);

		if($this['distribution']['status'] === Distribution::CANCELED) {
			return 'status.distributionCanceled';
		}

		if($this['distribution']['shopDate']['deliveryDate'] < \Clock::date()) {
			return 'status.past';
		}

		return $changed;

	}

	/**
	 * La livraison reportée part sur une date qui précède la sienne : elle est avancée, et non
	 * reportée. Le sens se lit sur les deux jours tels qu'ils sont, et non au moment du report : un
	 * jour se déplace après coup (`DistributionLib::updateDay()`). Même règle que
	 * `SubscriptionDistribution::isAdvanced()`, sur la date que `DistributionHolderLib::fillPostponedTo()`
	 * pose.
	 */
	public function isAdvanced(): bool {

		$this->expects(['postponedTo']);

		if($this['postponedTo']->empty()) {
			return FALSE;
		}

		// Attendues en second : `expects()` refuse un délégué vide, et une livraison reportée sans
		// panier n'a pas de date d'accueil à lire.
		$this->expects(['postponedTo' => ['shopDate' => ['deliveryDate']], 'distribution' => ['shopDate' => ['deliveryDate']]]);

		return ($this['postponedTo']['shopDate']['deliveryDate'] < $this['distribution']['shopDate']['deliveryDate']);

	}

	/**
	 * Une date proposée attend encore sa réponse sur une distribution que le collectif n'a pas annulée
	 * et qui n'est pas passée, d'un producteur que l'AMAP compte encore :
	 * `DistributionHolderLib::fillPostponedTo()` la range alors parmi les dates attendues. Aucun geste
	 * n'y répond plus, le report ayant été retiré, et la lecture part avec l'état `PROPOSED`.
	 */
	public function acceptAnswer(): bool {

		$this->expects([
			'status',
			'distribution' => ['status', 'shopDate' => ['deliveryDate']],
			'producer' => ['status']
		]);

		return (
			$this['status'] === DistributionHolder::PROPOSED and
			$this['distribution']['status'] === Distribution::ACTIVE and
			$this['distribution']['shopDate']['deliveryDate'] >= \Clock::date() and
			$this['producer']['status'] === Producer::ACTIVE
		);

	}

	/**
	 * Le bureau retire une date tenue tant qu'aucun adhérent n'y a de panier et qu'aucune livraison du
	 * producteur n'y est reportée (`subscribed`, posé par la lecture de
	 * `DistributionHolderLib::synchronizeByProducer()`) : un panier signé ou reporté vers elle se doit,
	 * seul le producteur peut l'annuler ou le reporter, et un report l'a annoncée aux adhérents. Une
	 * date proposée ou refusée n'engage aucun panier, et l'état en admet le retrait même sur une
	 * distribution annulée, d'où l'absence de `acceptWrite()` hors de la date tenue. Une livraison
	 * annulée ou reportée garde la trace de ce qui est arrivé à ses paniers.
	 */
	public function acceptDelete(): bool {

		$this->expects(['status']);

		// `subscribed` n'est attendue que sur une date tenue : la réponse ne dépend d'aucun panier
		// ailleurs, et une lecture qui ne porte que des dates proposées n'a pas à la poser.
		return match($this['status']) {
			DistributionHolder::ACTIVE => ($this->acceptWrite() and $this->expects(['subscribed'])['subscribed'] === FALSE),
			DistributionHolder::PROPOSED, DistributionHolder::REFUSED => TRUE,
			DistributionHolder::CANCELED, DistributionHolder::POSTPONED => FALSE
		};

	}

	public static function properties(\PropertyList $l): void {

		// Le POST est contournable : rien dans le schéma ne dit que cette date est ouverte à la
		// désignation pour ce producteur. La liste que le panneau a proposée le dit, et c'est elle qui
		// juge.
		$l->property('distribution')
			->addAfterCheck('designable', function(Distribution $eDistribution): bool {

				$this->expects(['cDistributionDesignable']);

				return $this['cDistributionDesignable']->offsetExists($eDistribution['id']);

			});

		// Même raison pour « Choisir des producteurs » d'une date : la liste des producteurs actifs
		// de l'AMAP que le panneau a proposée juge (`DistributionHolderLib::prepareProducers()`).
		$l->property('producer')
			->addAfterCheck('designable', function(Producer $eProducer): bool {

				$this->expects(['cProducerDesignable']);

				return $this['cProducerDesignable']->offsetExists($eProducer['id']);

			});

	}

}
?>
