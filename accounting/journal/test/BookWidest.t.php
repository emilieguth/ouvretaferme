<?php
namespace journal;

/**
 * Le grand livre pose chaque compte en grilles de `BookLib::CHUNK` écritures au plus (`BookLib::chunk()`),
 * mises en page à l'approche de l'écran, et chaque grille règle ses colonnes sur les valeurs les plus larges
 * du livre (`BookLib::getWidest()`, `BookUi::getBookBody()`). Une valeur plus large que celles retenues ferait
 * sortir sa grille de l'alignement des autres.
 *
 * Lancement : dev/test package=journal file=BookWidest
 */
class BookWidestTest extends \Test {

	public function testAmountsByDigitsThenSign(): void {

		$widest = BookLib::getWidest($this->book([
			'40100000' => [
				$this->operation('A1', 999.99, NULL, -999.99),
				$this->operation('A22', NULL, 1000.00, 1000.00),
			],
			'51200000' => [
				$this->operation('B1', 12.50, NULL, -1000.01),
			],
		]), FALSE);

		$this->assertEquals(999.99, $widest['operations'][0]['debit'], 'le seul débit');
		$this->assertEquals(1000.00, $widest['operations'][0]['credit'], 'le seul crédit');
		$this->assertEquals(-1000.01, $widest['operations'][0]['balance'], 'à chiffres égaux, le solde négatif est plus large');
		$this->assertEquals([999.99, NULL], array_column($widest['operations'], 'debit'), 'la seconde écriture montre au téléphone le crédit en négatif');
		$this->assertEquals('A22', $widest['operations'][0]['document'], 'la pièce la plus longue');

	}

	public function testBookBalanceCountsInTotals(): void {

		$book = $this->book([
			'40100000' => [
				$this->operation('A1', 10.00, NULL, 10.00),
			],
		]);
		$book['balance'] = -123456.78;

		$widest = BookLib::getWidest($book, FALSE);

		$this->assertEquals(123456.78, $widest['debit'], 'le solde du livre s\'écrit dans la colonne du débit');
		$this->assertEquals(-123456.78, $widest['balance'], 'et dans celle du solde');

	}

	public function testDocumentsAndLetterings(): void {

		$operations = [];

		foreach(['A', 'BB', 'CCC', 'DDDD', 'EEEEE', 'FFFFFF', 'GGGGGGG'] as $document) {
			$operations[] = $this->operation($document, 1.00, NULL, 1.00);
		}

		$this->assertEquals(['GGGGGGG', 'FFFFFF', 'EEEEE', 'DDDD', 'CCC'], BookLib::getWidest($this->book(['40100000' => $operations]), FALSE)['documents'], 'les cinq pièces les plus longues, de la plus longue à la plus courte');
		$this->assertEquals([], BookLib::getWidest($this->book(['40100000' => $operations]), FALSE)['operationsLettering'], 'sans colonne « Lettre », pas de lettre');

		$lettered = [
			$this->operation('A', 1.00, NULL, 1.00, ['group' => NULL, 'isLate' => FALSE]),
			$this->operation('A', 1.00, NULL, 1.00, ['group' => ['lettering' => 'AB'], 'isLate' => FALSE]),
			$this->operation('A', 1.00, NULL, 1.00, ['group' => ['lettering' => 'AC'], 'isLate' => TRUE]),
		];

		$widest = BookLib::getWidest($this->book(['41100000' => $lettered]), TRUE);

		$this->assertEquals([['lettering' => 'AC'], ['lettering' => 'AB']], array_column(array_column($widest['operationsLettering'], 'lettering'), 'group'), 'l\'étoile d\'une lettre en retard compte dans sa largeur, une écriture sans lettre n\'en a pas');

	}

	public function testChunks(): void {

		$this->assertEquals(100, BookLib::CHUNK, 'les tranches ci-dessous sont comptées pour 100 écritures');

		foreach([
			0 => [],
			1 => [1],
			100 => [100],
			101 => [100, 1],
			250 => [100, 100, 50],
		] as $count => $expected) {

			$operations = [];

			for($position = 1; $position <= $count; $position++) {
				$operations[] = ['id' => $position] + $this->operation('A'.$position, 1.00, NULL, (float)$position);
			}

			$chunks = BookLib::chunk($operations);

			$this->assertEquals($expected, array_map(count(...), $chunks), $count.' écritures : la taille de chaque tranche');
			$this->assertEquals(array_keys($expected), array_keys($chunks), $count.' écritures : les tranches se suivent à partir de 0, la première porte l\'intertitre');
			$this->assertEquals(array_column($operations, 'id'), array_column(array_merge(...$chunks), 'id'), $count.' écritures : toutes, une seule fois, dans leur ordre');

		}

	}

	/**
	 * Un livre sous le seuil se met en page et se peint en entier : sans confinement, ni blanc après un saut
	 * de la barre de défilement, ni page qui grandit au défilement. Un exercice de 2 356 écritures, celui
	 * d'une structure qui l'a signalé le 2026-12-07, reste sous le seuil.
	 */
	public function testConfinedFromThreshold(): void {

		foreach([
			2356 => FALSE,
			BookLib::CONFINED - 1 => FALSE,
			BookLib::CONFINED => TRUE,
		] as $count => $expected) {

			$operations = [];

			for($position = 1; $position <= $count; $position++) {
				$operations[] = $this->operation('A', 1.00, NULL, (float)$position);
			}

			// Deux comptes : le seuil compte les écritures du livre, pas celles d'un compte.
			$half = intdiv($count, 2);
			$book = $this->book(['40100000' => array_slice($operations, 0, $half), '51200000' => array_slice($operations, $half)]);

			$this->assertEquals($expected, BookLib::prepareChunks($book)['confined'], $count.' écritures');

		}

	}

	private function book(array $accounts): array {

		$book = ['accounts' => [], 'debit' => 0.0, 'credit' => 0.0, 'balance' => 0.0];

		foreach($accounts as $account => $operations) {

			$debit = array_sum(array_column($operations, 'debit'));
			$credit = array_sum(array_column($operations, 'credit'));

			$book['accounts'][] = [
				'class' => (string)$account,
				'account' => (string)$account,
				'label' => NULL,
				'debit' => $debit,
				'credit' => $credit,
				'balance' => $debit - $credit,
				'operations' => $operations,
			];

		}

		return $book;

	}

	private function operation(string $document, ?float $debit, ?float $credit, float $balance, ?array $lettering = NULL): array {

		$operation = [
			'id' => 1,
			'date' => '2026-01-01',
			'document' => $document,
			'description' => '',
			'thirdParty' => NULL,
			'thirdPartyName' => NULL,
			'debit' => $debit,
			'credit' => $credit,
			'balance' => $balance,
		];

		if($lettering !== NULL) {
			$operation['accountLabel'] = '41100000';
			$operation['lettering'] = $lettering;
		}

		return $operation;

	}

}
?>
