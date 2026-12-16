<?php
namespace structure;

/**
 * Le périmètre d'intervention appartient au réseau, pas à l'outil des aides : un réseau
 * l'enregistre depuis son profil, outil allumé ou non, et un groupe qui n'est pas un réseau ne le
 * peut pas, même en postant le champ. L'autocomplétion du champ suit la même règle.
 *
 * Les routes se jouent comme une requête du navigateur, sous l'administrateur que le décor donne à
 * chaque groupe, et le test relit la colonne écrite. Ce que la propriété accepte est dans
 * `CommunityDepartmentsTest`.
 *
 * Lancement : dev/test package=structure file=CommunityDepartmentsUpdate
 */
class CommunityDepartmentsUpdateTest extends \dev\TransactionTest {

	// Un réseau du décor.
	const NETWORK = FixtureLib::G7;
	const EMAIL_NETWORK_ADMIN = 'decor.g7.admin@example.org';

	// Un groupe de formation, qui n'est pas un réseau.
	const EDUCATION = FixtureLib::G2;
	const EMAIL_EDUCATION_ADMIN = 'decor.g2.enseignant@example.org';

	private \user\User $eUserInitial;

	protected function getTransactionModel(): \ModuleModel {
		return Structure::model();
	}

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();

	}

	public function tearDown(): void {

		parent::tearDown();

		\user\ConnectionLib::setOnline($this->eUserInitial);

		// Le périmètre écrit dans la transaction vit dans le cache du processus, que les fichiers suivants liraient.
		$this->forgetMemoization();

	}

	public function testNetworkSavesItsPerimeter(): void {

		$eStructure = $this->getStructure(self::NETWORK);
		$eUser = $this->getUser(self::EMAIL_NETWORK_ADMIN);

		if($this->assertDecorPresent(
			$eStructure->isNetwork() and
			$eUser->notEmpty() and
			MemberLib::isAdmin($eUser, $eStructure),
			'G7 est un réseau administré par '.self::EMAIL_NETWORK_ADMIN
		) === FALSE) {
			return;
		}

		$this->assertEquals(\ReloadAction::class, $this->callUpdate($eStructure, $eUser, ['departments' => ['63', '15']]), 'le profil s\'enregistre');
		$this->assertEquals(['15', '63'], $this->readDepartments(self::NETWORK), 'le périmètre est écrit, rangé dans l\'ordre des départements');

		$this->assertEquals(\ReloadAction::class, $this->callUpdate($eStructure, $eUser, []), 'le profil s\'enregistre sans département');
		$this->assertEquals([], $this->readDepartments(self::NETWORK), 'le champ vidé vide le périmètre');

		$this->assertEquals(\ViewAction::class, $this->callPage('structure/community:queryDepartments', $eUser, ['id' => self::NETWORK, 'query' => 'can']), 'l\'autocomplétion répond au réseau');

	}

	public function testEducationGroupHasNoPerimeter(): void {

		$eStructure = $this->getStructure(self::EDUCATION);
		$eUser = $this->getUser(self::EMAIL_EDUCATION_ADMIN);

		if($this->assertDecorPresent(
			$eStructure->isEducation() and
			$eUser->notEmpty() and
			MemberLib::isAdmin($eUser, $eStructure),
			'G2 est un groupe de formation administré par '.self::EMAIL_EDUCATION_ADMIN
		) === FALSE) {
			return;
		}

		$departmentsBefore = $this->readDepartments(self::EDUCATION);

		$this->assertEquals(\ReloadAction::class, $this->callUpdate($eStructure, $eUser, ['departments' => ['63']]), 'le profil s\'enregistre, le champ forgé ignoré');
		$this->assertEquals($departmentsBefore, $this->readDepartments(self::EDUCATION), 'le département posté n\'est pas écrit');

		$this->assertEquals(\NotExistsAction::class, $this->callPage('structure/community:queryDepartments', $eUser, ['id' => self::EDUCATION, 'query' => 'can']), 'l\'autocomplétion ne répond pas');

	}

	private function getStructure(int $id): Structure {

		return Structure::model()
			->select(Structure::getSelection())
			->whereId($id)
			->get();

	}

	private function getUser(string $email): \user\User {

		return \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get();

	}

	private function readDepartments(int $structure): array {

		return Community::model()
			->select('departments')
			->whereStructure($structure)
			->get()['departments'];

	}

	/**
	 * `structure/structure:doUpdate`, les champs du profil postés à leur valeur actuelle, comme le
	 * formulaire les renvoie, et `departments` remplacé par `$departments`. Sans clé, le champ est
	 * vide, comme le poste le navigateur quand plus aucun département n'est choisi.
	 */
	private function callUpdate(Structure $eStructure, \user\User $eUser, array $departments): string {

		$input = ['id' => $eStructure['id']];

		foreach(StructureLib::getPropertiesUpdate()($eStructure) as $property) {
			$input[$property] = $this->toInput($eStructure[$property]);
		}

		$eCommunity = $eStructure->community();

		foreach(array_diff(CommunityLib::getPropertiesAdministrative($eStructure), ['departments']) as $property) {
			$input[$property] = $this->toInput($eCommunity[$property]);
		}

		return $this->callPage('structure/structure:doUpdate', $eUser, $departments + $input);

	}

	private function toInput(mixed $value): mixed {

		if($value instanceof \Element) {
			return $value->empty() ? '' : $value['id'];
		} else if($value instanceof \Set) {
			return $value->get();
		} else if($value === NULL) {
			return '';
		} else {
			return $value;
		}

	}

	/**
	 * Une route en POST jouée comme une requête ajax, par `$eUser`.
	 */
	private function callPage(string $page, \user\User $eUser, array $input): string {

		// HttpRoute pose LIME_URL, pas le lanceur de tests : ConnectionLib::checkLogged() la lit en
		// valeur par défaut d'argument.
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($eUser);
		$this->forgetMemoization();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$postInitial, $requestInitial] = [$_POST, $_REQUEST];
		[$_POST, $_REQUEST] = [$input, $input];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $page), new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_POST, $_REQUEST] = [$postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	/**
	 * `Structure::community()` et les membres en ligne se gardent pour le processus : sans les oublier,
	 * l'écriture de la transaction ne serait pas relue, ni l'utilisateur changé reconnu.
	 */
	private function forgetMemoization(): void {

		foreach([Structure::class, MemberLib::class] as $class) {

			foreach(new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_STATIC) as $property) {

				if($property->getDeclaringClass()->getName() === $class and $property->hasDefaultValue()) {
					$property->setValue(NULL, $property->getDefaultValue());
				}

			}

		}

	}

}
?>
