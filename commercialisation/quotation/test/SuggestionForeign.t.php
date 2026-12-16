<?php
namespace quotation;

require_once __DIR__.'/../../../base/structure/test/PageReplayFixture.php';

/**
 * Mettre une cotation en pause, la suivre ou y rattacher un produit se fait sur les cotations de Ouvretaferme et sur
 * celles des groupes que la structure alimente. L'identifiant posté est celui d'une cotation propre à un autre groupe :
 * rien ne s'écrit, et le refus ne dit rien d'elle.
 *
 * Décor : F1 alimente G3 et n'est pas affiliée à G2. Chaque méthode pose ses cotations dans sa transaction.
 *
 * Lancement : dev/test package=quotation file=SuggestionForeign
 */
class SuggestionForeignTest extends \catalog\CatalogFixtureTest {

	use \structure\PageReplayFixture;

	const STRUCTURE = \structure\FixtureLib::F1;

	const EMAIL_ADMIN = 'decor.f1.admin@example.org';

	private \structure\Structure $eStructureNetwork;

	protected function getTransactionModel(): \ModuleModel {
		return new QuotationModel();
	}

	public function setUp(): void {

		parent::setUp();

		$this->eStructureNetwork = \structure\StructureLib::getById(\structure\FixtureLib::G3);

		// Sans build() : il jugerait un consentement saisi, que le décor pose
		\structure\Structure::model()->update($this->eStructure, ['consentData' => TRUE]);

		$this->setUpQuotable();

	}

	public function tearDown(): void {

		parent::tearDown();

		// L'atelier posé par setUpQuotable() part avec la transaction, pas le cache de 24 h qui l'a lu
		$this->forgetProductions();

	}

	/**
	 * Les pages de `suggestion.p.php` demandent une structure qui cote (`Structure::acceptQuotation()`) : qui a une
	 * existence juridique et un atelier coté. Le décor ne pose ni l'une ni l'autre à F1, et la copie de production
	 * qu'est la base de dev les porte ou non : le test les pose dans la transaction quand elles manquent, comme le banc
	 * d'attaque du paquet (`AttackBenchTest::setUpQuotable()`).
	 */
	private function setUpQuotable(): void {

		// Relue à chaque méthode : l'élément gardé par le test porterait encore l'existence juridique posée par la précédente, que sa transaction a défaite
		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		if($eStructure->isLegal() === FALSE) {
			\structure\StructureLib::updateLegal($eStructure);
		}

		$this->forgetProductions();

		if($eStructure->acceptQuotation() === FALSE) {

			$fw = new \FailWatch();

			$eProduction = new \structure\Production(['structure' => $eStructure]);
			$eProduction->build(\structure\ProductionLib::getPropertiesCreate(), ['fqn' => 'maraichage', 'organic' => \structure\Production::NO], new \PropertyList('create'));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('atelier de « '.$eStructure['name'].' » refusé : '.json_encode($fw->get())));

			\structure\ProductionLib::create($eProduction);

			$this->forgetProductions();

		}

