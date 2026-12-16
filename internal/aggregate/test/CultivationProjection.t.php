<?php
namespace aggregate;

/**
 * Ce que la projection nocturne écarte, et ce qu'un passage interrompu laisse derrière lui.
 *
 * La page de la bibliothèque ne voit que les lignes déposées par CultivationProjectionLib : une
 * ligne qui aurait dû être écartée est servie à tout le monde pendant une nuit, sans rien à l'écran
 * pour le signaler. Cinq écarts sont éprouvés, chacun avec son pendant retenu, pour qu'un contrôle
 * qui ne trouve rien ne passe pas pour réussi :
 *
 * 1. une structure fermée, ou qui n'a pas consenti au partage, ne contribue pas ;
 * 2. une culture de série pérenne n'a pas de mode, donc pas de ligne ;
 * 3. une part variétale sans variété de référence n'entre pas dans la table ;
 * 4. la préparation d'un passage interrompu est jetée sans toucher à la version en ligne ;
 * 5. la récolte réalisée d'une saison en cours n'est pas déposée.
 *
 * Les méthodes éprouvées sont protégées : la projection entière réécrit les deux tables en
 * quarante secondes, et ces règles se lisent chacune sur une structure ou une culture. Elles sont
 * donc appelées par réflexion, sur des lignes réelles de la base de dev, ou posées par le test dans
 * sa transaction quand la base peut ne pas les avoir : les structures hors du décor que la
 * projection écarte, et la version en ligne d'une projection qui n'a jamais tourné.
 *
 * ⚠️ Ce que ce découpage ne voit pas : la purge est éprouvée sur les deux deleteOffline() que
 * project() appelle, pas sur project() lui-même. Un project() qui cesserait de purger laisserait
 * ce test vert ; le voir demanderait de rejouer la projection entière dans la transaction.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). Les deux tables de la projection
 * partagent la connexion de la base commune, une seule transaction les couvre.
 *
 * Lancement : dev/test package=aggregate file=CultivationProjection
 */
class CultivationProjectionTest extends \Test {

	public function setUp(): void {
		Cultivation::model()->beginTransaction();
	}

	public function tearDown(): void {
		Cultivation::model()->rollBack();
	}

	private function invoke(string $method, mixed ...$arguments): mixed {
		return new \ReflectionMethod(CultivationProjectionLib::class, $method)->invoke(NULL, ...$arguments);
	}

	private function getPlantReference(): \reference\Plant {

		return \reference\Plant::model()
			->select(['id', 'fqn'])
			->where('fqn IS NOT NULL')
			->get();

	}

	/**
	 * Une ligne de faits, hors ligne telle que la projection la dépose avant publication, ou en ligne. Seuls
	 * l'espèce, la culture source et la structure comptent pour les méthodes éprouvées ; le reste
	 * remplit les colonnes non nullables.
	 */
	private function createOffline(\reference\Plant $ePlant, \series\Cultivation $eCultivationSource, bool $online = FALSE): void {

		CultivationLib::createByPlant(new \Collection([
			new Cultivation([
				'plant' => $ePlant,
				'seriesCultivation' => $eCultivationSource['id'],
				'structure' => $eCultivationSource['structure'],
				'season' => (int)date('Y'),
				'startAction' => Cultivation::PLANTING,
				'seedling' => NULL,
				'mode' => Cultivation::OPEN_FIELD,
				// `use` n'a pas de défaut et ne peut pas en avoir : une culture est en
				// planche ou en bloc, et la seconde n'a ni largeur ni rangs. Une fixture
				// qui l'omettait faisait échouer l'insertion, pas l'assertion.
				'use' => Cultivation::BED,
				'startWeek' => 20,
				'month' => 5,
				'seedlingIndex' => NULL,
				'harvestPeriod' => Cultivation::WEEK,
				'harvestFrom' => NULL,
				'harvestTo' => NULL,
				'harvestCount' => NULL,
				'harvestWeeks' => [],
				'altitude' => NULL,
				'structureSeries' => 0,
				'online' => $online,
			])
		]));

	}

