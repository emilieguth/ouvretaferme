<?php
namespace bank;

/**
 * Supprimer un compte bancaire ou un import emporte les suggestions de rapprochement de leurs
 * mouvements.
 *
 * Ce qui se joue n'est pas de l'hygiène de base : une suggestion privée de son mouvement reste
 * sélectionnée par la page de rapprochement, alors que la propriété déléguée `cashflow` n'y est plus
 * hydratée que par son id. La première autre colonne lue lève une ElementException et la page entière
 * tombe. Vu en production le 2026-09-02 sur /preaccounting/reconciliate, avec
 * « Property type of Element bank\Cashflow is not set ».
 *
 * Chaque test pose son propre décor (compte, import, mouvement, suggestion) et vérifie d'abord que la
 * suggestion est bien là : sans quoi l'assertion finale passerait au vert sur un décor absent.
 *
 * Lancement : dev/test package=bank file=CashflowDeleteSuggestion
 */
class CashflowDeleteSuggestionTest extends \account\AccountingTest {

	private \bank\BankAccount $eBankAccount;
	private \bank\Import $eImport;
	private \bank\Cashflow $eCashflow;

	public function setUp(): void {

		parent::setUp();

		$this->eBankAccount = new \bank\BankAccount([
			'description' => 'Compte de test suppression '.uniqid(),
			'accountNumber' => '512',
			'status' => \bank\BankAccount::ACTIVE,
		]);

		\bank\BankAccount::model()->insert($this->eBankAccount);

		$this->eImport = new \bank\Import([
			'filename' => 'test-suppression.ofx',
			'startDate' => '2026-01-01 00:00:00',
			'endDate' => '2026-01-31 00:00:00',
			'status' => \bank\Import::FULL,
			'account' => $this->eBankAccount,
		]);

		\bank\Import::model()->insert($this->eImport);

		$this->eCashflow = new \bank\Cashflow([
			'date' => '2026-01-15',
			'type' => \bank\Cashflow::DEBIT,
			'amount' => -25.00,
			'memo' => 'Mouvement de test suppression',
			'import' => $this->eImport,
			'account' => $this->eBankAccount,
			'status' => \bank\Cashflow::WAITING,
		]);

		\bank\Cashflow::model()->insert($this->eCashflow);

		$reason = new \Set();
		$reason->value(\preaccounting\Suggestion::AMOUNT, TRUE);

		$eSuggestion = new \preaccounting\Suggestion([
			'cashflow' => $this->eCashflow,
			'status' => \preaccounting\Suggestion::WAITING,
			'reason' => $reason,
			'confidence' => 3,
			'source' => \preaccounting\Suggestion::INVOICE,
			'weight' => 1,
		]);

		\preaccounting\Suggestion::model()->insert($eSuggestion);

	}

	private function countSuggestions(): int {

		return \preaccounting\Suggestion::model()
			->whereCashflow($this->eCashflow)
			->count();

	}

	public function testDeleteBankAccountDeletesSuggestions(): void {

		$this->assertEquals(1, $this->countSuggestions(), 'décor posé : la suggestion existe avant la suppression');

		\bank\BankAccountLib::delete($this->eBankAccount);

		$this->assertEquals(0, \bank\Cashflow::model()->whereId($this->eCashflow)->count(), 'le mouvement est supprimé avec son compte');
		$this->assertEquals(0, $this->countSuggestions(), 'et la suggestion part avec lui');

	}

	/**
	 * Le mécanisme du plantage, à l'endroit exact où la production l'a vu : un mouvement absent de sa
	 * table laisse un élément délégué qui ne porte que son id, jamais vide, et dont toute autre
	 * colonne manque. C'est ce que la page de rapprochement lit sans le savoir.
	 */
	public function testOrphanSuggestionKeepsIdOnly(): void {

		\bank\Cashflow::model()->whereId($this->eCashflow)->delete();

		$ccSuggestion = \preaccounting\SuggestionLib::getAllWaitingGroupByCashflow();

		$this->assertTrue($ccSuggestion->offsetExists($this->eCashflow['id']), 'la suggestion orpheline reste sélectionnée');

		$eCashflowOrphan = $ccSuggestion[$this->eCashflow['id']]->first()['cashflow'];

		$this->assertTrue($eCashflowOrphan->notEmpty(), 'son mouvement passe pour renseigné');
		$this->assertFalse($eCashflowOrphan->offsetExists('type'), 'alors qu\'il ne porte plus que son id');

		\preaccounting\SuggestionLib::deleteByCashflow(new \Collection([$this->eCashflow]));

		$this->assertFalse(
			\preaccounting\SuggestionLib::getAllWaitingGroupByCashflow()->offsetExists($this->eCashflow['id']),
			'nettoyée, elle disparaît de la page'
		);

	}

	public function testDeleteImportDeletesSuggestions(): void {

		$this->assertEquals(1, $this->countSuggestions(), 'décor posé : la suggestion existe avant la suppression');

		\bank\ImportLib::delete($this->eImport);

		$this->assertEquals(0, \bank\Cashflow::model()->whereId($this->eCashflow)->count(), 'le mouvement est supprimé avec son import');
		$this->assertEquals(0, $this->countSuggestions(), 'et la suggestion part avec lui');

	}

}
?>
