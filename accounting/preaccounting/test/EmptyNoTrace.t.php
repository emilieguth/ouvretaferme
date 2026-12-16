<?php
namespace preaccounting;

/**
 * L'import des ventes sans trace de règlement (chantier ds-compta, lot 12) : sans compte bancaire, la bande
 * propose d'en ajouter un ou de configurer un cahier de caisse ; avec un compte qui n'a encore aucune
 * opération, elle propose de les importer, jamais d'ajouter un compte. Chaque geste suit la garde de la
 * route où il mène, et l'astuce de la synthèse ne se tire plus sur l'écran vide.
 * Sans aucune vente, la bande le dit, et décrit le chemin d'une vente selon le type de comptabilité.
 *
 * Le modèle de `executePage()` est `accounting/account/test/AncillaryRoute.t.php`.
 *
 * Lancement : dev/test package=preaccounting file=EmptyNoTrace
 */
class EmptyNoTraceTest extends FecFixtureTest {

	public function testReasonCarriesBankAccount(): void {

		// L'état du scénario : aucun compte, la transaction du test le rend au rollback
		\bank\BankAccount::model()->whereId('!=', NULL)->delete();

		$eStructure = $this->getStructureWithSales();

		$emptyReason = ResumeLib::getEmptyReason($eStructure, []);

		$this->assertEquals(ResumeLib::EMPTY_NO_TRACE, $emptyReason['reason'], 'sans compte bancaire, il manque une trace');
		$this->assertTrue($emptyReason['eBankAccount']->empty(), 'et la raison porte un compte vide');

		$eBankAccount = $this->getBankAccount();

		$emptyReason = ResumeLib::getEmptyReason($eStructure, []);

		$this->assertEquals(ResumeLib::EMPTY_NO_TRACE, $emptyReason['reason'], 'un compte sans opération ni connexion : il manque toujours une trace');
		$this->assertEquals($eBankAccount['id'], $emptyReason['eBankAccount']['id'], 'et la raison porte ce compte');

	}

	public function testWithoutBankAccount(): void {

		$eStructure = $this->getStructureWithRights(canCreateBankAccount: TRUE, canCreateRegister: TRUE, hasRegister: FALSE);

		$h = new PreaccountingUi()->getEmpty($eStructure, ['reason' => ResumeLib::EMPTY_NO_TRACE, 'eBankAccount' => new \bank\BankAccount()]);

		$this->assertTrue(str_contains($h, $this->href(\structure\StructureUi::urlBankOperations($eStructure))), 'sans compte, la bande propose d\'en ajouter un');
		$this->assertTrue(str_contains($h, $this->href(\structure\StructureUi::urlCash(eStructure: $eStructure))), 'ou de configurer un cahier de caisse');
		$this->assertFalse(str_contains($h, '/banque/imports:import'), 'mais pas d\'importer un relevé');

	}

	public function testWithoutBankAccountWithRegister(): void {

		$eStructure = $this->getStructureWithRights(canCreateBankAccount: FALSE, canCreateRegister: FALSE, hasRegister: TRUE);

		$h = new PreaccountingUi()->getEmpty($eStructure, ['reason' => ResumeLib::EMPTY_NO_TRACE, 'eBankAccount' => new \bank\BankAccount()]);

		$this->assertTrue(str_contains($h, $this->href(\structure\StructureUi::urlCash(eStructure: $eStructure))), 'voir ses cahiers reste ouvert à l\'observateur');
		$this->assertFalse(str_contains($h, $this->href(\structure\StructureUi::urlBankOperations($eStructure))), 'sans geste d\'écriture');

	}

	public function testSingleGesture(): void {

		$eStructure = $this->getStructureWithRights(canCreateBankAccount: FALSE, canCreateRegister: TRUE, hasRegister: FALSE);

		$h = new PreaccountingUi()->getEmpty($eStructure, ['reason' => ResumeLib::EMPTY_NO_TRACE, 'eBankAccount' => new \bank\BankAccount()]);

		$this->assertTrue(str_contains($h, $this->href(\structure\StructureUi::urlCash(eStructure: $eStructure))), 'configurer le cahier, seul geste');

		$h = new PreaccountingUi()->getEmpty($eStructure, ['reason' => ResumeLib::EMPTY_NO_TRACE, 'eBankAccount' => $this->getBankAccountWithRights(canImport: FALSE, canConnect: TRUE)]);

		$this->assertTrue(str_contains($h, '/bank/account:connect'), 'connecter le compte, seul geste');

	}