	/**
	 * Une structure de la base commune seule, sans base de structure, posée dans la transaction.
	 *
	 * Elle se pose hors du décor : `getInstalledSql()` écarte les structures du décor
	 * (StructureSetting::FIXTURE_STRUCTURES) quel que soit leur état, donc aucune ne peut tenir le
	 * rôle d'une structure que la projection retient ou écarte pour une autre raison.
	 */
	private function createStructure(string $name, array $values): \structure\Structure {

		$eStructure = new \structure\Structure($values + [
			'name' => $name,
			'legalEmail' => 'decor.projection@example.org',
			'type' => \structure\Structure::PRODUCER,
			'producerType' => \structure\Structure::REAL,
			'status' => \structure\Structure::ACTIVE,
			'consentData' => TRUE,
		]);

		// build() n'a rien à vérifier ici : la ligne n'a que les colonnes que la projection lit, et
		// StructureLib::create() créerait la base de la structure, un DDL qui validerait la transaction.
		\structure\Structure::model()->insert($eStructure);

		return $eStructure;

	}

	public function testStructureClosedNotConsentingOrNotInstalledIsLeftOut(): void {

		// Les quatre cas, posés pour que le test ne dépende pas des structures que la base porte.
		$this->createStructure('Projection retenue', []);
		$this->createStructure('Projection sans consentement', ['consentData' => NULL]);
		$this->createStructure('Projection fermée', ['status' => \structure\Structure::CLOSED]);
		$this->createStructure('Projection de test', ['producerType' => \structure\Structure::TEST]);

		$cStructure = \structure\StructureLib::getConsenting();

		// `getInstalledSql()` écarte le décor des tests (StructureSetting::FIXTURE_STRUCTURES) quel
		// que soit son état : chaque structure choisie ici est prise hors du décor, sinon elle serait
		// écartée pour une autre raison que celle que le test éprouve.
		$eStructureContributing = \structure\Structure::model()
			->select(['id'])
			->whereId('NOT IN', \structure\StructureSetting::FIXTURE_STRUCTURES)
			->whereStatus(\structure\Structure::ACTIVE)
			->whereConsentData(TRUE)
			->whereType(\structure\Structure::PRODUCER)
			->whereProducerType(\structure\Structure::REAL)
			->get();

		// `IS NOT TRUE` couvre le refus et l'absence de réponse : consentData est nullable, et un
		// `whereConsentData(FALSE)` ne trouverait aucune des structures qui n'ont jamais répondu.
		$eStructureNotConsenting = \structure\Structure::model()
			->select(['id'])
			->whereId('NOT IN', \structure\StructureSetting::FIXTURE_STRUCTURES)
			->whereStatus(\structure\Structure::ACTIVE)
			->where('consentData IS NOT TRUE')
			->get();

		// Fermée mais consentante : le seul critère qui l'écarte est la fermeture.
		$eStructureClosed = \structure\Structure::model()
			->select(['id'])
			->whereId('NOT IN', \structure\StructureSetting::FIXTURE_STRUCTURES)
			->whereStatus(\structure\Structure::CLOSED)
			->whereConsentData(TRUE)
			->get();

		// Active et consentante mais pas installée : le seul critère qui l'écarte est la catégorie
		// (chantier fermes-reelles, lot L4).
		$eStructureNotInstalled = \structure\Structure::model()
			->select(['id'])
			->whereId('NOT IN', \structure\StructureSetting::FIXTURE_STRUCTURES)
			->whereStatus(\structure\Structure::ACTIVE)
			->whereConsentData(TRUE)
			->whereType(\structure\Structure::PRODUCER)
			->whereProducerType(\structure\Structure::TEST)
			->get();

		if($eStructureContributing->empty() or $eStructureNotConsenting->empty() or $eStructureClosed->empty() or $eStructureNotInstalled->empty()) {
			$this->assertFail('la base de dev n\'a pas les quatre structures du décor (active consentante installée, active non consentante, fermée consentante, active consentante de test)');
			return;
		}

		$contributing = \structure\Structure::model()
			->whereId('NOT IN', \structure\StructureSetting::FIXTURE_STRUCTURES)
			->whereStatus(\structure\Structure::ACTIVE)
			->whereConsentData(TRUE)
			->whereType(\structure\Structure::PRODUCER)
			->whereProducerType(\structure\Structure::REAL)
			->count();

		$this->assertEquals($contributing, $cStructure->count(), 'une structure retenue sur trois critères doit l\'être sur les trois seulement');
		$this->assertTrue($cStructure->offsetExists($eStructureContributing['id']), 'la structure active et consentante '.$eStructureContributing['id'].' doit contribuer');
		$this->assertFalse($cStructure->offsetExists($eStructureNotConsenting['id']), 'la structure non consentante '.$eStructureNotConsenting['id'].' ne doit pas contribuer');
		$this->assertFalse($cStructure->offsetExists($eStructureClosed['id']), 'la structure fermée '.$eStructureClosed['id'].' ne doit pas contribuer');
		$this->assertFalse($cStructure->offsetExists($eStructureNotInstalled['id']), 'la ferme de test '.$eStructureNotInstalled['id'].' ne doit pas contribuer');

	}

