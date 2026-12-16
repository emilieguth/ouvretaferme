<?php
namespace selling;

/**
 * Ce que la projection des saisons de vente retient, comment elle somme et applique le seuil, et ce
 * qu'un second passage change.
 *
 * La table module la part de chaque espèce dans les paniers proposés, sans relecture humaine : une
 * revente comptée comme une production, une ligne de caisse comptée deux fois ou un seuil qui
 * laisserait passer une case de neuf structures passeraient des nuits entières sans rien à l'écran
 * pour le signaler. Chaque écart est éprouvé avec son pendant retenu, pour qu'un contrôle qui ne
 * trouve rien ne passe pas pour réussi :
 *
 * 1. l'assiette et la fenêtre : les cases sont comparées, une à une, à un compte écrit d'une autre
 *    main en SQL, et chaque cause d'écart est vérifiée présente en base, toutes les autres
 *    conditions de l'assiette remplies, avant de compter pour une preuve ;
 * 2. une vente à un professionnel compte, au montant TTC ;
 * 3. le seuil : une case est écrite si et seulement si elle réunit au moins 10 structures et 3 % des
 *    structures du relevé, sur des cases semées qui ne passent que l'une des deux bornes ;
 * 4. l'anonymat de la table réelle : aucune ligne de `Sale` ni de `SaleTotal` ne porte le chiffre
 *    de moins de structures que le seuil, alors que le relevé porte bien de telles cases ;
 * 5. les totaux écrits somment toutes les cases, écrites ou non, comparés à un compte SQL ;
 * 6. un second passage réécrit les deux tables sans les doubler et rend les mêmes lignes.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(), dans laquelle la transaction de
 * project() s'imbrique sans commit (`Module::beginTransaction()` compte les niveaux).
 *
 * ⚠️ Ce fichier se lance **seul**, pour la raison écrite sur PriceProjectionTest : deux de ses
 * méthodes réécrivent `aggregateSale` et `aggregateSaleTotal` en entier.
 *
 * Lancement : dev/test package=selling file=SaleProjection
 */
class SaleProjectionTest extends \Test {

	public function setUp(): void {
		\aggregate\Sale::model()->beginTransaction();
	}

	public function tearDown(): void {
		\aggregate\Sale::model()->rollBack();
	}

	private function invoke(string $method, mixed ...$arguments): mixed {
		return new \ReflectionMethod(SaleProjectionLib::class, $method)->invoke(NULL, ...$arguments);
	}

