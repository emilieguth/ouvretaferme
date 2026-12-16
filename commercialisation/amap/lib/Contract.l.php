<?php
namespace amap;

/**
 * Le contrat qu'un producteur ouvre sur une AMAP : une période, un profil de départ, des produits,
 * et les réglages qui gouvernent les souscriptions.
 *
 * Un contrat **couvre une période, il ne retient que les dates qu'il écarte** : ses distributions
 * sont celles de son collectif, actives, comprises dans `[startAt, endAt]` et tenues par son
 * producteur, moins celles que le contrat écarte (`ContractExclusionLib`). Elles se lisent par
 * `getDistributionsByContract()`, le geste qui désigne ce qu'un producteur tient vivant sur sa fiche
 * (`DistributionHolderLib::synchronizeByProducer()`) et valant pour tous ses contrats à la fois.
 */
class ContractLib extends ContractCrud {

	const RULE_SUBSCRIPTIONS = 'subscriptions';
	const RULE_ENGAGEMENT = 'engagement';
	const RULE_ABSENCES = 'absences';
	const RULE_PAYMENT = 'payment';
	const RULE_CHANGE = 'change';
	const RULE_ORDERS = 'orders';

	const CONFLICT_ABSENCES = 'absences';
	const CONFLICT_LATE = 'late';

	/**
	 * Les mots de saison qu'un nom de contrat peut porter, et les mois que chacun couvre
	 * (`getNameSeasonWord()`). Le mot s'écrit dans le nom, une donnée que le producteur a saisie dans sa
	 * langue, et non dans l'interface : il ne se traduit pas.
	 */
	const SEASON_WORDS = [
		'printemps' => [3, 4, 5],
		'été' => [6, 7, 8],
		'automne' => [9, 10, 11],
		'hiver' => [12, 1, 2]
	];

	/**
	 * Ce que construit la création d'un contrat, par la seconde marche du tunnel comme par la
	 * duplication (`duplicate()`). La marche ne demande que le nom et la période, avec le profil de la
	 * première : la clôture et les places n'y sont pas postées, et un champ absent vaut `NULL`, qui
	 * passe toutes leurs étapes. La liste les garde pour la duplication, qui les reprend du contrat
	 * copié et les rejuge contre la période déplacée. Aucune des autres propriétés n'y figure, le
	 * schéma leur donnant une valeur de départ que l'onglet Paramètres reprend ensuite.
	 *
	 * `producer` n'y est pas : il vient de l'adresse et non du formulaire, et `getCreateElement()` le
	 * pose sur l'élément avant tout `build()`, comme `amap` sur un `Producer` et `duty` sur un
	 * `Volunteer`.
	 *
	 * ⚠️ L'ordre compte comme à la mise à jour : `consistency` sur `endAt` lit `startAt`, `early` sur
	 * `subscriptionEndAt` lit `startAt`, et `inPeriod` sur `subscriptionEndAt` lit `endAt`.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name', 'profile', 'startAt', 'endAt', 'subscriptionEndAt', 'places'];
	}

	/**
	 * ⚠️ L'ordre compte, et des étapes nommées en dépendent : `consistency` sur `endAt` lit
	 * `startAt`, `inPeriod` sur `subscriptionEndAt` et `afterEnd` sur `paymentDates` lisent `endAt`,
	 * `early` sur `subscriptionEndAt` lit `startAt`, `closesOrder` sur `subscriptionEndAt` lit
	 * `subscriptionEndClosesOrder`, `range` sur `paymentCounts` lit `paymentMode` et `paymentDates`,
	 * `empty` sur `paymentMethods` lit `paymentMode`, `kept` et `accepted` sur `paymentMethodDefault`
	 * lisent `paymentMode` et `paymentMethods`, `required` sur
	 * `paymentIban` et `paymentTransferLabel` lit `paymentMode` et `paymentMethods`, `aboveMaximum`
	 * sur `absencesMin` lit `absencesMax`, `postponed` sur `absencesMin` lit `absence`.
	 * Chacune lit sa voisine sur l'élément, donc une propriété construite après l'étape qui la lit
	 * lui laisse comparer l'ancienne valeur, sans aucune erreur. Même contrainte, même raison que
	 * `DistributionLib::getPropertiesUpdate()`.
	 */
	public static function getPropertiesUpdate(?string $origin = NULL): array {

		return [
			'name', 'profile',
			'startAt', 'endAt',
			'places', 'subscriptionEndClosesOrder', 'subscriptionEndAt', 'subscriptionDelay', 'subscriptionLate',
			'distributionsMin', 'absencesMax', 'absence', 'absencesMin', 'absenceDelay', 'changeDelay',
			'saleDelay', 'orderDelay',
			'paymentOnline', 'paymentMode', 'invoicing', 'paymentDates', 'paymentCounts', 'paymentMin',
			'paymentMethods', 'paymentMethodDefault', 'paymentCheckOrder',
			'paymentIban', 'paymentTransferLabel',
			'conditions', 'description'
		];

	}

	/**
	 * Ce que la marche « Ce que vous proposez » écrit du contrat lui-même, avec ses lignes.
	 */
	public static function getPropertiesPresentation(): array {
		return ['description'];
	}

	/**
	 * Les règles que la dernière marche du tunnel relit, chacune changée dans son panneau.
	 *
	 * Chaque règle s'écrit par sa propre liste et non par celle de `doUpdateSettings` : `build()`
	 * construit toutes les propriétés qu'on lui nomme, et une propriété absente du POST y vaut `NULL`,
	 * donc un panneau qui ne poste que l'engagement viderait les places et la clôture.
	 *
	 * Les absences et le changement de formule n'existent que sur un panier de saison : une commande
	 * par date ne s'engage sur aucune date qu'on pourrait manquer, et n'a pas de formule. La date
	 * limite des commandes n'existe qu'en commande par date, où l'adhérent change ses quantités
	 * date par date, et sa commande figée à la clôture des souscriptions n'existe qu'avec une
	 * clôture, donc une période. Une règle
	 * qui ne s'applique pas au contrat rend une liste vide, que la page refuse comme une règle inconnue.
	 */
	public static function getRuleProperties(Contract $e, ?string $rule): array {

		$e->expects(['profile']);

		return match($rule) {
			self::RULE_SUBSCRIPTIONS => $e->hasPeriod()
				? ['places', ...self::getPropertiesClosesOrder($e), 'subscriptionEndAt', 'subscriptionDelay', 'subscriptionLate']
				: ['places', 'subscriptionDelay', 'subscriptionLate'],
			self::RULE_ENGAGEMENT => match($e['profile']) {
				Contract::SEASON_BASKET => ['absencesMax', 'absencesMin'],
				Contract::ORDER_BY_DATE => ['distributionsMin']
			},
			self::RULE_ABSENCES => match($e['profile']) {
				Contract::SEASON_BASKET => ['absence', 'absenceDelay'],
				Contract::ORDER_BY_DATE => []
			},
			self::RULE_CHANGE => match($e['profile']) {
				Contract::SEASON_BASKET => ['changeDelay'],
				Contract::ORDER_BY_DATE => []
			},
			self::RULE_ORDERS => match($e['profile']) {
				Contract::SEASON_BASKET => [],
				Contract::ORDER_BY_DATE => ['orderDelay']
			},
			self::RULE_PAYMENT => self::getPropertiesPayment(period: $e->hasPeriod()),
			default => []
		};

	}

	/**
	 * La commande figée à la clôture des souscriptions, que les réglages postent avec la clôture
	 * (`doUpdateSettings`, `RULE_SUBSCRIPTIONS`) : elle n'existe qu'en commande par date, le panier de
	 * saison ne commandant rien date par date. Elle se construit avant la clôture, dont l'étape
	 * `closesOrder` la lit.
	 */
	public static function getPropertiesClosesOrder(Contract $e): array {

		$e->expects(['profile']);

		return match($e['profile']) {
			Contract::SEASON_BASKET => [],
			Contract::ORDER_BY_DATE => ['subscriptionEndClosesOrder']
		};

	}

	/**
	 * Ce que règle le panneau « Le règlement », sur l'onglet Paramètres comme sur la dernière marche.
	 * Le mode vient en tête, et les moyens avant le moyen par défaut, l'IBAN et le libellé, pour l'ordre
	 * écrit sur `getPropertiesUpdate()`.
	 *
	 * La marche « Le règlement » du parcours rend la même liste, et n'en construit les dates et les
	 * nombres de règlements que sous les modes où elle les montre (`getPropertiesPaymentDates()`,
	 * `getPropertiesPaymentCounts()`).
	 *
	 * `paymentOnline` ne se propose pas : une souscription n'ouvre pas de règlement en ligne.
	 *
	 * Le minimum par échéance se construit sous tout mode, comme les dates de l'onglet Paramètres : son
	 * champ, masqué hors de l'échéancier, reposte la valeur posée, qu'un retour à l'échéancier
	 * retrouve. Il ne borne rien d'autre et rien ne le borne, d'où sa place hors de la période.
	 *
	 * Un brouillon sans période (`Contract::hasPeriod()`) n'y prend ni les dates, qui se situent dans
	 * la période et se posent avec elle sur la marche « La période », ni les nombres, que les dates
	 * bornent (`paymentCounts.range`).
	 */
	public static function getPropertiesPayment(bool $period = TRUE): array {

		return [
			'paymentMode', 'invoicing',
			...($period ? ['paymentDates', 'paymentCounts'] : []),
			'paymentMin',
			'paymentMethods', 'paymentMethodDefault', 'paymentIban', 'paymentTransferLabel',
			'paymentCheckOrder'
		];

	}

	/**
	 * Les dates que l'assistant de contrat construit, sur la marche « Le règlement » comme sur la
	 * marche « La période » : sous les modes qui les demandent (`Contract::asksPaymentDates()`). À
	 * chaque distribution, le champ masqué se poste quand même, et une erreur y serait refusée sans
	 * que rien ne la montre : ce qu'il porte n'est alors ni jugé ni écrit, et les dates déjà posées
	 * restent.
	 *
	 * L'onglet Paramètres, lui, construit les dates sous tout mode (`getPropertiesPayment()`) : sa
	 * liste se décide sur le contrat lu, avant que le mode posté n'y soit construit, et il les reposte
	 * telles quelles à chaque distribution. Les deux chemins gardent ainsi les dates d'un autre mode,
	 * qu'aucun lecteur ne lit sous celui-ci (`Contract::hasPaymentSchedule()`).
	 *
	 * Se lit sur le contrat une fois son mode construit.
	 */
	public static function getPropertiesPaymentDates(Contract $e): array {
		return $e->asksPaymentDates() ? ['paymentDates'] : [];
	}

	/**
	 * Les nombres de règlements que la marche « Le règlement » construit, sous les modes qui les
	 * proposent (`Contract::asksPaymentCounts()`), dans une passe après les dates qui les bornent. La
	 * marche « La période » ne les construit pas : les dates s'y déplacent, et la lecture borne les
	 * nombres aux dates (`SubscriptionPaymentLib::getDueDatesCounted()`).
	 *
	 * Se lit sur le contrat une fois son mode construit.
	 */
	public static function getPropertiesPaymentCounts(Contract $e): array {
		return $e->asksPaymentCounts() ? ['paymentCounts'] : [];
	}

	/**
	 * Les deux bornes que pose la marche « La période » d'un brouillon ouvert sans date. Ses échéances
	 * (`getPropertiesPaymentDates()`) se construisent après elles, dans un second temps.
	 */
	public static function getPropertiesPeriod(): array {
		return ['startAt', 'endAt'];
	}

	/**
	 * Les réglages qu'un seul type de contrat lit, que l'onglet Paramètres construit
	 * (`doUpdateSettings`), hors de la commande figée à la clôture (`getPropertiesClosesOrder()`), qui
	 * se construit avant la clôture. Avec elle et les quantités des lignes (`ContractProductLib::getPropertiesQuantity()`),
	 * c'est ce qu'un changement de type remet aux valeurs de départ (`updateProfile()`).
	 */
	public static function getPropertiesByProfile(string $profile): array {

		return match($profile) {
			Contract::SEASON_BASKET => ['absencesMax', 'absence', 'absencesMin', 'absenceDelay', 'changeDelay', 'saleDelay'],
			Contract::ORDER_BY_DATE => ['distributionsMin', 'orderDelay']
		};

	}

	/**
	 * Les règles du contrat qui se contredisent, que la dernière marche signale avant la publication
	 * sans la bloquer. Chaque comparaison ne porte que sur des règles que le contrat règle déjà.
	 *
	 * Les absences : un maximum d'absences à zéro n'en laisse aucune, et une déduction ou un délai de
	 * prévenance posés pour elles ne s'appliqueront jamais. Le report sans délai est la valeur de
	 * départ du schéma : il ne dit rien de ce que le producteur attend, et ne se signale pas. Un
	 * minimum d'absences qui atteint le nombre de distributions après une annulation ne se signale
	 * pas : la borne du formulaire ne descend jamais sous une date
	 * (`SubscriptionLib::getDistributionsKeptMax()`), et la signature la pèse pareil.
	 *
	 * L'entrée en cours de saison : refusée, elle ferme les souscriptions à la première distribution
	 * (`SubscriptionLib::getRefusal()`), et une clôture posée plus tard ne sera jamais atteinte. Une
	 * clôture vide ne se signale pas, elle ne promet aucune date.
	 *
	 * Deux comparaisons de la planche ne se posent pas. Les absences contre l'entrée en cours de saison
	 * passent toujours, le maximum valant entier sur ce qui reste et les distributions passées
	 * comptant dans le minimum (`SubscriptionLib::getDistributionsKeptMax()`). Les échéances contre la
	 * période sont déjà refusées à l'écriture (`paymentDates.afterEnd`).
	 */
	public static function getConflicts(Contract $e): array {

		$e->expects(['profile', 'startAt', 'distributionsMin', 'absencesMax', 'absence', 'absenceDelay', 'subscriptionEndAt', 'subscriptionLate', 'cDistribution']);

		$conflicts = [];

		// Sans période, le contrat ne compte encore aucune distribution, et « aucune absence possible »
		// ne dirait que cette attente.
		if(
			$e['profile'] === Contract::SEASON_BASKET and
			$e->hasPeriod() and
			$e['absencesMax'] === 0 and
			($e['absence'] === Contract::DEDUCT or $e['absenceDelay'] > 0)
		) {
			$conflicts[] = self::CONFLICT_ABSENCES;
		}

		if(
			$e['subscriptionLate'] === Contract::DENIED and
			$e['subscriptionEndAt'] !== NULL and
			$e['subscriptionEndAt'] >= $e['startAt']
		) {
			$conflicts[] = self::CONFLICT_LATE;
		}

		return $conflicts;

	}

	/**
	 * Vrai quand aucune souscription signée du contrat ne compte moins d'absences que `$absencesMin`
	 * (`SubscriptionLib::countBelowAbsencesMin()`), lu par l'étape `Contract::absencesMin.locked` puis,
	 * sous le verrou du contrat, par `update()`. Le compte et le minimum refusé restent sur l'élément
	 * pour le message.
	 */
	public static function acceptAbsencesMin(Contract $e, int $absencesMin): bool {

		$e['subscriptionsBelow'] = SubscriptionLib::countBelowAbsencesMin($e, $absencesMin);
		$e['absencesMinRefused'] = $absencesMin;

		return ($e['subscriptionsBelow'] === 0);

	}