	public function testPerennialSeriesIsLeftOut(): void {

		$eCultivationSourcePerennial = $this->getCultivationSourceByCycle(\series\Series::PERENNIAL);
		$eCultivationSourceAnnual = $this->getCultivationSourceByCycle(\series\Series::ANNUAL);

		if($eCultivationSourcePerennial->empty() or $eCultivationSourceAnnual->empty()) {
			$this->assertFail('la base de dev n\'a pas de culture sur une série pérenne et sur une série annuelle');
			return;
		}

		// Chaque culture se lit dans la base de sa structure, comme la projection la lit.
		$seriesByCultivation = [];

		foreach([$eCultivationSourcePerennial, $eCultivationSourceAnnual] as $eCultivationSource) {

			$seriesByStructure = \structure\StructureLib::runByStructures(
				new \Collection([$eCultivationSource['structure']]),
				fn(\structure\Structure $eStructure) => $this->invoke('getSeriesByCultivation', $eStructure, new \Collection([$eCultivationSource['id'] => $eCultivationSource]))
			);

			$seriesByCultivation += $seriesByStructure[$eCultivationSource['structure']['id']];

		}

		$eSeriesAnnual = $seriesByCultivation[$eCultivationSourceAnnual['id']] ?? new \series\Series();

		$this->assertEquals($eCultivationSourceAnnual['series']['mode'], $eSeriesAnnual['mode'] ?? NULL, 'la culture annuelle '.$eCultivationSourceAnnual['id'].' doit porter le mode de sa série');
		$this->assertEquals($eCultivationSourceAnnual['series']['bedWidth'], $eSeriesAnnual['bedWidth'] ?? NULL, 'la culture annuelle '.$eCultivationSourceAnnual['id'].' doit porter la largeur de planche de sa série');
		$this->assertFalse(isset($seriesByCultivation[$eCultivationSourcePerennial['id']]), 'la culture pérenne '.$eCultivationSourcePerennial['id'].' ne doit porter aucune série');

	}

	private function getCultivationSourceByCycle(string $cycle): \series\Cultivation {

		return $this->findInStructures(function(\structure\Structure $eStructure) use($cycle) {

			$cSeries = \series\Series::model()
				->select(['id'])
				->whereCycle($cycle)
				->getCollection(0, 50);

			return \series\Cultivation::model()
				->select(['id', 'structure', 'series' => ['mode', 'bedWidth']])
				->whereSeries('IN', $cSeries)
				->get();

		}, new \series\Cultivation());

	}

