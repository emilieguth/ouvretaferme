<?php
namespace selling;

/**
 * Ce que la projection des compositions retient, comment elle date et ramène au référentiel, et ce
 * qu'un second passage change.
 *
 * Les tables projetées sont servies sans relecture humaine : une composition future, une unité
 * propre à une structure ou un rang qui suivrait les identifiants passeraient une nuit entière sans
 * rien à l'écran pour le signaler. Chaque écart est éprouvé avec son pendant retenu, pour qu'un
 * contrôle qui ne trouve rien ne passe pas pour réussi :
 *
 * 1. l'assiette : structures actives et consentantes, compositions livrées et non vides ;
 * 2. la semaine ISO : un 30 décembre en semaine 1 compte pour l'année suivante, une semaine 53 est
 *    rangée en 52 ;
 * 3. l'unité : celle du référentiel de même fqn, et une unité propre sans fqn devient vide ;
 * 4. la quantité compte le colisage, et les rangs sont tirés dans un ordre qui ne suit pas les
 *    identifiants ;
 * 5. un second passage purge le reliquat d'un passage interrompu, puis rend les mêmes compositions,
 *    les mêmes lignes et le même regroupement par structure et par produit, seuls les numéros des
 *    rangs pouvant changer ; aucune espèce ni unité en ligne n'est celle d'une structure.
 *
 * Les règles unitaires sont appelées par réflexion sur leurs méthodes protégées ; le second passage
 * rejoue la projection entière, deux fois, sur la base de dev.
 *
 * ⚠️ Ce que ce découpage ne voit pas : l'ordre d'écriture des compositions. Son mélange empêche
 * l'`id` de suivre l'ordre des ventes, mais la table ne porte plus rien de la vente à quoi le
 * comparer ; un project() qui écrirait dans l'ordre des ventes laisserait ce test vert.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). La bascule de project() ouvre sa
 * propre transaction, imbriquée dans celle du test : son commit ne part pas
 * (`Module::beginTransaction()` compte les niveaux), et le rollBack final rend les tables en ligne
 * telles qu'avant.
 *
 * Lancement : dev/test package=selling file=CompositionProjection
 */
class CompositionProjectionTest extends \Test {

	public function setUp(): void {
		\aggregate\Composition::model()->beginTransaction();
	}

	public function tearDown(): void {
		\aggregate\Composition::model()->rollBack();
	}

	private function invoke(string $method, mixed ...$arguments): mixed {
		return new \ReflectionMethod(CompositionProjectionLib::class, $method)->invoke(NULL, ...$arguments);
	}

	public function testScopeKeepsDeliveredCompositionsOfContributingStructures(): void {

		$pdo = \aggregate\Composition::model()->pdo();
		$database = \selling\Sale::model()->getDatabase();

		// L'assiette réécrite en SQL, d'une autre main que getSales(), pour que les deux ne partagent
		// pas une même erreur.
		$assiette = 'FROM '.$database.'.sellingSale s JOIN '.$database.'.structure t ON t.id = s.structure WHERE s.compositionOf IS NOT NULL';
		$retained = 't.status = \'active\' AND t.consentData = 1 AND t.type = \'producer\' AND t.producerType = \'real\' AND t.id NOT IN ('.implode(', ', \structure\StructureSetting::FIXTURE_STRUCTURES).') AND s.deliveredAt <= CURDATE() AND s.items > 0';

		$expected = array_map(intval(...), $pdo->select('SELECT s.id '.$assiette.' AND '.$retained.' ORDER BY s.id')->fetchAll(\PDO::FETCH_COLUMN));

		$excluded = $pdo->select('SELECT SUM(t.status <> \'active\') closed, SUM(t.consentData IS NOT TRUE) notConsenting, SUM(s.deliveredAt > CURDATE()) future, SUM(s.items = 0) emptyComposition '.$assiette)->fetch(\PDO::FETCH_ASSOC);

		foreach($excluded as $case => $count) {
			if((int)$count === 0) {
				$this->assertFail('la base de dev n\'a aucune composition du cas écarté « '.$case.' » : le contrôle ne verrait rien');
				return;
			}
		}

		$altitudes = $this->invoke('getAltitudeByStructure');
		$found = $this->invoke('getSales', $altitudes)->getIds();

		sort($found);

		$this->assertTrue($expected !== [], 'l\'assiette doit retenir des compositions');
		$this->assertEquals(count($expected), count($found), 'nombre de compositions retenues');

		$missing = array_diff($expected, $found);
		$extra = array_diff($found, $expected);

		$this->assertEquals([], array_values($missing), 'compositions de l\'assiette non retenues : '.implode(', ', array_slice($missing, 0, 10)));
		$this->assertEquals([], array_values($extra), 'compositions retenues hors de l\'assiette (fermée, non consentante, future ou vide) : '.implode(', ', array_slice($extra, 0, 10)));

	}

