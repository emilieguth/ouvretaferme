<?php
namespace journal;

/**
 * Le lettrage au grand livre (lots A et B du chantier engagement, planche « lettrage au grand livre »
 * arbitrée le 06/10/2026).
 *
 * Ce que le fichier éprouve :
 *  - une lettre posée après la date d'arrêté laisse l'écriture non lettrée à cette date, et la marque
 *    d'une étoile ; arrêtée au jour de la lettre, l'écriture est lettrée sans étoile ;
 *  - une lettre partielle (minuscules) est son propre filtre, et compte parmi les non lettrées ;
 *  - le filtre de lettrage ne garde que les comptes de tiers 401, 404 et 411 ;
 *  - une écriture restée ouverte à la clôture reçoit, étoilée, la lettre de son à-nouveau lettré dans
 *    l'exercice suivant, par le compte, le tiers et la pièce ; sans pièce, rien ne la relie ;
 *  - les filtres de l'adresse ne retiennent que ce qui trie : en trésorerie, aucun filtre de lettrage.
 *
 * La tenue (engagement, trésorerie) est ce que la porte lit, et c'est elle qui est parcourue. Le livre
 * des recettes n'a pas de grand livre (`book.p.php` le ferme avant toute lecture), et
 * l'assujettissement ne touche pas une ligne de tiers, toujours TTC.
 *
 * Les comptes du décor sont propres au test (`411BOOK…`), pour ne compter aucune écriture de la
 * structure du décor.
 *
 * Lancement : dev/test package=journal file=Book
 */
class BookTest extends \bank\BankFixtureTest {

	const ACCOUNT_CUSTOMER = '411';

	const ACCOUNT_SALE = '706';

	const LABEL_CUSTOMER = '411BOOK1';
	const LABEL_SALE = '70600000';

	public function testLetterAfterTheStopDateIsStarred(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eThirdParty = $this->getThirdParty();
		$date = $this->getSituationDate();

		$eOperationInvoice = $this->createLine(Operation::DEBIT, 100.00, $eThirdParty, $this->getDateBefore(30));
		$eOperationPayment = $this->createLine(Operation::CREDIT, 100.00, $eThirdParty, $this->getDateBefore(10));
		$eOperationOpen = $this->createLine(Operation::DEBIT, 40.00, $eThirdParty, $this->getDateBefore(5));

		$this->assertEquals(1, count(LetteringLib::letterSettled($this->getFinancialYear(), [$eOperationInvoice['hash'], $eOperationPayment['hash']])), 'la créance et son règlement se lettrent');

		$lettering = OperationLib::getById($eOperationInvoice['id'])['lettering'];
		$ids = [$eOperationInvoice['id'], $eOperationPayment['id']];

		// La lettre est datée du règlement, dix jours avant la situation : un arrêté entre les deux
		// la verrait déjà. Elle est repoussée au jour de la situation, pour qu'un arrêté de la veille
		// soit antérieur à elle. Pas de build() : letteredAt n'est d'aucun formulaire, le lettrage
		// la pose à l'heure de l'horloge, et le cas veut une autre date que celle-là.
		Operation::model()
			->whereId('IN', $ids)
			->update(['letteredAt' => $date]);

		$cOperation = $this->getBook(NULL, $date);

		$this->assertEquals(3, $cOperation->count(), 'arrêté au jour de la lettre, le grand livre porte les trois écritures');
		$this->assertEquals(
			[BookLib::LETTERED, BookLib::LETTERED, BookLib::UNLETTERED],
			$this->getStates($cOperation),
			'la créance et son règlement sont lettrés, l\'écriture ouverte ne l\'est pas'
		);
		$this->assertEquals([FALSE, FALSE, FALSE], $this->getLates($cOperation), 'et rien n\'est étoilé');
		$this->assertEquals([$lettering, $lettering, NULL], $this->getLetters($cOperation), 'les deux lettrées portent leur lettre');

		$before = $this->getDateBefore(1);
		$cOperationBefore = $this->getBook(NULL, $before);

		$this->assertEquals(
			[BookLib::UNLETTERED, BookLib::UNLETTERED, BookLib::UNLETTERED],
			$this->getStates($cOperationBefore),
			'arrêté la veille de la lettre, les trois écritures sont non lettrées'
		);
		$this->assertEquals([TRUE, TRUE, FALSE], $this->getLates($cOperationBefore), 'les deux lettrées après la date portent l\'étoile');
		$this->assertEquals([$lettering, $lettering, NULL], $this->getLetters($cOperationBefore), 'et gardent leur lettre');
		$this->assertTrue(BookLib::hasLate($cOperationBefore), 'le PDF écrit sa note');
		$this->assertFalse(BookLib::hasLate($cOperation), 'et ne l\'écrit pas sans étoile');
		$this->assertTrue(BookLib::hasLetter($cOperation), 'la colonne « Lettre » s\'affiche quand une ligne porte une lettre');
		$this->assertFalse(BookLib::hasLetter($this->getBook(BookLib::UNLETTERED, $date)), 'et pas quand aucune n\'en porte');

		$this->assertEquals($ids, $this->getBook(BookLib::LETTERED, $date)->getIds(), 'le filtre « lettrées » garde la créance et son règlement');
		$this->assertEquals([$eOperationOpen['id']], $this->getBook(BookLib::UNLETTERED, $date)->getIds(), 'le filtre « non lettrées » garde l\'écriture ouverte');
		$this->assertEquals([], $this->getBook(BookLib::LETTERED, $before)->getIds(), 'la veille de la lettre, rien n\'est lettré');
		$this->assertEquals(array_merge($ids, [$eOperationOpen['id']]), $this->getBook(BookLib::UNLETTERED, $before)->getIds(), 'tout est non lettré');

		$this->assertEquals(2, $this->getBook(NULL, $this->getDateBefore(6))->count(), 'l\'arrêté laisse dehors les écritures d\'après lui');

	}

