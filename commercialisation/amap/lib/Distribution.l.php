<?php
namespace amap;

/**
 * Les distributions d'une AMAP : le calendrier du collectif.
 *
 * Une distribution est adossée à une `shop\Date` (`UNIQUE(shopDate)`) qui porte le jour, la fenêtre de
 * commande et les points de retrait ; la distribution porte ce qui appartient au collectif, son statut
 * et, le cas échéant, un créneau propre. Rien ne tient la paire en base, aucune clé
 * étrangère : la date naît d'abord, la distribution ensuite, dans une transaction ouverte ici.
 */
class DistributionLib extends DistributionCrud {

	/**
	 * Le chemin de chaque élément de l'AMAP sans rattachement jusqu'à la colonne `amap` qui porte sa structure
	 * (`getAmapById()`), `structure` pour la fiche d'un adhérent.
	 */
	const ELEMENT_PATHS = [
		'amap\\Distribution' => [],
		'amap\\Configuration' => [],
		'amap\\Membership' => [],
		'amap\\Duty' => ['distribution'],
		'amap\\Volunteer' => ['duty', 'distribution'],
		'selling\\Customer' => [],
	];

	/**
	 * L'AMAP d'un élément lu par l'identifiant de la requête, avant qu'aucune structure ne soit ouverte, vide si rien
	 * ne répond. La lecture n'ouvre rien et ne
	 * rend que l'identifiant de l'AMAP.
	 */
	public static function getAmapById(string $module, ?int $id): \structure\Structure {

		if($id === NULL) {
			return new \structure\Structure();
		}

		$path = self::ELEMENT_PATHS[$module];
		$column = ($module === 'selling\\Customer') ? 'structure' : 'amap';

		$select = [$column];

		foreach(array_reverse($path) as $property) {
			$select = [$property => $select];
		}

		$e = $module::model()
			->select($select)
			->whereId($id)
			->get();

		foreach($path as $property) {

			if($e->empty()) {
				break;
			}

			$e = $e[$property];

		}

		return $e->empty() ? new \structure\Structure() : $e[$column];

	}

	/**
	 * Ouvre l'AMAP d'un élément pour la page qui le lit, puis le lit, par `$read` ou par l'identifiant
	 * (`connectAmap()`).
	 */
	public static function readByElement(string $module, ?int $id, ?\Closure $read = NULL, bool $customer = FALSE): \Element {

		$eStructureAmap = self::getAmapById($module, $id);

		if($eStructureAmap->empty()) {
			throw new \NotExistsAction($module.' #'.$id);
		}

		self::connectAmap(\structure\StructureLib::getById($eStructureAmap), $customer);

		return $read === NULL ? ($module.'Lib')::getById($id) : $read();

	}

	/**
	 * Ouvre l'AMAP d'une sélection de dates, par la première (`connectAmap()`) : la lecture gardée de la sélection
	 * ne rend ensuite que des dates de cette AMAP, et chacune passe ensuite le droit de l'action.
	 */
	public static function connectAmapByIds(array $ids): void {

		$id = (int)(array_values($ids)[0] ?? 0);

		$eStructureAmap = self::getAmapById('amap\\Distribution', $id ?: NULL);

		if($eStructureAmap->empty()) {
			throw new \NotExistsAction('amap\Distribution');
		}

		self::connectAmap(\structure\StructureLib::getById($eStructureAmap));

	}

	/**
	 * Ouvre l'AMAP pour la page d'un de ses éléments, avant de le lire : pour son bureau et ses référents
	 * (`canAmapCollective()`), et, si `$customer`, pour l'adhérent dont la fiche passe la porte. Sans aucun de ces
	 * droits, rien ne s'ouvre et l'élément est introuvable. Seul qui peut lire l'AMAP la fait migrer.
	 */
	public static function connectAmap(\structure\Structure $eStructureAmap, bool $customer = FALSE): void {

		if($eStructureAmap->empty() or $eStructureAmap->isAmap() === FALSE) {
			throw new \NotExistsAction('structure\Structure #'.($eStructureAmap['id'] ?? ''));
		}

		if($eStructureAmap->canAmapCollective() === FALSE) {

			$eCustomer = $customer ? \selling\CustomerLib::getByUserAndStructure(\user\ConnectionLib::getOnline(), $eStructureAmap) : new \selling\Customer();

			if($eCustomer->empty() or $eCustomer->canPublic() === FALSE) {
				throw new \NotExistsAction('structure\Structure #'.$eStructureAmap['id']);
			}

		}

		\structure\StructureLib::connectDatabase($eStructureAmap, migrate: $eStructureAmap->canRead());

	}

	/**
	 * La durée que propose « Poser les dates », en semaines, depuis la première date
	 * (`getCollectionEnd()`). Une année civile compte un ou deux jours de plus : mesurée ainsi, la
	 * période proposée ne compterait plus le même nombre de fois le jour de distribution.
	 */
	const COLLECTION_WEEKS = 52;

