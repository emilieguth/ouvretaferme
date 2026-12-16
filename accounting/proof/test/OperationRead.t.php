<?php
namespace proof;

/**
 * Ce que la fiche d'une écriture prépare pour les gestes de justificatif de sa roue (demande
 * du 2026-10-15) : la ligne porteuse du groupe, celle que le livre journal lit pour ces gestes (FE-2),
 * avec l'état du groupe qui choisit le geste (FE-3).
 *
 * Lancement : dev/test package=proof file=OperationRead
 */
class OperationReadTest extends ProofFixtureTest {

	public function testTheSheetReadsTheBearerOfAGroupWrittenByHand(): void {

		$hash = $this->createGroup(48.0, 'FE-2 groupe saisi à la main');

		$this->connectAuthor();

		$eOperationBearer = $this->open($hash, \account\AccountSetting::BANK_ACCOUNT_CLASS);

		$this->assertTrue($eOperationBearer->notEmpty(), 'la fiche ouverte sur la ligne de banque lit la ligne porteuse du groupe');
		$this->assertEquals(\account\AccountLabelLib::pad(self::ACCOUNT_SALARY), $eOperationBearer['accountLabel'], 'la porteuse est la charge que le justificatif documente');
		$this->assertTrue($eOperationBearer['isAttachable'], 'un groupe saisi à la main se justifie sur lui-même');
		$this->assertTrue($eOperationBearer['cProofOperation']->empty(), 'rien de rattaché : le geste rattache');

		$this->assertTrue($this->attachOperation($this->depositOk(), $hash)->ok(), 'contrôle du décor : un justificatif rattaché au groupe');

		$eOperationBearer = $this->open($hash, self::ACCOUNT_SALARY);

		$this->assertEquals(1, $eOperationBearer['cProofOperation']->count(), 'un justificatif rattaché : le geste en ajoute un (FE-3)');

	}

	public function testAGroupFromACashflowIsJustifiedOnIt(): void {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -36.0, 'FE-3 opération source', '2026-10-02');
		$hash = $this->createGroup(36.0, 'FE-3 groupe issu d\'une opération');
		$this->linkCashflow($eCashflow, $hash);

		$this->connectAuthor();

		$eOperationBearer = $this->open($hash, self::ACCOUNT_SALARY);

		$this->assertFalse($eOperationBearer['isAttachable'], 'un groupe issu d\'une opération bancaire ne se justifie pas sur lui-même');
		$this->assertEquals([$eCashflow['id']], $eOperationBearer['cCashflowSource']->getIds(), 'il se justifie sur l\'opération dont il est issu');

	}

	/**
	 * Le groupe du décor, avec le compte de chaque ligne, que la fiche lit pour offrir la trame.
	 */
	private function createGroup(float $amount, string $description): string {

		$hash = $this->createOperationGroup($amount, $description);

		foreach([self::ACCOUNT_SALARY, \account\AccountSetting::BANK_ACCOUNT_CLASS] as $class) {

			// Par le modèle : le décor écrit ses lignes sans OperationLib (createOperationGroup()), le compte suit.
			\journal\Operation::model()
				->whereHash($hash)
				->whereAccountLabel(\account\AccountLabelLib::pad($class))
				->update(['accountNumber' => $class]);

		}

		return $hash;

	}

	private function open(string $hash, string $class): \journal\Operation {

		$eOperation = \journal\Operation::model()
			->select('id')
			->whereHash($hash)
			->whereAccountLabel(\account\AccountLabelLib::pad($class))
			->get();

		$action = $this->runPage('/journal/operation/', 'GET', ['id' => (string)$eOperation['id']]);

		$this->assertTrue($action instanceof \ViewAction, 'la fiche s\'ouvre');

		$data = \Closure::bind(fn() => $this->data, $action, \ViewAction::class)();

		return $data->e['eOperationBearer'];

	}

}
?>
