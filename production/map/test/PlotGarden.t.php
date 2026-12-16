<?php
namespace map;

/**
 * La place des cartes de jardin sur la toile du Plan de l'assolement (`PlotLib::updateGarden()`, `resetGarden()`,
 * routes `plot:doUpdateGarden` et `plot:doResetGarden`) : commune à la structure, une paire de colonnes par mode,
 * écrite sans toucher au jardin, et refusée à qui ne gère pas la structure.
 *
 * Le décor est posé par les Lib dans la transaction de la méthode, sur la structure `FixtureLib::F1`, sous un
 * utilisateur fictif dont l'adhésion s'injecte dans le cache de `MemberLib`, sur la forme de
 * `base/dashboard/test/Preference.t.php`.
 *
 * Lancement : dev/test package=map file=PlotGarden
 */
class PlotGardenTest extends \dev\TransactionTest {

	const STRUCTURE = \structure\FixtureLib::F1;

	// Un utilisateur qui ne désigne personne, très au-delà des identifiants réels
	const USER = 4000000011;

	protected \structure\Structure $eStructure;

	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;

	protected function getTransactionModel(): \ModuleModel {
		return new PlotModel();
	}

	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		if($this->eStructure->empty()) {
			throw new \Exception('Structure de référence #'.self::STRUCTURE.' introuvable : monte le décor par dev/test package=structure file=Fixture');
		}

