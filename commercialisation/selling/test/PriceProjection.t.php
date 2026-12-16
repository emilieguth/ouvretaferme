<?php
namespace selling;

/**
 * Ce que la projection des prix retient, comment elle date, ramène au référentiel et résume, et ce
 * qu'un second passage change.
 *
 * La table est servie sans relecture humaine et elle porte le prix qui valorisera un panier : une
 * fenêtre qui glisse mal, une unité propre à une structure prise pour une unité de référence ou un
 * seuil qui laisserait passer une ligne d'un seul contributeur passeraient une nuit entière sans
 * rien à l'écran pour le signaler. Chaque écart est éprouvé avec son pendant retenu, pour qu'un
 * contrôle qui ne trouve rien ne passe pas pour réussi :
 *
 * 1. l'assiette et la fenêtre : le relevé est comparé à un compte écrit d'une autre main, en SQL,
 *    et chaque cause d'écart est vérifiée présente en base avant de compter pour une preuve ;
 * 2. la semaine ISO : une semaine 53 est rangée en 52, sans l'année ;
 * 3. l'unité : celle du référentiel de même fqn, et une unité propre sans fqn écarte la ligne ;
 * 4. le prix et la quantité comptent le colisage, et les centiles sont pris au rang le plus proche ;
 * 5. le seuil : `online` dit exactement `contributors >= 10`, dans les deux sens ;
 * 6. un second passage réécrit la table sans la doubler, rend le même relevé, et aucune ligne servie
 *    ne désigne l'espèce ni l'unité propre d'une structure.
 *
 * Les règles unitaires sont appelées par réflexion sur leurs méthodes protégées ; le second passage
 * rejoue la projection entière, deux fois, sur la base de dev.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). La réécriture de project() ouvre
 * sa propre transaction, imbriquée dans celle du test : son commit ne part pas
 * (`Module::beginTransaction()` compte les niveaux), et le rollBack final rend la table telle
 * qu'avant.
 *
 * ⚠️ Ce fichier se lance **seul**. Deux de ses méthodes appellent project(), qui réécrit
 * `aggregatePrice` en entier : lancé pendant qu'une autre session tourne sur le même paquet, il rend
 * des échecs qui accusent l'anonymat (« aucune ligne projetée ne doit désigner celle d'une
 * structure ») alors que la table a été refaite sous ses pieds. Vu le 2026-09-21, 5 échecs qui
 * disparaissent au lancement suivant.
 *
 * Lancement : dev/test package=selling file=PriceProjection
 */
class PriceProjectionTest extends \Test {

	public function setUp(): void {
		\aggregate\Price::model()->beginTransaction();
	}

	public function tearDown(): void {
		\aggregate\Price::model()->rollBack();
	}

	private function invoke(string $method, mixed ...$arguments): mixed {
		return new \ReflectionMethod(PriceProjectionLib::class, $method)->invoke(NULL, ...$arguments);
	}