	public function testWithBankAccountWithoutOperation(): void {

		$eStructure = $this->getStructureWithRights(canCreateBankAccount: TRUE, canCreateRegister: TRUE, hasRegister: FALSE);

		$h = new PreaccountingUi()->getEmpty($eStructure, ['reason' => ResumeLib::EMPTY_NO_TRACE, 'eBankAccount' => $this->getBankAccountWithRights(canImport: TRUE, canConnect: TRUE)]);

		$this->assertTrue(str_contains($h, '/banque/imports:import'), 'un compte sans opération : la bande propose de les importer');
		$this->assertTrue(str_contains($h, '/bank/account:connect'), 'ou de connecter le compte');
		$this->assertFalse(str_contains($h, $this->href(\structure\StructureUi::urlBankOperations($eStructure))), 'jamais d\'ajouter un compte');
		$this->assertFalse(str_contains($h, $this->href(\structure\StructureUi::urlCash(eStructure: $eStructure))), 'ni de configurer un cahier');

		$h = new PreaccountingUi()->getEmpty($eStructure, ['reason' => ResumeLib::EMPTY_NO_TRACE, 'eBankAccount' => $this->getBankAccountWithRights(canImport: TRUE, canConnect: FALSE)]);

		$this->assertFalse(str_contains($h, '/bank/account:connect'), 'sans connexion possible, pas de geste de connexion');
		$this->assertTrue(str_contains($h, '/banque/imports:import'), 'l\'import reste');

	}

	public function testObserverSeesNoButton(): void {

		$eStructure = $this->getStructureWithRights(canCreateBankAccount: FALSE, canCreateRegister: FALSE, hasRegister: FALSE);

		$h = new PreaccountingUi()->getEmpty($eStructure, ['reason' => ResumeLib::EMPTY_NO_TRACE, 'eBankAccount' => new \bank\BankAccount()]);

		$this->assertFalse(str_contains($h, $this->href(\structure\StructureUi::urlBankOperations($eStructure))), 'sans compte, l\'observateur ne peut pas en ajouter un');
		$this->assertFalse(str_contains($h, $this->href(\structure\StructureUi::urlCash(eStructure: $eStructure))), 'ni configurer un cahier');

		$h = new PreaccountingUi()->getEmpty($eStructure, ['reason' => ResumeLib::EMPTY_NO_TRACE, 'eBankAccount' => $this->getBankAccountWithRights(canImport: FALSE, canConnect: FALSE)]);

		$this->assertFalse(str_contains($h, '/banque/imports:import'), 'avec un compte, l\'observateur ne peut pas importer de relevé');
		$this->assertFalse(str_contains($h, '/bank/account:connect'), 'ni connecter le compte');

	}

	public function testNoActivityReasonCarriesAccountingType(): void {

		$eStructure = $this->getStructureWithSales();
		$eStructure->conf(\structure\Feature::class)['hasSales'] = FALSE;
		$eStructure['eFinancialYear']['accountingType'] = \financialYear\FinancialYear::CASH;

		$emptyReason = ResumeLib::getEmptyReason($eStructure, []);

		$this->assertEquals(ResumeLib::EMPTY_NO_ACTIVITY, $emptyReason['reason'], 'sans vente, rien à importer');
		$this->assertFalse($emptyReason['accrual'], 'et la raison dit que l\'exercice est en trésorerie');

	}

	public function testNoActivityInCashAccounting(): void {

		$eStructure = $this->getStructureWithRights(canCreateBankAccount: FALSE, canCreateRegister: FALSE, hasRegister: FALSE);

		$h = new PreaccountingUi()->getEmpty($eStructure, ['reason' => ResumeLib::EMPTY_NO_ACTIVITY, 'accrual' => FALSE]);

		$this->assertTrue(str_contains($h, $this->href(\structure\StructureUi::urlBankOperations($eStructure))), 'en trésorerie, la vente passe par le rapprochement');

	}

	public function testNoActivityInAccrualAccounting(): void {

		$eStructure = $this->getStructureWithRights(canCreateBankAccount: FALSE, canCreateRegister: FALSE, hasRegister: FALSE);

		$h = new PreaccountingUi()->getEmpty($eStructure, ['reason' => ResumeLib::EMPTY_NO_ACTIVITY, 'accrual' => TRUE]);

		$this->assertFalse(str_contains($h, $this->href(\structure\StructureUi::urlBankOperations($eStructure))), 'à l\'engagement, pas de rapprochement à attendre');

	}

	public function testTipOnlyWithSales(): void {

		// L'état du scénario : aucun compte, la transaction du test le rend au rollback
		\bank\BankAccount::model()->whereId('!=', NULL)->delete();

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage('@/import/ventes:synthese', $dataView), 'la synthèse vide s\'affiche');
		$this->assertEquals(0, $dataView->summary['total'], 'rien à importer');
		$this->assertEquals(ResumeLib::EMPTY_NO_TRACE, $dataView->emptyReason['reason'], 'faute de trace');
		$this->assertFalse(property_exists($dataView, 'tip'), 'l\'astuce n\'est pas tirée sur l\'écran vide');
		$this->assertTrue($dataView->eStructure['canCreateBankAccount'], 'l\'administrateur peut ajouter un compte bancaire');
		$this->assertTrue($dataView->eStructure['canCreateRegister'], 'et configurer un cahier de caisse');
		$this->assertFalse($dataView->eStructure['hasRegister'], 'le décor n\'a aucun cahier actif');

