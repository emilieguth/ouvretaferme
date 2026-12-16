<?php
namespace cash;

/**
 * Une vente livrée sur un exercice et payée sur un autre est signalée avant son import dans le cahier.
 *
 * Le cahier écrit une vente à la date de son paiement. Une structure a marqué payées le 19/07/2026, en
 * une fois, des ventes livrées en 2025 dont les espèces étaient déjà comptées en 2025 : importées, elles
 * sont entrées une seconde fois dans l'exercice 2026. La suggestion porte désormais l'exercice de la
 * livraison quand il n'est pas celui du paiement, et l'écran le dit sur la ligne (demandé le
 * 22/11/2026).
 *
 * Lancement : dev/test package=cash file=SaleOtherFinancialYear
 */
class SaleOtherFinancialYearTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {

		return $this->once('method', function() {

			$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH);

			$this->assertTrue($eMethod->notEmpty(), 'la structure '.static::STRUCTURE.' porte un mode « Espèces », que le décor lit sans le créer');

			return $eMethod;

		});

	}

	private function getSuggestion(Register $eRegister, \selling\Sale $eSale): Suggestion|\Element {

		$cSuggestion = SuggestionLib::getAllForRegister($eRegister, CashUi::getFirstDate())[Cash::SELL_SALE];

		return $cSuggestion->find(fn($eSuggestion) => $eSuggestion['sale']->is($eSale))->first() ?? new \Element();

	}

	public function testASaleDeliveredOnAnotherFinancialYearIsFlagged(): void {

		$eFinancialYearBefore = $this->financialYearByYear('2025');
		$eFinancialYearAfter = $this->financialYearByYear('2026');

		$eRegister = $this->createRegisterOpen();

		$eSaleLate = $this->createSale(18.40, $eFinancialYearAfter['startDate'], properties: ['deliveredAt' => $eFinancialYearBefore['endDate']]);
		$eSaleSame = $this->createSale(9.60, $eFinancialYearAfter['startDate']);

		$eSuggestionLate = $this->getSuggestion($eRegister, $eSaleLate);
		$eSuggestionSame = $this->getSuggestion($eRegister, $eSaleSame);

		$this->assertTrue($eSuggestionLate->notEmpty(), 'la vente livrée en 2025 et payée en 2026 est proposée au cahier');
		$this->assertTrue($eSuggestionSame->notEmpty(), 'témoin : la vente livrée et payée en 2026 l\'est aussi');

		$this->assertEquals($eFinancialYearBefore['id'], $eSuggestionLate['eFinancialYearDelivery']['id'] ?? NULL, 'la première porte l\'exercice de sa livraison');
		$this->assertTrue($eSuggestionSame['eFinancialYearDelivery']->empty(), 'la seconde n\'en porte aucun, ses deux dates étant sur le même exercice');

		// Posé par la page du cahier avant le rendu (`Register.e.php`)
		$eRegister['isCashReceipts'] = RegisterLib::isCashReceipts();
		$eRegister['cMethodReceived'] = RegisterMethodLib::getMethodsByRegister($eRegister);

		$html = CashUi::suggestionTable($eRegister, new \Collection([$eSuggestionLate, $eSuggestionSame]), 'sale');

		$this->assertEquals(1, substr_count($html, 'cash-suggestion-match'), 'l\'écran signale la seule première');
		$this->assertTrue(str_contains($html, \util\DateUi::numeric($eFinancialYearBefore['endDate'])), 'il dit le jour de la livraison');

	}

	/**
	 * Une structure qui tient son cahier sans avoir créé d'exercice : aucune vente n'est signalée, faute
	 * d'exercice auquel la rapporter. `getAll()` se vide par sa mémoire, la base du décor portant ses exercices.
	 */
	public function testWithoutFinancialYearNothingIsFlagged(): void {

		$eRegister = $this->createRegisterOpen();

		$eSale = $this->createSale(18.40, '2026-01-05', properties: ['deliveredAt' => '2025-12-20']);

		$property = new \ReflectionProperty(\financialYear\FinancialYearLib::class, 'cAllByStructure');
		$property->setValue(NULL, [$this->eStructure['id'] => new \Collection()]);

		$this->assertTrue(\financialYear\FinancialYearLib::getAll()->empty(), 'témoin : la structure n\'a plus d\'exercice');

		$eSuggestion = $this->getSuggestion($eRegister, $eSale);

		$this->assertTrue($eSuggestion->notEmpty(), 'la vente est proposée au cahier');
		$this->assertTrue($eSuggestion['eFinancialYearDelivery']->empty(), 'elle ne porte aucun exercice de livraison');

		$eRegister['isCashReceipts'] = RegisterLib::isCashReceipts();
		$eRegister['cMethodReceived'] = RegisterMethodLib::getMethodsByRegister($eRegister);

		$html = CashUi::suggestionTable($eRegister, new \Collection([$eSuggestion]), 'sale');

		$this->assertEquals(0, substr_count($html, 'cash-suggestion-match'), 'l\'écran ne signale rien');

	}

}
?>