	public function testPartialLetterIsItsOwnFilter(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eThirdParty = $this->getThirdParty();
		$date = $this->getSituationDate();

		$eOperationInvoice = $this->createLine(Operation::DEBIT, 640.00, $eThirdParty, $this->getDateBefore(40));
		$eOperationDeposit = $this->createLine(Operation::CREDIT, 200.00, $eThirdParty, $this->getDateBefore(20));
		$eOperationOpen = $this->createLine(Operation::DEBIT, 80.00, $eThirdParty, $this->getDateBefore(5));

		$ids = [$eOperationInvoice['id'], $eOperationDeposit['id']];

		$lettering = LetteringLib::letter(
			$this->getFinancialYear(),
			ThirdPartyBalanceLib::getOpenOperations($this->getFinancialYear(), $this->getRow($eThirdParty), $ids),
			$ids
		);

		$this->assertTrue(LetteringLib::isPartial($lettering), 'l\'écart se lettre en minuscules : '.$lettering);

		$cOperation = $this->getBook(NULL, $date);

		$this->assertEquals([BookLib::PARTIAL, BookLib::PARTIAL, BookLib::UNLETTERED], $this->getStates($cOperation), 'la facture et l\'acompte sont partiellement lettrés');
		$this->assertEquals([$lettering, $lettering, NULL], $this->getLetters($cOperation), 'sous la lettre partielle');
		$this->assertEquals([FALSE, FALSE, FALSE], $this->getLates($cOperation), 'une lettre partielle n\'a pas de date, donc pas d\'étoile');

		$this->assertEquals($ids, $this->getBook(BookLib::PARTIAL, $date)->getIds(), 'le filtre « partiellement lettrées » ne garde qu\'elles');
		$this->assertEquals(array_merge($ids, [$eOperationOpen['id']]), $this->getBook(BookLib::UNLETTERED, $date)->getIds(), 'le filtre « non lettrées » les compte aussi, avec l\'écriture ouverte');
		$this->assertEquals([], $this->getBook(BookLib::LETTERED, $date)->getIds(), 'aucune n\'est lettrée');

	}

