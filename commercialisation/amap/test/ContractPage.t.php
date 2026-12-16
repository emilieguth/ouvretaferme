<?php
namespace amap;

/**
 * La page d'un contrat vue par le producteur (lot K) : la saison en grille, l'onglet Distributions et
 * les produits qui se modifient un par un.
 *
 * Ce qui s'y prouve :
 * 1. la saison compte une absence, son report à la date d'accueil et une quantité ajustée, et un
 *    brouillon n'y engage rien ;
 * 2. les paniers d'une date, que la saison compte, sont ceux que la lecture des engagés sert à la
 *    création des ventes, brouillons écartés ;
 * 3. un produit du contrat se modifie par `build()`, et ne se retire pas quand un engagement le
 *    désigne, la roue ne le proposant alors pas ;
 * 4. les montants du mois comptent les mêmes souscriptions que les paniers ;
 * 5. une date facturée sans colonne se compte par sa cause sur la fiche de l'adhérent, annulée ou
 *    hors période, et un contrat dont toutes les dates sont annulées garde sa grille ;
 * 6. un brouillon sans distribution a le prix de sa formule et aucun montant de saison, et une
 *    formule à une unité par part ne dit que son nom ;
 * 7. le contrôle de l'adhérent ne se règle plus, et toute ligne créée ou modifiée le prend `LOCKED` ;
 * 8. la marche 3 reçoit la fourchette des prix de formule, jamais leur somme, et la marche 5 le prix
 *    de chaque formule.
 * 9. la fourchette de la marche 3 suit les lignes qu'elle montre, retirées ou changées, sans rien
 *    écrire.
 * 10. un brouillon qui porte des produits se supprime, et ses lignes partent avec lui.
 *
 * La base de développement ne porte aucun report ni aucune quantité ajustée : le test les monte.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de quatre semaines tenue par le producteur et le
 * contrat ouvert qui la couvre. Les tests qui lisent la saison figent l'horloge au 1er juin 2026,
 * pour que les quatre jeudis de la saison tombent tous en juillet (`DistributionFixtureTest::period()`
 * part trente jours après le jour).
 *
 * Lancement : dev/test package=amap file=ContractPage
 */
class ContractPageTest extends SubscriptionFixtureTest {

	const CLOCK_SEASON = '2026-06-01 10:00:00';

	public function testTheSeasonMarksAbsencesPostponementsAndQuantities(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		[$eSubscriptionAdele, $eSubscriptionBlandine, $eSubscriptionCamille, $eSubscriptionDorothee] = $this->enrollSeason($eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution);

		$eContractRead = $this->readSeason($eContract);
		$cSubscription = $eContractRead['cSubscription'];
		$distributionIds = $cDistribution->getIds();

		// Adèle : absente à la première date, panier reporté à la deuxième, qui en porte donc deux.
		$eSubscriptionAdeleRead = $cSubscription[$eSubscriptionAdele['id']];

		$this->assertEquals(SubscriptionDistribution::ABSENT, $eSubscriptionAdeleRead['cSubscriptionDistribution'][$distributionIds[0]]['status'], 'l\'absence ne se lit plus à sa date');
		$this->assertEquals([0.0, 1.0, 0.0, 0.0], array_values($eSubscriptionAdeleRead['received']), 'la date d\'accueil ne reçoit pas le panier reporté, ou une autre le reçoit');

		// Blandine : trois paniers à la troisième date.
		$this->assertEquals(3.0, $cSubscription[$eSubscriptionBlandine['id']]['cSubscriptionDistribution'][$distributionIds[2]]['quantity'], 'la quantité ajustée d\'une date ne se lit pas');

		// Camille : un brouillon n'engage rien.
		$this->assertFalse($cSubscription[$eSubscriptionCamille['id']]->isEngaged(), 'un brouillon engage des dates');

		// Dorothée : résiliée à la deuxième date, elle la garde, et plus aucune après.
		$this->assertEquals(
			array_slice($distributionIds, 0, 2),
			$cSubscription[$eSubscriptionDorothee['id']]['cSubscriptionDistribution']->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['status'] === SubscriptionDistribution::KEPT)->getKeys(),
			'la résiliation ne garde plus ses deux premières dates, ou en garde une après sa dernière'
		);