	/**
	 * Les cases, comparées une à une à un compte SQL qui lit l'assiette par des jointures, là où la
	 * projection la lit par des sous-requêtes.
	 */
	public function testScopeMatchesAnIndependentCount(): void {

		$pdo = \aggregate\Sale::model()->pdo();

		[$from, $conditions] = $this->getScopeSql();

		// Chaque cas écarté, compté parmi les lignes qui remplissent toutes les autres conditions :
		// c'est seulement là qu'une condition oubliée changerait le résultat.
		$cases = [
			'structure hors assiette' => [['structure'], 's.consentData IS NOT TRUE'],
			'avant la fenêtre' => [['window'], 'i.deliveredAt < DATE_SUB(CURDATE(), INTERVAL 12 MONTH)'],
			'vente non livrée' => [['delivered'], 'i.status <> \'delivered\''],
			'ligne de caisse reprise (sale-market)' => [['profile'], 'i.profile = \'sale-market\''],
			'achat (purchase)' => [['profile'], 'i.profile = \'purchase\''],
			'ingrédient d\'une composition' => [['ingredient'], 'i.ingredientOf IS NOT NULL'],
			'revente' => [['resale'], 'i.distribution = \'resale\''],
			'espèce sans référence' => [['reference'], 'pl.reference IS NULL'],
			// La ligne d'un panier composé n'a pas de condition propre : son produit n'a pas
			// d'espèce, et c'est ce que le dernier contrôle de cette méthode vérifie sur toute la table.
			'ligne d\'un panier composé' => [['product', 'reference'], 'i.composition IS NOT NULL'],
		];

		$sums = [];

		foreach($cases as $case => [$broken, $predicate]) {
			$others = array_diff_key($conditions, array_fill_keys($broken, TRUE));
			$sums[] = 'SUM(('.implode(') AND (', $others).') AND ('.$predicate.')) `'.$case.'`';
		}

		$excluded = $pdo->select('SELECT '.implode(', ', $sums).' FROM '.$from)->fetch(\PDO::FETCH_ASSOC);

		foreach($excluded as $case => $count) {
			if((int)$count === 0) {
				$this->assertFail('la base de dev n\'a aucune ligne du cas écarté « '.$case.' » qui remplisse le reste de l\'assiette : le contrôle ne verrait rien');
				return;
			}
		}

		$expected = [];

		foreach($pdo->select('SELECT pl.reference plantId, MONTH(i.deliveredAt) month, COUNT(DISTINCT i.structure) contributors, ROUND(SUM(i.netPriceIncludingVat), 2) amount
			FROM '.$from.' WHERE ('.implode(') AND (', $conditions).')
			GROUP BY plantId, month')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
			$expected[$row['plantId'].'-'.$row['month']] = $row['contributors'].'|'.$row['amount'];
		}

		// Toutes les cases, écrites ou non : l'assiette se juge avant le seuil.
		$cells = $this->invoke('getCells', PriceProjectionLib::getStructureIds());

		$found = [];

		foreach($cells as $plantId => $months) {
			foreach($months as $month => $cell) {
				$found[$plantId.'-'.$month] = count($cell['structureIds']).'|'.number_format($this->invoke('getCents', $cell['amount']) / 100, 2, '.', '');
			}
		}

		ksort($expected);
		ksort($found);

		$this->assertTrue(count($expected) > 0, 'l\'assiette doit retenir des lignes de vente');
		$this->assertEquals([], array_keys(array_diff_assoc($expected, $found)), 'cases du compte SQL absentes ou différentes dans la projection');
		$this->assertEquals([], array_keys(array_diff_assoc($found, $expected)), 'cases de la projection absentes ou différentes dans le compte SQL');

		$composedWithPlant = $pdo->select('SELECT COUNT(*) FROM '.$from.' WHERE i.composition IS NOT NULL AND p.profile = \'plant\'')->fetchColumn();

		$this->assertEquals(0, (int)$composedWithPlant, 'la ligne d\'un panier composé ne doit jamais porter un produit d\'espèce, sans quoi l\'assiette compterait un panier composé, qu\'aucune condition propre n\'écarte');

	}

	/**
	 * Une vente à un professionnel entre dans le chiffre, et par son montant TTC : le compte SQL de
	 * testScopeMatchesAnIndependentCount() somme `netPriceIncludingVat` sur tous les types de
	 * client, ce qui ne prouve rien tant qu'aucune ligne professionnelle de l'assiette ne porte un
	 * montant hors taxes différent.
	 */
	public function testProfessionalSaleCountsIncludingVat(): void {

		[$from, $conditions] = $this->getScopeSql();

		$best = \aggregate\Sale::model()->pdo()->select('SELECT pl.reference plantId, MONTH(i.deliveredAt) month, SUM(i.netPriceIncludingVat) amount, SUM(i.netPriceIncludingVat) - SUM(i.price) vat
			FROM '.$from.' WHERE ('.implode(') AND (', $conditions).') AND i.type = \'pro\'
			GROUP BY plantId, month
			ORDER BY vat DESC, plantId ASC, month ASC
			LIMIT 1')->fetch(\PDO::FETCH_ASSOC);

		if($best === FALSE or (float)$best['vat'] <= 0) {
			$this->assertFail('la base de dev n\'a aucune vente professionnelle de l\'assiette dont le TTC diffère du HT : le contrôle ne verrait rien');
			return;
		}

		$cells = $this->invoke('getCells', PriceProjectionLib::getStructureIds());

		$cell = \aggregate\Sale::model()->pdo()->select('SELECT SUM(i.netPriceIncludingVat) * 10000 amount, SUM(IF(i.type = \'private\', i.netPriceIncludingVat, 0)) * 10000 amountPrivate
			FROM '.$from.' WHERE ('.implode(') AND (', $conditions).') AND pl.reference = '.(int)$best['plantId'].' AND MONTH(i.deliveredAt) = '.(int)$best['month'])->fetch(\PDO::FETCH_ASSOC);

		$found = $cells[(int)$best['plantId']][(int)$best['month']]['amount'];

		$this->assertEquals((int)$cell['amount'], $found, 'la case la plus chargée en ventes professionnelles doit porter leur TTC en plus des ventes aux particuliers');
		$this->assertDiffer((int)$cell['amountPrivate'], $found, 'la case ne doit pas se réduire aux ventes aux particuliers');

	}

	/**
	 * Le seuil sur des cases semées : chaque case ne manque qu'une borne, pour que l'oubli de l'une
	 * ou de l'autre se voie.
	 */
	public function testThresholdNeedsBothBounds(): void {

		$cells = [];

		// Cent structures dans le relevé, que la case de remplissage réunit : 3 % font donc 3
		// structures, et la seconde borne ne peut écarter que dans le relevé de 400 plus bas.
		$cells[1][1] = $this->getCell(range(1, 100));
		$cells[2][1] = $this->getCell(range(1, 10));
		$cells[3][1] = $this->getCell(range(1, 9));

		$this->assertEquals(['1-1', '2-1'], $this->getWritten($cells), '10 structures sur 100 passent le seuil, 9 restent dessous même à 9 % du relevé');

		// Quatre cents structures dans le relevé : 3 % font 12 structures.
		$cells[1][1] = $this->getCell(range(1, 400));
		$cells[2][1] = $this->getCell(range(1, 11));
		$cells[4][1] = $this->getCell(range(1, 12));

		$this->assertEquals(['1-1', '4-1'], $this->getWritten($cells), '11 structures sur 400 font 2,75 % et restent sous le seuil de part, 12 font 3 % et passent');

	}

	/**
	 * Sur la table réelle, aucune ligne ne porte le chiffre de moins de structures que le seuil :
	 * `Sale` ne porte que des cases servies, et chaque total de `SaleTotal` couvre au moins une case
	 * servie. Ce qu'un total laisse deviner par différence est vérifié par
	 * CompositionSourceTest::testNoTotalRevealsARemainderBelowThreshold(). Le relevé, lui, porte des cases d'une seule structure, sans quoi
	 * le contrôle ne distinguerait rien.
	 */
	public function testNoRowBelowThreshold(): void {

		$cells = $this->invoke('getCells', PriceProjectionLib::getStructureIds());

		$single = 0;

		foreach($cells as $months) {
			foreach($months as $cell) {
				if(count($cell['structureIds']) === 1) {
					$single++;
				}
			}
		}

		if($single === 0) {
			$this->assertFail('le relevé de dev n\'a aucune case d\'une seule structure : le contrôle ne verrait rien');
			return;
		}

		$result = SaleProjectionLib::project();

		$this->assertEquals($result['sales'], \aggregate\Sale::model()->count(), 'la table doit porter les cases annoncées');
		$this->assertEquals($result['totals'], \aggregate\SaleTotal::model()->count(), 'la table des totaux doit porter les totaux annoncés');
		$this->assertTrue($result['sales'] > 0, 'la projection doit écrire des cases');

		$structuresTotal = \aggregate\SaleTotal::model()
			->whereMonth(NULL)
			->wherePlant(NULL)
			->getValue('contributors');

		$this->assertEquals(1, \aggregate\SaleTotal::model()->whereMonth(NULL)->wherePlant(NULL)->count(), 'un seul total de l\'année');

		foreach(['Sale' => \aggregate\Sale::model(), 'SaleTotal' => \aggregate\SaleTotal::model()] as $module => $mModule) {

			$below = $mModule
				->select(['plant', 'month', 'contributors'])
				->where('contributors < '.\aggregate\CultivationSetting::SLOT_STRUCTURES_MIN.' OR contributors * 100 < '.\aggregate\CultivationSetting::SLOT_STRUCTURES_SHARE_MIN.' * '.$structuresTotal)
				->getCollection();

			$this->assertEquals(0, $below->count(), $module.' : lignes sous le seuil ('.implode(', ', $below->makeArray(fn($e) => $e['plant']['id'].'-'.$e['month'].' à '.$e['contributors'])).')');

		}

	}

	/**
	 * Les totaux, comparés à un compte SQL qui somme toutes les cases de l'assiette arrondies au
	 * centime, et le total d'une espèce comparé aux cases écrites : une espèce qui a des cases sous le
	 * seuil doit peser plus que ses cases écrites, sans quoi les totaux ne les compteraient pas.
	 */
	public function testTotalsCountEveryCell(): void {

		[$from, $conditions] = $this->getScopeSql();

		$cellsSql = 'SELECT pl.reference plantId, MONTH(i.deliveredAt) month, ROUND(SUM(i.netPriceIncludingVat), 2) amount
			FROM '.$from.' WHERE ('.implode(') AND (', $conditions).')
			GROUP BY plantId, month';

		$pdo = \aggregate\Sale::model()->pdo();

		$expectedByMonth = $pdo->select('SELECT month, SUM(amount) FROM ('.$cellsSql.') c GROUP BY month')->fetchAll(\PDO::FETCH_KEY_PAIR);
		$expectedByPlant = $pdo->select('SELECT plantId, SUM(amount) FROM ('.$cellsSql.') c GROUP BY plantId')->fetchAll(\PDO::FETCH_KEY_PAIR);
		$expectedTotal = $pdo->select('SELECT SUM(amount) FROM ('.$cellsSql.') c')->fetchColumn();

		SaleProjectionLib::project();

		$byMonth = [];
		$byPlant = [];
		$total = NULL;

		foreach(\aggregate\SaleTotal::model()->select(['plant', 'month', 'amount'])->getCollection() as $eSaleTotal) {

			if($eSaleTotal['plant']->notEmpty()) {
				$byPlant[$eSaleTotal['plant']['id']] = $eSaleTotal['amount'];
			} else if($eSaleTotal['month'] !== NULL) {
				$byMonth[$eSaleTotal['month']] = $eSaleTotal['amount'];
			} else {
				$total = $eSaleTotal['amount'];
			}

		}

		$this->assertTrue($byMonth !== [] and $byPlant !== [], 'la projection doit écrire des totaux');
		$this->assertEquals(round((float)$expectedTotal, 2), $total, 'le total de l\'année somme toutes les cases');

		foreach($byMonth as $month => $amount) {
			$this->assertEquals(round((float)$expectedByMonth[$month], 2), $amount, 'total du mois '.$month);
		}

		foreach($byPlant as $plantId => $amount) {
			$this->assertEquals(round((float)$expectedByPlant[$plantId], 2), $amount, 'total de l\'espèce '.$plantId);
		}

		$this->assertEquals([], array_keys(array_diff_key($byPlant, $this->getWrittenPlants())), 'aucun total pour une espèce sans case écrite');

		$heavier = 0;

		foreach($this->getWrittenPlants() as $plantId => $written) {
			if(round($byPlant[$plantId] - $written, 2) > 0) {
				$heavier++;
			}
		}

		$this->assertTrue($heavier > 0, 'des espèces doivent peser plus que leurs cases écrites, par leurs cases sous le seuil');

	}

	public function testSecondRunRewritesTheTable(): void {

		$first = SaleProjectionLib::project();
		$fingerprintFirst = $this->getFingerprint();

		$second = SaleProjectionLib::project();
		$fingerprintSecond = $this->getFingerprint();

		if($first['sales'] === 0) {
			$this->assertFail('la projection n\'a rien écrit sur la base de dev, la comparaison ne verrait rien');
			return;
		}

		$this->assertEquals($first, $second, 'les deux passages doivent écrire autant de cases et de totaux');
		$this->assertEquals($first['sales'], \aggregate\Sale::model()->count(), 'le second passage doit remplacer la table, pas s\'y ajouter');
		$this->assertEquals($first['totals'], \aggregate\SaleTotal::model()->count(), 'le second passage doit remplacer les totaux, pas s\'y ajouter');
		$this->assertEquals($fingerprintFirst, $fingerprintSecond, 'les deux passages doivent rendre les mêmes lignes');

		// Une espèce propre à une structure vit dans la base de celle-ci, où son id n'est unique que borné
		// par elle : une case la désignerait par un id que le référentiel ne porte pas. Les ids du référentiel
		// et ceux des espèces de structure ne se recouvrent pas (`\reference\PlantLib::ID_FLOOR`).
		$byStructure = new \aggregate\SaleModel()
			->join(\reference\Plant::model(), 'm1.plant = m2.id', 'LEFT')
			->where('m2.id IS NULL')
			->count();

		$byReference = new \aggregate\SaleModel()
			->join(\reference\Plant::model(), 'm1.plant = m2.id')
			->count();

		$this->assertEquals(0, $byStructure, 'aucune case ne doit désigner une espèce hors du référentiel, comme l\'espèce propre d\'une structure');
		$this->assertTrue($byReference > 0, 'la jointure doit trouver les cases rattachées au référentiel');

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
	 * L'assiette d'une autre main : les tables jointes et chaque condition nommée, pour que
	 * testScopeMatchesAnIndependentCount() puisse en rompre une à la fois.
	 */
	private function getScopeSql(): array {

		$database = \selling\Item::model()->getDatabase();

		return [
			$database.'.sellingItem i
				JOIN '.$database.'.structure s ON s.id = i.structure
				LEFT JOIN '.$database.'.product p ON p.id = i.product
				LEFT JOIN '.$this->getPlantSql().' ON pl.structure = p.structure AND pl.id = p.plant',
			[
				'structure' => 's.status = \'active\' AND s.consentData = 1 AND s.type = \'producer\' AND s.producerType = \'real\' AND s.id NOT IN ('.implode(', ', \structure\StructureSetting::FIXTURE_STRUCTURES).')',
				'window' => 'i.deliveredAt BETWEEN DATE_SUB(CURDATE(), INTERVAL 12 MONTH) AND CURDATE()',
				'delivered' => 'i.status = \'delivered\'',
				'profile' => 'i.profile IN (\'sale\', \'market\')',
				'ingredient' => 'i.ingredientOf IS NULL',
				'number' => 'i.number > 0',
				'resale' => 'i.distribution IS NULL OR i.distribution <> \'resale\'',
				'product' => 'p.profile = \'plant\'',
				'reference' => 'pl.reference IS NOT NULL',
			],
		];

	}

	private function getCell(array $structureIds): array {
		return ['amount' => 100.0, 'structureIds' => array_fill_keys($structureIds, TRUE)];
	}

	/**
	 * Les cases que la projection écrirait, `espèce-mois`.
	 */
	private function getWritten(array $cells): array {

		$written = [];

		foreach($this->invoke('getSales', $cells) as $eSale) {
			$written[] = $eSale['plant']['id'].'-'.$eSale['month'];
		}

		return $written;

	}

	/**
	 * La somme des cases écrites par espèce, `[id d'espèce => montant]`.
	 */
	private function getWrittenPlants(): array {

		$written = [];

		foreach(\aggregate\Sale::model()->select(['plant', 'amount'])->getCollection() as $eSale) {
			$written[$eSale['plant']['id']] = ($written[$eSale['plant']['id']] ?? 0.0) + $eSale['amount'];
		}

		return $written;

	}

	/**
	 * L'empreinte des deux tables, ligne par ligne, sans les identifiants qu'un passage refait.
	 */
	private function getFingerprint(): array {

		$fingerprint = [];

		foreach(\aggregate\Sale::model()->select(['plant', 'month', 'contributors', 'amount'])->getCollection() as $eSale) {
			$fingerprint['case '.$eSale['plant']['id'].'-'.$eSale['month']] = $eSale['contributors'].'|'.$eSale['amount'];
		}

		foreach(\aggregate\SaleTotal::model()->select(['plant', 'month', 'contributors', 'amount'])->getCollection() as $eSaleTotal) {
			$fingerprint['total '.($eSaleTotal['plant']->notEmpty() ? $eSaleTotal['plant']['id'] : '').'-'.$eSaleTotal['month']] = $eSaleTotal['contributors'].'|'.$eSaleTotal['amount'];
		}

		ksort($fingerprint);

		return $fingerprint;

	}

}
?>
