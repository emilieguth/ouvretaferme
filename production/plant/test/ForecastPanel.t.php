<?php
namespace plant;

/**
 * Le panneau d'une espèce du prévisionnel : sa lecture ne crée rien, et son enregistrement n'écrit que les prévisions
 * de l'espèce et de la saison postées, lues par le serveur, puis la durée de conservation de l'espèce.
 *
 * Les routes se jouent sur la structure du décor (F1), dans la transaction du test.
 *
 * Lancement : dev/test package=plant file=ForecastPanel
 */
class ForecastPanelTest extends \series\SeriesFixtureTest {

	private function createForecast(Plant $ePlant, int $season, int $quantity, string $unit = Forecast::KG): Forecast {

		$eForecast = new Forecast([
			'structure' => $this->eStructure,
			'season' => $season,
			'plant' => $ePlant,
			'unit' => $unit,
			'quantity' => $quantity,
			'privatePrice' => 2.0,
			'privatePart' => 100,
			'proPrice' => NULL,
			'proPart' => 0,
		]);

		// Sans ForecastLib::create() ni build() : le décor pose une prévision valide (parts complémentaires, saison de la
		// structure), et une prévision d'une saison passée que la page de création ne propose plus
		Forecast::model()->insert($eForecast);

		return $eForecast;

	}

	private function getForecast(Forecast $eForecast): Forecast {

		return Forecast::model()
			->select(['quantity', 'privatePart', 'proPart', 'privatePrice', 'proPrice'])
			->whereId($eForecast['id'])
			->get();

	}

	/**
	 * Sur une saison où une espèce est cultivée sans prévision, l'écran sèmerait la prévision
	 * (`ForecastLib::getByStructure()`) : le panneau, lui, ne crée rien et refuse l'espèce.
	 */
	public function testPlantWritesNothing(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation();

		$count = fn() => Forecast::model()->whereStructure($this->eStructure)->count();

		$before = $count();

		$action = $this->run('plant', 'GET', [
			'season' => $this->getSeason(),
			'plant' => $eCultivation['plant']['id'],
			'unit' => Forecast::KG,
		], $this->getMember());

		$this->assertTrue($action instanceof \NotExistsAction, 'une espèce sans prévision dans la saison n\'a pas de panneau');
		$this->assertEquals($before, $count(), 'et sa lecture ne crée aucune prévision');

		$this->createForecast($eCultivation['plant'], $this->getSeason(), 10);

		$action = $this->run('plant', 'GET', [
			'season' => $this->getSeason(),
			'plant' => $eCultivation['plant']['id'],
			'unit' => Forecast::KG,
		], $this->getMember());

		$this->assertTrue($action instanceof \ViewAction, 'avec sa prévision, le panneau s\'ouvre');
		$this->assertEquals($before + 1, $count(), 'toujours sans rien créer');

	}

	public function testUpdatePlant(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$ePlant = $this->getPlant();
		$eForecast = $this->createForecast($ePlant, $this->getSeason(), 10);

		$action = $this->run('doUpdatePlant', 'POST', [
			'season' => $this->getSeason(),
			'plant' => $ePlant['id'],
			'unit' => Forecast::KG,
			'quantity' => [$eForecast['id'] => '200'],
			'privatePart' => [$eForecast['id'] => '30'],
			'privatePrice' => [$eForecast['id'] => '2.5'],
			'proPrice' => [$eForecast['id'] => '1.5'],
			'storage' => '6',
		], $this->getMember());

		$this->assertTrue($action instanceof \ViewAction, 'l\'espèce s\'enregistre');

		$eForecastAfter = $this->getForecast($eForecast);

		$this->assertEquals(200, $eForecastAfter['quantity'], 'l\'objectif de vente est le total posté');
		$this->assertEquals(30, $eForecastAfter['privatePart'], 'la part des particuliers est celle de la barre');
		$this->assertEquals(70, $eForecastAfter['proPart'], 'celle des professionnels est son complément');
		$this->assertEquals(1.5, $eForecastAfter['proPrice'], 'le prix aux professionnels est écrit');

		$this->assertEquals(6, Plant::model()->select(['storage'])->whereId($ePlant['id'])->get()['storage'], 'la durée de conservation de l\'espèce est écrite');

	}

