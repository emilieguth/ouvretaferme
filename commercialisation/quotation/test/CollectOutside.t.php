<?php
namespace quotation;

/**
 * Les fermes hors réseau dans le relevé d'une collecte terminée.
 *
 * Ce qui s'y prouve :
 * 1. la variante avec les fermes hors réseau contient la variante sans, et compte en plus les seules
 *    fermes des départements de la collecte qui ne sont pas membres du réseau ;
 * 2. un membre n'y entre jamais par son prix départemental, qu'il contribue ou non, ni une ferme
 *    d'un département que la collecte ne couvre pas ;
 * 3. le seuil du réseau se juge sur l'ensemble, réseau et hors réseau confondus ;
 * 4. le calcul lit les réponses que le gel a copiées : ce que la collecte couvre se décide à la
 *    copie, et une copie refaite sur un périmètre plus large reprend les fermes qu'il ajoute ;
 * 5. le gel écrit les deux variantes et reprend le choix du réseau avec ses autres réglages ;
 * 6. les changements qu'apportent les fermes hors réseau sont classés par écart, les cotations
 *    nouvelles à part ;
 * 7. le gel garde, pour chaque variante, le plus bas et le plus haut prix de la série, que seule la
 *    lecture de l'administrateur charge ; la reprise les repose sans créer de ligne, sauf sur la
 *    variante hors réseau d'un relevé parti, dont les réponses sont effacées.
 *
 * Le choix posé sur une collecte, et sa fenêtre, s'éprouvent avec la reconstruction du relevé
 * (`CollectRebuildTest`).
 *
 * ⚠️ **Double comptage déclaré.** Une ferme qui répond sans compte au réseau et dont un compte de
 * Ouvretaferme hors réseau porte aussi un prix départemental pèse deux fois : rien ne relie une
 * réponse sans compte à une structure. Le cas n'est pas éprouvé ici, il est accepté par la planche.
 *
 * Décor : `CommunityDecorTest`, dont les trois fermes semées sont les membres du réseau. Les
 * fermes hors réseau ne sont que des identifiants, portés par les lignes de détail semées : le
 * calcul n'en lit pas d'autre colonne, et une ferme ne se sème pas dans la transaction,
 * `StructureLib::create()` émettant un `CREATE DATABASE`.
 *
 * L'heure est figée : la cotation doit être en saison au jour d'arrêt.
 *
 * Lancement : dev/test package=quotation file=CollectOutside
 */
class CollectOutsideTest extends CommunityDecorTest {

	const EMAIL_PREFIX = 'zztest.horsreseau';

	const NOW = '2026-06-15 10:00:00';

	/** Le jour d'arrêt des collectes du test, la veille de `NOW`. */
	const ENDS_AT = '2026-06-14';

	const POSTCODE = '69003';
	const DEPARTMENT = '69';
	const DEPARTMENT_OTHER = '24';

	private function getMinimum(): int {
		return \structure\CommunityLib::getByStructure($this->eStructureNetwork)['quotationMinimum'];
	}

	/** Une cotation active du référentiel, en saison au mois d'arrêt. */
	private function getQuotation(): Quotation {

		return $this->getQuotationBaseInSeason((int)mb_substr(self::ENDS_AT, 5, 2));

	}

	/**
	 * Des fermes hors réseau, réduites à leur identifiant, pris au sommet de `int32` : la table en
	 * est loin (1 000 915 au 2026-10-04), et aucune ne peut donc être membre du réseau du décor.
	 */
	private function getStructuresOutside(int $count): array {
		return array_map(fn(int $rank) => new \structure\Structure(['id' => 2147483000 + $rank]), range(1, $count));
	}

