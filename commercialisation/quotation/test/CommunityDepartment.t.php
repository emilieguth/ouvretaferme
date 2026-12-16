<?php
namespace quotation;

require_once __DIR__.'/QuotationBaseFixture.php';

/**
 * Les prix d'un réseau par département, et le réseau posé face aux régions
 * (chantier mercuriale des réseaux, lot lecture).
 *
 * Quatre contrats :
 *
 * - une réponse sans compte alimente le réseau, et le département du réseau que son code
 *   postal désigne, jamais un autre ;
 * - `CommunityDepartmentLib::getComparison()` rend les départements où les prix de la collecte
 *   publient, avec un code toujours en chaîne ;
 * - une ferme non installée n'entre pas plus au département du réseau qu'ailleurs ;
 * - le réseau lu sur l'onglet Régions d'une collecte ne change **rien** au socle des régions : il
 *   se lit dessus sans le définir (`RegionLib::getCommunity()`).
 *
 * Les prix d'une collecte (`grid`) sont montés à la main, dans la forme que la page pose : leur
 * calcul par département et par mode est éprouvé par `CollectPrice`.
 *
 * Le décor est monté dans la transaction de chaque méthode : le réseau par écriture directe,
 * comme Response (le produit ne crée `Community` et `Feature` qu'en créant une structure
 * entière, dont le `CREATE DATABASE` validerait la transaction), les réponses et les prix par
 * leurs Lib. Le reste se pose aussi dans la transaction, la base de dev ne le portant pas
 * toujours : la cotation partagée au kilo (`QuotationBaseFixture`), deux fermes d'un département
 * coté, et l'arrêté national et régional d'une date qui n'appartient à rien (`seedReference()`).
 *
 * Lancement : dev/test package=quotation file=CommunityDepartment
 */
class CommunityDepartmentTest extends \Test {

	use QuotationBaseFixture;

	/**
	 * Une date qui n'appartient à rien, comme dans Response.
	 * ⚠️ `computeDay()` efface la journée entière avant de l'écrire.
	 */
	const DATE = '2020-02-11';

	/** La date de l'arrêté posé par `seedReference()`, distincte de celle que `computeDay()` efface. */
	const DATE_REFERENCE = '2020-02-12';

	/** Les fermes témoins, hors de toute numérotation réelle : [type de ferme => identifiant]. */
	const WITNESSES = [
		\structure\Structure::REAL => 999731,
		\structure\Structure::TEST => 999732,
	];

	/** Le réseau du décor, hors de toute numérotation réelle et distinct de celui de Response. */
	const COMMUNITY = 999502;

	const COMMUNITY_FQN = 'zztest-reseau-departementai';

	const COMMUNITY_NAME = 'zzTest réseau des départements';

	public function setUp(): void {

		Reference::model()->beginTransaction();

		$eCommunity = new \structure\Community([
			'structure' => $this->getStructureCommunity(),
			'fqn' => self::COMMUNITY_FQN,
			'quotationMinimum' => 5,
		]);

		$eFeature = new \structure\Feature([
			'structure' => $this->getStructureCommunity(),
			'hasQuotation' => TRUE,
		]);

		\structure\Community::model()->insert($eCommunity);
		\structure\Feature::model()->insert($eFeature);

		// Les comparaisons se rangent par filière, et des cas en lisent une autre que celle de la cotation
		$this->seedSectorsBase();

		ReferenceLib::forgetCommunities();

	}

	public function tearDown(): void {

		Reference::model()->rollBack();

		ReferenceLib::forgetCommunities();

	}

	private function getStructureCommunity(): \structure\Structure {

		return new \structure\Structure([
			'id' => self::COMMUNITY,
			'name' => self::COMMUNITY_NAME,
			'type' => \structure\Structure::COMMUNITY,
			'communityType' => \structure\Structure::NETWORK,
		]);

	}

	private function call(string $class, string $method, array $arguments = []): mixed {
		return new \ReflectionMethod($class, $method)->invokeArgs(NULL, $arguments);
	}

	/** Une cotation partagée active au kilo : seule son existence et sa filière comptent. */
	private function getQuotation(): Quotation {
		return $this->getQuotationBase('Courgette verte');
	}