	/**
	 * Le premier élément non vide que `$read` rend dans la base d'une structure. Les séries vivent dans la base de
	 * leur structure : elles se cherchent structure par structure, parmi les 50 premières qui portent des cultures
	 * et ont une base, la base commune disant seulement qui porte des cultures (`structureFeature.hasCultivations`).
	 * La dev n'a la base que d'une partie d'entre elles.
	 */
	private function findInStructures(\Closure $read, \Element $eElement): \Element {

		$cStructure = \structure\Feature::model()
			->select('structure')
			->whereHasCultivations(TRUE)
			->sort(['structure' => SORT_ASC])
			->getColumn('structure');

		return \structure\StructureLib::keepConnection(function() use($cStructure, $read, $eElement) {

			$structuresRead = 0;

			foreach($cStructure as $eStructure) {

				if(\data\SchemaLib::hasDatabase(\structure\StructureSetting::getDatabaseName($eStructure)) === FALSE) {
					continue;
				}

				if(++$structuresRead > 50) {
					break;
				}

				\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

				$e = $read($eStructure);

				if($e->notEmpty()) {
					return $e;
				}

			}

			return $eElement;

		});

	}

	public function testVarietyWithoutReferenceIsLeftOut(): void {

		$ePlant = $this->getPlantReference();

		// Une variété propre à une structure et jamais rattachée au référentiel : c'est le cas que
		// la projection écarte, et non une variété du référentiel partagé.
		$eSliceUnreferenced = $this->getSlice('reference IS NULL AND structure IS NOT NULL');
		$eSliceReferenced = $this->getSlice('reference IS NOT NULL');

		if($ePlant->empty() or $eSliceUnreferenced->empty() or $eSliceReferenced->empty()) {
			$this->assertFail('la base de dev n\'a pas de part variétale avec et sans variété de référence');
			return;
		}

		$cCultivationSource = new \Collection([
			$eSliceUnreferenced['cultivation']['id'] => $eSliceUnreferenced['cultivation'],
			$eSliceReferenced['cultivation']['id'] => $eSliceReferenced['cultivation'],
		]);

		foreach($cCultivationSource as $eCultivationSource) {
			$this->createOffline($ePlant, $eCultivationSource);
		}

		// Ce que la projection doit rendre, lu d'ailleurs que par elle : chaque part des deux
		// cultures dont la variété a une référence.
		// La variété d'une part se lit dans la base de la structure de sa culture
		[$referenced, $slices] = \structure\StructureLib::keepConnection(function() use($cCultivationSource) {

			$referenced = [];
			$slices = 0;

			foreach($cCultivationSource as $eCultivationSource) {

				\structure\StructureLib::connectDatabase($eCultivationSource['structure'], migrate: FALSE);

				$cSlice = \series\Slice::model()
					->select(['variety' => ['reference']])
					->whereCultivation($eCultivationSource)
					->whereVariety('NOT IN', [\plant\PlantSetting::VARIETY_UNKNOWN, \plant\PlantSetting::VARIETY_MIX])
					->getCollection();

				$slices += $cSlice->count();

				foreach($cSlice as $eSlice) {
					if($eSlice['variety']['reference']->notEmpty()) {
						$referenced[] = $eSlice['variety']['reference']['id'];
					}
				}

			}

			return [$referenced, $slices];

		});

		// Les sources telles que getSourcesByStructure() les rend, chaque culture lue dans sa base.
		$sources = [];

		foreach($cCultivationSource as $eCultivationSource) {

			$varietiesByStructure = \structure\StructureLib::runByStructures(
				new \Collection([$eCultivationSource['structure']]),
				fn(\structure\Structure $eStructure) => $this->invoke('getVarietiesByCultivation', $eStructure, new \Collection([$eCultivationSource['id'] => $eCultivationSource]))
			);

			$sources[] = [
				'cultivation' => $eCultivationSource,
				'varieties' => $varietiesByStructure[$eCultivationSource['structure']['id']][$eCultivationSource['id']] ?? [],
			];

		}

		$cCultivationVariety = $this->invoke('getVariety', $ePlant, $sources);

		$found = [];

		foreach($cCultivationVariety as $eCultivationVariety) {
			$found[] = $eCultivationVariety['variety']['id'];
		}

		sort($referenced);
		sort($found);

		$this->assertTrue($slices > count($referenced), 'le décor doit porter au moins une part sans référence');
		$this->assertTrue($found !== [], 'les parts rattachées au référentiel doivent être projetées');
		$this->assertEquals($referenced, $found, 'seules les parts rattachées au référentiel sont projetées');

	}