	public function testLetteringFilterKeepsThirdPartyAccountsOnly(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$date = $this->getSituationDate();

		$this->createLine(Operation::DEBIT, 30.00, $this->getThirdParty(), $this->getDateBefore(8));
		$eOperationSale = $this->createLine(Operation::CREDIT, 30.00, $this->getThirdParty(), $this->getDateBefore(8));

		// Pas de build() : il accepterait ce compte, mais aucun geste du produit ne déplace une ligne
		// d'un compte de tiers vers un compte de produits. Le test veut une écriture hors tiers.
		Operation::model()
			->whereId($eOperationSale['id'])
			->update([
				'accountNumber' => self::ACCOUNT_SALE,
				'accountLabel' => self::LABEL_SALE,
			]);

		$search = fn(?string $lettering) => new \Search([
			'financialYear' => $this->getFinancialYear(),
			'lettering' => $lettering,
			'maxDate' => $date,
		]);

		$isThirdParty = fn(Operation $eOperation) => \account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES);

		$cOperationAll = BookLib::getOperations($search(NULL));
		$this->assertTrue($cOperationAll->find(fn(Operation $eOperation) => $isThirdParty($eOperation) === FALSE)->notEmpty(), 'sans filtre, le grand livre du décor porte des comptes qui ne sont pas de tiers');