	/**
	 * L'arrêté national et celui de deux régions servies, à `DATE_REFERENCE` : trois cotations de base,
	 * deux légumes et un fruit, publiées partout, et dans chaque région assez de fermes pour la comparer
	 * (`QuotationSetting::REGIONS_MINIMUM`). Rend la date.
	 *
	 * Écrit par les Lib sans `build()`, que l'arrêté n'emprunte pas : seul `computeDay()` le calcule, sur
	 * des prix de fermes que la transaction devrait poser par dizaines pour franchir les seuils.
	 */
	private function seedReference(): string {

		$regions = array_slice(array_keys(QuotationSetting::getRegions()), 0, 2);

		$cQuotation = new \Collection();

		foreach(['zzTest légume de l\'arrêté' => Sector::VEGETABLE, 'zzTest second légume de l\'arrêté' => Sector::VEGETABLE, 'zzTest fruit de l\'arrêté' => Sector::FRUIT] as $name => $sector) {
			$eQuotation = $this->createQuotationBase($name, range(1, 12), $sector);
			$cQuotation[$eQuotation['id']] = $eQuotation;
		}

		$price = 2.0;

		foreach($cQuotation as $eQuotation) {

			foreach([Reference::COUNTRY => ['FR'], Reference::REGION => $regions] as $level => $areas) {

				foreach($areas as $area) {

					ReferenceLib::create(new Reference([
						'date' => self::DATE_REFERENCE,
						'quotation' => $eQuotation,
						'type' => Reference::PRIVATE,
						'level' => $level,
						'area' => $area,
						'organic' => Reference::ALL,
						'price' => $price,
						'productPrice' => $price,
						'structures' => QuotationSetting::REGIONS_MINIMUM,
					]));

					$price += 0.5;

				}

			}

		}

		foreach($regions as $area) {

			foreach(range(1, QuotationSetting::REGIONS_MINIMUM) as $rank) {

				RespondentLib::create(new Respondent([
					'date' => self::DATE_REFERENCE,
					'structure' => new \structure\Structure(['id' => 999800 + $rank]),
					'type' => Respondent::PRIVATE,
					'level' => Respondent::REGION,
					'area' => $area,
					'quotations' => [],
				]));

			}

		}

		return self::DATE_REFERENCE;

	}

	private function getComparison(Collect $eCollect, array $filters): array {

		return CommunityDepartmentLib::getComparison(
			$eCollect,
			$filters + ['type' => Reference::PRIVATE, 'organic' => Reference::ALL, 'sector' => NULL],
			SectorLib::getByCommunity()
		);

	}

	/**
	 * Une collecte terminée du réseau du décor, en mémoire : les Libs de lecture ne lisent que
	 * sa grille, son réseau, ses filières et son décompte.
	 */
	private function getCollect(array $grid, \Collection $cSector = new \Collection()): Collect {

		return new Collect([
			'id' => self::COMMUNITY,
			'community' => $this->getStructureCommunity(),
			'endsAt' => '2020-02-10',
			'closedAt' => '2020-02-10 18:00:00',
			'answered' => 12,
			'pricesByZone' => TRUE,
			'cSector' => $cSector,
			'respondents' => 12,
			'grid' => $grid,
		]);

	}

	/**
	 * Une case de la grille : les cotations et leur prix aux particuliers.
	 *
	 * @param array $prices [quotationId => prix]
	 */
	private function getCell(Quotation $eQuotation, array $prices): \Collection {

		$cQuotation = new \Collection();

		foreach($prices as $quotationId => $price) {

			$cQuotation[$quotationId] = new Quotation([
				'id' => $quotationId,
				'sector' => $eQuotation['sector'],
				'resultPrivate' => ['n' => 5, 'price' => $price, 'median' => $price, 'min' => $price, 'max' => $price],
				'resultPro' => NULL,
			]);

		}

		return $cQuotation;

	}

	/**
	 * La zone d'une réponse : le réseau, et le département du réseau quand le code postal
	 * en désigne un. Ni un code étranger ni un réseau éteint n'en ouvrent.
	 */
	public function testResponseAreas(): void {

		$areas = fn(array $properties) => $this->call(ReferenceLib::class, 'getResponseAreas', [new Response($properties + ['community' => $this->getStructureCommunity()])]);

		$this->assertEquals(
			[[Reference::COMMUNITY, (string)self::COMMUNITY], [Reference::COMMUNITY_DEPARTMENT, self::COMMUNITY.'-69']],
			$areas(['legalCountry' => new \user\Country(['code' => 'FR']), 'legalPostcode' => '69003']),
			'une réponse du Rhône alimente le réseau et son département 69'
		);

		$this->assertEquals(
			[[Reference::COMMUNITY, (string)self::COMMUNITY], [Reference::COMMUNITY_DEPARTMENT, self::COMMUNITY.'-01']],
			$areas(['legalCountry' => new \user\Country(), 'legalPostcode' => '01000']),
			'sans pays, la réponse est lue en France, et le code de l\'Ain garde son zéro'
		);

		$this->assertEquals(
			[[Reference::COMMUNITY, (string)self::COMMUNITY]],
			$areas(['legalCountry' => new \user\Country(['code' => 'BE']), 'legalPostcode' => '1000']),
			'une réponse étrangère n\'alimente que le réseau'
		);

		\structure\Feature::model()
			->whereStructure($this->getStructureCommunity())
			->update(['hasQuotation' => FALSE]);

		ReferenceLib::forgetCommunities();

		$this->assertEquals(
			[],
			$areas(['legalCountry' => new \user\Country(['code' => 'FR']), 'legalPostcode' => '69003']),
			'un réseau aux relevés éteints n\'ouvre aucune zone'
		);

	}