	/**
	 * Le panneau est celui d'une ligne : d'une espèce vendue en deux unités, il ne lit que l'unité demandée, et une
	 * unité que l'espèce ne porte pas dans la saison n'a pas de panneau.
	 */
	public function testPlantTwoUnits(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$ePlant = $this->getPlant();
		$this->createForecast($ePlant, $this->getSeason(), 10);
		$eForecastBunch = $this->createForecast($ePlant, $this->getSeason(), 20, Forecast::BUNCH);

		$input = fn(?string $unit) => ['season' => $this->getSeason(), 'plant' => $ePlant['id']] + (($unit === NULL) ? [] : ['unit' => $unit]);

		$action = $this->run('plant', 'GET', $input(Forecast::BUNCH), $this->getMember());

		if($this->assertTrue($action instanceof \ViewAction, 'le panneau de la ligne à la botte s\'ouvre') === FALSE) {
			return;
		}

		$data = $this->getData($action);

		$this->assertEquals($eForecastBunch['id'], $data->eForecast['id'], 'sur la prévision de cette unité');

		$panel = new ForecastUi()->getPlant($data->eStructure, $this->getSeason(), $data->ePlant, $data->eForecast);

		$this->assertEquals(0, substr_count($panel->body, 'this.focus();'), 'aucun champ ne prend le focus à l\'ouverture, le clavier du téléphone ne surgit pas');

		$this->assertTrue($this->run('plant', 'GET', $input(Forecast::UNIT), $this->getMember()) instanceof \NotExistsAction, 'une unité que l\'espèce ne porte pas n\'a pas de panneau');
		$this->assertTrue($this->run('plant', 'GET', $input(NULL), $this->getMember()) instanceof \NotExistsAction, 'ni une adresse sans unité');
		$this->assertTrue($this->run('plant', 'GET', $input('nimporte'), $this->getMember()) instanceof \NotExistsAction, 'ni une unité qui n\'existe pas');

	}

	/**
	 * Les prix du panneau s'écrivent dans un champ texte : la virgule des décimales et l'espace des milliers sont
	 * relus par `build()` (`\Filter::normalize()`), et un prix qui n'est pas un nombre reste refusé.
	 */
	public function testUpdatePlantDecimalComma(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$ePlant = $this->getPlant();
		$eForecast = $this->createForecast($ePlant, $this->getSeason(), 10);

		$post = fn(string $private, string $pro) => [
			'season' => $this->getSeason(),
			'plant' => $ePlant['id'],
			'unit' => Forecast::KG,
			'quantity' => [$eForecast['id'] => '10'],
			'privatePart' => [$eForecast['id'] => '100'],
			'privatePrice' => [$eForecast['id'] => $private],
			'proPrice' => [$eForecast['id'] => $pro],
		];

		$action = $this->run('doUpdatePlant', 'POST', $post('3,50', "1\u{00A0}200,5"), $this->getMember());

		$this->assertTrue($action instanceof \ViewAction, 'des prix écrits avec la virgule s\'enregistrent');
		$this->assertEquals(3.5, $this->getForecast($eForecast)['privatePrice'], 'la virgule est relue comme le séparateur des décimales');
		$this->assertEquals(1200.5, $this->getForecast($eForecast)['proPrice'], 'l\'espace des milliers est retiré');

		$this->run('doUpdatePlant', 'POST', $post('trois', '1'), $this->getMember());

		$this->assertEquals(3.5, $this->getForecast($eForecast)['privatePrice'], 'un prix qui n\'est pas un nombre n\'est pas écrit');

	}

