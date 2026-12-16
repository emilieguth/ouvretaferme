<?php
namespace cash;

/**
 * Ce que la validation d'une fin de mois emporte, que la carte du mois annonce avant le geste.
 *
 * Constaté le 26/11/2026 : sur un cahier en validation mensuelle, la carte « Valider jusqu'au <fin du mois> »
 * ne comptait, ne soldait et ne cherchait un passage en négatif que dans le brouillard du mois affiché, alors
 * que `validateUntilDate()` valide tout brouillon daté jusqu'à la date, mois antérieurs compris. Un cahier
 * de 100 € portant trois brouillons d'août annonçait sur octobre « solde arrêté à 100,00 € » et en arrêtait
 * 123,00 €. La carte lit désormais `getDraftByRegisterUntil()`, que la page prépare par `fillDraftUntilClose()`, et le message de succès
 * le compte que rend la validation.
 *
 * Les montants attendus sont posés à la main : 100 + 30 − 12 + 5 − 8 + 7, le dernier daté du jour même de la
 * clôture, que la validation emporte.
 *
 * Lancement : dev/test package=cash file=ClosingDraftBeforeMonth
 */
class ClosingDraftBeforeMonthTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	/** Les dates du décor, dans l'année d'ouverture du cahier : février et mars avant le mois validé, avril et son dernier jour. */
	private function getDates(): array {

		$year = mb_substr(CashUi::getFirstDate(), 0, 4);

		return [
			'february' => $year.'-02-10',
			'februaryLate' => $year.'-02-20',
			'march' => $year.'-03-15',
			'april' => $year.'-04-10',
			'close' => $year.'-04-30',
			'may' => $year.'-05-03',
		];

	}

	private function createDecor(float $balance): Register {

		$dates = $this->getDates();
		$eRegister = $this->createRegisterOpen($balance);

		$this->createCash($eRegister, $dates['february'], Cash::CREDIT, 30.0);
		$this->createCash($eRegister, $dates['februaryLate'], Cash::DEBIT, 12.0);
		$this->createCash($eRegister, $dates['march'], Cash::CREDIT, 5.0);
		$this->createCash($eRegister, $dates['april'], Cash::DEBIT, 8.0);
		$this->createCash($eRegister, $dates['close'], Cash::CREDIT, 7.0);
		$this->createCash($eRegister, $dates['may'], Cash::CREDIT, 50.0);

		return RegisterLib::getById($eRegister['id']);

	}

	public function testDraftUntilSpansEarlierMonths(): void {

		$dates = $this->getDates();
		$eRegister = $this->createDecor(100.0);

		$this->assertEquals(100.0, (float)$eRegister['balance'], 'le cahier part de son solde validé');

		$cCashDraft = CashLib::getDraftByRegisterUntil($eRegister, $dates['close']);

		$this->assertEquals(5, $cCashDraft->count(), 'les cinq brouillons datés jusqu\'à la fin d\'avril, celui du jour même, février et mars compris, sans celui de mai');
		$this->assertEquals($dates['close'], $cCashDraft->first()['date'], 'du plus récent au plus ancien, comme l\'écran, le brouillon du jour de la clôture en tête');
		$this->assertEquals(122.0, $cCashDraft->first()['balance'], 'le solde arrêté cumule les mois d\'avant et le jour même : 100 + 30 − 12 + 5 − 8 + 7');
		$this->assertEquals([122.0, 115.0, 123.0, 118.0, 130.0], array_values($cCashDraft->getColumn('balance')), 'chaque opération porte le solde que sa validation lui donnera');
		$this->assertEquals(3, CashLib::countDraftBeforeMonth($cCashDraft, $dates['close']), 'trois brouillons datés avant avril');

	}

	public function testMonthWithoutDraftStillCountsEarlierMonths(): void {

		$dates = $this->getDates();
		$eRegister = $this->createRegisterOpen(100.0);

		$this->createCash($eRegister, $dates['february'], Cash::CREDIT, 30.0);
		$this->createCash($eRegister, $dates['march'], Cash::CREDIT, 5.0);

		$eRegister = RegisterLib::getById($eRegister['id']);

		$cCashDraft = CashLib::getDraftByRegisterUntil($eRegister, $dates['close']);

		$this->assertEquals(2, $cCashDraft->count(), 'un mois vide valide encore le brouillard des mois d\'avant');
		$this->assertEquals(135.0, $cCashDraft->first()['balance'], 'et le solde arrêté n\'est pas le solde validé du cahier');
		$this->assertEquals(2, CashLib::countDraftBeforeMonth($cCashDraft, $dates['close']), 'les deux sont antérieurs au mois validé');

	}

	public function testDraftOfTheMonthOnlyIsNotBefore(): void {

		$dates = $this->getDates();
		$eRegister = $this->createRegisterOpen(100.0);

		$this->createCash($eRegister, $dates['april'], Cash::DEBIT, 8.0);

		$cCashDraft = CashLib::getDraftByRegisterUntil(RegisterLib::getById($eRegister['id']), $dates['close']);

		$this->assertEquals(1, $cCashDraft->count(), 'le brouillon du mois');
		$this->assertEquals(0, CashLib::countDraftBeforeMonth($cCashDraft, $dates['close']), 'aucun brouillon antérieur au mois, la carte n\'en dit rien');

	}

	/** Le négatif d'un mois antérieur, remonté depuis, se lit sur l'opération qui y plonge. */
	public function testNegativeInEarlierMonth(): void {

		$dates = $this->getDates();
		$eRegister = $this->createRegisterOpen(10.0);

		$this->createCash($eRegister, $dates['february'], Cash::DEBIT, 30.0);
		$this->createCash($eRegister, $dates['march'], Cash::CREDIT, 50.0);

		$eRegister = RegisterLib::getById($eRegister['id']);

		$cCashDraft = CashLib::getDraftByRegisterUntil($eRegister, $dates['close']);

		$this->assertEquals(30.0, $cCashDraft->first()['balance'], 'le solde arrêté est positif');

		$eCashNegative = $cCashDraft
			->reverse()
			->find(fn($eCash) => $eCash['balance'] < 0, limit: 1, default: new Cash());

		$this->assertTrue($eCashNegative->notEmpty(), 'la caisse passe en négatif avant le mois validé');
		$this->assertEquals($dates['february'], $eCashNegative['date'], 'le premier passage en négatif, en février');
		$this->assertEquals(-20.0, $eCashNegative['balance'], '10 − 30');
		$this->assertTrue(CashLib::isBalanceNegativeUntil($eRegister, $dates['close']), 'le serveur refuse la même validation pour la même raison');

	}

	public function testCloseReturnsValidatedCount(): void {

		$dates = $this->getDates();
		$eRegister = $this->createDecor(100.0);

		$this->assertEquals(5, RegisterLib::close($eRegister, $dates['close']), 'la clôture rend le nombre d\'opérations validées, mois antérieurs et jour même compris');

		$eRegister = RegisterLib::getById($eRegister['id']);

		$this->assertEquals(122.0, (float)$eRegister['balance'], 'le solde arrêté est celui que la carte annonçait');
		$this->assertEquals(1, CashLib::getByRegister($eRegister)[Cash::DRAFT]->count(), 'le brouillon de mai reste au brouillard');
		$this->assertEquals(0, RegisterLib::close($eRegister, $dates['close']), 'une seconde clôture à la même date ne valide rien');

	}

	/** Sans date de clôture proposée, la carte n'a rien à valider, même devant un brouillard. */
	public function testFillWithoutCloseDate(): void {

		$eRegister = $this->createDecor(100.0);

		$ccCash = CashLib::getByRegister($eRegister, search: new \Search(['month' => mb_substr($this->getDates()['close'], 0, 7)]));

		CashLib::fillDraftUntilClose($eRegister, $ccCash, FALSE, NULL);

		$this->assertEquals(0, $eRegister['cCashDraftUntilClose']->count(), 'aucune opération à valider sans date');
		$this->assertEquals(0, $eRegister['draftsBeforeMonth'], 'ni d\'opération antérieure');

	}

	/** En vue mensuelle, la page charge le seul mois affiché : le brouillard des mois d'avant se relit en base. */
	public function testFillMonthlyReadsEarlierMonths(): void {

		$dates = $this->getDates();
		$eRegister = $this->createDecor(100.0);

		$ccCash = CashLib::getByRegister($eRegister, search: new \Search(['month' => mb_substr($dates['close'], 0, 7)]));

		$this->assertEquals(2, $ccCash[Cash::DRAFT]->count(), 'la page du mois n\'a chargé que les deux brouillons d\'avril');

		CashLib::fillDraftUntilClose($eRegister, $ccCash, FALSE, $dates['close']);

		$this->assertEquals(5, $eRegister['cCashDraftUntilClose']->count(), 'la carte compte aussi février et mars');
		$this->assertEquals(122.0, $eRegister['cCashDraftUntilClose']->first()['balance'], 'et solde sur eux');
		$this->assertEquals(3, $eRegister['draftsBeforeMonth'], 'trois sont antérieurs au mois de la clôture');

	}

	/**
	 * En flux, la page a déjà chargé le brouillard qu'elle montre : la carte le borne à la date, sans relire la
	 * base ni compter de mois antérieur. Une recherche sur les entrées met la page en flux et ne charge qu'elles,
	 * ce qui sépare les deux lectures : relu en base, le brouillard compterait aussi les sorties.
	 */
	public function testFillFlowKeepsLoadedDraft(): void {

		$dates = $this->getDates();
		$eRegister = $this->createDecor(100.0);

		$ccCash = CashLib::getByRegister($eRegister, 0, new \Search(['type' => Cash::CREDIT]));

		$this->assertEquals(4, $ccCash[Cash::DRAFT]->count(), 'la recherche a chargé les quatre entrées du brouillard, mai compris');

		CashLib::fillDraftUntilClose($eRegister, $ccCash, TRUE, $dates['close']);

		$this->assertEquals([$dates['close'], $dates['march'], $dates['february']], array_values($eRegister['cCashDraftUntilClose']->getColumn('date')), 'les trois entrées chargées datées jusqu\'à la clôture, sans celle de mai ni les sorties');
		$this->assertEquals(0, $eRegister['draftsBeforeMonth'], 'en flux, aucun mois n\'est affiché, donc aucune opération antérieure');

	}

	private function createCash(Register $eRegister, string $date, string $type, float $amount): void {

		CashLib::create(new Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => $type,
			'source' => match($type) {
				Cash::CREDIT => Cash::SELL_MANUAL,
				Cash::DEBIT => Cash::BUY_MANUAL,
			},
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]));

	}

}