	/**
	 * Les contrats en commande par date de l'AMAP qu'une ouverture à `$orderStartDays` jours fermerait
	 * avant leur première commande, lus par l'étape `Configuration::orderStartDays.contractClosed`.
	 * Seuls ceux que l'ouverture enregistrée laissait encore commander sont rendus : un contrat déjà
	 * fermé avant elle reste tel quel et bute à son propre enregistrement (`Contract::orderDelay.beforeStart`),
	 * il n'empêche donc pas le bureau de régler son calendrier. Une ouverture enregistrée vide ouvre
	 * dès que la date existe, aucun délai ne la dépasse.
	 */
	public static function getClosedByOpening(Configuration $eConfiguration, int $orderStartDays): \Collection {

		$eConfiguration->expects(['amap', 'orderStartDays']);

		return Contract::model()
			->select([
				'id', 'name', 'orderDelay',
				'producer' => ['producer' => ['name']]
			])
			->whereProducer('IN', new ProducerModel()->select('id')->whereAmap($eConfiguration['amap'])->getSql())
			->whereProfile(Contract::ORDER_BY_DATE)
			->whereStatus('IN', [Contract::DRAFT, Contract::OPEN])
			->whereOrderDelay('>=', $orderStartDays)
			->whereOrderDelay('<', $eConfiguration['orderStartDays'], if: $eConfiguration['orderStartDays'] !== NULL)
			->or(
				fn() => $this->whereEndAt(NULL),
				fn() => $this->whereEndAt('>=', \Clock::date())
			)
			->sort(['orderDelay' => SORT_DESC, 'name' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Le contrat neuf, avec ce que le tunnel ne demande pas encore.
	 *
	 * La période va de la première à la dernière distribution que le producteur tient à venir : une
	 * période qui n'en contient aucune donne un contrat vide, et le jour même n'en contenait presque
	 * jamais. Il la raccourcit s'il le veut, c'est le seul choix qui lui reste sur cette marche et il est
	 * le sien. Sans date tenue, le contrat naît sans période (`Contract::hasPeriod()`).
	 *
	 * `$cDistributionHeld` vient de l'appelant qui l'a déjà lue pour son écran, plutôt que d'une
	 * seconde lecture ici, triée par date (`DistributionHolderLib::getUpcomingByProducer()`). Le chemin
	 * du POST ne la passe pas et n'en a pas besoin : `startAt` et `endAt` sont dans
	 * `getPropertiesCreate()`, donc le formulaire les écrase toutes les deux.
	 */
	public static function getNew(Producer $eProducer, \Collection $cDistributionHeld = new \Collection()): Contract {

		return new Contract([
			'producer' => $eProducer,
			'status' => Contract::DRAFT,
			'source' => self::getSource($eProducer),
			// Hors de la création (`getPropertiesCreate()`), et lu par l'étape `closesOrder` de la clôture.
			'subscriptionEndClosesOrder' => FALSE,
			'startAt' => $cDistributionHeld->empty() ? NULL : $cDistributionHeld->first()['shopDate']['deliveryDate'],
			'endAt' => $cDistributionHeld->empty() ? NULL : $cDistributionHeld->last()['shopDate']['deliveryDate']
		]);

	}

	/**
	 * Le calendrier de la marche « La période », dans la forme de « Choisir les dates »
	 * (`DistributionHolderLib::calculateHolderCalendar()`) : les dates que le producteur tient dans la
	 * période du contrat, cochées selon le rythme `$frequency`, sauf décochées à la main
	 * (`$distributionsUnchecked`), avec celles cochées en dehors du rythme (`$distributionsExtra`). Le
	 * rythme se compte depuis la première date tenue de la période (décidé le 2026-11-28), et rien n'y
	 * est verrouillé : un brouillon n'a pas de souscription.
	 *
	 * `$cDistributionHeld` vient de l'appelant, non vide et triée par date
	 * (`DistributionHolderLib::getUpcomingByProducer()`), et se réindexe par identifiant : chaque case
	 * poste celui de sa distribution. Les deux listes d'identifiants y sont déjà bornées.
	 *
	 * @param int[] $distributionsUnchecked
	 * @param int[] $distributionsExtra
	 */
	public static function getHeldCalendar(Contract $e, \Collection $cDistributionHeld, ?string $frequency, array $distributionsUnchecked, array $distributionsExtra): array {

		$e->expects(['startAt', 'endAt']);

		return DistributionHolderLib::calculateHolderCalendar($cDistributionHeld->find(indexByKey: 'id', clone: FALSE), self::getHeldDates($cDistributionHeld), [], $frequency, self::getHeldPeriodStart($e, $cDistributionHeld), $e['endAt'], $distributionsUnchecked, $distributionsExtra);

	}

	/**
	 * Le calendrier de la marche à son ouverture, qui montre le choix enregistré : « Chaque semaine »
	 * sans date écartée dans la période, toutes cochées, sinon le rythme des dates retenues
	 * (`getFrequency()`), les cases rapportées à ce rythme comme « Choisir les dates » rapporte celles du
	 * producteur (`DistributionHolderLib::getHolderCalendarByProducer()`). Les cases cochées sont
	 * exactement les dates retenues : la marche renvoyée sans un geste n'écrit rien.
	 */
	public static function getHeldCalendarByContract(Contract $e, \Collection $cDistributionHeld): array {

		$e->expects(['startAt', 'endAt']);

		$distributionsExcluded = ContractExclusionLib::getByContract($e);

		$cDistributionPeriod = self::getHeldByPeriod($cDistributionHeld, $e['startAt'], $e['endAt']);

		if(array_intersect($cDistributionPeriod->getIds(), $distributionsExcluded) === []) {
			return self::getHeldCalendar($e, $cDistributionHeld, Producer::W1, [], []);
		}

		$datesRetained = [];

		foreach($cDistributionPeriod as $eDistribution) {

			if(in_array($eDistribution['id'], $distributionsExcluded, TRUE) === FALSE) {
				$datesRetained[] = $eDistribution['shopDate']['deliveryDate'];
			}

		}

		$frequency = self::getFrequency($datesRetained);
		$rhythm = ($frequency === NULL) ? [] : DistributionHolderLib::getRhythmDates($frequency, self::getHeldPeriodStart($e, $cDistributionHeld), $e['endAt'], self::getHeldDates($cDistributionHeld));

		// Le rythme part de la première date tenue de la période : des dates retenues à contre-phase
		// (une sur deux depuis la deuxième) en ont l'écart sans en avoir les dates. Un rythme dont
		// moins de la moitié des dates est retenue ne décrit pas le choix, qui se montre sans rythme.
		if(count(array_intersect($rhythm, $datesRetained)) * 2 < count($rhythm)) {
			$frequency = NULL;
			$rhythm = [];
		}

		$distributionsUnchecked = [];
		$distributionsExtra = [];

		foreach($cDistributionPeriod as $eDistribution) {

			$isRhythm = in_array($eDistribution['shopDate']['deliveryDate'], $rhythm, TRUE);
			$isRetained = in_array($eDistribution['shopDate']['deliveryDate'], $datesRetained, TRUE);

			if($isRhythm and $isRetained === FALSE) {
				$distributionsUnchecked[] = $eDistribution['id'];
			} else if($isRhythm === FALSE and $isRetained) {
				$distributionsExtra[] = $eDistribution['id'];
			}

		}

		return self::getHeldCalendar($e, $cDistributionHeld, $frequency, $distributionsUnchecked, $distributionsExtra);

	}

	/** Les jours des dates tenues, dans l'ordre de la liste. */
	private static function getHeldDates(\Collection $cDistributionHeld): array {

		$dates = [];

		foreach($cDistributionHeld as $eDistribution) {
			$dates[] = $eDistribution['shopDate']['deliveryDate'];
		}

		return $dates;

	}

	/** La première date tenue de la période, d'où part le rythme, ou le début de la période sans date tenue. */
	private static function getHeldPeriodStart(Contract $e, \Collection $cDistributionHeld): string {

		foreach($cDistributionHeld as $eDistribution) {

			if($eDistribution['shopDate']['deliveryDate'] >= $e['startAt']) {
				return min($eDistribution['shopDate']['deliveryDate'], $e['endAt']);
			}

		}

		return $e['startAt'];

	}

	/**
	 * Un contrat neuf et les dates que la marche « La période » écarte (`ContractExclusionLib::prepareByInput()`),
	 * écrits ensemble. Les autres créations, la duplication comprise, n'en posent aucune : le contrat
	 * livre alors toutes les dates tenues de sa période.
	 */
	public static function create(Contract $e): void {

		$e->add([
			'cDistributionExcluded' => new \Collection()
		]);

		Contract::model()->beginTransaction();

			parent::create($e);

			if($e['cDistributionExcluded']->notEmpty()) {
				ContractExclusionLib::synchronizeByContract($e);
			}

		Contract::model()->commit();

	}

	/**
	 * De quel côté le contrat est préparé, figé au geste : c'est ce qui décide qui pourra supprimer
	 * le brouillon (`Contract::canDelete()`), et l'appartenance de son auteur peut changer ensuite
	 * sans que ce côté change. Celui qui gère la ferme agit pour elle, même s'il est aussi du bureau.
	 */
	private static function getSource(Producer $eProducer): string {

		$eProducer->expects(['producer']);

		return $eProducer['producer']->canManage() ? Contract::PRODUCER : Contract::AMAP;

	}

	/**
	 * Les contrats de ce producteur sur ce collectif, dans l'ordre où la liste les montre.
	 *
	 * ⚠️ Aucun filtre d'état ici, et ce n'est pas un oubli : deux des états affichés, « En cours » et
	 * « Terminé », se dérivent de la période et ne sont pas des valeurs de la colonne
	 * (`Contract::getStage()`). Aucun `whereStatus()` ne peut donc les atteindre, et le groupement se
	 * fait en PHP, dans la page. La borne SQL reste `whereProducer()`, colonne de gauche de
	 * `INDEX(producer, status)`.
	 */
	public static function getByProducer(Producer $eProducer): \Collection {

		return Contract::model()
			->select(Contract::getSelection())
			->whereProducer($eProducer)
			->sort(['startAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Parmi ces collectifs, ceux qui prennent des commandes par date : un contrat de commande par date
	 * dans l'un de ces états, ouvert par défaut, dont la période n'est pas finie, borne de
	 * `getClosedByOpening()`, et dont la commande n'est pas figée (`Contract::isOrderFrozen()`) :
	 * l'une ou l'autre passée, le contrat ne prend plus de commandes, sans être archivé pour autant,
	 * l'archivage restant un geste du producteur. Un panier de saison n'y compte pas, l'adhérent n'y a
	 * rien à choisir. La commande se prend par le contrat, que l'AMAP ait allumé sa boutique en ligne
	 * ou non.
	 *
	 * @param list<string> $statuses
	 */
	public static function getAmapIdsWithOrders(array $amapIds, array $statuses = [Contract::OPEN]): array {

		if($amapIds === []) {
			return [];
		}

		$cContract = Contract::model()
			->select([
				'subscriptionEndClosesOrder', 'subscriptionEndAt',
				'producer' => ['amap']
			])
			->whereProducer('IN', new ProducerModel()->select('id')->whereAmap('IN', $amapIds)->getSql())
			->whereStatus('IN', $statuses)
			->whereProfile(Contract::ORDER_BY_DATE)
			->or(
				fn() => $this->whereEndAt(NULL),
				fn() => $this->whereEndAt('>=', \Clock::date())
			)
			->getCollection()
			->find(fn(Contract $eContract) => $eContract->isOrderFrozen() === FALSE);

		return array_values(array_unique($cContract->makeArray(fn(Contract $eContract) => $eContract['producer']['amap']['id'])));

	}

	/**
	 * Les contrats de ces producteurs, dans l'ordre de `getByProducer()`, pour la page Contrats du
	 * bureau, qui les range ensuite par producteur. Même remarque sur l'état, qui se partage en PHP.
	 */
	public static function getByProducers(\Collection $cProducer): \Collection {

		if($cProducer->empty()) {
			return new \Collection();
		}

		return Contract::model()
			->select(Contract::getSelection())
			->whereProducer('IN', $cProducer)
			->sort(['startAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Le compteur de l'onglet Contrats, posé sur le rattachement (`contractsCurrent`) : les brouillons
	 * et les contrats publiés qui ne sont pas finis, ceux que la page montre en fiches (`split()`). Un
	 * terminé n'y est jamais compté : il va au tableau des terminés, que la page montre en tête de la
	 * liste. Les quatre écrans qui rendent la barre d'onglets le lisent ici, pour que le même onglet
	 * porte le même nombre partout.
	 */
	public static function fillCurrentByProducer(Producer $eProducer): void {

		$eProducer['contractsCurrent'] = Contract::model()
			->whereProducer($eProducer)
			->or(
				fn() => $this->whereStatus(Contract::DRAFT),
				fn() => $this->whereStatus(Contract::OPEN)->whereEndAt('>=', \Clock::date())
			)
			->count();

	}

	/**
	 * Partage les contrats de la liste entre les fiches, qui gardent dans leur ordre les brouillons et
	 * les contrats en cours ou à venir, et les terminés, chacun avec son groupe (`finishedAs`) : à
	 * reconduire quand il attend sa reconduction de qui lit la liste (`renewable`, que
	 * `fillRenewable()` pose sur chaque contrat non archivé, et son geste, `Contract::assertDuplicate()`),
	 * à archiver quand il est encore ouvert, archivé sinon. Le groupe se décide ici une fois, et
	 * l'écran le lit sans refaire la règle.
	 *
	 * Un terminé encore ouvert attend un geste : il n'est jamais tu. Seuls les archivés se bornent aux
	 * douze derniers mois, ou tous avec `$all`, et le troisième élément compte ceux qui sont tus. Les
	 * terminés se rangent de la fin la plus récente à la plus ancienne, quel que soit l'ordre des fiches
	 * (`fillAwaited()` met en tête ce qui attend).
	 *
	 * @return array{0: \Collection, 1: \Collection, 2: int}
	 */
	public static function split(\Collection $cContract, bool $all): array {

		$cContractShown = new \Collection();
		$cContractFinished = new \Collection();
		$limit = new \DateTimeImmutable(\Clock::date())->modify('-12 months')->format('Y-m-d');
		$older = 0;

		foreach($cContract as $id => $eContract) {

			if($eContract['status'] === Contract::ARCHIVED) {

				if($all or $eContract['endAt'] >= $limit) {
					$eContract['finishedAs'] = Contract::FINISHED_ARCHIVED;
					$cContractFinished[$id] = $eContract;
				} else {
					$older++;
				}

			} else if($eContract->getStage() === Contract::STAGE_FINISHED) {

				$eContract['finishedAs'] = ($eContract['renewable'] and $eContract->assertDuplicate())
					? Contract::FINISHED_RENEW
					: Contract::FINISHED_ARCHIVE;

				$cContractFinished[$id] = $eContract;

			} else {
				$cContractShown[$id] = $eContract;
			}

		}

		$cContractFinished->sort(['endAt' => SORT_DESC, 'id' => SORT_DESC]);

		return [$cContractShown, $cContractFinished, $older];

	}

	/**
	 * Les contrats d'un producteur tels que les montre sa page Contrats, des deux côtés, et le bloc
	 * Contrats de sa fiche vue du collectif : les fiches et les terminés (`split()`). Chaque fiche
	 * porte ses distributions, ses adhérents et ses places, sa prochaine distribution et la clôture de
	 * ses souscriptions (`fillCurrent()`), ses montants et, côté producteur, ce qu'elle attend ; les
	 * terminés portent les places prises de chacun, leur suite (`fillRenewable()`) et leur bilan
	 * (`BalanceLib::fillBalanceByContracts()`), et côté producteur, ceux qui ne sont pas archivés,
	 * leurs cagnottes à recharger et leurs adhérents à réinscrire. Un archivé ne lit ni ses
	 * distributions ni ce qu'il attend.
	 *
	 * @return array{0: \Collection, 1: \Collection, 2: int, 3: array<int, array{subscribers: int, places: int}>}
	 */
	public static function splitByProducer(Producer $eProducer, \Collection $cContract, string $side, bool $all): array {

		$cContractLive = $cContract->find(fn(Contract $eContract) => $eContract['status'] !== Contract::ARCHIVED, clone: FALSE);

		self::applyDistributions($cContractLive);

		// Ce que chaque contrat attend n'est dit qu'au producteur : les gestes qui y répondent sont les
		// siens. Le collectif ne lit que la reconduction, un geste qu'il a aussi (`Contract::canPrepare()`).
		if($side === Contract::PRODUCER) {
			self::fillAwaited($eProducer, $cContractLive, $cContract);
		} else {
			self::fillRenewable($cContractLive, $cContract);
		}

		// Les fiches gardent l'ordre de `fillAwaited()` côté producteur, celui de `getByProducer()` côté
		// collectif ; `split()` range ensuite les terminés par leur fin.
		$cContractArchived = $cContract->find(fn(Contract $eContract) => $eContract['status'] === Contract::ARCHIVED, clone: FALSE);

		[$cContractShown, $cContractFinished, $older] = self::split($cContractLive->appendCollection($cContractArchived), $all);

		self::fillCurrent($cContractShown);
		BalanceLib::fillAmountsByContracts($cContractShown);
		BalanceLib::fillBalanceByContracts($cContractFinished);

		return [$cContractShown, $cContractFinished, $older, SubscriptionLib::countPlacesTakenByContracts($cContractFinished)];

	}

	/**
	 * `cContractUnfinished` sur chaque producteur : ses contrats publiés qui ne sont pas terminés, à
	 * venir ou en cours (`Contract::getStage()`), rangés par date de début. Une lecture pour toute la
	 * liste.
	 *
	 * `$drafts` lit aussi ses brouillons, dans la même lecture, et les pose en `cContractDraft`, comme
	 * les compte l'onglet Contrats (`fillCurrentByProducer()`) : sans borne de date. Chacun porte le
	 * producteur de la liste, dont son adresse lit l'AMAP (`ContractUi::urlContract()`).
	 */
	public static function fillUnfinishedByProducers(\Collection $cProducer, bool $drafts = FALSE): void {

		if($cProducer->empty()) {
			return;
		}

		$wheres = [fn() => $this->whereStatus(Contract::OPEN)->whereEndAt('>=', \Clock::date())];

		if($drafts) {
			$wheres[] = fn() => $this->whereStatus(Contract::DRAFT);
		}

		$ccContract = Contract::model()
			->select(['id', 'producer', 'name', 'status', 'startAt', 'endAt'])
			->whereProducer('IN', $cProducer)
			->or(...$wheres)
			->sort(['startAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: ['producer', 'id']);

		foreach($cProducer as $eProducer) {

			$cContract = $ccContract->offsetExists($eProducer['id']) ? $ccContract[$eProducer['id']] : new \Collection();

			$eProducer['cContractUnfinished'] = $cContract->find(fn(Contract $eContract) => $eContract['status'] === Contract::OPEN, clone: FALSE);

			if($drafts) {
				$eProducer['cContractDraft'] = $cContract
					->find(fn(Contract $eContract) => $eContract['status'] === Contract::DRAFT, clone: FALSE)
					->map(fn(Contract $eContract) => $eContract['producer'] = $eProducer);
			}

		}

	}

	/**
	 * Ce que pèse « Ouvrir un contrat » chez un référent, sur « Mes producteurs » : la marche
	 * d'ouverture du collectif l'accepte (`Contract::assertCreate()`), et le producteur tient une date
	 * à venir, sans laquelle elle renvoie à la fiche (`page/contract.p.php`).
	 *
	 * Une lecture par producteur, et non une pour la liste : `DistributionHolderLib::fillProducers()`
	 * compte en une fois, mais sur le jour du serveur SQL, quand l'étape `heldDates` juge sur celui de
	 * l'horloge (`countUpcomingByProducer()`), et le bouton doit dire ce que l'étape acceptera.
	 */
	public static function isPreparable(Producer $eProducer): bool {

		return (
			self::getNew($eProducer)->assertCreate() and
			DistributionHolderLib::countUpcomingByProducer($eProducer) > 0
		);

	}

	/**
	 * Le contrat qui dit où en est chaque rattachement, indexé par rattachement : son dernier contrat
	 * publié, à défaut son dernier brouillon, absent quand il n'a ni l'un ni l'autre. Un archivé ne
	 * compte pas, il ne propose plus rien aux adhérents. Une lecture pour toute la liste.
	 */
	public static function getLastByProducers(\Collection $cProducer): \Collection {

		if($cProducer->empty()) {
			return new \Collection();
		}

		$cContractLast = new \Collection();

		$cContract = Contract::model()
			->select(['id', 'producer', 'name', 'status'])
			->whereProducer('IN', $cProducer)
			->whereStatus('IN', [Contract::DRAFT, Contract::OPEN])
			->sort(['id' => SORT_DESC])
			->getCollection();

		foreach($cContract as $eContract) {

			$producerId = $eContract['producer']['id'];

			if(
				$cContractLast->offsetExists($producerId) === FALSE or
				($cContractLast[$producerId]['status'] === Contract::DRAFT and $eContract['status'] === Contract::OPEN)
			) {
				$cContractLast[$producerId] = $eContract;
			}

		}

		return $cContractLast;

	}

	/**
	 * `cContractPublished` sur chaque producteur d'une même AMAP : ses contrats publiés qui ne sont pas
	 * terminés, rangés par date de début, chacun avec les deux comptes que `Contract::acceptEnroll()`
	 * attend, `placesLeft` et `pointsServed`. Une lecture des contrats pour toute la liste, et une du
	 * calendrier des points, le même pour tous les rattachements.
	 */
	public static function fillPublishedByProducers(\structure\Structure $eStructureAmap, \Collection $cProducer): void {

		if($cProducer->empty()) {
			return;
		}

		$ccContract = Contract::model()
			->select(Contract::getSelection())
			->whereProducer('IN', $cProducer)
			->whereStatus(Contract::OPEN)
			->whereEndAt('>=', \Clock::date())
			->sort(['startAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: ['producer', 'id']);

		// Les points servis sont ceux du calendrier de l'AMAP, que tous les contrats partagent.
		$pointsServed = ProducerLib::getPointsByAmap($eStructureAmap)->count();

		foreach($cProducer as $eProducer) {

			$cContract = $ccContract->offsetExists($eProducer['id']) ? $ccContract[$eProducer['id']] : new \Collection();

			SubscriptionLib::fillPlacesLeft($cContract);

			foreach($cContract as $eContract) {
				$eContract['pointsServed'] = $pointsServed;
			}

			$eProducer['cContractPublished'] = $cContract;

		}

	}

	/**
	 * `ordersDeadline` sur chaque distribution : la plus tardive des fermetures des contrats publiés en
	 * commande par date qui couvrent la date (`Contract::getDeadline()`), `NULL` sans eux. Un contrat
	 * couvre une date de sa période que son producteur livre. C'est
	 * l'instant que le badge du bureau, la carte du producteur et les écrans de la boutique de l'AMAP
	 * annoncent : chaque contrat ferme à son délai, et une date à livraisons régulières seules n'a pas
	 * de commandes à annoncer.
	 *
	 * `cContractOrder` porte ces contrats, chacun avec le nom de son producteur et sa fermeture sur la
	 * date (`orderDeadline`), triés par fermeture : le panneau de la date en fait une ligne par contrat.
	 * `severalContracts` dit qu'un autre contrat du même producteur couvre aussi la date : la ligne
	 * nomme alors son contrat, faute de quoi rien ne distingue deux lignes du même producteur.
	 * Un contrat dont la fermeture reste vide (ni fermeture de la date ni créneau) y garde sa ligne et
	 * ne compte pas dans `ordersDeadline`.
	 *
	 * La portée est celle que l'appelant donne, jamais celle de la session : les rattachements actifs
	 * de l'AMAP pour le bureau et la boutique (`ProducerLib::getByAmap()`), celui du producteur qui
	 * regarde ses propres dates.
	 *
	 * Un contrat figé (`Contract::isOrderFrozen()`) est écarté : ses adhérents signés ne commandent
	 * plus, et le badge leur parle, même si un brouillon peut encore y commander.
	 *
	 * Écart voulu avec `SubscriptionDistributionLib::getSaleTerms()` : elle lit les contrats qui
	 * engagent un adhérent sur la date, ici ceux qui la couvrent, une commande encore vide n'engageant
	 * personne.
	 *
	 * Chaque date se rapporte au rattachement de `$cProducer` qui livre son AMAP : un rattachement est
	 * propre à une AMAP, la liste des AMAP d'une structure n'en a donc qu'un par date.
	 */
	public static function fillOrdersDeadline(\Collection $cDistribution, \Collection $cProducer): void {

		$cContract = $cProducer->empty() ? new \Collection() : Contract::model()
			->select([
				'id', 'name', 'profile', 'status', 'startAt', 'endAt',
				'absenceDelay', 'orderDelay', 'subscriptionEndClosesOrder', 'subscriptionEndAt',
				'producer' => ['amap', 'producer' => ['name']]
			])
			->whereProducer('IN', $cProducer)
			->whereProfile(Contract::ORDER_BY_DATE)
			->whereStatus(Contract::OPEN)
			->getCollection()
			->find(fn(Contract $eContract) => $eContract->isOrderFrozen() === FALSE);

		// Une date est au contrat quand son producteur y est désigné (`DistributionHolder::getInContractSql()`),
		// comme pour les dates qu'engage une souscription (`getDistributionsByPeriod()`).
		$cDistributionHolder = ($cContract->empty() or $cDistribution->empty()) ? new \Collection() : DistributionHolder::model()
			->select(['distribution', 'producer'])
			->join(Distribution::model(), 'm2.id = m1.distribution')
			->where('m1.distribution', 'IN', $cDistribution)
			->where('m1.producer', 'IN', $cContract->getColumnCollection('producer'))
			->where(DistributionHolder::getInContractSql('m2', 'm1'))
			->getCollection();

		$held = [];

		foreach($cDistributionHolder as $eDistributionHolder) {
			$held[$eDistributionHolder['distribution']['id']][$eDistributionHolder['producer']['id']] = TRUE;
		}

		// Une date qu'un contrat écarte ne ferme aucune commande de ce contrat.
		$distributionsExcluded = ContractExclusionLib::getByContracts($cContract);

		$covered = [];

		foreach($cDistribution as $eDistribution) {

			$deliveryDate = $eDistribution['shopDate']['deliveryDate'];

			$eDistribution['cContractOrder'] = $cContract->find(fn(Contract $eContract) => (
				$eContract['producer']['amap']->is($eDistribution['amap']) and
				$eContract['startAt'] <= $deliveryDate and
				$deliveryDate <= $eContract['endAt'] and
				isset($held[$eDistribution['id']][$eContract['producer']['id']]) and
				in_array($eDistribution['id'], $distributionsExcluded[$eContract['id']], TRUE) === FALSE
			));

			if($eDistribution['cContractOrder']->notEmpty()) {
				$covered[] = $eDistribution;
			}

		}

		// La fermeture d'un contrat lit le créneau de la date (`Distribution::getSlotDeadline()`) : les
		// points ne se lisent que pour les dates qu'un contrat couvre.
		SubscriptionDistributionLib::fillSlotPoints(new \Collection($covered));

		foreach($cDistribution as $eDistribution) {

			$ordersDeadline = NULL;

			$contracts = [];

			foreach($eDistribution['cContractOrder'] as $eContract) {
				$contracts[$eContract['producer']['id']][] = $eContract['id'];
			}

			foreach($eDistribution['cContractOrder'] as $eContract) {

				$eContract['orderDeadline'] = $eContract->getDeadline($eDistribution);
				$eContract['severalContracts'] = (count($contracts[$eContract['producer']['id']]) > 1);

				if(
					$eContract['orderDeadline'] !== NULL and
					($ordersDeadline === NULL or $eContract['orderDeadline'] > $ordersDeadline)
				) {
					$ordersDeadline = $eContract['orderDeadline'];
				}

			}

			$eDistribution['cContractOrder']->sort(['orderDeadline' => SORT_ASC]);
			$eDistribution['ordersDeadline'] = $ordersDeadline;

		}

	}

	/**
	 * `ordersDeadline` sur chaque date de boutique (`fillOrdersDeadline()`), pour les écrans de la
	 * boutique, qui lisent la date et non la distribution (`shop\Date::getOrderEndShown()`). Une date
	 * qui n'est pas celle d'une distribution reçoit `NULL`, et ses écrans gardent sa fenêtre : la
	 * lecture des distributions par leur date de boutique, unique et indexée, est la seule requête
	 * qu'une boutique ordinaire paie.
	 *
	 * `$eStructure` est la portée : une AMAP lit les contrats de tous ses producteurs actifs, ce qui
	 * vaut aussi pour la page publique et l'espace client, qui passent la structure de la boutique ;
	 * un producteur qui participe ne lit que ses propres contrats.
	 */
	public static function fillOrdersDeadlineByShopDates(\Collection $cDate, \structure\Structure $eStructure): void {

		if($cDate->empty()) {
			return;
		}

		foreach($cDate as $eDate) {
			$eDate['ordersDeadline'] = NULL;
		}

		$cDistribution = Distribution::model()
			->select(Distribution::getSelection())
			->whereShopDate('IN', $cDate->getIds())
			->getCollection(index: 'shopDate');

		if($cDistribution->empty()) {
			return;
		}

		$cProducer = Producer::model()
			->select('id')
			->whereAmap('IN', $cDistribution->getColumnCollection('amap', 'id'))
			->whereProducer($eStructure, if: $eStructure->isAmap() === FALSE)
			->whereStatus(Producer::ACTIVE)
			->getCollection();

		self::fillOrdersDeadline($cDistribution, $cProducer);

		foreach($cDate as $eDate) {

			if($cDistribution->offsetExists($eDate['id'])) {
				$eDate['ordersDeadline'] = $cDistribution[$eDate['id']]['ordersDeadline'];
			}

		}

	}

	/**
	 * La fiche, bornée au producteur dans la requête plutôt que vérifiée après : un identifiant qui
	 * n'est pas de ce rattachement ne se distingue pas d'un identifiant qui n'existe pas.
	 *
	 * Les noms de l'auteur et de celui qui a publié ne servent qu'à la tête de la fiche
	 * (`ContractUi::getTraces()`), d'où leur place ici et non dans `Contract::getSelection()`, que la
	 * liste emprunte pour chacun de ses contrats.
	 */
	public static function getByProducerAndId(Producer $eProducer, mixed $id): Contract {

		if(empty($id)) {
			return new Contract();
		}

		$properties = Contract::getSelection();
		$properties['createdBy'] = ['firstName', 'lastName'];
		$properties['publishedBy'] = ['firstName', 'lastName'];

		return Contract::model()
			->select($properties)
			->whereProducer($eProducer)
			->whereId($id)
			->get();

	}

	/**
	 * Le contrat qu'un adhérent du collectif a le droit de voir, souscriptible ou non : publié, chez
	 * un producteur qui livre ce collectif.
	 *
	 * La borne est le collectif et non l'identifiant seul, comme pour la fiche du producteur : un
	 * contrat d'ailleurs ne se distingue pas d'un contrat qui n'existe pas. Ce qui reste à la page,
	 * c'est de choisir entre l'écran et le refus, et cette lecture lui donne de quoi le faire, là où
	 * la liste des souscriptibles ne rend que ce qu'on peut signer aujourd'hui.
	 */
	public static function getPublicByAmapAndId(\structure\Structure $eStructureAmap, int $id): Contract {

		$eStructureAmap->expects(['id']);

		$cProducer = ProducerLib::getByAmap($eStructureAmap);

		if($cProducer->empty()) {
			return new Contract();
		}

		return Contract::model()
			->select(Contract::getSelection())
			->whereProducer('IN', $cProducer)
			->whereStatus(Contract::OPEN)
			->whereId($id)
			->get();

	}

	/**
	 * Les distributions que ce contrat porte : celles de son collectif dans `[startAt, endAt]` que son
	 * producteur livre sur une distribution active, ou dont les paniers sont reportés ailleurs
	 * (`DistributionHolder::getInContractSql()`). Indexée par id de distribution, chacune portant ce
	 * que le producteur en fait (`holderStatus`).
	 *
	 * ⚠️ N'emprunte pas `DistributionLib::getByPeriod()`, qui ne filtre pas `Distribution.status` :
	 * employée telle quelle, elle ferait entrer les distributions **annulées** du collectif dans le
	 * contrat. Y ajouter le filtre changerait le résultat des écrans qui l'appellent déjà sans qu'ils
	 * le sachent.
	 *
	 * ⚠️ Aucun `whereAmap()`, et ce n'est pas un oubli : `DistributionHolder.producer` pointe le
	 * rattachement, déjà propre à un seul collectif, donc borner par le producteur borne le collectif
	 * du même geste. Même raison que `DistributionHolderLib::getDistributionIdsByProducer()`.
	 *
	 */
	public static function getDistributionsByContract(Contract $eContract): \Collection {

		return self::getDistributionsByContractExcluding($eContract, ContractExclusionLib::getByContract($eContract));

	}

	/**
	 * `getDistributionsByContract()` sur une liste de dates écartées que l'appelant donne : la marche de
	 * la période juge des dates décochées avant de les écrire.
	 *
	 * @param int[] $distributionsExcluded
	 */
	public static function getDistributionsByContractExcluding(Contract $eContract, array $distributionsExcluded): \Collection {

		$eContract->expects(['producer', 'startAt', 'endAt']);

		if($eContract->hasPeriod() === FALSE) {
			return new \Collection();
		}

		return self::excludeDistributions(
			self::getDistributionsByPeriod($eContract['producer'], $eContract['startAt'], $eContract['endAt']),
			$distributionsExcluded
		);

	}

	/**
	 * Les distributions qui restent à chaque contrat, posées en `distributionsUpcoming` : celles qu'une
	 * souscription neuve peut prendre (`SubscriptionLib::getDistributionsOffered()`), donc sans la date
	 * dont le producteur a reporté la livraison, qui reste au contrat de ceux qui l'avaient déjà et n'a
	 * plus de panier à vendre. Elles se comptent à partir d'aujourd'hui compris, ou de `placeFreeFrom`
	 * quand l'appelant l'a posée (`SubscriptionLib::getPlaceFreeFrom()`). C'est ce que vaut une place
	 * libérée, et une place qu'une résiliée garde encore ne vaut que les dates d'après. Une seule
	 * requête pour toute la liste, les mêmes jointures que `getDistributionsByPeriod()`, et la borne
	 * basse est la plus tardive du début du contrat et d'aujourd'hui ; la date de la place, propre à
	 * chaque contrat, se compare ensuite à chaque date lue.
	 *
	 * Sur les mêmes dates, celles que le formulaire engagera, `distributionsFirst` et
	 * `distributionsLast`, et `distributionsFrequency` (`getFrequency()`), que le sachet d'un contrat
	 * ouvert dit en une phrase.
	 */
	public static function fillDistributionsUpcoming(\Collection $cContract): void {

		if($cContract->empty()) {
			return;
		}

		$today = Contract::model()->format(\Clock::date());

		$cContractDate = Contract::model()
			->select([
				'id',
				'deliveryDate' => new \Sql('m4.deliveryDate', 'date')
			])
			->join(DistributionHolder::model(), 'm2.producer = m1.producer')
			->join(Distribution::model(), 'm3.id = m2.distribution')
			->join(\shop\Date::model(), 'm4.id = m3.shopDate AND m4.deliveryDate BETWEEN GREATEST(m1.startAt, '.$today.') AND m1.endAt')
			->where('m1.id', 'IN', $cContract)
			->where('m2.status', DistributionHolder::ACTIVE)
			->where('m3.status', Distribution::ACTIVE)
			->where(ContractExclusion::getNotExcludedSql('m1.id', 'm3.id'))
			->sort(new \Sql('m4.deliveryDate ASC'))
			->getCollection();

		$dates = [];

		foreach($cContract as $eContract) {
			$eContract->expects(['placeFreeFrom']);
			$dates[$eContract['id']] = [];
		}

		foreach($cContractDate as $eContractDate) {

			$eContract = $cContract[$eContractDate['id']];

			if($eContract['placeFreeFrom'] === NULL or $eContractDate['deliveryDate'] >= $eContract['placeFreeFrom']) {
				$dates[$eContract['id']][] = $eContractDate['deliveryDate'];
			}

		}

		foreach($cContract as $eContract) {

			$datesContract = $dates[$eContract['id']];

			$eContract['distributionsUpcoming'] = count($datesContract);
			$eContract['distributionsFirst'] = ($datesContract === []) ? NULL : $datesContract[0];
			$eContract['distributionsLast'] = ($datesContract === []) ? NULL : $datesContract[array_key_last($datesContract)];
			$eContract['distributionsFrequency'] = self::getFrequency($datesContract);

		}

	}

	/**
	 * Le rythme d'une suite de dates triées, lu sur les écarts entre deux dates voisines : chaque
	 * semaine, une semaine sur deux ou une fois par mois quand plus de la moitié des écarts tombent
	 * dans la fourchette, `NULL` sinon, et pour moins de deux dates. `Producer.datesFrequency` ne
	 * suffit pas : le producteur peut tenir d'autres dates que son rythme.
	 */
	public static function getFrequency(array $dates): ?string {

		if(count($dates) < 2) {
			return NULL;
		}

		$frequencies = [];

		for($position = 1; $position < count($dates); $position++) {

			$days = (int)new \DateTimeImmutable($dates[$position - 1])->diff(new \DateTimeImmutable($dates[$position]))->days;

			if($days >= 6 and $days <= 8) {
				$frequencies[] = Producer::W1;
			} else if($days >= 13 and $days <= 15) {
				$frequencies[] = Producer::W2;
			} else if($days >= 27 and $days <= 35) {
				$frequencies[] = Producer::M1;
			}

		}

		foreach(array_count_values($frequencies) as $frequency => $count) {

			if($count * 2 > count($dates) - 1) {
				return $frequency;
			}

		}

		return NULL;

	}

	/**
	 * Aucun filtre d'état, et ce n'est pas un oubli : un brouillon couvre déjà les dates qu'il ouvrira,
	 * et un contrat archivé garde ses souscriptions. Aucun filtre sur la désignation non plus : une
	 * livraison annulée ou reportée garde des paniers rattachés à ce jour, que son déplacement emporte.
	 * Un contrat qui écarte la date n'y a aucun panier, et ne la porte pas.
	 */
	public static function getByDistribution(Distribution $eDistribution): \Collection {

		$eDistribution->expects(['id', 'shopDate' => ['deliveryDate']]);

		$deliveryDate = $eDistribution['shopDate']['deliveryDate'];

		return Contract::model()
			->select(['id', 'name', 'startAt', 'endAt'])
			->join(DistributionHolder::model(), 'm2.producer = m1.producer AND m2.distribution = '.(int)$eDistribution['id'])
			// Une distribution déjà sortie de la période n'est plus portée par ce contrat, au sens de
			// « un contrat qui la porte » dans la décision du 02/10.
			->where('m1.startAt', '<=', $deliveryDate)
			->where('m1.endAt', '>=', $deliveryDate)
			->where(ContractExclusion::getNotExcludedSql('m1.id', 'm2.distribution'))
			->sort(new \Sql('m1.name ASC, m1.id ASC'))
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Les contrats qui servent des produits sur cette date de boutique, indexés par produit : les ventes
	 * créées par une distribution portent leur souscription ligne par ligne, et c'est elle qui dit quel
	 * contrat sert le produit, qu'il ait une offre sur la date ou non.
	 *
	 * Seules les lignes mères se lisent : l'ingrédient d'un panier composé hérite de la souscription
	 * du panier (`ItemLib::buildIngredients()`), et rangerait son produit sous ce contrat, par-dessus
	 * celui qui le sert en formule.
	 */
	public static function getByShopDate(\shop\Date $eShopDate): \Collection {

		$cItem = \selling\Item::model()
			->select([
				'product',
				'subscription' => ['contract' => ['name']]
			])
			->whereShopDate($eShopDate)
			->whereSubscription('!=', NULL)
			->whereIngredientOf(NULL)
			->whereProduct('!=', NULL)
			->getCollection();

		$cContract = new \Collection();

		foreach($cItem as $eItem) {
			$cContract[$eItem['product']['id']] = $eItem['subscription']['contract'];
		}

		return $cContract;

	}

	/**
	 * Les distributions que ce contrat a perdues : celles que le collectif a retirées de la période
	 * qu'il couvre, et celles dont son producteur a annulé la livraison, que le parcours de
	 * souscription annonce sous sa grille.
	 *
	 * Le même point de lecture que les distributions tenues, et non une requête de plus : les deux
	 * seaux partagent producteur, période et jointure, et ne se séparent que par l'état. Une seconde
	 * requête ferait dériver la borne, et la grille annoncerait un total qu'elle ne rend pas.
	 */
	public static function getDistributionsWithdrawnByContract(Contract $eContract): \Collection {

		$eContract->expects(['producer', 'startAt', 'endAt']);

		if($eContract->hasPeriod() === FALSE) {
			return new \Collection();
		}

		// Une date écartée que le producteur annule n'était pas au contrat : il ne l'a pas perdue.
		return self::excludeDistributions(
			self::getDistributionsByPeriod($eContract['producer'], $eContract['startAt'], $eContract['endAt'], withdrawn: TRUE),
			ContractExclusionLib::getByContract($eContract)
		);

	}

	/**
	 * Pose sur chaque contrat de la liste les distributions qu'il couvre (`getDistributionsByContracts()`).
	 */
	public static function applyDistributions(\Collection $cContract): void {

		$distributions = self::getDistributionsByContracts($cContract);

		foreach($cContract as $eContract) {
			$eContract['cDistribution'] = $distributions[$eContract['id']];
		}

	}

	/**
	 * Les distributions de chaque contrat, comme `getDistributionsByContract()` les rend, en **une**
	 * lecture, indexées par identifiant de contrat.
	 *
	 * ⚠️ Une lecture par contrat est ce qu'une liste sans pagination ne peut pas porter : elle
	 * croît avec la saison du producteur, qui en ouvre un par profil et par année, et avec les
	 * copies que reprend un adhérent, une par contrat qu'il a signé. Les périodes se chevauchent, une
	 * borne large les couvre donc toutes, et la répartition se fait ensuite sur le producteur et la
	 * date de livraison, seuls critères qui diffèrent d'un contrat à l'autre : l'état est commun à
	 * toute la liste, et le rattachement borne déjà le collectif.
	 *
	 * @return array<int, \Collection>
	 */
	public static function getDistributionsByContracts(\Collection $cContract): array {

		$distributions = [];
		$cProducer = new \Collection();
		$startAt = NULL;
		$endAt = NULL;

		// Un brouillon sans période ne couvre aucune distribution, et n'élargit pas la borne.
		foreach($cContract as $eContract) {

			$eContract->expects(['producer', 'startAt', 'endAt']);

			$distributions[$eContract['id']] = new \Collection();

			if($eContract->hasPeriod() === FALSE) {
				continue;
			}

			$cProducer[$eContract['producer']['id']] = $eContract['producer'];

			$startAt = ($startAt === NULL or $eContract['startAt'] < $startAt) ? $eContract['startAt'] : $startAt;
			$endAt = ($endAt === NULL or $eContract['endAt'] > $endAt) ? $eContract['endAt'] : $endAt;

		}

		if($cProducer->empty()) {
			return $distributions;
		}

		$ccDistribution = self::getDistributionsByProducers($cProducer, $startAt, $endAt);
		$distributionsExcluded = ContractExclusionLib::getByContracts($cContract);

		foreach($cContract as $eContract) {

			if($eContract->hasPeriod() === FALSE) {
				continue;
			}

			$distributions[$eContract['id']] = $ccDistribution[$eContract['producer']['id']]->find(
				fn(Distribution $eDistribution) => (
					$eDistribution['shopDate']['deliveryDate'] >= $eContract['startAt'] and
					$eDistribution['shopDate']['deliveryDate'] <= $eContract['endAt'] and
					in_array($eDistribution['id'], $distributionsExcluded[$eContract['id']], TRUE) === FALSE
				)
			);

		}

		return $distributions;

	}

	/**
	 * Ce que la page Contrats dit de chaque contrat du moment, sous son nom : ses adhérents
	 * (`subscribersCount`) et les places qu'ils prennent (`placesTaken`), que le brouillon n'a pas,
	 * le contrat rempli (`placesFull`), sa prochaine distribution (`nextDistribution`, prise dans
	 * `cDistribution` que `applyDistributions()` a posé) et la clôture des souscriptions quand elle est
	 * encore à venir (`subscriptionsUntil`).
	 *
	 * Les deux comptes viennent d'une seule lecture groupée, sur les filtres et la règle des places de
	 * `SubscriptionLib::countPlacesTaken()` (`countPlacesTakenByContracts()`). `placesFull` lit les
	 * places prises seules : les offres de la liste d'attente qui courent, que la fiche et l'accueil
	 * déduisent pour dire si l'on peut encore souscrire (`SubscriptionLib::getPlacesLeft()`), ne
	 * remplissent pas le contrat.
	 */
	public static function fillCurrent(\Collection $cContract): void {

		$counts = SubscriptionLib::countPlacesTakenByContracts($cContract->find(fn(Contract $eContract) => ($eContract['status'] !== Contract::DRAFT)));

		foreach($cContract as $eContract) {

			$eContract->expects(['status', 'places', 'subscriptionEndAt', 'cDistribution']);

			if($eContract['status'] === Contract::DRAFT) {
				$eContract['subscribersCount'] = NULL;
				$eContract['placesTaken'] = NULL;
			} else {
				$eContract['subscribersCount'] = $counts[$eContract['id']]['subscribers'];
				$eContract['placesTaken'] = $counts[$eContract['id']]['places'];
			}

			$eContract['placesFull'] = (
				$eContract['places'] !== NULL and
				$eContract['placesTaken'] !== NULL and
				$eContract['placesTaken'] >= $eContract['places']
			);

			$eContract['nextDistribution'] = $eContract['cDistribution']->find(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'] >= \Clock::date())->first() ?? new Distribution();

			$eContract['subscriptionsUntil'] = (
				$eContract['status'] === Contract::OPEN and
				$eContract['subscriptionEndAt'] !== NULL and
				$eContract['subscriptionEndAt'] >= \Clock::date()
			) ? $eContract['subscriptionEndAt'] : NULL;

		}

	}

	/**
	 * Ce que chaque contrat du moment attend du producteur, une valeur par attente, vide quand elle
	 * ne le concerne pas :
	 * - `walletsDue` et `walletsDueAt` : les cagnottes à recharger de ses adhérents et la première
	 *   distribution que l'une d'elles ne règle pas, lues sur le rattachement (`walletsDueByContract`,
	 *   que `WalletLib::fillByProducer()` compte pour toute l'AMAP) ;
	 * - `subscriptionsToSign` et `signUntil` : les souscriptions encore en brouillon d'un contrat
	 *   publié, tant que le producteur peut les signer, délai de gestion compris
	 *   (`Subscription::canSubscribe()`) ;
	 * - `productsMissing` : un brouillon sans produit, que la publication refuserait ;
	 * - `periodReady` : un brouillon encore sans période, dont le producteur tient maintenant des
	 *   dates (la marche que `Contract::acceptUpdatePeriod()` ouvre, sur le compte `holds` du
	 *   rattachement) ;
	 * - `renewable` : un contrat terminé dont aucun contrat du même type ne prend la suite, et dont le
	 *   type se crée encore (`Contract::acceptDuplicate()`) : la reconduction est une duplication, et
	 *   un contrat qu'elle refuserait n'attend rien du producteur. `cContractAll` porte tous les
	 *   contrats du rattachement, archivés compris, pour le savoir sans requête ;
	 * - `subscriptionsRenewable` : sur un contrat à reconduire, les souscriptions que l'écran de
	 *   reconduction proposera, signées ou arrivées au terme, selon le filtre de
	 *   `SubscriptionLib::getRenewal()`. Une résiliation n'y entre pas, l'adhérent est parti.
	 *
	 * Les contrats qui attendent quelque chose passent ensuite en tête, dans l'ordre où ils venaient.
	 */
	public static function fillAwaited(Producer $eProducer, \Collection $cContract, \Collection $cContractAll): void {

		$eProducer->expects(['walletsDueByContract', 'holds']);

		$cContractOpen = $cContract->find(fn(Contract $eContract) => $eContract['status'] === Contract::OPEN);
		$cContractDraft = $cContract->find(fn(Contract $eContract) => $eContract['status'] === Contract::DRAFT);

		$subscriptionsDraft = [];

		if($cContractOpen->notEmpty()) {

			$cSubscriptionDraft = Subscription::model()
				->select([
					'contract',
					'subscriptions' => new \Sql('COUNT(*)', 'int')
				])
				->whereContract('IN', $cContractOpen)
				->whereStatus(Subscription::DRAFT)
				// Un brouillon décliné garde sa ligne pour le suivi de la reconduction, mais il n'attend
				// plus de signature.
				->whereDeclinedAt(NULL)
				->group('contract')
				->getCollection();

			foreach($cSubscriptionDraft as $eSubscriptionDraft) {
				$subscriptionsDraft[$eSubscriptionDraft['contract']['id']] = $eSubscriptionDraft['subscriptions'];
			}

		}

		$contractsWithProducts = $cContractDraft->empty() ? [] : ContractProduct::model()
			->whereContract('IN', $cContractDraft)
			->getColumn('contract')
			->getIds();

		foreach($cContract as $eContract) {

			$eContract->expects(['id', 'status', 'profile', 'startAt', 'endAt', 'subscriptionEndAt', 'subscriptionDelay']);

			$eContract['walletsDue'] = $eProducer['walletsDueByContract'][$eContract['id']]['wallets'] ?? 0;
			$eContract['walletsDueAt'] = $eProducer['walletsDueByContract'][$eContract['id']]['dueAt'] ?? NULL;

			// Seul un contrat publié a des souscriptions à signer, et un brouillon peut n'avoir encore ni
			// période ni clôture d'où compter le délai.
			$eContract['signUntil'] = ($eContract['status'] === Contract::OPEN)
				? new Subscription(['contract' => $eContract])->getSubscriptionDeadline($eContract['subscriptionDelay'])
				: NULL;
			$eContract['subscriptionsToSign'] = ($eContract['signUntil'] !== NULL and $eContract['signUntil'] >= \Clock::date()) ? ($subscriptionsDraft[$eContract['id']] ?? 0) : 0;

			$eContract['productsMissing'] = (
				$eContract['status'] === Contract::DRAFT and
				in_array($eContract['id'], $contractsWithProducts, TRUE) === FALSE
			);

			$eContract['periodReady'] = (
				$eContract['status'] === Contract::DRAFT and
				$eContract->hasPeriod() === FALSE and
				$eProducer['holds'] > 0
			);

		}

		self::fillRenewable($cContract, $cContractAll);

		$cContractRenewable = $cContract->find(fn(Contract $eContract) => $eContract['renewable']);

		$subscriptionsRenewable = [];

		if($cContractRenewable->notEmpty()) {

			$cSubscriptionRenewable = Subscription::model()
				->select([
					'contract',
					'subscriptions' => new \Sql('COUNT(*)', 'int')
				])
				->whereContract('IN', $cContractRenewable)
				->whereStatus(Subscription::SIGNED)
				->group('contract')
				->getCollection();

			foreach($cSubscriptionRenewable as $eSubscriptionRenewable) {
				$subscriptionsRenewable[$eSubscriptionRenewable['contract']['id']] = $eSubscriptionRenewable['subscriptions'];
			}

		}

		foreach($cContract as $eContract) {
			$eContract['subscriptionsRenewable'] = $subscriptionsRenewable[$eContract['id']] ?? 0;
		}

		$cContract->sort(fn(Contract $e1, Contract $e2) => (int)self::isAwaiting($e2) <=> (int)self::isAwaiting($e1));

	}

	/**
	 * `renewable` sur chaque contrat de la liste, la seule attente que le collectif lit aussi : le
	 * bureau et le référent dupliquent comme le producteur (`Contract::canPrepare()`), et le terminé
	 * qu'ils peuvent reconduire est à reconduire chez eux aussi (`split()`). Voir `fillAwaited()`.
	 *
	 * Chaque terminé porte aussi sa suite (`eContractNext`), que le tableau des terminés montre sur un
	 * contrat à archiver, et le terminé qui en a une n'attend pas sa reconduction. La suite est d'abord
	 * sa copie (`duplicatedFrom`, `getCopy()`), le lien que la duplication pose. Sans copie, c'est le
	 * contrat du même type qui commence le plus tôt après sa fin et qui porte au moins un de ses
	 * produits : un producteur d'œufs et de légumes tient deux suites, et le contrat de légumes n'est
	 * pas celle du contrat d'œufs. Sans l'un ni l'autre, il n'y a pas de suite, et mieux vaut un
	 * contrat à reconduire qu'une suite fausse. Les produits se lisent en une requête pour la liste,
	 * et aucune quand aucun terminé sans copie n'a de contrat après lui.
	 *
	 * La suite se cherche même quand la duplication est refusée, un type qui ne se crée plus ayant pu
	 * être suivi avant. `$cContractAll` peut porter plusieurs producteurs, la page du bureau les lit
	 * ensemble : la suite se cherche chez le producteur du contrat, jamais chez un autre du même
	 * collectif.
	 */
	public static function fillRenewable(\Collection $cContract, \Collection $cContractAll): void {

		$ccContractFollowing = [];
		$cContractRead = new \Collection();

		foreach($cContract as $eContract) {

			$eContract['eContractNext'] = new Contract();

			if($eContract->getStage() !== Contract::STAGE_FINISHED) {
				continue;
			}

			$eContract['eContractNext'] = self::getCopy($eContract, $cContractAll);

			if($eContract['eContractNext']->empty()) {

				$cContractFollowing = self::getFollowing($eContract, $cContractAll);

				if($cContractFollowing->notEmpty()) {
					$ccContractFollowing[$eContract['id']] = $cContractFollowing;
					$cContractRead[$eContract['id']] = $eContract;
					$cContractRead->appendCollection($cContractFollowing);
				}

			}

		}

		$products = ContractProductLib::getProductIdsByContracts($cContractRead);

		foreach($ccContractFollowing as $id => $cContractFollowing) {

			foreach($cContractFollowing as $eContractFollowing) {

				if(array_intersect($products[$id], $products[$eContractFollowing['id']]) !== []) {
					$cContract[$id]['eContractNext'] = $eContractFollowing;
					break;
				}

			}

		}

		foreach($cContract as $eContract) {

			$eContract['renewable'] = (
				$eContract->getStage() === Contract::STAGE_FINISHED and
				$eContract->acceptDuplicate() and
				$eContract['eContractNext']->empty()
			);

		}

	}

	/**
	 * La copie de `$eContract` qui commence la première, ou un contrat vide. Une copie sans période
	 * n'en est pas la suite : le tableau des terminés la montre par ses années (`Contract::getYears()`).
	 */
	private static function getCopy(Contract $eContract, \Collection $cContractAll): Contract {

		$eContractCopy = new Contract();

		foreach($cContractAll as $eContractOther) {

			if(
				$eContractOther['producer']->is($eContract['producer']) and
				$eContractOther['duplicatedFrom']->is($eContract) and
				$eContractOther->hasPeriod() and
				($eContractCopy->empty() or $eContractOther['startAt'] < $eContractCopy['startAt'])
			) {
				$eContractCopy = $eContractOther;
			}

		}

		return $eContractCopy;

	}

	/** Les contrats du même producteur et du même type qui commencent après la fin de `$eContract`, du plus proche au plus lointain. */
	private static function getFollowing(Contract $eContract, \Collection $cContractAll): \Collection {

		$cContractFollowing = $cContractAll->find(fn(Contract $eContractOther) => (
			$eContractOther['producer']->is($eContract['producer']) and
			$eContractOther['profile'] === $eContract['profile'] and
			$eContractOther['startAt'] > $eContract['endAt']
		), clone: FALSE);

		$cContractFollowing->sort(['startAt' => SORT_ASC]);

		return $cContractFollowing;

	}

	private static function isAwaiting(Contract $eContract): bool {

		return (
			$eContract['walletsDue'] > 0 or
			$eContract['subscriptionsToSign'] > 0 or
			$eContract['productsMissing'] or
			$eContract['periodReady'] or
			$eContract['renewable']
		);

	}

	/**
	 * Les deux seaux d'un même point de lecture : les dates au contrat, ou avec `$withdrawn` celles
	 * qu'il a perdues, la distribution annulée par le collectif sans report ou la livraison annulée par
	 * son producteur (`DistributionHolder::getInContractSql()` et son pendant). Chaque date porte
	 * l'état de la désignation (`holderStatus`).
	 */
	private static function getDistributionsByPeriod(Producer $eProducer, string $startAt, string $endAt, bool $withdrawn = FALSE): \Collection {

		return self::getDistributionsByProducers(new \Collection([$eProducer]), $startAt, $endAt, $withdrawn)[$eProducer['id']];

	}

	/**
	 * Le calendrier d'un contrat est celui de son producteur sur la période, moins ce que le contrat
	 * écarte : la lecture se fait par producteur, et le retrait après elle, contrat par contrat.
	 *
	 * @param int[] $distributionsExcluded
	 */
	private static function excludeDistributions(\Collection $cDistribution, array $distributionsExcluded): \Collection {

		if($distributionsExcluded === []) {
			return $cDistribution;
		}

		return $cDistribution->find(fn(Distribution $eDistribution) => in_array($eDistribution['id'], $distributionsExcluded, TRUE) === FALSE);

	}

	/**
	 * `getDistributionsByPeriod()` pour plusieurs producteurs du même collectif, indexée par producteur
	 * puis par distribution : une même date en porte plusieurs, et chacun y a sa désignation.
	 *
	 * ⚠️ Les deux bornes de période et les producteurs partent **verbatim** dans le `ON`, que le
	 * cadriciel ne prépare pas : le refus des bornes est celui de `getByPeriod()`, qui borne de la
	 * même façon, et les producteurs sont des identifiants entiers.
	 */
	private static function getDistributionsByProducers(\Collection $cProducer, string $startAt, string $endAt, bool $withdrawn = FALSE): \Collection {

		if(
			\Filter::check('date', $startAt) === FALSE or
			\Filter::check('date', $endAt) === FALSE
		) {
			throw new \NotExpectedAction('Invalid contract bounds.');
		}

		$mDistribution = Distribution::model()
			->select(Distribution::getSelection() + [
				'holderProducer' => new \Sql('m3.producer', 'int'),
				'holderStatus' => new \Sql('m3.status')
			])
			->join(\shop\Date::model(), 'm1.shopDate = m2.id AND m2.deliveryDate BETWEEN \''.$startAt.'\' AND \''.$endAt.'\'')
			// Pas d'index imposé sur `producer` : MySQL le prend tant que les producteurs nommés pèsent
			// peu dans la table, et la balaie quand ils en couvrent une large part, la lecture par l'index
			// suivie d'un aller à chaque ligne coûtant alors plus que le balayage. Imposer l'un ou
			// l'autre figerait le mauvais choix dans l'un des deux cas.
			->join(DistributionHolder::model(), 'm3.distribution = m1.id AND m3.producer IN ('.implode(', ', array_map(intval(...), $cProducer->getIds())).')');

		if($withdrawn) {

			$mDistribution
				->where('m3.status', 'IN', DistributionHolder::getStatusesDesignated())
				->where(DistributionHolder::getWithdrawnSql('m1', 'm3'));

		} else {
			$mDistribution->where(DistributionHolder::getInContractSql('m1', 'm3'));
		}

		$ccDistribution = $mDistribution
			->sort(new \Sql('m2.deliveryDate ASC, m1.id ASC'))
			->getCollection(NULL, NULL, ['holderProducer', 'id']);

		// Un producteur sans date dans la période n'a pas d'entrée dans l'index.
		foreach($cProducer as $eProducer) {
			if($ccDistribution->offsetExists($eProducer['id']) === FALSE) {
				$ccDistribution[$eProducer['id']] = new \Collection();
			}
		}

		return $ccDistribution;

	}

	/**
	 * Pose sur l'élément les deux listes que les étapes nommées de `Contract::properties()` lisent :
	 * un droit pèse l'acteur, jamais la légitimité de ce qui est posté, et la borne de chaque liste
	 * est une lecture que seul le Lib peut faire.
	 *
	 * Le virement et le chèque parmi ces moyens disent si l'IBAN et l'ordre se demandent
	 * (`Contract::asksPaymentTransfer()`), et la recharge en ligne du producteur
	 * (`acceptWalletOnline()`) ce que le panneau du règlement dit de la cagnotte. `walletPartnerMissing`
	 * dit que la recharge est ouverte sans Stripe ni SumUp pour l'encaisser : sous l'échéancier, le
	 * panneau mène alors à leur liaison plutôt qu'à un réglage déjà posé.
	 *
	 * `eMethodDefault` est le moyen que le réglage « Moyen par défaut » coche, lu parmi les moyens
	 * qu'une échéance du contrat accepte (`SubscriptionPaymentLib::getMethodsByContract()`, les moyens
	 * du producteur réduits comme ceux que `getMethods()` rend), comme le pointage le lira : la carte
	 * cochée y reste sans recharge par carte, et un contrat qui ne nomme aucun moyen les accepte tous.
	 * Un contrat qui n'a pas choisi montre celui qu'il emploie.
	 *
	 * `paymentDatesMonthly` sont les dates que le bouton « Une échéance par mois » du règlement pose
	 * (`getPaymentDatesMonthly()`), lues sur les mêmes distributions que le plafond du champ.
	 *
	 * La configuration de l'AMAP borne la date limite des commandes (étape `beforeStart` sur
	 * `orderDelay`), et le panneau « Les commandes » la rappelle avec le jour où ferment les commandes
	 * et celui où les paniers sont connus. `slotMissing` dit qu'une date à venir du contrat n'a pas de
	 * créneau, où un délai de 0 fermerait après la distribution (étape `afterSlot`).
	 *
	 * `distributionsTotal` est le nombre de distributions de la période : l'aide sous le maximum
	 * d'absences de l'onglet Paramètres et du panneau de l'engagement le dit au premier rendu. Ce n'est
	 * pas une colonne, et le poser ici, où passent ces écrans, évite qu'un écran le compte autrement.
	 */
	public static function prepareSettings(Contract $e): void {

		$e->expects(['producer' => ['producer', 'amap']]);

		// Ni la cagnotte, qui est un mode de règlement du contrat (`paymentMode`) et non un moyen, ni
		// les moyens en ligne, qu'une souscription n'ouvre pas (`paymentOnline` n'est pas proposé), ni
		// l'effet de commerce, que l'AMAP n'accepte pas (`SubscriptionPaymentLib::isMethodAccepted()`).
		// Les moyens sont ceux du producteur.
		$e['cPaymentMethodAvailable'] = \payment\MethodLib::getByStructure($e['producer']['producer'], FALSE)
			->find(fn(\payment\Method $eMethod) => (
				$eMethod['fqn'] !== \payment\MethodLib::WALLET and
				SubscriptionPaymentLib::isMethodAccepted($eMethod)
			));
		$e['cDistribution'] = self::getDistributionsByContract($e);

		SubscriptionDistributionLib::fillSlotPoints($e['cDistribution']);

		$e['slotMissing'] = $e['cDistribution']->find(fn(Distribution $eDistribution) => (
			$eDistribution['shopDate']['deliveryDate'] >= \Clock::date() and
			$eDistribution->getSlotDeadline() === NULL
		))->notEmpty();

		$e['paymentDatesMonthly'] = self::getPaymentDatesMonthly($e, $e['cDistribution']);
		$e['distributionsTotal'] = $e['cDistribution']->count();
		$e['eConfiguration'] = ConfigurationLib::readByStructure($e['producer']['amap']);

		$e['orderDaysBefore'] = $e->getOrderDaysBefore($e['eConfiguration']);
		$e['orderWeekday'] = $e['eConfiguration']->getWeekdayBefore($e['orderDaysBefore']);
		$e['orderTime'] = DistributionLib::getOrderEndTime($e['cDistribution'], $e['eConfiguration']);
		$e['saleWeekday'] = $e['eConfiguration']->getWeekdayBefore($e->getSaleDaysBefore());
		$e['saleAfterAbsences'] = $e->isSaleAfterAbsences();

		$e['eMethodTransfer'] = new \payment\Method();
		$e['eMethodCheck'] = new \payment\Method();
		$e['eMethodCard'] = new \payment\Method();

		foreach($e['cPaymentMethodAvailable'] as $eMethod) {

			if($eMethod['fqn'] === \payment\MethodLib::TRANSFER) {
				$e['eMethodTransfer'] = $eMethod;
			} else if($eMethod['fqn'] === \payment\MethodLib::CHECK) {
				$e['eMethodCheck'] = $eMethod;
			} else if($eMethod['fqn'] === \payment\MethodLib::CARD) {
				$e['eMethodCard'] = $eMethod;
			}

		}

		$e['eMethodDefault'] = self::getPaymentMethodDefault($e, SubscriptionPaymentLib::getMethodsByContract($e['cPaymentMethodAvailable'], $e));

		$e['walletOnline'] = self::acceptWalletOnline($e);
		$e['walletPartnerMissing'] = (
			$e['walletOnline'] === FALSE and
			$e['producer']['producer']->conf(\selling\Configuration::class)['walletOnline']
		);

	}

	/**
	 * Un adhérent peut recharger par carte sa cagnotte chez le producteur du contrat : la structure
	 * productrice l'a ouvert, et Stripe ou SumUp encaisse pour elle (`\payment\LinkLib::getWalletPartner()`).
	 * Les mêmes conditions que la page de recharge (`/cagnotte/{id}/crediter`), qui refuse sinon.
	 */
	public static function acceptWalletOnline(Contract $e): bool {

		$e->expects(['producer' => ['producer']]);

		$eStructure = $e['producer']['producer'];

		ProducerLib::memorizeSellingConfiguration($eStructure);

		return (
			$eStructure->conf(\selling\Configuration::class)['walletOnline'] and
			\payment\LinkLib::getWalletPartner($eStructure) !== NULL
		);

	}

	/**
	 * Le premier jour de chaque mois que la période du contrat touche, du début à la fin. Les mois se
	 * comparent en dates et non en chaînes : après décembre 9999, une chaîne de cinq chiffres
	 * repasserait avant la fin, et la boucle ne finirait pas.
	 */
	public static function getPeriodMonths(Contract $e): array {

		$e->expects(['startAt', 'endAt']);

		$months = [];

		if($e->hasPeriod() === FALSE) {
			return $months;
		}

		$end = new \DateTimeImmutable($e['endAt']);

		for($month = new \DateTimeImmutable(substr($e['startAt'], 0, 7).'-01'); $month <= $end; $month = $month->modify('+1 month')) {
			$months[] = $month->format('Y-m-d');
		}

		return $months;

	}

	/**
	 * Les dates que pose « Une échéance par mois » sur la marche « Le règlement » : la première
	 * distribution de chaque mois de la période (`getPeriodMonths()`). Un mois sans distribution n'en
	 * a aucune. Le producteur les relit et les change avant d'enregistrer, et l'étape `tooMany` les
	 * juge comme des dates posées à la main.
	 *
	 * @return string[] les dates, rangées
	 */
	public static function getPaymentDatesMonthly(Contract $e, \Collection $cDistribution): array {

		$dates = $cDistribution->makeArray(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate']);
		sort($dates);

		$datesMonthly = [];

		foreach(self::getPeriodMonths($e) as $month) {

			foreach($dates as $date) {

				if(substr($date, 0, 7) === substr($month, 0, 7)) {
					$datesMonthly[] = $date;
					break;
				}

			}

		}

		return $datesMonthly;

	}

	/**
	 * D3 : les moyens acceptés du contrat, tels que l'adhérent et le document d'engagement les
	 * lisent, dans l'ordre où la structure productrice range ses moyens. Un moyen que la structure a
	 * retiré depuis ne se montre plus : elle ne l'encaisse plus. Les moyens en ligne et l'effet de
	 * commerce non plus, pour les raisons écrites sur `prepareSettings()`. Sous la cagnotte, la
	 * carte n'est un moyen de recharge que si le producteur encaisse la recharge par carte
	 * (`acceptWalletOnline()`), et sous l'échéancier, qui passe par la même cagnotte, de même :
	 * l'adhérent y règle une échéance par une recharge à son montant, que la recharge note réglée
	 * (`SubscriptionPaymentLib::payByRefill()`). Le formulaire du règlement cache sinon sa case, qui
	 * garde la valeur cochée sous un autre mode.
	 *
	 * Ils ne bornent que le panneau de règlement d'une vente de distribution, à l'affichage comme à
	 * l'écriture (G9-40, `SaleLib::getPaymentMethodsAccepted()`). Le pointage des chèques propose tous
	 * les moyens que la structure saisit à la main (arbitré le 04/10, option A,
	 * `SubscriptionPaymentLib::getMethods()`).
	 */
	public static function getPaymentMethods(Contract $e): \Collection {

		$e->expects(['paymentMode', 'paymentMethods', 'producer' => ['producer']]);

		$cardRefused = (
			Contract::settlesByWallet($e['paymentMode']) and
			self::acceptWalletOnline($e) === FALSE
		);

		// Les moyens de paiement du producteur
		return \payment\MethodLib::getByStructure($e['producer']['producer'], FALSE)
			->find(fn(\payment\Method $eMethod) => (
				in_array($eMethod['id'], $e['paymentMethods'], TRUE) and
				SubscriptionPaymentLib::isMethodAccepted($eMethod) and
				($cardRefused === FALSE or $eMethod['fqn'] !== \payment\MethodLib::CARD)
			));

	}

	/**
	 * Le moyen auquel le producteur note une échéance réglée sans en choisir, parmi les moyens `$cMethod`
	 * que le contrat accepte pour cette échéance (`SubscriptionPaymentLib::getMethodsByPay()`) : celui que
	 * le contrat a choisi (`paymentMethodDefault`), sinon le chèque, sinon le premier. Un choix que le
	 * contrat n'accepte plus, retiré de ses moyens ou désactivé par la structure, retombe sur la même
	 * règle, sans rien écrire. Le chèque passe avant l'ordre de la liste, où la carte viendrait en tête
	 * alors qu'une AMAP se règle surtout par chèque. Vide quand le contrat n'accepte aucun moyen noté à
	 * la main.
	 */
	public static function getPaymentMethodDefault(Contract $e, \Collection $cMethod): \payment\Method {

		$e->expects(['paymentMethodDefault']);

		// La méthode reçoit toute collection de moyens, quel que soit son index : le moyen se cherche.
		if($e['paymentMethodDefault']->notEmpty()) {

			$eMethodChosen = $cMethod->find(fn(\payment\Method $eMethod) => $eMethod->is($e['paymentMethodDefault']), limit: 1, default: new \payment\Method());

			if($eMethodChosen->notEmpty()) {
				return $eMethodChosen;
			}

		}

		$eMethodCheck = $cMethod->find(fn(\payment\Method $eMethod) => $eMethod['fqn'] === \payment\MethodLib::CHECK, limit: 1, default: new \payment\Method());

		if($eMethodCheck->notEmpty()) {
			return $eMethodCheck;
		}

		return $cMethod->empty() ? new \payment\Method() : $cMethod->first();

	}

	/**
	 * Le passage en `OPEN`, et ce qu'il ouvre vraiment côté boutique du collectif.
	 *
	 * Les deux refus se jugent ensemble : un contrat publié est un contrat qu'un adhérent peut
	 * souscrire, et il ne peut souscrire ni sur une période que son producteur ne tient pas, ni un
	 * contrat qui ne propose rien. Ils vivent dans le Lib et non dans la page pour que l'API les
	 * emprunte aussi, `ModuleApi` n'entrant jamais par `ModulePage`.
	 *
	 * L'ordre n'est pas indifférent. Les refus se jugent **avant toute écriture et avant la
	 * transaction** : rien n'est ouvert à cet instant, donc rien à défaire, et la chaîne d'erreur
	 * rend la main sans laisser de compteur en l'air. Les deux écritures viennent ensuite, ensemble :
	 * un contrat publié dont les rayons manquent est un contrat que les adhérents voient sans rien
	 * pouvoir commander, et rien dans le produit ne signale cet état.
	 *
	 * ⚠️ Le refus se relit au moment du geste et ne se mémorise pas : le bureau peut retirer une date
	 * du calendrier, ou le producteur cesser de la tenir, entre l'étape 2 du tunnel et le clic sur
	 * « Publier ».
	 *
	 * L'état, lui, n'est pas relu ici : `ModulePage` valide la paire `['acceptPublish', 'canWrite']`
	 * avant d'entrer, et `ModuleApi` les `accept*` pour son compte. Le redemander donnerait deux
	 * règles à tenir d'accord.
	 *
	 * ⚠️ **Contrat pour ce qui s'ajoutera dans la transaction : tout Lib appelé là est un Lib qui
	 * n'échoue pas.** `$fw` est consommé par son `validate()` juste avant le `beginTransaction()`, et
	 * `ModulePage::write()` n'ouvre aucun `FailWatch` à son tour, contrairement à `doDelete` : un fail
	 * journalisé après cette ligne tombe donc sur une pile que plus rien ne relit, l'écran rend un
	 * succès et la transaction va jusqu'au `commit()`. Un Lib qui peut refuser se juge **avant**, au
	 * même endroit que les refus ci-dessus. Pas de `validate(onKo:)` pour rattraper l'intérieur :
	 * l'appelant est `ModulePage` et il passe par la couche ajax, qui sait déjà rendre un refus.
	 */
	public static function publish(Contract $eContract): int {

		$eContract->expects(['id', 'name', 'status', 'profile', 'producer' => ['status', 'amap', 'producer' => ['legalCountry', 'legalPostcode']], 'startAt', 'endAt', 'paymentMode', 'paymentMethods', 'duplicatedFrom']);

		$fw = new \FailWatch();

		$cDistribution = self::getDistributionsByContract($eContract);

		$eContract['cDistribution'] = $cDistribution;
		$eContract['cContractProduct'] = ContractProductLib::getByContract($eContract);
		SubscriptionLib::fillProductStructure($eContract, $eContract['cContractProduct']);
		ContractProductLib::applyPrices($eContract['cContractProduct']);

		foreach($eContract->getPublishRefusals() as $refusal) {

			$fail = match($refusal) {
				Contract::PUBLISH_REFUSED_PRODUCER => 'producer.archived',
				Contract::PUBLISH_REFUSED_PRODUCTS => 'products.empty',
				Contract::PUBLISH_REFUSED_VAT => 'products.vat',
				Contract::PUBLISH_REFUSED_NEGATIVE => 'products.negative',
				Contract::PUBLISH_REFUSED_PERIOD => 'period.missing',
				Contract::PUBLISH_REFUSED_DISTRIBUTIONS => 'distributions.held',
				Contract::PUBLISH_REFUSED_PAYMENT_METHODS => 'paymentMethods.missing'
			};

			Contract::fail($fail, [$eContract]);

		}

		$fw->validate();

		Contract::model()->beginTransaction();

			$eContract['status'] = Contract::OPEN;
			$eContract['publishedAt'] = new \Sql('NOW()');
			$eContract['publishedBy'] = \user\ConnectionLib::getOnline();

			Contract::model()
				->select(['status', 'publishedAt', 'publishedBy'])
				->update($eContract);

			self::synchronizeShopCatalogs($eContract, $cDistribution);

		Contract::model()->commit();

		if($eContract['duplicatedFrom']->notEmpty()) {
			self::notifyContinuation($eContract);
		}

		// Le côté se juge au geste, comme à la création : un brouillon préparé par le collectif que
		// le producteur publie lui-même ne lui annonce rien.
		if(self::getSource($eContract['producer']) === Contract::AMAP) {
			return self::sendPublished($eContract);
		}

		return 0;

	}

	/**
	 * Les adhérents qui ont signé l'original d'une copie apprennent qu'elle est ouverte, et que leur
	 * souscription les attend sur leur accueil (`SubscriptionLib::getContinuations()`). Seuls ceux qui
	 * ont un compte et une adresse : l'accueil est la seule porte de la reprise, et l'adhérent sans
	 * compte garde l'invitation du producteur. Rend le nombre de courriels remis à `SendLib`.
	 *
	 * L'e-mail dit à l'adhérent qu'il peut souscrire : il attend donc que la copie soit ouverte pour lui
	 * (`isContinuationOpen()`). Une copie qui ne l'a pas reçu à sa publication, fermée ou sans
	 * destinataire, le reçoit au premier enregistrement de ses réglages qui la trouve ouverte avec un
	 * destinataire (`update()`).
	 *
	 * Un seul envoi par copie, que `continuationEmailedAt` garde, contre deux publications simultanées
	 * comme contre une copie fermée puis rouverte : elle s'écrit dans sa propre transaction, après
	 * celle du geste et avant tout envoi, sur la copie relue sous son verrou. Elle ne s'écrit qu'avec au
	 * moins un destinataire, l'écran du contrat la lisant comme « les adhérents ont été prévenus »
	 * (`ContractUi`).
	 */
	public static function notifyContinuation(Contract $eContract): int {

		$eContract->expects(['id', 'name', 'startAt', 'endAt', 'duplicatedFrom', 'producer' => ['amap', 'producer']]);

		if(self::isContinuationOpen($eContract) === FALSE) {
			return 0;
		}

		$cCustomer = Subscription::model()
			->select(['id', 'customer' => ['email', 'user', 'status', 'mergedTo']])
			->whereContract($eContract['duplicatedFrom'])
			->whereStatus(Subscription::SIGNED)
			->getCollection()
			->getColumnCollection('customer', 'customer')
			->find(fn(\selling\Customer $eCustomer) => (
				$eCustomer['user']->notEmpty() and
				$eCustomer['email'] !== NULL and
				$eCustomer['status'] === \selling\Customer::ACTIVE and
				$eCustomer['mergedTo']->empty()
			));

		if($cCustomer->empty()) {
			return 0;
		}

		Contract::model()->beginTransaction();

			$eContractLocked = Contract::model()
				->select(['continuationEmailedAt'])
				->whereId($eContract)
				->getForUpdate();

			if($eContractLocked['continuationEmailedAt'] !== NULL) {
				Contract::model()->commit();
				return 0;
			}

			$eContract['continuationEmailedAt'] = \Clock::datetime();

			self::update($eContract, ['continuationEmailedAt']);

		Contract::model()->commit();

		$eStructureAmap = $eContract['producer']['amap'];

		foreach($cCustomer as $eCustomer) {

			new \mail\SendLib()
				->setStructure($eStructureAmap)
				->setFromName($eStructureAmap['name'])
				->setTo($eCustomer['email'])
				->setReplyTo($eContract['producer']['producer']['legalEmail'])
				->setContent(...MailUi::getContinuationMail($eContract))
				->send();

		}

		return $cCustomer->count();

	}

	/**
	 * L'adhérent souscrit-il la copie aujourd'hui : les refus de la liste que lit son accueil
	 * (`SubscriptionLib::getSubscribableByAmap()`), où l'e-mail l'envoie. Le point actif qu'elle lit
	 * aussi est écarté : `getRefusal()` ne le pèse pas, et aucun geste sur les points ne renverrait
	 * l'e-mail.
	 *
	 * La clôture se relit sans le délai de gestion : `getRefusal()` passe par `canSubscribe()`, qui
	 * l'ajoute à celui qui inscrit, et c'est lui qui publie ou change les réglages, alors que l'e-mail
	 * part à l'adhérent.
	 */
	private static function isContinuationOpen(Contract $eContract): bool {

		$eContract->expects(['status']);

		return (
			$eContract['status'] === Contract::OPEN and
			SubscriptionLib::getRefusal($eContract) === NULL and
			\Clock::date() <= new Subscription(['contract' => $eContract])->getSubscriptionDeadline(NULL)
		);

	}

	/**
	 * Le producteur apprend que le collectif a ouvert les souscriptions en son nom. Rend le nombre de
	 * courriels remis à `SendLib`, seule mesure qu'un test peut lire : en dev, rien n'est délivré hors
	 * de `MailSetting::$devSendOnly`.
	 */
	private static function sendPublished(Contract $eContract): int {

		$eStructureAmap = $eContract['producer']['amap'];

		new \mail\SendLib()
			->setStructure($eStructureAmap)
			->setFromName($eStructureAmap['name'])
			->setTo($eContract['producer']['producer']['legalEmail'])
			->setReplyTo($eStructureAmap['legalEmail'])
			->setContent(...ContractUi::getPublishedMail($eContract, \user\ConnectionLib::getOnline()))
			->send();

		return 1;

	}

	/**
	 * La boutique du collectif et les catalogues que la publication du contrat y fait entrer
	 * (`synchronizeShopCatalogs()`). La relecture d'un brouillon les nomme avant « Publier » : elle lit
	 * cette méthode, et non une copie de sa condition, pour ne jamais annoncer un autre catalogue que
	 * celui que la publication pose. Aucun catalogue quand l'AMAP n'a pas de boutique.
	 *
	 * `$cContractProduct` sert à la page qui a déjà lu les lignes du brouillon
	 * (`ContractProductLib::getByContract()`) ; `NULL` les relit, ce que fait la publication, qui
	 * écrit sur les lignes de l'instant.
	 *
	 * @return array{0: \shop\Shop, 1: \Collection}
	 */
	public static function getShopCatalogs(Contract $eContract, ?\Collection $cContractProduct = NULL): array {

		$eShop = \shop\ShopLib::getByAmap($eContract['producer']['amap']);

		$cCatalog = new \Collection();

		// Une AMAP née avant que sa boutique ne soit posée : rien à garnir, et rien à refuser non plus.
		if($eShop->empty()) {
			return [$eShop, $cCatalog];
		}

		foreach($cContractProduct ?? ContractProductLib::getByContract($eContract) as $eContractProduct) {

			// Un catalogue nul veut dire « le prix de base du produit, sans grille » : aucune offre, donc
			// aucun rayon.
			if($eContractProduct['catalog']->notEmpty()) {
				$cCatalog[$eContractProduct['catalog']['id']] = $eContractProduct['catalog'];
			}

		}

		return [$eShop, $cCatalog];

	}

	/**
	 * Aligne la boutique du collectif sur les catalogues du contrat, en **deux gestes distincts** qui
	 * n'ont ni la même fréquence ni le même objet.
	 *
	 * Le rayon se pose **une fois** : `shop\Range` porte `UNIQUE(shop, catalog)`, donc un second
	 * contrat du même producteur sur le même catalogue n'y repasse pas. La garniture des dates, elle,
	 * se rejoue **à chaque publication** : c'est elle qui met les produits en vente, et c'est ce qui
	 * fait que le second contrat n'a pas de trou muet.
	 *
	 * ⚠️ `cDate` est posé explicitement à une collection vide, `RangeLib::create()` bouclant dessus
	 * sans garde : la garniture est le second geste, et lui laisser faire le premier ferait dépendre
	 * la mise en vente de la pose du rayon, donc du fait qu'aucun contrat ne soit passé avant.
	 *
	 * ⚠️ Les dates sont relues avec `catalogs` : `DateLib::updateCatalog()` lit la colonne avant
	 * d'écrire, et la sous-sélection `shopDate` que porte une distribution ne la charge pas.
	 *
	 * ⚠️ Un rayon `AUTO` posé après la pose de la saison n'atteint aucune date existante de lui-même :
	 * `ShopLib::applySharedCatalogs()` ne tourne que sur la ligne « En continu » d'une boutique, et
	 * aucune date d'AMAP n'en est une. C'est la raison d'être du second geste.
	 */
	protected static function synchronizeShopCatalogs(Contract $eContract, \Collection $cDistribution): void {

		[$eShop, $cCatalog] = self::getShopCatalogs($eContract);

		if($cCatalog->empty()) {
			return;
		}

		$cDate = \shop\Date::model()
			->select(['id', 'catalogs'])
			->whereId('IN', $cDistribution->getColumnCollection('shopDate'))
			->getCollection();

		foreach($cCatalog as $eCatalog) {

			if(\shop\RangeLib::hasCatalog($eShop, $eCatalog) === FALSE) {

				\shop\RangeLib::create(new \shop\Range([
					'shop' => $eShop,
					'structure' => $eContract['producer']['producer'],
					'catalog' => $eCatalog,
					'status' => \shop\Range::AUTO,
					'department' => new \shop\Department(),
					'cDate' => new \Collection()
				]));

			}

			foreach($cDate as $eDate) {
				\shop\DateLib::updateCatalog($eDate, $eCatalog, TRUE);
			}

		}

	}

	/**
	 * La copie d'un contrat, en brouillon, avec ses lignes de produit, posée sur les deux dates saisies
	 * dans `$input`, que le panneau préremplit (`getDuplicateProposed()`).
	 *
	 * Ce qui est repris est ce que les réglages savent écrire (`getPropertiesUpdate()`), plus le
	 * rattachement : la liste vaut pour l'écran comme pour l'API, et une colonne qui s'y ajoute
	 * demain est copiée sans qu'on y revienne. Ce qui appartient à l'original ne l'est pas, et le
	 * test `ContractDuplicateSentinel` nomme chacune de ces colonnes avec sa raison.
	 *
	 * La copie passe par `build()` sur les propriétés de la création, avec ses propres valeurs : elles
	 * sortent d'un contrat que la base a acceptées, mais la copie est un contrat neuf, et ce que la
	 * création refuse aujourd'hui doit l'être ici aussi. Un brouillon « commande par date » bute ainsi
	 * sur l'étape `available` du profil, comme le tunnel. Le nom est le seul champ que le panneau fait
	 * saisir : `$name` le porte, et `NULL` garde celui de la source.
	 *
	 * Les deux dates se construisent avant toute chose (`getPropertiesPeriod()`) : les autres dates du
	 * contrat se déduisent d'elles (`getDatesMoved()`), qui ne lit qu'une période validée. Une période
	 * où le producteur ne tient aucune date s'écrit en brouillon, comme au tunnel, et sa publication
	 * la refusera (`Contract::build()`, `held`).
	 *
	 * ⚠️ La copie et ses lignes s'écrivent ensemble ou pas du tout. `ContractProductLib::create()`
	 * refuse une ligne par `fail()` **sans lever** (`ContractProduct.l.php:206-210`), donc rien
	 * n'arrête la transaction d'elle-même : le `validate()` est **dans** la transaction, et son
	 * `onKo` la défait avant de lever. Posé après le `commit()`, il laisserait une copie amputée
	 * d'une ligne derrière une alerte, un `FailAction` n'étant pas une exception non rattrapée et
	 * `ModuleModel::rollBackEverything()` ne se jouant que sur le gestionnaire d'exception
	 * (`framework/core/Route.php`). Même forme que
	 * `ContractProductLib::createFromNewProduct()`.
	 */
	public static function duplicate(Contract $eContract, ?string $name = NULL, array $input = []): Contract {

		$eContract->expects(['id', 'producer']);

		$cContractProduct = ContractProductLib::getByContract($eContract);

		$eContractCopy = new Contract(
			$eContract->extracts(self::getPropertiesUpdate()) + [
				'producer' => $eContract['producer'],
				'status' => Contract::DRAFT,
				// `source` n'est pas une propriété des réglages : la copie est celle de qui duplique,
				// pas celle de l'auteur de l'original.
				'source' => self::getSource($eContract['producer']),
				// Le lien qui mène les adhérents de l'original à la copie (`SubscriptionLib::getContinuations()`),
				// hors des réglages pour la même raison que `source`.
				'duplicatedFrom' => $eContract
			]
		);

		$fw = new \FailWatch();

		// Les deux bornes posées avant `build()`, comme `getNew()` le fait pour un contrat neuf : une
		// borne refusée (`heldDates`) laisse sinon l'autre étape lire une propriété absente.
		$eContractPeriod = new Contract(['producer' => $eContract['producer'], 'startAt' => NULL, 'endAt' => NULL]);
		$eContractPeriod->build(self::getPropertiesPeriod(), $input);

		$fw->validate();

		// `heldDates` refuse la copie au producteur qui ne tient aucune date à venir.
		$eContractCopy->merge(self::getDatesMoved($eContract, $eContractPeriod['startAt'], $eContractPeriod['endAt'], DistributionHolderLib::getInContractByProducer($eContract['producer']))->getArrayCopy());

		$eContractCopy['paymentCounts'] = self::getPaymentCountsBounded($eContractCopy['paymentCounts'], $eContractCopy['paymentDates']);

		$values = $eContractCopy->extracts(self::getPropertiesCreate());

		if($name !== NULL) {
			$values['name'] = $name;
		}

		$eContractCopy->build(self::getPropertiesCreate(), $values);

		$fw->validate();

		Contract::model()->beginTransaction();

			self::create($eContractCopy);

			foreach($cContractProduct as $eContractProduct) {

				ContractProductLib::create(new ContractProduct([
					'contract' => $eContractCopy,
					'product' => $eContractProduct['product'],
					'catalog' => $eContractProduct['catalog'],
					'number' => $eContractProduct['number'],
					'orderMin' => $eContractProduct['orderMin'],
					'orderMax' => $eContractProduct['orderMax']
				]));

			}

			$fw->validate(onKo: fn(\FailWatch $fw) => Contract::model()->rollBack());

		Contract::model()->commit();

		return $eContractCopy;

	}

	/**
	 * La copie que le panneau propose : de la première à la dernière date que le producteur tient à
	 * venir après la fin de l'original (`$cDistributionUpcoming`, `DistributionHolderLib::getUpcomingByProducer()`),
	 * ou sans telle date, la période d'un contrat neuf (`getNew()`). Ses autres dates suivent
	 * (`getDatesMoved()`, sur `$cDistributionInContract`, `DistributionHolderLib::getInContractByProducer()`),
	 * et son nom prend les années de la copie et le mot du calendrier de ses dates
	 * (`getNameNext()`, `getNameSeasonWord()`). Sans aucune date tenue à venir, la copie n'a pas de
	 * période, et le panneau ne s'ouvre pas (`ContractUi::duplicateMissing()`).
	 */
	public static function getDuplicateProposed(Contract $eContract, \Collection $cDistributionUpcoming, \Collection $cDistributionInContract): Contract {

		$eContract->expects(['name', 'startAt', 'endAt']);

		$cDistributionAfter = $cDistributionUpcoming->find(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'] > $eContract['endAt']);

		$cDistribution = $cDistributionAfter->empty() ? $cDistributionUpcoming : $cDistributionAfter;

		if($cDistribution->empty()) {
			return new Contract(['startAt' => NULL, 'endAt' => NULL, 'name' => $eContract['name']]);
		}

		$startAt = $cDistribution->first()['shopDate']['deliveryDate'];
		$endAt = $cDistribution->last()['shopDate']['deliveryDate'];

		$eContractCopy = self::getDatesMoved($eContract, $startAt, $endAt, $cDistributionInContract);
		$eContractCopy['name'] = self::getNameSeasonWord(self::getNameNext($eContract['name'], $eContract['startAt'], $eContract['endAt'], $startAt, $endAt), $cDistribution);

		return $eContractCopy;

	}

	/**
	 * Le nom d'une copie dont le mot de saison, « printemps », « été », « automne » ou « hiver », ne
	 * couvre aucun des mois où tombent ses distributions : il devient celui qui en couvre le plus, avec
	 * la casse du mot qu'il remplace. Le mot se reconnaît entier, sans casse ni accents (« ete »). Un nom
	 * qui en porte deux, « automne-hiver », dit déjà ce qu'il couvre et reste tel quel.
	 */
	public static function getNameSeasonWord(string $name, \Collection $cDistribution): string {

		$counts = array_count_values($cDistribution->makeArray(fn(Distribution $eDistribution) => (int)substr($eDistribution['shopDate']['deliveryDate'], 5, 2)));

		$words = [];

		foreach(self::SEASON_WORDS as $word => $months) {
			$words[toFqn($word)] = $word;
		}

		$parts = preg_split('/(\p{L}+)/u', $name, -1, PREG_SPLIT_DELIM_CAPTURE);

		$found = array_filter($parts, fn(string $part) => array_key_exists(toFqn($part), $words));

		if(count($found) !== 1) {
			return $name;
		}

		$position = array_key_first($found);
		$said = $parts[$position];

		if(array_intersect(self::SEASON_WORDS[$words[toFqn($said)]], array_keys($counts)) !== []) {
			return $name;
		}

		$wordCovered = NULL;
		$covered = 0;

		foreach(self::SEASON_WORDS as $word => $months) {

			$count = array_sum(array_intersect_key($counts, array_flip($months)));

			if($count > $covered) {
				$wordCovered = $word;
				$covered = $count;
			}

		}

		if($wordCovered === NULL) {
			return $name;
		}

		if(mb_strlen($said) > 1 and mb_strtoupper($said) === $said) {
			$parts[$position] = mb_strtoupper($wordCovered);
		} else if(mb_substr($said, 0, 1) !== mb_strtolower(mb_substr($said, 0, 1))) {
			$parts[$position] = mb_strtoupper(mb_substr($wordCovered, 0, 1)).mb_substr($wordCovered, 1);
		} else {
			$parts[$position] = $wordCovered;
		}

		return implode('', $parts);

	}

	/** Les dates tenues de `$cDistributionHeld` qui tombent de `$startAt` à `$endAt`. */
	public static function getHeldByPeriod(\Collection $cDistributionHeld, string $startAt, string $endAt): \Collection {

		return $cDistributionHeld->find(fn(Distribution $eDistribution) => (
			$eDistribution['shopDate']['deliveryDate'] >= $startAt and
			$eDistribution['shopDate']['deliveryDate'] <= $endAt
		));

	}

	/**
	 * Le nom de la copie : les années de l'original remplacées par celles de la copie, « 2026 » ou
	 * « 2025-2026 » selon que la période tient dans une année ou non, ou ajoutées au bout quand le nom
	 * n'en porte pas et que les années changent. Seule la première occurrence change, un nom qui
	 * citerait une autre année pour autre chose la garde.
	 */
	private static function getNameNext(string $name, string $startAt, string $endAt, string $startAtCopy, string $endAtCopy): string {

		$years = Contract::getYears($startAt, $endAt);
		$yearsCopy = Contract::getYears($startAtCopy, $endAtCopy);

		$pattern = '/(?<![0-9-])'.preg_quote($years, '/').'(?![0-9-])/';

		if(preg_match($pattern, $name)) {
			return preg_replace($pattern, $yearsCopy, $name, 1);
		}

		return ($years === $yearsCopy) ? $name : $name.' '.$yearsCopy;

	}

	/**
	 * Les nombres de règlements qui restent possibles sur ces dates : une copie dont deux échéances
	 * tombent le même jour en perd une (`getDatesMoved()`), et ne propose plus de régler en autant de
	 * fois. `NULL` quand il n'en reste aucun, ou sans date.
	 */
	public static function getPaymentCountsBounded(?array $paymentCounts, ?array $paymentDates): ?array {

		if($paymentCounts === NULL or $paymentDates === NULL) {
			return NULL;
		}

		$paymentCountsBounded = array_values(array_filter($paymentCounts, fn(int $paymentCount) => ($paymentCount <= count($paymentDates))));

		return ($paymentCountsBounded === []) ? NULL : $paymentCountsBounded;

	}

	/**
	 * Les dates du contrat posées sur une autre période, de `$startAt` à `$endAt` : tout ce qui situe
	 * le contrat dans le calendrier, hors les distributions, que le calendrier de la saison engendre.
	 *
	 * - Une échéance garde le rang de son mois parmi les mois de la période (`getPeriodMonths()`) :
	 *   le troisième mois du contrat reste le troisième, et une période plus courte ramène les
	 *   derniers rangs sur son dernier mois. Elle garde aussi son jour, ramené au dernier jour d'un
	 *   mois plus court et à la fin de la période. Deux échéances ramenées au même jour n'en font
	 *   qu'une, la liste en refuse deux (`paymentDates.duplicate`).
	 * - Une échéance qui tombait sur une distribution du contrat tombe sur une distribution de la
	 *   copie, au même rang dans son mois, ou sur la première qui suit quand son mois n'en a aucune
	 *   (`getPaymentDateOnDistribution()`). Une copie sans distribution n'a aucune échéance. `$cDistributionHeld`
	 *   porte les dates tenues de l'une et de l'autre (`DistributionHolderLib::getInContractByProducer()`).
	 * - La clôture des souscriptions garde son écart avec le début du contrat, sans dépasser la fin
	 *   (`subscriptionEndAt.inPeriod`).
	 */
	public static function getDatesMoved(Contract $eContract, string $startAt, string $endAt, \Collection $cDistributionHeld): Contract {

		$eContract->expects(['startAt', 'endAt', 'subscriptionEndAt', 'paymentDates']);

		$months = self::getPeriodMonths($eContract);
		$monthsMoved = self::getPeriodMonths(new Contract(['startAt' => $startAt, 'endAt' => $endAt]));

		$moveMonth = function(string $month) use ($months, $monthsMoved): string {

			$position = array_search($month, $months, TRUE);

			if($position === FALSE) {
				$position = ($month < $months[0]) ? 0 : count($months) - 1;
			}

			return $monthsMoved[min($position, count($monthsMoved) - 1)];

		};

		$cDistributionSource = self::getHeldByPeriod($cDistributionHeld, $eContract['startAt'], $eContract['endAt']);
		$cDistributionCopy = self::getHeldByPeriod($cDistributionHeld, $startAt, $endAt);

		$moveDate = function(string $date) use ($moveMonth, $endAt, $cDistributionSource, $cDistributionCopy): string {

			$month = new \DateTimeImmutable($moveMonth(substr($date, 0, 7).'-01'));
			$day = min((int)substr($date, 8, 2), (int)$month->format('t'));

			$dateMoved = min($month->format('Y-m-').sprintf('%02d', $day), $endAt);

			return self::getPaymentDateOnDistribution($date, $month->format('Y-m'), $dateMoved, $endAt, $cDistributionSource, $cDistributionCopy);

		};

		$subscriptionEndAt = NULL;

		if($eContract['subscriptionEndAt'] !== NULL) {

			$offset = (int)new \DateTimeImmutable($eContract['startAt'])->diff(new \DateTimeImmutable($eContract['subscriptionEndAt']))->format('%r%a');

			$subscriptionEndAt = min(new \DateTimeImmutable($startAt)->modify(($offset >= 0 ? '+' : '').$offset.' days')->format('Y-m-d'), $endAt);

		}

		$paymentDates = NULL;

		// Une copie qui ne livre rien n'a rien à régler : chacune de ses échéances facturerait 0 €.
		if($eContract['paymentDates'] !== NULL and $cDistributionCopy->notEmpty()) {
			$paymentDates = array_values(array_unique(array_map($moveDate, $eContract['paymentDates'])));
			sort($paymentDates);
		}

		return new Contract([
			'startAt' => $startAt,
			'endAt' => $endAt,
			'subscriptionEndAt' => $subscriptionEndAt,
			'paymentDates' => $paymentDates
		]);

	}

	/**
	 * L'échéance `$date` du contrat posée dans le mois `$month` (AAAA-MM) de la copie. Celle qui
	 * tombait le jour d'une distribution du contrat (`$cDistributionSource`), la k-ième des n de son
	 * mois, prend la distribution de rang ⌈k × m / n⌉ parmi les m de la copie dans `$month`
	 * (`$cDistributionCopy`) : la première reste la première, la dernière la dernière, et un mois
	 * de la copie qui en compte moins rapproche les autres. Quand `$month` n'en compte aucune, elle
	 * prend la première distribution de la copie qui suit, sinon la dernière, et la fin de la copie
	 * `$endAt` quand la copie n'en a aucune. Toute autre échéance garde `$dateMoved`, la date que lui
	 * donnent son rang de mois et son jour : un règlement d'avance ou un jour fixe du mois.
	 *
	 * Les distributions se comptent par jour, une échéance tombant un jour.
	 */
	private static function getPaymentDateOnDistribution(string $date, string $month, string $dateMoved, string $endAt, \Collection $cDistributionSource, \Collection $cDistributionCopy): string {

		$days = function(\Collection $cDistribution): array {
			$days = array_values(array_unique($cDistribution->makeArray(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'])));
			sort($days);
			return $days;
		};

		$daysInMonth = fn(array $days, string $month): array => array_values(array_filter($days, fn(string $day) => str_starts_with($day, $month)));

		$daysSource = $daysInMonth($days($cDistributionSource), substr($date, 0, 7));
		$rank = array_search($date, $daysSource, TRUE);

		if($rank === FALSE) {
			return $dateMoved;
		}

		$daysCopyAll = $days($cDistributionCopy);
		$daysCopy = $daysInMonth($daysCopyAll, $month);

		if($daysCopy === []) {

			$daysAfter = array_values(array_filter($daysCopyAll, fn(string $day) => substr($day, 0, 7) > $month));

			if($daysAfter !== []) {
				return $daysAfter[0];
			}

			return ($daysCopyAll === []) ? $endAt : end($daysCopyAll);

		}

		return $daysCopy[intdiv(($rank + 1) * count($daysCopy) + count($daysSource) - 1, count($daysSource)) - 1];

	}

	/**
	 * Les échéances d'une période de copie (`getDuplicateProposed()`, `getDatesMoved()`), avant que la copie
	 * n'existe : le règlement de la source posé sur la période, puis ses échéances (`fillScheduleDates()`).
	 */
	public static function fillPeriodSchedule(Contract $eContractSource, Contract $eContractPeriod): void {

		$eContractSource->expects(['paymentMode']);

		$eContractPeriod['paymentMode'] = $eContractSource['paymentMode'];

		self::fillScheduleDates($eContractPeriod);

	}

	/**
	 * Les échéances que la fiche du contrat nomme, celles que le contrat donne à une souscription
	 * (`SubscriptionPaymentLib::getScheduleDates()`). `NULL` sous les modes qui ne demandent aucune
	 * date (`Contract::asksPaymentDates()`).
	 */
	public static function fillScheduleDates(Contract $e): void {

		$e->expects(['paymentMode', 'paymentDates']);

		$e['scheduleDates'] = $e->asksPaymentDates()
			? SubscriptionPaymentLib::getScheduleDates($e, $e['paymentMode'])
			: NULL;

	}

	/**
	 * Les périodes que ce contrat propose à la facturation, une liste par rythme présent dans
	 * `$invoiced` (`SubscriptionLib::getInvoicedByContract()`), indexées par une valeur qui voyage dans
	 * l'adresse de l'écran de facturation et qui ne vaut que si elle figure ici.
	 *
	 * - Au mois : chaque mois du contrat, jusqu'au mois en cours. Un panier reporté après la fin du
	 *   contrat se facture dans le mois qui contient sa date (`getInvoiceDatesAfterEnd()`) : le mois de
	 *   la fin s'allonge jusqu'à lui ou le mois d'un report plus tardif s'ajoute, sans les mois vides
	 *   d'entre les deux.
	 * - À chaque livraison : chaque date où au moins une souscription facturée ainsi est servie et
	 *   reçoit quelque chose (`served`, de poids positif), un report après la fin compris, jusqu'à
	 *   aujourd'hui. Une date où personne n'est servi ne facturerait rien.
	 *
	 * Une période qui n'a pas commencé n'est pas proposée : aucune vente n'y est encore livrée.
	 */
	public static function getInvoicePeriods(Contract $eContract, array $invoiced): array {

		$eContract->expects(['startAt', 'endAt']);

		$today = \Clock::date();
		$periods = [];

		if(array_key_exists(Contract::MONTHLY, $invoiced)) {

			// La dernière date d'après la fin dans chaque mois qui en porte : les dates viennent rangées.
			$afterEndByMonth = [];

			foreach(self::getInvoiceDatesAfterEnd($eContract, $invoiced[Contract::MONTHLY]) as $date) {
				$afterEndByMonth[substr($date, 0, 7)] = $date;
			}

			$monthEnd = substr($eContract['endAt'], 0, 7);
			$months = [];

			for(
				$monthStart = new \DateTimeImmutable(substr($eContract['startAt'], 0, 7).'-01');
				$monthStart->format('Y-m') <= substr(min($eContract['endAt'], $today), 0, 7);
				$monthStart = $monthStart->modify('+1 month')
			) {
				$months[] = $monthStart->format('Y-m');
			}

			foreach(array_keys($afterEndByMonth) as $month) {

				if($month > $monthEnd and $month <= substr($today, 0, 7)) {
					$months[] = $month;
				}

			}

			foreach($months as $month) {

				$periods['monthly-'.$month] = [
					'invoicing' => Contract::MONTHLY,
					'start' => max($eContract['startAt'], $month.'-01'),
					'end' => array_key_exists($month, $afterEndByMonth) ? $afterEndByMonth[$month] : min($eContract['endAt'], new \DateTimeImmutable($month.'-01')->format('Y-m-t')),
					'month' => $month
				];

			}

		}

		if(array_key_exists(Contract::BY_DELIVERY, $invoiced)) {

			$invoiced[Contract::BY_DELIVERY]->expects(['served']);

			$dates = [];

			foreach($invoiced[Contract::BY_DELIVERY] as $eSubscription) {

				foreach($eSubscription['served'] as $date => $weight) {

					if($weight > 0 and $date <= $today) {
						$dates[$date] = $date;
					}

				}

			}

			sort($dates);

			foreach($dates as $date) {

				$periods['by-delivery-'.$date] = [
					'invoicing' => Contract::BY_DELIVERY,
					'start' => $date,
					'end' => $date,
					'date' => $date
				];

			}

		}

		return $periods;

	}

	/**
	 * Les dates servies d'après la fin du contrat (`served`) des souscriptions `$cSubscription`,
	 * rangées : celles des paniers qu'un report y a envoyés. Une date de poids nul, une
	 * commande par date sans case, n'en est pas : elle ne facture rien.
	 *
	 * @return string[]
	 */
	private static function getInvoiceDatesAfterEnd(Contract $eContract, \Collection $cSubscription): array {

		$cSubscription->expects(['served']);

		$dates = [];

		foreach($cSubscription as $eSubscription) {

			foreach($eSubscription['served'] as $date => $weight) {

				if($date > $eContract['endAt'] and $weight > 0) {
					$dates[$date] = $date;
				}

			}

		}

		sort($dates);

		return $dates;

	}

	/**
	 * Les contrats dont on peut reconduire les souscriptions vers celui-ci : du même rattachement,
	 * commencés avant lui, et portant au moins un engagement signé ou arrivé au terme. Le plus récent
	 * vient en tête, c'est la saison qui finit.
	 *
	 * Le même rattachement et non la même ferme : une ferme qui livre deux collectifs y a deux listes
	 * d'adhérents, et des souscriptions venues de l'autre ne trouveraient personne à reprendre.
	 *
	 * La source est du même type que la cible, comme le contrat qui prend la suite d'un autre dans
	 * `fillAwaited()` : une formule ne se reconduit pas en grille, ni une grille en formule.
	 */
	public static function getRenewSources(Contract $eContractTo): \Collection {

		$eContractTo->expects(['duplicatedFrom']);

		$cContract = self::whereRenewSources($eContractTo)
			->select(Contract::getSelection())
			->sort(['startAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection(NULL, NULL, 'id');

		// L'original d'une copie passe en tête : c'est lui que le panneau propose d'office, et non le
		// plus récent des contrats du même profil, que le producteur peut tenir en parallèle.
		$eContractOriginal = $eContractTo['duplicatedFrom'];

		if($eContractOriginal->notEmpty() and $cContract->offsetExists($eContractOriginal['id'])) {
			$cContract->sort(fn(Contract $eContract1, Contract $eContract2) => ($eContract2->is($eContractOriginal)) <=> ($eContract1->is($eContractOriginal)));
		}

		return $cContract;

	}

	/** La même liste, réduite à la question que pose la roue de la fiche, en un `EXISTS`. */
	public static function hasRenewSources(Contract $eContractTo): bool {

		return self::whereRenewSources($eContractTo)->exists();

	}

	private static function whereRenewSources(Contract $eContractTo): ContractModel {

		$eContractTo->expects(['producer', 'profile', 'startAt']);

		return Contract::model()
			->whereProducer($eContractTo['producer'])
			->whereId('!=', $eContractTo['id'])
			->whereStatus('IN', [Contract::OPEN, Contract::ARCHIVED])
			->whereProfile($eContractTo['profile'])
			->whereStartAt('<', $eContractTo['startAt'])
			->where(
				Subscription::model()
					->whereContract(new \Sql('m1.id'))
					->whereStatus(Subscription::SIGNED)
					->existsSql()
			);

	}

	/**
	 * L'archivage n'écrit que `status`, et il est sans retour : un contrat archivé ne se rouvre pas,
	 * le dupliquer est la voie pour un contrat suivant.
	 *
	 * L'écriture rejuge l'état : seul un contrat ouvert s'archive. Deux clics, du producteur et du
	 * bureau, n'archivent qu'une fois.
	 *
	 * Avec `$notify`, le producteur reçoit le bilan du contrat (`BalanceLib::sendProducer()`), après
	 * l'écriture et seulement quand elle vient de solder le contrat, et quand il livre au moins une
	 * date : un contrat qui ne livre rien n'a pas de bilan. Rend vrai quand le bilan est parti, ce que
	 * la page lit pour choisir son message.
	 *
	 * ⚠️ Le rayon que `publish()` a posé n'est pas retiré ici, et ce n'est pas un oubli : un même
	 * catalogue peut porter d'autres contrats, et le producteur reste libre de vendre hors contrat
	 * sur la boutique du collectif.
	 */
	public static function archive(Contract $eContract, bool $notify = FALSE): bool {

		$eContract['status'] = Contract::ARCHIVED;

		$archived = Contract::model()
			->select(['status'])
			->whereStatus(Contract::OPEN)
			->update($eContract);

		if($archived === 0 or $notify === FALSE or BalanceLib::hasDates($eContract) === FALSE) {
			return FALSE;
		}

		BalanceLib::sendProducer($eContract);

		return TRUE;

	}

	/**
	 * Ce qui fait le calendrier des échéances (dates et mode) repose les échéances des
	 * souscriptions dont le calendrier change (RB1, `SubscriptionPaymentLib::synchronizeByContract()`),
	 * dans la même transaction que le contrat : un échéancier écrit dont les souscriptions suivraient
	 * l'ancien ferait régler aux adhérents des dates que le contrat ne porte plus, et la cagnotte n'a
	 * aucune échéance (`SubscriptionPaymentLib::createBySubscription()`).
	 *
	 * La comparaison se fait sur la valeur en base, et non sur la seule présence des propriétés
	 * écrites : l'onglet Paramètres les poste à chaque enregistrement, et reposer sans changement
	 * ramènerait au jour même les échéances dont la date est passée depuis la pose.
	 *
	 * Le régime d'absence, la période et le mode de règlement font le montant des souscriptions, qui
	 * se repartage sur les échéances (`SubscriptionPaymentLib::recalculateByContract()`). Le minimum
	 * par échéance fait le nombre d'échéances qui portent un montant, et repartage de même celles à
	 * venir des souscriptions signées (décidé le 2026-11-25, planche amap-b25-minimum).
	 *
	 * La clôture et l'entrée en cours de saison sont les seuls réglages qui rouvrent une copie publiée
	 * fermée, aucune date n'ouvrant les souscriptions. Leur seule présence suffit à relancer l'e-mail
	 * de la reconduction (`notifyContinuation()`), une fois l'écriture faite : l'onglet Paramètres et
	 * le panneau « Les souscriptions » les postent à chaque enregistrement, et une copie jamais
	 * annoncée l'est ainsi au premier enregistrement qui la trouve ouverte avec un destinataire,
	 * `continuationEmailedAt` empêchant un second envoi.
	 */
	public static function update(Contract $e, array $properties): void {

		// Passer en report retire le minimum d'absences, que ce régime ne connait pas
		// (`Contract::absencesMin.postponed`) : le panneau des absences poste le régime sans le minimum.
		if(in_array('absence', $properties, TRUE) and $e['absence'] === Contract::POSTPONE) {
			$e['absencesMin'] = NULL;
			$properties = array_values(array_unique([...$properties, 'absencesMin']));
		}

		$recalculate = (array_intersect(['absence', 'startAt', 'endAt', 'paymentMode', 'paymentMin'], $properties) !== []);
		$synchronize = (array_intersect(['paymentDates', 'paymentMode'], $properties) !== []);

		// Un minimum d'absences posé se recompte sous le verrou du contrat (`absencesMin.locked`).
		$absencesMin = (in_array('absencesMin', $properties, TRUE) and $e['absencesMin'] !== NULL);

		if($synchronize === FALSE and $recalculate === FALSE and $absencesMin === FALSE) {

			parent::update($e, $properties);

		} else {

			$e->expects(['id']);

			$eContractBefore = $synchronize
				? self::getById($e['id'], ['paymentDates', 'paymentMode', 'invoicing'])
				: new Contract();

			Contract::model()->beginTransaction();

				// L'étape `absencesMin.locked` a compté avant la transaction : une souscription signée
				// depuis se compte sous le verrou du contrat, que prend aussi chaque signature
				// (`SubscriptionLib::sign()`), en première lecture de la transaction pour que le compte ne
				// se fasse pas sur l'instantané d'avant l'attente. Comme l'étape, un minimum gardé ou baissé
				// n'est pas jugé. `commit()` pour la raison écrite sous `paymentMode.paid`.
				if($absencesMin) {

					$eContractLocked = Contract::model()
						->select(['absencesMin'])
						->whereId($e)
						->getForUpdate();

					if(
						($eContractLocked['absencesMin'] === NULL or $e['absencesMin'] > $eContractLocked['absencesMin']) and
						self::acceptAbsencesMin($e, $e['absencesMin']) === FALSE
					) {

						Contract::fail('absencesMin.locked', [$e]);

						Contract::model()->commit();

						return;

					}

				}

				// L'étape `paymentMode.paid` a jugé avant la transaction : la note d'une échéance validée
				// depuis se voit derrière ses verrous.
				if(
					in_array('paymentMode', $properties, TRUE) and
					SubscriptionPaymentLib::hasPaidByModeChange(new SubscriptionModel()->whereContract($e)->wherePaymentMode(NULL), fn() => $e['paymentMode'], TRUE)
				) {

					Contract::fail('paymentMode.paid');

					// Rien n'est encore écrit : `commit()` referme la transaction, et `rollBack()` viderait
					// la pile de l'appelant.
					Contract::model()->commit();

					return;

				}

				parent::update($e, $properties);

				if($synchronize) {
					SubscriptionPaymentLib::synchronizeByContract($e, $eContractBefore);
				}

				if($recalculate) {
					SubscriptionPaymentLib::recalculateByContract($e);
				}

				if(in_array('paymentMode', $properties, TRUE)) {
					WalletLib::enableByContract($e);
				}

			Contract::model()->commit();

		}

		if(
			array_intersect(['subscriptionEndAt', 'subscriptionLate'], $properties) !== [] and
			$e['duplicatedFrom']->notEmpty()
		) {
			self::notifyContinuation($e);
		}

	}

	/**
	 * La période d'un brouillon, écrite sous la garde que `doPublish` court en sens inverse : la porte
	 * `acceptUpdatePeriod` a lu l'état avant la transaction, et un contrat publié entre les deux
	 * porterait une période que ses souscriptions n'ont pas signée (`lockDraft()`). Les dates que la
	 * marche écarte s'écrivent dans la même transaction (`ContractExclusionLib::synchronizeByContract()`).
	 */
	public static function updatePeriod(Contract $e, array $properties): void {

		Contract::model()->beginTransaction();

			self::lockDraft($e, 'acceptUpdatePeriod');

			self::update($e, $properties);

			ContractExclusionLib::synchronizeByContract($e);

		Contract::model()->commit();

	}

	/**
	 * Un réglage propre au type du contrat, ou une quantité de ses lignes, s'écarte de la valeur d'un
	 * contrat né avec ce type : changer de type le perdrait (`updateProfile()`). Les valeurs de départ
	 * sont celles du schéma, la création ne posant aucun de ces réglages (`getPropertiesCreate()`).
	 */
	public static function hasProfileSettings(Contract $e): bool {

		$e->expects(['profile', 'cContractProduct']);

		foreach([...self::getPropertiesClosesOrder($e), ...self::getPropertiesByProfile($e['profile'])] as $property) {

			if($e[$property] !== Contract::model()->getDefaultValue($property)) {
				return TRUE;
			}

		}

		$properties = ContractProductLib::getPropertiesQuantity($e);

		foreach($e['cContractProduct'] as $eContractProduct) {

			foreach($properties as $property) {

				if($eContractProduct[$property] !== ContractProduct::model()->getDefaultValue($property)) {
					return TRUE;
				}

			}

		}

		return FALSE;

	}

	/**
	 * Le type d'un brouillon, changé : les réglages du type quitté reprennent les valeurs d'un contrat
	 * né avec le nouveau, ses lignes restent et perdent les quantités de l'ancien. Gardés, ces réglages
	 * seraient lus sans que l'écran les montre plus : `Contract::isOrderFrozen()`,
	 * `Contract::getSaleDaysBefore()`, `Contract::isSaleAfterAbsences()`,
	 * `Contract::getOrderDaysBefore()`, `SubscriptionDistributionLib::getSaleTerms()`, le délai de
	 * vente que `SubscriptionRequestLib` relit pour une date sans terme commun, l'étape `locked` de
	 * `Contract::absencesMin`, `SubscriptionLib::getBilledDistributions()` et
	 * `ContractProductLib::fillAmounts()` ne regardent pas `profile`.
	 *
	 * Une copie perd le lien avec son original, comme quand l'original part (`delete()`) : la
	 * reconduction ne prend la suite que d'un contrat du même type (`getRenewSources()`), et la
	 * reprise de l'adhérent lit `duplicatedFrom` sans comparer les types. Ses adhérents ne reçoivent
	 * donc pas l'invitation de la reconduction, ce que la confirmation dit avant le geste.
	 *
	 * La porte `acceptUpdateProfile` a lu l'état avant la transaction : il se relit sous verrou
	 * (`lockDraft()`).
	 */
	public static function updateProfile(Contract $e, string $profileBefore): void {

		$e->expects(['id', 'profile']);

		$eContractBefore = new Contract(['profile' => $profileBefore]);

		$properties = [...self::getPropertiesClosesOrder($eContractBefore), ...self::getPropertiesByProfile($profileBefore)];

		foreach($properties as $property) {
			$e[$property] = Contract::model()->getDefaultValue($property);
		}

		$e['duplicatedFrom'] = new Contract();

		$propertiesQuantity = ContractProductLib::getPropertiesQuantity($eContractBefore);

		Contract::model()->beginTransaction();

			self::lockDraft($e, 'acceptUpdateProfile');

			self::update($e, ['profile', ...$properties, 'duplicatedFrom']);

			foreach(ContractProductLib::getByContract($e) as $eContractProduct) {

				foreach($propertiesQuantity as $property) {
					$eContractProduct[$property] = ContractProduct::model()->getDefaultValue($property);
				}

				ContractProductLib::update($eContractProduct, $propertiesQuantity);

			}

		Contract::model()->commit();

	}

	/**
	 * L'état d'un brouillon relu sous verrou, dans la transaction ouverte par l'appelant : une lecture
	 * simple rendrait l'instantané, et une publication validée entre la porte et l'écriture passerait.
	 * Le refus est celui de la porte, `$accept`, et la transaction s'annule avant lui.
	 */
	public static function lockDraft(Contract $e, string $accept): void {

		$status = Contract::model()
			->select(['status'])
			->whereId($e)
			->option('for-update')
			->getValue('status');

		if($status !== Contract::DRAFT) {
			Contract::model()->rollBack();
			throw new \NotExpectedAction($e, error: 'can not validate '.$accept);
		}

	}

	/**
	 * Un contrat qui part emporte ses lignes, une par une et par leur Lib : c'est là que vivent les
	 * règles du module, pas dans un `delete()` de masse.
	 *
	 * ⚠️ R-16 n'est écrite qu'à moitié : `Contract::acceptDelete()` limite la suppression au
	 * brouillon, mais « aucune souscription signée » suppose `amapSubscription`, que G2 crée. La
	 * seconde condition s'ajoutera dans cette même paire, jamais dans un contrôle parallèle.
	 */
	public static function delete(Contract $e): void {

		// `ContractProductLib::delete()` pèse les formules engagées sur le contrat de la ligne : elles se
		// lisent une fois sur ce contrat, que chaque ligne reprend, plutôt qu'une fois par ligne.
		ContractProductLib::fillEngaged($e);

		Contract::model()->beginTransaction();

			// Le verrou du contrat passe avant celui de ses dates écartées, dans l'ordre de
			// `excludeHeldLater()` et de `synchronizeByContract()`. Dans l'ordre inverse, une date que le
			// producteur tient au même moment dans la période fait échouer l'un des deux gestes en deadlock.
			self::lockDraft($e, 'acceptDelete');

			foreach(ContractProductLib::getByContract($e) as $eContractProduct) {
				$eContractProduct['contract'] = $e;
				ContractProductLib::delete($eContractProduct);
			}

			// Une copie survit à son original : elle perd le lien, et ses adhérents l'invitation que la
			// reconduction leur tendait.
			$cContractCopy = Contract::model()
				->select('id')
				->whereDuplicatedFrom($e)
				->getCollection();

			foreach($cContractCopy as $eContractCopy) {
				$eContractCopy['duplicatedFrom'] = new Contract();
				self::update($eContractCopy, ['duplicatedFrom']);
			}

			ContractExclusionLib::deleteByContract($e);

			parent::delete($e);

		Contract::model()->commit();

	}

}
?>