	/**
	 * Le panneau des séries d'une espèce se lit à qui lit le prévisionnel, sans rien créer, et se refuse hors de la
	 * structure ou sans prévision de l'espèce dans la saison.
	 */
	public function testSeries(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation();
		$ePlant = $eCultivation['plant'];
		$input = ['season' => $this->getSeason(), 'plant' => $ePlant['id']];

		$this->assertTrue($this->run('series', 'GET', $input, $this->getMember()) instanceof \NotExistsAction, 'une espèce sans prévision n\'a pas de panneau des séries');

		$this->createForecast($ePlant, $this->getSeason(), 10);

		$count = fn() => Forecast::model()->whereStructure($this->eStructure)->count();
		$before = $count();

		$action = $this->run('series', 'GET', $input, $this->getMember());

		$this->assertTrue($action instanceof \ViewAction, 'avec sa prévision, le panneau des séries s\'ouvre');
		$this->assertEquals(1, $this->getData($action)->ccForecast[$ePlant['id']]->first()['cCultivation']->count(), 'il porte la culture de l\'espèce');
		$this->assertEquals($before, $count(), 'sans rien créer');

		$data = $this->getData($action);
		$panel = new ForecastUi()->getSeries($data->eStructure, $this->getSeason(), $data->ePlant, $data->ccForecast[$ePlant['id']], $data->cActionMain);

		$this->assertTrue(str_contains($panel->body, 'post-structure="'.$this->eStructure['id'].'"'), 'chaque saisie sur place poste la structure, que la route de la culture charge par la requête');

		$eUserOther = $this->getUser('decor.f2.admin@example.org');

		if($this->assertTrue($eUserOther->notEmpty(), 'le décor porte le gérant d\'une autre structure')) {
			$this->assertFalse($this->run('series', 'GET', $input, $eUserOther) instanceof \ViewAction, 'le gérant d\'une autre structure ne l\'ouvre pas');
		}

		$this->assertFalse($this->run('series', 'GET', $input, new \user\User()) instanceof \ViewAction, 'sans compte, il ne s\'ouvre pas');

	}

	/**
	 * La conservation montrée est celle que le calcul par mois emploie : la durée saisie par la structure, sinon celle du
	 * référentiel (`PlantLib::getStorageDefault()`), et rien sans l'une ni l'autre.
	 */
	public function testStorageShown(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation();
		$ePlant = $eCultivation['plant'];
		$this->createForecast($ePlant, $this->getSeason(), 10);

		$storage = function() use($ePlant): int {
			$ccForecast = ForecastLib::getReadOnlyWithCultivations($this->eStructure, $this->getSeason());
			return $ccForecast[$ePlant['id']]->first()['plant']['storageWeeks'];
		};

		$ePlant['storage'] = NULL;
		PlantLib::update($ePlant, ['storage']);

		$this->assertEquals(0, $storage(), 'sans durée saisie ni référence, aucune conservation');

		$name = 'Espèce commune du décor '.uniqid();

		// build() validerait une saisie, et le référentiel n'en a aucune : le décor veut une durée de référence exacte.
		$ePlantReference = new \reference\Plant([
			'name' => $name,
			'fqn' => toFqn($name),
			'storage' => 9,
			'cycle' => \reference\Plant::ANNUAL,
		]);
		\reference\PlantLib::create($ePlantReference);

		// Aucun écran ne rattache une espèce à sa référence après coup : le décor pose le lien que la copie du référentiel aurait posé.
		Plant::model()->update($ePlant, ['reference' => $ePlantReference]);

		$this->assertEquals(9, $storage(), 'sans durée saisie, celle du référentiel');

		$ePlant['storage'] = 5;
		PlantLib::update($ePlant, ['storage']);

		$this->assertEquals(5, $storage(), 'la durée saisie passe avant celle du référentiel');

		$this->assertEquals('', PlantUi::getStorageDuration(0), 'sans durée, rien ne s\'écrit');

	}

	/**
	 * Une culture d'une série clôturée ne compte plus parmi les cultures sans rendement : le badge de l'espèce part
	 * quand c'est la seule, et reste pour une série ouverte (`ForecastMonthLib::isWithoutYield()`).
	 */
	public function testWithoutYieldClosed(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation();
		$ePlant = $eCultivation['plant'];
		$this->createForecast($ePlant, $this->getSeason(), 10);

		$withoutYield = function() use($ePlant): int {
			$ccForecast = ForecastLib::getReadOnlyWithCultivations($this->eStructure, $this->getSeason());
			return $ccForecast[$ePlant['id']]->first()['withoutYield'];
		};

		$this->assertEquals(NULL, \series\Cultivation::model()->select(['yieldExpected'])->whereId($eCultivation['id'])->get()['yieldExpected'], 'le décor pose une culture sans rendement');
		$this->assertEquals(1, $withoutYield(), 'une série ouverte sans rendement garde son badge');

		$eSeries = $eCultivation['series'];
		$eSeries['status'] = \series\Series::CLOSED;
		$eSeries['outcome'] = NULL;
		$eSeries['comment'] = NULL;
		\series\SeriesLib::closeCollection(new \Collection([$eSeries]));

		$this->assertEquals(0, $withoutYield(), 'sa seule culture sans rendement étant clôturée, l\'espèce n\'a plus de badge');

	}