	private function seedResponses(int $count, string $postcode = self::POSTCODE): \Collection {

		$cResponse = new \Collection();
		$eCountry = \user\Country::model()->select(['id', 'code'])->whereCode('FR')->get();

		for($rank = 1; $rank <= $count; $rank++) {

			// `build()` aurait exigé un nom, une adresse et un code postal valides, ce que ces valeurs
			// sont ; le décor les pose en direct parce qu'il n'a aucun `$_POST` à valider.
			$eResponse = new Response([
				'community' => $this->eStructureNetwork,
				'name' => 'zzTest hors réseau '.$rank,
				'email' => self::EMAIL_PREFIX.'.'.$postcode.'.'.$rank.'@example.org',
				'legalPostcode' => $postcode,
				'legalCountry' => $eCountry,
				'organic' => Response::YES,
			]);

			ResponseLib::create($eResponse);

			$cResponse[$eResponse['id']] = $eResponse;

		}

		return $cResponse;

	}

	/**
	 * Le détail du réseau pour ces réponses : une ligne au réseau et une au département du réseau,
	 * comme l'agrégation les écrit.
	 */
	private function seedNetwork(Quotation $eQuotation, \Collection $cResponse, float $price): void {

		$areas = [
			Reference::COMMUNITY => (string)$this->eStructureNetwork['id'],
			Reference::COMMUNITY_DEPARTMENT => QuotationSetting::getCommunityArea($this->eStructureNetwork['id'], self::DEPARTMENT),
		];

		foreach($cResponse as $eResponse) {
			foreach($areas as $level => $area) {
				$this->seedDaily($eQuotation, new \structure\Structure(), $eResponse, $level, $area, $price);
			}
		}

	}

	/** Le prix départemental d'une ferme, seul niveau où une ferme hors réseau se lit. */
	private function seedDepartment(Quotation $eQuotation, \structure\Structure $eStructure, string $department, float $price): void {
		$this->seedDaily($eQuotation, $eStructure, new Response(), Reference::DEPARTMENT, $department, $price);
	}

	private function seedDaily(Quotation $eQuotation, \structure\Structure $eStructure, Response $eResponse, string $level, string $area, float $price): void {

		// `build()` ne vaut que pour un formulaire : cette table s'écrit par insertion de collection
		// dans le produit aussi, et le XOR des deux porteurs est tenu ici.
		ReferenceDailyLib::create(new ReferenceDaily([
			'date' => self::ENDS_AT,
			'structure' => $eStructure,
			'response' => $eResponse,
			'quotation' => $eQuotation,
			'type' => Reference::PRIVATE,
			'level' => $level,
			'area' => $area,
			'organic' => ReferenceDaily::YES,
			'membership' => FALSE,
			'active' => FALSE,
			'productPrice' => $price,
		]));

	}

	/** Une collecte terminée la veille, bornée au département des réponses semées. */
	private function seedEndedCollect(): Collect {

		$eCollect = $this->seedCollect(self::ENDS_AT, TRUE, 'zzTest collecte hors réseau');

		// Le périmètre est posé sur l'élément et non écrit : c'est lui que le calcul lit, et
		// laisser la collecte viser tout le réseau ferait dépendre les départements couverts de
		// ceux des fermes du décor.
		$eCollect['departments'] = [self::DEPARTMENT];

		return $eCollect;

	}

	private function getExclusions(): array {
		return CommunityLib::getExclusions($this->eStructureNetwork);
	}

	/**
	 * Ce que le gel fait avant de calculer, sans passer par lui : il copie les réponses que le
	 * périmètre retient et pose les réglages du réseau. Une copie déjà faite est d'abord retirée,
	 * pour qu'un périmètre changé se relise.
	 */
	private function copyAnswers(Collect $eCollect): void {

		CollectDailyLib::deleteByCollect($eCollect);
		CollectDailyLib::freezeCollect($eCollect, ReferenceLib::getCollectRows($eCollect));

		CollectLib::applyCommunitySettings($eCollect, \structure\CommunityLib::getByStructure($this->eStructureNetwork));

	}

	/** Les prix du réseau, tous modes de production confondus, d'une variante de la collecte. */
	private function getPrices(Collect $eCollect, bool $outside): \Collection {

		$grid = ReferenceLib::getGridByCollect($eCollect, $this->getExclusions(), $outside);

		return $grid[(string)$this->eStructureNetwork['id']][Reference::ALL] ?? new \Collection();

	}