	/**
	 * Une part dont la variété remplit `$condition`, avec sa culture et la structure de celle-ci.
	 */
	private function getSlice(string $condition): \series\Slice {

		return $this->findInStructures(function(\structure\Structure $eStructure) use($condition) {

			$cVariety = \plant\Variety::model()
				->select(['id'])
				->where($condition)
				->whereId('NOT IN', [\plant\PlantSetting::VARIETY_UNKNOWN, \plant\PlantSetting::VARIETY_MIX])
				->getCollection(0, 200);

			if($cVariety->empty()) {
				return new \series\Slice();
			}

			return \series\Slice::model()
				->select(['cultivation' => ['structure']])
				->whereStructure($eStructure)
				->whereVariety('IN', $cVariety)
				->get();

		}, new \series\Slice());

	}

	/**
	 * Une base qui ne se lit pas n'arrête pas la nuit : ses cultures manquent, un avertissement la nomme, et les
	 * structures suivantes se lisent. La structure qui lève est posée dans la transaction, dans la base commune seule :
	 * sa base de structure n'existe pas.
	 */
	public function testAStructureWhoseDatabaseCannotBeReadIsSkipped(): void {

		$eStructureFailing = $this->createStructure('Projection sans base', []);

		if($this->assertDecorPresent(\data\SchemaLib::hasDatabase(\structure\StructureSetting::getDatabaseName($eStructureFailing)) === FALSE, 'une structure sans base de structure') === FALSE) {
			return;
		}

		$warnings = [];

		set_error_handler(function(int $code, string $message) use(&$warnings): bool {
			$warnings[] = $message;
			return TRUE;
		});

		try {
			$sources = $this->invoke('getSources', new \Collection([$eStructureFailing['id'] => $eStructureFailing]));
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $sources, 'la structure dont la base ne se lit pas n\'apporte aucune culture');
		$this->assertEquals(1, count($warnings), 'un avertissement par structure passée');
		$this->assertTrue(str_starts_with($warnings[0] ?? '', 'Cultures non lues pour la structure #'.$eStructureFailing['id'].' : '), 'l\'avertissement nomme la structure passée');

	}