	public function testIsoWeekWithDecember30InWeekOne(): void {

		// 30 décembre 2024, un lundi : semaine 1 de 2025.
		$this->assertEquals(['year' => 2025, 'week' => 1], $this->invoke('getWeek', '2024-12-30'), 'un 30 décembre en semaine 1 compte pour l\'année suivante');

		// Le pendant retenu dans son année : 29 décembre 2024, un dimanche, semaine 52 de 2024.
		$this->assertEquals(['year' => 2024, 'week' => 52], $this->invoke('getWeek', '2024-12-29'), 'la veille reste dans son année');

		// 1er janvier 2021 : semaine 53 de 2020, rangée en 52 et gardée en 2020.
		$this->assertEquals(['year' => 2020, 'week' => 52], $this->invoke('getWeek', '2021-01-01'), 'une semaine 53 est rangée en 52 de son année ISO');

	}

	public function testOwnUnitBecomesEmpty(): void {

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

		$this->assertEquals($eUnitReferenceKg['id'], $eUnitFound['id'] ?? NULL, 'le clone kg de la structure doit devenir l\'unité kg du référentiel');
		$this->assertTrue($this->invoke('getUnit', new \selling\Item(['unit' => $eUnitOwn]), $cUnitReference)->empty(), 'l\'unité propre '.$eUnitOwn['id'].' sans fqn doit devenir vide');
		$this->assertTrue($this->invoke('getUnit', new \selling\Item(['unit' => new \product\Unit()]), $cUnitReference)->empty(), 'une ligne sans unité reste sans unité');

	}

	public function testQuantityIncludesPackaging(): void {

		$this->assertEquals(7.5, $this->invoke('getQuantity', new \selling\Item(['number' => 3.0, 'packaging' => 2.5])), 'trois colis de 2,5 font 7,5');
		$this->assertEquals(3.0, $this->invoke('getQuantity', new \selling\Item(['number' => 3.0, 'packaging' => NULL])), 'sans colisage, la quantité est le nombre');
		$this->assertEquals(NULL, $this->invoke('getQuantity', new \selling\Item(['number' => NULL, 'packaging' => 2.5])), 'sans nombre, la quantité reste inconnue');

	}

	public function testRanksDoNotFollowIdentifiers(): void {

		$ids = range(1, 200);

		$ranks = $this->invoke('getRanks', $ids);

		$keys = array_keys($ranks);
		sort($keys);

		$values = array_values($ranks);
		sort($values);

		$this->assertEquals($ids, $keys, 'chaque identifiant doit recevoir un rang');
		$this->assertEquals(range(1, 200), $values, 'les rangs vont de 1 au nombre d\'identifiants, sans trou');
		// Une chance sur 200! de tirer l'ordre des identifiants : un échec ici est un défaut, pas un hasard.
		ksort($ranks);
		$this->assertTrue(array_values($ranks) !== $ids, 'les rangs ne doivent pas suivre l\'ordre des identifiants');
		$this->assertEquals(2, count($this->invoke('getRanks', [7, 5, 7])), 'un identifiant répété ne reçoit qu\'un rang');

	}