	/** Le décor commun à la plupart des méthodes : rend la cotation, ou une cotation vide. */
	private function start(): Quotation {

		if($this->assertSeed() === FALSE) {
			return new Quotation();
		}

		$this->setClock(self::NOW);

		ReferenceLib::forgetCommunities();

		return $this->getQuotation();

	}

	public function testOutsideVariantContainsTheNetwork(): void {

		$eQuotation = $this->start();

		if($eQuotation->empty()) {
			return;
		}

		$minimum = $this->getMinimum();
		$id = $eQuotation['id'];
		$network = (string)$this->eStructureNetwork['id'];
		$rhone = QuotationSetting::getCommunityArea($this->eStructureNetwork['id'], self::DEPARTMENT);

		$this->seedNetwork($eQuotation, $this->seedResponses($minimum), 3.0);

		[$eStructureFirst, $eStructureSecond, $eStructureElsewhere] = $this->getStructuresOutside(3);

		$this->seedDepartment($eQuotation, $eStructureFirst, self::DEPARTMENT, 3.0);
		$this->seedDepartment($eQuotation, $eStructureSecond, self::DEPARTMENT, 3.0);
		$this->seedDepartment($eQuotation, $eStructureElsewhere, self::DEPARTMENT_OTHER, 3.0);

		// Les membres du réseau portent aussi un prix départemental, contributeur ou non.
		$this->seedDepartment($eQuotation, $this->producers[self::NAME_PRODUCER_FIRST], self::DEPARTMENT, 3.0);
		$this->seedDepartment($eQuotation, $this->producers[self::NAME_PRODUCER_SILENT], self::DEPARTMENT, 3.0);

		$eCollect = $this->seedEndedCollect();

		$this->copyAnswers($eCollect);

		$cQuotationWithout = $this->getPrices($eCollect, FALSE);
		$cQuotationWith = $this->getPrices($eCollect, TRUE);

		$this->assertEquals($minimum, $cQuotationWithout[$id]['resultPrivate']['n'], 'sans les fermes hors réseau, le réseau ne compte que ses réponses');
		$this->assertEquals($minimum + 2, $cQuotationWith[$id]['resultPrivate']['n'], 'avec, il compte en plus les deux fermes hors réseau du Rhône, ni les membres ni la Dordogne');

		[$grid, $outsideStructures] = ReferenceLib::getFreezeByCollect($eCollect, $this->getExclusions(), TRUE);

		$this->assertEquals(2, $outsideStructures, 'le compte des fermes hors réseau ne retient que celles qui pèsent');
		$this->assertEquals($minimum + 2, $grid[$network][Reference::ALL][$id]['resultPrivate']['n'], 'la grille compte les fermes hors réseau au réseau');
		$this->assertEquals($minimum + 2, $grid[$rhone][Reference::ALL][$id]['resultPrivate']['n'], 'et au département du réseau où elles sont');

		// La preuve que le périmètre décide, et qu'il se décide à la copie : étendu à la Dordogne,
		// la troisième ferme n'entre qu'une fois la copie refaite.
		$eCollect['departments'] = [self::DEPARTMENT, self::DEPARTMENT_OTHER];

		$this->assertEquals($minimum + 2, $this->getPrices($eCollect, TRUE)[$id]['resultPrivate']['n'], 'le calcul relit la copie, pas le périmètre posé depuis');

		$this->copyAnswers($eCollect);

		$this->assertEquals($minimum + 3, $this->getPrices($eCollect, TRUE)[$id]['resultPrivate']['n'], 'copiée sur la Dordogne aussi, la collecte reprend la ferme de Dordogne');

	}

	public function testMinimumOnTheWhole(): void {

		$eQuotation = $this->start();

		if($eQuotation->empty()) {
			return;
		}

		$id = $eQuotation['id'];

		$this->seedNetwork($eQuotation, $this->seedResponses($this->getMinimum() - 1), 3.0);

		[$eStructureOutside] = $this->getStructuresOutside(1);

		$this->seedDepartment($eQuotation, $eStructureOutside, self::DEPARTMENT, 3.0);

		$eCollect = $this->seedEndedCollect();

		$this->copyAnswers($eCollect);

		$this->assertFalse($this->getPrices($eCollect, FALSE)->offsetExists($id), 'une réponse sous le seuil ne publie rien sans les fermes hors réseau');
		$this->assertTrue($this->getPrices($eCollect, TRUE)->offsetExists($id), 'et la ferme hors réseau atteint le seuil, jugé sur l\'ensemble');

	}

