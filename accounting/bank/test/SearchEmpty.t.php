<?php
namespace bank;

/**
 * La recherche des opérations bancaires n'est offerte que sur un compte qui en porte (chantier ds-compta,
 * lot 13). Sur un compte sans opération, la page affiche sa bande de démarrage (`isStart`) et l'omnibox
 * disparaît ; une recherche posée qui ne trouve rien la garde.
 *
 * La route est exécutée pour de vrai (\Page::execute), sur le compte du décor bancaire, créé par le test
 * dans sa transaction. Le modèle de `executePage()` est `accounting/account/test/AncillaryRoute.t.php`.
 *
 * Lancement : dev/test package=bank file=SearchEmpty
 */
class SearchEmptyTest extends BankFixtureTest {

	public function testAccountWithoutCashflowHasNoSearch(): void {

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage(['bankAccount' => $this->getBankAccount()['id']], $dataView), 'les opérations bancaires s\'affichent');
		$this->assertTrue($dataView->isStart, 'compte sans opération : pas de recherche');

	}

	public function testSearchWithoutResultKeepsTheSearch(): void {

		$this->createBankCashflow(Cashflow::CREDIT, 10.0, 'Virement du décor de la recherche');

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage(['bankAccount' => $this->getBankAccount()['id']], $dataView), 'les opérations bancaires s\'affichent');
		$this->assertFalse($dataView->isStart, 'compte avec une opération : la recherche est offerte');

		$this->assertEquals(\ViewAction::class, $this->executePage(['bankAccount' => $this->getBankAccount()['id'], 'memo' => 'Aucune opération ne porte ce libellé'], $dataView), 'les opérations bancaires s\'affichent');
		$this->assertTrue($dataView->cCashflow->empty(), 'la recherche ne trouve rien');
		$this->assertFalse($dataView->isStart, 'une recherche sans résultat garde sa recherche');

		$this->assertEquals(\ViewAction::class, $this->executePage(['bankAccount' => $this->getBankAccount()['id'], 'page' => 3], $dataView), 'une page au-delà de la dernière s\'affiche');
		$this->assertTrue($dataView->cCashflow->empty(), 'cette page n\'affiche aucune opération');
		$this->assertFalse($dataView->isStart, 'elle ne propose pas d\'importer un premier relevé sur un compte qui a des opérations');

	}

	/**
	 * Exécute la route comme le ferait le navigateur, sous l'administrateur du décor, et rend la classe de
	 * ce qu'elle lève ; sur une `ViewAction`, ce que la page passe à la vue est rendu dans `$dataView`.
	 */
	private function executePage(array $input, \stdClass &$dataView): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		// StructureLib::load() lit REQUEST('structure'), et la page lit GET()
		$request = array_map(strval(...), $input) + ['structure' => (string)static::STRUCTURE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$request, [], $request];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, '@/banque/operations'), new \stdClass());
			return 'aucune action';
		} catch(\ViewAction $action) {
			$dataView = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
			return \ViewAction::class;
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

}
?>
