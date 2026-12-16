<?php
namespace cash;

/**
 * Le refus de « Importer et valider jusqu'au … » (`RegisterLib::importAndClose()`) : l'import est fait, la validation
 * refuse, et rien de l'import ne reste. Le rollBack() remet la pile du serveur à 0 quel que soit l'étage
 * (`framework/core/Module.php`) : la transaction du test et son décor sont défaits avec lui. Le cas lève en dernier, et
 * ne lit plus ensuite que ce qui n'aurait pas dû survivre. D'où `CLOSED_BY_TEST`, et la classe à part (précédent :
 * `accounting/asset/test/SaleRollBack.t.php`).
 *
 * Lancement : dev/test package=cash file=ImportAndCloseRollBack
 */
class ImportAndCloseRollBackTest extends RegisterFixtureTest {

	const CLOSED_BY_TEST = TRUE;

	const AMOUNT = 18.40;

	protected function getMethod(): \payment\Method {

		return $this->once('method', fn() => $this->createMethod());

	}

	/**
	 * L'état qui garde le geste se relit sous le verrou du cahier, pas sur l'élément que la page a lu : un cahier
	 * désactivé entre l'affichage du panneau et le clic ne reçoit rien. Le cahier passé au geste est celui que la page
	 * avait lu, encore actif, quand la base le dit désactivé.
	 */
	public function testAGuardChangedAfterTheReadIsReread(): void {

		$this->setAdminOnline();

		$date = CashUi::getFirstDate();

		$eRegister = $this->createRegisterOpen();
		$eSale = $this->createSale(self::AMOUNT, $date);

		$eRegisterRead = RegisterLib::getById($eRegister['id']);

		$this->assertTrue($eRegisterRead->acceptImport() and $eRegisterRead->acceptClose(), 'le cahier lu par la page accepte le geste');
		$this->assertEquals(1, SuggestionLib::getUntilClose(SuggestionLib::getAllForRegister($eRegister, $date), $date)->count(), 'la vente du décor est à importer');

		// Sans le Lib : l'autre geste qui désactive le cahier n'est pas ce qui s'éprouve ici, seulement l'état qu'il laisse
		Register::model()->update($eRegister, ['status' => Register::INACTIVE]);

		$refused = FALSE;

		try {
			RegisterLib::importAndClose($eRegisterRead, $date);
		} catch(\NotExpectedAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'le geste relit le cahier et le refuse');
		$this->assertTrue(Cash::model()->whereSale($eSale)->exists() === FALSE, 'la vente n\'est pas importée');

	}

	/**
	 * Une date que l'écran ne propose pas, un jour au milieu d'un mois, se refuse avant l'import (`RegisterLib::checkCloseDate()`),
	 * et la vente n'est pas importée.
	 */
	public function testARefusedDateImportsNothing(): void {

		$this->setAdminOnline();

		$date = CashUi::getFirstDate();

		$eRegister = $this->createRegisterOpen();
		$eSale = $this->createSale(self::AMOUNT, $date);

		$dateRefused = date('Y-m-d', strtotime($date.' + 14 DAY'));

		$this->assertEquals(1, SuggestionLib::getUntilClose(SuggestionLib::getAllForRegister($eRegister, $date), $dateRefused)->count(), 'la vente du décor est à importer jusqu\'à la date refusée');

		$refusal = NULL;

		try {
			RegisterLib::importAndClose(RegisterLib::getById($eRegister['id']), $dateRefused);
		} catch(\NotExpectedAction $action) {
			$refusal = $action->getTrace()[0]['function'] ?? NULL;
		}

		$this->assertEquals('checkCloseDate', $refusal, 'la date est refusée, avant tout import');
		$this->assertTrue(Cash::model()->whereSale($eSale)->exists() === FALSE, 'la vente n\'est pas importée');

	}

	public function testRefusedValidationImportsNothing(): void {

		$this->setAdminOnline();

		$date = CashUi::getFirstDate();

		$eRegister = $this->createRegisterOpen();
		$eSale = $this->createSale(self::AMOUNT, $date);

		// Une sortie plus forte que la vente : la caisse passe sous zéro, ce que la validation refuse. Sans build() : le
		// décor pose la sortie entière, sans formulaire
		CashLib::create(new Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => Cash::DEBIT,
			'source' => Cash::BUY_MANUAL,
			'amountIncludingVat' => 50.0,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]));

		// Le refus ne prouve rien si la vente n'était pas à importer : elle l'est, et seule. La validation va jusqu'à la fin du
		// mois de la vente, la seule date que l'écran propose
		$cSuggestion = SuggestionLib::getUntilClose(SuggestionLib::getAllForRegister($eRegister, $date), $date);

		$this->assertEquals(1, $cSuggestion->count(), 'une seule opération à importer jusqu\'à la date');
		$this->assertTrue($cSuggestion->first()['sale']->is($eSale), 'c\'est la vente du décor');

		$refusal = NULL;

		try {
			RegisterLib::importAndClose(RegisterLib::getById($eRegister['id']), date('Y-m-t', strtotime($date)));
		} catch(\FailAction $action) {
			$refusal = $action;
		}

		$this->assertTrue($refusal !== NULL, 'la validation est refusée');
		$this->assertTrue($refusal?->getFailWatch()->has('Register::closeBalanceNegative') ?? FALSE, 'pour le solde sous zéro');

		// Sans le rollBack() de `importAndClose()`, la ligne importée resterait dans la transaction du test
		$this->assertTrue(Cash::model()->whereSale($eSale)->exists() === FALSE, 'la vente n\'est pas importée');

	}

}
?>