	/**
	 * Le rendement attendu voyage de la culture source à la ligne de faits.
	 *
	 * C'est la seconde source de quantité de la composition d'un panier, pour les espèces que les
	 * compositions partagées ne couvrent pas. Rien à l'écran ne dirait qu'elle est vide : la
	 * première source prendrait toute la place et la règle proposerait moins d'espèces, sans
	 * erreur.
	 *
	 * L'espèce est choisie sur ce qu'elle doit être — assez de cultures pour que les deux cas
	 * existent, assez peu pour que la projection tienne dans le test — et non sur un identifiant
	 * qui changerait au prochain rechargement de la base de dev.
	 *
	 * ⚠️ Les deux colonnes n'ont pas le même type : `float32` à la source, `decimal(8, 2)` ici.
	 * La valeur arrive donc arrondie au centième, ce que la comparaison reproduit.
	 */
	public function testExpectedYieldIsCarriedFromTheSourceCultivation(): void {

		$ePlant = $this->getPlantWithAndWithoutExpectedYield();

		if($ePlant->empty()) {
			$this->assertFail('la base de dev n\'a aucune espèce de référence annuelle dont les cultures portent à la fois un rendement attendu et pas de rendement attendu');
			return;
		}

		$this->assertEquals(0, Cultivation::model()->wherePlant($ePlant)->whereOnline(FALSE)->count(), 'l\'espèce '.$ePlant['fqn'].' ne doit rien avoir hors ligne avant la projection');

		// Seules les structures qui cultivent l'espèce sont lues : la projection entière lirait tout
		// le parc pour n'en garder qu'une espèce.
		$cStructure = new \Collection();

		foreach(array_keys($this->getPlantsByFqn()[$ePlant['fqn']] ?? []) as $structureId) {
			$cStructure[$structureId] = new \structure\Structure(['id' => $structureId]);
		}

		$this->invoke('projectPlant', $ePlant, $this->invoke('getSources', $cStructure)[$ePlant['fqn']] ?? []);

		$cCultivation = Cultivation::model()
			->select(['seriesCultivation', 'structure', 'yieldExpected'])
			->wherePlant($ePlant)
			->whereOnline(FALSE)
			->getCollection();

		if($cCultivation->empty()) {
			$this->assertFail('la projection de '.$ePlant['fqn'].' n\'a déposé aucune ligne : le contrôle ne verrait rien');
			return;
		}

		// Une culture source vit dans la base de sa structure : chacune se lit chez elle.
		$cultivationsByStructure = [];

		foreach($cCultivation as $eCultivation) {
			$cultivationsByStructure[$eCultivation['structure']['id']][] = $eCultivation['seriesCultivation'];
		}

		$cCultivationSource = new \Collection();

		$cStructureProjected = new \Collection();

		foreach(array_keys($cultivationsByStructure) as $structureId) {
			$cStructureProjected[$structureId] = new \structure\Structure(['id' => $structureId]);
		}

		foreach(\structure\StructureLib::runByStructures($cStructureProjected, fn(\structure\Structure $eStructure) => \series\Cultivation::model()
			->select(['id', 'yieldExpected'])
			->whereId('IN', $cultivationsByStructure[$eStructure['id']])
			->getCollection(index: 'id')) as $cCultivationSourceByStructure) {
			$cCultivationSource->mergeCollection($cCultivationSourceByStructure, reindex: FALSE);
		}

		$diverging = [];
		$withYield = 0;
		$withoutYield = 0;

		foreach($cCultivation as $eCultivation) {

			$expected = $cCultivationSource[$eCultivation['seriesCultivation']]['yieldExpected'];
			$expected = ($expected === NULL) ? NULL : round($expected, 2);

			if($expected === NULL) {
				$withoutYield++;
			} else {
				$withYield++;
			}

			if($eCultivation['yieldExpected'] !== $expected) {
				$diverging[] = $eCultivation['seriesCultivation'].' : '.($expected ?? 'NULL').' à la source, '.($eCultivation['yieldExpected'] ?? 'NULL').' projeté';
			}

		}

		$this->assertTrue($withYield > 0, 'la projection de '.$ePlant['fqn'].' doit porter au moins une culture avec rendement, sinon le contrôle ne prouve rien');
		$this->assertTrue($withoutYield > 0, 'la projection de '.$ePlant['fqn'].' doit porter au moins une culture sans rendement, sinon le contrôle ne distingue pas la recopie d\'un défaut');
		$this->assertEquals([], $diverging, 'rendements attendus divergents entre la culture source et la ligne de faits : '.implode(' ; ', $diverging));

	}