	public function testSecondRunIsIdenticalExceptRanks(): void {

		// Le reliquat d'un passage interrompu, que le premier passage doit jeter.
		$eCompositionLeftover = new \aggregate\Composition([
			'contributor' => 1,
			'composedProduct' => 1,
			'year' => 2000,
			'week' => 1,
			'altitude' => NULL,
			'value' => NULL,
			'lines' => 1,
			'online' => FALSE,
		]);

		\aggregate\CompositionLib::create($eCompositionLeftover);

		$ePlantReference = \reference\Plant::model()
			->select(['id'])
			->get();

		\aggregate\CompositionItemLib::createCollection(new \Collection([
			new \aggregate\CompositionItem([
				'composition' => $eCompositionLeftover,
				'plant' => $ePlantReference,
				'quantity' => NULL,
				'unit' => new \product\Unit(),
				'online' => FALSE,
			])
		]));

		$this->assertEquals(1, \aggregate\Composition::model()->whereOnline(FALSE)->count(), 'le reliquat doit être écrit avant le passage');
		$this->assertEquals(1, \aggregate\CompositionItem::model()->whereOnline(FALSE)->count(), 'la ligne du reliquat doit être écrite avant le passage');

		$first = CompositionProjectionLib::project();
		$fingerprintFirst = $this->getFingerprint();

		$second = CompositionProjectionLib::project();
		$fingerprintSecond = $this->getFingerprint();

		if($first['compositions'] === 0 or $first['items'] === 0) {
			$this->assertFail('la projection n\'a rien écrit sur la base de dev, la comparaison ne verrait rien');
			return;
		}

		$this->assertEquals($first, $second, 'les deux passages doivent écrire autant de compositions et de lignes');
		$this->assertEquals(0, \aggregate\Composition::model()->whereOnline(FALSE)->count(), 'aucune composition ne doit rester hors ligne après la bascule');
		$this->assertEquals(0, \aggregate\CompositionItem::model()->whereOnline(FALSE)->count(), 'aucune ligne ne doit rester hors ligne après la bascule');
		// Compté à part : une ligne dont la composition a disparu n'entre dans aucune empreinte.
		$this->assertEquals($first['compositions'], \aggregate\Composition::model()->whereOnline(TRUE)->count(), 'la bascule doit remplacer les compositions en ligne, pas s\'y ajouter');
		$this->assertEquals($first['items'], \aggregate\CompositionItem::model()->whereOnline(TRUE)->count(), 'la bascule doit remplacer les lignes en ligne, pas s\'y ajouter');

		foreach(['contributor', 'composedProduct'] as $rank) {

			$ranks = array_keys($fingerprintSecond['ranks'][$rank]);
			sort($ranks);

			$this->assertEquals(range(1, count($ranks)), $ranks, $rank.' : les rangs doivent aller de 1 au nombre de valeurs, sans trou');

		}

		$this->assertEquals($fingerprintFirst['compositions'], $fingerprintSecond['compositions'], 'compositions et lignes identiques d\'un passage à l\'autre');
		$this->assertEquals($fingerprintFirst['groups'], $fingerprintSecond['groups'], 'regroupement par structure et par produit identique, aux numéros des rangs près');

		// Chaque jointure est comptée dans les deux sens : un zéro ne vaut que si la même jointure
		// trouve les lignes du référentiel.
		$byStructure = new \aggregate\CompositionItemModel()
			->join(\product\Unit::model(), 'm1.unit = m2.id')
			->where('m1.online', TRUE)
			->where('m2.structure IS NOT NULL')
			->count();

		$byReference = new \aggregate\CompositionItemModel()
			->join(\product\Unit::model(), 'm1.unit = m2.id')
			->where('m1.online', TRUE)
			->where('m2.structure IS NULL')
			->count();

		$this->assertEquals(0, $byStructure, 'unit : aucune ligne projetée ne doit désigner celle d\'une structure');
		$this->assertTrue($byReference > 0, 'unit : la jointure doit trouver les lignes rattachées au référentiel');

		$cPlantProjected = new \aggregate\CompositionItemModel()
			->select(['plant'])
			->whereOnline(TRUE)
			->group('plant')
			->getColumn('plant');

		$byStructure = \plant\Plant::model()
			->whereId('IN', $cPlantProjected)
			->count();

		$byReference = new \aggregate\CompositionItemModel()
			->join(\reference\Plant::model(), 'm1.plant = m2.id')
			->where('m1.online', TRUE)
			->count();

		$this->assertEquals(0, $byStructure, 'plant : aucune ligne projetée ne doit désigner celle d\'une structure');
		$this->assertTrue($byReference > 0, 'plant : la jointure doit trouver les lignes rattachées au référentiel');

	}

	/**
	 * L'empreinte de la version en ligne, sans les rangs.
	 *
	 * Chaque composition se décrit par ses faits et ses lignes triées ; le regroupement par rang se
	 * décrit par l'ensemble des compositions de chaque rang, trié, ce qui le rend indépendant du
	 * numéro tiré.
	 */
	private function getFingerprint(): array {

		$cCompositionItem = \aggregate\CompositionItem::model()
			->select(['composition', 'plant', 'quantity', 'unit'])
			->whereOnline(TRUE)
			->getCollection();

		$items = [];

		foreach($cCompositionItem as $eCompositionItem) {
			$items[$eCompositionItem['composition']['id']][] = $eCompositionItem['plant']['id'].':'.var_export($eCompositionItem['quantity'], TRUE).':'.($eCompositionItem['unit']['id'] ?? 'NULL');
		}

		$cComposition = \aggregate\Composition::model()
			->select(['id', 'contributor', 'composedProduct', 'year', 'week', 'altitude', 'value', 'lines'])
			->whereOnline(TRUE)
			->getCollection();

		$compositions = [];
		$ranks = ['contributor' => [], 'composedProduct' => []];

		foreach($cComposition as $eComposition) {

			$lines = $items[$eComposition['id']] ?? [];
			sort($lines);

			$key = implode('|', [
				$eComposition['year'],
				$eComposition['week'],
				var_export($eComposition['altitude'], TRUE),
				var_export($eComposition['value'], TRUE),
				$eComposition['lines'],
				implode(',', $lines),
			]);

			$compositions[] = $key;

			$ranks['contributor'][$eComposition['contributor']][] = $key;
			$ranks['composedProduct'][$eComposition['composedProduct']][] = $key;

		}

		sort($compositions);

		$groups = [];

		foreach($ranks as $rank => $keysByRank) {

			$group = [];

			foreach($keysByRank as $keys) {
				sort($keys);
				$group[] = implode("\n", $keys);
			}

			sort($group);

			$groups[$rank] = $group;

		}

		return [
			'compositions' => $compositions,
			'groups' => $groups,
			'ranks' => $ranks,
		];

	}

}
?>