	public function testChangesShowNewQuotations(): void {

		$cQuotationWithout = new \Collection();
		$cQuotationWith = new \Collection();

		$eUnit = new \product\Unit(['singular' => 'kg']);

		// Douze prix qui bougent, d'autant plus que le rang monte, et sept cotations que seules les
		// fermes hors réseau font publier.
		for($rank = 1; $rank <= 12; $rank++) {
			$cQuotationWithout[$rank] = new Quotation(['id' => $rank, 'resultPrivate' => ['n' => 5, 'price' => 2.0]]);
			$cQuotationWith[$rank] = new Quotation(['id' => $rank, 'name' => 'Déplacée '.$rank, 'unit' => $eUnit, 'resultPrivate' => ['n' => 6, 'price' => 2.0 + $rank / 10]]);
		}

		for($rank = 101; $rank <= 107; $rank++) {
			$cQuotationWith[$rank] = new Quotation(['id' => $rank, 'name' => 'Nouvelle '.$rank, 'unit' => $eUnit, 'resultPrivate' => ['n' => 3, 'price' => 4.0]]);
		}

		// Et deux cotations que le relevé publié porte et que l'autre ne publie plus.
		for($rank = 201; $rank <= 202; $rank++) {
			$cQuotationWithout[$rank] = new Quotation(['id' => $rank, 'name' => 'Retirée '.$rank, 'unit' => $eUnit, 'resultPrivate' => ['n' => 5, 'price' => 3.0]]);
		}

		$changes = CollectLib::getChanges($cQuotationWithout, $cQuotationWith);

		$this->assertEquals(12, count($changes['moved']), 'les prix qui bougent');
		$this->assertEquals(7, count($changes['new']), 'et les cotations nouvelles, à part');
		$this->assertEquals(2, count($changes['removed']), 'et celles qui ne sont plus publiées, à part');
		$this->assertEquals(NULL, $changes['removed'][0]['after'], 'sans prix après');
		$this->assertEquals(12, $changes['moved'][0]['eQuotation']['id'], 'le plus grand écart en tête');

	}

	public function testFreezeKeepsBothVariants(): void {

		$eQuotation = $this->start();

		if($eQuotation->empty()) {
			return;
		}

		$minimum = $this->getMinimum();
		$id = $eQuotation['id'];

		$this->seedNetwork($eQuotation, $this->seedResponses($minimum), 3.0);

		foreach($this->getStructuresOutside(2) as $eStructure) {
			$this->seedDepartment($eQuotation, $eStructure, self::DEPARTMENT, 9.0);
		}

		$eCollect = $this->seedEndedCollect();

		// `freeze()` relit la collecte en base : son périmètre s'y écrit. Une écriture directe, la
		// collecte n'ayant pas de formulaire de périmètre une fois terminée.
		Collect::model()->update($eCollect, ['departments' => [self::DEPARTMENT]]);

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);
		$eCommunity['quotationOutside'] = TRUE;
		\structure\CommunityLib::update($eCommunity, ['quotationOutside']);

		// `freeze()` et non `freezeCollect()`, privée : le gel passe par son point d'entrée réel. Il
		// gèle au passage toutes les collectes terminées de la dev, dans la transaction de la
		// méthode, que `tearDown()` annule.
		CollectLib::freeze();

		$eCollectFrozen = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$this->assertTrue($eCollectFrozen->isFrozen(), 'la collecte terminée est gelée');
		$this->assertEquals(TRUE, $eCollectFrozen['outside'], 'et reprend le choix du réseau, faute de réglages posés sur elle');
		$this->assertEquals($minimum, $eCollectFrozen['minimum'], 'avec son seuil, que la collecte garde désormais pour elle');
		$this->assertEquals(2, $eCollectFrozen['outsideStructures'], 'avec le compte des fermes hors réseau retenues');