	/**
	 * Une espèce du référentiel que la projection retient, dont les cultures portent les deux cas.
	 *
	 * Les critères sont ceux de getPlantReference(), plus un plafond de cultures : la projection
	 * d'une espèce courante en écrit plusieurs milliers, ce qui ne prouverait rien de plus. La
	 * lecture s'arrête une culture au-dessus du plafond, de quoi savoir qu'il est dépassé sans
	 * charger les milliers de lignes d'une espèce courante.
	 */
	private function getPlantWithAndWithoutExpectedYield(): \reference\Plant {

		$cPlantReference = \reference\Plant::model()
			->select(['id', 'fqn'])
			->where('fqn IS NOT NULL')
			->whereUsageVegetable(TRUE)
			->whereCycle(\plant\Plant::ANNUAL)
			->whereStatus(\plant\Plant::ACTIVE)
			->getCollection();

		// Une espèce vit dans la base de sa structure : un numéro d'espèce ne désigne une culture
		// qu'avec sa structure, d'où les couples (structure, espèce) que la projection lit elle-même.
		$plantsByFqn = $this->getPlantsByFqn();

		foreach($cPlantReference as $ePlantReference) {

			$plantsByStructure = $plantsByFqn[$ePlantReference['fqn']] ?? [];

			if($plantsByStructure === []) {
				continue;
			}

			$cStructure = new \Collection();

			foreach(array_keys($plantsByStructure) as $structureId) {
				$cStructure[$structureId] = new \structure\Structure(['id' => $structureId]);
			}

			// Chaque culture source vit dans la base de sa structure, où l'espèce porte son numéro propre. Le
			// filtre est celui de la projection : une culture qu'elle écarte ne porterait aucun rendement.
			$cultivationsByStructure = \structure\StructureLib::runByStructures($cStructure, fn(\structure\Structure $eStructure) => $this->invoke('whereCultivationSource')
				->select(['id', 'yieldExpected'])
				->wherePlant('IN', array_keys($plantsByStructure[$eStructure['id']]))
				->getCollection(0, 61));

			$cCultivationSource = new \Collection();

			foreach($cultivationsByStructure as $cCultivationSourceByStructure) {
				$cCultivationSource->mergeCollection($cCultivationSourceByStructure);
			}

			if($cCultivationSource->count() > 60) {
				continue;
			}

			$withYield = $cCultivationSource->find(fn($eCultivationSource) => $eCultivationSource['yieldExpected'] !== NULL)->count();

			if($withYield > 0 and $withYield < $cCultivationSource->count()) {
				return $ePlantReference;
			}

		}

		return new \plant\Plant();

	}

	/**
	 * Les espèces des structures consentantes qui portent une culture retenue, rangées par fqn puis
	 * par structure, `[fqn => [id de structure => [id d'espèce => TRUE]]]` : un numéro d'espèce ne
	 * désigne une plante qu'avec sa structure, et chaque structure se lit dans sa base.
	 */
	private function getPlantsByFqn(): array {

		// La dev n'a la base que d'une partie des structures : celles qui n'en ont pas ne se lisent pas.
		$cStructure = \structure\StructureLib::getConsenting()->find(fn(\structure\Structure $eStructure) => \data\SchemaLib::hasDatabase(\structure\StructureSetting::getDatabaseName($eStructure)));

		$plantsByStructure = \structure\StructureLib::runByStructures($cStructure, function(\structure\Structure $eStructure) {

			$cCultivation = $this->invoke('whereCultivationSource')
				->select(['plant'])
				->whereStructure($eStructure)
				->group(['plant'])
				->getCollection();

			if($cCultivation->empty()) {
				return new \Collection();
			}

			return \plant\Plant::model()
				->select(['id', 'fqn'])
				->whereStructure($eStructure)
				->whereId('IN', $cCultivation->getColumnCollection('plant')->getIds())
				->whereFqn('!=', NULL)
				->getCollection();

		});

		$plantsByFqn = [];

		foreach($plantsByStructure as $structureId => $cPlant) {
			foreach($cPlant as $ePlant) {
				$plantsByFqn[$ePlant['fqn']][$structureId][$ePlant['id']] = TRUE;
			}
		}

		return $plantsByFqn;

	}

	/**
	 * Une ligne de faits et sa part variétale, en ligne ou hors ligne, sur la culture source.
	 */
	private function createWithVariety(\reference\Plant $ePlant, \series\Cultivation $eCultivationSource, \reference\PlantVariety $eVariety, bool $online): void {

		$this->createOffline($ePlant, $eCultivationSource, $online);

		$eCultivation = Cultivation::model()
			->select(['id'])
			->wherePlant($ePlant)
			->whereOnline($online)
			->sort(['id' => SORT_DESC])
			->get();

		CultivationVarietyLib::createByPlant(new \Collection([
			new CultivationVariety([
				'cultivation' => $eCultivation,
				'plant' => $ePlant,
				'structure' => $eCultivationSource['structure'],
				'variety' => $eVariety,
				'name' => $eVariety['name'],
				'online' => $online,
			])
		]));

	}