	/**
	 * Un identifiant posté qui n'est pas une prévision de l'espèce et de la saison du panneau n'est jamais lu.
	 */
	public function testForeignIgnored(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$ePlant = $this->getPlant();
		$ePlantOther = $this->createPlant();

		$eForecast = $this->createForecast($ePlant, $this->getSeason(), 10);
		$eForecastOtherPlant = $this->createForecast($ePlantOther, $this->getSeason(), 20);
		$eForecastOtherSeason = $this->createForecast($ePlant, $this->getSeason() - 1, 30);

		$input = fn(int $value) => [
			$eForecast['id'] => $value,
			$eForecastOtherPlant['id'] => $value,
			$eForecastOtherSeason['id'] => $value,
		];

		$this->run('doUpdatePlant', 'POST', [
			'season' => $this->getSeason(),
			'plant' => $ePlant['id'],
			'unit' => Forecast::KG,
			'quantity' => $input(999),
			'privatePart' => $input(50),
			'privatePrice' => $input(3),
			'proPrice' => $input(3),
		], $this->getMember());

		$this->assertEquals(999, $this->getForecast($eForecast)['quantity'], 'la prévision du panneau est écrite');
		$this->assertEquals(20, $this->getForecast($eForecastOtherPlant)['quantity'], 'celle d\'une autre espèce ne l\'est pas');
		$this->assertEquals(30, $this->getForecast($eForecastOtherSeason)['quantity'], 'ni celle d\'une autre saison');

	}

	/**
	 * Le panneau n'écrit que sa ligne : l'autre unité de l'espèce reste telle qu'elle est en base, même quand son
	 * identifiant est posté avec des valeurs.
	 */
	public function testOtherUnitKept(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$ePlant = $this->getPlant();
		$eForecast = $this->createForecast($ePlant, $this->getSeason(), 10);
		$eForecastBunch = $this->createForecast($ePlant, $this->getSeason(), 40, Forecast::BUNCH);

		$this->run('doUpdatePlant', 'POST', [
			'season' => $this->getSeason(),
			'plant' => $ePlant['id'],
			'unit' => Forecast::KG,
			'quantity' => [$eForecast['id'] => '200', $eForecastBunch['id'] => '999'],
			'privatePart' => [$eForecast['id'] => '30', $eForecastBunch['id'] => '10'],
			'privatePrice' => [$eForecast['id'] => '2.5', $eForecastBunch['id'] => '9'],
			'proPrice' => [$eForecast['id'] => '1.5', $eForecastBunch['id'] => '9'],
		], $this->getMember());

		$this->assertEquals(200, $this->getForecast($eForecast)['quantity'], 'la ligne du panneau est écrite');

		$eForecastBunchAfter = $this->getForecast($eForecastBunch);

		$this->assertEquals(40, $eForecastBunchAfter['quantity'], 'l\'autre unité garde son objectif');
		$this->assertEquals(100, $eForecastBunchAfter['privatePart'], 'sa répartition');
		$this->assertEquals(2.0, $eForecastBunchAfter['privatePrice'], 'et son prix');

	}