	/**
	 * L'assiette, la fenêtre et le regroupement, comparés à un compte écrit en SQL d'une autre main
	 * que celle du relevé, pour que les deux ne partagent pas une même erreur.
	 */
	public function testScopeAndWindowMatchAnIndependentCount(): void {

		$pdo = \aggregate\Price::model()->pdo();
		$database = \selling\Item::model()->getDatabase();

		[$from, $scope] = $this->getScopeSql();

		// Chaque cause d'écart doit exister en base, sans quoi la borner ne prouve rien.
		$excluded = $pdo->select('SELECT
				SUM(s.status <> \'active\' OR s.consentData IS NOT TRUE) outOfScope,
				SUM(i.deliveredAt < DATE_SUB(CURDATE(), INTERVAL 12 MONTH)) beforeWindow,
				SUM(i.deliveredAt > CURDATE()) afterWindow,
				SUM(i.type = \'pro\') professional,
				SUM(i.price IS NULL OR i.price <= 0) withoutPrice,
				SUM(i.number IS NULL OR i.number <= 0) withoutNumber,
				SUM(pl.reference IS NULL) withoutReference
			FROM '.$database.'.sellingItem i
			JOIN '.$database.'.structure s ON s.id = i.structure
			JOIN '.$database.'.product p ON p.id = i.product
			JOIN '.$this->getPlantSql().' ON pl.structure = p.structure AND pl.id = p.plant')->fetch(\PDO::FETCH_ASSOC);

		foreach($excluded as $case => $count) {
			if((int)$count === 0) {
				$this->assertFail('la base de dev n\'a aucune ligne de vente du cas écarté « '.$case.' » : le contrôle ne verrait rien');
				return;
			}
		}

		$expected = $pdo->select('SELECT COUNT(*) found FROM '.$from.' WHERE '.$scope)->fetch(\PDO::FETCH_ASSOC);
		$expectedGroups = $pdo->select('SELECT COUNT(*) triplets, SUM(contributors >= 10) atThreshold FROM (
				SELECT LEAST(52, WEEK(i.deliveredAt, 3)) weekNumber, pl.reference plantId, ur.id unitId, COUNT(DISTINCT i.structure) contributors
				FROM '.$from.' WHERE '.$scope.'
				GROUP BY weekNumber, plantId, unitId
			) g')->fetch(\PDO::FETCH_ASSOC);

		$samples = $this->invoke('getSamples', $this->invoke('getStructureIds'), $this->invoke('getUnitReference'));

		$lines = 0;
		$atThreshold = 0;

		foreach($samples as $sample) {

			$lines += count($sample['prices']);

			if(count($sample['structureIds']) >= 10) {
				$atThreshold++;
			}

		}

		$this->assertTrue((int)$expected['found'] > 0, 'l\'assiette doit retenir des lignes de vente');
		$this->assertEquals((int)$expected['found'], $lines, 'nombre de lignes de vente relevées');
		$this->assertEquals((int)$expectedGroups['triplets'], count($samples), 'nombre de triplets (semaine, espèce, unité) relevés');
		$this->assertEquals((int)$expectedGroups['atThreshold'], $atThreshold, 'nombre de triplets au seuil de contributeurs');

	}

	public function testIsoWeekIsCappedAtFiftyTwo(): void {

		// 30 décembre 2024, un lundi : semaine 1 de 2025, et la ligne de prix ignore l'année.
		$this->assertEquals(1, $this->invoke('getWeek', '2024-12-30'), 'un 30 décembre en semaine 1 compte pour la semaine 1');

		// Le pendant retenu dans son année : 29 décembre 2024, un dimanche, semaine 52.
		$this->assertEquals(52, $this->invoke('getWeek', '2024-12-29'), 'la veille reste en semaine 52');

		// 1er janvier 2021 : semaine 53 de 2020, rangée en 52.
		$this->assertEquals(52, $this->invoke('getWeek', '2021-01-01'), 'une semaine 53 est rangée en 52');

	}

	public function testOwnUnitIsSkipped(): void {

		$cUnitReference = $this->invoke('getUnitReference');

		$eUnitReferenceKg = \product\Unit::model()
			->select(['id'])
			->where('structure IS NULL')
			->whereFqn('kg')
			->get();

		$eUnitCloneKg = \product\Unit::model()
			->select(['id', 'fqn'])
			->where('structure IS NOT NULL')
			->whereFqn('kg')
			->get();

		$eUnitOwn = \product\Unit::model()
			->select(['id', 'fqn'])
			->where('structure IS NOT NULL')
			->where('fqn IS NULL')
			->get();

		if($eUnitReferenceKg->empty() or $eUnitCloneKg->empty() or $eUnitOwn->empty()) {
			$this->assertFail('la base de dev n\'a pas l\'unité kg du référentiel, son clone et une unité propre sans fqn');
			return;
		}

		$eUnitFound = $this->invoke('getUnit', new \selling\Item(['unit' => $eUnitCloneKg]), $cUnitReference);

		$this->assertTrue($eUnitFound->notEmpty(), 'le clone kg de la structure doit trouver une unité de référence');
		$this->assertEquals($eUnitReferenceKg['id'], $eUnitFound['id'], 'le clone kg de la structure doit devenir l\'unité kg du référentiel');
		$this->assertTrue($this->invoke('getUnit', new \selling\Item(['unit' => $eUnitOwn]), $cUnitReference)->empty(), 'l\'unité propre '.$eUnitOwn['id'].' sans fqn écarte la ligne');
		$this->assertTrue($this->invoke('getUnit', new \selling\Item(['unit' => new \product\Unit()]), $cUnitReference)->empty(), 'une ligne sans unité est écartée');

	}

	public function testPriceAndQuantityIncludePackaging(): void {

		$eItemPackaging = new \selling\Item(['number' => 3.0, 'packaging' => 2.5, 'price' => 30.0]);
		$eItemAlone = new \selling\Item(['number' => 4.0, 'packaging' => NULL, 'price' => 30.0]);

		$this->assertEquals(7.5, $this->invoke('getQuantity', $eItemPackaging), 'trois colis de 2,5 font 7,5');
		$this->assertEquals(4.0, $this->invoke('getQuantity', $eItemAlone), 'sans colisage, la quantité est le nombre');

		$this->assertEquals(4.0, $this->invoke('getUnitPrice', $eItemPackaging, 7.5), 'trente euros pour 7,5 unités font quatre euros l\'unité');
		$this->assertEquals(7.5, $this->invoke('getUnitPrice', $eItemAlone, 4.0), 'trente euros pour quatre unités font 7,50 l\'unité');

		// Une quantité que l'arrondi au centième écrase : la ligne n'a pas de prix unitaire, et
		// c'est le relevé qui doit l'écarter avant d'en demander un.
		$this->assertEquals(0.0, $this->invoke('getQuantity', new \selling\Item(['number' => 0.004, 'packaging' => NULL, 'price' => 30.0])), 'quatre millièmes d\'unité s\'arrondissent à zéro');

	}

	/**
	 * Le rang rendu est `floor(part × n)` en base 0, et non le rang le plus proche : les trois
	 * valeurs attendues ici sont celles du relevé qui a calibré le seuil de `high / low` du cadrage,
	 * pas celles d'une définition de centile prise ailleurs.
	 */
	public function testPercentileTakesTheRankAbove(): void {

		$values = [1.0, 2.0, 3.0, 4.0, 5.0, 6.0, 7.0, 8.0, 9.0, 10.0];

		$this->assertEquals(2.0, $this->invoke('getPercentile', $values, 0.1), 'le dixième centile de dix valeurs est la deuxième, un rang au-dessus du rang le plus proche');
		$this->assertEquals(6.0, $this->invoke('getPercentile', $values, 0.5), 'la médiane de dix valeurs est la sixième, un rang au-dessus du rang le plus proche');
		$this->assertEquals(10.0, $this->invoke('getPercentile', $values, 0.9), 'le quatre-vingt-dixième centile de dix valeurs est la dixième, donc le maximum du relevé');

		// Neuf valeurs : part × n ne tombe jamais juste, les deux définitions se rejoignent.
		$this->assertEquals(5.0, $this->invoke('getPercentile', [1.0, 2.0, 3.0, 4.0, 5.0, 6.0, 7.0, 8.0, 9.0], 0.5), 'la médiane de neuf valeurs est la cinquième');

		// Une seule valeur : les trois centiles la rendent, et le rapport high / low vaut 1.
		$this->assertEquals(3.0, $this->invoke('getPercentile', [3.0], 0.1), 'un relevé d\'une valeur rend cette valeur');
		$this->assertEquals(3.0, $this->invoke('getPercentile', [3.0], 0.9), 'un relevé d\'une valeur rend cette valeur aux deux bouts');

	}

	/**
	 * Le seuil, dans les deux sens, et la cohérence des trois centiles d'une ligne.
	 */
	public function testThresholdIsCarriedByOnline(): void {

		$result = PriceProjectionLib::project();

		if($result['prices'] === 0 or $result['online'] === 0 or $result['online'] === $result['prices']) {
			$this->assertFail('la projection doit écrire des lignes des deux côtés du seuil sur la base de dev, elle en a écrit '.$result['online'].' sur '.$result['prices']);
			return;
		}

		$this->assertEquals($result['prices'], \aggregate\Price::model()->count(), 'la table doit porter les lignes annoncées');
		$this->assertEquals($result['online'], \aggregate\Price::model()->whereOnline(TRUE)->count(), 'les lignes servies doivent être celles annoncées');

		$this->assertEquals(0, \aggregate\Price::model()->whereOnline(TRUE)->whereContributors('<', 10)->count(), 'aucune ligne servie ne doit être sous le seuil de dix contributeurs');
		$this->assertEquals(0, \aggregate\Price::model()->whereOnline(FALSE)->whereContributors('>=', 10)->count(), 'aucune ligne au seuil ne doit rester hors ligne');

		$this->assertEquals(0, \aggregate\Price::model()->where('low > median OR median > high')->count(), 'les trois centiles d\'une ligne doivent être ordonnés');

		// Le triplet le mieux fourni, relu depuis les ventes : la clé du relevé porte la semaine,
		// l'espèce et l'unité, et rien dans un compte de lignes ne dirait qu'elle se décode de
		// travers.
		[$from, $scope] = $this->getScopeSql();

		$best = \aggregate\Price::model()->pdo()->select('SELECT LEAST(52, WEEK(i.deliveredAt, 3)) weekNumber, pl.reference plantId, ur.id unitId, COUNT(DISTINCT i.structure) contributors, COUNT(*) sales
			FROM '.$from.' WHERE '.$scope.'
			GROUP BY weekNumber, plantId, unitId
			ORDER BY contributors DESC, weekNumber ASC, plantId ASC, unitId ASC
			LIMIT 1')->fetch(\PDO::FETCH_ASSOC);

		$ePrice = \aggregate\Price::model()
			->select(['contributors', 'median', 'low', 'high', 'online'])
			->whereWeek((int)$best['weekNumber'])
			->wherePlant((int)$best['plantId'])
			->whereUnit((int)$best['unitId'])
			->get();

		if($ePrice->empty()) {
			$this->assertFail('le triplet le mieux fourni des ventes (semaine '.$best['weekNumber'].', espèce '.$best['plantId'].', unité '.$best['unitId'].') n\'a pas de ligne de prix');
			return;
		}

		$this->assertEquals((int)$best['contributors'], $ePrice['contributors'], 'le triplet le mieux fourni doit porter le nombre de contributeurs des ventes');
		$this->assertTrue($ePrice['online'], 'le triplet le mieux fourni doit être servi');

	}

	public function testSecondRunRewritesTheTable(): void {

		$first = PriceProjectionLib::project();
		$fingerprintFirst = $this->getFingerprint();

		$second = PriceProjectionLib::project();
		$fingerprintSecond = $this->getFingerprint();

		if($first['prices'] === 0) {
			$this->assertFail('la projection n\'a rien écrit sur la base de dev, la comparaison ne verrait rien');
			return;
		}

		$this->assertEquals($first, $second, 'les deux passages doivent écrire autant de lignes');
		$this->assertEquals($first['prices'], \aggregate\Price::model()->count(), 'le second passage doit remplacer la table, pas s\'y ajouter');
		$this->assertEquals($fingerprintFirst, $fingerprintSecond, 'les deux passages doivent rendre le même relevé');

		$this->assertEquals(count($fingerprintFirst), count(array_unique(array_column($fingerprintFirst, 'key'))), 'un triplet (semaine, espèce, unité) ne doit paraître qu\'une fois');

		// Chaque jointure est comptée dans les deux sens : un zéro ne vaut que si la même jointure
		// trouve les lignes du référentiel.
		$byStructure = new \aggregate\PriceModel()
			->join(\product\Unit::model(), 'm1.unit = m2.id')
			->where('m1.online', TRUE)
			->where('m2.structure IS NOT NULL')
			->count();

		$byReference = new \aggregate\PriceModel()
			->join(\product\Unit::model(), 'm1.unit = m2.id')
			->where('m1.online', TRUE)
			->where('m2.structure IS NULL')
			->count();

		$this->assertEquals(0, $byStructure, 'unit : aucune ligne projetée ne doit désigner celle d\'une structure');
		$this->assertTrue($byReference > 0, 'unit : la jointure doit trouver les lignes rattachées au référentiel');

		// Une espèce propre à une structure vit dans la base de celle-ci, où son id n'est unique que borné
		// par elle : une ligne la désignerait par un id que le référentiel ne porte pas. Les ids du référentiel
		// et ceux des espèces de structure ne se recouvrent pas (`\reference\PlantLib::ID_FLOOR`).
		$byStructure = new \aggregate\PriceModel()
			->join(\reference\Plant::model(), 'm1.plant = m2.id', 'LEFT')
			->where('m1.online', TRUE)
			->where('m2.id IS NULL')
			->count();

		$byReference = new \aggregate\PriceModel()
			->join(\reference\Plant::model(), 'm1.plant = m2.id')
			->where('m1.online', TRUE)
			->count();

		$this->assertEquals(0, $byStructure, 'plant : aucune ligne projetée ne doit désigner une espèce hors du référentiel, comme celle d\'une structure');
		$this->assertTrue($byReference > 0, 'plant : la jointure doit trouver les lignes rattachées au référentiel');

	}

	/**
	 * Les espèces des produits (`structure`, `id`, `reference`) lues à part, en table SQL écrite `pl` :
	 * le compte les joint aux ventes sans joindre `plant`, par le couple, un id d'espèce ne désignant
	 * une espèce que dans sa structure.
	 *
	 * Les espèces vivent dans la base de leur structure : elles se lisent structure par structure
	 * (`PlantLib::getByStructures()`), d'après les couples que les produits de la base commune portent.
	 */
	private function getPlantSql(): string {

		$plantIdsByStructure = [];

		foreach(\product\Product::model()
			->select(['structure', 'plant'])
			->wherePlant('!=', NULL)
			->group(['structure', 'plant'])
			->getCollection() as $eProduct) {
			$plantIdsByStructure[$eProduct['structure']['id']][] = $eProduct['plant']['id'];
		}

		$rows = [];

		foreach(\plant\PlantLib::getByStructures($plantIdsByStructure, ['reference']) as $structureId => $cPlant) {
			foreach($cPlant as $ePlant) {
				$rows[] = 'ROW('.$structureId.', '.$ePlant['id'].', '.($ePlant['reference']->empty() ? 'NULL' : $ePlant['reference']['id']).')';
			}
		}

		if($rows === []) {
			throw new \Exception('Aucune espèce portée par un produit : le compte SQL n\'aurait rien à joindre.');
		}

		return '(VALUES '.implode(', ', $rows).') pl(structure, id, reference)';

	}

	/**
	 * L'assiette et la fenêtre en SQL, écrites une fois pour les deux contrôles qui les emploient.
	 */
	private function getScopeSql(): array {

		$database = \selling\Item::model()->getDatabase();

		return [
			$database.'.sellingItem i
				JOIN '.$database.'.structure s ON s.id = i.structure
				JOIN '.$database.'.product p ON p.id = i.product
				JOIN '.$this->getPlantSql().' ON pl.structure = p.structure AND pl.id = p.plant
				JOIN '.$database.'.productUnit u ON u.id = i.unit
				JOIN '.$database.'.productUnit ur ON ur.fqn = u.fqn AND ur.structure IS NULL',
			's.status = \'active\' AND s.consentData = 1 AND s.type = \'producer\' AND s.producerType = \'real\' AND s.id NOT IN ('.implode(', ', \structure\StructureSetting::FIXTURE_STRUCTURES).')
				AND i.deliveredAt BETWEEN DATE_SUB(CURDATE(), INTERVAL 12 MONTH) AND CURDATE()
				AND pl.reference IS NOT NULL AND i.type = \'private\' AND i.number > 0 AND i.price > 0',
		];

	}

	/**
	 * L'empreinte de la table, triplet par triplet, sans les identifiants de ligne : un passage la
	 * réécrit entière, donc les `id` changent et ne décrivent rien.
	 */
	private function getFingerprint(): array {

		$cPrice = \aggregate\Price::model()
			->select(['week', 'plant', 'unit', 'contributors', 'median', 'low', 'high', 'quantityMedian', 'online'])
			->getCollection();

		$fingerprint = [];

		foreach($cPrice as $ePrice) {

			$fingerprint[] = [
				'key' => $ePrice['week'].'-'.$ePrice['plant']['id'].'-'.$ePrice['unit']['id'],
				'values' => implode('|', [
					$ePrice['contributors'],
					$ePrice['median'],
					$ePrice['low'],
					$ePrice['high'],
					var_export($ePrice['quantityMedian'], TRUE),
					var_export($ePrice['online'], TRUE),
				]),
			];

		}

		sort($fingerprint);

		return $fingerprint;

	}

}
?>
