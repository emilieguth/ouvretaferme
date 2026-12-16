<?php
namespace map;

/**
 * Le délai entre deux familles, choisi dans le jeton de l'onglet Rotations (route `configuration:doUpdateRotationYears`) :
 * la route n'écrit que `rotationYears`, dans les bornes du module, et la refuse à qui ne gère pas la structure.
 *
 * Le décor est la ligne de réglages de la structure `FixtureLib::F1`, sous un utilisateur fictif dont l'adhésion
 * s'injecte dans le cache de `MemberLib`, sur la forme de `PlotGarden.t.php`.
 *
 * Lancement : dev/test package=map file=RotationYears
 */
class RotationYearsTest extends \dev\TransactionTest {

	const STRUCTURE = \structure\FixtureLib::F1;

	// Un utilisateur qui ne désigne personne, très au-delà des identifiants réels
	const USER = 4000000012;

	protected \structure\Structure $eStructure;

	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;

	protected function getTransactionModel(): \ModuleModel {
		return new ConfigurationModel();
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

	public function finalize(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	/** Qui gère la structure change le délai, la page se recharge, et une valeur hors des bornes ne s'écrit pas. */
	public function testManagerWrites(): void {

		$eConfiguration = $this->getConfiguration();

		$this->setYears($eConfiguration, 4);
		$this->connectAs(manager: TRUE);

		$action = $this->runPage('map/configuration:doUpdateRotationYears', [
			'structure' => $this->eStructure['id'],
			'id' => $eConfiguration['id'],
			'rotationYears' => '3',
		]);

		$this->assertTrue($action instanceof \ReloadAction, get_class($action).' '.$action->getMessage());
		$this->assertEquals(3, $this->getYears($eConfiguration));

		$action = $this->runPage('map/configuration:doUpdateRotationYears', [
			'structure' => $this->eStructure['id'],
			'id' => $eConfiguration['id'],
			'rotationYears' => '9',
		]);

		$this->assertTrue($action instanceof \FailAction, 'hors des bornes : '.get_class($action));
		$this->assertEquals(3, $this->getYears($eConfiguration), 'rien n\'est écrit hors des bornes');

	}

	/**
	 * Un membre qui lit la structure sans la gérer passe `StructureLib::load()` : le refus ne peut venir que de
	 * `Configuration::canWrite()`, qui demande `canManage()`.
	 */
	public function testReaderIsRefused(): void {

		$eConfiguration = $this->getConfiguration();

		$this->setYears($eConfiguration, 4);
		$this->connectAs(manager: FALSE);

		$this->assertTrue($this->eStructure->canRead(), 'le membre lit la structure');
		$this->assertFalse($this->eStructure->canManage(), 'le membre ne la gère pas');

		$action = $this->runPage('map/configuration:doUpdateRotationYears', [
			'structure' => $this->eStructure['id'],
			'id' => $eConfiguration['id'],
			'rotationYears' => '2',
		]);

		$this->assertTrue($action instanceof \NotAllowedAction, 'doUpdateRotationYears refusé : '.get_class($action));
		$this->assertEquals(4, $this->getYears($eConfiguration), 'rien n\'est écrit');

	}

	/** La route n'écrit que le délai : une autre propriété postée avec lui ne change pas. */
	public function testOnlyRotationYears(): void {

		$eConfiguration = $this->getConfiguration();

		$this->setYears($eConfiguration, 4);
		$this->connectAs(manager: TRUE);

		$length = Configuration::model()->select(['defaultBedLength'])->whereId($eConfiguration['id'])->get()['defaultBedLength'];

		$this->runPage('map/configuration:doUpdateRotationYears', [
			'structure' => $this->eStructure['id'],
			'id' => $eConfiguration['id'],
			'rotationYears' => '5',
			'defaultBedLength' => (string)(($length ?? 10) + 7),
		]);

		$this->assertEquals(5, $this->getYears($eConfiguration));
		$this->assertEquals($length, Configuration::model()->select(['defaultBedLength'])->whereId($eConfiguration['id'])->get()['defaultBedLength']);

	}

	private function getConfiguration(): Configuration {

		$eConfiguration = Configuration::model()
			->select(['id', 'structure'])
			->whereStructure($this->eStructure)
			->get();

		if($eConfiguration->empty()) {
			throw new \Exception('La structure #'.self::STRUCTURE.' n\'a pas de réglages : monte le décor par dev/test package=structure file=Fixture');
		}

		return $eConfiguration;

	}

	private function setYears(Configuration $eConfiguration, int $years): void {

		Configuration::model()
			->whereId($eConfiguration['id'])
			->update(['rotationYears' => $years]);

	}

	private function getYears(Configuration $eConfiguration): int {

		return Configuration::model()
			->select(['rotationYears'])
			->whereId($eConfiguration['id'])
			->get()['rotationYears'];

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
