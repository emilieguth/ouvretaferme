<?php
namespace vat;

/**
 * La déclaration de TVA demande l'identité légale avant de s'ouvrir.
 *
 * La date limite des déclarations mensuelles et trimestrielles se calcule sur le code postal et le
 * nom légaux (VatLib::getPeriodLimit()) : sans eux, `mb_substr()` recevait NULL et la date rendue était
 * fausse. Décidé le 2026-10-01 : la page demande le code postal s'il manque, plutôt que
 * de calculer une date par défaut. Relevé par Bug le même jour.
 *
 * La page est exécutée pour de vrai (\Page::execute), sur la structure de référence des tests de la
 * comptabilité, dont l'identité légale est effacée dans la transaction du test.
 *
 * Lancement : dev/test package=vat file=LegalGate
 */
class LegalGateTest extends \account\AccountingTest {

	private function runDeclaration(): \Action {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get();

		\user\ConnectionLib::setOnline($eUser);

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'GET');

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		// StructureLib::load() lit REQUEST('structure')
		$requestBefore = $_REQUEST;
		$_REQUEST = ['structure' => (string)static::STRUCTURE];

		try {
			\Page::execute(\Route::getCompatiblePages('declaration-de-tva'), new \stdClass());
		} catch(\Action $action) {
			return $action;
		} finally {
			$_REQUEST = $requestBefore;
			$method->setValue(NULL, $methodBefore);
		}

		throw new \Exception('/declaration-de-tva n\'a levé aucune action');

	}

	private static function getViewPath(\Action $action): ?string {
		return new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action);
	}

	private static function getStructure(): \structure\Structure {

		return \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

	}

	/**
	 * Le cas témoin : avec son identité légale, la structure passe la porte. Ce qu'elle trouve ensuite
	 * dépend du paramétrage TVA de l'exercice sélectionné, que ce test ne regarde pas.
	 */
	public function testDeclarationWithLegalInfo(): void {

		$this->assertTrue(self::getStructure()->isLegalInfo(), 'le décor porte une identité légale');

		$action = $this->runDeclaration();

		$this->assertFalse($action instanceof \ViewAction and self::getViewPath($action) === ':legalGate', 'la page ne demande pas l\'identité légale');

	}

	/** Sans code postal ni commune, la page demande l'identité légale. */
	public function testDeclarationWithoutLegalInfo(): void {

		// build() refuserait une commune vide sur une structure en France : c'est précisément l'état
		// que la production porte chez 48 structures, que le test reproduit
		\structure\Structure::model()->update($this->eStructure, ['legalPostcode' => NULL, 'legalCity' => NULL]);

		$this->assertFalse(self::getStructure()->isLegalInfo(), 'la structure n\'a plus d\'identité légale');

		$action = $this->runDeclaration();

		$this->assertTrue($action instanceof \ViewAction, 'la page rend une vue');
		$this->assertEquals(':legalGate', self::getViewPath($action), 'la page demande l\'identité légale');

	}

}
?>