	/**
	 * Le gel garde le réseau et ses départements par mode. L'Ain porte un code que PHP garde en
	 * chaîne (`'01'`), le Rhône un code qu'il convertit en entier dès qu'il devient une clé
	 * (`'69'`). La Drôme n'a pas de ligne : sous le seuil, le gel ne l'a pas gardée.
	 */
	public function testDepartmentsOfTheNetwork(): void {

		$eQuotation = $this->getQuotation();

		if($this->assertTrue($eQuotation->notEmpty(), 'le référentiel partagé porte une cotation active au kilo') === FALSE) {
			return;
		}

		$id = $eQuotation['id'];
		$community = (string)self::COMMUNITY;

		$eCollect = $this->getCollect([
			$community => [
				Reference::ALL => $this->getCell($eQuotation, [$id => 17.0]),
				Reference::YES => $this->getCell($eQuotation, [$id => 18.0]),
			],
			QuotationSetting::getCommunityArea(self::COMMUNITY, '69') => [
				Reference::ALL => $this->getCell($eQuotation, [$id => 12.0]),
			],
			QuotationSetting::getCommunityArea(self::COMMUNITY, '01') => [
				Reference::ALL => $this->getCell($eQuotation, [$id => 22.0]),
				Reference::YES => $this->getCell($eQuotation, [$id => 23.0]),
			],
		]);

		$comparison = $this->getComparison($eCollect, []);
		$departments = $comparison['departments'];

		$this->assertEquals(['01', '69'], array_column($departments, 'code'), 'les départements que le gel a gardés, dans l\'ordre des codes');
		$this->assertEquals(['string'], array_values(array_unique(array_map(gettype(...), array_column($departments, 'code')))), 'un code de département est toujours une chaîne, même quand sa clé est devenue un entier');
		$this->assertEquals(['01', '69'], $comparison['columns'], 'chacun a sa colonne');
		$this->assertEquals([NULL, NULL], array_column($departments, 'gap'), 'une seule cotation ne teinte pas la carte');
		$this->assertEquals(22.0, $departments['01']['prices'][$id], 'l\'Ain publie son prix figé');
		$this->assertEquals(12.0, $departments[69]['prices'][$id], 'le Rhône aussi');
		$this->assertFalse(array_key_exists('respondents', $departments['01']), 'un département ne porte pas d\'effectif, que le gel ne garde pas');

		$this->assertEquals([$id => 17.0], $comparison['community']['prices'], 'le prix du réseau sert de repère');
		$this->assertEquals([$id], $comparison['cQuotation']->getIds(), 'le tableau porte la cotation publiée');
		$this->assertEquals([$eQuotation['sector']['id'] => 1], $comparison['sectors'], 'et sa filière la compte');
		$this->assertEquals([Reference::ALL, Reference::YES], $comparison['organics'], 'le menu ne propose que les modes où le réseau publie');

		$comparison = $this->getComparison($eCollect, ['organic' => Reference::YES]);

		$this->assertEquals(['01'], array_column($comparison['departments'], 'code'), 'en bio, seul l\'Ain publie');
		$this->assertEquals(23.0, $comparison['departments']['01']['prices'][$id], 'à son prix bio');
		$this->assertEquals([$id => 18.0], $comparison['community']['prices'], 'face au prix bio du réseau');

		$eSectorOther = SectorLib::getByCommunity()->find(fn(Sector $eSector) => $eSector->is($eQuotation['sector']) === FALSE)->first();

		$comparison = $this->getComparison($eCollect, ['sector' => $eSectorOther['id']]);

		$this->assertEquals([], $comparison['columns'], 'une autre filière ne montre aucune colonne');
		$this->assertEquals([[], []], array_column($comparison['departments'], 'prices'), 'ni aucun prix');
		$this->assertEquals(['01', '69'], array_column($comparison['departments'], 'code'), 'mais garde les départements sur la carte');
		$this->assertEquals([$eQuotation['sector']['id'] => 1], $comparison['sectors'], 'et le menu annonce toujours la filière qui publie');

		$comparison = $this->getComparison($this->getCollect([
			$community => [Reference::ALL => new \Collection()],
			QuotationSetting::getCommunityArea(self::COMMUNITY, '69') => [Reference::ALL => $this->getCell($eQuotation, [$id => 12.0])],
		]), []);

		$this->assertEquals([], $comparison['departments'], 'une cotation que le réseau ne publie pas n\'a pas de repère, et ne fait entrer aucun département');

	}