		\structure\StructureLib::connectDatabase($this->eStructure, migrate: TRUE);
		\structure\Structure::setConnected($this->eStructure);

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue() ?? [];

	}

	public function setUp(): void {

		parent::setUp();

		$this->connectAs(manager: TRUE);

	}

	public function finalize(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	/** Le premier geste d'un mode écrit toutes les cartes affichées, sans toucher à l'autre mode ni au jardin. */
	public function testFirstGestureWritesEveryCard(): void {

		[$ePlot1, $ePlot2] = $this->createPlots();

		$fw = new \FailWatch();

		PlotLib::updateGarden($this->eStructure, \structure\Member::LARGE, [
			$ePlot1['id'] => ['x' => '0', 'y' => '0'],
			$ePlot2['id'] => ['x' => '324', 'y' => '48'],
		]);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$this->assertEquals([0, 0, NULL, NULL], $this->getGarden($ePlot1));
		$this->assertEquals([324, 48, NULL, NULL], $this->getGarden($ePlot2));

	}

	/** Un glisser suivant n'écrit que sa carte, et un mode n'écrit que ses colonnes. */
	public function testDragWritesOneCard(): void {

		[$ePlot1, $ePlot2] = $this->createPlots();

		PlotLib::updateGarden($this->eStructure, \structure\Member::DENSE, [
			$ePlot1['id'] => ['x' => 0, 'y' => 0],
			$ePlot2['id'] => ['x' => 231, 'y' => 0],
		]);

		$fw = new \FailWatch();

		PlotLib::updateGarden($this->eStructure, \structure\Member::DENSE, [
			$ePlot2['id'] => ['x' => 12, 'y' => 900],
		]);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$this->assertEquals([NULL, NULL, 0, 0], $this->getGarden($ePlot1), 'la carte qu\'on ne glisse pas garde sa place');
		$this->assertEquals([NULL, NULL, 12, 900], $this->getGarden($ePlot2));

	}

	/** Disposer le plan ne modifie pas le jardin : updatedAt ne bouge pas. */
	public function testUpdatedAtStays(): void {

		[$ePlot1] = $this->createPlots();

		$before = $this->getUpdatedAt($ePlot1);

		$this->setClock('2030-01-01 12:00:00');

		PlotLib::updateGarden($this->eStructure, \structure\Member::LARGE, [
			$ePlot1['id'] => ['x' => 100, 'y' => 200],
		]);

		$this->assertEquals($before, $this->getUpdatedAt($ePlot1));

	}

	/** Un identifiant qui n'est pas un jardin de la structure refuse tout l'envoi. */
	public function testUnknownPlotIsRefused(): void {

		[$ePlot1] = $this->createPlots();

		$fw = new \FailWatch();

		PlotLib::updateGarden($this->eStructure, \structure\Member::LARGE, [
			$ePlot1['id'] => ['x' => 10, 'y' => 10],
			2000000000 => ['x' => 10, 'y' => 10],
		]);

		$this->assertTrue($fw->has('Plot::garden.check'), json_encode($fw->get()));
		$this->assertEquals([NULL, NULL, NULL, NULL], $this->getGarden($ePlot1), 'rien n\'est écrit');

	}

	/**
	 * Les cartes choisies se glissent ensemble et partent dans un même envoi (gardenCanvas.js, save()) : un jardin d'une
	 * autre structure parmi elles refuse tout l'envoi, et les jardins de la structure ne bougent pas.
	 */
	public function testSeveralPlotsWithAForeignOneAreRefused(): void {

		[$ePlot1, $ePlot2] = $this->createPlots();
		[$ePlotForeign] = $this->createPlots();

		// Écrit sans PlotLib::update(), qui ne change pas la structure d'un jardin : c'est l'état que la relecture sous
		// whereStructure() doit écarter, une ligne de la table qui ne porte pas la structure connectée
		Plot::model()->update($ePlotForeign, ['structure' => new \structure\Structure(['id' => \structure\FixtureLib::F2])]);

		$fw = new \FailWatch();

		PlotLib::updateGarden($this->eStructure, \structure\Member::DENSE, [
			$ePlot1['id'] => ['x' => 100, 'y' => 10],
			$ePlot2['id'] => ['x' => 400, 'y' => 10],
			$ePlotForeign['id'] => ['x' => 700, 'y' => 10],
		]);

		$this->assertTrue($fw->has('Plot::garden.check'), json_encode($fw->get()));
		$this->assertEquals([NULL, NULL, NULL, NULL], $this->getGarden($ePlot1), 'rien n\'est écrit');
		$this->assertEquals([NULL, NULL, NULL, NULL], $this->getGarden($ePlot2), 'rien n\'est écrit');
		$this->assertEquals([NULL, NULL, NULL, NULL], $this->getGarden($ePlotForeign), 'rien n\'est écrit');

	}

	/** Une entrée sans ses deux nombres, ou au-delà des bornes du schéma, est refusée. */
	public function testBoundsAreRefused(): void {

		[$ePlot1, $ePlot2] = $this->createPlots();

		$fw = new \FailWatch();

		PlotLib::updateGarden($this->eStructure, \structure\Member::LARGE, [
			$ePlot1['id'] => ['x' => 10],
		]);

		$this->assertTrue($fw->has('Plot::garden.check'), 'une place sans y : '.json_encode($fw->get()));

		$fw = new \FailWatch();

		PlotLib::updateGarden($this->eStructure, \structure\Member::LARGE, [
			$ePlot1['id'] => ['x' => 10, 'y' => 10],
			$ePlot2['id'] => ['x' => Plot::model()->getPropertyRange('gardenLargeX')[1] + 1, 'y' => 10],
		]);

		$this->assertTrue($fw->has('Plot::gardenLargeX.check'), 'x au-delà de la borne : '.json_encode($fw->get()));

		$fw = new \FailWatch();

		PlotLib::updateGarden($this->eStructure, \structure\Member::DENSE, [
			$ePlot1['id'] => ['x' => 10, 'y' => -1],
		]);

		$this->assertTrue($fw->has('Plot::gardenDenseY.check'), 'y négatif : '.json_encode($fw->get()));

		$this->assertEquals([NULL, NULL, NULL, NULL], $this->getGarden($ePlot1), 'rien n\'est écrit');

	}

	/** « Remettre dans l'ordre » efface les places du seul mode demandé. */
	public function testResetClearsTheMode(): void {

		[$ePlot1] = $this->createPlots();

		PlotLib::updateGarden($this->eStructure, \structure\Member::LARGE, [$ePlot1['id'] => ['x' => 5, 'y' => 6]]);
		PlotLib::updateGarden($this->eStructure, \structure\Member::DENSE, [$ePlot1['id'] => ['x' => 7, 'y' => 8]]);

		PlotLib::resetGarden($this->eStructure, \structure\Member::LARGE);

		$this->assertEquals([NULL, NULL, 7, 8], $this->getGarden($ePlot1));

	}

	/** La page écrit pour qui gère la structure, et refuse un mode hors de la liste. */
	public function testPageWritesForManager(): void {

		[$ePlot1] = $this->createPlots();

		$action = $this->runPage('map/plot:doUpdateGarden', [
			'structure' => $this->eStructure['id'],
			'mode' => \structure\Member::LARGE,
			'positions' => [$ePlot1['id'] => ['x' => '40', 'y' => '50']],
		]);

		$this->assertTrue($action instanceof \VoidAction, get_class($action).' '.$action->getMessage());
		$this->assertEquals([40, 50, NULL, NULL], $this->getGarden($ePlot1));

		$action = $this->runPage('map/plot:doUpdateGarden', [
			'structure' => $this->eStructure['id'],
			'mode' => 'gardenLargeX',
			'positions' => [$ePlot1['id'] => ['x' => '1', 'y' => '1']],
		]);

		$this->assertTrue($action instanceof \NotExpectedAction, 'mode hors liste : '.get_class($action));

		$action = $this->runPage('map/plot:doResetGarden', [
			'structure' => $this->eStructure['id'],
			'mode' => \structure\Member::LARGE,
		]);

		$this->assertTrue($action instanceof \VoidAction, get_class($action));
		$this->assertEquals([NULL, NULL, NULL, NULL], $this->getGarden($ePlot1));

	}

	/**
	 * Un membre qui lit la structure sans la gérer passe `StructureLib::load()` : la seule garde d'écriture des deux
	 * routes est `validate('canManage')`, que ce cas fait tomber.
	 */
	public function testPageRefusesReader(): void {

		[$ePlot1] = $this->createPlots();

		PlotLib::updateGarden($this->eStructure, \structure\Member::LARGE, [$ePlot1['id'] => ['x' => 5, 'y' => 6]]);

		$this->connectAs(manager: FALSE);

		// Lecteur, il passe StructureLib::load() : le refus qui suit ne peut venir que de canManage
		$this->assertTrue($this->eStructure->canRead(), 'le membre lit la structure');
		$this->assertFalse($this->eStructure->canManage(), 'le membre ne la gère pas');

		$action = $this->runPage('map/plot:doUpdateGarden', [
			'structure' => $this->eStructure['id'],
			'mode' => \structure\Member::LARGE,
			'positions' => [$ePlot1['id'] => ['x' => '40', 'y' => '50']],
		]);

		$this->assertTrue($action instanceof \NotAllowedAction, 'doUpdateGarden refusé : '.get_class($action));

		$action = $this->runPage('map/plot:doResetGarden', [
			'structure' => $this->eStructure['id'],
			'mode' => \structure\Member::LARGE,
		]);

		$this->assertTrue($action instanceof \NotAllowedAction, 'doResetGarden refusé : '.get_class($action));

		$this->assertEquals([5, 6, NULL, NULL], $this->getGarden($ePlot1), 'rien n\'est écrit');

	}

	/** Deux jardins dans une parcelle neuve. */
	private function createPlots(): array {

		\user\ConnectionLib::setOnline(new \user\User(['id' => self::USER]));

		$eZone = new Zone([
			'name' => 'Parcelle de la toile '.uniqid(),
			'structure' => $this->eStructure,
			'area' => 10000,
			'coordinates' => NULL,
			'seasonFirst' => NULL,
			'seasonLast' => NULL,
		]);

		// Sans build(), qui jugerait le nom et la surface : le décor est fixe, et les cas n'éprouvent que la toile
		ZoneLib::create($eZone);

		$cPlot = [];

		foreach(['Jardin A', 'Jardin B'] as $name) {

			$ePlot = new Plot([
				'zone' => $eZone,
				'structure' => $this->eStructure,
				'name' => $name,
				'mode' => Plot::OPEN_FIELD,
				'area' => 30,
				'length' => NULL,
				'width' => NULL,
				'coordinates' => NULL,
				'decorGreenhouse' => Plot::model()->getDefaultValue('decorGreenhouse'),
				'seasonFirst' => NULL,
				'seasonLast' => NULL,
			]);

			// Sans build(), pour la même raison que la parcelle
			PlotLib::create($ePlot);

			$cPlot[] = $ePlot;

		}

		return $cPlot;

	}

	private function getGarden(Plot $ePlot): array {

		$ePlotStored = Plot::model()
			->select(['gardenLargeX', 'gardenLargeY', 'gardenDenseX', 'gardenDenseY'])
			->whereId($ePlot['id'])
			->get();

		return [$ePlotStored['gardenLargeX'], $ePlotStored['gardenLargeY'], $ePlotStored['gardenDenseX'], $ePlotStored['gardenDenseY']];

	}

	private function getUpdatedAt(Plot $ePlot): ?string {

		return Plot::model()
			->select(['updatedAt'])
			->whereId($ePlot['id'])
			->get()['updatedAt'];

	}

	/**
	 * L'adhésion de l'utilisateur fictif, posée dans le cache de `MemberLib` : administrateur quand il gère la
	 * structure, sans aucun droit de gestion sinon, mais membre, donc lecteur.
	 */
	private function connectAs(bool $manager): void {

		$eUser = new \user\User(['id' => self::USER]);

		\user\ConnectionLib::setOnline($eUser);

		$views = [];

		foreach(\structure\Member::model()->getProperties() as $property) {
			if(str_starts_with($property, 'view')) {
				$views[$property] = \structure\Member::model()->getDefaultValue($property);
			}
		}

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			'role' => new \structure\Role([
				'admin' => $manager,
				'accounting' => $manager ? \structure\Role::FULL : \structure\Role::DENIED,
				'accountingAnalyze' => $manager,
				'selling' => $manager,
				'planning' => $manager ? \structure\Role::FULL : \structure\Role::DENIED,
				'productionAnalyze' => $manager,
				'productionObserve' => $manager,
				'commercialisationAnalyze' => $manager,
			]),
		] + $views);

		$property = self::getMemberCache();
		$cMember = $property->getValue() ?? [];
		$cMember[$eUser['id']] = new \Collection([$this->eStructure['id'] => $eMember]);
		$property->setValue(NULL, $cMember);

	}

	private static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
	}

	/** Exécute la vraie page et rend ce qu'elle lève. */
	private function runPage(string $page, array $post): \Throwable {

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		// Posée par le point d'entrée web, que la ligne de commande ne traverse pas : StructureLib::load() la lit
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$getPages = new \ReflectionMethod(\Page::class, 'getPages');

		$_POST = $post;
		$_REQUEST = $_POST;

		try {
			\Page::execute($getPages->invoke(NULL, $page), new \stdClass());
		} catch(\Throwable $e) {
			return $e;
		} finally {
			$_POST = [];
			$_REQUEST = [];
			$method->setValue(NULL, $methodBefore);
		}

		return new \LogicException('l\'action '.$page.' n\'a rien levé');

	}

}
?>