	/**
	 * Un POST dont les champs ne portent pas la ligne du panneau est refusé et la laisse telle qu'elle est en base :
	 * construite sans ses champs, elle perdrait son objectif, ses prix et sa répartition.
	 */
	public function testUpdatePlantNotPosted(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$ePlant = $this->getPlant();
		$eForecast = $this->createForecast($ePlant, $this->getSeason(), 10);
		$eForecastBunch = $this->createForecast($ePlant, $this->getSeason(), 40, Forecast::BUNCH);

		$before = $this->getForecast($eForecast);

		$action = $this->run('doUpdatePlant', 'POST', [
			'season' => $this->getSeason(),
			'plant' => $ePlant['id'],
			'unit' => Forecast::KG,
			'quantity' => [$eForecastBunch['id'] => '999'],
			'privatePart' => [$eForecastBunch['id'] => '10'],
			'privatePrice' => [$eForecastBunch['id'] => '9'],
			'proPrice' => [$eForecastBunch['id'] => '9'],
		], $this->getMember());

		$after = $this->getForecast($eForecast);

		$this->assertFalse($action instanceof \ViewAction, 'la ligne absente du POST n\'est pas enregistrée');
		$this->assertEquals(10, $after['quantity'], 'elle garde son objectif');
		$this->assertEquals($before['privatePart'], $after['privatePart'], 'sa répartition');
		$this->assertEquals($before['privatePrice'], $after['privatePrice'], 'et son prix');
		$this->assertEquals(40, $this->getForecast($eForecastBunch)['quantity'], 'l\'autre unité n\'est pas écrite non plus');

	}

	/**
	 * La barre tirée dans le tableau n'écrit que la part de la prévision postée, et sa part aux professionnels en
	 * complément ; une part hors de 0 à 100 ou vide n'écrit rien, et la réponse ne crée aucune prévision.
	 */
	public function testUpdatePart(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$ePlant = $this->getPlant();
		$eForecast = $this->createForecast($ePlant, $this->getSeason(), 10);

		$count = fn() => Forecast::model()->whereStructure($this->eStructure)->count();
		$before = $count();

		$action = $this->run('doUpdatePart', 'POST', [
			'id' => $eForecast['id'],
			'privatePart' => '30',
		], $this->getMember());

		$eForecastAfter = $this->getForecast($eForecast);

		$this->assertTrue($action instanceof \ViewAction, 'la part est enregistrée');
		$this->assertEquals(30, $eForecastAfter['privatePart'], 'aux particuliers');
		$this->assertEquals(70, $eForecastAfter['proPart'], 'aux professionnels, le complément');
		$this->assertEquals(10, $eForecastAfter['quantity'], 'le volume est inchangé');
		$this->assertEquals(2.0, $eForecastAfter['privatePrice'], 'le prix aussi');
		$this->assertEquals($before, $count(), 'la réponse ne crée aucune prévision');

		foreach(['150', '-1', ''] as $value) {

			$action = $this->run('doUpdatePart', 'POST', [
				'id' => $eForecast['id'],
				'privatePart' => $value,
			], $this->getMember());

			$this->assertFalse($action instanceof \ViewAction, 'une part de « '.$value.' » est refusée');
			$this->assertEquals(30, $this->getForecast($eForecast)['privatePart'], 'et n\'écrit rien');

		}

		$action = $this->run('doUpdatePart', 'POST', [
			'id' => $eForecast['id'] + 1000000,
			'privatePart' => '50',
		], $this->getMember());

		$this->assertTrue($action instanceof \NotExistsAction, 'un identifiant sans prévision dans la base de la structure n\'existe pas ; le gérant d\'une autre structure est refusé par testRefused()');

	}

	/**
	 * Un seul des deux prix renseigné : tout le volume part à ce prix, sans que la part enregistrée change. Le
	 * prévisionnel de la comptabilité lit le même montant par `Forecast::getSales()`.
	 */
	public function testSinglePrice(): void {
		$eForecast = new Forecast([
			'privatePrice' => 3.5,
			'privatePart' => 92,
			'proPrice' => NULL,
			'proPart' => 8,
		]);

		$this->assertTrue($eForecast->hasSinglePrice(), '92/8 sans prix professionnel : un seul prix');
		$this->assertEquals(350.0, $eForecast->getSales(100), '92/8 sans prix professionnel : les 100 kg au prix particulier');
		$this->assertEquals(291.67, round($eForecast->getSales(100, 20.0), 2), 'le même montant hors taxes, que le prévisionnel de la comptabilité lit');

		$eForecast = new Forecast([
			'privatePrice' => NULL,
			'privatePart' => 70,
			'proPrice' => 2.0,
			'proPart' => 30,
		]);

		$this->assertEquals(200.0, $eForecast->getSales(100), '70/30 sans prix particulier : les 100 kg au prix professionnel');
		$this->assertEquals(0, $eForecast->getSalesPart('private'), 'la part des particuliers ne compte pas');

		$eForecast = new Forecast([
			'privatePrice' => NULL,
			'privatePart' => 70,
			'proPrice' => NULL,
			'proPart' => 30,
		]);

		$this->assertFalse($eForecast->hasSinglePrice(), 'aucun prix : la règle ne joue pas');
		$this->assertEquals(0.0, $eForecast->getSales(100), 'aucun prix : aucune vente');

	}

