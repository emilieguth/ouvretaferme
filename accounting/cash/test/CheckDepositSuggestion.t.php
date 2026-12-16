<?php
namespace cash;

/**
 * Le cahier chèque propose les remises de chèques que la banque libelle « Rem N chq » suivi du lieu.
 *
 * Les motifs du chèque finissaient par `chq` et `cheq` sans `%` : le `LIKE` de
 * `SuggestionLib::getForCashflow()` exigeait donc un libellé qui s'arrête là, alors que
 * `bank\MethodLib::getByText()` reconnaissait bien un chèque. Les dix remises de 2025 d'une structure,
 * en attente en banque, n'apparaissaient dans aucune pile de son cahier chèque.
 *
 * La lecture passe par `getAllForRegister()`, celle de l'écran du cahier.
 *
 * Lancement : dev/test package=cash file=CheckDepositSuggestion
 */
class CheckDepositSuggestionTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {

		return $this->once('method', function() {

			$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CHECK);

			$this->assertTrue($eMethod->notEmpty(), 'la structure '.static::STRUCTURE.' porte un mode « Chèque », que le décor lit sans le créer');

			return $eMethod;

		});

	}

	private function isSuggested(Register $eRegister, \bank\Cashflow $eCashflow): bool {

		$cSuggestion = SuggestionLib::getAllForRegister($eRegister, CashLib::getInitialByRegister($eRegister)['date'])[Cash::BANK_CASHFLOW];

		return $cSuggestion->find(fn($eSuggestion) => $eSuggestion['reference'] === $eCashflow['id'])->notEmpty();

	}

	public function testDepositFollowedByThePlaceIsSuggested(): void {

		$eRegister = $this->createRegisterOpen();

		$eCashflowPlace = $this->createCashflow(\bank\Cashflow::CREDIT, 125.80, 'Rem 3 chq borne ploemeur');
		$eCashflowEnd = $this->createCashflow(\bank\Cashflow::CREDIT, 74.20, 'REM CHQ');
		$eCashflowTransfer = $this->createCashflow(\bank\Cashflow::CREDIT, 310.00, 'Vir sepa client');

		$this->assertTrue($this->isSuggested($eRegister, $eCashflowPlace), 'une remise suivie du lieu est proposée');
		$this->assertTrue($this->isSuggested($eRegister, $eCashflowEnd), 'une remise dont le libellé finit par chq l\'était déjà, et le reste');
		$this->assertFalse($this->isSuggested($eRegister, $eCashflowTransfer), 'le contrôle du contrôle : un virement n\'est pas une remise de chèques');

	}

}
?>
