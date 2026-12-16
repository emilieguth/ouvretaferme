<?php
namespace journal;

/**
 * Le grand livre se termine par son solde, sauf quand un compte le filtre (`BookLib::hasBalance()`). La
 * page pose le compte à '' quand aucun ne filtre (`page/book.p.php`) : comparé à FALSE, il cachait le
 * solde sur tous les livres.
 *
 * Lancement : dev/test package=journal file=BookBalance
 */
class BookBalanceTest extends \Test {

	public function testBalanceWithoutAccountFilter(): void {

		$this->assertTrue(BookLib::hasBalance($this->search('')), 'sans compte filtré, le livre se termine par son solde');

	}

	public function testNoBalanceWithAccountFilter(): void {

		$this->assertFalse(BookLib::hasBalance($this->search('411')), 'un compte filtré n\'a pas de solde du livre');

	}

	private function search(string $accountLabel): \Search {

		// Les clés que pose la page du grand livre (`page/book.p.php`).
		return new \Search([
			'accountLabel' => $accountLabel,
			'financialYear' => new \financialYear\FinancialYear(['id' => 1]),
			'thirdParty' => new \thirdParty\ThirdParty(),
			'lettering' => NULL,
			'maxDate' => '2026-12-31',
		]);

	}

}
?>