	/**
	 * Le tableau trié se lit sans rien semer : une espèce cultivée sans prévision y figure et n'en reçoit aucune. Un tri
	 * inconnu ou posté en tableau rend l'ordre par défaut, une saison hors de la structure n'existe pas.
	 */
	public function testList(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eCultivation = $this->createCultivation();
		$eForecast = $this->createForecast($this->getPlant(), $this->getSeason(), 10);

		$count = fn() => Forecast::model()->whereStructure($this->eStructure)->count();
		$before = $count();

		$action = $this->run('list', 'GET', ['season' => $this->getSeason(), 'sort' => 'salesForecast-'], $this->getMember());

		if($this->assertTrue($action instanceof \ViewAction, 'le gérant lit le tableau trié')) {

			$data = $this->getData($action);

			$this->assertEquals('salesForecast-', $data->search->getSort(), 'le tri demandé est retenu');
			$this->assertEquals($eForecast['plant']['id'], array_key_first($data->ccForecast->getArrayCopy()), 'l\'espèce qui porte des ventes vient en tête');
			$this->assertTrue($data->ccForecast->offsetExists($eCultivation['plant']['id']), 'l\'espèce cultivée sans prévision est dans le tableau');

		}

		$this->assertEquals($before, $count(), 'et la lecture ne crée aucune prévision');

		foreach([
			'un tri inconnu' => 'nimporte',
			'un tri posté en tableau' => ['x'],
			'un tri absent' => NULL,
		] as $who => $sort) {

			$action = $this->run('list', 'GET', ['season' => $this->getSeason(), 'sort' => $sort], $this->getMember());

			if($this->assertTrue($action instanceof \ViewAction, $who.' rend le tableau')) {
				$this->assertEquals(Forecast::SORT_DEFAULT, $this->getData($action)->search->getSort(), $who.' rend l\'ordre par défaut');
			}

		}

		$action = $this->run('list', 'GET', ['season' => 1800], $this->getMember());
		$this->assertTrue($action instanceof \NotExistsAction, 'une saison hors de la structure n\'existe pas');

		foreach([
			'sans compte' => new \user\User(),
			'le gérant d\'une autre structure' => $this->getUser('decor.f2.admin@example.org'),
		] as $who => $eUser) {

			$action = $this->run('list', 'GET', ['season' => $this->getSeason(), 'sort' => 'area'], $eUser);
			$this->assertFalse($action instanceof \ViewAction, $who.', le tableau ne se lit pas');

		}

		// Le droit est celui de l'écran, qui s'ouvre à qui analyse la production sans la gérer
		$action = $this->run('list', 'GET', ['season' => $this->getSeason(), 'sort' => 'area'], $this->getUser('decor.f1.observateur@example.org'));
		$this->assertTrue($action instanceof \ViewAction, 'un membre qui lit l\'écran sans gérer la structure lit aussi le tableau trié');

	}

	public function testRefused(): void {

		$ePlant = $this->getPlant();
		$eForecast = $this->createForecast($ePlant, $this->getSeason(), 10);

		$action = $this->run('doUpdatePlant', 'POST', [
			'season' => $this->getSeason(),
			'plant' => $ePlant['id'],
			'unit' => Forecast::KG,
			'quantity' => [$eForecast['id'] => '200'],
			'privatePart' => [$eForecast['id'] => '30'],
			'privatePrice' => [$eForecast['id'] => '2'],
			'proPrice' => [$eForecast['id'] => '2'],
		], new \user\User());

		$this->assertFalse($action instanceof \ViewAction, 'sans compte qui gère la structure, rien ne s\'enregistre');
		$this->assertEquals(10, $this->getForecast($eForecast)['quantity'], 'la prévision est inchangée');

	}