	/**
	 * La fourchette d'un prix vient des bornes de la grille, réseau et départements, et ne s'écrit
	 * que si elle dit plus que le prix : deux bornes posées et différentes au centime.
	 */
	public function testRanges(): void {

		$eQuotation = $this->getQuotation();

		if($this->assertTrue($eQuotation->notEmpty(), 'le référentiel partagé porte une cotation active au kilo') === FALSE) {
			return;
		}

		$id = $eQuotation['id'];

		$cell = function(?float $min, ?float $max) use ($eQuotation, $id): \Collection {
			return new \Collection([$id => new Quotation([
				'id' => $id,
				'sector' => $eQuotation['sector'],
				'resultPrivate' => ['n' => 5, 'price' => 17.0, 'median' => 17.0, 'min' => $min, 'max' => $max],
				'resultPro' => NULL,
			])]);
		};

		$comparison = $this->getComparison($this->getCollect([
			(string)self::COMMUNITY => [Reference::ALL => $cell(14.5, 19.0)],
			QuotationSetting::getCommunityArea(self::COMMUNITY, '69') => [Reference::ALL => $cell(12.0, 12.001)],
			QuotationSetting::getCommunityArea(self::COMMUNITY, '01') => [Reference::ALL => $cell(NULL, 20.0)],
			QuotationSetting::getCommunityArea(self::COMMUNITY, '26') => [Reference::ALL => $cell(15.0, 18.0)],
		]), []);

		$this->assertEquals([$id => [14.5, 19.0]], $comparison['community']['ranges'], 'le réseau porte sa fourchette');
		$this->assertEquals([$id => [15.0, 18.0]], $comparison['departments'][26]['ranges'], 'un département aussi');
		$this->assertEquals([], $comparison['departments'][69]['ranges'], 'deux bornes égales au centime ne font pas de fourchette');
		$this->assertEquals([], $comparison['departments']['01']['ranges'], 'une borne absente non plus');

		$eSectorOther = SectorLib::getByCommunity()->find(fn(Sector $eSector) => $eSector->is($eQuotation['sector']) === FALSE)->first();

		$comparison = $this->getComparison($this->getCollect([
			(string)self::COMMUNITY => [Reference::ALL => $cell(14.5, 19.0)],
			QuotationSetting::getCommunityArea(self::COMMUNITY, '26') => [Reference::ALL => $cell(15.0, 18.0)],
		]), ['sector' => $eSectorOther['id']]);

		$this->assertEquals([], $comparison['departments'][26]['ranges'], 'une fourchette suit les prix que la filière garde');

	}

	/**
	 * Une collecte figée avant le gel par département ne garde que le réseau, tous modes
	 * confondus, et `hasDetail()` le dit au lieu de laisser croire qu'aucun département ne
	 * publie. Le signe est écrit par le gel, parce qu'un gel récent sans département ni mode au
	 * seuil a la même grille.
	 */
	public function testDetailKept(): void {

		$eQuotation = $this->getQuotation();

		if($this->assertTrue($eQuotation->notEmpty(), 'le référentiel partagé porte une cotation active au kilo') === FALSE) {
			return;
		}

		$grid = [(string)self::COMMUNITY => [Reference::ALL => $this->getCell($eQuotation, [$eQuotation['id'] => 17.0])]];

		$eCollectFormer = $this->getCollect($grid);
		$eCollectFormer['pricesByZone'] = FALSE;

		$this->assertFalse(CommunityDepartmentLib::hasDetail($eCollectFormer), 'un gel d\'avant le lot : le détail n\'a pas été gardé');
		$this->assertTrue(CommunityDepartmentLib::hasDetail($this->getCollect($grid)), 'un gel récent réduit au réseau tous modes confondus, aucun département ni mode n\'ayant atteint le seuil : rien n\'est perdu');

		$eCollectWaiting = $this->getCollect([]);
		$eCollectWaiting['answered'] = NULL;
		$eCollectWaiting['pricesByZone'] = FALSE;

		$this->assertTrue(CommunityDepartmentLib::hasDetail($eCollectWaiting), 'une collecte terminée que la nuit n\'a pas encore figée n\'a rien perdu');

	}

