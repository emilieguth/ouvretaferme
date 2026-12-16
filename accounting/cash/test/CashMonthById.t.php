<?php
namespace cash;

/**
 * Le mois sur lequel s'ouvre le cahier quand l'adresse désigne une ligne par `id`
 * (`CashLib::getMonthById()`, lu par `cash/page/index.p.php`) : les liens d'une facture, d'un règlement
 * ou d'une écriture mènent au cahier sans connaître la date de la ligne, et la page ouvrait jusqu'ici son
 * mois d'entrée, le plus ancien mois qui garde un brouillon.
 *
 * Seule une ligne de ce cahier change le mois. Une ligne d'une autre structure vit dans une autre base,
 * que la lecture n'ouvre pas : son numéro est ici inconnu, ou bien celui d'une ligne de la structure
 * connectée, et alors borné par le cahier. Les deux cas se posent.
 *
 * Lancement : dev/test package=cash file=CashMonthById
 */
class CashMonthByIdTest extends RegisterFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	/**
	 * Un brouillon de janvier d'il y a cinq ans fixe le mois d'entrée, le plus ancien qui en garde un : une
	 * ligne du jour est donc d'un autre mois que celui où la page s'ouvre sans `id`.
	 */
	public function testALineOfAnotherMonthOpensItsMonth(): void {

		$eRegister = $this->createRegisterOpen(100.0);
		$eCashOld = $this->createCash($eRegister, CashUi::getFirstDate());
		$eCash = $this->createCash($eRegister, \Clock::date());

		$monthEntry = CashLib::getEntryMonth($eRegister, CashLib::getMonthsByRegister($eRegister));

		if($this->assertDecorPresent($monthEntry !== \Clock::month(), 'le mois d\'entrée du cahier n\'est pas le mois de la ligne') === FALSE) {
			return;
		}

		$this->assertEquals(\Clock::month(), CashLib::getMonthById($eRegister, $eCash['id']), 'la ligne désignée ouvre son mois, pas le mois d\'entrée');
		$this->assertEquals($monthEntry, CashLib::getMonthById($eRegister, $eCashOld['id']), 'le brouillon ancien ouvre le sien');

	}

	public function testALineOfAnotherRegisterChangesNothing(): void {

		$eRegister = $this->createRegisterOpen(100.0);
		$eRegisterOther = $this->createRegisterOpen(50.0, $this->createMethod());
		$eCashOther = $this->createCash($eRegisterOther, \Clock::date());

		$this->assertEquals(NULL, CashLib::getMonthById($eRegister, $eCashOther['id']), 'la ligne d\'un autre cahier de la structure ne choisit pas le mois');

	}

	public function testAnUnknownOrDeletedLineChangesNothing(): void {

		$eRegister = $this->createRegisterOpen(100.0);
		$eCash = $this->createCash($eRegister, \Clock::date());

		$idMax = Cash::model()
			->select(['id'])
			->sort(['id' => SORT_DESC])
			->get()['id'];

		$this->assertEquals(NULL, CashLib::getMonthById($eRegister, $idMax + 1000), 'un numéro absent de la base de la structure, comme celui d\'une ligne d\'une autre structure, ne choisit pas le mois');
		$this->assertEquals(NULL, CashLib::getMonthById($eRegister, 0), 'un `id` illisible, que GET() rend à 0, non plus');

		CashLib::delete(CashLib::getById($eCash['id']));

		$this->assertEquals(NULL, CashLib::getMonthById($eRegister, $eCash['id']), 'une ligne supprimée non plus');

	}

	private function createCash(Register $eRegister, string $date): Cash {

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => Cash::CREDIT,
			'source' => Cash::SELL_MANUAL,
			'amountIncludingVat' => 12.0,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]);

		CashLib::create($eCash);

		return $eCash;

	}

}
