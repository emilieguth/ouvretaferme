<?php
namespace structure;

/**
 * Le téléphone d'une structure, imprimé sur ses devis, bons de livraison et factures : il se renseigne
 * dans le paramétrage d'une structure légale qui émet des documents, et prend la forme du téléphone
 * d'un client, chiffres, espaces et +.
 *
 * La route se joue comme une requête du navigateur, sous le gérant du décor F1, les autres champs du
 * profil postés à leur valeur actuelle, et le test relit la colonne écrite. Toutes les écritures vivent
 * dans une transaction annulée par tearDown().
 *
 * Lancement : dev/test package=structure file=StructurePhone
 */
class StructurePhoneTest extends \dev\TransactionTest {

	const PRODUCER = FixtureLib::F1;
	const EMAIL_PRODUCER_ADMIN = 'decor.f1.admin@example.org';

	// Un réseau du décor, qui n'est pas une structure légale.
	const NON_LEGAL = FixtureLib::G3;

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

		// La structure écrite dans la transaction vit dans le cache du processus, que les fichiers suivants liraient.
		$this->forgetMemoization();

	}

	public function testPhoneIsWrittenAndChecked(): void {

		$eStructure = $this->getStructure(self::PRODUCER);
		$eUser = \user\User::model()
			->select(['id'])
			->whereEmail(self::EMAIL_PRODUCER_ADMIN)
			->get();

		if($this->assertDecorPresent(
			$eStructure->isLegal() and
			$eStructure->acceptDocuments() and
			$eUser->notEmpty(),
			'F1 est une structure légale qui émet des documents, gérée par '.self::EMAIL_PRODUCER_ADMIN
		) === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($eUser);

		$this->assertEquals([\ReloadAction::class, 'Structure::updated'], $this->callUpdate($eStructure, '+33 4 73 00 00 00'), 'un numéro est accepté');
		$this->assertEquals('+33 4 73 00 00 00', $this->readPhone(), 'et écrit tel quel');

		$this->assertEquals([\FailAction::class, 'Structure::phone.format'], $this->callUpdate($eStructure, '04 73 AB'), 'une lettre est refusée');
		$this->assertEquals([\FailAction::class, 'Structure::phone.format'], $this->callUpdate($eStructure, '<b>04</b>'), 'une balise est refusée');
		$this->assertEquals('+33 4 73 00 00 00', $this->readPhone(), 'rien n\'est écrit');

		$this->assertEquals([\ReloadAction::class, 'Structure::updated'], $this->callUpdate($eStructure, ''), 'le champ vidé est accepté');
		$this->assertEquals(NULL, $this->readPhone(), 'et efface le numéro');

	}

	public function testNonLegalHasNoPhone(): void {

		$eStructure = $this->getStructure(self::NON_LEGAL);

		if($this->assertDecorPresent($eStructure->notEmpty() and $eStructure->isLegal() === FALSE, 'G3 est un réseau non légal') === FALSE) {
			return;
		}

		$this->assertFalse(in_array('phone', StructureLib::getPropertiesUpdate()($eStructure)), 'une structure non légale n\'émet pas de documents, et ne renseigne pas de téléphone');

	}

	private function getStructure(int $id): Structure {

		return Structure::model()
			->select(Structure::getSelection())
			->whereId($id)
			->get();

	}

	private function readPhone(): ?string {

		return Structure::model()
			->select('phone')
			->whereId(self::PRODUCER)
			->get()['phone'];

	}

	/**
	 * `structure/structure:doUpdate`, les champs du profil postés à leur valeur actuelle, comme le
	 * formulaire les renvoie, et `phone` remplacé.
	 *
	 * @return array{0: class-string, 1: ?string}
	 */
	private function callUpdate(Structure $eStructure, string $phone): array {

		$input = ['id' => $eStructure['id']];

		foreach(StructureLib::getPropertiesUpdate()($eStructure) as $property) {
			$input[$property] = $this->toInput($eStructure[$property]);
		}

		$eConfiguration = $eStructure->conf();

		foreach(ConfigurationLib::getPropertiesAdministrative($eStructure) as $property) {
			$input[$property] = $this->toInput($eConfiguration[$property]);
		}

		$input['phone'] = $phone;

		return $this->callRoute('structure/structure:doUpdate', $input);

	}

	private function toInput(mixed $value): mixed {

		if($value instanceof \Element) {
			return $value->empty() ? '' : $value['id'];
		} else if($value instanceof \Set) {
			return $value->values();
		} else if($value === NULL) {
			return '';
		} else {
			return $value;
		}

	}

	/**
	 * Une route en POST jouée comme une requête ajax, forme de `selling\ConfigurationTest::callRoute()`.
	 * Rend la classe de l'action levée, et le message de succès ou le premier refus.
	 *
	 * @return array{0: class-string, 1: ?string}
	 */
	private function callRoute(string $path, array $input): array {

		// HttpRoute pose LIME_URL, pas le lanceur de tests : ConnectionLib::checkLogged() la lit en
		// valeur par défaut d'argument.
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$this->forgetMemoization();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$postInitial, $requestInitial] = [$_POST, $_REQUEST];
		[$_POST, $_REQUEST] = [$input, $input];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return ['aucune action', NULL];
		} catch(\ReloadAction $action) {
			return [\ReloadAction::class, new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action)];
		} catch(\FailAction $action) {

			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

			return [\FailAction::class, is_string($fail) ? $fail : $fail->format()[0][0]];

		} catch(\Action $action) {
			return [get_class($action), NULL];
		} finally {
			[$_POST, $_REQUEST] = [$postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	/**
	 * La structure et les membres en ligne se gardent pour le processus : sans les oublier, l'écriture
	 * de la transaction ne serait pas relue, ni l'utilisateur changé reconnu.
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