	/**
	 * L'écart médian d'un département : NULL sous MAP_COMPARISON_PRICES prix, la médiane des
	 * deux du milieu sur un compte pair.
	 */
	public function testGap(): void {

		$references = array_fill(1, 12, 10.0);
		$gap = fn(array $prices) => $this->call(CommunityDepartmentLib::class, 'getGap', [$prices, $references]);

		$this->assertEquals(NULL, $gap(array_fill(1, QuotationSetting::MAP_COMPARISON_PRICES - 1, 11.0)), 'sous le plancher, aucun écart');
		$this->assertEquals(0.1, round($gap(array_fill(1, QuotationSetting::MAP_COMPARISON_PRICES, 11.0)), 4), 'au plancher, l\'écart se mesure');
		$this->assertEquals(0.15, round($gap([1 => 9.0, 2 => 9.0, 3 => 9.0, 4 => 9.0, 5 => 11.0, 6 => 12.0, 7 => 12.0, 8 => 12.0, 9 => 12.0, 10 => 12.0]), 4), 'sur un compte pair, la moyenne des deux valeurs du milieu');

	}

	/**
	 * Le neutre du barème : le texte et le fond disent la même chose de la même case.
	 *
	 * Vu sur le 6388, l'Ardèche affichait « = » sur un fond teinté « au-dessus ». Les deux
	 * lisent désormais `ChartUi::isFlatGap()` : sous un demi-point l'écart s'arrondit à
	 * « = » et la case reste blanche, à un demi-point il s'écrit « +1 % » et se teinte.
	 */
	public function testFlatGapIsNotTinted(): void {

		$fills = $this->call(ChartUi::class, 'getGapFills', [['07' => 0.004, '26' => 0.005, '69' => 0.2, '01' => NULL]]);

		$this->assertEquals('=', ChartUi::getGap(0.004), 'un écart de 0,4 % s\'arrondit à « = »');
		$this->assertEquals('white', $fills['07'], 'et sa case ne se teinte pas');

		$this->assertEquals('+'.\util\TextUi::pc(1), ChartUi::getGap(0.005), 'un écart de 0,5 % s\'écrit « +1 % »');
		$this->assertTrue(str_contains($fills['26'], 'var(--quotation-above)'), 'et sa case se teinte');

		$this->assertEquals('var(--background-light)', $fills['01'], 'un département sans prix garde le fond des zones sans donnée');

		// La carte des régions part de prix : le même demi-point y passe par une division, et
		// les deux cartes doivent pourtant se lire de la même façon.
		$this->assertEquals(
			$fills,
			$this->call(ChartUi::class, 'getAreaFills', [['07' => 100.4, '26' => 100.5, '69' => 120.0, '01' => NULL], 100.0]),
			'la carte des régions rend les mêmes fonds pour les mêmes écarts'
		);

	}

