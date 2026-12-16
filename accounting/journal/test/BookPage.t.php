<?php
namespace journal;

/**
 * Le grand livre se lit par pages de comptes entiers (`BookLib::paginate()`) : une page prend des comptes tant
 * qu'elle ne dépasse pas `BookLib::MAX_BY_PAGE` écritures, et un compte plus long occupe seul la sienne. Le solde
 * du livre, calculé sur tous les comptes, ferme la dernière page.
 *
 * Lancement : dev/test package=journal file=BookPage
 */
class BookPageTest extends \Test {

	public function testAccountNeverCut(): void {

		$book = $this->book(['40100000' => 300, '41100000' => 150, '51200000' => 100, '60100000' => 499, '70100000' => 1]);

		$this->assertEquals([['40100000', '41100000'], ['51200000'], ['60100000', '70100000']], $this->pages($book), 'des comptes entiers, au plus 500 écritures par page');

	}

	public function testLimit(): void {

		$this->assertEquals([['40100000', '41100000']], $this->pages($this->book(['40100000' => 499, '41100000' => 1])), '500 écritures tiennent sur une page');
		$this->assertEquals([['40100000'], ['41100000']], $this->pages($this->book(['40100000' => 500, '41100000' => 1])), 'la 501e ouvre la page suivante');

	}

	public function testLargeAccountAlone(): void {

		$this->assertEquals([['40100000'], ['41100000', '51200000']], $this->pages($this->book(['40100000' => 1361, '41100000' => 2, '51200000' => 3])), 'en première position');
		$this->assertEquals([['40100000'], ['41100000'], ['51200000']], $this->pages($this->book(['40100000' => 2, '41100000' => 542, '51200000' => 3])), 'au milieu');
		$this->assertEquals([['40100000', '41100000'], ['51200000']], $this->pages($this->book(['40100000' => 2, '41100000' => 3, '51200000' => 509])), 'en dernière position');

	}

	public function testPageBounds(): void {

		$book = $this->book(['40100000' => 400, '41100000' => 400, '51200000' => 400]);

		$this->assertEquals(0, BookLib::paginate($book, -1)['page'], 'une page négative ramène à la première');
		$this->assertEquals(2, BookLib::paginate($book, 12)['page'], 'une page au-delà ramène à la dernière');
		$this->assertEquals(['51200000'], array_column(BookLib::paginate($book, 12)['accounts'], 'account'), 'et en montre les comptes');

		$empty = BookLib::paginate($this->book([]), 0);

		$this->assertEquals([0, 1, []], [$empty['page'], $empty['nPage'], $empty['accounts']], 'un livre vide a une page vide');

	}

	public function testBookTotalsOnEveryPage(): void {

		$book = $this->book(['40100000' => 400, '41100000' => 400, '51200000' => 400]);

		foreach([0, 1, 2] as $page) {

			$bookPage = BookLib::paginate($book, $page);

			$this->assertEquals([$book['debit'], $book['credit'], $book['balance']], [$bookPage['debit'], $bookPage['credit'], $bookPage['balance']], 'page '.$page.' : les totaux du livre entier');
			$this->assertEquals($page === 2, $bookPage['hasBalance'], 'page '.$page.' : le solde du livre ferme la dernière page seulement');

		}

		$book['hasBalance'] = FALSE;

		$this->assertFalse(BookLib::paginate($book, 2)['hasBalance'], 'un livre que filtre un compte n\'a pas de solde, même sur sa dernière page');

	}

	public function testPagesCoverBook(): void {

		$counts = ['10100000' => 2, '40100000' => 120, '41100000' => 380, '44571000' => 542, '51210000' => 509, '53000000' => 184, '62700000' => 149, '70100000' => 139, '70110000' => 245];
		$book = $this->book($counts);

		$this->assertEquals(array_map(strval(...), array_keys($counts)), array_merge(...$this->pages($book)), 'les pages redonnent tous les comptes, dans l\'ordre');

	}

	public function testConfinedOnLargePageOnly(): void {

		$book = $this->book(['40100000' => 3, '41100000' => BookLib::CONFINED, '51200000' => 4]);

		$this->assertFalse(BookLib::prepareChunks(BookLib::paginate($book, 0))['confined'], 'la page voisine ne se confine pas');
		$this->assertTrue(BookLib::prepareChunks(BookLib::paginate($book, 1))['confined'], 'la page du compte de 3 000 écritures se confine');
		$this->assertFalse(BookLib::prepareChunks(BookLib::paginate($book, 2))['confined'], 'la page suivante non plus');

	}

	private function pages(array $book): array {

		$nPage = BookLib::paginate($book, 0)['nPage'];

		$pages = [];

		for($page = 0; $page < $nPage; $page++) {
			$pages[] = array_column(BookLib::paginate($book, $page)['accounts'], 'account');
		}

		return $pages;

	}

	/**
	 * Un livre dont chaque compte porte le nombre d'écritures donné, chacune de 1 € au débit.
	 */
	private function book(array $counts): array {

		$book = ['accounts' => [], 'debit' => 0.0, 'credit' => 0.0, 'balance' => 0.0, 'hasBalance' => TRUE];

		foreach($counts as $account => $count) {

			$book['accounts'][] = [
				'class' => (string)$account,
				'account' => (string)$account,
				'label' => NULL,
				'debit' => (float)$count,
				'credit' => 0.0,
				'balance' => (float)$count,
				'operations' => array_fill(0, $count, ['debit' => 1.0, 'credit' => NULL]),
			];

			$book['debit'] += $count;
			$book['balance'] += $count;

		}

		return $book;

	}

}
?>