		foreach(BookLib::getLetteringChoices() as $lettering) {

			$cOperation = BookLib::getOperations($search($lettering));

			$this->assertEquals(
				[],
				array_values(array_unique(array_map(fn(Operation $eOperation) => $eOperation['accountLabel'], iterator_to_array($cOperation->find(fn(Operation $eOperation) => $isThirdParty($eOperation) === FALSE), FALSE)))),
				'filtré sur « '.$lettering.' », il ne garde que les comptes 401, 404 et 411'
			);

		}

	}

	public function testOpeningLetteredInTheNextYearStarsTheClosingLine(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$eFinancialYearNext = \financialYear\FinancialYearLib::getNextFinancialYear($eFinancialYear);

		if($this->assertTrue($eFinancialYearNext->notEmpty() and $eFinancialYearNext->isAccrualEnabled(), 'le décor porte l\'exercice suivant, à l\'engagement') === FALSE) {
			return;
		}

		$eThirdParty = $this->getThirdParty();

		$eOperationInvoice = $this->createLine(Operation::DEBIT, 250.00, $eThirdParty, $this->getDateBefore(15));
		$eOperationUnrelated = $this->createLine(Operation::DEBIT, 70.00, $eThirdParty, $this->getDateBefore(12));

		$lettering = LetteringLib::getNext($eFinancialYearNext);
		$letteredAt = date('Y-m-d', strtotime($eFinancialYearNext['startDate'].' + 14 day'));

		$this->createOpening($eFinancialYearNext, $eOperationInvoice, $lettering, $letteredAt);

		$cOperation = $this->getBook(NULL, $eFinancialYear['endDate']);

		$this->assertEquals([$eOperationInvoice['id'], $eOperationUnrelated['id']], $cOperation->getIds(), 'arrêté à la clôture, le grand livre porte les deux écritures');
		$this->assertEquals([BookLib::UNLETTERED, BookLib::UNLETTERED], $this->getStates($cOperation), 'les deux sont non lettrées à la clôture');
		$this->assertEquals([TRUE, FALSE], $this->getLates($cOperation), 'celle dont l\'à-nouveau a été lettré porte l\'étoile');
		$this->assertEquals([$lettering, NULL], $this->getLetters($cOperation), 'et la lettre de son à-nouveau ; l\'autre, d\'une autre pièce, rien');

		$eOperation = $cOperation->first();

		$this->assertEquals($eFinancialYearNext['id'], $eOperation['bookLettering']['eFinancialYear']['id'], 'la lettre se lit dans l\'exercice suivant');
		$this->assertEquals($letteredAt, $eOperation['bookLettering']['group']['letteredAt'], 'à la date où l\'à-nouveau a été lettré');

		$this->assertEquals([$eOperationInvoice['id'], $eOperationUnrelated['id']], $this->getBook(BookLib::UNLETTERED, $eFinancialYear['endDate'])->getIds(), 'le filtre « non lettrées » les garde toutes deux');

		$letteringPartial = mb_strtolower(LetteringLib::getNext($eFinancialYear));

		// Pas de build() : une lettre partielle ne se pose que par le lettrage, que ce cas n'a pas à
		// rejouer. Il veut la lettre partielle de l'exercice regardé face à l'à-nouveau soldé.
		Operation::model()
			->whereId($eOperationInvoice['id'])
			->update(['lettering' => $letteringPartial]);

		$cOperationPartial = $this->getBook(NULL, $eFinancialYear['endDate']);

		$this->assertEquals([BookLib::PARTIAL, BookLib::UNLETTERED], $this->getStates($cOperationPartial), 'partiellement lettrée à la clôture, elle le reste même si son à-nouveau est soldé');
		$this->assertEquals([$letteringPartial, NULL], $this->getLetters($cOperationPartial), 'sous sa lettre partielle, pas celle de l\'à-nouveau');
		$this->assertEquals([FALSE, FALSE], $this->getLates($cOperationPartial), 'sans étoile');
		$this->assertEquals([$eOperationInvoice['id']], $this->getBook(BookLib::PARTIAL, $eFinancialYear['endDate'])->getIds(), 'le filtre « partiellement lettrées » la garde');

		Operation::model()
			->whereId($eOperationInvoice['id'])
			->update(['lettering' => NULL]);

		// Une pièce effacée ne relie plus l'écriture à son à-nouveau. Pas de build() : il refuserait
		// la pièce vide d'un formulaire, et c'est précisément une ligne sans pièce que le cas éprouve,
		// telle qu'un FEC repris en porte.
		Operation::model()
			->whereId($eOperationInvoice['id'])
			->update(['document' => NULL]);

		$this->assertEquals([FALSE, FALSE], $this->getLates($this->getBook(NULL, $eFinancialYear['endDate'])), 'sans pièce, plus rien ne la relie à son à-nouveau');

	}

	public function testFiltersKeepOnlyWhatSorts(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$eThirdParty = $this->getThirdParty();
		$inside = $this->getDateBefore(7);
		$outside = date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 1 day'));

		$this->assertEquals($eFinancialYear['endDate'], BookLib::getStopDate($eFinancialYear, NULL), 'sans date, l\'arrêté est la fin de l\'exercice');
		$this->assertEquals($inside, BookLib::getStopDate($eFinancialYear, $inside), 'une date de l\'exercice est retenue');
		$this->assertEquals($eFinancialYear['endDate'], BookLib::getStopDate($eFinancialYear, $outside), 'une date d\'avant l\'exercice ne l\'est pas');
		$this->assertEquals($eFinancialYear['endDate'], BookLib::getStopDate($eFinancialYear, 'hier'), 'ni un texte qui n\'est pas une date');

		foreach([\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH] as $accountingType) {

			$this->setAccountingType($accountingType);

			$isAccrual = ($accountingType === \financialYear\FinancialYear::ACCRUAL);

			$this->assertEquals([], BookLib::readFilters($eFinancialYear, '', new \thirdParty\ThirdParty(), NULL, $eFinancialYear['endDate']), $accountingType.' : un compte vide et la date par défaut ne sont pas des filtres');
			$this->assertEquals([], BookLib::readFilters($eFinancialYear, NULL, new \thirdParty\ThirdParty(), 'toutes', $outside), $accountingType.' : un lettrage inconnu et une date hors de l\'exercice non plus');

			$this->assertEquals(
				['accountLabel' => '411', 'thirdParty' => (string)$eThirdParty['id']] + ($isAccrual ? ['lettering' => BookLib::PARTIAL] : []) + ['date' => $inside],
				BookLib::readFilters($eFinancialYear, '411', $eThirdParty, BookLib::PARTIAL, $inside),
				$accountingType.' : le compte, le tiers et la date se retiennent, le lettrage à l\'engagement seulement'
			);

		}

	}

	private function requireDecor(): bool {

		// En première ligne, comme dans ThirdPartyBalance : requireAccount() mémoïse l'exercice du
		// jour par once(), et l'horloge doit être réglée avant qu'il ne soit lu.
		$cFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears();

		if($cFinancialYear->notEmpty()) {
			$this->setClock(date('Y-m-d', strtotime($cFinancialYear->last()['endDate'].' - 1 day')).' 10:00:00');
		}

		if(
			$this->requireAccount(self::ACCOUNT_CUSTOMER) === FALSE or
			$this->requireAccount(self::ACCOUNT_SALE) === FALSE or
			$this->assertTrue($this->getDateBefore(60) >= $this->getFinancialYear()['startDate'], 'l\'exercice du décor a commencé depuis plus de 60 jours') === FALSE
		) {
			return FALSE;
		}

		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);

		return $this->assertTrue($this->getFinancialYear()->isAccrualEnabled(), 'la porte de l\'engagement est ouverte sur l\'exercice du décor');

	}

	/** La tenue de l'exercice du décor, écrite en base pour la durée de la transaction : c'est ce que la porte lit. */
	private function setAccountingType(string $accountingType): void {

		$eFinancialYear = $this->getFinancialYear();

		// Pas de build() : la tenue ne change que par l'écran de l'exercice, dont les règles
		// d'ouverture ne sont pas ce que ce décor éprouve. En tableau : l'élément porte un id que
		// getUpdateCondition() ajouterait à la condition.
		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update(['accountingType' => $accountingType]);

		$eFinancialYear['accountingType'] = $accountingType;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function getRow(\thirdParty\ThirdParty $eThirdParty): array {
		return ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $this->getSituationDate(), FALSE)['thirdParty-'.$eThirdParty['id']];
	}

	/** Le grand livre du compte du décor, lu comme la page le lit. */
	private function getBook(?string $lettering, string $date): \Collection {

		return BookLib::getOperations(new \Search([
			'accountLabel' => self::LABEL_CUSTOMER,
			'financialYear' => $this->getFinancialYear(),
			'lettering' => $lettering,
			'maxDate' => $date,
		]));

	}

	private function getStates(\Collection $cOperation): array {
		return array_map(fn(Operation $eOperation) => $eOperation['bookLettering']['state'], iterator_to_array($cOperation, FALSE));
	}

	private function getLates(\Collection $cOperation): array {
		return array_map(fn(Operation $eOperation) => $eOperation['bookLettering']['isLate'], iterator_to_array($cOperation, FALSE));
	}

	private function getLetters(\Collection $cOperation): array {
		return array_map(fn(Operation $eOperation) => ($eOperation['bookLettering']['group'] === NULL) ? NULL : $eOperation['bookLettering']['group']['lettering'], iterator_to_array($cOperation, FALSE));
	}

	private function getSituationDate(): string {
		return ThirdPartyBalanceLib::getSituationDate($this->getFinancialYear(), NULL);
	}

	private function getDateBefore(int $days): string {
		return date('Y-m-d', strtotime($this->getSituationDate().' - '.$days.' day'));
	}

	private function createLine(string $type, float $amount, \thirdParty\ThirdParty $eThirdParty, string $date, \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): Operation {

		$eOperation = OperationLib::createFromValues([
			'financialYear' => ($eFinancialYear->empty() ? $this->getFinancialYear() : $eFinancialYear)['id'],
			'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => self::ACCOUNT_CUSTOMER,
			'accountLabel' => self::LABEL_CUSTOMER,
			'thirdParty' => $eThirdParty['id'],
			'date' => $date,
			'paymentDate' => NULL,
			'description' => 'TEST grand livre',
			'document' => 'TEST-BOOK-'.uniqid(),
			'amount' => $amount,
			'type' => $type,
			'vatRate' => 0,
		]);

		return OperationLib::getById($eOperation['id']);

	}

	/**
	 * L'à-nouveau d'une écriture restée ouverte, lettré dans l'exercice suivant : même compte, même
	 * tiers, même pièce, ce par quoi LetteringLib::getOpeningKey() les relie.
	 */
	private function createOpening(\financialYear\FinancialYear $eFinancialYearNext, Operation $eOperationClosing, string $lettering, string $letteredAt): void {

		$eOperation = $this->createLine($eOperationClosing['type'], $eOperationClosing['amount'], $eOperationClosing['thirdParty'], $eFinancialYearNext['startDate'], $eFinancialYearNext);

		// Pas de build() : ni isOpening ni une lettre ne se posent par un formulaire. Le premier est
		// l'œuvre de la clôture, la seconde du lettrage, que ce cas n'a pas à rejouer pour un à-nouveau.
		Operation::model()
			->whereId($eOperation['id'])
			->update([
				'document' => $eOperationClosing['document'],
				'isOpening' => TRUE,
				'lettering' => $lettering,
				'letteredAt' => $letteredAt,
			]);

	}

}
?>