	/**
	 * Un membre de l'équipe qui ne gère pas la structure, un compte d'une autre structure, et le gérant d'une ferme
	 * école postent la même saisie, avec la durée de conservation : aucun ne fait rien écrire, ni la prévision ni
	 * l'espèce (`forecast.p.php`, `validate('canManage', 'acceptWrite')` avant toute lecture du POST).
	 */
	public function testRefusedMemberWithoutManage(): void {
		$this->assertRefusedFor($this->getUser('decor.f1.observateur@example.org'), 'un membre qui ne gère pas la structure');
	}

	public function testRefusedOtherStructure(): void {
		$this->assertRefusedFor($this->getUser('decor.f2.admin@example.org'), 'le gérant d\'une autre structure');
	}

	/**
	 * Aucune structure du décor n'est une ferme école : F1 le devient le temps de la méthode, dans la transaction du
	 * test, qui couvre la base commune comme celle de la structure.
	 */
	public function testRefusedSchool(): void {

		\structure\Structure::model()
			->whereId($this->eStructure)
			->update(['producerType' => \structure\Structure::SCHOOL]);

		$this->assertRefusedFor($this->getUser('decor.f1.admin@example.org'), 'le gérant d\'une ferme école');

	}

	private function assertRefusedFor(\user\User $eUser, string $who): void {

		if($this->assertTrue($eUser->notEmpty(), 'le décor porte '.$who) === FALSE) {
			return;
		}

		$ePlant = $this->getPlant();
		$storage = Plant::model()->select(['storage'])->whereId($ePlant['id'])->get()['storage'];
		$eForecast = $this->createForecast($ePlant, $this->getSeason(), 10);

		$action = $this->run('doUpdatePlant', 'POST', [
			'season' => $this->getSeason(),
			'plant' => $ePlant['id'],
			'unit' => Forecast::KG,
			'quantity' => [$eForecast['id'] => '200'],
			'privatePart' => [$eForecast['id'] => '30'],
			'privatePrice' => [$eForecast['id'] => '2'],
			'proPrice' => [$eForecast['id'] => '2'],
			'storage' => (string)((int)$storage === 7 ? 8 : 7),
		], $eUser);

		$this->assertFalse($action instanceof \ViewAction, 'pour '.$who.', rien ne s\'enregistre');
		$this->assertEquals(10, $this->getForecast($eForecast)['quantity'], 'pour '.$who.', la prévision est inchangée');
		$this->assertEquals($storage, Plant::model()->select(['storage'])->whereId($ePlant['id'])->get()['storage'], 'pour '.$who.', la durée de conservation aussi');

		$action = $this->run('doUpdatePart', 'POST', [
			'id' => $eForecast['id'],
			'privatePart' => '30',
		], $eUser);

		$this->assertFalse($action instanceof \ViewAction, 'pour '.$who.', la barre tirée n\'enregistre rien');
		$this->assertEquals(100, $this->getForecast($eForecast)['privatePart'], 'pour '.$who.', la part est inchangée');

	}

	private function getUser(string $email): \user\User {

		return $this->once('user-'.$email, fn() => \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get());

	}

	private function getData(\Action $action): \stdClass {

		return new \ReflectionProperty($action, 'data')->getValue($action);

	}

	private function run(string $page, string $method, array $input, \user\User $eUser): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];

		$input = ['structure' => (string)$this->eStructure['id']] + $input;

		if($method === 'GET') {
			$_GET = $input;
		} else {
			$_POST = $input;
		}

		$_REQUEST = $input;

		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		try {
			\Page::execute([['plant/forecast', $page, [], NULL]], $data);
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$requestMethod->setValue(NULL, $requestMethodBefore);
			\user\ConnectionLib::setOnline($this->getMember());
			\structure\MemberLib::clearCache();
			\dev\ErrorPhpLib::resetHiddenParameters();
		}

		throw new \Exception('plant/forecast:'.$page.' n\'a levé aucune action');

	}

}
?>