	/**
	 * L'onglet Régions d'une collecte ne se lit que face au réseau : sans aucun prix du réseau sur
	 * le circuit et le mode choisis, il le dit au lieu de rendre la France et ses régions seules, qui
	 * ne viennent pas de la collecte. Sa date est celle de l'arrêté national, et son libellé le dit ;
	 * l'écran d'une ferme garde le sien.
	 */
	public function testRegionsNeedTheNetwork(): void {

		$date = $this->seedReference();

		$eQuotation = $this->getQuotation();
		$eCollectEmpty = $this->getCollect([]);
		$empty = RegionLib::getComparison($date, Reference::PRIVATE, Reference::ALL, NULL, $eCollectEmpty);

		if(
			$this->assertTrue($eQuotation->notEmpty(), 'le référentiel partagé porte une cotation active au kilo') === FALSE or
			$this->assertTrue($empty['cQuotation']->notEmpty(), 'le dernier arrêté ('.$date.') porte un socle') === FALSE
		) {
			return;
		}

		$eStructure = $this->getStructureCommunity();
		$filters = ResultLib::getFilters(['type' => Reference::PRIVATE]);
		$cSector = SectorLib::getByCommunity();
		$sentence = "Le réseau ne publie aucun prix avec ces filtres pour cette collecte";

		// Des prix figés ailleurs que sous ces filtres : la grille n'est vide que pour ces filtres-ci.
		$eCollectEmpty['grid'] = [(string)Reference::ALL => []];

		$ui = new RegionUi($eCollectEmpty, 3);

		foreach([
			'le classement' => $ui->get($eStructure, $filters, $date, $empty, 'ranking', $cSector),
			'le tableau' => $ui->get($eStructure, $filters, $date, $empty, 'matrix', $cSector),
			'le duel' => $ui->getArea($eStructure, $filters, $empty, [], $empty['communityArea'], QuotationSetting::COUNTRY_SPLIT, $cSector),
		] as $view => $h) {

			$this->assertTrue(str_contains($h, $sentence), 'sans prix du réseau, '.$view.' dit que le réseau ne publie rien');
			$this->assertTrue(str_contains($h, 'Il faut 3 fermes'), 'puis le seuil du réseau');
			$this->assertTrue(str_contains($h, 'util-filters'), 'sous les filtres, gardés');
			$this->assertFalse(str_contains($h, 'quotation-ranking') or str_contains($h, 'quotation-matrix') or str_contains($h, 'quotation-duel-zones'), 'sans rien de la France ni des régions');

		}

		$matrix = $ui->get($eStructure, $filters, $date, $empty, 'matrix', $cSector);

		$this->assertTrue(str_contains($matrix, 'view=matrix') and str_contains($matrix, 'view=ranking') === FALSE, 'les filtres du tableau vide restent sur le tableau');

		$eCollect = $this->getCollectFromCountry($eQuotation, $empty['country']);
		$with = RegionLib::getComparison($date, Reference::PRIVATE, Reference::ALL, NULL, $eCollect);

		$h = new RegionUi($eCollect, 3)->get($eStructure, $filters, $date, $with, 'ranking', $cSector);

		$this->assertFalse(str_contains($h, $sentence), 'avec des prix du réseau, les régions se lisent');
		$this->assertTrue(str_contains($h, 'France et régions au '), 'et la date nomme l\'arrêté national qu\'elle date');

		$this->assertTrue(str_starts_with(new \ReflectionMethod(RegionUi::class, 'getContext')->invoke(new RegionUi(), $date), 'Relevé du '), 'l\'écran d\'une ferme garde son libellé');

	}

	/**
	 * La zone d'un département de réseau tient dans la borne de `area`.
	 *
	 * La colonne est un varchar(255) : ce qui borne à douze, c'est le préfixe des neuf
	 * clés, où deux zones qui se confondent s'écraseraient sur l'UNIQUE de l'arrêté, et la
	 * plage que `build()` tient du schéma.
	 */
	public function testCommunityAreaFitsTheBound(): void {

		[, $length] = Reference::model()->getPropertyRange('area');

		$this->assertTrue(
			strlen(QuotationSetting::getCommunityArea(99999999, '971')) <= $length,
			'un identifiant de groupe à huit chiffres tient dans les '.$length.' caractères, département d\'outre-mer compris'
		);

		$this->assertTrue(
			strlen(QuotationSetting::getCommunityArea(999999999, '971')) > $length,
			'un identifiant à neuf chiffres déborde, et le script de reprise le refuse avant tout calcul'
		);

	}

	/**
	 * Une ferme témoin, active, d'un département coté (le Rhône), de ce type de ferme. Aucune n'est la
	 * ferme 7 ni une structure du décor, que `StructureLib::getInstalledSql()` exclut par construction.
	 *
	 * Écrite en direct : `StructureLib::create()` crée la base `structure_<id>`, dont le
	 * `CREATE DATABASE` validerait la transaction. L'arrêté ne lit d'elle que son type, son statut et son
	 * adresse.
	 */
	private function createWitness(string $producerType): \structure\Structure {

		$eStructure = new \structure\Structure([
			'id' => self::WITNESSES[$producerType],
			'name' => 'zzTest ferme témoin '.$producerType,
			'type' => \structure\Structure::PRODUCER,
			'producerType' => $producerType,
			'legalEmail' => 'zztest.temoin.'.$producerType.'@example.org',
			'legalPostcode' => '69003',
			'legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]),
			'status' => \structure\Structure::ACTIVE,
		]);

		\structure\Structure::model()->insert($eStructure);

		return $eStructure;

	}

