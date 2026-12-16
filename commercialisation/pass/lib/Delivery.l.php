<?php
namespace pass;

/**
 * Le seul chemin qui fait entrer une vente d'abonnement dans Livré ou l'en fait sortir : la vente refuse ces deux
 * passages par ses propres routes (`Sale::acceptStatusDelivered()`, `acceptStatusConfirmed()`), et chaque geste
 * prend le verrou de l'abonnement, puis celui de la vente. Un geste qui lit les dates fermées d'une offre prend le
 * sien avant les deux (`move()`, `closeDate()`, `reopenDate()`, et `PassLib::subscribe()`). Un seul ordre de verrous,
 * offre, abonnement, vente, donc pas d'interblocage.
 */
class DeliveryLib extends DeliveryCrud {

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['date'];
	}

	// Une livraison d'une date passée est en retard
	public static function isLate(string $date): bool {
		return ($date < \Clock::date());
	}

	// Une livraison du jour ou d'une date passée est à faire : on peut la marquer livrée
	public static function isDue(string $date): bool {
		return ($date <= \Clock::date());
	}

	/**
	 * Le nombre de livraisons faites au plus tard à une date, pour chacun des abonnements de la structure : la seule
	 * définition de « livrée » que lit la comptabilité, la date de la livraison étant celle où son produit est acquis
	 * (CGI, art. 38, 2 bis). Une livraison annulée ou encore prévue ne compte pas.
	 *
	 * @param list<int> $passIds
	 * @return array<int, int> Sous l'identifiant de l'abonnement, ceux sans livraison faite étant absents
	 */
	public static function getDelivered(\structure\Structure $eStructure, array $passIds, string $date): array {

		if($passIds === []) {
			return [];
		}

		$delivered = [];

		foreach(Delivery::model()
			->select([
				'pass',
				'delivered' => new \Sql('COUNT(*)', 'int'),
			])
			->whereStructure($eStructure)
			->wherePass('IN', $passIds)
			->whereStatus(Delivery::DONE)
			->whereDate('<=', $date)
			->group('pass')
			->getCollection() as $eDelivery) {
			$delivered[$eDelivery['pass']['id']] = $eDelivery['delivered'];
		}

		return $delivered;

	}

	/**
	 * Le nombre de livraisons annulées de chaque abonnement dont l'avoir est facturé au plus tard le `$date` : la
	 * clôture ne les reporte plus (`financialYear\ClosingDeferralLib`), leur part étant rendue au client.
	 *
	 * @param list<int> $passIds
	 * @return array<int, int> Sous l'identifiant de l'abonnement, ceux sans livraison annulée étant absents
	 */
	public static function getCanceled(\structure\Structure $eStructure, array $passIds, string $date): array {

		if($passIds === []) {
			return [];
		}

		$canceled = [];

		foreach(Delivery::model()
			->select([
				'pass',
				'canceled' => new \Sql('COUNT(*)', 'int'),
			])
			->whereStructure($eStructure)
			->wherePass('IN', $passIds)
			->whereStatus(Delivery::CANCELED)
			->whereCreditNote('IN', new \selling\SaleModel()
				->select('id')
				->whereStructure($eStructure)
				->whereInvoice('IN', new \selling\InvoiceModel()
					->select('id')
					->whereStructure($eStructure)
					->whereDate('<=', $date)
					->getSql('t'))
				->getSql())
			->group('pass')
			->getCollection() as $eDelivery) {
			$canceled[$eDelivery['pass']['id']] = $eDelivery['canceled'];
		}

		return $canceled;

	}

	/**
	 * Une date de livraison figée : elle tombe dans un exercice clos, quel que soit son régime. À l'engagement, la clôture
	 * a compté les livraisons faites à cette date pour la part de la souscription restée au 487 ou constatée en FAE
	 * (`financialYear\ClosingDeferralLib`, `ClosingAccrualLib`) ; en trésorerie, elle a lu la part livrée non réglée,
	 * que le bilan d'entrée reprend. Faire, défaire ou redater une telle livraison changerait après coup ce que
	 * l'exercice clos a écrit. Au livre des recettes, rien n'est lu, mais la règle reste la même pour tous les régimes.
	 *
	 * Les exercices se lisent dans la base de la structure, que seule la structure connectée ouvre
	 * (`FinancialYearLib::getAll()`, mémoïsé par structure) : hors d'elle, la date est dite figée et le geste refusé.
	 *
	 * Une structure sans comptabilité n'a plus d'exercice à protéger : aucune date n'y est figée, même quand elle a clos
	 * un exercice avant de couper sa comptabilité. Si elle la rouvre, l'exercice clos garde ses
	 * écritures, et seul le compte des livraisons restantes à la clôture suivante peut bouger.
	 */
	public static function isFrozen(\structure\Structure $eStructure, string $date): bool {

		if($eStructure->hasAccounting() === FALSE) {
			return FALSE;
		}

		if(\structure\Structure::isConnected($eStructure) === FALSE) {
			return TRUE;
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($date, \financialYear\FinancialYearLib::getAll());

		return (
			$eFinancialYear->notEmpty() and
			$eFinancialYear->isClosed()
		);

	}

	// La date corrigée d'une livraison faite : pas après aujourd'hui, pas avant la souscription, qui est livrée le jour même.
	public static function isDeliveredDate(Pass $ePass, ?string $date): bool {

		$ePass->expects(['sale' => ['deliveredAt']]);

		return (
			$date !== NULL and
			$date <= \Clock::date() and
			($ePass['sale']->empty() or $ePass['sale']['deliveredAt'] === NULL or $date >= $ePass['sale']['deliveredAt'])
		);

	}

	/**
	 * Une date corrigée autre que `$date` est permise (`isDeliveredDate()`). La plus proche est aujourd'hui quand la
	 * livraison n'en est pas, la veille sinon : la souscription bornant seule le bas, une date plus ancienne que la veille
	 * n'est jamais permise quand la veille ne l'est pas. Livrée le jour de la souscription, une livraison faite le même
	 * jour n'a donc aucune autre date.
	 */
	public static function hasOtherDeliveredDate(Pass $ePass, string $date): bool {

		$other = ($date === \Clock::date()) ? date('Y-m-d', \Clock::shift('-1 day')) : \Clock::date();

		return self::isDeliveredDate($ePass, $other);

	}

	/**
	 * Les livraisons d'un abonné dans l'ordre des dates, chacune avec son rang `rank` dans cet ordre : après un
	 * décalage, le rang suit la date et non la position de la souscription. Une livraison décalée sur le jour d'une
	 * autre passe après elle, et celles d'un nombre de livraisons sans date viennent à la fin, dans l'ordre de leur
	 * position. Avec `$canceled`, les livraisons annulées gardent leur rang, avec leur avoir. Sans `$rankCanceled`, elles
	 * restent sans rang et les autres se comptent sans elles, comme le décompte de l'espace client (`PassLib::fillNext()`).
	 */
	public static function getByPass(Pass $ePass, bool $canceled = FALSE, bool $rankCanceled = TRUE): \Collection {

		$cDelivery = Delivery::model()
			->select(Delivery::getSelection() + ($canceled ? ['creditNote' => ['document', 'priceIncludingVat', 'preparationStatus']] : []))
			->wherePass($ePass)
			->whereStatus('!=', Delivery::CANCELED, if: $canceled === FALSE)
			->sort(self::getDateOrder())
			->getCollection(index: 'id');

		$rank = 0;

		// Chaque livraison lit son abonnement pour dire ses gestes (`Delivery::acceptUndo()`)
		foreach($cDelivery as $eDelivery) {
			$eDelivery['rank'] = ($rankCanceled or $eDelivery['status'] !== Delivery::CANCELED) ? ++$rank : NULL;
			$eDelivery['pass'] = $ePass;
		}

		return $cDelivery;

	}

	private static function getDateOrder(): array {

		return [
			new \Sql('date IS NULL'),
			'date' => SORT_ASC,
			new \Sql('dateInitial IS NOT NULL AND dateInitial != date'),
			'position' => SORT_ASC,
		];

	}

	// Le rang `rank` de chaque livraison parmi celles de son abonné, compté comme sur la commande du client
	// (`getByPass()`) : une livraison annulée n'en a pas, et `ranksTotal` dit le nombre de livraisons non annulées de
	// l'abonné. `isLast` dit qu'aucune ne la suit : la feuille et l'export disent « Dernière livraison ».
	private static function fillRanks(\Collection $cDelivery): void {

		if($cDelivery->empty()) {
			return;
		}

		$cDeliveryAll = Delivery::model()
			->select(['id', 'pass'])
			->wherePass('IN', $cDelivery->getColumnCollection('pass'))
			->whereStatus('!=', Delivery::CANCELED)
			->sort(self::getDateOrder())
			->getCollection();

		$ranks = [];
		$byPass = [];

		foreach($cDeliveryAll as $eDeliveryAll) {

			$passId = $eDeliveryAll['pass']['id'];

			$byPass[$passId] = ($byPass[$passId] ?? 0) + 1;
			$ranks[$eDeliveryAll['id']] = $byPass[$passId];

		}

		foreach($cDelivery as $eDelivery) {

			$passId = $eDelivery['pass']['id'];

			$eDelivery['rank'] = $ranks[$eDelivery['id']] ?? NULL;
			$eDelivery['ranksTotal'] = $byPass[$passId] ?? 0;
			// Un abonné dont toutes les livraisons sont annulées n'en a aucune qui suive
			$eDelivery['isLast'] = ($eDelivery['rank'] !== NULL and $eDelivery['rank'] === $eDelivery['ranksTotal']);

		}

	}

	// La livraison d'une vente d'abonnement avec son abonnement, pour la page de la vente, qui dit ce que la souscription
	// doit encore (`PaymentLib::fillSettledByPasses()`).
	public static function getForSale(\selling\Sale $eSale): Delivery {

		$eDelivery = self::getBySale($eSale);

		if($eDelivery->notEmpty()) {
			$eDelivery['pass'] = PassLib::getById($eDelivery['pass']['id'], Pass::getSelection());
			PassLib::fillRenew($eDelivery['pass']);
			PaymentLib::fillSettledByPasses(new \Collection([$eDelivery['pass']]));
			self::fillRanks(new \Collection([$eDelivery]));
		}

		return $eDelivery;

	}

	/**
	 * La livraison d'une vente d'abonnement, pour la commande de son client : l'abonnement mène à sa souscription, et le
	 * rang se compte sans les livraisons annulées, comme sur la carte de son espace client (`PassLib::fillNext()`), qui
	 * donne aussi ce qui reste à livrer. Un abonnement qui n'est pas celui du client de la vente ne se montre pas.
	 */
	public static function getForCustomerSale(\selling\Sale $eSale): Delivery {

		$eDelivery = self::getBySale($eSale);

		if($eDelivery->empty()) {
			return $eDelivery;
		}

		$ePass = PassLib::getById($eDelivery['pass']['id'], PassLib::getCustomerSelection());

		if($ePass->empty() or $ePass['customer']->is($eSale['customer']) === FALSE) {
			return new Delivery();
		}

		$eDelivery['pass'] = $ePass;

		self::fillRanks(new \Collection([$eDelivery]));
		PassLib::fillNext(new \Collection([$ePass['id'] => $ePass]));

		return $eDelivery;

	}

	public static function getBySale(\selling\Sale $eSale): Delivery {

		if($eSale->empty()) {
			return new Delivery();
		}

		return Delivery::model()
			->select(Delivery::getSelection())
			->whereStructure($eSale['structure'])
			->whereSale($eSale)
			->get();

	}

	/**
	 * Les livraisons d'une date, une par abonné et par livraison, avec ce que la liste de préparation lit : le client,
	 * l'offre et le contenu figé.
	 */
	public static function getByDate(\structure\Structure $eStructure, string $date): \Collection {

		// La vignette et l'unité du produit, pour ce qu'il faut préparer en tout
		$selectionPassProduct = PassProduct::getSelection();
		$selectionPassProduct['product'] = ['vignette', 'profile', 'unit' => \product\Unit::getSelection()];

		$cDelivery = Delivery::model()
			->select(Delivery::getSelection() + [
				'pass' => Pass::getSelection() + [
					// Dans l'ordre de `PassLib::getProducts()`, dont dépend la part de chaque produit (`getTotals()`)
					'cPassProduct' => PassProduct::model()
						->select($selectionPassProduct)
						->sort(['id' => SORT_ASC])
						->delegateCollection('pass', 'id')
				],
			])
			->whereStructure($eStructure)
			->whereDate($date)
			->whereStatus('!=', Delivery::CANCELED)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

		// La liste, la feuille et l'export disent le rang que le client lit sur sa commande
		self::fillRanks($cDelivery);

		return $cDelivery;

	}

	/**
	 * Les livraisons d'une date par client, pour la feuille de distribution et son export : le client vient une fois
	 * et repart avec tous ses abonnements du jour. Les clients sont rangés par `compareCustomer()`, et chacun garde ses
	 * livraisons dans l'ordre de `getByDate()`.
	 *
	 * @return \Collection<int, \Collection> Une collection de livraisons par client, indexée par client
	 */
	public static function groupByCustomer(\Collection $cDelivery): \Collection {

		$ccDelivery = new \Collection()->setDepth(2);

		foreach($cDelivery as $eDelivery) {

			$customerId = $eDelivery['pass']['customer']['id'];

			if($ccDelivery->offsetExists($customerId) === FALSE) {
				$ccDelivery[$customerId] = new \Collection();
			}

			$ccDelivery[$customerId][$eDelivery['id']] = $eDelivery;

		}

		$ccDelivery->sort(fn(\Collection $c1, \Collection $c2) => self::compareCustomer($c1->first()['pass']['customer'], $c2->first()['pass']['customer']));

		return $ccDelivery;

	}

	/**
	 * Les livraisons rangées par offre, pour les panneaux « Fermer la date » et « Créer les ventes » : par nom d'offre,
	 * puis, dans chaque offre, par client comme la feuille de distribution (`compareCustomer()`), puis par rang.
	 */
	public static function sortByOffer(\Collection $cDelivery): \Collection {

		return $cDelivery->sort(fn(Delivery $e1, Delivery $e2) => (
			[$e1['pass']['offer']['name'], $e1['pass']['offer']['id']] <=> [$e2['pass']['offer']['name'], $e2['pass']['offer']['id']]
				?: self::compareCustomer($e1['pass']['customer'], $e2['pass']['customer'])
				?: $e1['rank'] <=> $e2['rank']
		));

	}

	/**
	 * L'ordre des clients d'une date, celui de la liste des clients (`CustomerLib::getByStructure()`) : par nom de
	 * famille, celui d'un client qui n'en a pas étant son nom, puis par prénom, comparés comme le français les range
	 * (Éric avant Lucie).
	 */
	private static function compareCustomer(\selling\Customer $eCustomer1, \selling\Customer $eCustomer2): int {

		return \L::getCollator()->compare($eCustomer1['lastName'] ?? $eCustomer1['name'] ?? '', $eCustomer2['lastName'] ?? $eCustomer2['name'] ?? '')
			?: \L::getCollator()->compare($eCustomer1['firstName'] ?? '', $eCustomer2['firstName'] ?? '')
			?: $eCustomer1['id'] <=> $eCustomer2['id'];

	}

	/**
	 * Ce qu'il faut préparer en tout pour des livraisons, par produit : la première ligne d'abonnement du produit, qui
	 * porte son nom, sa vignette et son unité, et la somme des quantités.
	 *
	 * @return array<int, array{ePassProduct: PassProduct, total: float}>
	 */
	public static function getSummary(\Collection $cDelivery): array {

		$products = [];

		foreach($cDelivery as $eDelivery) {
			foreach($eDelivery['pass']['cPassProduct'] as $ePassProduct) {
				$key = $ePassProduct['product']['id'];
				$products[$key] ??= ['ePassProduct' => $ePassProduct, 'total' => 0.0];
				$products[$key]['total'] += $ePassProduct['number'];
			}
		}

		return $products;

	}

	/**
	 * Les prochaines dates qui gardent une livraison à faire ou à annuler, pour les tuiles de la console, avec ce que la
	 * liste de préparation de la date montre : `open` les livraisons à faire, `done` les livrées, et `closed` celles
	 * restées sur une date que leur offre a fermée, à annuler. La tuile reste tant que la date porte l'une ou l'autre
	 * (décidé le 2026-12-08) : sans elle, la livraison à annuler n'est dite que sous son offre.
	 *
	 * @return array<string, array{open: int, done: int, closed: int}>
	 */
	public static function getNextDates(\structure\Structure $eStructure, \Collection $cOffer, int $number = 4): array {

		$dates = [];

		foreach(self::getDates($eStructure, $cOffer, '>=', $number) as $eDelivery) {
			$dates[$eDelivery['date']] = [
				'open' => $eDelivery['open'],
				'done' => $eDelivery['lines'] - $eDelivery['planned'],
				'closed' => $eDelivery['planned'] - $eDelivery['open'],
			];
		}

		return $dates;

	}

	/**
	 * Les dates passées qui gardent une livraison à marquer ou à annuler, toutes : `open` celles à marquer, `closed`
	 * celles restées sur une date que leur offre a fermée. Comme une prochaine date, la date passée garde sa tuile tant
	 * qu'elle porte l'une ou l'autre (décidé le 2026-12-09).
	 *
	 * @return array<string, array{open: int, closed: int}>
	 */
	public static function getLateDates(\structure\Structure $eStructure, \Collection $cOffer): array {

		$dates = [];

		foreach(self::getDates($eStructure, $cOffer, '<', NULL) as $eDelivery) {
			$dates[$eDelivery['date']] = [
				'open' => $eDelivery['open'],
				'closed' => $eDelivery['planned'] - $eDelivery['open'],
			];
		}

		return $dates;

	}

	/**
	 * Les dates d'un côté d'aujourd'hui qui gardent une livraison à faire ou à annuler, en une requête : `lines` compte
	 * les livraisons non annulées de la date, que la liste de préparation montre, `planned` celles qui ne sont pas
	 * livrées, et `open` celles qui restent à faire. Une livraison restée sur une date que son offre a fermée n'est pas à faire ce jour-là,
	 * mais à annuler (`PassLib::fillNextClosed()`) : elle est une ligne de la liste sans être à faire.
	 */
	private static function getDates(\structure\Structure $eStructure, \Collection $cOffer, string $side, ?int $number): \Collection {

		$planned = 'm1.status = '.Delivery::model()->format(Delivery::PLANNED);
		$open = $planned;

		foreach($cOffer as $eOffer) {

			$closedDates = $eOffer->getClosedDates();

			if($closedDates !== []) {
				$open .= ' AND NOT (m1.pass IN '.new PassModel()->select('id')->whereOffer($eOffer)->getSql().' AND m1.date IN ('.implode(', ', array_map(fn(string $date) => Delivery::model()->format($date), $closedDates)).'))';
			}

		}

		return Delivery::model()
			->select([
				'date',
				'lines' => new \Sql('COUNT(*)', 'int'),
				'planned' => new \Sql('SUM('.$planned.')', 'int'),
				'open' => new \Sql('SUM('.$open.')', 'int'),
			])
			->whereStructure($eStructure)
			->whereStatus('!=', Delivery::CANCELED)
			->whereDate($side, \Clock::date())
			->group('date')
			->having('planned > 0')
			->sort(['date' => SORT_ASC])
			->getCollection(0, $number);

	}

	/**
	 * L'état de chaque jour du calendrier d'un abonné, par date `Y-m-d` et dans l'ordre : `done` livrée, `late` à faire
	 * avant aujourd'hui, `next` celle du jour ou la prochaine, `replacement` une autre date qui en remplace une autre,
	 * `planned` les autres à venir, `moved` la date qu'une livraison décalée a quittée. Deux livraisons le même jour : celle
	 * qui attend l'emporte.
	 */
	public static function getCalendar(\Collection $cDelivery): array {

		$today = \Clock::date();
		$next = NULL;
		$states = [];

		foreach($cDelivery as $eDelivery) {

			if($eDelivery['date'] === NULL) {
				continue;
			}

			if(
				$eDelivery['status'] === Delivery::PLANNED and
				$eDelivery['date'] >= $today and
				($next === NULL or $eDelivery['date'] < $next)
			) {
				$next = $eDelivery['date'];
			}

		}

		foreach($cDelivery as $eDelivery) {

			if($eDelivery['date'] === NULL) {
				continue;
			}

			$moved = ($eDelivery['dateInitial'] !== NULL and $eDelivery['dateInitial'] !== $eDelivery['date']);

			if($moved) {
				$states[$eDelivery['dateInitial']] ??= 'moved';
			}

			// Une date de remplacement en retard ou prochaine se montre comme telle : ce qui reste à faire passe avant
			if($eDelivery['status'] === Delivery::DONE) {
				$state = 'done';
			} else if(self::isLate($eDelivery['date'])) {
				$state = 'late';
			} else if($eDelivery['date'] === $next) {
				$state = 'next';
			} else if($moved) {
				$state = 'replacement';
			} else {
				$state = 'planned';
			}

			if(
				isset($states[$eDelivery['date']]) === FALSE or
				in_array($states[$eDelivery['date']], ['done', 'moved'], TRUE)
			) {
				$states[$eDelivery['date']] = $state;
			}

		}

		ksort($states);

		return $states;

	}

	/**
	 * Les dates qu'une livraison peut prendre, jamais avant aujourd'hui ni fermées : une date de la liste de l'offre,
	 * deux livraisons le même jour comprises ; sur un rythme, une date que l'abonné n'a pas encore, jusqu'à quatre
	 * écarts après la fin de sa suite.
	 */
	public static function getMoveDates(Delivery $e): array {

		$e->expects(['date', 'pass' => ['offer', 'startAt']]);

		$eOffer = $e['pass']['offer'];

		if($eOffer->isCount()) {
			return [];
		}

		// Jamais avant la première livraison de l'abonné, ni dans le passé
		$from = max(\Clock::date(), $e['pass']['startAt']);

		if($eOffer->isList()) {
			return OfferLib::filterOpen($eOffer, array_filter($eOffer['dates'], fn(string $date) => $date >= $from and $date !== $e['date']));
		}

		$taken = self::getTakenDates(new \Collection([$e['pass']]))[$e['pass']['id']] ?? [];

		$end = max($taken);
		$gap = ($eOffer['frequency'] === Offer::M1) ? 31 : 7 * (int)substr($eOffer['frequency'], 1);
		$limit = date('Y-m-d', strtotime($end.' + '.($gap * 4).' days'));

		// Le rythme se compte depuis la première livraison de l'abonné, jamais depuis aujourd'hui : une quinzaine ou un
		// mois partis d'aujourd'hui tomberaient hors de sa suite
		$number = intdiv((int)new \DateTimeImmutable($e['pass']['startAt'])->diff(new \DateTimeImmutable($limit))->days, $gap) + 2;

		return array_values(array_filter(
			OfferLib::filterOpen($eOffer, OfferLib::getRhythmDates($eOffer, $e['pass']['startAt'], $number)),
			fn(string $date) => $date >= $from and $date <= $limit and in_array($date, $taken, TRUE) === FALSE
		));

	}

	/**
	 * Les dates où chaque abonnement de `$cPass` a une livraison, en une lecture.
	 *
	 * @return array<int, string[]>
	 */
	public static function getTakenDates(\Collection $cPass): array {

		if($cPass->empty()) {
			return [];
		}

		$cDelivery = Delivery::model()
			->select(['pass', 'date'])
			->wherePass('IN', $cPass)
			->whereStatus('!=', Delivery::CANCELED)
			->whereDate('!=', NULL)
			->getCollection();

		$taken = [];

		foreach($cDelivery as $eDelivery) {
			$taken[$eDelivery['pass']['id']][] = $eDelivery['date'];
		}

		return $taken;

	}

	/**
	 * La date où passe une livraison de la date fermée `$dateClosed`, jamais avant aujourd'hui ni fermée
	 * (`OfferLib::getTargetFrom()`). Sur une liste, celle de `OfferLib::getListTarget()`, que lit aussi
	 * `OfferLib::getClosable()` ; sur un rythme, une date de la suite de l'abonné absente de `$taken`, les dates où il
	 * a déjà une livraison (`getTakenDates()`). NULL quand aucune date ne suit.
	 */
	public static function getTarget(Delivery $e, string $dateClosed, array $taken): ?string {

		$e->expects(['pass' => ['offer', 'startAt']]);

		$eOffer = $e['pass']['offer'];

		if($eOffer->isList()) {
			return OfferLib::getListTarget($eOffer, $dateClosed);
		}

		$from = OfferLib::getTargetFrom($dateClosed);

		// Assez de dates de la suite pour dépasser `$from`, les dates prises et les dates fermées : un mois compte au moins 28 jours
		$gap = ($eOffer['frequency'] === Offer::M1) ? 28 : 7 * (int)substr($eOffer['frequency'], 1);
		$number = intdiv((int)new \DateTimeImmutable($e['pass']['startAt'])->diff(new \DateTimeImmutable($from))->days, $gap) + count($taken) + count($eOffer->getClosedDates()) + 2;

		$dates = array_filter(
			OfferLib::filterOpen($eOffer, OfferLib::getRhythmDates($eOffer, $e['pass']['startAt'], $number)),
			fn(string $date) => $date >= $from and in_array($date, $taken, TRUE) === FALSE
		);

		return array_values($dates)[0] ?? NULL;

	}

	/**
	 * Ce que la fermeture de `$date` ferait aux livraisons des offres `$cOffer` : parmi `$cDelivery`, les livraisons de
	 * la date (`getByDate()`), celles des offres, livrées comprises, dans l'ordre du panneau, chacune à reporter avec sa
	 * date d'arrivée `dateTarget` et `taken`, vrai quand l'abonné y a déjà une livraison. Comme `closeDate()`, la
	 * livraison d'un abonnement résilié ne se reporte pas (`Delivery::acceptMove()`).
	 */
	public static function getCloseReport(\Collection $cDeliveryDate, \Collection $cOffer, string $date): \Collection {

		$cDelivery = self::sortByOffer($cDeliveryDate->find(fn(Delivery $e) => $cOffer->offsetExists($e['pass']['offer']['id'])));

		$taken = self::getTakenDates($cDelivery->find(fn(Delivery $e) => $e->acceptMove())->getColumnCollection('pass'));

		foreach($cDelivery as $eDelivery) {

			if($eDelivery->acceptMove() === FALSE) {
				continue;
			}

			$takenPass = $taken[$eDelivery['pass']['id']] ?? [];

			$eDelivery['dateTarget'] = self::getTarget($eDelivery, $date, $takenPass);
			$eDelivery['taken'] = (
				$eDelivery['dateTarget'] !== NULL and
				in_array($eDelivery['dateTarget'], $takenPass, TRUE)
			);

		}

		return $cDelivery;

	}

	/**
	 * Les dates où sont les livraisons à faire qu'a reportées la fermeture de `$date`, par offre, pour la confirmation
	 * de « Rouvrir ». Celles d'un abonnement résilié depuis ne reviennent pas (`reopenDate()`).
	 *
	 * @return array<int, string[]>
	 */
	public static function getReopenDates(\structure\Structure $eStructure, \Collection $cOffer, string $date): array {

		if($cOffer->empty()) {
			return [];
		}

		$cDelivery = Delivery::model()
			->select([
				'date',
				'offer' => new \Sql('m2.offer', 'int'),
			])
			->join(Pass::model(), 'm1.pass = m2.id')
			->where('m1.structure', $eStructure)
			->where('m1.dateClosed', $date)
			->where('m1.status', Delivery::PLANNED)
			->where('m2.offer', 'IN', $cOffer)
			->where('m2.canceledAt IS NULL')
			->getCollection();

		$dates = [];

		foreach($cOffer as $eOffer) {
			$dates[$eOffer['id']] = [];
		}

		foreach($cDelivery as $eDelivery) {
			$dates[$eDelivery['offer']][] = $eDelivery['date'];
		}

		return $dates;

	}

	/**
	 * Les lignes de la vente d'une livraison, une par produit du contenu figé, à la part de chaque produit dans le prix
	 * de la livraison (`getShares()`). Le TTC des N ventes refait celui de la souscription, produit par produit ; le
	 * HT, que chaque vente arrondit, peut s'en écarter d'un centime.
	 */
	public static function buildSale(Delivery $e, string $preparationStatus, string $date): \selling\Sale {

		$e->expects(['position', 'pass' => ['structure', 'customer', 'price', 'deliveries']]);

		$ePass = $e['pass'];
		$eStructure = \structure\StructureLib::getById($ePass['structure']['id']);

		$cPassProduct = PassLib::getProducts($ePass);
		$totals = PassLib::getTotals($ePass, $cPassProduct);

		$eSale = new \selling\Sale([
			'structure' => $eStructure,
			'customer' => $ePass['customer'],
			'profile' => \selling\Sale::PASS,
		]);

		$fw = new \FailWatch();

		$eSale->build(\selling\SaleLib::getPropertiesCreate()($eSale), [
			'customer' => $ePass['customer']['id'],
			'deliveredAt' => $date,
			'preparationStatus' => $preparationStatus,
		], new \PropertyList('create'));

		$fw->validate();

		// Le prix vient de la souscription, que la remise du client ne touche pas (`PassLib::buildSale()`)
		$eSale['discountPercent'] = 0;

		$eSale['cItemCreate'] = new \Collection();

		$shares = self::getShares($e, $totals);

		foreach(array_values($cPassProduct->getArrayCopy()) as $position => $ePassProduct) {

			$price = $shares[$position];

			$eSale['cItemCreate'][] = new \selling\Item([
				'sale' => $eSale,
				'structure' => $eStructure,
				'name' => $ePassProduct['name'],
				'product' => $ePassProduct['product'],
				'price' => $price,
				'unitPrice' => round($price / $ePassProduct['number'], 4),
				'unitPriceInitial' => NULL,
				'number' => $ePassProduct['number'],
				'vatRate' => $ePassProduct['vatRate'],
				'locked' => \selling\Item::UNIT_PRICE,
				'packaging' => NULL,
			]);

		}

		return $eSale;

	}

	/**
	 * Le prix des `$number` premières livraisons de l'abonnement : la part d'une livraison est le prix divisé par le nombre
	 * de livraisons, au centime inférieur, et la dernière prend le reste. La part d'une livraison se lit par sa position
	 * (`getCumulatedByPositions()`), qui part de ces cumuls.
	 */
	public static function getCumulated(Pass $ePass, int $number): float {

		$ePass->expects(['price', 'deliveries']);

		$price = $ePass['price'];
		$deliveries = $ePass['deliveries'];

		if($number >= $deliveries) {
			return $price;
		}

		$each = floor(round($price * 100 / $deliveries, 6)) / 100;

		return round($each * max(0, $number), 2);

	}

	/**
	 * Le prix des livraisons de l'abonnement aux positions données : la somme de leurs parts, chacune ce que
	 * `getCumulated()` ajoute à sa position, la dernière prenant le reste. C'est la seule lecture de la part d'une
	 * livraison : la vente d'une livraison (`getShares()`) et la clôture (`getSharesAt()`) en partent, et sur une offre
	 * réglée par la cagnotte le débit (`PassLib::debitWallet()`), les paliers (`PaymentLib::getStepsByPass()`) et ce qui
	 * reste dû aussi. Une livraison annulée entre deux autres ne décale donc la part d'aucune, et les positions de 1 à n
	 * font `getCumulated(n)`.
	 *
	 * @param list<int> $positions
	 */
	public static function getCumulatedByPositions(Pass $ePass, array $positions): float {

		$amount = 0.0;

		foreach($positions as $position) {
			$amount += self::getCumulated($ePass, $position) - self::getCumulated($ePass, $position - 1);
		}

		return round($amount, 2);

	}

	/**
	 * La part de chaque produit dans la vente d'une livraison, dans l'ordre de `$totals` (`PassLib::getTotals()`). Le
	 * prix de la livraison est arrondi une seule fois, depuis celui de l'abonnement : le prix divisé par le nombre de
	 * livraisons au centime inférieur, comme une échéance (`PaymentLib::build()`), la dernière livraison prenant le
	 * reste. 60 € en 6 livraisons font 10 € chacune, quel que soit le nombre de produits.
	 *
	 * Dans une livraison, les centimes se répartissent entre produits au plus fort reste. Ce qui revient à chaque produit
	 * est ce qui le sépare encore de son prorata au cumul des livraisons jusqu'à elle, ramené à zéro quand un arrondi
	 * d'avant l'a dépassé, les autres réduits d'autant au prorata. Chacun prend le centime inférieur, et les centimes qui
	 * restent vont aux plus forts restes, au premier produit à égalité. Aucune part n'est négative, la livraison fait son
	 * prix au centime, et à la dernière livraison chaque produit reçoit exactement ce qui lui manque : les N ventes
	 * refont la souscription produit par produit, donc taux par taux, quelles que soient les livraisons qu'un avoir
	 * rend (`PassLib::refund()`). Les parts d'une livraison dépendent de celles d'avant, recalculées depuis la première.
	 */
	public static function getShares(Delivery $e, array $totals): array {

		$e->expects(['position', 'pass' => ['price', 'deliveries']]);

		$price = $e['pass']['price'];

		$getCumulated = fn(int $number) => self::getCumulated($e['pass'], $number);

		$totals = array_values($totals);

		// En centimes, ce que chaque produit a reçu des livraisons déjà réparties
		$received = array_fill(0, count($totals), 0);

		for($position = 1; $position <= $e['position']; $position++) {

			$cumulated = $getCumulated($position);
			$amount = (int)round(self::getCumulatedByPositions($e['pass'], [$position]) * 100);

			$quotas = [];

			foreach($totals as $index => $total) {
				$quotas[$index] = ($price > 0.0) ? max(0.0, round($total * $cumulated * 100 / $price, 6) - $received[$index]) : 0.0;
			}

			$sum = array_sum($quotas);

			$cents = [];
			$remainders = [];

			foreach($quotas as $index => $quota) {

				$quota = ($sum > 0.0) ? round($quota * $amount / $sum, 6) : 0.0;

				$cents[$index] = (int)floor($quota);
				$remainders[$index] = round($quota - $cents[$index], 6);

			}

			// Le tri est stable : à égalité de reste, le premier produit passe avant
			arsort($remainders);

			foreach(array_slice(array_keys($remainders), 0, $amount - array_sum($cents)) as $index) {
				$cents[$index]++;
			}

			foreach($cents as $index => $cent) {
				$received[$index] += $cent;
			}

		}

		return array_map(fn(int $cent) => round($cent / 100, 2), $cents);

	}

	/**
	 * La part de chaque produit qu'une livraison rend quand elle est annulée (`PassLib::refund()`), dans l'ordre de
	 * `$totals` : celle que porte déjà sa vente, née de « Créer les ventes », quand elle en a une, et sinon celle de
	 * `getShares()`. Une vente créée avant que le prix d'une livraison soit arrondi une seule fois garde ainsi son
	 * partage, dont aucune route de la vente ne change les lignes (`\selling\Item::acceptWrite()`).
	 */
	public static function getSharesSold(Delivery $e, array $totals): array {

		$e->expects(['sale']);

		$prices = $e['sale']->notEmpty() ?
			\selling\Item::model()
				->select(['price'])
				->whereSale($e['sale'])
				->sort(['id' => SORT_ASC])
				->getColumn('price') :
			[];

		return self::getSharesFromPrices($e, $totals, $prices);

	}

	// Les prix des lignes de la vente de la livraison quand il y en a une par produit, sinon les parts de `getShares()`.
	private static function getSharesFromPrices(Delivery $e, array $totals, array $prices): array {

		if($prices !== [] and count($prices) === count($totals)) {
			return array_map(fn($price) => (float)$price, array_values($prices));
		}

		return self::getShares($e, $totals);

	}

	/**
	 * Ce que valent à une date les livraisons faites et celles qui restent de chaque abonnement de la structure, mesuré
	 * par les parts de chaque livraison (`getSharesSold()`) : les lignes de sa vente quand elle en a une, sinon
	 * `getShares()`. La clôture en tire la part livrée et la part qui reste de la souscription, à l'engagement comme en
	 * trésorerie, sans le prorata du nombre de livraisons, que les parts arrondies d'un prix non divisible démentent.
	 *
	 * Une livraison est livrée comme dans `getDelivered()` : faite, à une date au plus tard le `$date`. Toute autre
	 * livraison reste, décalée ou non, sauf celle qui est annulée par un avoir facturé au plus tard le `$date`, dont
	 * la part est rendue au client, comme dans `getCanceled()`. Une livraison annulée sans avoir, ou par un avoir
	 * facturé après le `$date`, reste donc.
	 *
	 * Le hors taxe se tire des parts TTC de chaque taux, l'abonné étant un particulier dont la vente est toutes taxes
	 * comprises (étape `private` du client, `Pass.e.php`), au taux sous lequel la vente de souscription porte chaque
	 * produit (`PassLib::getProductVatRates()`), arrondi une fois par taux comme la ligne de ce taux dans la
	 * vente de souscription (`PassLib::buildSale()`). Le livré et le restant, arrondis chacun de leur côté, ne refont
	 * donc pas la vente au centime : 3,59 € et 3,58 € de courgettes pour une ligne de 7,18 €. La clôture lit l'une des
	 * deux parts et tient l'autre pour le complément du produit comptabilisé, jamais leur somme. Trois requêtes, quel que
	 * soit le nombre d'abonnements.
	 *
	 * @param list<int> $passIds
	 * @return array<int, array{deliveredTtc: float, delivered: array<string, float>, remaining: array<string, float>}>
	 *   Sous l'identifiant de l'abonnement, le TTC livré et le hors taxe livré et restant sous chaque taux, un taux
	 *   n'étant dans `remaining` que si une livraison qui reste le porte. Un abonnement sans livraison lue est absent.
	 */
	public static function getSharesAt(\structure\Structure $eStructure, array $passIds, string $date): array {

		if($passIds === []) {
			return [];
		}

		$cDelivery = Delivery::model()
			->select([
				'id', 'pass', 'position', 'date', 'status', 'sale',
				'passPrice' => new \Sql('m2.price', 'float'),
				'passDeliveries' => new \Sql('m2.deliveries', 'int'),
				'passHasVat' => new \Sql('m3.hasVat', 'bool'),
			])
			->join(Pass::model(), 'm2.id = m1.pass')
			->join(\selling\Sale::model(), 'm3.id = m2.sale')
			->where('m1.structure', $eStructure)
			->where('m1.pass', 'IN', $passIds)
			->or(
				fn() => $this->where('m1.status', '!=', Delivery::CANCELED),
				fn() => $this->where('m1.creditNote', NULL),
				fn() => $this->where('m1.creditNote', 'NOT IN', new \selling\SaleModel()
					->select('id')
					->whereStructure($eStructure)
					->whereInvoice('IN', new \selling\InvoiceModel()
						->select('id')
						->whereStructure($eStructure)
						->whereDate('<=', $date)
						->getSql('t'))
					->getSql()),
			)
			->getCollection();

		if($cDelivery->empty()) {
			return [];
		}

		$products = [];

		foreach(PassProduct::model()
			->select(['pass', 'unitPrice', 'number', 'vatRate'])
			->whereStructure($eStructure)
			->wherePass('IN', $passIds)
			->sort(['id' => SORT_ASC])
			->getCollection() as $ePassProduct) {
			$products[$ePassProduct['pass']['id']][] = $ePassProduct;
		}

		$saleIds = [];

		foreach($cDelivery as $eDelivery) {
			if($eDelivery['sale']->notEmpty()) {
				$saleIds[] = $eDelivery['sale']['id'];
			}
		}

		$prices = [];

		if($saleIds !== []) {

			foreach(\selling\Item::model()
				->select(['sale', 'price'])
				->whereStructure($eStructure)
				->whereSale('IN', $saleIds)
				->sort(['id' => SORT_ASC])
				->getCollection() as $eItem) {
				$prices[$eItem['sale']['id']][] = $eItem['price'];
			}

		}

		$sharesTtc = [];

		foreach($cDelivery as $eDelivery) {

			$passId = $eDelivery['pass']['id'];
			$cPassProduct = new \Collection($products[$passId] ?? []);

			$eDelivery['pass'] = new Pass([
				'id' => $passId,
				'price' => $eDelivery['passPrice'],
				'deliveries' => $eDelivery['passDeliveries'],
			]);

			$totals = PassLib::getTotals($eDelivery['pass'], $cPassProduct);
			$vatRates = PassLib::getProductVatRates($eDelivery['passHasVat'], $cPassProduct);

			$shares = self::getSharesFromPrices($eDelivery, $totals, $eDelivery['sale']->notEmpty() ? ($prices[$eDelivery['sale']['id']] ?? []) : []);

			$isDelivered = ($eDelivery['status'] === Delivery::DONE and $eDelivery['date'] !== NULL and $eDelivery['date'] <= $date);
			$part = $isDelivered ? 'delivered' : 'remaining';

			$sharesTtc[$passId] ??= ['delivered' => [], 'remaining' => []];

			foreach(array_values($shares) as $position => $share) {
				$rate = (string)$vatRates[$position];
				$sharesTtc[$passId][$part][$rate] = ($sharesTtc[$passId][$part][$rate] ?? 0.0) + $share;
			}

		}

		$sharesAt = [];

		foreach($sharesTtc as $passId => $parts) {

			$sharesAt[$passId] = ['deliveredTtc' => round(array_sum($parts['delivered']), 2)];

			foreach(['delivered', 'remaining'] as $part) {

				$sharesAt[$passId][$part] = [];

				foreach($parts[$part] as $rate => $ttc) {
					$sharesAt[$passId][$part][(string)$rate] = \util\AmountUi::fromIncluding(round($ttc, 2), (float)$rate);
				}

			}

		}

		return $sharesAt;

	}

	// Le montant de la vente de chaque livraison, `amount`, pour le panneau « Créer les ventes ».
	public static function fillAmounts(\Collection $cDelivery): void {

		foreach($cDelivery as $eDelivery) {

			$ePass = $eDelivery['pass'];
			$totals = PassLib::getTotals($ePass, $ePass['cPassProduct']);

			$eDelivery['amount'] = round(array_sum(self::getSharesSold($eDelivery, $totals)), 2);

		}

	}

	// Ce que l'avoir d'une livraison annulée rend au client (`PassLib::refund()`)
	public static function getAmount(Delivery $e): float {

		$e->expects(['pass']);

		self::fillRefunds(new \Collection([$e]));

		return $e['amount'];

	}

	// Ce que l'avoir de chaque livraison rendrait si elle était annulée, `amount`, pour le panneau « Annuler une livraison ».
	public static function fillRefunds(\Collection $cDelivery): void {

		$gaps = [];

		foreach($cDelivery as $eDelivery) {

			$ePass = $eDelivery['pass'];
			$gaps[$ePass['id']] ??= PassLib::getRefundGap($ePass);

			$eDelivery['amount'] = round(array_sum(PassLib::getRefundRates($ePass, new \Collection([$eDelivery]), $gaps[$ePass['id']])), 2);

		}

	}

	// L'offre relue sous son verrou, avec ses dates fermées.
	private static function lockOffer(Offer $e): Offer {

		return Offer::model()
			->select(Offer::getSelection())
			->whereId($e)
			->getForUpdate();

	}

	// La livraison relue sous le verrou de son abonnement, que l'appelant a pris.
	private static function lock(Delivery $e): Delivery {

		Pass::model()
			->select('id')
			->whereId($e['pass'])
			->getForUpdate();

		return Delivery::model()
			->select(Delivery::getSelection() + [
				'pass' => Pass::getSelection(),
			])
			->whereId($e)
			->getForUpdate();

	}

	/**
	 * La livraison relue sous les verrous de « Marquer livrée » : la fiche du client avant l'abonnement, l'ordre du
	 * crédit de la cagnotte, que le débit de la part reprend (`\payment\WalletLib::create()`, `PassLib::debitWallet()`).
	 */
	private static function lockDone(Delivery $e): Delivery {

		if($e['pass']['offer']->isWallet()) {

			\selling\Customer::model()
				->select('id')
				->whereId($e['pass']['customer'])
				->getForUpdate();

		}

		return self::lock($e);

	}

	private static function lockSale(\selling\Sale $eSale): \selling\Sale {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($eSale)
			->getForUpdate();

	}

	/**
	 * « Marquer livrée ». La vente de la livraison passe à Livré, ou naît livrée quand « Créer les ventes » ne l'a pas
	 * faite. Un nombre de livraisons prend la date du jour. Sur une offre réglée par la cagnotte, la part des
	 * livraisons faites se débite (`PassLib::debitWallet()`). Rend FALSE quand la livraison n'est plus à faire.
	 */
	public static function done(Delivery $e): bool {

		$e->expects(['pass' => ['offer']]);

		$date = $e['pass']['offer']->isCount() ? \Clock::date() : $e['date'];

		// La vente se construit avant la transaction : un refus de son `build()` lève avant toute écriture
		$eSaleNew = $e['sale']->empty() ? self::buildSale($e, \selling\Sale::DELIVERED, $date) : new \selling\Sale();

		$isWallet = $e['pass']['offer']->isWallet();

		Pass::model()->beginTransaction();

			$eDelivery = self::lockDone($e);

			if($eDelivery->acceptDone() === FALSE) {
				Pass::model()->commit();
				return FALSE;
			}

			// « Créer les ventes » a pu faire naître la vente entre la lecture et le verrou : la livraison passe alors par
			// elle, et celle construite avant le verrou ne s'écrit pas
			if($eDelivery['sale']->empty()) {

				\selling\SaleLib::create($eSaleNew);
				$eDelivery['sale'] = $eSaleNew;

			} else {

				$eSale = self::lockSale($eDelivery['sale']);

				if($eSale['deliveredAt'] !== $date) {
					$eSale['deliveredAt'] = $date;
					\selling\SaleLib::update($eSale, ['deliveredAt']);
				}

				\selling\SaleLib::updatePreparationStatus($eSale, \selling\Sale::DELIVERED);

			}

			$eDelivery->merge([
				'date' => $date,
				'status' => Delivery::DONE,
				'doneAt' => new \Sql('NOW()'),
				'doneBy' => \user\ConnectionLib::getOnline(),
			]);

			Delivery::model()
				->select(['date', 'status', 'doneAt', 'doneBy', 'sale'])
				->update($eDelivery);

			PassLib::updateStatus($eDelivery['pass']);

			if($isWallet) {
				PassLib::debitWallet($eDelivery['pass']);
			}

		Pass::model()->commit();

		return TRUE;

	}

	/**
	 * « Marquer livrée » rejouable : TRUE quand la livraison est faite à la sortie, par ce geste ou avant lui. Un second
	 * toucher, une fiche ouverte dans deux onglets ou une réponse perdue puis rejouée retrouvent la livraison faite et
	 * n'écrivent rien. Quand `done()` refuse, `$e` reçoit l'état relu après lui : l'appelant choisit son refus sur cet
	 * état, et une livraison annulée ou faite par un autre geste entre la lecture et le verrou ne se dit pas comme celle
	 * qu'il avait lue. Une annulée ne passe pas par `done()`, dont la vente se construirait pour rien : rien ne la rend
	 * de nouveau à livrer (`undo()` part d'une faite).
	 */
	public static function doneOnce(Delivery $e): bool {

		$e->expects(['status']);

		if($e['status'] === Delivery::DONE) {
			return TRUE;
		}

		if($e['status'] === Delivery::CANCELED) {
			return FALSE;
		}

		if(self::done($e)) {
			return TRUE;
		}

		$eDelivery = Delivery::model()
			->select(['status', 'date', 'sale'])
			->whereId($e)
			->get();

		$e->merge($eDelivery->extracts(['status', 'date', 'sale']));

		return ($e['status'] === Delivery::DONE);

	}

	/**
	 * « Annuler la livraison » : l'avoir de sa part, daté du jour (`PassLib::refund()`), puis la livraison annulée, sa
	 * vente avec elle. Sans avoir sur un abonnement réglé par la cagnotte, qui récupère ce qu'elle a réglé au-delà des
	 * livraisons faites (`PassLib::refundWallet()`). Rend FALSE quand la livraison n'est plus à annuler.
	 */
	public static function cancel(Delivery $e): bool {

		$e->expects(['pass']);

		// Le mode se lit sans verrou, il ne change plus une fois l'offre souscrite
		$ePassWallet = Pass::model()
			->select(['customer', 'offer' => ['paymentMode']])
			->whereId($e['pass'])
			->get();

		Pass::model()->beginTransaction();

			// La fiche avant l'abonnement, l'ordre du débit (`done()`) : le recrédit d'une livraison remise à livrer l'écrit
			if($ePassWallet['offer']->isWallet()) {

				\selling\Customer::model()
					->select('id')
					->whereId($ePassWallet['customer'])
					->getForUpdate();

			}

			$eDelivery = self::lock($e);

			if($eDelivery->acceptCancel() === FALSE) {
				Pass::model()->commit();
				return FALSE;
			}

			$eSale = self::lockSale($eDelivery['pass']['sale']);

			// Réglée par la cagnotte, la livraison n'a rien coûté avant d'être faite : ni avoir ni échéance, et elle sort
			// seulement du décompte des parts, comme à la résiliation (`PassLib::cancel()`)
			$isWallet = $eDelivery['pass']['offer']->isWallet();

			if($isWallet) {
				$eSaleCreditNote = new \selling\Sale();
			} else {
				$eSaleCreditNote = PassLib::refund($eDelivery['pass'], new \Collection([$eDelivery]), \Clock::date());
			}

			self::cancelPlanned($eDelivery, $eSaleCreditNote);

			// Plus rien à faire et rien de fait : l'abonnement est résilié, comme à la résiliation, et non terminé. Résilié
			// à une livraison à venir, il garde la date de sa résiliation
			$taken = Delivery::model()
				->wherePass($eDelivery['pass'])
				->whereStatus('IN', [Delivery::PLANNED, Delivery::DONE])
				->exists();

			if(
				$taken === FALSE and
				$eDelivery['pass']['canceledAt'] === NULL
			) {
				PassLib::updateCanceled($eDelivery['pass']);
			}

			PassLib::updateStatus($eDelivery['pass']);

			// L'argent suit la résiliation : en cagnotte, la souscription qui n'a rien vendu s'annule ; sinon, sa facture
			// finale reste, corrigée par l'avoir de la livraison
			if($isWallet) {

				if($taken === FALSE) {
					\selling\SaleLib::updatePreparationStatus($eSale, \selling\Sale::CANCELED);
				}

			} else {

				$eSaleDue = \selling\Sale::model()
					->select(['id', 'invoice', 'priceIncludingVat'])
					->whereId($eDelivery['pass']['sale'])
					->get();

				PaymentLib::truncate($eDelivery['pass'], PaymentLib::getDue($eDelivery['pass'], $eSaleDue));

			}

			// En cagnotte, ce qu'elle a réglé au-delà des livraisons faites revient (`PassLib::refundWallet()`), après
			// l'annulation de la vente, qui réécrirait l'état de règlement lu avant le recrédit
			if($isWallet) {
				PassLib::refundWallet($eDelivery['pass']);
			}

		Pass::model()->commit();

		return TRUE;

	}

	/**
	 * Une livraison à faire annulée avec l'avoir qui rend sa part, vide quand la résiliation rend des acomptes
	 * (`PassLib::cancel()`). Sa vente, née de « Créer les ventes », est annulée avec elle. Sous le verrou de l'abonnement.
	 */
	public static function cancelPlanned(Delivery $e, \selling\Sale $eSaleCreditNote): void {

		$e->merge([
			'status' => Delivery::CANCELED,
			'creditNote' => $eSaleCreditNote,
		]);

		Delivery::model()
			->select(['status', 'creditNote'])
			->update($e);

		if($e['sale']->notEmpty()) {
			\selling\SaleLib::updatePreparationStatus(self::lockSale($e['sale']), \selling\Sale::CANCELED);
		}

	}

	/**
	 * « Remettre à livrer ». La vente revient à Confirmé et garde ses lignes ; un nombre de livraisons perd sa date,
	 * que la prochaine « Marquer livrée » reposera. En cagnotte, la part de la livraison revient à la cagnotte.
	 */
	public static function undo(Delivery $e): bool {

		$e->expects(['pass' => ['offer']]);

		Pass::model()->beginTransaction();

			// Le verrou de l'offre d'abord, celui que prend la souscription (`PassLib::subscribe()`) : le carnet suivant
			// pris entre-temps se voit dans `renewed`
			$eOffer = self::lockOffer($e['pass']['offer']);

			// Puis la fiche, dans l'ordre de la souscription : la cagnotte que lit `Delivery::acceptUndoWallet()` ne se
			// désactive pas entre-temps (`\payment\WalletLib::disable()`). Elle se lit par cette lecture verrouillante : une
			// lecture simple rendrait l'instantané ouvert avant l'attente du verrou.
			$eCustomerLocked = $eOffer->isWallet() ? \selling\Customer::model()
				->select(['id', 'wallet'])
				->whereId($e['pass']['customer'])
				->getForUpdate() : new \selling\Customer();

			$eDelivery = self::lock($e);

			PassLib::fillRenew($eDelivery['pass']);

			// La page dit le refus d'après la cagnotte relue
			if($eCustomerLocked->notEmpty()) {
				$eDelivery['pass']['customer']['wallet'] = $eCustomerLocked['wallet'];
				$e['pass']['customer']['wallet'] = $eCustomerLocked['wallet'];
			}

			if($eDelivery->acceptUndo() === FALSE) {
				Pass::model()->commit();
				return FALSE;
			}

			if($eDelivery['sale']->notEmpty()) {
				\selling\SaleLib::updatePreparationStatus(self::lockSale($eDelivery['sale']), \selling\Sale::CONFIRMED);
			}

			$eDelivery->merge([
				'date' => $eDelivery['pass']['offer']->isCount() ? NULL : $eDelivery['date'],
				'status' => Delivery::PLANNED,
				'doneAt' => NULL,
				'doneBy' => new \user\User(),
			]);

			Delivery::model()
				->select(['date', 'status', 'doneAt', 'doneBy'])
				->update($eDelivery);

			PassLib::updateStatus($eDelivery['pass'], undo: TRUE);

			// En cagnotte, la part de la livraison revient tout de suite, et `done()` la redébite quand la livraison est
			// refaite : le réglé reste égal aux parts des livraisons faites
			if($eOffer->isWallet()) {
				PassLib::refundWallet($eDelivery['pass']);
			}

		Pass::model()->commit();

		return TRUE;

	}

	/**
	 * « Décaler une livraison ». La date d'origine reste dans `dateInitial`, et la vente suit sa livraison tant
	 * qu'elle n'est pas livrée. Une livraison qu'une fermeture avait reportée ne revient plus quand on rouvre la date :
	 * on l'a placée soi-même. Rend FALSE quand la livraison n'est plus à faire ou que la date a été fermée entre-temps.
	 */
	public static function move(Delivery $e): bool {

		$e->expects(['date', 'pass' => ['offer']]);

		Pass::model()->beginTransaction();

			$eOffer = self::lockOffer($e['pass']['offer']);
			$eDelivery = self::lock($e);

			if(
				$eDelivery->acceptMove() === FALSE or
				$eOffer->isClosedDate($e['date'])
			) {
				Pass::model()->commit();
				return FALSE;
			}

			self::moveLocked($eDelivery, $e['date'], NULL);

		Pass::model()->commit();

		return TRUE;

	}

	/**
	 * Corriger la date d'une livraison faite, quand « Marquer livrée » ne l'a pas datée du jour de la remise. Sa vente
	 * prend la même date. L'ancienne date et la nouvelle se relisent sous le verrou : ni l'une ni l'autre dans un
	 * exercice clos. Rend FALSE quand la livraison ne peut plus être redatée.
	 */
	public static function updateDate(Delivery $e): bool {

		$e->expects(['date', 'pass' => ['offer']]);

		Pass::model()->beginTransaction();

			// Le verrou de l'offre d'abord, comme `undo()`, dont la règle s'applique : le carnet suivant pris entre-temps se
			// voit dans `renewed`
			self::lockOffer($e['pass']['offer']);

			$eDelivery = self::lock($e);

			PassLib::fillRenew($eDelivery['pass']);

			if(
				$eDelivery->acceptUpdateDate() === FALSE or
				self::isDeliveredDate($eDelivery['pass'], $e['date']) === FALSE or
				self::isFrozen($eDelivery['structure'], $e['date'])
			) {
				Pass::model()->commit();
				return FALSE;
			}

			if($eDelivery['date'] !== $e['date']) {
				self::moveLocked($eDelivery, $e['date'], $eDelivery['dateClosed']);
			}

		Pass::model()->commit();

		return TRUE;

	}

	/**
	 * « Créer les ventes du <date> » : une vente confirmée par livraison à faire qui n'en a pas. Une livraison déjà
	 * pourvue sous le verrou est passée, ce qui rend le geste rejouable sans doublon. Rend le nombre de ventes créées.
	 */
	public static function createSales(\structure\Structure $eStructure, string $date): int {

		$cDelivery = self::getByDate($eStructure, $date)->find(fn(Delivery $e) => $e->acceptCreateSale());

		$created = 0;

		foreach($cDelivery as $eDelivery) {

			$eSale = self::buildSale($eDelivery, \selling\Sale::CONFIRMED, $date);

			Pass::model()->beginTransaction();

				$eDeliveryLocked = self::lock($eDelivery);

				if(
					$eDeliveryLocked->acceptCreateSale() and
					$eDeliveryLocked['date'] === $date
				) {

					\selling\SaleLib::create($eSale);

					$eDeliveryLocked['sale'] = $eSale;

					Delivery::model()
						->select(['sale'])
						->update($eDeliveryLocked);

					$created++;

				}

			Pass::model()->commit();

		}

		return $created;

	}

	/**
	 * « Fermer le <date> » pour les offres `$cOffer`, d'une même structure : chaque livraison à faire de la date passe
	 * à sa date d'arrivée (`getTarget()`), garde sa date d'origine `dateInitial` et retient la date fermée dans
	 * `dateClosed`, et sa vente la suit. Les livraisons faites restent, comme celles d'un abonnement résilié. Une transaction pour toutes les offres : le
	 * geste se fait en entier ou pas du tout. Rend FALSE, l'erreur posée, quand une offre a déjà fermé la date ou ne
	 * peut plus la fermer ; lève l'échec (`FailAction`) quand une livraison n'a plus de date où passer, après avoir
	 * défait les reports déjà écrits.
	 */
	public static function closeDate(\Collection $cOffer, string $date): bool {

		$cOffer->sort(['id' => SORT_ASC]);

		Pass::model()->beginTransaction();

			$cOfferLocked = new \Collection();

			foreach($cOffer as $eOffer) {

				$eOfferLocked = self::lockOffer($eOffer);

				// Rien n'est encore écrit : la transaction se referme sans défaire celle de l'appelant
				if($eOfferLocked->isClosedDate($date)) {
					Pass::model()->commit();
					Offer::fail('closedDates.closed');
					return FALSE;
				}

				if(
					$eOfferLocked->acceptCloseDate() === FALSE or
					array_key_exists($date, OfferLib::getClosable($eOfferLocked)) === FALSE
				) {
					Pass::model()->commit();
					Offer::fail('closedDates.next', ['date' => $date]);
					return FALSE;
				}

				$cOfferLocked[$eOfferLocked['id']] = $eOfferLocked;

			}

			$cDelivery = Delivery::model()
				->select(['id', 'pass'])
				->join(Pass::model(), 'm1.pass = m2.id')
				->where('m1.structure', $cOffer->first()['structure'])
				->where('m1.date', $date)
				->where('m1.status', Delivery::PLANNED)
				->where('m2.offer', 'IN', $cOffer)
				->sort(['m1.pass' => SORT_ASC, 'm1.id' => SORT_ASC])
				->getCollection();

			foreach($cDelivery as $eDelivery) {

				$eDeliveryLocked = self::lock($eDelivery);

				// Livrée ou décalée entre la lecture et le verrou, elle n'est plus de la date. Résilié, l'abonnement a réglé
				// son compte sur ses livraisons restantes (`Delivery::acceptMove()`) : elles restent où elles sont
				if(
					$eDeliveryLocked->acceptMove() === FALSE or
					$eDeliveryLocked['date'] !== $date
				) {
					continue;
				}

				$eDeliveryLocked['pass']['offer'] = $cOfferLocked[$eDeliveryLocked['pass']['offer']['id']];

				// Les dates prises relues sous le verrou de l'abonnement comptent ses livraisons déjà reportées par cette fermeture
				$taken = self::getTakenDates(new \Collection([$eDeliveryLocked['pass']]))[$eDeliveryLocked['pass']['id']] ?? [];
				$dateTarget = self::getTarget($eDeliveryLocked, $date, $taken);

				// Des livraisons sont déjà reportées : tout le geste se défait, et le refus remonte par la chaîne d'erreur
				if($dateTarget === NULL) {
					$fw = new \FailWatch();
					Offer::fail('closedDates.next', ['date' => $date]);
					$fw->validate(onKo: fn() => Pass::model()->rollBack());
				}

				self::moveLocked($eDeliveryLocked, $dateTarget, $date);

			}

			foreach($cOfferLocked as $eOfferLocked) {

				$closedDates = $eOfferLocked->getClosedDates();
				$closedDates[] = $date;
				sort($closedDates);

				$eOfferLocked['closedDates'] = $closedDates;

				OfferLib::update($eOfferLocked, ['closedDates']);

			}

		Pass::model()->commit();

		return TRUE;

	}

	/**
	 * « Rouvrir » la date fermée `$date` d'une offre : les livraisons à faire qu'elle avait reportées y reviennent,
	 * avec leur vente ; une livraison faite entre-temps, ou dont l'abonnement a été résilié, reste où elle est, et plus
	 * aucune ne retient la date. Rend
	 * FALSE quand la date n'est plus fermée.
	 */
	public static function reopenDate(Offer $e, string $date): bool {

		Pass::model()->beginTransaction();

			$eOffer = self::lockOffer($e);

			if($eOffer->acceptReopenDate($date) === FALSE) {
				Pass::model()->commit();
				return FALSE;
			}

			$cDelivery = Delivery::model()
				->select(['id', 'pass'])
				->join(Pass::model(), 'm1.pass = m2.id')
				->where('m1.structure', $eOffer['structure'])
				->where('m1.dateClosed', $date)
				->where('m2.offer', $eOffer)
				->sort(['m1.pass' => SORT_ASC, 'm1.id' => SORT_ASC])
				->getCollection();

			foreach($cDelivery as $eDelivery) {

				$eDeliveryLocked = self::lock($eDelivery);

				if($eDeliveryLocked['dateClosed'] !== $date) {
					continue;
				}

				// Comme à la fermeture, une livraison d'un abonnement résilié ne revient pas
				if($eDeliveryLocked->acceptMove()) {
					self::moveLocked($eDeliveryLocked, $date, NULL);
				} else {

					$eDeliveryLocked['dateClosed'] = NULL;

					Delivery::model()
						->select(['dateClosed'])
						->update($eDeliveryLocked);

				}

			}

			$closedDates = array_values(array_diff($eOffer->getClosedDates(), [$date]));
			$eOffer['closedDates'] = ($closedDates === []) ? NULL : $closedDates;

			OfferLib::update($eOffer, ['closedDates']);

		Pass::model()->commit();

		return TRUE;

	}

	// Une livraison relue sous verrou passe à `$date`, sa vente avec elle, et retient la date fermée `$dateClosed` qu'elle quitte.
	private static function moveLocked(Delivery $eDelivery, string $date, ?string $dateClosed): void {

		$eDelivery['date'] = $date;
		$eDelivery['dateClosed'] = $dateClosed;

		Delivery::model()
			->select(['date', 'dateClosed'])
			->update($eDelivery);

		if($eDelivery['sale']->notEmpty()) {

			$eSale = self::lockSale($eDelivery['sale']);
			$eSale['deliveredAt'] = $date;

			\selling\SaleLib::update($eSale, ['deliveredAt']);

		}

	}

}
?>