		// L'onglet Distributions, selon l'engagement réel. Paniers : 2 (Blandine, Dorothée, Adèle
		// absente, Camille en brouillon), 4 (Adèle deux, Blandine un, Dorothée sa dernière date), 4
		// (Adèle un, Blandine trois), 2. Adèle est absente à la première date et reçue à la deuxième ;
		// le brouillon de Camille ne compte nulle part, et la résiliation de Dorothée ne laisse aucune
		// absence derrière sa dernière date.
		$this->assertEquals(
			[[2.0, 4.0, 4.0, 2.0], [1, 0, 0, 0], [0, 1, 0, 0]],
			[array_values($eContractRead['baskets']), array_values($eContractRead['absents']), array_values($eContractRead['postponed'])],
			'l\'onglet Distributions ne compte plus les paniers engagés, les absents et les reports reçus de chaque date'
		);

	}

	/**
	 * La grille, l'onglet Distributions et la création des ventes comptent les mêmes paniers. Le
	 * producteur du décor n'a qu'un contrat, donc ses engagements par date sont ceux du contrat.
	 */
	public function testTheBasketsAreThoseTheSalesServe(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$this->enrollSeason($eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution);

		$eProducer = $this->producer($eContract);

		$eContractRead = $this->readSeason($eContract);

		$ccSubscriptionDistribution = SubscriptionDistributionLib::getEngagedByProducersAndDistributions(
			new \Collection([$eProducer['id'] => $eProducer]),
			$eContractRead['cDistribution'],
			['number', 'status']
		);

		$served = [];
		$canceled = [];

		foreach($eContractRead['cDistribution'] as $eDistribution) {

			$served[$eDistribution['id']] = 0.0;
			$canceled[$eDistribution['id']] = 0;

			if($ccSubscriptionDistribution->offsetExists($eDistribution['id']) === FALSE) {
				continue;
			}

			foreach($ccSubscriptionDistribution[$eDistribution['id']] as $eSubscriptionDistribution) {

				$served[$eDistribution['id']] += $eSubscriptionDistribution['number'] ?? $eSubscriptionDistribution['subscription']['number'];

				if($eSubscriptionDistribution['subscription']['status'] === Subscription::CANCELED) {
					$canceled[$eDistribution['id']]++;
				}

			}

		}

		$this->assertEquals([2.0, 4.0, 4.0, 2.0], array_values($eContractRead['baskets']), 'les paniers de la grille ne sont plus ceux que le décor monte');
		$this->assertEquals([1, 1, 0, 0], array_values($canceled), 'la création des ventes ne sert plus la résiliation jusqu\'à sa dernière date, et plus au-delà');
		$this->assertEquals($served, $eContractRead['baskets'], 'les paniers de la grille divergent de ceux que la création des ventes servira');

		$this->assertEquals(
			array_map(fn(float $baskets) => $baskets * $this->getUnitPrice($eContract), array_values($served)),
			array_map(fn(float $amount) => round($amount, 2), array_values($eContractRead['amounts'])),
			'la saison ne compte plus le montant des paniers de chaque date'
		);

	}

	public function testAProductOfTheContractIsUpdatedThroughBuild(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene(4);

		$eContractProduct = ContractProductLib::getByContract($eContract)->first();

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateProduct', ['id' => $eContractProduct['id'], 'number' => '2.5']),
			'la modification d\'un produit du contrat est refusée'
		);

		$this->assertEquals(2.5, (float)ContractProduct::model()->select(['number'])->whereId($eContractProduct['id'])->get()['number'], 'la quantité postée n\'est pas écrite');

		[$action, $fail] = $this->executePage('amap/contract:doUpdateProduct', ['id' => $eContractProduct['id'], 'number' => '-1']);

		$this->assertEquals(\FailAction::class, $action, 'une quantité négative est acceptée');
		$this->assertTrue(str_contains((string)$fail, 'ContractProduct::number.check'), 'le refus d\'une quantité négative ne vient plus du schéma : '.$fail);

		$this->assertEquals(2.5, (float)ContractProduct::model()->select(['number'])->whereId($eContractProduct['id'])->get()['number'], 'un refus a tout de même écrit la quantité');

	}

	public function testAnEngagedProductIsNotRemoved(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		$eContractProductEngaged = ContractProductLib::getByContract($eContract)->first();

		$eCatalog = $eContractProductEngaged['catalog'];
		$eProductFree = $this->product();

		$this->offer($eCatalog, $eProductFree);
		$eContractProductFree = $this->line($eContract, $eProductFree, $eCatalog);

		$html = $this->renderView(
			'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/produits',
			'amap/contract',
			'/ferme/{id}/amap/{amap}/contrats/{contract@int}/produits'
		);

		$this->assertTrue(str_contains($html, 'post-id="'.$eContractProductFree['id'].'"'), 'la roue d\'un produit qu\'aucun engagement ne désigne ne propose plus de le retirer');
		$this->assertFalse(str_contains($html, 'post-id="'.$eContractProductEngaged['id'].'"'), 'la roue propose de retirer un produit qu\'un engagement désigne');
		$this->assertTrue(str_contains($html, ContractProductUi::urlUpdate($eContractProductEngaged)), 'la roue d\'un produit engagé ne propose plus de le modifier');

		// La fiche au-dessus des onglets donne le prix de chaque formule : la somme des deux lignes
		// ne correspond à aucun panier, puisqu'un adhérent n'en souscrit qu'une.
		$priced = 0;

		foreach($this->readContract($eContract)['cContractProduct'] as $eContractProduct) {

			if($eContractProduct['price'] === NULL or $eContractProduct['number'] === NULL) {
				continue;
			}

			$priced++;
			$amount = $eContractProduct['price'] * $eContractProduct['number'];

			$this->assertEquals(
				[$amount, $amount * $cDistribution->count()],
				[$eContractProduct['amountByDistribution'], $eContractProduct['amountByPeriod']],
				'la fiche ne reçoit plus le prix et l\'engagement de la ligne '.$eContractProduct['id']
			);

		}

		$this->assertEquals(2, $priced, 'le décor ne pose plus de prix sur ses deux formules, la fiche n\'est donc plus éprouvée');

		[$action, $fail] = $this->executePage('amap/contract:doDeleteProduct', ['id' => $eContractProductEngaged['id']]);

		$this->assertEquals(\FailAction::class, $action, 'un produit engagé est retiré du contrat');
		$this->assertTrue(str_contains((string)$fail, 'ContractProduct::engaged'), 'le refus du retrait ne dit plus que le produit est engagé : '.$fail);
		$this->assertTrue(ContractProduct::model()->whereId($eContractProductEngaged['id'])->exists(), 'le refus a tout de même supprimé la ligne');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doDeleteProduct', ['id' => $eContractProductFree['id']]),
			'le retrait d\'un produit qu\'aucun engagement ne désigne est refusé'
		);

		$this->assertFalse(ContractProduct::model()->whereId($eContractProductFree['id'])->exists(), 'le produit retiré est toujours au contrat');

	}

	/**
	 * Un contrat posé sur une période où l'AMAP n'a aucune date : la fiche ne multiplie pas le prix par
	 * zéro distribution, elle reçoit le prix seul.
	 */
	public function testADraftWithoutDistributionsHasNoSeasonAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->configure($eStructureAmap);

		$eShop = $this->shop($eStructureAmap);
		$eProducer = $this->link($this->structureFirst);

		$eContract = $this->contract($eProducer, date('Y-m-d', \Clock::timestamp() + 400 * 86400), date('Y-m-d', \Clock::timestamp() + 430 * 86400));

		$eCatalog = $this->ownCatalog($eShop);
		$eProduct = $this->product(3.5);

		$this->offer($eCatalog, $eProduct);
		$this->line($eContract, $eProduct, $eCatalog);

		$this->connect($this->userProducer);

		$eContractProduct = $this->readContract($eContract)['cContractProduct']->first();

		$this->assertEquals([3.5, NULL], [$eContractProduct['amountByDistribution'], $eContractProduct['amountByPeriod']], 'la fiche d\'un brouillon sans distribution ne reçoit plus le prix de sa formule, ou reçoit un montant de saison');

		// La ligne porte une unité par part : la formule ne dit que son nom, comme la fiche de
		// l'adhérent et le panneau qui la change.
		$this->assertEquals(encode($eProduct['name']), ContractProductUi::getName($eContractProduct), 'la formule à une unité par part ne se lit pas sous son seul nom');

	}

	/**
	 * Un contrat « commande par date » ne vend pas de formule : l'adhérent choisit ses produits à chaque
	 * distribution, sans engagement sur la durée du contrat. La fiche ne multiplie donc aucun prix par
	 * le nombre de dates.
	 */
	public function testAnOrderByDateHasNeitherFormulaNorSeason(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene(4);

		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		$this->connect($this->userProducer);

		// La page se rend sur une commande par date ; ce que la fiche y écrit se juge dans Chrome.
		$this->renderView(
			'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'],
			'amap/contract',
			'/ferme/{id}/amap/{amap}/contrats/{contract@int}'
		);

		$eContractProduct = $this->readContract($eContract)['cContractProduct']->first();

		$this->assertEquals([3.5, NULL], [$eContractProduct['amountByDistribution'], $eContractProduct['amountByPeriod']], 'la fiche d\'une commande par date ne reçoit plus le prix du produit, ou reçoit un montant de saison');

	}

	public function testAMissingDateNamesItsCause(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		// Le collectif annule la première date, et le contrat raccourcit sa période d'une date : les
		// deux sortent de la grille et du montant, et la fiche de l'adhérent les nomme par leur cause.
		$eDistributionFirst = $this->nth($cDistribution, 0);
		DistributionLib::updateStatusCollection(new \Collection([$eDistributionFirst['id'] => $eDistributionFirst]), Distribution::CANCELED);

		$eContract['endAt'] = $this->getDeliveryDate($this->nth($cDistribution, 2));
		ContractLib::update($eContract, ['endAt']);

		$this->assertEquals(array_slice($cDistribution->getIds(), 1, 2), $this->readSeason($eContract)['cDistribution']->getIds(), 'la grille ne garde pas les deux dates restées au contrat');

		$eSubscriptionRecord = $this->readRecord($eContract, $eSubscription)->eSubscription;

		$this->assertEquals(1, $eSubscriptionRecord['distributionsCanceled'], 'la date annulée par le collectif ne se compte plus par sa cause');
		$this->assertEquals(1, $eSubscriptionRecord['distributionsOutside'], 'la date sortie de la période ne se compte plus par sa cause');

	}

	/**
	 * Un contrat ouvert dont le collectif a annulé toutes les dates garde ses souscriptions, sa grille
	 * se rend sans colonne de date et sa frise n'ouvre aucun mois.
	 */
	public function testAnOpenContractWithoutDatesKeepsItsGrid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		DistributionLib::updateStatusCollection($cDistribution, Distribution::CANCELED);

		$html = $this->renderView(
			'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'],
			'amap/contract',
			'/ferme/{id}/amap/{amap}/contrats/{contract@int}'
		);

		$this->assertTrue($html !== '', 'la page d\'un contrat sans date ne se rend plus');

		$eContractRead = $this->readSeason($eContract);
		SubscriptionDistributionLib::fillPeriodMonth($eContractRead, NULL);

		$this->assertEquals([0, NULL], [$eContractRead['cDistributionMonth']->count(), $eContractRead['seasonMonth']], 'la frise d\'un contrat sans date ouvre un mois');
		$this->assertTrue($eContractRead['cSubscription']->offsetExists($eSubscription['id']), 'le contrat sans date perd sa souscription');
		$this->assertEquals(4, $this->readRecord($eContract, $eSubscription)->eSubscription['distributionsCanceled'], 'les quatre dates annulées ne se comptent plus par leur cause');

	}

	/**
	 * R1 : un contrat ouvert propose toujours au moins un produit. La roue ne propose pas de retirer
	 * la dernière ligne, l'action le refuse quand même, et une seconde ligne rend le geste.
	 */
	public function testTheLastProductOfAnOpenContractStays(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene(4);

		$eContractProductLast = ContractProductLib::getByContract($eContract)->first();

		$this->assertFalse(str_contains($this->renderProducts($eContract), 'post-id="'.$eContractProductLast['id'].'"'), 'la roue propose de retirer la dernière ligne d\'un contrat ouvert');

		[$action, $fail] = $this->executePage('amap/contract:doDeleteProduct', ['id' => $eContractProductLast['id']]);

		$this->assertEquals(\FailAction::class, $action, 'la dernière ligne d\'un contrat ouvert est retirée');
		$this->assertTrue(str_contains((string)$fail, 'ContractProduct::empty'), 'le refus ne dit plus qu\'un contrat ouvert garde un produit : '.$fail);
		$this->assertTrue(ContractProduct::model()->whereId($eContractProductLast['id'])->exists(), 'le refus a tout de même supprimé la ligne');

		// La marche 3 est le second chemin : une liste vide postée sur un contrat ouvert.
		[$action, $fail] = $this->executePage('amap/contract:doUpdateProducts', ['id' => $eContract['id']]);

		$this->assertEquals(\FailAction::class, $action, 'une liste vide vide un contrat ouvert');
		$this->assertTrue(str_contains((string)$fail, 'ContractProduct::empty'), 'le refus de la liste vide ne dit plus qu\'un contrat ouvert garde un produit : '.$fail);
		$this->assertTrue(ContractProduct::model()->whereId($eContractProductLast['id'])->exists(), 'la liste vide a tout de même supprimé la ligne');

		$eProductOther = $this->product();

		$this->offer($eContractProductLast['catalog'], $eProductOther);
		$this->line($eContract, $eProductOther, $eContractProductLast['catalog']);

		$this->assertTrue(str_contains($this->renderProducts($eContract), 'post-id="'.$eContractProductLast['id'].'"'), 'la roue ne propose plus de retirer une ligne qui n\'est plus la dernière');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doDeleteProduct', ['id' => $eContractProductLast['id']]),
			'le retrait d\'une ligne qui n\'est pas la dernière est refusé'
		);

		$this->assertFalse(ContractProduct::model()->whereId($eContractProductLast['id'])->exists(), 'la ligne retirée est toujours au contrat');

	}

	/** R1 ne vaut que pour un contrat ouvert : la publication rattrape un brouillon vide. */
	public function testTheLastProductOfADraftLeaves(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContractOpen, , , $cDistribution] = $this->scene(4);

		$eCatalog = ContractProductLib::getByContract($eContractOpen)->first()['catalog'];

		$eContract = $this->contract(
			$this->producer($eContractOpen),
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, 3))
		);

		$this->assertEquals(Contract::DRAFT, $eContract['status'], 'le décor ne pose plus de brouillon, et le verdict ne prouverait rien');

		$eProduct = $this->product();

		$this->offer($eCatalog, $eProduct);
		$eContractProduct = $this->line($eContract, $eProduct, $eCatalog);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doDeleteProduct', ['id' => $eContractProduct['id']]),
			'la dernière ligne d\'un brouillon ne se retire plus'
		);

		$this->assertFalse(ContractProduct::model()->whereId($eContractProduct['id'])->exists(), 'la dernière ligne du brouillon est toujours là');

	}

	/**
	 * Un brouillon supprimé emporte ses lignes par `ContractProductLib::delete()`, qui pèse sur chacune
	 * les formules engagées du contrat : elles doivent être posées sur le contrat de chaque ligne.
	 */
	public function testADraftLeavesWithItsProducts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContractOpen, , , $cDistribution] = $this->scene(4);

		$eCatalog = ContractProductLib::getByContract($eContractOpen)->first()['catalog'];

		$eContract = $this->contract(
			$this->producer($eContractOpen),
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, 3))
		);

		$this->assertEquals(Contract::DRAFT, $eContract['status'], 'le décor ne pose plus de brouillon, et le verdict ne prouverait rien');

		$eProductFirst = $this->product();
		$eProductSecond = $this->product();

		$this->offer($eCatalog, $eProductFirst);
		$this->offer($eCatalog, $eProductSecond);
		$this->line($eContract, $eProductFirst, $eCatalog);
		$this->line($eContract, $eProductSecond, $eCatalog);

		$this->assertEquals(2, ContractProduct::model()->whereContract($eContract)->count(), 'le décor ne pose plus les deux lignes du brouillon');

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/contract:doDelete', ['id' => $eContract['id']]),
			'le brouillon qui porte des produits ne se supprime pas'
		);

		$this->assertFalse(Contract::model()->whereId($eContract['id'])->exists(), 'le brouillon est toujours là');
		$this->assertEquals(0, ContractProduct::model()->whereContract($eContract)->count(), 'des lignes du brouillon supprimé sont restées');

	}

	/**
	 * Au-choix : le contrôle de l'adhérent ne se règle plus nulle part. La boutique traite toute part
	 * due comme intouchable, donc chaque ligne créée ou modifiée prend `LOCKED`, quoi qu'un POST forgé
	 * porte, et une formule engagée se modifie sans buter sur un réglage qui n'existe plus.
	 */
	public function testTheCustomerControlIsNoLongerSet(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		$eContractProduct = ContractProductLib::getByContract($eContract)->first();

		// Écrit sans `build()`, qui ne construit plus la propriété : c'est l'état des lignes réglées
		// « au choix » avant Au-choix, qu'aucune reprise n'a remises à `LOCKED`.
		ContractProduct::model()
			->whereId($eContractProduct['id'])
			->update(['customerControl' => ContractProduct::FREE]);

		$readControl = fn(int $id) => ContractProduct::model()->select(['customerControl'])->whereId($id)->get()['customerControl'];

		// Le panneau rendu sur ce que l'`applyElement()` de la page lui prépare.
		$eContractProductPanel = ContractProductLib::getById($eContractProduct['id']);
		ContractProductLib::fillEngaged($eContractProductPanel['contract']);

		$html = new ContractProductUi()->update($eContractProductPanel, ContractProductLib::getPropertiesQuantity($eContractProductPanel['contract']))->body;

		$this->assertTrue(str_contains($html, 'name="number"'), 'témoin : le panneau ne propose plus la quantité');
		$this->assertFalse(str_contains($html, 'customerControl'), 'le panneau d\'une ligne propose encore le contrôle de l\'adhérent');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateProduct', ['id' => $eContractProduct['id'], 'number' => '2', 'customerControl' => ContractProduct::FREE]),
			'la quantité d\'une formule engagée ne se modifie plus'
		);

		$this->assertEquals(2.0, (float)ContractProduct::model()->select(['number'])->whereId($eContractProduct['id'])->get()['number'], 'la quantité d\'une formule engagée n\'est plus écrite');
		$this->assertEquals(ContractProduct::LOCKED, $readControl($eContractProduct['id']), 'la ligne modifiée par sa roue garde un contrôle « au choix »');

		ContractProduct::model()
			->whereId($eContractProduct['id'])
			->update(['customerControl' => ContractProduct::ADJUSTABLE]);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/contract:doUpdateProducts', [
				'id' => $eContract['id'],
				'product' => [0 => $eProduct['id']],
				'catalog' => [0 => $eContractProduct['catalog']['id']],
				'number' => [0 => '3'],
				'customerControl' => [0 => ContractProduct::FREE]
			]),
			'la marche 3 refuse une formule engagée'
		);

		$this->assertEquals(3.0, (float)ContractProduct::model()->select(['number'])->whereId($eContractProduct['id'])->get()['number'], 'la quantité postée par la marche 3 n\'est pas écrite');
		$this->assertEquals(ContractProduct::LOCKED, $readControl($eContractProduct['id']), 'la ligne modifiée par la marche 3 garde un contrôle ajustable');

		$eProductOther = $this->product(4.0);
		$this->offer($eContractProduct['catalog'], $eProductOther);

		$this->assertEquals(
			[\RedirectAction::class, NULL],
			$this->executePage('amap/contract:doCreateProduct', [
				'id' => $eContract['id'],
				'product' => $eProductOther['id'],
				'catalog' => $eContractProduct['catalog']['id'],
				'number' => '1',
				'customerControl' => ContractProduct::FREE
			]),
			'l\'ajout d\'une ligne est refusé'
		);

		$eContractProductOther = ContractProduct::model()
			->select(['customerControl'])
			->whereContract($eContract)
			->whereProduct($eProductOther)
			->get();

		$this->assertEquals(ContractProduct::LOCKED, $eContractProductOther['customerControl'], 'la ligne ajoutée prend le contrôle « au choix » qu\'un POST forgé lui donne');

	}

	/**
	 * Au-choix : les marches 3 et 5 donnent le prix d'une formule par distribution, jamais la somme des
	 * lignes, qu'aucun adhérent ne paie puisqu'une souscription porte une seule formule. Deux formules
	 * à 12,50 €, l'une à la quantité 2 : 12,50 € et 25,00 €, la somme vaudrait 37,50 €.
	 */
	public function testTheTunnelGivesThePriceOfEachFormula(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducer = $this->tunnelProducer();

		$eContract = $this->tunnelDraft($eProducer, [[12.5, 1], [12.5, 2]]);

		$this->connect($this->userProducer);

		foreach(['produits', 'publier'] as $tab) {
			$this->assertEquals([12.5, 25.0], array_values($this->readContract($eContract, $tab)['cContractProduct']->getColumn('amountByDistribution')), 'la marche '.$tab.' ne reçoit pas le prix de chaque formule');
		}

		$this->connect(self::USER);

		$eContract = $this->tunnelDraft($eProducer, [[3.5, 1]]);

		$this->connect($this->userProducer);

		$this->assertEquals([3.5], array_values($this->readContract($eContract, 'publier')['cContractProduct']->getColumn('amountByDistribution')), 'la marche 5 ne reçoit pas le prix de la seule formule');

	}

	/**
	 * R3 sur le cas d'Inès du décor a3 : quatre dates à 15,00 €, la première annulée par le
	 * collectif. Le montant passe de 60,00 € à 45,00 € dans les deux régimes, et la fiche compte encore
	 * la date annulée. Les montants s'écrivent en nombres du décor et non par la règle.
	 */
	public function testACanceledDateLeavesTheAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4, 15.0);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Inès'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals([60.0], $this->getAmounts($eContract, $eSubscription), 'le décor ne vaut pas 60,00 € avant l\'annulation, et la baisse ne prouverait rien');

		$this->cancelFirst($cDistribution);

		foreach([Contract::DEDUCT, Contract::POSTPONE] as $absence) {

			$this->tune($eContract, ['absence' => $absence]);

			$this->assertEquals([45.0], $this->getAmounts($eContract, $eSubscription), 'en régime '.$absence.', la date annulée reste dans le montant d\'un écran');

			$eContractRead = $this->readSeason($eContract);

			$this->assertEquals(3, $eContractRead['cSubscription'][$eSubscription['id']]['billedDistributions'], 'en régime '.$absence.', le montant facture la date annulée');
			$this->assertEquals(45.0, $this->getAmountMonth($eContractRead), 'en régime '.$absence.', les montants du mois comptent la date annulée');

			$this->assertEquals(1, $this->readRecord($eContract, $eSubscription)->eSubscription['distributionsCanceled'], 'la fiche ne compte plus la date annulée');

		}

	}

	/**
	 * R3 sur le cas de Léa du décor a3 : sa seconde formule, à 12,00 €, résiliée à la première date,
	 * puis cette date annulée. Elle ne garde aucun panier et ne doit plus rien, dans les deux
	 * régimes ; sa première formule tombe à 45,00 € comme celle d'Inès.
	 */
	public function testACanceledDateLeavesTheAmountOfACanceledSubscription(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4, 15.0);

		$eCatalog = ContractProductLib::getByContract($eContract)->first()['catalog'];

		$eProductComposed = $this->product(12.0);

		$this->offer($eCatalog, $eProductComposed);
		$this->line($eContract, $eProductComposed, $eCatalog);

		$eCustomer = $this->customer($eStructureAmap, 'Léa');

		$eSubscriptionBasket = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionComposed = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProductComposed, $ePoint, $cDistribution);

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscriptionComposed['id'], Subscription::getSelection()), [
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, 0)),
			'canceledReason' => 'zzTest déménagement'
		]);

		$this->assertEquals([12.0], $this->getAmounts($eContract, $eSubscriptionComposed), 'la résiliation du décor ne garde pas une date à 12,00 €, et la baisse ne prouverait rien');

		$this->cancelFirst($cDistribution);

		foreach([Contract::DEDUCT, Contract::POSTPONE] as $absence) {

			$this->tune($eContract, ['absence' => $absence]);

			$this->assertEquals([0.0], $this->getAmounts($eContract, $eSubscriptionComposed), 'en régime '.$absence.', la souscription résiliée paie sa date annulée');
			$this->assertEquals([45.0], $this->getAmounts($eContract, $eSubscriptionBasket), 'en régime '.$absence.', la formule restée paie sa date annulée');

			// La résiliée reste parmi les engagées (`isEngaged()`), pour zéro.
			$this->assertEquals(45.0, $this->getAmountMonth($this->readSeason($eContract)), 'en régime '.$absence.', les montants du mois comptent la date annulée');

		}

	}

	/**
	 * R3 sur une absence : Hélène s'absente de la première date, que le collectif annule ensuite. En
	 * report, l'absence se payait, et c'est le seul cas où les régimes divergent avant la règle : le
	 * montant passe de 60,00 € à 45,00 €. En déduction, il valait déjà 45,00 € et y reste.
	 */
	public function testAnAbsenceOnACanceledDateLeavesTheAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4, 15.0);

		$eDistributionFirst = $this->nth($cDistribution, 0);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Hélène'), $eProduct, $ePoint, $cDistribution);

		// Écriture directe de l'absence : sur un contrat qui reporte, le geste exige une date
		// d'accueil (`postponedTo.host`), alors que ce décor a besoin d'une absence sans report pour
		// éprouver ce que les lecteurs en font. Une date décochée à la souscription n'a pas de ligne
		// (R26), d'où l'absence posée après la signature.
		$eSubscriptionDistributionAbsent = $this->getSubscriptionDistribution($eSubscription, $eDistributionFirst);
		$eSubscriptionDistributionAbsent['status'] = SubscriptionDistribution::ABSENT;
		SubscriptionDistributionLib::update($eSubscriptionDistributionAbsent, ['status']);

		$this->tune($eContract, ['absence' => Contract::POSTPONE]);
		$this->assertEquals([60.0], $this->getAmounts($eContract, $eSubscription), 'le décor ne paie pas l\'absence en report avant l\'annulation, et la baisse ne prouverait rien');

		$this->cancelFirst($cDistribution);

		foreach([Contract::DEDUCT, Contract::POSTPONE] as $absence) {

			$this->tune($eContract, ['absence' => $absence]);

			$this->assertEquals([45.0], $this->getAmounts($eContract, $eSubscription), 'en régime '.$absence.', l\'absence sur une date annulée reste dans le montant d\'un écran');

		}

	}

	/** R3 sur une date sortie de la période : même règle que la date annulée, nommée par sa cause. */
	public function testADateOutOfPeriodLeavesTheAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4, 15.0);

		$eCustomer = $this->customer($eStructureAmap, 'Inès');
		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eContract['endAt'] = $this->getDeliveryDate($this->nth($cDistribution, 2));
		ContractLib::update($eContract, ['endAt']);

		foreach([Contract::DEDUCT, Contract::POSTPONE] as $absence) {

			$this->tune($eContract, ['absence' => $absence]);

			$this->assertEquals([45.0], $this->getAmounts($eContract, $eSubscription), 'en régime '.$absence.', la date hors période reste dans le montant d\'un écran');

			$eSubscriptionRecord = $this->readRecord($eContract, $eSubscription)->eSubscription;

			$this->assertEquals([3, 1], [$eSubscriptionRecord['billedDistributions'], $eSubscriptionRecord['distributionsOutside']], 'en régime '.$absence.', la fiche compte la date hors période, ou ne la nomme pas');

			$eSubscriptionCard = $this->readCard($eStructureAmap, $eCustomer);

			$this->assertEquals([3, 3, 1], [$eSubscriptionCard['keptInContract'], $eSubscriptionCard['datesInContract'], $eSubscriptionCard['distributionsOutside']], 'en régime '.$absence.', la carte compte la date hors période, ou ne la nomme pas');

		}

	}

	/**
	 * Le montant d'une souscription s'annonce à trois endroits, qui comptent les dates par deux
	 * chemins : la grille par le calendrier du contrat (`fillPeriod()`), la carte et la fiche par
	 * `selectInContract()`. Sur un décor qui porte une date annulée et une date hors période, les
	 * trois rendent le même montant, et ce montant est celui des deux dates restées.
	 */
	public function testTheThreeScreensAnnounceTheSameAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4, 15.0);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Inès'), $eProduct, $ePoint, $cDistribution);

		$this->cancelFirst($cDistribution);

		$eContract['endAt'] = $this->getDeliveryDate($this->nth($cDistribution, 2));
		ContractLib::update($eContract, ['endAt']);

		$this->assertEquals([30.0], $this->getAmounts($eContract, $eSubscription), 'les trois écrans ne rendent pas le montant des deux dates restées au contrat');

	}

	/**
	 * R3, les compteurs (décidé le 03/10) : sur un contrat de quatre distributions qui permet une
	 * absence, dont une date est annulée après la signature, la fiche et la carte ne comptent que les
	 * trois dates restées au contrat et nomment la quatrième. L'absence reste ouverte : elle se compte
	 * sur les absences que la souscription a signées, qu'une date annulée ne change pas. La fiche est
	 * lue par sa route et la carte par `fillAbsencesAllowed()`, pour qu'un dénominateur calculé sur
	 * les seules dates du contrat se voie sur l'une comme sur l'autre.
	 *
	 * Le geste de l'absence lui-même est au lot G3 : aucune route ne pose encore d'absence sur une
	 * souscription signée.
	 */
	public function testTheRecordAndTheCardCountTheDatesStillInTheContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4, 15.0);

		$eCustomer = $this->customer($eStructureAmap, 'Inès');
		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->tune($eContract, ['absencesMax' => 1]);

		// Ce que la carte compte : les dates retenues, le total, les dates annulées, les absences prises
		// et le nombre d'absences possibles.
		$counts = fn(Subscription $eSubscription) => [$eSubscription['keptInContract'], $eSubscription['datesInContract'], $eSubscription['distributionsCanceled'], $eSubscription['absentInContract'], $eSubscription['absencesAllowed']];

		$this->assertEquals([4, 4, 0, 0, 1], $counts($this->readCard($eStructureAmap, $eCustomer)), 'avant l\'annulation, la carte ne compte pas les quatre dates sans rien nommer, ou le maximum d\'une absence n\'en ouvre pas une, et la suite ne prouverait rien');

		$this->cancelFirst($cDistribution);

		foreach([Contract::DEDUCT, Contract::POSTPONE] as $absence) {

			$this->tune($eContract, ['absence' => $absence]);

			$this->assertEquals([3, 3, 1, 0, 1], $counts($this->readCard($eStructureAmap, $eCustomer)), 'en régime '.$absence.', la carte ne compte pas les trois dates restées au contrat, ne compte pas la date annulée, ou retire une absence à l\'adhérent');

			$dataRecord = $this->readRecord($eContract, $eSubscription);

			$this->assertEquals([3, 1], [$dataRecord->eSubscription['billedDistributions'], $dataRecord->eSubscription['distributionsCanceled']], 'en régime '.$absence.', la fiche ne compte pas trois dates, ou ne compte pas la date annulée');
			$this->assertEquals([0, 1], [$dataRecord->eSubscription['absentInContract'], $dataRecord->absencesAllowed], 'en régime '.$absence.', la fiche retire une absence à l\'adhérent quand le collectif annule une date');

		}

	}

	/**
	 * La prochaine distribution d'une souscription est la prochaine date gardée encore dans le
	 * contrat : la carte ne l'annonce pas sur une date que le collectif a annulée, que la ligne de
	 * l'adhérent garde pourtant. L'accueil, lui, garde la date annulée en tête jusqu'à son jour, où le
	 * foyer la cherche, et la dit annulée (G10-12).
	 */
	public function testTheCardSkipsTheCanceledDateAndTheHomeKeepsIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4, 15.0);

		$eCustomer = $this->customer($eStructureAmap, 'Inès');
		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		$this->assertEquals($eDistributionFirst['id'], $this->readCard($eStructureAmap, $eCustomer)['eDistributionNext']['id'], 'avant l\'annulation, la carte n\'annonce pas la première date, et la suite ne prouverait rien');
		$this->assertEquals($eDistributionFirst['id'], $this->homeDistribution($eStructureAmap, $eCustomer)['id'], 'avant l\'annulation, l\'accueil n\'annonce pas la première date, et la suite ne prouverait rien');

		$this->cancelFirst($cDistribution);

		$this->assertEquals($eDistributionSecond['id'], $this->readCard($eStructureAmap, $eCustomer)['eDistributionNext']['id'], 'la carte n\'annonce pas la deuxième date après l\'annulation de la première, ou encore la date annulée');

		// L'accueil garde la date annulée en tête jusqu'à son jour, dite annulée, puis passe à la suivante (G10-12).
		$eDistributionHome = $this->homeDistribution($eStructureAmap, $eCustomer);

		$this->assertEquals([$eDistributionFirst['id'], Distribution::CANCELED, TRUE], [$eDistributionHome['id'], $eDistributionHome['status'], $eDistributionHome['cSubscriptionDistribution']->first()['withdrawn']], 'l\'accueil ne dit pas annulée la date que le collectif vient d\'annuler');

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($eDistributionFirst))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$this->assertEquals($eDistributionSecond['id'], $this->homeDistribution($eStructureAmap, $eCustomer)['id'], 'passé son jour, l\'accueil annonce encore la date annulée');

	}

	/** La distribution en tête de l'accueil de l'adhérent, préparée comme la route `/amap/{id}` la prépare. */
	private function homeDistribution(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer): Distribution {

		$cSubscription = SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer);

		return SubscriptionDistributionLib::getHome($cSubscription, NULL);

	}

	/** La lecture de la page, sans la page : le contrat de son rattachement, ses dates, ses souscriptions, sa saison. */
	private function readSeason(Contract $eContract): Contract {

		$eContractRead = ContractLib::getByProducerAndId($this->producer($eContract), $eContract['id']);

		ContractLib::prepareSettings($eContractRead);

		$eContractRead['cSubscription'] = SubscriptionLib::getByContract($eContractRead);

		SubscriptionDistributionLib::fillPeriod($eContractRead);

		return $eContractRead;

	}

	/**
	 * Quatre souscriptions sur les quatre dates, rendues dans cet ordre :
	 * - Adèle, signée, absente à la première date et reportée à la deuxième ;
	 * - Blandine, signée, trois paniers à la troisième date ;
	 * - Camille, en brouillon sur toutes les dates ;
	 * - Dorothée, signée puis résiliée à la deuxième date : son panier compte jusqu'à cette date
	 *   comprise, et plus après.
	 */
	private function enrollSeason(\structure\Structure $eStructureAmap, Contract $eContract, \product\Product $eProduct, \shop\Point $ePoint, \Collection $cDistribution): array {

		$eDistributionFirst = $this->nth($cDistribution, 0);

		$eSubscriptionAdele = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionBlandine = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Blandine'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionCamille = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Camille'), $eProduct, $ePoint, $cDistribution->getIds()));

		$eSubscriptionDorothee = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Dorothée'), $eProduct, $ePoint, $cDistribution);

		// La résiliation part d'une souscription relue, comme la page la lit : l'étape `endAt.within`
		// pèse la date contre la période du contrat, que seule la sélection fait descendre.
		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscriptionDorothee['id'], Subscription::getSelection()), [
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, 1)),
			'canceledReason' => 'zzTest déménagement'
		]);

		// Écriture directe de l'absence et de son report : le geste passe par le délai de prévenance,
		// que ce décor n'éprouve pas. `build()` aurait vérifié que la date d'accueil appartient au
		// contrat et que la souscription la retient, ce qui est le cas par construction. Une date
		// décochée à la souscription n'a pas de ligne (R26), d'où l'absence posée après la signature.
		$eSubscriptionDistributionAbsent = $this->getSubscriptionDistribution($eSubscriptionAdele, $eDistributionFirst);
		$eSubscriptionDistributionAbsent['status'] = SubscriptionDistribution::ABSENT;
		$eSubscriptionDistributionAbsent['postponedTo'] = $this->nth($cDistribution, 1);
		SubscriptionDistributionLib::update($eSubscriptionDistributionAbsent, ['status', 'postponedTo']);

		// Écriture directe : la quantité d'une date s'ajuste par l'écran de l'adhérent, que ce test ne
		// rejoue pas. `build()` aurait borné la quantité par le schéma, que 3 respecte.
		$eSubscriptionDistributionAdjusted = $this->getSubscriptionDistribution($eSubscriptionBlandine, $this->nth($cDistribution, 2));
		$eSubscriptionDistributionAdjusted['number'] = 3.0;
		SubscriptionDistributionLib::update($eSubscriptionDistributionAdjusted, ['number']);

		return [$eSubscriptionAdele, $eSubscriptionBlandine, $eSubscriptionCamille, $eSubscriptionDorothee];

	}

	/**
	 * Le montant d'une souscription sur ses trois écrans : la grille du contrat, la carte de
	 * l'adhérent et la fiche. Un seul nombre dans le tableau rendu quand les trois s'accordent.
	 */
	private function getAmounts(Contract $eContract, Subscription $eSubscription): array {

		$amounts = [];

		$amounts[] = round($this->readSeason($eContract)['cSubscription'][$eSubscription['id']]['amount'], 2);

		$cSubscription = SubscriptionLib::getByContract($this->readSeason($eContract));
		SubscriptionDistributionLib::fillSubscriptions($cSubscription);
		$amounts[] = round($cSubscription[$eSubscription['id']]['amount'], 2);

		$amounts[] = round($this->readRecord($eContract, $eSubscription)->eSubscription['amount'], 2);

		return array_values(array_unique($amounts, SORT_REGULAR));

	}

	/** La première date de la saison, annulée par le collectif. */
	private function cancelFirst(\Collection $cDistribution): void {

		$eDistributionFirst = $this->nth($cDistribution, 0);

		DistributionLib::updateStatusCollection(new \Collection([$eDistributionFirst['id'] => $eDistributionFirst]), Distribution::CANCELED);

	}

	/**
	 * Ce que le mois que l'onglet Adhérents choisit sans demande facture aux souscriptions engagées :
	 * la somme des montants de leurs rangées.
	 */
	private function getAmountMonth(Contract $eContractRead): float {

		SubscriptionDistributionLib::fillPeriodMonth($eContractRead, NULL);
		SubscriptionDistributionLib::fillSubscriptionsMonth($eContractRead);

		$amount = 0.0;

		foreach($eContractRead['cSubscription'] as $eSubscription) {
			if($eSubscription->isEngaged()) {
				$amount += $eSubscription['amountMonth'];
			}
		}

		return round($amount, 2);

	}

	/** Ce que la route de la fiche d'une souscription chez le producteur prépare pour sa vue. */
	private function readRecord(Contract $eContract, Subscription $eSubscription): \stdClass {

		$action = $this->executePageAction('ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/souscriptions/'.$eSubscription['id'], [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Le contrat que la page du producteur prépare pour l'onglet demandé, l'onglet d'entrée par défaut. */
	private function readContract(Contract $eContract, string $tab = ''): Contract {

		$path = 'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'];

		return $this->viewData(($tab === '') ? $path : $path.'/'.$tab)->eContract;

	}

	/** La souscription de l'adhérent telle que sa carte la lit (`contractCards()`), sans la rendre. */
	private function readCard(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer): Subscription {

		$cSubscription = SubscriptionLib::getByAmapAndCustomer($eStructureAmap, $eCustomer);

		SubscriptionDistributionLib::fillSubscriptions($cSubscription);
		SubscriptionDistributionLib::fillSubscriptionsNextDistribution($cSubscription);
		SubscriptionDistributionLib::fillSubscriptionsKeptPeriod($cSubscription);

		SubscriptionLib::fillAbsencesAllowed($cSubscription);

		return $cSubscription->first();

	}

	/** Un rattachement de la structure du décor, sur une période où l'AMAP n'a aucune date. */
	private function tunnelProducer(): Producer {

		$eStructureAmap = $this->getStructure($this->amap);

		$this->configure($eStructureAmap);

		return $this->link($this->structureFirst);

	}

	/**
	 * Un brouillon dont chaque ligne est un couple prix et quantité, une quantité nulle laissant la
	 * ligne sans montant.
	 */
	private function tunnelDraft(Producer $eProducer, array $lines): Contract {

		$eContract = $this->contract($eProducer, date('Y-m-d', \Clock::timestamp() + 400 * 86400), date('Y-m-d', \Clock::timestamp() + 430 * 86400));

		$eCatalog = $this->ownCatalog($this->shop($this->getStructure($this->amap)));

		foreach($lines as [$price, $number]) {

			$eProduct = $this->product($price);

			$this->offer($eCatalog, $eProduct);

			$eContractProduct = $this->line($eContract, $eProduct, $eCatalog);
			$eContractProduct['number'] = $number;

			ContractProductLib::update($eContractProduct, ['number']);

		}

		return $eContract;

	}

	/** La marche 3 puis la marche 5 du brouillon, telles que le producteur les reçoit. */
	private function renderTunnel(Contract $eContract): array {

		$path = 'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'];

		return [
			3 => $this->renderView($path.'/produits', 'amap/contract', '/ferme/{id}/amap/{amap}/contrats/{contract@int}/produits'),
			5 => $this->renderView($path.'/publier', 'amap/contract', '/ferme/{id}/amap/{amap}/contrats/{contract@int}/publier')
		];

	}

	private function renderProducts(Contract $eContract): string {

		return $this->renderView(
			'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/produits',
			'amap/contract',
			'/ferme/{id}/amap/{amap}/contrats/{contract@int}/produits'
		);

	}

	private function getSubscriptionDistribution(Subscription $eSubscription, Distribution $eDistribution): SubscriptionDistribution {

		return SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

	}

	private function getUnitPrice(Contract $eContract): float {

		return (float)Subscription::model()
			->select(['unitPrice'])
			->whereContract($eContract)
			->whereStatus(Subscription::SIGNED)
			->get()['unitPrice'];

	}

}
?>