	public function testInterruptedRunIsPurgedWithoutTouchingOnline(): void {

		$ePlant = $this->getPlantReference();

		$eCultivationSource = $this->findInStructures(
			fn() => \series\Cultivation::model()
				->select(['id', 'structure'])
				->get(),
			new \series\Cultivation()
		);

		$eVariety = \reference\PlantVariety::model()
			->select(['id', 'name'])
			->get();

		if($ePlant->empty() or $eCultivationSource->empty() or $eVariety->empty()) {
			$this->assertFail('la base de dev n\'a pas d\'espèce de référence, de culture ou de variété du référentiel pour écrire le reliquat');
			return;
		}

		// Une version en ligne, posée pour que la purge ait quelque chose à épargner sur une base où la projection
		// n'a jamais tourné ; sur la dev de l'équipe, elle s'ajoute aux lignes de la dernière projection.
		$this->createWithVariety($ePlant, $eCultivationSource, $eVariety, TRUE);

		$onlineCultivation = Cultivation::model()->whereOnline(TRUE)->count();
		$onlineVariety = CultivationVariety::model()->whereOnline(TRUE)->count();

		// Le reliquat d'un passage interrompu : une ligne de faits et sa part variétale, hors ligne.
		$this->createWithVariety($ePlant, $eCultivationSource, $eVariety, FALSE);

		$this->assertEquals(1, Cultivation::model()->whereOnline(FALSE)->count(), 'le reliquat doit être écrit avant la purge');
		$this->assertEquals(1, CultivationVariety::model()->whereOnline(FALSE)->count(), 'la part du reliquat doit être écrite avant la purge');

		// L'ordre de project() : les parts d'abord, les faits qu'elles désignent ensuite.
		CultivationVarietyLib::deleteOffline();
		CultivationLib::deleteOffline();

		$this->assertEquals(0, Cultivation::model()->whereOnline(FALSE)->count(), 'le reliquat doit être jeté');
		$this->assertEquals(0, CultivationVariety::model()->whereOnline(FALSE)->count(), 'la part du reliquat doit être jetée');
		$this->assertEquals($onlineCultivation, Cultivation::model()->whereOnline(TRUE)->count(), 'la version en ligne ne doit pas bouger');
		$this->assertEquals($onlineVariety, CultivationVariety::model()->whereOnline(TRUE)->count(), 'les parts en ligne ne doivent pas bouger');

	}

	/**
	 * La récolte réalisée n'est déposée que sur une saison close : en cours, ses semaines sont celles
	 * d'une récolte coupée. Ses semaines se comptent sur l'axe continu de la saison, une semaine de
	 * janvier suivant prolongeant celles de décembre, et une semaine saisie deux fois ne compte qu'une.
	 */
	public function testHarvestDoneOnClosedSeasonOnly(): void {

		$season = \Clock::year() - 1;

		$eCultivationSource = new \series\Cultivation([
			'season' => $season,
			'harvestWeeks' => [$season.'-W50', $season.'-W51', $season.'-W51', ($season + 1).'-W01'],
		]);

		$this->assertEquals([50, 3], $this->invoke('getHarvestDone', $eCultivationSource), 'saison close : début et nombre de semaines');

		// 2020 a 53 semaines : sa semaine 53 et la semaine 1 de 2021 ont le même index, mais sont deux semaines.
		$eCultivationSource['season'] = 2020;
		$eCultivationSource['harvestWeeks'] = ['2020-W52', '2020-W53', '2021-W01'];

		$this->assertEquals([52, 3], $this->invoke('getHarvestDone', $eCultivationSource), 'année de 53 semaines');

		$eCultivationSource['season'] = \Clock::year();
		$eCultivationSource['harvestWeeks'] = [\Clock::year().'-W10'];

		$this->assertEquals([NULL, NULL], $this->invoke('getHarvestDone', $eCultivationSource), 'saison en cours : rien');

		$eCultivationSource['season'] = $season;
		$eCultivationSource['harvestWeeks'] = NULL;

		$this->assertEquals([NULL, NULL], $this->invoke('getHarvestDone', $eCultivationSource), 'aucune récolte saisie : rien');

	}

}
?>
