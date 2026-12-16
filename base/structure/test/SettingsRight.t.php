<?php
namespace structure;

/**
 * Le paramétrage d'une structure et ses informations légales ne s'enregistrent que par qui l'administre, comme
 * l'écran ne s'ouvre qu'à lui. `doUpdate` et `doUpdateLegal` déclarent `canUpdate`, qui vaut « est membre »
 * (`Structure::canWrite()`), mais vivent dans la page dont l'`applyElement()` juge `canManage` avant toute
 * autre chose : c'est ce droit-là que le test tient, route par route, comme une requête que l'on forgerait.
 *
 * Sur le décor F4 de `FixtureLib` : `decor.f4.admin` l'administre, `decor.f4.membre` en est membre au rôle
 * planning, sans l'administrer. Toutes les écritures vivent dans une transaction annulée par tearDown().
 *
 * Lancement : dev/test package=structure file=SettingsRight
 */
class SettingsRightTest extends \dev\TransactionTest {

	const STRUCTURE = FixtureLib::F4;
	const EMAIL_ADMIN = 'decor.f4.admin@example.org';
	const EMAIL_MEMBER = 'decor.f4.membre@example.org';

	private \user\User $eUserInitial;

	protected function getTransactionModel(): \ModuleModel {
		return Structure::model();
	}

	public function init(): void {
		$this->eUserInitial = \user\ConnectionLib::getOnline();
	}

	public function setUp(): void {
		parent::setUp();
		$this->forgetMemoized();
	}

	public function tearDown(): void {
		parent::tearDown();
		\user\ConnectionLib::setOnline($this->eUserInitial);
		$this->forgetMemoized();
	}

	public function testMemberIsRefused(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$this->connect(self::EMAIL_MEMBER);
		$eStructure = $this->getStructure();

		$this->assertTrue($eStructure->isMember(), 'le membre planning est membre de F4');
		$this->assertFalse($eStructure->canManage(), 'le membre planning n\'administre pas F4');
		$this->assertTrue($eStructure->canUpdate(), 'le droit que les deux routes déclarent lui est ouvert');

		$this->assertEquals(\NotAllowedAction::class, $this->execute('GET', 'structure/structure:update', ['id' => self::STRUCTURE], self::EMAIL_MEMBER), 'l\'écran du paramétrage lui est refusé');
		$this->assertEquals(\NotAllowedAction::class, $this->execute('GET', 'structure/structure:updateLegal', ['id' => self::STRUCTURE], self::EMAIL_MEMBER), 'le formulaire des informations légales lui est refusé');

		$this->assertEquals(\NotAllowedAction::class, $this->execute('POST', 'structure/structure:doUpdate', $this->getInputUpdate($eStructure, 'Nom forgé'), self::EMAIL_MEMBER), 'le paramétrage forgé est refusé');
		$this->assertEquals(\NotAllowedAction::class, $this->execute('POST', 'structure/structure:doUpdateLegal', $this->getInputLegal($eStructure, 'Raison forgée'), self::EMAIL_MEMBER), 'les informations légales forgées sont refusées');

		$eStructureAfter = $this->getStructure();

		$this->assertEquals($eStructure['name'], $eStructureAfter['name'], 'le nom reste celui d\'avant');
		$this->assertEquals($eStructure['legalName'], $eStructureAfter['legalName'], 'la raison sociale reste celle d\'avant');

	}

	public function testAdminSaves(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$this->connect(self::EMAIL_ADMIN);
		$eStructure = $this->getStructure();

		$this->assertTrue($eStructure->canManage(), 'l\'administrateur administre F4');

		$this->assertEquals(\ReloadAction::class, $this->execute('POST', 'structure/structure:doUpdate', $this->getInputUpdate($eStructure, 'Haut Pré renommé'), self::EMAIL_ADMIN), 'l\'administrateur enregistre le paramétrage');
		$this->assertEquals('Haut Pré renommé', $this->getStructure()['name'], 'le nom est écrit');

		$this->assertEquals(\ReloadAction::class, $this->execute('POST', 'structure/structure:doUpdateLegal', $this->getInputLegal($eStructure, 'Haut Pré raison'), self::EMAIL_ADMIN), 'l\'administrateur enregistre les informations légales');
		$this->assertEquals('Haut Pré raison', $this->getStructure()['legalName'], 'la raison sociale est écrite');

	}

	private function assertDecor(): bool {

		$gaps = FixtureLib::check([self::STRUCTURE]);

		return $this->assertDecorPresent($gaps === [], 'la structure F4 du décor ('.implode(' ; ', $gaps).')');

	}

	/**
	 * Les champs du paramétrage à leur valeur actuelle, comme le formulaire les renvoie, et le nom remplacé.
	 */
	private function getInputUpdate(Structure $eStructure, string $name): array {

		$input = ['id' => $eStructure['id']];

		foreach(StructureLib::getPropertiesUpdate()($eStructure) as $property) {
			$input[$property] = $this->toInput($eStructure[$property]);
		}

		$eConfiguration = $eStructure->conf();

		foreach(ConfigurationLib::getPropertiesAdministrative($eStructure) as $property) {
			$input[$property] = $this->toInput($eConfiguration[$property]);
		}

		$input['name'] = $name;

		return $input;

	}

	/**
	 * Les informations légales à leur valeur actuelle, et la raison sociale remplacée.
	 */
	private function getInputLegal(Structure $eStructure, string $legalName): array {

		$input = ['id' => $eStructure['id']];

		foreach(StructureLib::getPropertiesLegal($eStructure) as $property) {
			$input[$property] = $this->toInput($eStructure[$property]);
		}

		$input['legalName'] = $legalName;

		return $input;

	}

	private function toInput(mixed $value): mixed {

		if($value instanceof \Element) {
			return $value->empty() ? '' : $value['id'];
		} else if($value instanceof \Set) {
			return $value->values();
		} else if($value === NULL) {
			return '';
		} else if(is_bool($value)) {
			return $value ? '1' : '0';
		} else {
			return $value;
		}

	}

	private function connect(string $email): void {
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail($email)->get());
		$this->forgetMemoized();
	}

	private function getStructure(): Structure {

		$this->forgetMemoized();

		return Structure::model()
			->select(Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

	}

	/** Le membre en ligne et la configuration sont mémoïsés par processus : un changement de lecteur doit les relire. */
	private function forgetMemoized(): void {

		foreach([Structure::class, ConfigurationLib::class, FeatureLib::class, MemberLib::class, AffiliationLib::class] as $class) {

			foreach(new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_STATIC) as $property) {

				if($property->getDeclaringClass()->getName() === $class and $property->hasDefaultValue()) {
					$property->setValue(NULL, $property->getDefaultValue());
				}

			}

		}

	}

	/**
	 * Une route jouée comme le navigateur la sert, sous le compte donné. Rend la classe de l'action levée.
	 */
	private function execute(string $method, string $path, array $input, string $email): string {

		// HttpRoute pose LIME_URL, pas le lanceur de tests : ConnectionLib::checkLogged() la lit en
		// valeur par défaut d'argument.
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$this->connect($email);

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		if($method === 'GET') {
			[$_GET, $_POST] = [$input, []];
		} else {
			[$_GET, $_POST] = [[], $input];
		}
		$_REQUEST = $input;

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), $data);
			return 'aucune action';
		} catch(\FailAction $action) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
			return \FailAction::class.' '.(is_string($fail) ? $fail : json_encode($fail->format()));
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

}
?>