		// Une ligne de caisse validée suffit à donner à la synthèse quelque chose à importer. Elle se date
		// dans l'exercice que la synthèse affiche, le dernier ouvert du décor, et non dans celui du jour.
		$this->setClock($dataView->eStructure['eFinancialYear']['startDate'].' 10:00:00');

		$this->createCash(\cash\Cash::OTHER, \cash\Cash::CREDIT, 30.0, [
			'accountNumber' => self::ACCOUNT_SALE,
			'amountExcludingVat' => 30.0,
			'vat' => 0.0,
			'vatRate' => 0.0,
		]);

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage('@/import/ventes:synthese', $dataView), 'la synthèse s\'affiche');
		$this->assertTrue($dataView->summary['total'] > 0, 'la ligne de caisse est à importer');
		$this->assertTrue(property_exists($dataView, 'tip'), 'l\'astuce est tirée');

	}

	public function testOnlyActiveRegisterCounts(): void {

		// L'état du scénario : aucun compte, la transaction du test le rend au rollback
		\bank\BankAccount::model()->whereId('!=', NULL)->delete();

		$eRegister = $this->getRegister();

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage('@/import/ventes:synthese', $dataView), 'la synthèse vide s\'affiche');
		$this->assertEquals(ResumeLib::EMPTY_NO_TRACE, $dataView->emptyReason['reason'], 'un cahier sans opération ne fait pas une trace');
		$this->assertTrue($dataView->eStructure['hasRegister'], 'un cahier actif compte');

		$eRegister['status'] = \cash\Register::INACTIVE;
		\cash\RegisterLib::update($eRegister, ['status']);

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage('@/import/ventes:synthese', $dataView), 'la synthèse vide s\'affiche encore');
		$this->assertFalse($dataView->eStructure['hasRegister'], 'un cahier archivé ne compte plus');

	}

	/**
	 * La structure de référence, clonée avec ventes et un exercice que rien n'occupe : aucun cahier en
	 * brouillon ne s'y trouve, et la raison se décide sur les comptes bancaires seuls.
	 */
	private function getStructureWithSales(): \structure\Structure {

		$eStructure = clone \structure\Structure::getConnected();
		$eStructure->conf(\structure\Feature::class)['hasSales'] = TRUE;
		$eStructure['eFinancialYear'] = new \financialYear\FinancialYear([
			'id' => 1,
			'status' => \financialYear\FinancialYear::OPEN,
			'startDate' => '1990-01-01',
			'endDate' => '1990-12-31',
			'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
		]);
		$eStructure['cFinancialYear'] = new \Collection();

		return $eStructure;

	}

	private function getStructureWithRights(bool $canCreateBankAccount, bool $canCreateRegister, bool $hasRegister): \structure\Structure {

		$eStructure = clone \structure\Structure::getConnected();
		$eStructure['canCreateBankAccount'] = $canCreateBankAccount;
		$eStructure['canCreateRegister'] = $canCreateRegister;
		$eStructure['hasRegister'] = $hasRegister;
		// L'écran suit la tenue de l'année que StructureLib::load() pose pour une page
		$eStructure['eFinancialYear'] = new \financialYear\FinancialYear(['id' => 1, 'accountingMode' => \financialYear\FinancialYear::ACCOUNTING]);

		return $eStructure;

	}

	private function href(string $url): string {

		return 'href="'.$url.'"';

	}

	private function getBankAccountWithRights(bool $canImport, bool $canConnect): \bank\BankAccount {

		return new \bank\BankAccount([
			'id' => 1,
			'status' => \bank\BankAccount::ACTIVE,
			'canImport' => $canImport,
			'canConnect' => $canConnect,
		]);

	}

	/**
	 * Exécute la route comme le ferait le navigateur, sous l'administrateur du décor, et rend la classe de
	 * ce qu'elle lève ; sur une `ViewAction`, ce que la page passe à la vue est rendu dans `$dataView`.
	 */
	private function executePage(string $path, \stdClass &$dataView): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [['structure' => (string)static::STRUCTURE], [], ['structure' => (string)static::STRUCTURE]];

		try {
			// L'utilisateur connecté, que l'application pose sur les données de toute page et que l'astuce lit
			$data = new \stdClass();
			$data->eUserOnline = \user\ConnectionLib::getOnline();

			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), $data);
			return 'aucune action';
		} catch(\FailAction $action) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
			return \FailAction::class.' '.(is_string($fail) ? $fail : $fail->getLast());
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