		$this->assertEquals($minimum + 2, CollectPriceLib::getByCollect($eCollectFrozen)[$id]['resultPrivate']['n'], 'la page lit la variante que le réseau a choisie, avec les fermes hors réseau');

		$eCollectFrozen['outside'] = FALSE;

		$this->assertEquals($minimum, CollectPriceLib::getByCollect($eCollectFrozen)[$id]['resultPrivate']['n'], 'l\'autre choix lit l\'autre variante, gelée elle aussi, sans rien recalculer');

	}

	public function testFreezeKeepsTheExtremes(): void {

		$eQuotation = $this->start();

		if($eQuotation->empty()) {
			return;
		}

		$id = $eQuotation['id'];

		$this->seedNetwork($eQuotation, $this->seedResponses($this->getMinimum()), 3.0);

		foreach($this->getStructuresOutside(2) as $eStructure) {
			$this->seedDepartment($eQuotation, $eStructure, self::DEPARTMENT, 9.0);
		}

		$eCollect = $this->seedEndedCollect();

		// Même décor que `testFreezeKeepsBothVariants()`, et pour la même raison.
		Collect::model()->update($eCollect, ['departments' => [self::DEPARTMENT]]);

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);
		$eCommunity['quotationOutside'] = TRUE;
		\structure\CommunityLib::update($eCommunity, ['quotationOutside']);

		CollectLib::freeze();

		$eCollect = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$readExtremes = function(bool $outside) use ($eCollect, $id): array {
			$eCollect['outside'] = $outside;
			$result = CollectPriceLib::getByCollect($eCollect, TRUE)[$id]['resultPrivate'];
			return [$result['lowest'], $result['highest']];
		};

		$this->assertFalse(array_key_exists('lowest', CollectPriceLib::getByCollect($eCollect)[$id]['resultPrivate']), 'la lecture par défaut, celle du membre et du PDF, ne porte pas les extrêmes');

		// La sélection est privée, et c'est elle qui tient la donnée hors de la page du membre :
		// un résultat sans les clés ne dirait pas que les colonnes n'ont pas été lues.
		$getCollectSelection = new \ReflectionMethod(CollectPriceLib::class, 'getCollectSelection');
		$readColumns = fn(bool $extremes) => array_values(array_filter(
			$getCollectSelection->invoke(NULL, $extremes),
			fn($property) => in_array($property, ['productLowest', 'productHighest'], TRUE)
		));

		$this->assertEquals(
			[[], ['productLowest', 'productHighest']],
			[$readColumns(FALSE), $readColumns(TRUE)],
			'et ne lit pas leurs colonnes, que seule la lecture de l\'administrateur charge'
		);
		$this->assertEquals([3.0, 9.0], $readExtremes(TRUE), 'la variante hors réseau garde les extrêmes de toute sa série, fermes hors réseau comprises');
		$this->assertEquals([3.0, 3.0], $readExtremes(FALSE), 'et la variante du réseau ses propres extrêmes');

		CollectLib::markReported($eCollect);

		$eCollect = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$cCollectPrice = CollectPrice::model()
			->select(['id'])
			->whereCollect($eCollect)
			->getCollection();

		foreach($cCollectPrice as $eCollectPrice) {
			$eCollectPrice['productLowest'] = NULL;
			$eCollectPrice['productHighest'] = NULL;
			CollectPriceLib::update($eCollectPrice, ['productLowest', 'productHighest']);
		}

		CollectLib::rebuildExtremes();

		$this->assertEquals([3.0, 3.0], $readExtremes(FALSE), 'la reprise repose les extrêmes de la variante du réseau');
		$this->assertEquals([NULL, NULL], $readExtremes(TRUE), 'et laisse vide la variante hors réseau d\'un relevé parti, que ses réponses restantes rendraient plus étroite');
		$this->assertEquals($cCollectPrice->count(), CollectPrice::model()->whereCollect($eCollect)->count(), 'sans créer de ligne');

	}

}
?>