	public function testNotInstalledStaysOut(): void {

		$eQuotation = $this->getQuotation();
		$witnesses = [
			\structure\Structure::TEST => $this->createWitness(\structure\Structure::TEST),
			\structure\Structure::REAL => $this->createWitness(\structure\Structure::REAL),
		];

		\structure\Affiliation::model()
			->whereStructureCommunity($this->getStructureCommunity())
			->delete();

		foreach($witnesses as $eStructure) {

			// Écrit en direct : `AffiliationLib::create()` exige un utilisateur membre des deux
			// structures, et le réseau du décor n'a pas de membre. Seul le rattachement compte ici,
			// l'arrêté ne lit pas l'utilisateur : il porte un identifiant qui ne désigne personne.
			$eAffiliation = new \structure\Affiliation([
				'user' => new \user\User(['id' => self::COMMUNITY]),
				'structureProducer' => $eStructure,
				'structureCommunity' => $this->getStructureCommunity(),
				'contributesQuotation' => TRUE,
			]);

			\structure\Affiliation::model()->insert($eAffiliation);

			SuggestionLib::create(new Suggestion([
				'structure' => $eStructure,
				'quotation' => $eQuotation,
				'type' => Suggestion::PRIVATE,
				'price' => 3.0,
				'startsAt' => self::DATE,
				'endsAt' => '2020-12-31',
			]));

		}

		ReferenceLib::computeDay(self::DATE);

		$contributors = ReferenceDaily::model()
			->select(['structure'])
			->whereDate(self::DATE)
			->whereLevel(ReferenceDaily::COMMUNITY_DEPARTMENT)
			->whereArea('LIKE', self::COMMUNITY.'-%')
			->getCollection()
			->getColumnCollection('structure')
			->getIds();

		$this->assertTrue(in_array($witnesses[\structure\Structure::REAL]['id'], $contributors), 'la ferme installée '.$witnesses[\structure\Structure::REAL]['id'].' alimente son département du réseau');
		$this->assertFalse(in_array($witnesses[\structure\Structure::TEST]['id'], $contributors), 'la ferme de test '.$witnesses[\structure\Structure::TEST]['id'].' ne l\'alimente pas');

	}

	/**
	 * Les prix gelés du réseau : ceux de la France majorés de 10 %.
	 */
	private function getCollectFromCountry(Quotation $eQuotation, array $country): Collect {

		return $this->getCollect([
			(string)self::COMMUNITY => [
				Reference::ALL => $this->getCell($eQuotation, array_map(fn(float $price) => round($price * 1.1, 2), $country)),
			],
		]);

	}

	/** Ce qui fait le socle des régions, sans le réseau. */
	private function getBase(array $comparison): array {

		return [
			'areas' => $comparison['areas'],
			'others' => $comparison['others'],
			'cQuotation' => $comparison['cQuotation']->getIds(),
			'sectors' => $comparison['sectors'],
			'prices' => $comparison['prices'],
			'country' => $comparison['country'],
			'confidences' => $comparison['confidences'],
		];

	}