		$this->assertTrue(\structure\StructureLib::getById(self::STRUCTURE)->acceptQuotation(), $eStructure['name'].' cote');

	}

	/** Les ateliers que `Structure::productions()` garde pour tout le processus, et le cache qui les sert. */
	private function forgetProductions(): void {

		new \ReflectionProperty(\structure\Structure::class, 'cProduction')->setValue(NULL, []);

		\structure\ProductionLib::deleteCache($this->eStructure);

	}

	public function testQuotationOfAnotherNetworkIsRefused(): void {

		$eStructureForeign = \structure\StructureLib::getById(\structure\FixtureLib::G2);

		if($this->assertDecorPresent(in_array($eStructureForeign['id'], SectorLib::getCommunityIds($this->eStructure)) === FALSE, 'F1 n\'alimente pas G2') === FALSE) {
			return;
		}

		// À la botte et sans espèce : rattacher la courgette au kilo du décor ferait dire au refus l'unité de la cotation
		$this->checkRefused($this->createQuotation($eStructureForeign, $this->getUnitBunch()), 'cotation de G2 à la botte');
		$this->checkRefused($this->createQuotation($eStructureForeign, $this->getUnitKg(), $this->getPlantShared()), 'cotation de G2 au kilo');

	}

	/** Une structure qui cesse d'alimenter un groupe ne voit plus ses cotations, et n'y écrit plus rien. */
	public function testQuotationOfANetworkNoLongerSuppliedIsRefused(): void {

		$eQuotation = $this->createQuotation($this->eStructureNetwork, $this->getUnitKg(), $this->getPlantShared());

		// Écrit sans `AffiliationLib::setContribution()`, qui laisse intact un droit que le groupe ne demande pas
		\structure\Affiliation::model()
			->whereStructureProducer($this->eStructure)
			->whereStructureCommunity($this->eStructureNetwork)
			->update(['contributesQuotation' => FALSE]);

		if($this->assertDecorPresent(in_array($this->eStructureNetwork['id'], SectorLib::getCommunityIds($this->eStructure)) === FALSE, 'F1 n\'alimente plus G3') === FALSE) {
			return;
		}

		$this->checkRefused($eQuotation, 'cotation de G3 que F1 n\'alimente plus');

	}

	public function testQuotationOfASuppliedNetworkIsServed(): void {

		if($this->assertDecorPresent(in_array($this->eStructureNetwork['id'], SectorLib::getCommunityIds($this->eStructure)), 'F1 alimente G3') === FALSE) {
			return;
		}

		$this->checkServed($this->createQuotation($this->eStructureNetwork, $this->getUnitKg(), $this->getPlantShared()), 'cotation de G3');

	}

	public function testSharedQuotationIsServed(): void {

		if($this->requireQuotation() === FALSE) {
			return;
		}

		$this->checkServed($this->getQuotation(), 'cotation de Ouvretaferme');

	}

	/**
	 * Une cotation d'une filière que la structure ne suit pas n'est pas sur son écran de saisie, dont chaque geste redessine
	 * la ligne après son écriture (`SuggestionLib::getRefreshed()`) : la pause s'écrivait, puis la page s'arrêtait sur la
	 * ligne introuvable. Chaque geste refuse maintenant avant d'écrire.
	 */
	public function testQuotationOfAnUnfollowedSectorIsRefused(): void {

		if($this->requireQuotation() === FALSE) {
			return;
		}

		$eQuotation = $this->getQuotation();

		// Les filières de Ouvretaferme, posées dans la transaction quand la base ne les porte pas
		$this->seedSectorsBase();

		$cSectorOther = SectorLib::getByStructure($this->eStructure)->find(fn(Sector $eSector) => $eSector->is($eQuotation['sector']) === FALSE);

		if($this->assertDecorPresent($cSectorOther->notEmpty(), 'une filière proposée à F1, autre que celle de la cotation') === FALSE) {
			return;
		}

		SuggestionLib::updateSectors($this->eStructure, ['sector' => [$cSectorOther->first()['id']]]);

		$lines = $this->countLines($eQuotation);

		$posts = [
			['doUpdatePause', ['paused' => '1'], 'Pause::quotation.check'],
			['doUpdateTracking', ['tracked' => '1'], 'Tracking::quotation.active'],
			['doAnswerSuggestion', ['product' => (string)$this->getProduct()['id'], 'status' => Product::ACCEPTED], NULL],
			['doUpdateProducts', ['product' => [(string)$this->getProduct()['id']]], NULL],
		];

		foreach($posts as [$name, $input, $fail]) {

			$thrown = $this->replaySuggestion($name, $eQuotation, $input);

			if($fail === NULL) {
				$this->assertTrue($thrown instanceof \NotExpectedAction, 'filière non suivie, '.$name.' : '.$this->describeThrown($thrown));
			} else {
				$this->assertTrue($thrown instanceof \FailAction and $thrown->getFailWatch()->has($fail), 'filière non suivie, '.$name.' : '.$this->describeThrown($thrown));
			}

			$this->assertEquals($lines, $this->countLines($eQuotation), 'filière non suivie, '.$name.' : aucune pause, aucun suivi, aucun rattachement écrit');

		}

	}

	private function checkRefused(Quotation $eQuotation, string $label): void {

		$posts = [
			['doUpdatePause', ['paused' => '1'], 'Pause::quotation.check'],
			['doUpdateTracking', ['tracked' => '1'], 'Tracking::quotation.active'],
			['doAnswerSuggestion', ['product' => (string)$this->getProduct()['id'], 'status' => Product::ACCEPTED], 'Product::quotation.active'],
			// Après le rattachement, le suivi ne s'arrête plus sur l'absence de produit (`TrackingLib::setTracked()`)
			['doUpdateTracking', ['tracked' => '1'], 'Tracking::quotation.active'],
			['doAnswerSuggestion', ['product' => (string)$this->getProduct()['id'], 'status' => Product::REFUSED], 'Product::quotation.active'],
		];

		foreach($posts as [$name, $input, $fail]) {

			$thrown = $this->replaySuggestion($name, $eQuotation, $input);

			$this->assertTrue($thrown instanceof \FailAction, $label.', '.$name.' : '.$this->describeThrown($thrown));

			if($thrown instanceof \FailAction) {
				$this->assertEquals([$fail], array_map(fn(array $fail) => $fail[1], $thrown->getFailWatch()->get()), $label.', '.$name.' : le refus ne dit rien d\'autre');
			}

			$this->assertEquals([0, 0, 0], $this->countLines($eQuotation), $label.', '.$name.' : aucune pause, aucun suivi, aucun rattachement');

		}

	}

	private function checkServed(Quotation $eQuotation, string $label): void {

		// Les filières suivies ne sont pas l'objet du test : sans réponse, toutes celles proposées à la structure se lisent
		$eConfiguration = ConfigurationLib::readByStructure($this->eStructure);
		$eConfiguration['quotationSectorsAt'] = NULL;
		ConfigurationLib::update($eConfiguration, ['quotationSectorsAt']);

		$posts = [
			['doUpdatePause', ['paused' => '1'], [1, 0, 0]],
			['doUpdatePause', ['paused' => '0'], [0, 0, 0]],
			['doAnswerSuggestion', ['product' => (string)$this->getProduct()['id'], 'status' => Product::ACCEPTED], [0, 0, 1]],
			['doUpdateTracking', ['tracked' => '1'], [0, 1, 1]],
			['doUpdateTracking', ['tracked' => '0'], [0, 0, 1]],
			['doAnswerSuggestion', ['product' => (string)$this->getProduct()['id'], 'status' => Product::REFUSED], [0, 0, 1]],
		];

		foreach($posts as [$name, $input, $expected]) {

			$thrown = $this->replaySuggestion($name, $eQuotation, $input);

			$this->assertTrue($thrown instanceof \ViewAction, $label.', '.$name.' : '.$this->describeThrown($thrown));
			$this->assertEquals($expected, $this->countLines($eQuotation), $label.', '.$name.' '.json_encode($input).' : pauses, suivis, rattachements');

		}

	}

	private function replaySuggestion(string $name, Quotation $eQuotation, array $input): \Throwable {

		return $this->replayPage('quotation/suggestion', $name, 'POST', \user\UserLib::getByEmail(self::EMAIL_ADMIN), $input + [
			'id' => (string)$this->eStructure['id'],
			'quotation' => (string)$eQuotation['id'],
		]);

	}

	/** @return array{0: int, 1: int, 2: int} Les pauses, les suivis et les rattachements de F1 sur la cotation */
	private function countLines(Quotation $eQuotation): array {

		return array_map(fn(\ModuleModel $model) => $model
			->whereStructure($this->eStructure)
			->whereQuotation($eQuotation)
			->count(), [new PauseModel(), new TrackingModel(), new ProductModel()]);

	}

	private function createQuotation(\structure\Structure $eStructureCommunity, \product\Unit $eUnit, \reference\Plant $ePlant = new \reference\Plant()): Quotation {

		$eSector = new Sector([
			'community' => $eStructureCommunity,
			'sector' => NULL,
			'name' => 'Filière du test '.uniqid(),
			'production' => NULL,
		]);

		// Sans build() : il jugerait le nom saisi, que le test fixe à une valeur valide
		SectorLib::create($eSector);

		$eQuotation = new Quotation([
			'community' => $eStructureCommunity,
			'sector' => $eSector,
			'plant' => $ePlant,
			'name' => 'Cotation du test '.uniqid(),
			'unit' => $eUnit,
		]);

		// Sans build() : il jugerait le nom, l'espèce et l'unité saisis, que le test fixe à des valeurs valides
		QuotationLib::create($eQuotation);

		return $eQuotation;

	}

}
?>