	/** Les dates que l'écran des distributions montre sous la fiche, sur le modèle de `DashboardLib::NEXT`. */
	const int COMING = 2;

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['slotStart', 'slotEnd'];
	}

	/**
	 * ⚠️ L'ordre compte : l'étape `consistency` de `slotEnd` (`Distribution::properties()`) lit
	 * `slotStart`, qui doit donc être construit avant elle. Même contrainte, même raison que
	 * `ConfigurationLib::getPropertiesWindow()`.
	 */
	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['slotStart', 'slotEnd'];
	}

	/**
	 * ⚠️ La jointure n'est pas un doublon de la sous-sélection `shopDate` : une propriété déléguée part
	 * en **requête séparée**, sans alias dans celle-ci, donc ni le tri ni le filtre par jour ne
	 * pourraient s'y appuyer. Le jour n'est pas une colonne de la distribution, et une date décalée doit
	 * se ranger à son nouveau jour.
	 */
	public static function getByAmap(\structure\Structure $eStructure): \Collection {

		$eStructure->expects(['id']);

		return Distribution::model()
			->select(Distribution::getSelection())
			->join(\shop\Date::model(), 'm1.shopDate = m2.id')
			->whereAmap($eStructure)
			->sort(new \Sql('m2.deliveryDate ASC, m1.id ASC'))
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Les jours de distribution de l'AMAP, passés et annulés compris, une fois chacun et dans l'ordre :
	 * le calendrier sur lequel se compte le rythme d'un producteur
	 * (`DistributionHolderLib::getRhythmDates()`).
	 */
	public static function getDeliveryDatesByAmap(\structure\Structure $eStructure): array {

		$eStructure->expects(['id']);

		$dates = Distribution::model()
			->select(['shopDate' => ['deliveryDate']])
			->whereAmap($eStructure)
			->getCollection()
			->makeArray(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate']);

		$dates = array_values(array_unique($dates));
		sort($dates);

		return $dates;

	}

	/**
	 * `distributionsDesignable` sur chaque producteur : le nombre de distributions actives et à venir
	 * de son AMAP, celles que le panneau de ses dates propose (`getUpcomingByAmap()`, sur le même
	 * `CURRENT_DATE`). À zéro, « Choisir mes dates » ne s'offre nulle part (`Producer::acceptUpdateDates()`).
	 * Une lecture pour toutes les AMAP de la collection.
	 */
	public static function fillDistributionsDesignableByProducers(\Collection $cProducer): void {

		if($cProducer->empty()) {
			return;
		}

		$cDistribution = Distribution::model()
			->select([
				'amap',
				'distributions' => new \Sql('COUNT(*)', 'int')
			])
			->join(\shop\Date::model(), 'm1.shopDate = m2.id AND m2.deliveryDate >= CURRENT_DATE')
			->whereAmap('IN', $cProducer->getColumnCollection('amap'))
			->where('m1.status', Distribution::ACTIVE)
			->group('m1.amap')
			->getCollection(NULL, NULL, 'amap');

		foreach($cProducer as $eProducer) {
			$eProducer['distributionsDesignable'] = $cDistribution->offsetExists($eProducer['amap']['id']) ? $cDistribution[$eProducer['amap']['id']]['distributions'] : 0;
		}

	}

	/**
	 * Les dates que le panneau de la fiche producteur peut proposer : actives et à venir. Une date
	 * passée ou annulée ne se désigne plus (`Distribution::acceptUpdateHolder()`), et sort donc de la
	 * liste plutôt que de s'y afficher désactivée.
	 *
	 * `$onlyActive = FALSE` rend **toutes les dates à venir, annulées comprises** : c'est le
	 * calendrier publié sur le site de l'AMAP, où une date annulée s'affiche marquée plutôt que de
	 * disparaître. `$properties` décide les colonnes qu'une page publique fait lire, la sélection
	 * complète restant le défaut.
	 */
	public static function getUpcomingByAmap(\structure\Structure $eStructure, array $properties = [], bool $onlyActive = TRUE): \Collection {

		$eStructure->expects(['id']);

		return Distribution::model()
			->select($properties ?: Distribution::getSelection())
			->join(\shop\Date::model(), 'm1.shopDate = m2.id AND m2.deliveryDate >= CURRENT_DATE')
			->whereAmap($eStructure)
			->where('m1.status', Distribution::ACTIVE, if: $onlyActive)
			->sort(new \Sql('m2.deliveryDate ASC, m1.id ASC'))
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Les dates dont les ventes peuvent être dues à ce passage, toutes AMAP confondues (A2) : actives,
	 * pas encore passées (R7, une date passée se saute et ne se rattrape plus), et livrées avant
	 * aujourd'hui plus le plus long délai de la table.
	 *
	 * La borne est large exprès : le délai d'une date se décide par producteur, sur ses seuls contrats
	 * engagés (R8, `SubscriptionDistributionLib::getSaleTerms()`), et ne se connaît donc pas avant
	 * d'avoir lu les engagements. Le maximum de la table est le seul nombre qui ne peut écarter aucune
	 * date due, et il évite de lire les engagements de toute la saison à venir. La date limite de
	 * l'adhérent ne fait que retarder une vente (`SaleLib::getDueAt()`) : elle n'élargit pas la borne.
	 * Elle vaut au moins un jour : la date du lendemain reste candidate quand tous les délais valent 0,
	 * puisque la fin de ses commandes s'annonce la veille (`SaleLib::announceEndedByDistributions()`).
	 */
	public static function getForSales(): \Collection {

		// Une table sans contrat rend un maximum nul, lu 0, que le plancher porte à un jour.
		$saleDelay = (int)Contract::model()
			->select(['saleDelayMax' => new \Sql('MAX(saleDelay)')])
			->get()['saleDelayMax'];

		// La tâche balaie toutes les AMAP sans en ouvrir aucune
		return Distribution::model()
			->select(Distribution::getSelection())
			->join(\shop\Date::model(), 'm1.shopDate = m2.id')
			// Aucun index ne porte `status` : la tâche balaie amapDistribution, et la fenêtre de dates borne m2.
			->where('m1.status', Distribution::ACTIVE)
			->where('m2.deliveryDate', '>=', \Clock::date())
			->where('m2.deliveryDate', '<', date('Y-m-d', \Clock::shift('+'.(max($saleDelay, 1) + 1).' days')))
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Les distributions actives de l'AMAP dont la livraison tombe entre aujourd'hui et `$dateEnd`
	 * inclus : la fenêtre que les deux passes de nuit de `DutyLib` balaient.
	 *
	 * C'est une fenêtre et non une égalité stricte sur le jour du délai : une nuit de cron sautée
	 * décale l'envoi au lieu de le supprimer, et un poste posé tardivement par le report de la liste
	 * du collectif y entre encore. Ce que l'envoi ne recommence pas vient de la marque qu'il pose,
	 * pas de la borne.
	 *
	 * ⚠️ `$dateEnd` part **verbatim** dans le `ON`, que le cadriciel ne prépare pas : le refus est
	 * celui de `getByPeriod()`, qui borne de la même façon.
	 */
	public static function getByAmapUntil(\structure\Structure $eStructure, string $dateEnd): \Collection {

		$eStructure->expects(['id']);

		if(\Filter::check('date', $dateEnd) === FALSE) {
			throw new \NotExpectedAction('Invalid window bound.');
		}

		return Distribution::model()
			->select(Distribution::getSelection())
			->join(\shop\Date::model(), 'm1.shopDate = m2.id AND m2.deliveryDate BETWEEN CURRENT_DATE AND \''.$dateEnd.'\'')
			->whereAmap($eStructure)
			->where('m1.status', Distribution::ACTIVE)
			->sort(new \Sql('m2.deliveryDate ASC, m1.id ASC'))
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Les distributions actives de l'AMAP dont la livraison tombe entre ces deux jours inclus, la
	 * fenêtre de l'e-mail de la distribution. Les deux bornes arrivent en argument : la passe lit son
	 * jour sur `\Clock`, qu'un test fige, là où `getByAmapUntil()` lit celui de la base.
	 */
	public static function getByAmapBetween(\structure\Structure $eStructure, string $dateStart, string $dateEnd): \Collection {

		$eStructure->expects(['id']);

		return Distribution::model()
			->select(Distribution::getSelection())
			->join(\shop\Date::model(), 'm1.shopDate = m2.id')
			->whereAmap($eStructure)
			->where('m1.status', Distribution::ACTIVE)
			->where('m2.deliveryDate', '>=', $dateStart)
			->where('m2.deliveryDate', '<=', $dateEnd)
			->sort(new \Sql('m2.deliveryDate ASC, m1.id ASC'))
			->getCollection(NULL, NULL, 'id');

	}

	public static function getByPeriod(\structure\Structure $eStructure, string $periodStart, string $periodEnd): \Collection {

		if(
			\Filter::check('date', $periodStart) === FALSE or
			\Filter::check('date', $periodEnd) === FALSE
		) {
			throw new \NotExpectedAction('Invalid period bounds.');
		}

		return Distribution::model()
			->select(Distribution::getSelection())
			->join(\shop\Date::model(), 'm1.shopDate = m2.id AND m2.deliveryDate BETWEEN \''.$periodStart.'\' AND \''.$periodEnd.'\'')
			->whereAmap($eStructure)
			->sort(new \Sql('m2.deliveryDate ASC, m1.id ASC'))
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Les distributions actives de l'AMAP passées entre ces deux jours inclus, dont ce qui reste
	 * impayé n'a pas encore été rappelé (`RemindLib::remindUnpaid()`), et celles des dates de
	 * `$cShopDateLate`, où une vente livrée au rattrapage reste à rappeler
	 * (`RemindUnpaidLib::getUnpaidLateShopDates()`). `inWindow` sépare les premières, dont tout se
	 * rappelle, des secondes, dont seules les ventes se rappellent : leurs factures et leurs échéances
	 * sont parties avec la relance de la distribution, ou ont passé leurs trente jours.
	 *
	 * Chacune porte `deliveryDateBefore`, le jour de la distribution active qui la précède, `NULL` pour
	 * la première de l'AMAP : les échéances échues entre les deux lui appartiennent.
	 */
	public static function getUnpaidDue(\structure\Structure $eStructure, string $dateStart, string $dateEnd, \Collection $cShopDateLate = new \Collection()): \Collection {

		if(
			\Filter::check('date', $dateStart) === FALSE or
			\Filter::check('date', $dateEnd) === FALSE
		) {
			throw new \NotExpectedAction('Invalid window bounds.');
		}

		$inWindow = 'm2.deliveryDate BETWEEN '.Distribution::model()->format($dateStart).' AND '.Distribution::model()->format($dateEnd).' AND m1.unpaidEmailedAt IS NULL';

		return Distribution::model()
			->select(Distribution::getSelection() + [
				'deliveryDateBefore' => new \Sql(new DistributionModel()
					->select(['deliveryDateBefore' => new \Sql('MAX(s2.deliveryDate)', 'date')])
					->join(new \shop\DateModel(), 's1.shopDate = s2.id')
					->where('s1.amap', new \Sql('m1.amap'))
					->where('s1.status', Distribution::ACTIVE)
					->where('s2.deliveryDate', '<', new \Sql('m2.deliveryDate'))
					->getSql(), 'date'),
				'inWindow' => new \Sql($inWindow, 'bool')
			])
			->join(\shop\Date::model(), 'm1.shopDate = m2.id')
			->whereAmap($eStructure)
			->where('m1.status', Distribution::ACTIVE)
			->or(
				fn() => $this->where($inWindow),
				fn() => $this->where('m1.shopDate', 'IN', $cShopDateLate)
			)
			->sort(new \Sql('m2.deliveryDate ASC, m1.id ASC'))
			->getCollection(NULL, NULL, 'id');

	}

	public static function getByShopDate(\shop\Date $eDate): Distribution {

		return Distribution::model()
			->select(Distribution::getSelection())
			->whereShopDate($eDate)
			->get();

	}

	/**
	 * Le nombre de distributions à venir qui se retirent à ce point. La condition sur la date vit dans
	 * le `ON` et non dans le `WHERE`, et les deux tables sont dans la base commune : `amap` n'est pas un
	 * package de structure.
	 */
	public static function countUpcomingByPoint(\shop\Point $ePoint): int {

		$ePoint->expects(['id']);

		return Distribution::model()
			->join(\shop\Date::model(), 'm1.shopDate = m2.id AND m2.deliveryDate >= CURRENT_DATE AND JSON_CONTAINS(m2.points, \''.(int)$ePoint['id'].'\')')
			->where('m1.status', Distribution::ACTIVE)
			->count();

	}

	/**
	 * Les points de retrait de chaque distribution (`cPoint`), ceux de sa date de boutique, indexés par
	 * identifiant et dans l'ordre où la boutique les range : une date naît avec le point par défaut de
	 * l'AMAP (`getCollectionPointsNew()`), que le bureau change ensuite, et une date posée avant le
	 * 2026-11-21 en porte autant que l'AMAP en tenait alors, chacun avec son créneau (G10-05). Une
	 * lecture pour toute la collection.
	 *
	 * Seuls les points actifs restent : supprimer un point (`PointLib::delete()`) le laisse dans
	 * `shopDate.points`, et l'écran annoncerait une distribution dans un lieu que l'AMAP ne tient plus.
	 * Une souscription restée sur ce point se sert au point de la date (`Subscription::getPointAmong()`).
	 */
	public static function fillPoints(\Collection $cDistribution): void {

		if($cDistribution->empty()) {
			return;
		}

		\shop\PointLib::applyToDates($cDistribution->getColumnCollection('shopDate'));

		foreach($cDistribution as $eDistribution) {
			$eDistribution['cPoint'] = $eDistribution['shopDate']['cPoint']->find(fn(\shop\Point $ePoint) => $ePoint->isActive());
		}

	}

	/**
	 * Le point où se tient chaque date quand ce n'est pas le point par défaut de l'AMAP (`ePointElsewhere`),
	 * que le calendrier marque et que la ligne nomme ; un point vide sinon. Lit les `cPoint` que
	 * `fillPoints()` a posés. Une date qui porte plusieurs points, dont le point par défaut, s'y tient ;
	 * une date qui en porte plusieurs sans lui, état d'avant le 2026-11-21, prend le premier, dans l'ordre
	 * de la boutique. Une AMAP à un seul point ne marque rien sans le demander : `cPoint` ne garde que des
	 * points actifs de l'AMAP, donc ce seul point, qui est aussi celui par défaut.
	 */
	public static function fillPointElsewhere(\Collection $cDistribution, \shop\Point $ePointDefault): void {

		foreach($cDistribution as $eDistribution) {

			$eDistribution->expects(['cPoint']);

			if(
				$eDistribution['cPoint']->empty() or
				$eDistribution['cPoint']->offsetExists($ePointDefault['id'])
			) {
				$eDistribution['ePointElsewhere'] = new \shop\Point();
			} else {
				$eDistribution['ePointElsewhere'] = $eDistribution['cPoint']->first();
			}

		}

	}

	/**
	 * La légende des points de retrait du calendrier : le point par défaut, puis chaque autre point dans
	 * l'ordre de `getCollectionPoints()`, avec le nombre des dates montrées qui s'y tiennent, annulées et
	 * passées comprises comme les marques que la légende désigne. Un point sans date ne s'y nomme pas.
	 * Rien quand aucune date n'est ailleurs qu'au point par défaut : le calendrier ne porte alors aucune
	 * marque à expliquer. Lit `ePointElsewhere` (`fillPointElsewhere()`).
	 *
	 * @return list<array{point: \shop\Point, dates: int, elsewhere: bool}>
	 */
	public static function getPointLegend(\Collection $cDistribution, \Collection $cPoint, \shop\Point $ePointDefault): array {

		$counts = [];
		$default = 0;

		foreach($cDistribution as $eDistribution) {

			$eDistribution->expects(['cPoint', 'ePointElsewhere']);

			if($eDistribution['ePointElsewhere']->notEmpty()) {
				$id = $eDistribution['ePointElsewhere']['id'];
				$counts[$id] = ($counts[$id] ?? 0) + 1;
			} else if($eDistribution['cPoint']->notEmpty()) {
				$default++;
			}

		}

		if($counts === []) {
			return [];
		}

		$legend = [];

		if($default > 0) {
			$legend[] = ['point' => $ePointDefault, 'dates' => $default, 'elsewhere' => FALSE];
		}

		foreach($cPoint as $ePoint) {

			if(isset($counts[$ePoint['id']])) {
				$legend[] = ['point' => $ePoint, 'dates' => $counts[$ePoint['id']], 'elsewhere' => TRUE];
			}

		}

		return $legend;

	}

	/**
	 * Ce que l'écran dit de l'AMAP, compté une fois ici sur toutes ses dates : la phrase de tête et le
	 * choix entre le calendrier et le bloc d'appel se lisent dedans. Les dates viennent de la date de
	 * boutique, une distribution décalée comptant à son nouveau jour.
	 *
	 * `upcoming` et `last` ne retiennent que les distributions actives : ce sont elles que le bloc
	 * d'appel attend et date. `upcomingAll`, `canceledUpcoming` et `lastUpcoming` prennent toutes les
	 * dates à venir, annulées comprises, comme le calendrier qui les montre et la ligne qui le résume.
	 * `month` est le premier jour du mois en cours, d'où part le calendrier.
	 */
	public static function getSummary(\Collection $cDistribution): array {

		$today = \Clock::date();

		$dates = [];
		$datesUpcoming = [];
		$upcomingAll = 0;
		$canceledUpcoming = 0;
		$lastUpcoming = NULL;

		foreach($cDistribution as $eDistribution) {

			$date = $eDistribution['shopDate']['deliveryDate'];

			if($date >= $today) {

				$upcomingAll++;
				$lastUpcoming = max($lastUpcoming ?? $date, $date);

				if($eDistribution['status'] === Distribution::CANCELED) {
					$canceledUpcoming++;
				}

			}

			if($eDistribution['status'] !== Distribution::ACTIVE) {
				continue;
			}

			$dates[] = $date;

			if($date >= $today) {
				$datesUpcoming[] = $date;
			}

		}

		return [
			'today' => $today,
			'month' => substr($today, 0, 7).'-01',
			'count' => $cDistribution->count(),
			'active' => count($dates),
			'upcoming' => count($datesUpcoming),
			'upcomingAll' => $upcomingAll,
			'canceledUpcoming' => $canceledUpcoming,
			'lastUpcoming' => $lastUpcoming,
			'last' => ($dates === []) ? NULL : max($dates)
		];

	}

	/**
	 * Les distributions que l'écran montre, dans l'ordre de la collection : celles du mois en cours et
	 * des suivants, toutes avec « Mois passés » (`$past`), toutes aussi quand aucune n'est à venir, le
	 * calendrier disant alors le passé seul (décidé le 2026-11-21).
	 */
	public static function getShown(\Collection $cDistribution, array $summary, bool $past): \Collection {

		if($past or $summary['upcomingAll'] === 0) {
			return $cDistribution;
		}

		return $cDistribution->find(fn(Distribution $eDistribution) => ($eDistribution['shopDate']['deliveryDate'] >= $summary['month']), clone: FALSE);

	}

	/** Si une distribution tombe avant le mois en cours, ce que « Mois passés » montrerait de plus. */
	public static function hasBeforeMonth(\Collection $cDistribution, array $summary): bool {

		return $cDistribution->find(fn(Distribution $eDistribution) => ($eDistribution['shopDate']['deliveryDate'] < $summary['month']), limit: 1)->notEmpty();

	}

	/**
	 * Pose `withYear` sur des distributions, quel que soit l'écran, la feuille ou l'e-mail qui les
	 * montre : une date porte son année quand elle ne tombe pas l'année en cours (décidé le
	 * 2026-11-21, une seule règle de l'année). Une distribution vide n'a pas de date et reste telle
	 * quelle.
	 */
	public static function fillWithYear(\Collection $cDistribution): void {

		$today = \Clock::date();

		foreach($cDistribution as $eDistribution) {

			if($eDistribution->notEmpty()) {
				$eDistribution['withYear'] = self::isOutsideYear($eDistribution['shopDate']['deliveryDate'], $today);
			}

		}

	}

	/** Si la date tombe une autre année que celle de `$today`. */
	public static function isOutsideYear(string $date, string $today): bool {
		return (substr($date, 0, 4) !== substr($today, 0, 4));
	}

	/**
	 * Les distributions qui restent à tenir, annulées comprises : la saison à venir se lit d'un bloc,
	 * et c'est la seule liste d'où l'on rétablit une date annulée avant qu'elle ne tombe dans un mois
	 * écoulé.
	 */
	public static function getUpcoming(\Collection $cDistribution, string $today): \Collection {

		return $cDistribution->find(fn(Distribution $eDistribution) => ($eDistribution['shopDate']['deliveryDate'] >= $today), clone: FALSE);

	}

	/**
	 * La distribution que l'écran ouvre : la prochaine à tenir. Une saison dont tout est passé ou annulé
	 * n'en ouvre aucune, et rend un élément vide.
	 */
	public static function calculateUnfolded(\Collection $cDistributionUpcoming): Distribution {

		return $cDistributionUpcoming->find(
			fn(Distribution $eDistribution) => ($eDistribution['status'] === Distribution::ACTIVE),
			limit: 1,
			clone: FALSE,
			default: new Distribution()
		);

	}

	/**
	 * Les distributions qui suivent celle que l'écran met en avant, toutes quand il n'en met aucune
	 * (sélection, saison dont tout est annulé).
	 */
	public static function getFollowing(\Collection $cDistributionUpcoming, Distribution $eDistributionUnfolded): \Collection {

		return $cDistributionUpcoming->find(fn(Distribution $eDistribution) => ($eDistribution->is($eDistributionUnfolded) === FALSE), clone: FALSE);

	}

	/**
	 * Les dates qui suivent la fiche, en onglets après elle sur l'écran des distributions
	 * (`DistributionUi::getComing()`), annulées comprises : une date annulée garde sa place et dit où
	 * vont ses paniers. Une annulée qui précède la fiche ne la suit pas. Au-delà, le calendrier les
	 * porte. Aucune sans fiche.
	 */
	public static function getComing(\Collection $cDistributionUpcoming, Distribution $eDistributionUnfolded): \Collection {

		$cDistributionComing = new \Collection();
		$after = FALSE;

		foreach($cDistributionUpcoming as $eDistribution) {

			if($after) {

				$cDistributionComing[$eDistribution['id']] = $eDistribution;

				if($cDistributionComing->count() === self::COMING) {
					break;
				}

			} else if($eDistribution->is($eDistributionUnfolded)) {
				$after = TRUE;
			}

		}

		return $cDistributionComing;

	}

	/**
	 * Le calendrier des dates qu'un producteur tient, de celles que le bureau lui a annulées et de
	 * celles où il a annulé sa livraison, à la suite (`getCalendar()`), sans les mois où l'AMAP n'a
	 * aucune distribution à venir (`$cDistributionUpcoming`, `getUpcomingByAmap()` annulées
	 * comprises) : les mois sans distribution entre deux périodes ne se lisent pas comme autant de
	 * trous. Un mois où l'AMAP distribue sans lui garde sa page, et une date annulée garde la sienne,
	 * seule dans son mois comprise (G11-05).
	 *
	 * Chaque date porte `skipped`, vrai sur celles de `$cDistributionSkipped` : la distribution y reste
	 * active, son statut ne dit donc pas que le producteur n'y livre pas.
	 *
	 * @return list<array{month: string, offset: int, days: array<int, Distribution>}>
	 */
	public static function getHeldMonths(\Collection $cDistributionHeld, \Collection $cDistributionCanceled, \Collection $cDistributionSkipped, \Collection $cDistributionUpcoming): array {

		foreach([$cDistributionHeld, $cDistributionCanceled] as $cDistributionKept) {
			foreach($cDistributionKept as $eDistribution) {
				$eDistribution['skipped'] = FALSE;
			}
		}

		foreach($cDistributionSkipped as $eDistribution) {
			$eDistribution['skipped'] = TRUE;
		}

		// Les listes sont indexées par rang, d'où `mergeCollection()`, qui renumérote, et non
		// `appendCollection()`, qui garderait la première date tenue à la place de la première annulée.
		$cDistribution = new \Collection();
		$cDistribution->mergeCollection($cDistributionHeld);
		$cDistribution->mergeCollection($cDistributionCanceled);
		$cDistribution->mergeCollection($cDistributionSkipped);
		$cDistribution->sort(['shopDate' => ['deliveryDate']]);

		$monthsAmap = [];

		foreach($cDistributionUpcoming as $eDistribution) {
			$monthsAmap[substr($eDistribution['shopDate']['deliveryDate'], 0, 7)] = TRUE;
		}

		return array_values(array_filter(
			self::getCalendar($cDistribution),
			fn(array $sheet) => array_key_exists($sheet['month'], $monthsAmap)
		));

	}

	/**
	 * Le calendrier d'un producteur, préparé une fois pour son écran (`page/index.p.php`) et pour sa
	 * fiche vue du collectif (`page/producer.p.php`) : ses dates tenues (`$cDistributionHeld`), celles
	 * que le bureau lui a annulées, à leur place parmi les siennes (G11-05), celles où il a annulé sa
	 * livraison (`DistributionHolderLib::getSkippedUpcomingByProducer()`), et les mois où l'AMAP
	 * distribue (`getHeldMonths()`). Les distributions à venir de l'AMAP, annulées comprises, disent
	 * quels mois il garde ; les actives, celles qu'il peut choisir. Elles ne se tirent pas des siennes :
	 * il n'en tient qu'une partie le plus souvent, et la date de la boutique se relirait alors pour les
	 * deux listes, en double quand il les tient toutes.
	 *
	 * @return array{0: list<array{month: string, offset: int, days: array<int, Distribution>}>, 1: \Collection, 2: \Collection} les mois, les dates annulées par le bureau, les distributions qu'il peut choisir
	 */
	public static function getHeldMonthsByProducer(Producer $eProducer, \Collection $cDistributionHeld): array {

		$cDistributionUpcoming = self::getUpcomingByAmap($eProducer['amap'], onlyActive: FALSE);
		$cDistributionDesignable = $cDistributionUpcoming->find(fn(Distribution $eDistribution) => $eDistribution['status'] === Distribution::ACTIVE);

		$cDistributionCanceled = DistributionHolderLib::getCanceledUpcomingByProducer($eProducer);
		self::fillWithYear($cDistributionCanceled);

		$cDistributionSkipped = DistributionHolderLib::getSkippedUpcomingByProducer($eProducer);
		self::fillWithYear($cDistributionSkipped);

		return [self::getHeldMonths($cDistributionHeld, $cDistributionCanceled, $cDistributionSkipped, $cDistributionUpcoming), $cDistributionCanceled, $cDistributionDesignable];

	}

	/**
	 * Les distributions que l'AMAP a ajoutées depuis que le producteur a choisi les siennes : celles de
	 * `$cDistributionDesignable` après `$last`, la dernière date où il a une ligne, quel qu'en soit
	 * l'état (`DistributionHolderLib::getLastDateByProducers()`, décidé le 2026-11-21). Celles d'avant
	 * qu'il ne tient pas, il les a laissées. Vide sans `$last` : qui n'a jamais tenu de date a tout à
	 * choisir, ce que l'écran dit autrement.
	 */
	public static function getAdded(\Collection $cDistributionDesignable, ?string $last): \Collection {

		if($last === NULL) {
			return new \Collection();
		}

		return $cDistributionDesignable->find(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'] > $last, clone: FALSE);

	}

	/**
	 * Les distributions sur des pages de calendrier, découpées par `\main\DesignUi::getCalendarMonths()` :
	 * chaque jour porte sa distribution, ou une distribution vide. Celle-ci est la même pour tous les
	 * jours sans date, donc un rendu de jour la lit et n'y écrit jamais.
	 *
	 * La collection arrive dans l'ordre du calendrier, comme toutes celles de `getByAmap()`.
	 *
	 * @return list<array{month: string, offset: int, days: array<int, Distribution>}>
	 */
	public static function getCalendar(\Collection $cDistribution): array {

		$distributions = [];

		foreach($cDistribution as $eDistribution) {
			$distributions[$eDistribution['shopDate']['deliveryDate']] = $eDistribution;
		}

		return \main\DesignUi::getCalendarMonths($distributions, new Distribution());

	}

	/**
	 * Les distributions annulées de cette collection : le groupe des dates à venir les compte sur les
	 * siennes.
	 */
	public static function countCanceled(\Collection $cDistribution): int {

		return self::getCanceled($cDistribution)->count();

	}

	/**
	 * Les distributions annulées de cette collection, dans son ordre. Le calendrier de la saison garde
	 * leur jour sans dire leur état : l'écran les nomme à part, sur les dates à venir.
	 */
	public static function getCanceled(\Collection $cDistribution): \Collection {

		return $cDistribution->find(fn(Distribution $eDistribution) => ($eDistribution['status'] === Distribution::CANCELED), clone: FALSE);

	}

	/**
	 * Pose sur chaque distribution si son jour s'écarte de celui que l'AMAP a réglé : l'écran le marque,
	 * et le jour réglé n'est pas une colonne de la distribution. Sans jour réglé, rien ne s'écarte.
	 */
	public static function applyShifted(\Collection $cDistribution, ?int $weekday): void {

		foreach($cDistribution as $eDistribution) {

			$eDistribution['isShifted'] = (
				$weekday !== NULL and
				(int)date('N', strtotime($eDistribution['shopDate']['deliveryDate'])) !== $weekday
			);

		}

	}

	/** La dernière distribution posée par l'AMAP, NULL quand elle n'en a encore aucune. */
	public static function getLastDate(\structure\Structure $eStructure): ?string {

		return Distribution::model()
			->join(\shop\Date::model(), 'm1.shopDate = m2.id')
			->whereAmap($eStructure)
			->getValue(new \Sql('MAX(m2.deliveryDate)'));

	}

	/**
	 * Le début que propose « Poser les dates » (décidé le 2026-11-21) : le lendemain de la dernière
	 * distribution posée, jamais une date passée. `DateLib::prepareCollection()` refuse une période
	 * qui commence avant aujourd'hui.
	 */
	public static function getCollectionStart(?string $dateLast): string {

		$today = \Clock::date();

		if($dateLast === NULL) {
			return $today;
		}

		return max($today, new \DateTimeImmutable($dateLast)->modify('+1 day')->format('Y-m-d'));

	}

	/**
	 * La fin que propose « Poser les dates » pour une série qui part de `$periodStart` :
	 * `COLLECTION_WEEKS` semaines moins un jour. Quel que soit
	 * le jour de départ, la période compte exactement `COLLECTION_WEEKS` fois le jour de distribution.
	 */
	public static function getCollectionEnd(string $periodStart): string {

		return new \DateTimeImmutable($periodStart)->modify('+'.(self::COLLECTION_WEEKS * 7 - 1).' days')->format('Y-m-d');

	}

	/**
	 * Les dates postées par « Modifier les dates », que le calendrier de la période propose toutes. Le
	 * POST est contournable : une date hors de ses bornes, un autre jour ou une semaine que le rythme
	 * n'ouvre pas est refusée, le bureau n'ayant pas pu la cocher. Ce qui s'écrit vient ensuite du
	 * calendrier et non du POST (`getUpdateCalendar()`).
	 */
	public static function checkCalendarDates(array $calendar, array $dates): void {

		foreach($dates as $date) {

			if(in_array($date, $calendar['dates'], TRUE) === FALSE) {
				Distribution::fail('collectionDates', wrapper: 'dates');
				return;
			}

		}

	}

	/**
	 * Un e-mail à chaque producteur actif de l'AMAP quand le bureau pose des dates et coche « Prévenir
	 * les producteurs » (décidé le 2026-11-21) : aucun ne tient d'office les dates neuves, chacun choisit
	 * ensuite les siennes. Au nom de l'AMAP, comme l'annonce d'un contrat publié
	 * (`ContractLib::sendPublished()`), et la réponse va au bureau. Rend le nombre de courriels remis à
	 * `SendLib`, seule mesure qu'un test peut lire : en dev, rien n'est délivré hors de
	 * `MailSetting::$devSendOnly`.
	 */
	public static function notifyCreated(\structure\Structure $eStructure, \Collection $cDistribution): int {

		$eStructure->expects(['name', 'legalEmail']);

		if($cDistribution->empty()) {
			return 0;
		}

		$dates = $cDistribution->getColumnCollection('shopDate')->getColumn('deliveryDate');

		$sent = 0;

		foreach(ProducerLib::getByAmap($eStructure) as $eProducer) {

			new \mail\SendLib()
				->setStructure($eStructure)
				->setFromName($eStructure['name'])
				->setTo($eProducer['producer']['legalEmail'])
				->setReplyTo($eStructure['legalEmail'])
				->setContent(...MailUi::getDistributionCreatedMail($eStructure, $eProducer, min($dates), max($dates)))
				->send();

			$sent++;

		}

		return $sent;

	}

	/**
	 * Le rythme sur lequel « Poser les dates » s'ouvre : celui des dates posées dans l'année qui finit à la
	 * dernière (`$dateLast`), lu sur leurs écarts comme le rythme d'un contrat (`ContractLib::getFrequency()`),
	 * chaque semaine quand il ne se lit pas. Il n'est pas enregistré (décidé le 2026-11-26) : une valeur
	 * gardée mentirait dès qu'une date est ajoutée ou annulée hors du rythme, quand les dates disent toujours
	 * le leur.
	 */
	public static function getCollectionFrequency(\structure\Structure $eStructure, ?string $dateLast): string {

		if($dateLast === NULL) {
			return Producer::W1;
		}

		$dateFirst = new \DateTimeImmutable($dateLast)->modify('-1 year +1 day')->format('Y-m-d');
		$dates = array_values(array_filter(self::getDeliveryDatesByAmap($eStructure), fn(string $date) => $date >= $dateFirst));

		return ContractLib::getFrequency($dates) ?? Producer::W1;

	}

	/**
	 * Le calendrier de la saison à poser : chaque jour de distribution de la période est une case
	 * (`getDaysCalendar()`), et le rythme choisi (`$frequency`, NULL pour « Aucun rythme ») coche les
	 * siennes. Ce sont les dates du rythme d'un producteur (`DistributionHolderLib::getRhythmDates()`),
	 * dont « chaque mois » est la première distribution de chaque mois : un seul calcul par rythme dans
	 * l'AMAP. Il se compte depuis la dernière date posée (`$dateLast`), dont une prolongation garde la
	 * cadence, et depuis la première date de la période à la première pose (`$dateLast` à NULL), où
	 * « chaque mois » compte les mois du calendrier à partir de celui de cette date.
	 *
	 * La semaine où part la période garde son jour de distribution quand elle tombe dans la cadence, même
	 * si la période part après le lundi : une période qui reprend après une pause commence aujourd'hui, et
	 * la cadence comptée depuis le lundi suivant sauterait sa première date. « Chaque mois » part du 1er
	 * du mois qui suit, comme `getRhythmStart()` le fait pour un producteur, pour que la première
	 * distribution d'un mois entamé ne compte pas pour le mois.
	 *
	 * Le geste du bureau survit au rythme comme dans « Choisir les dates » : une date du rythme qu'il a
	 * décochée le reste (`$datesUnchecked`), une date hors du rythme qu'il a cochée aussi (`$datesExtra`).
	 */
	public static function getCollectionCalendar(Configuration $eConfiguration, \shop\Shop $eShop, \Collection $cPoint, string $periodStart, string $periodEnd, ?string $frequency, ?string $dateLast, array $datesUnchecked = [], array $datesExtra = []): array {

		$calendar = self::getDaysCalendar($eConfiguration, $eShop, $cPoint, $periodStart, $periodEnd);
		$calendar['frequency'] = $frequency;

		if($frequency === NULL or $calendar['dates'] === []) {
			$rhythm = [];
		} else {

			if($dateLast === NULL) {
				$rhythmStart = DistributionHolderLib::getRhythmStart($frequency, $calendar['dates'][0], $calendar['dates'][0], after: FALSE);
			} else {
				$rhythmStart = DistributionHolderLib::getRhythmStart($frequency, $dateLast, $periodStart, after: ($frequency === Producer::M1));
			}

			$rhythm = DistributionHolderLib::getRhythmDates($frequency, $rhythmStart, $periodEnd, $calendar['dates']);

		}

		$calendar['datesChecked'] = [];

		foreach($calendar['months'] as $month => $entries) {

			foreach($entries as $date => $entry) {

				$isUnchecked = in_array($date, $rhythm, TRUE) ?
					in_array($date, $datesUnchecked, TRUE) :
					(in_array($date, $datesExtra, TRUE) === FALSE);

				$calendar['months'][$month][$date]['isUnchecked'] = $isUnchecked;

				if($isUnchecked === FALSE and in_array($date, $calendar['datesOpen'], TRUE)) {
					$calendar['datesChecked'][] = $date;
				}

			}

		}

		return $calendar;

	}

	/**
	 * Chaque jour de distribution de la période, rendu par le socle boutique, sans rien de décoché : les
	 * cases de « Poser les dates » et de « Modifier les dates », que chacun coche ensuite à sa façon. Les
	 * dates déjà occupées et celles dont les commandes seraient déjà closes en sortent cochées à FALSE,
	 * c'est lui qui le sait.
	 *
	 * La fermeture est celle que « Poser les dates » écrira (`getCollectionOrderEnd()`, sur le seul point qu'une date
	 * neuve reçoit) : un jour coché d'après la fermeture saisie serait refusé par
	 * `DateLib::prepareCollection()`, et tout le jour de la semaine avec lui.
	 */
	private static function getDaysCalendar(Configuration $eConfiguration, \shop\Shop $eShop, \Collection $cPoint, string $periodStart, string $periodEnd): array {

		$eConfiguration->expects(['day']);

		$weekday = self::getWeekday($eConfiguration);

		return \shop\DateLib::getCalendarByShop(
			$eShop,
			$periodStart,
			$periodEnd,
			\series\Repeat::W1,
			($weekday === NULL) ? [] : [$weekday],
			($weekday === NULL) ? [] : [$weekday => self::getCollectionOrderEnd($eConfiguration, self::getCollectionPointsNew($eConfiguration, $cPoint))]
		);

	}

	/**
	 * Le calendrier de « Modifier les dates » sur une période : les jours du rythme encore libres, que
	 * rien ne coche d'office (décidé le 2026-11-16) et dont chaque case cochée pose une date, puis les
	 * distributions de l'AMAP sur la période (`$cDistribution`), à leurs jours. Une distribution à venir
	 * se décoche pour être annulée, une annulée à venir se coche pour être rétablie, une passée reste
	 * verrouillée : annulée depuis son propre menu, une date passée ne fait que déduire ses paniers, et
	 * c'est ainsi que le bureau acte une livraison qui n'a pas eu lieu, pas ici.
	 *
	 * L'état que la page a montré revient avec l'envoi (`$datesActive`, `$datesCanceled`) : une
	 * distribution annulée par quelqu'un d'autre depuis n'est pas rétablie sans qu'on l'ait cochée, et
	 * une distribution posée depuis n'est pas annulée, elle arrive cochée.
	 *
	 * Rend en plus ce que l'envoi change : les dates à poser (`datesAdd`), les distributions à rétablir
	 * (`datesRestore`) et celles à annuler (`datesCancel`). `datesChecked` compte les distributions que
	 * la période aura, passées comprises.
	 */
	public static function getUpdateCalendar(Configuration $eConfiguration, \shop\Shop $eShop, \Collection $cPoint, \Collection $cDistribution, string $periodStart, string $periodEnd, array $dates, array $datesActive, array $datesCanceled): array {

		// Un POST forgé peut porter un tableau à la place d'une date, que la comparaison convertirait.
		[$dates, $datesActive, $datesCanceled] = array_map(fn(array $values) => array_values(array_filter($values, is_string(...))), [$dates, $datesActive, $datesCanceled]);

		$calendar = self::getDaysCalendar($eConfiguration, $eShop, $cPoint, $periodStart, $periodEnd) + [
			'datesAdd' => [],
			'datesRestore' => [],
			'datesCancel' => []
		];

		if($calendar['isPeriodValid'] === FALSE or $calendar['days'] === []) {
			return $calendar;
		}

		$today = \Clock::date();
		$entries = [];

		foreach($calendar['months'] as $monthDates) {

			foreach($monthDates as $date => $entry) {

				if($entry['isOccupied'] or $date < $today) {
					continue;
				}

				$entry['isUnchecked'] = (
					in_array($date, $dates, TRUE) === FALSE or
					in_array($date, $datesActive, TRUE) or
					in_array($date, $datesCanceled, TRUE)
				);

				$entries[$date] = $entry;

			}

		}

		foreach($cDistribution as $eDistribution) {

			$date = $eDistribution['shopDate']['deliveryDate'];

			if($date < $periodStart or $date > $periodEnd) {
				continue;
			}

			$isCanceled = ($eDistribution['status'] === Distribution::CANCELED);
			$isEditable = (
				$eDistribution['shopDate']->isPast() === FALSE and
				($isCanceled ? $eDistribution->acceptRestore() : $eDistribution->acceptCancel())
			);

			if($isEditable === FALSE) {
				$isUnchecked = FALSE;
			} else if($isCanceled) {
				$isUnchecked = (in_array($date, $datesCanceled, TRUE) === FALSE or in_array($date, $dates, TRUE) === FALSE);
			} else {
				$isUnchecked = (in_array($date, $datesActive, TRUE) and in_array($date, $dates, TRUE) === FALSE);
			}

			$day = new \DateTimeImmutable($date);

			$entries[$date] = [
				'weekday' => (int)$day->format('N'),
				'day' => (int)$day->format('j'),
				'isOccupied' => TRUE,
				'isClosed' => FALSE,
				'isUnchecked' => $isUnchecked,
				'isEditable' => $isEditable,
				'isCanceled' => $isCanceled
			];

		}

		ksort($entries);

		$calendar['months'] = [];
		$calendar['dates'] = array_keys($entries);
		$calendar['datesOccupied'] = [];
		$calendar['datesOpen'] = [];
		$calendar['datesClosed'] = [];
		$calendar['datesChecked'] = [];

		foreach($entries as $date => $entry) {

			$calendar['months'][substr($date, 0, 7)][$date] = $entry;

			if($entry['isClosed']) {
				$calendar['datesClosed'][] = $date;
				continue;
			}

			if($entry['isOccupied'] === FALSE or $entry['isEditable']) {
				$calendar['datesOpen'][] = $date;
			}

			if($entry['isOccupied'] === FALSE) {

				if($entry['isUnchecked'] === FALSE) {
					$calendar['datesAdd'][] = $date;
					$calendar['datesChecked'][] = $date;
				}

			} else if($entry['isEditable'] === FALSE) {

				if($entry['isCanceled'] === FALSE) {
					$calendar['datesChecked'][] = $date;
				}

			} else if($entry['isCanceled']) {

				if($entry['isUnchecked'] === FALSE) {
					$calendar['datesRestore'][] = $date;
					$calendar['datesChecked'][] = $date;
				}

			} else if($entry['isUnchecked']) {
				$calendar['datesCancel'][] = $date;
			} else {
				$calendar['datesChecked'][] = $date;
			}

		}

		return $calendar;

	}

	/**
	 * Enregistre « Modifier les dates », d'un seul tenant : les distributions cochées pour être rétablies
	 * le sont (`restoreCollection()`), puis les dates ajoutées se posent (`createCollection()`). L'annulation
	 * ne s'écrit pas ici : elle passe par son panneau, qui demande quoi faire des paniers.
	 *
	 * Le verrou de l'AMAP se prend avant toute lecture de la transaction, et les distributions à rétablir
	 * se relisent sous lui, telles que l'annulation et le rétablissement, qui le prennent aussi, les ont
	 * laissées. La relecture ne garde que celles de l'AMAP à venir : une date passée ne se rétablit pas
	 * d'ici, et c'est elle seule que le verrou des contrats archivés tient
	 * (`BalanceLib::checkOpenByDistributions()`).
	 *
	 * Rend les distributions posées et celles rétablies.
	 *
	 * @return array{0: \Collection, 1: \Collection}
	 */
	public static function updateDates(\structure\Structure $eStructure, \Collection $cDate, array $datesRestore): array {

		Distribution::model()->beginTransaction();

			self::lockAmap($eStructure);

			$cDistributionRestored = ($datesRestore === []) ? new \Collection() : self::getByPeriod($eStructure, min($datesRestore), max($datesRestore))->find(fn(Distribution $eDistribution) => (
				in_array($eDistribution['shopDate']['deliveryDate'], $datesRestore, TRUE) and
				$eDistribution['shopDate']->isPast() === FALSE and
				$eDistribution->acceptRestore()
			));

			if($cDistributionRestored->notEmpty()) {
				self::restoreCollection($cDistributionRestored);
			}

			$cDistributionCreated = $cDate->empty() ? new \Collection() : self::createCollection($eStructure, $cDate);

		Distribution::model()->commit();

		return [$cDistributionCreated, $cDistributionRestored];

	}

	/** Le jour ISO réglé par l'AMAP, NULL tant qu'elle n'en a pas choisi. */
	public static function getWeekday(Configuration $eConfiguration): ?int {

		$eConfiguration->expects(['day']);

		return ($eConfiguration['day'] === NULL) ? NULL : Configuration::WEEKDAYS[$eConfiguration['day']];

	}

	/**
	 * Les catalogues qu'une distribution ouvre : ceux que les producteurs ont mis dans la boutique de
	 * l'AMAP en automatique, c'est-à-dire ce que `getForShop()` rend par `defaultCatalogs` et ce que
	 * l'écran d'une boutique coche d'avance sur une date neuve.
	 *
	 * La liste est vide tant qu'aucun producteur n'a ouvert de contrat, et la saison se pose quand même :
	 * les dates naissent alors sans catalogue, ce que `shop\Date::catalogs.source` accepte de la seule
	 * origine `amap`. Le calendrier se règle avant que les producteurs arrivent.
	 */
	public static function getCollectionCatalogs(\shop\Shop $eShop): array {

		$catalogs = [];

		\catalog\CatalogLib::getForShop($eShop, $eShop['type'], defaultCatalogs: $catalogs);

		return $catalogs;

	}

	/**
	 * Les `PLACE`, et eux seuls : une AMAP retire ses paniers quelque part, jamais à domicile ni en
	 * tournée. L'écran et `prepareCollection()` passent tous deux par ici, faute de quoi ce que l'un
	 * annonce et ce que l'autre écrit pourraient diverger.
	 */
	public static function getCollectionPoints(\structure\Structure $eStructure): \Collection {

		$ccPoint = \shop\PointLib::getByStructure($eStructure);

		return $ccPoint->offsetExists(\shop\Point::PLACE) ? $ccPoint[\shop\Point::PLACE] : new \Collection();

	}

	/**
	 * Les points qu'une date neuve reçoit : le seul point par défaut de l'AMAP
	 * (`ConfigurationLib::getPointDefault()`, décidé le 2026-11-20), que le bureau change ensuite date
	 * par date. En collection indexée par identifiant, la forme que la fermeture et `shop\Date.points`
	 * lisent. Vide sur une AMAP sans point actif.
	 */
	public static function getCollectionPointsNew(Configuration $eConfiguration, \Collection $cPoint): \Collection {

		$ePoint = ConfigurationLib::getPointDefault($eConfiguration, $cPoint);

		return $ePoint->empty() ? new \Collection() : new \Collection([$ePoint['id'] => $ePoint]);

	}

	/**
	 * Ce qui manque à l'AMAP pour poser une saison, dans l'ordre où cela se pose, ou `NULL` si rien ne
	 * manque. La liste vit ici et nulle part ailleurs : l'écran de la saison et la mise en route la
	 * lisent tous deux, et deux listes recomposées chacune de son côté finiraient par ne plus dire la
	 * même chose sur la même AMAP.
	 *
	 * Elle rend une constante et non un libellé, la traduction étant l'affaire de chaque UI : celle de
	 * l'écran de la saison nomme un geste à faire, celle de la mise en route un état de rangée.
	 *
	 * Le lieu passe devant le jour, l'ordre dans lequel un collectif se met en route. La fenêtre de
	 * commande n'y est pas : une AMAP la reçoit en naissant et le bureau ne peut pas la vider
	 * (`Configuration::ORDER_WINDOW_DEFAULT`), et les AMAP nées sans elle l'ont reçue par la reprise
	 * `2026-11-22-amap-fenetre-par-defaut`.
	 */
	public static function getCollectionMissing(\Collection $cPoint, Configuration $eConfiguration): ?string {

		$eConfiguration->expects(['day']);

		if($cPoint->empty()) {
			return Distribution::MISSING_POINT;
		}

		if($eConfiguration['day'] === NULL) {
			return Distribution::MISSING_DAY;
		}

		return NULL;

	}

	/**
	 * Le nombre de distributions que l'AMAP a posées depuis toujours, annulées et passées comprises :
	 * la mise en route demande si le collectif a déjà eu une saison, pas s'il en a une en cours.
	 */
	public static function countByAmap(\structure\Structure $eStructure): int {

		$eStructure->expects(['id']);

		return Distribution::model()
			->whereAmap($eStructure)
			->count();

	}

	/**
	 * La fermeture des commandes qu'une date neuve de la saison portera, dans la forme que le socle
	 * boutique attend : la configuration, ramenée au plus tôt des créneaux des points quand elle ferme
	 * le jour même après lui. La date naît sans créneau propre et avec ces seuls points
	 * (`getCollectionPointsNew()`, `createCollection()`) : c'est la borne de `Distribution::applySlotDeadline()`, dite en heure, parce
	 * que le socle compte la fenêtre en jours et en heure par jour de la semaine. Une fermeture la
	 * veille ou avant tombe toujours avant le créneau et reste ce qu'elle est.
	 *
	 * @return array{orderEndDays: ?int, orderEndHour: ?string}
	 */
	public static function getCollectionOrderEnd(Configuration $eConfiguration, \Collection $cPoint): array {

		$eConfiguration->expects(['orderEndDays', 'orderEndTime']);

		$hour = $eConfiguration['orderEndTime'];

		if($eConfiguration['orderEndDays'] === 0 and $hour !== NULL) {

			foreach($cPoint as $ePoint) {

				// Le schéma `time` admet HH:MM et HH:MM:SS : les heures se comparent sur leurs cinq premiers caractères.
				if(
					$ePoint->isActive() and
					$ePoint['slotStart'] !== NULL and
					substr($ePoint['slotStart'], 0, 5) < substr($hour, 0, 5)
				) {
					$hour = substr($ePoint['slotStart'], 0, 5);
				}

			}

		}

		return [
			'orderEndDays' => $eConfiguration['orderEndDays'],
			'orderEndHour' => $hour
		];

	}

	/**
	 * Traduit les réglages de l'AMAP et la période postée en l'`$input` que `DateLib::prepareCollection()`
	 * attend, lui qui porte tout le `build()` des dates. Les quatre bornes de la fenêtre et les points de
	 * retrait sont indexés par jour de la semaine, le socle acceptant une fenêtre par jour ; une AMAP
	 * n'en règle qu'un.
	 */
	public static function prepareCollection(Configuration $eConfiguration, \shop\Shop $eShop, \Collection $cPoint, array $input): array {

		$eConfiguration->expects(['orderStartDays', 'orderStartTime', 'orderEndDays', 'orderEndTime']);

		// Rien dans la signature ne dit si les deux termes ont déjà été pesés : elle les repèse pour son
		// compte.
		$missing = self::getCollectionMissing($cPoint, $eConfiguration);

		if($missing !== NULL) {

			Distribution::fail(match($missing) {
				Distribution::MISSING_POINT => 'seasonPoint',
				Distribution::MISSING_DAY => 'seasonDay'
			});

			return [];

		}

		$weekday = self::getWeekday($eConfiguration);
		$cPointNew = self::getCollectionPointsNew($eConfiguration, $cPoint);
		$orderEnd = self::getCollectionOrderEnd($eConfiguration, $cPointNew);

		return [
			'periodStart' => $input['periodStart'] ?? NULL,
			'periodEnd' => $input['periodEnd'] ?? NULL,
			'days' => [$weekday],
			'dates' => $input['dates'] ?? NULL,
			'orderStartDays' => [$weekday => $eConfiguration['orderStartDays']],
			'orderStartHour' => [$weekday => $eConfiguration['orderStartTime']],
			'orderEndDays' => [$weekday => $orderEnd['orderEndDays']],
			'orderEndHour' => [$weekday => $orderEnd['orderEndHour']],
			'points' => [$weekday => $cPointNew->getIds()],
			'catalogs' => self::getCollectionCatalogs($eShop)
		];

	}

	/**
	 * Pose des dates : les dates de boutique d'abord, une distribution par date ensuite. Rejouer le
	 * geste ne double rien, `DateLib::prepareCollection()` écartant les jours déjà occupés avant d'en
	 * construire aucun : refaire « Poser les dates » prolonge.
	 *
	 * Les permanences du collectif se reconduisent sur chaque date neuve (R-53). La liste se lit **une
	 * fois** et non par date, la fonctionnalité avec elle : une AMAP sans permanences, ou qui n'a rien
	 * déclaré, ne paie rien de ce que la recopie coûte.
	 *
	 * Rend les distributions nées, indexées par leur id, et elles seules : l'e-mail aux producteurs et
	 * le message de l'écran les comptent, et une relecture par période ramasserait aussi celles que la
	 * boutique avait déjà sur ces jours.
	 *
	 * Le geste prend le verrou de l'AMAP avant toute écriture (`lockAmap()`), comme l'annulation et le
	 * rétablissement, qui recomptent les échéances sur les mêmes distributions.
	 */
	public static function createCollection(\structure\Structure $eStructure, \Collection $cDate): \Collection {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$duties = $eConfiguration->hasFeature('duties') ? DutyLib::getTemplate($eConfiguration, DutyLib::getPoints($eStructure)) : [];

		$cDistribution = new \Collection();

		Distribution::model()->beginTransaction();

			self::lockAmap($eStructure);

			// Les jours occupés ont été écartés avant le verrou (`DateLib::prepareCollection()`) : un envoi
			// simultané a pu poser le même jour depuis, et rien en base n'interdit deux dates le même jour.
			$datesOccupied = $cDate->empty() ? [] : \shop\DateLib::getOccupiedByShop($cDate->first()['shop'], $cDate->getColumn('deliveryDate'));

			if($datesOccupied !== []) {
				$cDate = $cDate->find(fn(\shop\Date $eDate) => in_array($eDate['deliveryDate'], $datesOccupied, TRUE) === FALSE);
			}

			\shop\DateLib::createCollection($cDate);

			// Les points de chaque date, une requête pour la saison : un poste ne se pose qu'au point
			// d'une date qui le sert (`DutyLib::copyFromTemplate()`).
			if($duties !== []) {
				\shop\PointLib::applyToDates($cDate);
			}

			foreach($cDate as $eDate) {

				$eDistribution = new Distribution([
					'amap' => $eStructure,
					'shopDate' => $eDate,
					'status' => Distribution::ACTIVE,
					'slotStart' => NULL,
					'slotEnd' => NULL
				]);

				self::create($eDistribution);

				$cDistribution[$eDistribution['id']] = $eDistribution;

				if($duties !== []) {
					DutyLib::copyFromTemplate($eDistribution, $eDate['cPoint']->find(fn(\shop\Point $ePoint) => $ePoint->isActive()), $duties);
				}

			}

		Distribution::model()->commit();

		return $cDistribution;

	}

	/**
	 * Le lieu choisi dans le panneau d'une date, posé sur sa date de boutique : un seul point (décidé
	 * le 2026-11-20), et parmi les points de retrait actifs de l'AMAP (`getCollectionPoints()`), quand
	 * `shop\Date` admet tout point actif de la structure, livraison à domicile comprise. Il s'écrit
	 * avec le jour (`updateShopDate()`).
	 *
	 * Avant `updateDay()` : la fermeture des commandes qu'elle écrit se borne au créneau des points
	 * de la date (`Distribution::getSlotDeadline()`), donc à celui du point choisi.
	 */
	public static function preparePoint(Distribution $e, ?int $point): void {

		$e->expects(['amap', 'shopDate' => ['structure', 'points']]);

		$ePoint = self::getCollectionPoints($e['amap'])->find(fn(\shop\Point $ePoint) => $ePoint['id'] === $point, limit: 1, default: new \shop\Point());

		if($ePoint->empty()) {
			Distribution::fail('point.check');
			return;
		}

		$e['shopDate']->build(['points'], ['points' => [$ePoint['id']]], new \PropertyList('update'));

	}

	/**
	 * Décaler une distribution. Le jour vit sur la date de boutique, et la fenêtre de commande le suit :
	 * `orderStartAt` et `orderEndAt` sont des `datetime` absolus, changer le jour sans les recalculer
	 * laisserait des commandes closes avant la date (Q2, tranchée le 2026-09-20). Le calcul
	 * est celui du socle, en jours de calendrier et non en secondes.
	 *
	 * La fermeture est bornée au créneau posté avec le jour (`getOrderEndWritten()`), et le panneau qui
	 * ne poste que le créneau la réécrit aussi (`prepareOrderEnd()`).
	 */
	public static function updateDay(Distribution $e, Configuration $eConfiguration, mixed $deliveryDate): void {

		$e->expects(['slotStart', 'shopDate' => ['shop', 'deliveryDate', 'orderStartAt', 'orderEndAt', 'points']]);
		$eConfiguration->expects(['orderStartDays', 'orderStartTime', 'orderEndDays', 'orderEndTime']);

		// Les ventes que le déplacement emporte (R1) ne se lisent que si le jour change : enregistrer
		// le seul créneau ou le seul lieu ne leur change pas de jour, et `updateShopDate()` ne fait
		// alors suivre que le lieu, ventes relues sous son verrou.
		$e['cSale'] = new \Collection();
		$e['cSaleBlocking'] = new \Collection();
		$e['deliveryDateBefore'] = NULL;

		$eDate = $e['shopDate'];

		\shop\PointLib::applyToDates(new \Collection([$eDate]));

		if($deliveryDate === $eDate['deliveryDate']) {
			self::prepareOrderEnd($e, $eConfiguration);
			return;
		}

		// La page refuse déjà le jour posté pour une date annulée, mais la règle tient au geste et non
		// à l'écran qui l'ouvre : elle se redemande où le jour s'écrit, comme
		// `lockForCancelCollection()` redemande `acceptCancel()`.
		if($e->acceptUpdateDay() === FALSE) {
			Distribution::fail('deliveryDate.canceled');
			return;
		}

		$deliveryDateBefore = $eDate['deliveryDate'];

		// Avant le `build()`, qui pose le nouveau jour sur la date : les contrats portent l'ancien.
		$cContract = ContractLib::getByDistribution($e);

		// Le jour se fait juger avant d'être employé : `DateLib::getWindowAt()` construit un
		// `DateTimeImmutable` sans garde, donc une valeur illisible y lève au lieu d'être refusée, et
		// `getOccupiedByShop()` interrogerait la base sur une chaîne quelconque. D'où deux `build()` de
		// suite, le second ne lisant que la valeur que le premier a posée sur l'élément.
		//
		// `shop\Date` lit `$l->for` dans un `match` sans défaut : une liste par défaut, qui le laisse à
		// NULL, y lève au lieu de refuser la valeur. La liste se nomme `distribution` : c'est le seul geste
		// qui déplace le jour d'une date distribuée, que `shop\Date::deliveryDate.distributed` refuse à tout autre.
		$l = new \PropertyList('distribution');

		$eDate->build(['deliveryDate'], ['deliveryDate' => $deliveryDate], $l);

		if($l->getInvalid() !== []) {
			return;
		}

		// L'unicité du jour sur une boutique ne peut pas être tenue par le schéma : `shop\Date` accepte
		// deux dates du même jour, et une distribution d'AMAP est ce qui l'interdit. La garde est donc ici.
		if(\shop\DateLib::getOccupiedByShop($eDate['shop'], [$eDate['deliveryDate']]) !== []) {
			Distribution::fail('deliveryDate.free');
			return;
		}

		$cContractLeft = $cContract->find(fn(Contract $eContract) => (
			$eDate['deliveryDate'] < $eContract['startAt'] or
			$eDate['deliveryDate'] > $eContract['endAt']
		));

		if($cContractLeft->notEmpty()) {
			Distribution::fail('deliveryDate.contract', ['cContract' => $cContractLeft, 'deliveryDate' => $eDate['deliveryDate']]);
			return;
		}

		self::fillSalesAttached(new \Collection([$e['id'] => $e]));

		if($e->acceptSales() === FALSE) {
			Distribution::fail('deliveryDate.sales', ['cSale' => $e['cSaleBlocking']]);
			return;
		}

		$orderEndAt = self::getOrderEndWritten($e, $eConfiguration);

		$eDate->build(['orderStartAt', 'orderEndAt'], [
			'orderStartAt' => self::getOrderStartWritten($eConfiguration, \shop\DateLib::getWindowAt($eDate['deliveryDate'], $eConfiguration['orderStartDays'], $eConfiguration['orderStartTime']), $orderEndAt),
			'orderEndAt' => $orderEndAt
		], new \PropertyList('update'));

		self::fillNotified($e);

		$e['deliveryDateBefore'] = $deliveryDateBefore;
		$e['movedFrom'] = self::getMovedFrom($e, $deliveryDateBefore);
		// L'instant du dernier déplacement, et non du premier : c'est après lui que le jour de la
		// distribution a changé pour qui avait déjà signé
		// (`SubscriptionDistributionLib::isAfterSignature()`). Il n'existe pas sans jour à rappeler.
		$e['movedAt'] = ($e['movedFrom'] === NULL) ? NULL : \Clock::datetime();

	}

	/**
	 * L'heure, en HH:MM, où ferment les commandes d'un contrat à délai sur ces distributions, celle que
	 * sa fiche annonce : l'heure que chaque date porte (`Distribution::getOrderEndTime()`), celle que
	 * `Contract::getOrderDeadline()` applique. La plus tôt quand elles diffèrent, un créneau changé sur
	 * une date à 0 jour lui donnant une autre heure : l'heure annoncée ne tombe alors jamais après la
	 * vraie. Seules comptent les dates dont la fermeture n'est pas passée, celles que les gestes de
	 * l'AMAP tiennent à jour (`Distribution::isOrderEndPassed()`) : une date fermée garde l'heure d'une
	 * configuration d'avant jusqu'à sa distribution. Toutes quand aucune n'est plus ouverte, et sans
	 * date c'est l'heure de la configuration, celle que l'AMAP écrira (`getOrderEndWritten()`).
	 * Ce « jamais » ne vaut que pour un contrat qui ne ferme pas plus tard que son AMAP : un contrat qui
	 * ferme plus tard (`orderDelay` plus court que `orderEndDays`) applique encore à une date que l'AMAP
	 * a fermée l'heure qu'elle porte, et quand cette heure est périmée, sa fiche peut annoncer une heure
	 * plus tardive que la vraie.
	 */
	public static function getOrderEndTime(\Collection $cDistribution, Configuration $eConfiguration): string {

		$cDistributionOpen = $cDistribution->find(fn(Distribution $eDistribution) => $eDistribution->isOrderEndPassed() === FALSE);

		if($cDistributionOpen->notEmpty()) {
			$cDistribution = $cDistributionOpen;
		}

		if($cDistribution->empty()) {
			return $eConfiguration->getOrderEndTime();
		}

		$times = [];

		foreach($cDistribution as $eDistribution) {
			$times[] = $eDistribution->getOrderEndTime();
		}

		return substr(min($times), 0, 5);

	}

	/**
	 * La fermeture des commandes que l'AMAP écrit sur la date de boutique : celle de la configuration,
	 * ramenée au début de la distribution (`Distribution::applySlotDeadline()`). La boutique ne lit que
	 * la colonne (`shop\Date::acceptOrder()`), et c'est ici que la borne de la grille lui parvient.
	 *
	 * ⚠️ Elle ne parvient que par les gestes de l'AMAP : « Poser les dates » (`getCollectionOrderEnd()`), le jour et
	 * le créneau d'une date, le créneau de plusieurs dates. Un créneau de point changé depuis les écrans
	 * de la boutique (`/shop/point:manage`), un point retiré d'une date ou une fenêtre de date saisie
	 * là-bas laissent la colonne où elle est : avancé, le créneau laisse la boutique ouverte jusqu'à
	 * l'ancien ; reculé, il laisse tout fermé à l'ancien, les écrans de l'AMAP prenant le plus tôt des
	 * deux (`Distribution::getOrderEndAt()`).
	 *
	 * La fenêtre se relit dans la configuration du moment, comme le déplacement l'a toujours fait : un
	 * créneau repoussé rouvre jusqu'à la fermeture saisie, et une date née sous une autre configuration
	 * prend celle d'aujourd'hui.
	 */
	private static function getOrderEndWritten(Distribution $e, Configuration $eConfiguration): ?string {

		$e->expects(['shopDate' => ['deliveryDate']]);

		return $e->applySlotDeadline(\shop\DateLib::getWindowAt($e['shopDate']['deliveryDate'], $eConfiguration['orderEndDays'], $eConfiguration['orderEndTime']));

	}

	/**
	 * L'ouverture que l'AMAP écrit sur la date de boutique avec sa fermeture. Boutique en ligne
	 * éteinte, elle n'ouvre rien et ne se montre pas (`Distribution::slotStart.beforeOrderStart` ne
	 * joue pas), mais la date refuse une fermeture qui ne la suit pas (`shop\Date::orderEndAt.consistency`) :
	 * quand la fermeture la rejoint, elle recule d'un jour derrière elle, à son heure, comme celle de
	 * la configuration (`ConfigurationLib::prepareOrderStart()`). La date reste ainsi juste au
	 * rallumage de la boutique.
	 */
	private static function getOrderStartWritten(Configuration $eConfiguration, ?string $orderStartAt, ?string $orderEndAt): ?string {

		if(
			$eConfiguration->hasShop() or
			$orderStartAt === NULL or
			$orderEndAt === NULL or
			$orderEndAt > $orderStartAt
		) {
			return $orderStartAt;
		}

		return new \DateTimeImmutable($orderEndAt)->modify('-1 day')->format('Y-m-d').' '.substr($orderStartAt, 11);

	}

	/**
	 * Pose sur la date la fermeture d'un créneau changé sans changer le jour (`getOrderEndWritten()`).
	 * Une fermeture déjà passée ne se réécrit pas : un créneau reculé rouvrirait la boutique sur une
	 * date dont les commandes sont closes.
	 *
	 * ⚠️ La garde lit la colonne, pas la fermeture que les écrans de l'AMAP annoncent
	 * (`Distribution::getOrderEndAt()`). Sur une date écrite avant que l'AMAP ne borne la colonne au
	 * créneau (23:00 pour un point à 17:30), un créneau reculé à 18:30 après 17:30 rouvre la boutique
	 * jusqu'à 18:30. La garde se relit à l'écriture (`lockForOrderEnd()`).
	 *
	 * Sans fenêtre dans la configuration ni créneau connu, aucune fermeture ne se calcule : la colonne
	 * garde la sienne. Une valeur nulle serait refusée sur une date qui a un jour
	 * (`Date::orderEndAt.required`), une fois par date, pour un geste qui ne parle que du créneau.
	 *
	 * Une liste `update` et non par défaut : `shop\Date` lit `$l->for` dans un `match` sans défaut.
	 */
	private static function prepareOrderEnd(Distribution $e, Configuration $eConfiguration): void {

		if($e->isOrderEndPassed()) {
			return;
		}

		$eDate = $e['shopDate'];

		$orderEndAt = self::getOrderEndWritten($e, $eConfiguration);

		if($orderEndAt === NULL) {
			return;
		}

		// Posée sans `build()` : dérivée d'une ouverture déjà écrite et d'une fermeture que la date
		// construit juste après, contre elle.
		$eDate['orderStartAt'] = self::getOrderStartWritten($eConfiguration, $eDate['orderStartAt'], $orderEndAt);

		$eDate->build(['orderEndAt'], [
			'orderEndAt' => $orderEndAt
		], new \PropertyList('update'));

	}

	/**
	 * La garde de `prepareOrderEnd()`, relue sous verrou dans la transaction qui écrit : elle a lu la
	 * colonne avant la transaction, et l'heure a pu dépasser la fermeture depuis. Une fermeture passée
	 * reprend sa valeur sur la date, que l'écriture qui suit ne change donc pas.
	 *
	 * Toujours après la distribution, que `updateShopDate()` verrouille avant sa date et que
	 * `updateSlotCollection()` écrit avant les siennes : deux gestes qui prennent les deux tables dans
	 * des ordres contraires s'attendent l'un l'autre. Une requête pour toutes les dates : InnoDB pose
	 * les verrous dans l'ordre de la clé, et deux sélections croisées ne s'attendent pas non plus.
	 */
	private static function lockForOrderEnd(\Collection $cDate): void {

		$cDateLocked = \shop\Date::model()
			->select(['id', 'orderEndAt'])
			->whereId('IN', $cDate->getIds())
			->option('for-update')
			->getCollection();

		foreach($cDateLocked as $eDateLocked) {

			if(
				$eDateLocked['orderEndAt'] !== NULL and
				$eDateLocked['orderEndAt'] < \Clock::datetime()
			) {
				$cDate[$eDateLocked['id']]['orderEndAt'] = $eDateLocked['orderEndAt'];
			}

		}

	}

	/**
	 * Le jour qu'une distribution déplacée garde en mémoire (`movedFrom`), que la fiche de l'adhérent et
	 * l'onglet Distributions du producteur rappellent à côté du nouveau (G10-12).
	 *
	 * C'est le premier jour quitté alors que des paniers engagés y étaient servis
	 * (`fillNotified()`) : un jour que personne n'a lu comme le sien n'a rien à rappeler, et deux
	 * déplacements de suite rappellent le jour annoncé aux adhérents, pas l'étape. Revenue à ce jour,
	 * la distribution n'est plus déplacée.
	 */
	private static function getMovedFrom(Distribution $e, string $deliveryDateBefore): ?string {

		$e->expects(['movedFrom', 'cProducerNotified', 'shopDate' => ['deliveryDate']]);

		$movedFrom = $e['movedFrom'];

		if($movedFrom === NULL and $e['cProducerNotified']->notEmpty()) {
			$movedFrom = $deliveryDateBefore;
		}

		return ($movedFrom === $e['shopDate']['deliveryDate']) ? NULL : $movedFrom;

	}

	/**
	 * Le jour que l'e-mail d'un déplacement nomme comme quitté : celui que la fiche rappelle
	 * (`getMovedFrom()`), le dernier annoncé aux adhérents. Après un premier déplacement dont personne
	 * n'a été prévenu, l'étape quittée est un jour qu'ils n'ont jamais lu. Revenue au jour annoncé, la
	 * date n'en rappelle plus, et il ne reste que l'étape à nommer. Se lit après `updateDay()`.
	 */
	public static function getDeliveryDateAnnounced(Distribution $e): string {

		$e->expects(['movedFrom', 'deliveryDateBefore']);

		return $e['movedFrom'] ?? $e['deliveryDateBefore'];

	}

	/**
	 * Les e-mails d'un déplacement quand le bureau choisit de prévenir (G10-12), au nom du collectif :
	 * un à chaque adhérent servi ce jour-là et un à chaque producteur qui les livre, ceux que
	 * `updateDay()` a lus avant l'écriture. Rien ne part quand le jour n'a pas changé. Rend le nombre
	 * d'e-mails remis à `SendLib`.
	 */
	public static function notifyMoved(Distribution $e): int {

		$e->expects(['amap', 'deliveryDateBefore']);

		if($e['deliveryDateBefore'] === NULL) {
			return 0;
		}

		$eStructureAmap = \structure\StructureLib::getById($e['amap']);

		$mails = self::getMovedMails($eStructureAmap, $e);

		foreach($mails as [$to, $eCustomer, $content]) {

			new \mail\SendLib()
				->setStructure($eStructureAmap)
				->setCustomer($eCustomer)
				->setFromName($eStructureAmap['name'])
				->setTo($to)
				->setReplyTo($eStructureAmap['legalEmail'])
				->setContent(...$content)
				->send();

		}

		return count($mails);

	}

	/**
	 * Ce que `notifyMoved()` remet à `SendLib` : par e-mail, son adresse, l'adhérent à qui il se
	 * rattache, vide pour un producteur, et son contenu. Tous nomment le jour annoncé
	 * (`getDeliveryDateAnnounced()`) et non l'étape. À part de l'envoi, que `SendLib::send()` ne laisse
	 * pas lire en dev : c'est ici que se prouve le jour que l'e-mail nomme.
	 *
	 * Le retour au jour prévu au départ ne nomme que ce jour (arbitrage du 14/10) : rien ne dit
	 * si l'étape quittée avait été annoncée, et le jour retrouvé est le seul que chacun a lu. Il se
	 * reconnaît à la date qui n'a plus de jour à rappeler : tout autre déplacement qui prévient
	 * quelqu'un en garde un (`getMovedFrom()`).
	 *
	 * @return array<int, array{string, \selling\Customer, array}>
	 */
	public static function getMovedMails(\structure\Structure $eStructureAmap, Distribution $e): array {

		$e->expects(['movedFrom', 'cCustomerNotified', 'cProducerNotified']);

		$deliveryDateAnnounced = self::getDeliveryDateAnnounced($e);
		$returned = ($e['movedFrom'] === NULL);

		self::fillWithYear(new \Collection([$e]));

		$mails = [];

		foreach($e['cCustomerNotified'] as $eCustomer) {
			$mails[] = [$eCustomer['email'], $eCustomer, MailUi::getDistributionMovedMail($eStructureAmap, $e, $deliveryDateAnnounced, $eCustomer, $returned)];
		}

		foreach($e['cProducerNotified'] as $eProducer) {
			$mails[] = [$eProducer['producer']['legalEmail'], new \selling\Customer(), MailUi::getDistributionMovedProducerMail($eStructureAmap, $eProducer, $e, $deliveryDateAnnounced, $returned)];
		}

		return $mails;

	}

	/**
	 * Écrit le décalage construit par `updateDay()`, et les ventes de la date le suivent. Séparé, pour
	 * que le `$fw` tranche entre les deux. Le jour quitté (`movedFrom`) et l'instant du déplacement
	 * (`movedAt`) s'écrivent avec le nouveau, dans la même transaction : l'un sans l'autre rappellerait
	 * un jour qui n'a pas été quitté.
	 *
	 * R1 (décision du 02/10) : la vente garde sa date de boutique et seul `deliveredAt` change, que
	 * `\selling\SaleLib::update()` recopie sur ses lignes (`selling/lib/Sale.l.php:1807`). Jamais
	 * `shopDate` dans la liste : il rappellerait `OfferLib::associateItems()`, qui réassocie le
	 * catalogue et l'offre de chaque ligne.
	 *
	 * Les ventes suivent aussi le lieu de la date (décidé le 2026-11-21,
	 * `SaleLib::updateShopPointByDistribution()`), dans la même transaction que les points qu'elle
	 * écrit : jour ou lieu, une vente ne reste pas à ce que la date a quitté.
	 *
	 * R11, comme `cancelCollection()` : le droit est celui de la distribution, aucun `canWrite()` de
	 * `selling\Sale` n'est consulté.
	 *
	 * L'état se relit sous le verrou de la date, première lecture de la transaction : `updateDay()`
	 * l'a jugé hors transaction, et une annulation validée entre son jugement et cette écriture
	 * ferait déplacer une date annulée, puis annoncer un jour à des adhérents dont le panier vient
	 * d'être déduit. C'est le verrou que `lockForCancelCollection()` prend sur la même ligne : des
	 * deux gestes, le second lit ce que le premier a écrit. Le refus lève, comme celui de
	 * `restoreCollection()`, pour qu'aucun appelant ne prévienne derrière lui.
	 *
	 * Le créneau posté avec le jour (`getPropertiesUpdate()`) s'écrit avec lui, après la relecture :
	 * un déplacement refusé n'enregistre rien de ce que le panneau a posté. Une distribution
	 * supprimée depuis sa lecture se refuse de même.
	 */
	public static function updateShopDate(Distribution $e): void {

		$e->expects(['cSale', 'movedFrom', 'movedAt', 'deliveryDateBefore', ...self::getPropertiesUpdate()]);

		\shop\Date::model()->beginTransaction();

			$eDistributionLocked = Distribution::model()
				->select(['status'])
				->whereId($e)
				->getForUpdate();

			if($eDistributionLocked->empty()) {
				\shop\Date::model()->commit();
				throw new \FailAction('amap\Distribution::move.deleted');
			}

			if($eDistributionLocked->acceptUpdateDay() === FALSE) {
				\shop\Date::model()->commit();
				throw new \FailAction('amap\Distribution::deliveryDate.canceled');
			}

			// Une date déplacée recalcule sa fenêtre sans la garde : son nouveau jour rouvre les commandes.
			if($e['deliveryDateBefore'] === NULL) {
				self::lockForOrderEnd(new \Collection([$e['shopDate']['id'] => $e['shopDate']]));
			}

			\shop\DateLib::update($e['shopDate'], ['deliveryDate', 'orderStartAt', 'orderEndAt', 'points']);

			self::update($e, [...self::getPropertiesUpdate(), 'movedFrom', 'movedAt']);

			foreach($e['cSale'] as $eSale) {
				$eSale['deliveredAt'] = $e['shopDate']['deliveryDate'];
				\selling\SaleLib::update($eSale, ['deliveredAt']);
			}

			SaleLib::updateShopPointByDistribution($e);

		\shop\Date::model()->commit();

	}

	/**
	 * Le créneau posté vaut pour toute la sélection, et chaque date le construit : il se juge contre
	 * l'ouverture des commandes de chacune (`Distribution::slotStart.beforeOrderStart`). La boucle
	 * s'arrête au premier refus, `Fail::log()` ne dédoublonnant pas : un créneau incomplet le serait
	 * N fois, et la première date ouverte trop tard est la seule que le message nomme.
	 *
	 * La fermeture de chaque date suit son nouveau créneau (`prepareOrderEnd()`). La configuration se
	 * lit une fois par AMAP et les points de toutes les dates en une requête.
	 */
	public static function prepareSlotCollection(\Collection $c, array $input): void {

		foreach($c as $e) {

			$l = new \PropertyList('update');

			$e->build(self::getPropertiesUpdate(), $input, $l);

			if($l->getInvalid() !== []) {
				return;
			}

		}

		\shop\PointLib::applyToDates($c->getColumnCollection('shopDate'));

		$configurations = [];

		foreach($c->getColumnCollection('amap', 'amap') as $eStructure) {
			$configurations[$eStructure['id']] = ConfigurationLib::readByStructure($eStructure);
		}

		foreach($c as $e) {
			self::prepareOrderEnd($e, $configurations[$e['amap']['id']]);
		}

	}

	public static function updateSlotCollection(\Collection $c): void {

		$cDate = $c->getColumnCollection('shopDate', 'shopDate');

		Distribution::model()->beginTransaction();

			foreach($c as $e) {
				self::update($e, ['slotStart', 'slotEnd']);
			}

			self::lockForOrderEnd($cDate);

			foreach($cDate as $eDate) {
				\shop\DateLib::update($eDate, ['orderStartAt', 'orderEndAt']);
			}

		Distribution::model()->commit();

	}

	/**
	 * Annuler et rétablir n'écrivent que `status`, et **rien** sur la date de boutique : une date passée
	 * en INACTIVE serait reprise en CLOSED par `DateLib::finish()` le lendemain, et la distribution
	 * annulée sortirait de la saison sans que personne ne l'ait demandé.
	 *
	 * L'instant de l'annulation (`canceledAt`) s'écrit avec l'état et se vide au rétablissement : la
	 * fiche d'une souscription signée après lui ne barre pas une date qu'elle n'a jamais engagée
	 * (`SubscriptionDistributionLib::isAfterSignature()`).
	 */
	public static function updateStatusCollection(\Collection $c, string $status): void {

		$canceledAt = match($status) {
			Distribution::CANCELED => \Clock::datetime(),
			Distribution::ACTIVE => NULL
		};

		Distribution::model()->beginTransaction();

			foreach($c as $e) {
				$e['status'] = $status;
				$e['canceledAt'] = $canceledAt;
				self::update($e, ['status', 'canceledAt']);
			}

		Distribution::model()->commit();

	}

	/**
	 * Les ventes de chaque date, que l'annulation et le déplacement emportent (`cSale`), et parmi
	 * elles celles qui les refusent (`cSaleBlocking`, R12). Les ventes se lisent pour toute la
	 * sélection en une requête, l'attente au TPE de chaque date par `SaleLib::getBlocking()`.
	 */
	public static function fillSalesAttached(\Collection $c): void {

		$c->expects(['shopDate']);

		$ccSale = SaleLib::getByShopDates($c->getColumnCollection('shopDate'));

		foreach($c as $e) {

			$shopDateId = $e['shopDate']['id'];

			$e['cSale'] = $ccSale->offsetExists($shopDateId) ? $ccSale[$shopDateId] : new \Collection();
			$e['cSaleBlocking'] = SaleLib::getBlocking($e['cSale']);

		}

	}

	/**
	 * R12 sur une sélection : une seule date bloquée refuse le lot entier, avant toute écriture. Le
	 * refus nomme les ventes de toutes les dates bloquées en un message, `Fail::log()` ne
	 * dédoublonnant pas.
	 */
	public static function prepareCancelCollection(\Collection $c): void {

		self::fillSalesAttached($c);

		$cSaleBlocking = new \Collection();

		foreach($c as $e) {

			if($e->acceptSales() === FALSE) {
				$cSaleBlocking->appendCollection($e['cSaleBlocking']);
			}

		}

		if($cSaleBlocking->notEmpty()) {
			Distribution::fail('cancel.sales', ['cSale' => $cSaleBlocking]);
		}

	}

	/**
	 * Annuler (R2) : les dates passent CANCELED et leurs ventes avec elles, par
	 * `\selling\SaleLib::updatePreparationStatusCollection()`, jamais supprimées. Rétablir passe par
	 * `restoreCollection()`, qui efface la marque des paniers retenus sur ces dates (`saleCreatedAt`) :
	 * la nuit (A2) et le geste du producteur (A1) recréent alors ce qui manque, l'anti-join de
	 * `SubscriptionDistributionLib::selectMissing()` écartant les lignes annulées.
	 *
	 * R11 (décidé le 30/09) : le geste du bureau suffit, sans l'accord des producteurs, sur le
	 * précédent de `shop\DateLib::close()` (`shop/lib/Date.l.php:1742`). Le droit est celui de la
	 * distribution, que la page a validé, et aucun `canWrite()` de `selling\Sale` n'est consulté : il
	 * pèserait le membre connecté sur la structure du producteur, que le bureau n'administre pas.
	 *
	 * Le panier des souscriptions signées est déduit (G9-19), par la suite que l'annulation d'une
	 * livraison par son producteur emprunte (`deductCollection()`) : les paniers que d'autres dates
	 * avaient reportés sur celles-ci restent dus (G11-05).
	 *
	 * Tout se verrouille avant la première lecture de la transaction (`lockForCancelCollection()`).
	 *
	 * Les e-mails partent après la validation de la transaction : toujours aux inscrits des permanences
	 * retirées (`DutyLib::notifyCanceled()`), et aux adhérents et producteurs de chaque date quand le
	 * bureau choisit de les prévenir (`$notify`), depuis le panneau d'une date comme depuis celui d'une
	 * sélection (G11-05). Rend le nombre d'e-mails remis à `SendLib`.
	 */
	public static function cancelCollection(\Collection $c, bool $notify = FALSE): int {

		$c->expects(['cSale', 'shopDate' => ['deliveryDate']]);

		// Les destinataires se lisent avant la transaction, qui sort leurs paniers de la date.
		if($notify) {

			// Une copie : `fillNotified()` parcourt les dates de l'annulation, et une collection n'a
			// qu'un curseur, que la boucle tient.
			$cDistributionCanceled = clone $c;

			foreach($c as $e) {
				self::fillNotified($e, $cDistributionCanceled);
			}

		}

		$cSale = new \Collection();

		foreach($c as $e) {
			$cSale->appendCollection($e['cSale']);
		}

		Distribution::model()->beginTransaction();

			if(self::lockForCancelCollection($c) === FALSE) {
				Distribution::model()->commit();
				Distribution::fail('cancel.changed');
				return 0;
			}

			// Les ventes avant la date : elles se verrouillent avant de répondre, et une date ne passe pas
			// annulée quand ses ventes refusent de l'être.
			$cSubscriptionDistributionMoved = self::deductCollection($c, new Producer(), new Distribution(), function() use($c, $cSale): bool {

				if(\selling\SaleLib::updatePreparationStatusCollection($cSale, \selling\Sale::CANCELED) === FALSE) {
					return FALSE;
				}

				self::updateStatusCollection($c, Distribution::CANCELED);

				return TRUE;

			});

			if($cSubscriptionDistributionMoved === NULL) {
				Distribution::model()->commit();
				return 0;
			}

		Distribution::model()->commit();

		$sent = 0;

		foreach($c as $e) {
			$sent += DutyLib::notifyCanceled($e);
		}

		// Chaque date annulée écrit pour les paniers reportés qu'elle portait, que `deductCollection()`
		// rend avec leur date d'accueil d'avant l'écriture.
		if($notify) {
			foreach($c as $e) {
				$sent += self::notifyCancel($e, $cSubscriptionDistributionMoved->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['postponedTo']->is($e)));
			}
		}

		return $sent;

	}

	/**
	 * La déduction d'une annulation, que le bureau qui annule des distributions
	 * (`cancelCollection()`) et le producteur qui annule sa livraison
	 * (`DistributionHolderLib::cancelDelivery()`) partagent, bornée à ce producteur quand il est donné.
	 * Les paniers que d'autres dates avaient reportés sur `$cDistribution` restent dus (G11-05) :
	 * chacun part à la distribution suivante de son contrat
	 * (`SubscriptionDistributionLib::getHostedNext()`), et seul celui qui n'en a plus est déduit. Ils se
	 * lisent sous les verrous de l'appelant, avec les ventes de la date qui les reçoit : une vente qui
	 * ne change plus refuse le geste avant toute écriture, au nom de `$eElement`, l'élément du geste.
	 *
	 * Ce qui passe annulé est à l'appelant (`$cancel`), entre ce refus et les écritures communes : la
	 * distribution entière et ses ventes pour le bureau, la désignation et ses ventes pour le
	 * producteur. Faux, rien d'autre ne s'écrit. Les montants des souscriptions se recalculent ensuite,
	 * une date annulée sortant du contrat avec ce qu'elle portait.
	 *
	 * Rend les paniers reportés qui partent à une autre date, avec leur date d'accueil d'avant
	 * l'écriture, pour les e-mails ; NULL quand rien ne s'est écrit. L'appelant tient la transaction.
	 */
	public static function deductCollection(\Collection $cDistribution, Producer $eProducer, Distribution|DistributionHolder $eElement, \Closure $cancel): ?\Collection {

		$cSubscriptionDistributionHosted = SubscriptionDistributionLib::getHostedNext($cDistribution, $eProducer);
		$cSaleHosted = self::prepareSalesHosted($cSubscriptionDistributionHosted);

		$cSaleBlocking = SaleLib::getBlocking($cSaleHosted);

		if($cSaleBlocking->notEmpty()) {
			$eElement::fail('cancel.sales', ['cSale' => $cSaleBlocking]);
			return NULL;
		}

		// Clonés avant l'écriture : `postponeHosted()` pose sur ces éléments leur nouvelle date d'accueil,
		// et les e-mails disent celle qu'ils quittent.
		$cSubscriptionDistributionMoved = $cSubscriptionDistributionHosted->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['eDistributionNext']->notEmpty());

		if($cancel() === FALSE) {
			return NULL;
		}

		SubscriptionDistributionLib::postponeHosted($cSubscriptionDistributionHosted);

		SaleLib::updateSubscriptionItems($cSaleHosted);

		SubscriptionPaymentLib::recalculateByDistributions($cDistribution);

		return $cSubscriptionDistributionMoved;

	}

	/**
	 * Les ventes des dates qui reçoivent les paniers reportés que l'annulation, du bureau ou du
	 * producteur (`DistributionHolderLib::cancelDelivery()`), fait suivre
	 * (`SubscriptionDistributionLib::getHostedNext()`), la quantité déjà ajoutée
	 * (`SaleLib::prepareHosted()`). Les paniers se rangent par date qui reçoit : deux paniers d'une
	 * même souscription partis de deux dates annulées vers la même suivante s'ajoutent sur la même
	 * vente, en une seule écriture.
	 */
	public static function prepareSalesHosted(\Collection $cSubscriptionDistributionHosted): \Collection {

		$cDistributionNext = new \Collection();
		$ccSubscriptionDistribution = [];

		foreach($cSubscriptionDistributionHosted as $eSubscriptionDistribution) {

			$eDistributionNext = $eSubscriptionDistribution['eDistributionNext'];

			if($eDistributionNext->empty()) {
				continue;
			}

			if($cDistributionNext->offsetExists($eDistributionNext['id']) === FALSE) {
				$cDistributionNext[$eDistributionNext['id']] = $eDistributionNext;
				$ccSubscriptionDistribution[$eDistributionNext['id']] = new \Collection();
			}

			$ccSubscriptionDistribution[$eDistributionNext['id']][] = $eSubscriptionDistribution;

		}

		$cSale = new \Collection();

		foreach($cDistributionNext as $distributionId => $eDistributionNext) {

			foreach(SaleLib::prepareHosted($ccSubscriptionDistribution[$distributionId], $eDistributionNext) as $eSale) {
				$cSale[] = $eSale;
			}

		}

		return $cSale;

	}

	/**
	 * Ceux que prévient le bureau qui déplace ou annule une distribution (G10-12, G9-19 T4), et le
	 * producteur qui annule sa livraison (`DistributionHolderLib::fillCancel()`) : les adhérents qui y
	 * ont un panier et une adresse (`cCustomerNotified`), et les producteurs qui livrent ces paniers
	 * (`cProducerNotified`), avec leur structure, qui fait l'adresse de l'e-mail. Le producteur lit sa
	 * seule livraison, qu'il passe en `$e`.
	 *
	 * Le bureau qui annule lit les paniers de la date sans passer par les livraisons, et les range par
	 * le producteur de leur contrat : la déduction (`deductCollection()`) prend aussi un panier reporté
	 * sur la date d'un producteur dont la livraison n'y est pas tenue, et l'annulation prévient chaque
	 * adhérent qu'elle déduit, avec ce producteur. Le bureau qui déplace lit les livraisons tenues, seules à servir
	 * un panier ce jour-là.
	 *
	 * Une annulation donne ses dates (`$cDistributionCanceled`). Ses paniers sont ceux qu'elle retire ou
	 * fait suivre à une autre date (`SubscriptionDistributionLib::getEngagedInContractByDistribution()`),
	 * la lecture même du tableau des déductions et des paniers qui suivent : elle prévient l'adhérent de
	 * chaque panier qu'elle déduit ou fait suivre, et aucun autre. L'absence reportée sur une autre date
	 * en est : sa date d'origine la facture (`selectBilled()`), et l'annulation de cette date la déduit.
	 * Sans date annulée, le déplacement prévient les adhérents des paniers servis ce jour-là
	 * (`getServedByHolder()`), ceux qu'il déplace.
	 *
	 * L'annulation prévient aussi l'adhérent sorti de l'AMAP, puisqu'elle déduit son panier : le tableau
	 * des déductions le nomme, et les prévenus sont ceux de ce tableau. Le déplacement, qui ne déduit
	 * rien, ne le prévient pas, comme l'inscrit d'une permanence (`DutyLib::notifyCanceled()`). La
	 * lecture précède le geste, qui sort les paniers de la date.
	 *
	 * `cSubscriptionDistributionEngaged` porte ces paniers, ceux de l'adhérent sorti compris.
	 * `cCustomerUnreachable` porte les adhérents de ces paniers qui n'ont pas d'adresse : l'écran les
	 * nomme, pour dire qui prévenir autrement.
	 *
	 * `subscriptionDistributionsNotified` range par adhérent prévenu les lignes de ses paniers, et
	 * `subscriptionDistributionsProducer` par producteur : chaque e-mail ne dit déduit que ce que
	 * l'annulation ne fait pas suivre (`notifyCancel()`).
	 */
	public static function fillNotified(Distribution|DistributionHolder $e, \Collection $cDistributionCanceled = new \Collection()): void {

		$cProducerRead = new \Collection();
		$ccSubscriptionDistribution = [];

		if($e instanceof Distribution and $cDistributionCanceled->notEmpty()) {

			$eDistribution = $e;

			foreach(SubscriptionDistributionLib::getEngagedInContractByDistribution($eDistribution, new Producer(), $cDistributionCanceled) as $eSubscriptionDistribution) {

				$producerId = $eSubscriptionDistribution['subscription']['contract']['producer']['id'];

				$ccSubscriptionDistribution[$producerId] ??= new \Collection();
				$ccSubscriptionDistribution[$producerId][$eSubscriptionDistribution['id']] = $eSubscriptionDistribution;

			}

			if($ccSubscriptionDistribution !== []) {

				$cProducerRead = Producer::model()
					->select(Producer::getSelection())
					->whereId('IN', array_keys($ccSubscriptionDistribution))
					->sort('id')
					->getCollection(NULL, NULL, 'id');

			}

		} else {

			if($e instanceof DistributionHolder) {

				$eDistribution = $e['distribution'];
				$cDistributionHolder = new \Collection([$e]);

			} else {

				$eDistribution = $e;
				$cDistributionHolder = DistributionHolder::model()
					->select([
						'id', 'distribution',
						'producer' => Producer::getSelection()
					])
					->whereDistribution($e)
					->whereStatus(DistributionHolder::ACTIVE)
					->sort('id')
					->getCollection(NULL, NULL, 'id');

			}

			foreach($cDistributionHolder as $eDistributionHolder) {

				$eProducer = $eDistributionHolder['producer'];

				$cProducerRead[$eProducer['id']] = $eProducer;

				if($cDistributionCanceled->empty()) {
					$ccSubscriptionDistribution[$eProducer['id']] = SubscriptionDistributionLib::getServedByHolder($eDistributionHolder)
						->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['engaged']);
				} else {
					$ccSubscriptionDistribution[$eProducer['id']] = SubscriptionDistributionLib::getEngagedInContractByDistribution($eDistribution, $eProducer, $cDistributionCanceled);
				}

			}

		}

		$cSubscriptionDistributionEngaged = new \Collection();
		$cCustomer = new \Collection();
		$cCustomerUnreachable = new \Collection();
		$cProducer = new \Collection();
		$subscriptionDistributions = [];
		$subscriptionDistributionsProducer = [];

		foreach($cProducerRead as $eProducer) {

			$cSubscriptionDistribution = $ccSubscriptionDistribution[$eProducer['id']];

			if($cSubscriptionDistribution->empty()) {
				continue;
			}

			$cProducer[$eProducer['id']] = $eProducer;

			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {

				$cSubscriptionDistributionEngaged[$eSubscriptionDistribution['id']] = $eSubscriptionDistribution;
				$subscriptionDistributionsProducer[$eProducer['id']][] = $eSubscriptionDistribution['id'];

				$eCustomer = $eSubscriptionDistribution['subscription']['customer'];

				if($cDistributionCanceled->empty() and $eCustomer['status'] !== \selling\Customer::ACTIVE) {
					continue;
				}

				if($eCustomer['email'] === NULL) {
					$cCustomerUnreachable[$eCustomer['id']] = $eCustomer;
				} else {
					$cCustomer[$eCustomer['id']] = $eCustomer;
					$subscriptionDistributions[$eCustomer['id']][] = $eSubscriptionDistribution['id'];
				}

			}

		}

		$e['cSubscriptionDistributionEngaged'] = $cSubscriptionDistributionEngaged;
		$e['cCustomerNotified'] = $cCustomer->sort('name', natural: TRUE);
		$e['cCustomerUnreachable'] = $cCustomerUnreachable->sort('name', natural: TRUE);
		$e['cProducerNotified'] = $cProducer;
		$e['subscriptionDistributionsNotified'] = $subscriptionDistributions;
		$e['subscriptionDistributionsProducer'] = $subscriptionDistributionsProducer;

	}

	/**
	 * Ce que le panneau d'annulation, du bureau comme du producteur, dit sous son titre et sur ses
	 * rangs : les contrats des rangs de ses deux tableaux, les paniers déduits et ceux qui passent à
	 * une autre date (`contracts`, vide quand le panneau n'a aucun rang), le nombre d'adhérents des
	 * rangs du tableau des déductions, chacun compté une fois, sorti de l'AMAP compris (`customers`),
	 * et si chaque rang nomme son contrat (`withContract`, faux quand le sous-titre nomme le seul).
	 * Les contrats se lisent sur les rangs et non sur les livraisons actives de la date : au bureau,
	 * un panier reporté suit la livraison de sa date d'origine, que le producteur a pu refuser ici.
	 */
	public static function fillCancelContracts(Distribution|DistributionHolder $e, \Collection $cSubscriptionDistributionDeducted, \Collection $cSubscriptionDistributionFollowing): void {

		$contracts = [];

		foreach([$cSubscriptionDistributionDeducted, $cSubscriptionDistributionFollowing] as $cSubscriptionDistribution) {
			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
				$eSubscription = $eSubscriptionDistribution['subscription'];
				$contracts[$eSubscription['contract']['id']] = $eSubscription['contract']['name'];
			}
		}

		$e['contracts'] = array_values($contracts);
		$e['withContract'] = (count($e['contracts']) > 1);

		$customers = [];

		foreach($cSubscriptionDistributionDeducted as $eSubscriptionDistribution) {
			$customers[$eSubscriptionDistribution['subscription']['customer']['id']] = TRUE;
		}

		$e['customers'] = count($customers);

	}

	/**
	 * Les e-mails de l'annulation quand le bureau choisit de prévenir, au nom du collectif : un à chaque
	 * adhérent et un à chaque producteur.
	 *
	 * Les paniers reportés sur la date qui partent à la suivante de leur contrat (G11-05,
	 * `$cSubscriptionDistributionMoved`, que `deductCollection()` rend) se disent à
	 * leur adhérent, avec leur nouvelle date, et se comptent à leur producteur à part de ceux qui sont
	 * déduits. L'adhérent dont ce sont les seuls paniers du jour ne lit pas de déduction.
	 *
	 * Ce qui est remis à `SendLib` reste sur la date, sous `mailsNotified`, une paire adresse et contenu
	 * par e-mail. En dev comme en test, `SendLib::send()` n'écrit rien pour une adresse hors de
	 * `MailSetting::$devSendOnly`, et c'est la seule trace du texte envoyé qu'un test puisse lire.
	 */
	private static function notifyCancel(Distribution $e, \Collection $cSubscriptionDistributionMoved): int {

		$e->expects(['amap', 'cCustomerNotified', 'cProducerNotified', 'subscriptionDistributionsNotified', 'subscriptionDistributionsProducer']);

		$eStructureAmap = \structure\StructureLib::getById($e['amap']);

		$cDistributionNamed = new \Collection([$e]);

		foreach($cSubscriptionDistributionMoved as $eSubscriptionDistribution) {
			$cDistributionNamed[] = $eSubscriptionDistribution['distribution'];
			$cDistributionNamed[] = $eSubscriptionDistribution['eDistributionNext'];
		}

		self::fillWithYear($cDistributionNamed);

		$mails = [];

		foreach($e['cCustomerNotified'] as $eCustomer) {

			$subscriptionDistributions = $e['subscriptionDistributionsNotified'][$eCustomer['id']];

			$cSubscriptionDistributionCustomer = $cSubscriptionDistributionMoved->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => in_array($eSubscriptionDistribution['id'], $subscriptionDistributions, TRUE));
			$deducted = (array_diff($subscriptionDistributions, $cSubscriptionDistributionCustomer->getIds()) !== []);

			$content = MailUi::getDistributionCanceledMail($eStructureAmap, $e, $eCustomer, $deducted, $cSubscriptionDistributionCustomer);

			new \mail\SendLib()
				->setStructure($eStructureAmap)
				->setCustomer($eCustomer)
				->setFromName($eStructureAmap['name'])
				->setTo($eCustomer['email'])
				->setReplyTo($eStructureAmap['legalEmail'])
				->setContent(...$content)
				->send();

			$mails[] = [$eCustomer['email'], $content];

		}

		foreach($e['cProducerNotified'] as $eProducer) {

			$subscriptionDistributions = $e['subscriptionDistributionsProducer'][$eProducer['id']];

			$moved = $cSubscriptionDistributionMoved->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => in_array($eSubscriptionDistribution['id'], $subscriptionDistributions, TRUE))->count();
			$deducted = count($subscriptionDistributions) - $moved;

			$content = MailUi::getDistributionCanceledProducerMail($eStructureAmap, $eProducer, $e, $deducted, $moved);

			new \mail\SendLib()
				->setStructure($eStructureAmap)
				->setFromName($eStructureAmap['name'])
				->setTo($eProducer['producer']['legalEmail'])
				->setReplyTo($eStructureAmap['legalEmail'])
				->setContent(...$content)
				->send();

			$mails[] = [$eProducer['producer']['legalEmail'], $content];

		}

		$e['mailsNotified'] = $mails;

		return count($mails);

	}

	/**
	 * Ceux que l'annulation de ces distributions prévient, pour le panneau d'une sélection (G11-05) :
	 * les adhérents et les producteurs de chacune (`fillNotified()`), réunis, chacun une fois. Le panneau
	 * les compte, l'annulation écrit ensuite à chacun pour chaque date où il a un panier. Les adhérents
	 * sans adresse se réunissent de même, pour que le panneau les nomme.
	 *
	 * @return array{\Collection, \Collection, \Collection} les adhérents prévenus, les producteurs, puis les adhérents sans adresse
	 */
	public static function getNotifiedByDistributions(\Collection $c): array {

		$cCustomer = new \Collection();
		$cProducer = new \Collection();
		$cCustomerUnreachable = new \Collection();

		// Une copie, pour la raison écrite sur `cancelCollection()`.
		$cDistributionCanceled = clone $c;

		foreach($c as $e) {

			self::fillNotified($e, $cDistributionCanceled);

			foreach($e['cCustomerNotified'] as $eCustomer) {
				$cCustomer[$eCustomer['id']] = $eCustomer;
			}

			foreach($e['cProducerNotified'] as $eProducer) {
				$cProducer[$eProducer['id']] = $eProducer;
			}

			foreach($e['cCustomerUnreachable'] as $eCustomer) {
				$cCustomerUnreachable[$eCustomer['id']] = $eCustomer;
			}

		}

		return [$cCustomer, $cProducer, $cCustomerUnreachable->sort('name', natural: TRUE)];

	}

	/**
	 * Les verrous de l'annulation, à prendre en toute première instruction de sa transaction, et vrai
	 * quand toutes les dates s'annulent encore.
	 *
	 * L'AMAP d'abord (`lockAmap()`) : une annulation recompte les échéances des souscriptions qui
	 * portaient la date, et fait passer des paniers reportés à une autre date, que l'annulation d'une
	 * autre date, du bureau ou d'un producteur, peut annuler au même moment. Sans verrou
	 * commun, chacune lit l'autre comme si elle n'avait pas eu lieu.
	 *
	 * Les dates ensuite, dont le statut se relit sous le verrou : de deux annulations de la même date,
	 * la seconde trouve la date annulée et se refuse sans rien écrire. L'ordre des identifiants évite
	 * que deux sélections croisées s'attendent l'une l'autre.
	 */
	public static function lockForCancelCollection(\Collection $c): bool {

		$c->expects(['amap']);

		self::lockAmap($c->first()['amap']);

		$ids = $c->getIds();
		sort($ids);

		foreach($ids as $id) {

			$eDistributionLocked = Distribution::model()
				->select(['status'])
				->whereId($id)
				->getForUpdate();

			if($eDistributionLocked->acceptCancel() === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	/**
	 * Le verrou commun aux gestes qui recomptent les échéances des souscriptions d'une AMAP ou en
	 * reportent les paniers vers une date d'accueil, dont l'annulation d'une distribution par le
	 * bureau et celle d'une livraison par son producteur (`DistributionHolderLib::lockForCancel()`),
	 * au geste qui relit les jours déjà occupés puis pose des dates (`createCollection()`), à celui qui
	 * rétablit des dates annulées (`restoreCollection()`, `updateDates()`), et à la signature d'un
	 * changement de formule (`SubscriptionRequestLib::sign()`). La ligne de la structure, qui existe
	 * pour toute AMAP, porte le verrou ; rien ne s'y écrit.
	 *
	 * Il se prend avant tout autre, et les verrous de cette liste se prennent dans cet ordre, pour
	 * que deux gestes ne s'attendent jamais l'un l'autre en croix : l'AMAP, les contrats du producteur
	 * (`SubscriptionLib::lockContractsByProducer()`), la distribution, la livraison, les souscriptions,
	 * les demandes qui les désignent, puis leurs lignes. Un geste peut sauter un rang, jamais revenir à
	 * un rang qu'il a dépassé.
	 */
	public static function lockAmap(\structure\Structure $eStructureAmap): void {

		$eStructureAmap->expects(['id']);

		\structure\Structure::model()
			->select('id')
			->whereId($eStructureAmap)
			->getForUpdate();

	}

	/**
	 * Rétablir : les dates repassent ACTIVE. Leurs lignes `SubscriptionDistribution` sont restées à
	 * l'annulation, la date rétablie rentre donc dans le contrat de chaque souscription qui la porte.
	 * Leurs ventes, annulées avec elles (`cancelCollection()`), se recréent au passage suivant de la
	 * tâche des ventes : la marque des lignes retenues sur ces dates s'efface
	 * (`SubscriptionDistributionLib::resetSaleCreatedByDistributions()`).
	 *
	 * L'AMAP avant les dates (`lockAmap()`), dans l'ordre de tous les gestes qui recomptent les
	 * échéances : une annulation de la même AMAP peut recompter au même moment celles des mêmes
	 * souscriptions, et chacun doit lire ce que l'autre a écrit.
	 */
	public static function restoreCollection(\Collection $c): void {

		$c->expects(['amap']);

		Distribution::model()->beginTransaction();

			self::lockAmap($c->first()['amap']);

			self::updateStatusCollection($c, Distribution::ACTIVE);

			SubscriptionDistributionLib::resetSaleCreatedByDistributions($c);

			SubscriptionPaymentLib::recalculateByDistributions($c);

		Distribution::model()->commit();

	}

	/**
	 * L'alerte au bureau est partie pour cette date : la marque qui l'empêche de repartir la nuit
	 * suivante, la passe retenant une fenêtre et non le seul jour du délai.
	 *
	 * Elle se pose **après** l'envoi et jamais avant : un envoi qui échoue laisse la date à `NULL`,
	 * et la nuit suivante la reprend.
	 */
	public static function markDutyAlerted(Distribution $e): void {

		$e['dutyAlertEmailedAt'] = \Clock::datetime();

		self::update($e, ['dutyAlertEmailedAt']);

	}

	/**
	 * Réserve l'envoi de ce qui reste à régler pour cette date, et dit si c'est cette passe qui l'a
	 * réservé. À l'inverse de `markDutyAlerted()`, la marque se pose **avant** l'envoi : l'`UPDATE`
	 * gardé par `paymentEmailedAt IS NULL` est atomique, et de deux passes simultanées une seule touche
	 * la ligne. Un envoi qui échoue ensuite est perdu plutôt que doublé (G9-31, H6 et H10).
	 */
	public static function reservePaymentEmail(Distribution $e): bool {

		$e->expects(['id']);

		$e['paymentEmailedAt'] = \Clock::datetime();

		return (Distribution::model()
			->select(['paymentEmailedAt'])
			->wherePaymentEmailedAt(NULL)
			->update($e) === 1);

	}

	/**
	 * Réserve l'e-mail de la distribution pour cette date, et dit si c'est cette passe qui l'a réservé,
	 * sur le modèle de `reservePaymentEmail()` et pour la même raison.
	 */
	public static function reserveDistributionEmail(Distribution $e): bool {

		$e->expects(['id']);

		$e['distributionEmailedAt'] = \Clock::datetime();

		return (Distribution::model()
			->select(['distributionEmailedAt'])
			->whereDistributionEmailedAt(NULL)
			->update($e) === 1);

	}

	/**
	 * Réserve la relance de ce qui reste impayé après cette date, et dit si c'est cette passe qui l'a
	 * réservée, sur le modèle de `reservePaymentEmail()` et pour la même raison.
	 */
	public static function reserveUnpaidEmail(Distribution $e): bool {

		$e->expects(['id']);

		$e['unpaidEmailedAt'] = \Clock::datetime();

		return (Distribution::model()
			->select(['unpaidEmailedAt'])
			->whereUnpaidEmailedAt(NULL)
			->update($e) === 1);

	}

}
?>