	/**
	 * Sur l'arrêté que pose `seedReference()` : le réseau publie tout le socle sauf une cotation, plus une
	 * cotation que la France ne publie pas. Le socle doit rester le même octet pour octet, que la
	 * collecte ait des prix ou non, et le réseau se lire dessus avec un trou.
	 */
	public function testNetworkLeavesTheRegionsUntouched(): void {

		$date = $this->seedReference();

		$eQuotation = $this->getQuotation();
		$base = RegionLib::getComparison($date, Reference::PRIVATE, Reference::ALL, NULL, $this->getCollect([]));
		$shared = $base['cQuotation']->getIds();

		if(
			$this->assertTrue($eQuotation->notEmpty(), 'le référentiel partagé porte une cotation active au kilo') === FALSE or
			$this->assertTrue(count($shared) >= 2, 'le dernier arrêté ('.$date.') porte un socle déclaré d\'au moins deux cotations') === FALSE or
			$this->assertTrue(count($base['areas']) >= 1, 'et au moins une région comparée') === FALSE
		) {
			return;
		}

		$this->assertEquals(NULL, RegionLib::getComparison($date, Reference::PRIVATE, Reference::ALL)['community'], 'sans collecte, l\'écran d\'une ferme n\'a aucun réseau à part');
		$this->assertEquals(NULL, $base['community']['gap'], 'une collecte sans prix ne situe pas le réseau');
		$this->assertEquals([], $base['organics'], 'ni ne propose aucun mode');

		$missing = array_shift($shared);

		$outside = Quotation::model()
			->select(['id'])
			->whereId('NOT IN', array_keys($base['country']))
			->sort(['id' => SORT_ASC])
			->get();

		$this->assertTrue($outside->notEmpty(), 'la base porte une cotation que la France ne publie pas');

		$eCollect = $this->getCollectFromCountry($eQuotation, array_intersect_key($base['country'], array_flip($shared)) + [$outside['id'] => 5.0]);

		$with = RegionLib::getComparison($date, Reference::PRIVATE, Reference::ALL, NULL, $eCollect);

		$this->assertEquals($this->getBase($base), $this->getBase($with), 'le réseau ne change rien au socle, aux régions ni à leurs prix');
		$this->assertFalse(array_key_exists((string)self::COMMUNITY, $with['prices']), 'ses prix ne sont pas rangés parmi ceux des régions');

		$community = $with['community'];

		$this->assertEquals((string)self::COMMUNITY, $community['area'], 'la zone du réseau est son identifiant, en chaîne');
		$this->assertEquals(self::COMMUNITY_NAME, $community['name'], 'il porte le nom du réseau de la collecte');
		$this->assertEquals(12, $community['respondents'], 'et le décompte de la tête de la collecte');
		$this->assertEquals([], $community['confidences'], 'sans aucune marque de confiance, qu\'un prix figé ne porte pas');
		$this->assertEquals(QuotationSetting::COUNTRY_SPLIT, $community['region'], 'sans région choisie, le duel s\'ouvre sur la France');
		$this->assertEquals(count($shared), $community['quotations'], 'le réseau se compare sur le socle moins la cotation qu\'il ne publie pas');
		$this->assertEquals($this->sorted($shared), $this->sorted(array_keys($community['prices'])), 'la cotation absente du prix France ne figure pas parmi ses prix');
		$this->assertEquals(0.1, round($community['gap'], 2), 'son écart est de 10 %');
		$this->assertEquals([count($shared), 0], [$community['above'], $community['below']], 'toutes ses cotations sont au-dessus');
		$this->assertEquals([Reference::ALL], $with['organics'], 'le réseau ne propose que les modes où il publie');

		$region = array_key_first($base['areas']);

		$this->assertEquals($region, RegionLib::getComparison($date, Reference::PRIVATE, Reference::ALL, NULL, $eCollect, $region)['community']['region'], 'une région choisie et comparée ouvre le duel');
		$this->assertEquals(QuotationSetting::COUNTRY_SPLIT, RegionLib::getComparison($date, Reference::PRIVATE, Reference::ALL, NULL, $eCollect, 'ZZZ')['community']['region'], 'une région absente de l\'arrêté le rend à la France');

		// Rejoué sur une filière : le socle réduit est le même, et le réseau s'y lit.
		$sector = $base['cQuotation'][$shared[0]]['sector']['id'];

		$baseSector = RegionLib::getComparison($date, Reference::PRIVATE, Reference::ALL, $sector, $this->getCollect([]));
		$withSector = RegionLib::getComparison($date, Reference::PRIVATE, Reference::ALL, $sector, $eCollect);

		$this->assertEquals($this->getBase($baseSector), $this->getBase($withSector), 'sur une filière non plus, le réseau ne change rien');
		$this->assertEquals(count(array_diff($baseSector['cQuotation']->getIds(), [$missing])), $withSector['community']['quotations'], 'le réseau se compare sur le socle de la filière');

		// Les filières d'une collecte bornent la France et les régions comme le réseau : une
		// cotation d'une filière que la collecte n'a pas demandée ne se compare pas.
		$eCollectSector = $this->getCollectFromCountry($eQuotation, []);
		$eCollectSector['cSector'] = new \Collection([$sector => new Sector(['id' => $sector])]);

		$sectors = RegionLib::getComparison($date, Reference::PRIVATE, Reference::ALL, NULL, $eCollectSector)['cQuotation']->getColumnCollection('sector')->getIds();

		$this->assertEquals([$sector], array_values(array_unique($sectors)), 'une collecte bornée à une filière ne compare que ses cotations');

		// Le contrôle sait voir un socle qui change : retirer un prix d'une région comparée le réduit.
		// Écriture directe : seul `computeDay()` écrit l'arrêté, et le rejouer recalculerait toute la journée.
		Reference::model()
			->whereDate($date)
			->whereLevel(Reference::REGION)
			->whereArea($region)
			->whereQuotation($shared[0])
			->whereType(Reference::PRIVATE)
			->whereOrganic(Reference::ALL)
			->delete();

		$reduced = RegionLib::getComparison($date, Reference::PRIVATE, Reference::ALL, NULL, $eCollect);

		$this->assertEquals(count($base['cQuotation']) - 1, $reduced['cQuotation']->count(), 'un prix retiré à une région comparée réduit le socle, et la comparaison le voit');
		$this->assertEquals(count($shared) - 1, $reduced['community']['quotations'], 'le réseau suit le socle réduit');

	}

	private function sorted(array $values): array {
		sort($values);
		return $values;
	}

}
?>
