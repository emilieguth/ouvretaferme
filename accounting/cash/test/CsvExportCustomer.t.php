<?php
namespace cash;

/**
 * L'export du cahier de caisse nomme le client de chaque opération qui en porte un.
 *
 * Le contrat tient en une correspondance : `CsvUi::getExportHeader()` donne les colonnes,
 * `CsvLib::getExport()` donne les cellules, et rien dans le code ne rappelle à celui qui ajoute une
 * colonne d'un côté de l'ajouter de l'autre. Le décalage ne lève pas : `fputcsv()` écrit ce qu'on lui
 * donne, le tableur ouvre le fichier, et chaque valeur se lit sous le mauvais titre.
 *
 * Les positions ne sont pas écrites ici : elles se lisent dans l'en-tête, pour que déplacer une colonne
 * reste libre et ne fasse pas rougir ce fichier.
 */
class CsvExportCustomerTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {

		return $this->once('method', function() {

			$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH);

			$this->assertTrue($eMethod->notEmpty(), 'la structure '.static::STRUCTURE.' porte un mode « Espèces », que le décor lit sans le créer');

			return $eMethod;

		});

	}

	public function testExportNamesCustomer(): void {

		$date = CashUi::getFirstDate();
		$eRegister = $this->createRegisterOpen(100.0);
		$eCustomer = $this->getCustomer();
		$eSale = $this->createSale(50.0, $date, withPayment: FALSE);

		CashLib::create(new Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => Cash::CREDIT,
			'source' => Cash::SELL_SALE,
			'amountIncludingVat' => 50.0,
			'amountExcludingVat' => 47.39,
			'hasVat' => TRUE,
			'vat' => 2.61,
			'vatRate' => 5.5,
			'sale' => $eSale,
			'customer' => $eCustomer,
		]));

		CashLib::create(new Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => Cash::DEBIT,
			'source' => Cash::BUY_MANUAL,
			'amountIncludingVat' => 20.0,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]));

		// L'export ne rend que les opérations validées : une saisie naît au brouillard
		// (`CashLib::createTransaction()`), et c'est la clôture qui la fige.
		CashLib::validateUntilDate($eRegister, $date);

		$export = CsvLib::getExport($date, $date, FALSE);

		$header = array_shift($export);
		$name = array_search(s("Client"), $header);
		$number = array_search(s("Numéro de client"), $header);

		$this->assertTrue($name !== FALSE and $number !== FALSE, 'l\'en-tête porte les deux colonnes du client');

		foreach($export as $index => $line) {
			$this->assertEquals(count($header), count($line), 'la ligne '.$index.' a autant de cellules que l\'en-tête en a de titres');
		}

		$linesNamed = array_values(array_filter($export, fn($line) => $line[$name] !== NULL));
		$linesAnonymous = array_values(array_filter($export, fn($line) => $line[$name] === NULL));

		$this->assertEquals(1, count($linesNamed), 'une seule des deux opérations du cahier nomme un client');
		$this->assertEquals($eCustomer['name'], $linesNamed[0][$name], 'et c\'est le client de la vente');
		$this->assertEquals($eCustomer['number'], $linesNamed[0][$number], 'suivi de son numéro');

		$this->assertEquals(2, count($linesAnonymous), 'les deux autres, le solde initial et l\'achat, ne nomment personne');

		foreach($linesAnonymous as $index => $line) {
			$this->assertEquals(NULL, $line[$number], 'et la ligne anonyme '.$index.' ne porte pas davantage de numéro');
		}

	}

}
?>
