<?php
namespace financialYear;

/**
 * La logique de comparaison et de classement du rejeu (RejeuLib) : ce qui fait un écart, ce qui le dit
 * voulu, et ce qui ne doit jamais en faire un. Ces fonctions ne lisent pas la base : le test les prend en
 * mémoire, sur des cas qu'aucune structure de dev ne présente forcément.
 *
 * L'attendu du bilan d'entrée passe par EntryBalanceLib::applyCorrections(), qui lit le plan comptable : ses
 * cas montent leur ouverture sur F5, comme EntryBalance, dans la transaction du harnais.
 *
 * Lancement : dev/test package=financialYear file=Rejeu
 */
class RejeuTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	private function operation(string $accountLabel, string $type, float $amount): \journal\Operation {
		return new \journal\Operation(['accountLabel' => $accountLabel, 'type' => $type, 'amount' => $amount]);
	}

	public function testSumByAccount(): void {

		$cOperation = new \Collection([
			$this->operation('41100000', \journal\Operation::DEBIT, 100.10),
			$this->operation('41100000', \journal\Operation::CREDIT, 30.05),
			$this->operation('51200000', \journal\Operation::CREDIT, 70.05),
		]);

		$sums = RejeuLib::sumByAccount($cOperation);

		$this->assertEquals(-70.05, $sums['41100000'], 'le débit compte en négatif, le crédit en positif, au centime');
		$this->assertEquals(70.05, $sums['51200000'], 'un compte au seul crédit');

	}

	public function testCompareAmounts(): void {

		$this->assertEquals([], RejeuLib::compareAmounts(['411' => 10.0], ['411' => 10.004]), 'moins d\'un demi-centime ne fait pas un écart');
		$this->assertEquals([['key' => '411', 'expected' => 10.0, 'base' => 10.01]], RejeuLib::compareAmounts(['411' => 10.0], ['411' => 10.01]), 'un centime fait un écart : aucune tolérance sur une écriture');
		$this->assertEquals([['key' => '512', 'expected' => 0.0, 'base' => 5.0]], RejeuLib::compareAmounts([], ['512' => 5.0]), 'un compte absent de l\'attendu vaut zéro');
		$this->assertEquals([['key' => '512', 'expected' => 5.0, 'base' => 0.0]], RejeuLib::compareAmounts(['512' => 5.0], []), 'un compte absent de la base vaut zéro');
		$this->assertEquals([], RejeuLib::compareAmounts(['512' => 0.0], []), 'un solde nul absent de l\'autre côté ne fait pas d\'écart');

		$gaps = RejeuLib::compareAmounts([10800000 => 1.0, '12900000' => 2.0], ['10800000' => 1.0]);
		$this->assertEquals(['12900000'], array_column($gaps, 'key'), 'une clé numérique et la même en chaîne se comparent ensemble');

	}

	/**
	 * Un exercice clos dont la clôture a doté le dérogatoire au 687 nu et repris au 7876, comptes que le produit écrivait
	 * avant le 68725 et le 78725 (PCG, art. 1221-68 et 1222-78) : la simulation d'aujourd'hui écrit les comptes propres,
	 * le journal garde les anciens, et le rejeu ne doit y voir aucun écart. Un 6871, amortissement exceptionnel, garde
	 * son compte.
	 */
	public function testExcessAccountsWrittenBeforeTheirOwnAccounts(): void {

		$base = RejeuLib::sumByAccount(new \Collection([
			$this->operation('68700000', \journal\Operation::DEBIT, 93.33),
			$this->operation('14500000', \journal\Operation::CREDIT, 93.33),
			$this->operation('14500000', \journal\Operation::DEBIT, 40.0),
			$this->operation('78760000', \journal\Operation::CREDIT, 40.0),
			$this->operation('68710000', \journal\Operation::DEBIT, 12.0),
		]));

		$expected = RejeuLib::sumByAccount(new \Collection([
			$this->operation('68725000', \journal\Operation::DEBIT, 93.33),
			$this->operation('14500000', \journal\Operation::CREDIT, 93.33),
			$this->operation('14500000', \journal\Operation::DEBIT, 40.0),
			$this->operation('78725000', \journal\Operation::CREDIT, 40.0),
			$this->operation('68710000', \journal\Operation::DEBIT, 12.0),
		]));

		$this->assertEquals(4, count(RejeuLib::compareAmounts($expected, $base)), 'sans le rangement, les anciens comptes font quatre écarts');
		$this->assertEquals([], RejeuLib::compareAmounts(RejeuLib::mergeExcessAccounts($expected), RejeuLib::mergeExcessAccounts($base)), 'le 687 nu se range sous le 68725, le 7876 sous le 78725');
		$this->assertEquals(
			['68725000' => -93.33, '14500000' => 53.33, '78725000' => 40.0, '68710000' => -12.0],
			RejeuLib::mergeExcessAccounts($base),
			'le 6871 et le 145 gardent leur compte'
		);

		$gaps = RejeuLib::compareAmounts(RejeuLib::mergeExcessAccounts($expected), RejeuLib::mergeExcessAccounts(['68700000' => -90.0, '78760000' => 40.0]));
		$this->assertEquals(['14500000', '68710000', '68725000'], array_column($gaps, 'key'), 'une dotation au 687 nu qui diffère de la simulation reste un écart');

	}

	public function testCompareLines(): void {

		$this->assertEquals(['lines' => 0, 'first' => NULL, 'firstBody' => NULL, 'countExpected' => 2, 'countBase' => 2], RejeuLib::compareLines("a\nb", "a\r\nb"), 'les fins de ligne ne comptent pas');

		$lines = RejeuLib::compareLines("a\nb\nc", "a\nx\nc\nd");
		$this->assertEquals(2, $lines['lines'], 'une ligne changée et une ligne en plus');
		$this->assertEquals(2, $lines['first'], 'la première ligne qui diffère, comptée depuis 1');

		$lines = RejeuLib::compareLines("A\nb\nc", "a\nb\nx");
		$this->assertEquals(1, $lines['first'], 'l\'en-tête diffère');
		$this->assertEquals(3, $lines['firstBody'], 'l\'écart plus bas reste visible derrière un en-tête changé');
		$this->assertEquals(NULL, RejeuLib::compareLines("A\nb", "a\nb")['firstBody'], 'un en-tête seul changé ne laisse rien après lui');

	}

	public function testBalanceTakeover(): void {

		$this->assertTrue(RejeuLib::isBalanceTakeover(TRUE, 'a1b2c3d4e5f6a7b8c9e'), 'une ligne d\'à-nouveau en est, quel que soit son hash');
		$this->assertTrue(RejeuLib::isBalanceTakeover(FALSE, 'a1b2c3d4e5f6a7b8c9n'), 'la ligne de résultat du groupe des à-nouveaux en est');
		$this->assertFalse(RejeuLib::isBalanceTakeover(FALSE, 'a1b2c3d4e5f6a7b8crn'), 'l\'affectation n\'en est pas');
		$this->assertFalse(RejeuLib::isBalanceTakeover(FALSE, 'a1b2c3d4e5f6a7b8cpn'), 'une extourne n\'en est pas');
		$this->assertFalse(RejeuLib::isBalanceTakeover(FALSE, 'a1b2c3d4e5f6a7b8c9i'), 'une dotation n\'en est pas');

	}

	public function testNumberBeforeOpening(): void {

		$this->assertEquals(NULL, RejeuLib::getNumberBeforeOpening([
			['number' => 1, 'isOpening' => TRUE],
			['number' => 2, 'isOpening' => TRUE],
			['number' => 3, 'isOpening' => FALSE],
		]), 'la reprise porte les premiers numéros');

		$this->assertEquals(2, RejeuLib::getNumberBeforeOpening([
			['number' => 1, 'isOpening' => TRUE],
			['number' => 2, 'isOpening' => FALSE],
			['number' => 3, 'isOpening' => TRUE],
		]), 'une écriture glissée avant la dernière ligne de reprise');

		$this->assertEquals(NULL, RejeuLib::getNumberBeforeOpening([
			['number' => NULL, 'isOpening' => FALSE],
			['number' => 1, 'isOpening' => TRUE],
		]), 'une ligne sans numéro est hors du contrôle');

		$this->assertEquals(NULL, RejeuLib::getNumberBeforeOpening([
			['number' => 1, 'isOpening' => FALSE],
		]), 'sans reprise, rien à juger');

	}

	public function testFlatten(): void {

		$values = RejeuLib::flatten(['actif' => ['213' => 10, 'total' => 12.345, 'label' => 'texte'], 'Dupont & fils' => 3]);

		$this->assertEquals(10.0, $values['actif.213'], 'une feuille numérique sous son chemin');
		$this->assertEquals(12.35, $values['actif.total'], 'arrondie au centime');
		$this->assertFalse(isset($values['actif.label']), 'une feuille de texte ne se garde pas');
		$this->assertEquals(['actif.213', 'actif.total', '#'.substr(hash('sha256', 'Dupont & fils'), 0, 8)], array_keys($values), 'une clé qui n\'est pas un identifiant de code se remplace par son empreinte');

	}

	public function testComparePhoto(): void {

		$before = ['fingerprint' => 'x', 'values' => ['bilan.a' => 10.0]];

		$this->assertEquals(['moved' => FALSE, 'gaps' => []], RejeuLib::comparePhoto($before, $before), 'même donnée, même chiffre');

		$comparison = RejeuLib::comparePhoto($before, ['fingerprint' => 'x', 'values' => ['bilan.a' => 11.0]]);
		$this->assertEquals(FALSE, $comparison['moved'], 'donnée inchangée');
		$this->assertEquals([['key' => 'bilan.a', 'expected' => 11.0, 'base' => 10.0]], $comparison['gaps'], 'chiffre changé sur une donnée inchangée : alerte, le jour contre la veille');

		$this->assertEquals(['moved' => TRUE, 'gaps' => []], RejeuLib::comparePhoto($before, ['fingerprint' => 'y', 'values' => ['bilan.a' => 11.0]]), 'donnée bougée : pas d\'alerte, la photo se remplace');

	}

	public function testClassify(): void {

		$rules = [
			['commit' => 'abc', 'date' => '2026-08-20', 'decision' => 'essai', 'check' => RejeuLib::RESULT, 'keys' => ['120', '129'], 'legalCategory' => NULL, 'accountingType' => NULL],
			['commit' => 'def', 'date' => '2026-10-01', 'decision' => 'essai', 'check' => RejeuLib::VAT, 'keys' => ['case.0979'], 'legalCategory' => NULL, 'accountingType' => FinancialYear::ACCRUAL],
		];

		$gap = ['check' => RejeuLib::RESULT, 'key' => '12900000', 'dataDate' => '2026-03-01 10:00:00', 'legalCategory' => NULL, 'accountingType' => FinancialYear::CASH];

		$this->assertEquals(['class' => RejeuLib::INTENDED, 'rule' => 0], RejeuLib::classify($gap, $rules), 'donnée antérieure au commit, sur un compte de l\'entrée : voulu');
		$this->assertEquals(['class' => RejeuLib::REGRESSION, 'rule' => NULL], RejeuLib::classify(['dataDate' => '2026-08-20 09:00:00'] + $gap, $rules), 'donnée du jour du commit : écrite par le nouveau code, régression présumée');
		$this->assertEquals(['class' => RejeuLib::REGRESSION, 'rule' => NULL], RejeuLib::classify(['dataDate' => '2026-09-01'] + $gap, $rules), 'donnée postérieure : régression présumée');
		$this->assertEquals(['class' => RejeuLib::REGRESSION, 'rule' => NULL], RejeuLib::classify(['key' => '10800000'] + $gap, $rules), 'compte hors de l\'entrée');
		$this->assertEquals(['class' => RejeuLib::REGRESSION, 'rule' => NULL], RejeuLib::classify(['check' => RejeuLib::OPENING] + $gap, $rules), 'autre contrôle');

		$gapVat = ['check' => RejeuLib::VAT, 'key' => 'case.0979.declaration3', 'dataDate' => '2026-09-01', 'legalCategory' => NULL, 'accountingType' => FinancialYear::CASH];
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify($gapVat, $rules)['class'], 'une entrée bornée à l\'engagement ne couvre pas la trésorerie');
		$this->assertEquals(RejeuLib::INTENDED, RejeuLib::classify(['accountingType' => FinancialYear::ACCRUAL] + $gapVat, $rules)['class'], 'elle couvre l\'engagement');

		$this->assertEquals([1], RejeuLib::getStaleRules([0], $rules), 'une entrée qu\'aucun écart n\'a employée est périmée');
		$this->assertEquals([], RejeuLib::getStaleRules([0, 1], $rules), 'aucune quand toutes ont servi');

	}

	public function testClassifyWith(): void {

		$gap = ['check' => RejeuLib::OPENING, 'key' => '11900000', 'dataDate' => '2026-01-19 10:00:00', 'legalCategory' => NULL, 'accountingType' => NULL];

		$this->assertEquals(['class' => RejeuLib::INTENDED, 'rule' => 0], RejeuLib::classifyWith($gap, RejeuLib::DATA_MOVED), 'un écart voulu reste voulu, même quand une écriture de N est postérieure à l\'ouverture');
		$this->assertEquals(['class' => RejeuLib::INTENDED, 'rule' => 0], RejeuLib::classifyWith($gap, RejeuLib::STATE), 'un écart voulu reste voulu sur une ouverture classée état');
		$this->assertEquals(['class' => RejeuLib::DATA_MOVED, 'rule' => NULL], RejeuLib::classifyWith(['key' => '21510000'] + $gap, RejeuLib::DATA_MOVED), 'hors des clés de l\'entrée, la donnée bougée remplace la régression présumée');
		$this->assertEquals(['class' => RejeuLib::REGRESSION, 'rule' => NULL], RejeuLib::classifyWith(['key' => '21510000'] + $gap, NULL), 'sans classe du contrôle, la régression présumée reste');

	}

	public function testPrintedKey(): void {

		$this->assertEquals('#'.substr(hash('sha256', 'sig.vente-marchandises'), 0, 8), RejeuLib::getPrintedKey(['check' => RejeuLib::PHOTO, 'key' => 'sig.vente-marchandises']), 'une clé de photo sort sous son empreinte');
		$this->assertEquals('12000000', RejeuLib::getPrintedKey(['check' => RejeuLib::OPENING, 'key' => '12000000']), 'un compte sort en clair');

	}

	public function testVersionSuffix(): void {

		$this->assertEquals(' version=3230 tete=3260', RejeuLib::getVersionSuffix(3230, 3260), 'une base sous la tête le dit en fin de ligne');
		$this->assertEquals(' version=3255 tete=3260', RejeuLib::getVersionSuffix(3255, 3260), 'une base en +5, dont un doNN est en cours ou abandonné, est en retard');
		$this->assertEquals('', RejeuLib::getVersionSuffix(3260, 3260), 'une base à la tête n\'ajoute rien');
		$this->assertEquals('', RejeuLib::getVersionSuffix(3265, 3260), 'une base au-delà de la tête n\'ajoute rien');
		$this->assertEquals('', RejeuLib::getVersionSuffix(NULL, 3260), 'une structure qui n\'a pas été lue n\'ajoute rien');

	}

	public function testDocumentMoved(): void {

		$unwritten = ['operations' => 0, 'assets' => 0, 'accounts' => 1, 'accountsWritten' => 0];
		$written = ['operations' => 0, 'assets' => 0, 'accounts' => 1, 'accountsWritten' => 1];

		$this->assertFalse(RejeuLib::isDocumentMoved(ArchiveSetting::BALANCE, $unwritten), 'un compte créé sans écriture ne fait pas bouger la balance');
		$this->assertFalse(RejeuLib::isDocumentMoved(ArchiveSetting::FEC, $unwritten), 'ni le FEC');
		$this->assertTrue(RejeuLib::isDocumentMoved(ArchiveSetting::BALANCE, $written), 'un compte créé qu\'une écriture de l\'exercice emploie fait bouger la balance');
		$this->assertTrue(RejeuLib::isDocumentMoved(ArchiveSetting::ACCOUNTING_PLAN, $unwritten), 'le plan comptable liste chaque compte, écrit ou non');
		$this->assertTrue(RejeuLib::isDocumentMoved(ArchiveSetting::JOURNAL, ['operations' => 1, 'assets' => 0, 'accounts' => 0, 'accountsWritten' => 0]), 'une écriture créée ou modifiée fait bouger le journal');
		$this->assertFalse(RejeuLib::isDocumentMoved(ArchiveSetting::ASSETS, $written), 'le registre des immobilisations ne lit que les fiches');

	}

	public function testKeyCovered(): void {

		$this->assertTrue(RejeuLib::isKeyCovered('10800000', '108'), 'un compte couvre ses sous-comptes');
		$this->assertTrue(RejeuLib::isKeyCovered('fec.ligne1', 'fec.ligne1'), 'une clé de document se couvre elle-même');
		$this->assertFalse(RejeuLib::isKeyCovered('fec.ligne13', 'fec.ligne1'), 'la ligne 1 ne couvre pas la ligne 13');
		$this->assertFalse(RejeuLib::isKeyCovered('fec.ligne1393', 'fec.ligne1'), 'ni la ligne 1393');
		$this->assertTrue(RejeuLib::isKeyCovered('fec.ligne1393', 'fec.ligne'), 'un préfixe de lettres couvre la clé qui le prolonge');
		$this->assertTrue(RejeuLib::isKeyCovered('case.0979.declaration3', 'case.0979'), 'une case couvre ses déclarations');
		$this->assertFalse(RejeuLib::isKeyCovered('case.09790.declaration3', 'case.0979'), 'et pas une autre case');

		$rules = [['commit' => 'abc', 'date' => '2026-11-18 22:24:21', 'decision' => 'essai', 'check' => RejeuLib::ARCHIVE, 'keys' => ['fec.ligne'], 'legalCategory' => NULL, 'accountingType' => NULL]];
		$gap = ['check' => RejeuLib::ARCHIVE, 'key' => 'fec.ligne21', 'dataDate' => '2026-11-18 17:05:47', 'legalCategory' => NULL, 'accountingType' => NULL];
		$this->assertEquals(RejeuLib::INTENDED, RejeuLib::classify($gap, $rules)['class'], 'une entrée datée à l\'heure couvre une donnée du matin du même jour');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['dataDate' => '2026-11-18 23:00:00'] + $gap, $rules)['class'], 'et pas celle du soir');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['check' => RejeuLib::ARCHIVE, 'key' => 'fec.ligne1393', 'dataDate' => '2026-08-23 21:56:17', 'legalCategory' => NULL, 'accountingType' => NULL], [RejeuLib::INTENDED_RULES[3]])['class'], 'un écart plus bas dans un FEC ancien n\'est pas couvert par l\'entrée de son en-tête');

	}

	/**
	 * L'entrée de 0ce889bfbc, sur la liste réelle : la photo porte un jour sans heure, et celle du jour du commit
	 * a été prise par le code d'avant.
	 */
	public function testThirdPartyOpeningRule(): void {

		$gap = ['check' => RejeuLib::PHOTO, 'key' => 'bilan.0.debts.411.currentBrut', 'expected' => 120.0, 'base' => 80.0, 'dataDate' => '2026-11-22', 'legalCategory' => NULL, 'accountingType' => FinancialYear::ACCRUAL];

		$classified = RejeuLib::classify($gap);
		$this->assertEquals(RejeuLib::INTENDED, $classified['class'], 'une photo antérieure au commit, sur la part créditrice du 411 : voulu');
		$this->assertEquals('0ce889bfbc71405d34f8b762e61ac5aafd3cbf54', RejeuLib::INTENDED_RULES[$classified['rule']]['commit'], 'couvert par l\'entrée du bilan par tiers');

		$this->assertEquals(RejeuLib::INTENDED, RejeuLib::classify(['key' => 'bilan.1.currentAssets.currentNet', 'dataDate' => '2026-11-23'] + $gap)['class'], 'le total de l\'actif circulant, sur une photo du jour du commit');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['dataDate' => '2026-11-24'] + $gap)['class'], 'une photo postérieure : régression présumée');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['key' => 'bilan.0.debts.421.currentBrut'] + $gap)['class'], 'un compte de tiers hors des comptes collectifs n\'est pas couvert');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['key' => 'bilan.1.equity.currentNet'] + $gap)['class'], 'ni les capitaux propres');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['key' => 'bilan.1.currentAssets.currentDepreciation'] + $gap)['class'], 'ni les dépréciations de l\'actif circulant');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['check' => RejeuLib::OPENING, 'key' => '41100000'] + $gap)['class'], 'ni un autre contrôle');

	}

	/**
	 * L'entrée de 6a52f45b44, sur la liste réelle : une archive du matin du commit a été écrite par le code
	 * d'avant.
	 */
	public function testArchiveAccountNameRule(): void {

		$gap = ['check' => RejeuLib::ARCHIVE, 'key' => 'journal.ligne1392', 'expected' => 1500.0, 'base' => 1500.0, 'dataDate' => '2026-11-14 10:00:00', 'legalCategory' => NULL, 'accountingType' => FinancialYear::ACCRUAL];

		$classified = RejeuLib::classify($gap);
		$this->assertEquals(RejeuLib::INTENDED, $classified['class'], 'un journal archivé avant le commit : voulu');
		$this->assertEquals('6a52f45b444102a81ad5629011a62b5f59edbe72', RejeuLib::INTENDED_RULES[$classified['rule']]['commit'], 'couvert par l\'entrée du nom de compte lu dans le plan de l\'exercice');

		$classified = RejeuLib::classify(['key' => 'balance.ligne12', 'dataDate' => '2026-11-24 08:30:00'] + $gap);
		$this->assertEquals(RejeuLib::INTENDED, $classified['class'], 'une balance archivée le matin du commit, avant lui : voulu');
		$this->assertEquals('6a52f45b444102a81ad5629011a62b5f59edbe72', RejeuLib::INTENDED_RULES[$classified['rule']]['commit'], 'couverte par la même entrée');

		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['dataDate' => '2026-11-24 09:30:00'] + $gap)['class'], 'un journal archivé après le commit : régression présumée');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['key' => 'balance.ligne12', 'dataDate' => '2026-11-25'] + $gap)['class'], 'une balance archivée après le commit : régression présumée');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['key' => 'assets.ligne2'] + $gap, $this->getRulesOf('6a52f45b444102a81ad5629011a62b5f59edbe72'))['class'], 'le registre des immobilisations n\'est pas couvert');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['check' => RejeuLib::FEC] + $gap)['class'], 'ni la même clé sous un autre contrôle');

	}

	/**
	 * L'entrée de c8cf7cc2ae, sur la liste réelle. Elle est distincte de celle de 6a52f45b44 : un bilan archivé entre les deux commits est couvert par elle, et `balance.ligne` ne couvre pas `balance-sheet`, dont le nom commence pareil.
	 */
	public function testArchiveBalanceSheetNameRule(): void {

		$gap = ['check' => RejeuLib::ARCHIVE, 'key' => 'balance-sheet.ligne21', 'expected' => 1500.0, 'base' => 1500.0, 'dataDate' => '2026-11-14 10:00:00', 'legalCategory' => NULL, 'accountingType' => FinancialYear::ACCRUAL];

		foreach(['balance-sheet.ligne21', 'opening.ligne21', 'closing.ligne4'] as $key) {

			$classified = RejeuLib::classify(['key' => $key] + $gap);
			$this->assertEquals(RejeuLib::INTENDED, $classified['class'], $key.' archivé avant le commit : voulu');
			$this->assertEquals('c8cf7cc2aecc871211b5d6805756576211f57d89', RejeuLib::INTENDED_RULES[$classified['rule']]['commit'], $key.' couvert par l\'entrée du nom de compte lu dans le plan de l\'exercice');

		}

		$classified = RejeuLib::classify(['dataDate' => '2026-11-24 11:00:00'] + $gap);
		$this->assertEquals(RejeuLib::INTENDED, $classified['class'], 'un bilan archivé entre les deux commits : voulu, par cette entrée et non par celle du journal et de la balance');
		$this->assertEquals('c8cf7cc2aecc871211b5d6805756576211f57d89', RejeuLib::INTENDED_RULES[$classified['rule']]['commit'], 'couvert par la même entrée');

		$classified = RejeuLib::classify(['key' => 'balance-sheet.ligne6', 'dataDate' => '2026-11-24 10:00:00'] + $gap);
		$this->assertEquals(RejeuLib::INTENDED, $classified['class'], 'le bilan de 10:00 archivé entre les deux commits : voulu, par cette entrée');
		$this->assertEquals('c8cf7cc2aecc871211b5d6805756576211f57d89', RejeuLib::INTENDED_RULES[$classified['rule']]['commit'], 'la règle est celle du bilan');

		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['dataDate' => '2026-11-24 11:30:00'] + $gap)['class'], 'un bilan archivé après le commit : régression présumée');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['key' => 'assets.ligne2'] + $gap, $this->getRulesOf('c8cf7cc2aecc871211b5d6805756576211f57d89'))['class'], 'le registre des immobilisations n\'est pas couvert');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['check' => RejeuLib::FEC] + $gap)['class'], 'ni la même clé sous un autre contrôle');

	}

	/**
	 * L'entrée de 09c9ad0e59, sur la liste réelle : un registre archivé avant le commit listait les fiches acquises après
	 * la clôture de son exercice. Le registre est le seul document archivé qu'elle couvre, et l'archive du soir du commit,
	 * après lui, reste contrôlée.
	 */
	public function testArchiveAssetsAcquiredAfterRule(): void {

		$gap = ['check' => RejeuLib::ARCHIVE, 'key' => 'assets.ligne2', 'expected' => 1.0, 'base' => 11.0, 'dataDate' => '2026-11-19', 'legalCategory' => NULL, 'accountingType' => NULL];

		$classified = RejeuLib::classify($gap);
		$this->assertEquals(RejeuLib::INTENDED, $classified['class'], 'un registre archivé avant le commit : voulu');
		$this->assertEquals('09c9ad0e595d8305fda0acfa27ce49c92404ec2f', RejeuLib::INTENDED_RULES[$classified['rule']]['commit'], 'couvert par l\'entrée du registre borné à la date d\'achat');

		$rules = $this->getRulesOf('09c9ad0e595d8305fda0acfa27ce49c92404ec2f');

		$this->assertEquals(RejeuLib::INTENDED, RejeuLib::classify(['dataDate' => '2026-12-02 21:00:00'] + $gap, $rules)['class'], 'un registre archivé le soir du commit, avant lui : voulu');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['dataDate' => '2026-12-02 23:00:00'] + $gap, $rules)['class'], 'un registre archivé après le commit : régression présumée');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['key' => 'journal.ligne2', 'dataDate' => '2026-11-30'] + $gap)['class'], 'le journal archivé n\'est pas couvert');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['check' => RejeuLib::AMORTIZATION] + $gap)['class'], 'ni la même clé sous un autre contrôle');

	}

	/**
	 * L'entrée du commit qui corrige les valeurs nettes du registre, sur la liste réelle : un registre archivé avant lui
	 * porte d'autres valeurs nettes pour une fiche à valeur résiduelle ou au fiscal plus lent. Le registre archivé après
	 * lui reste contrôlé, et le registre archivé entre 09c9ad0e59 et lui n'est couvert que par elle.
	 */
	public function testArchiveRegisterNetValueRule(): void {

		$rules = $this->getRulesOf('52b9e98275497c91b6c236a790018f9182163e54');
		$date = $rules[0]['date'];

		$gap = ['check' => RejeuLib::ARCHIVE, 'key' => 'assets.ligne3', 'expected' => 200.0, 'base' => 0.0, 'dataDate' => date('Y-m-d H:i:s', strtotime($date.' -1 hour')), 'legalCategory' => NULL, 'accountingType' => NULL];

		$classified = RejeuLib::classify(['dataDate' => '2026-12-03'] + $gap);
		$this->assertEquals(RejeuLib::INTENDED, $classified['class'], 'un registre archivé après 09c9ad0e59 et avant le commit : voulu');
		$this->assertEquals('52b9e98275497c91b6c236a790018f9182163e54', RejeuLib::INTENDED_RULES[$classified['rule']]['commit'], 'couvert par l\'entrée des valeurs nettes du registre');

		$this->assertEquals(RejeuLib::INTENDED, RejeuLib::classify($gap, $rules)['class'], 'un registre archivé l\'heure d\'avant le commit : voulu');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['dataDate' => date('Y-m-d H:i:s', strtotime($date.' +1 hour'))] + $gap, $rules)['class'], 'un registre archivé après le commit : régression présumée');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['key' => 'journal.ligne2'] + $gap, $rules)['class'], 'le journal archivé n\'est pas couvert');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['check' => RejeuLib::AMORTIZATION] + $gap, $rules)['class'], 'ni la même clé sous un autre contrôle');

	}

	/**
	 * L'entrée du commit qui sort le produit d'une pièce de régularisation de TVA de la case 0033 : une déclaration
	 * déposée avant lui porte une autre case, celle déposée après lui reste contrôlée.
	 */
	public function testVatRegularisationRule(): void {

		$rules = $this->getRulesOf('515f3751f6c8ee3fc00e4c35678b9ba4bf3a2cec');
		$date = $rules[0]['date'];

		$gap = ['check' => RejeuLib::VAT, 'key' => 'case.0033.declaration1', 'expected' => 0.0, 'base' => 3.0, 'dataDate' => date('Y-m-d H:i:s', strtotime($date.' -1 hour')), 'legalCategory' => NULL, 'accountingType' => NULL];

		$classified = RejeuLib::classify($gap);
		$this->assertEquals(RejeuLib::INTENDED, $classified['class'], 'une déclaration déposée l\'heure d\'avant le commit : voulu');
		$this->assertEquals('515f3751f6c8ee3fc00e4c35678b9ba4bf3a2cec', RejeuLib::INTENDED_RULES[$classified['rule']]['commit'], 'couvert par l\'entrée de la pièce de régularisation');

		$this->assertEquals(RejeuLib::INTENDED, RejeuLib::classify($gap, $rules)['class'], 'seule, l\'entrée couvre la déclaration d\'avant');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['dataDate' => date('Y-m-d H:i:s', strtotime($date.' +1 hour'))] + $gap, $rules)['class'], 'une déclaration déposée après le commit : régression présumée');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['key' => 'case.0034.declaration1'] + $gap, $rules)['class'], 'une autre case n\'est pas couverte');
		$this->assertEquals(RejeuLib::REGRESSION, RejeuLib::classify(['check' => RejeuLib::AMORTIZATION] + $gap, $rules)['class'], 'ni la même clé sous un autre contrôle');

	}

	/** Les entrées d'un seul commit, pour éprouver une règle sans que celles qui la suivent couvrent le même écart. */
	private function getRulesOf(string $commit): array {

		return array_values(array_filter(RejeuLib::INTENDED_RULES, fn(array $rule) => $rule['commit'] === $commit));

	}

	public function testGrantEnd(): void {

		$eFinancialYear = new FinancialYear(['startDate' => '2025-01-01', 'endDate' => '2025-12-31']);

		$grant = fn(string $endDate, array $amortizations) => new \asset\Asset([
			'accountLabel' => '13100000',
			'value' => 7198.0,
			'endDate' => $endDate,
			'resumeDate' => NULL,
			'economicAmortization' => 0.0,
			'operations' => new \Collection([new \journal\Operation()]),
			'cAmortization' => new \Collection(array_map(fn($amortization) => new \asset\Amortization(['type' => \asset\Amortization::ECONOMIC, 'date' => $amortization[0], 'amount' => $amortization[1]]), $amortizations)),
		]);

		$this->assertEquals([], RejeuLib::sumByAccount(RejeuLib::getGrantEndOperations($eFinancialYear, $grant('2030-03-17', [['2025-12-31', 1131.69]]), FALSE)), 'une subvention en cours de reprise n\'est pas soldée');
		$this->assertEquals([], RejeuLib::sumByAccount(RejeuLib::getGrantEndOperations($eFinancialYear, $grant('2030-03-17', [['2025-12-31', 1131.69], ['2026-12-31', 6066.31]]), FALSE)), 'une reprise achevée sur un exercice suivant ne compte pas');

		$operations = RejeuLib::sumByAccount(RejeuLib::getGrantEndOperations($eFinancialYear, $grant('2025-06-30', [['2025-12-31', 1131.69]]), FALSE));
		$this->assertEquals(2, count($operations), 'une subvention dont la durée s\'achève est soldée');
		$this->assertEquals(0.0, round(array_sum($operations), 2), 'le 131 contre le 139, de sa valeur');

		$this->assertEquals([], RejeuLib::sumByAccount(RejeuLib::getGrantEndOperations($eFinancialYear, $grant('2025-06-30', [['2025-12-31', 1131.69]]), TRUE)), 'une subvention soldée sur un exercice antérieur ne l\'est pas une seconde fois');

	}

	/**
	 * Une ligne du FEC se lit comme deux nombres, Debit et Credit. Une reprise garde un crédit négatif du cabinet
	 * (-6816,36 en colonne Credit) : lu en accolant un signe, il valait zéro et le compte sortait en écart.
	 */
	public function testFecAmount(): void {

		$line = fn(string $debit, string $credit) => [11 => $debit, 12 => $credit];

		$this->assertEquals(-100.1, RejeuLib::getFecAmount($line('100,10', '')), 'un débit compte en négatif');
		$this->assertEquals(30.05, RejeuLib::getFecAmount($line('', '30,05')), 'un crédit compte en positif');
		$this->assertEquals(-6816.36, RejeuLib::getFecAmount($line('', '-6816,36')), 'un crédit négatif garde son signe');
		$this->assertEquals(45.66, RejeuLib::getFecAmount($line('-45,66', '')), 'un débit négatif aussi');
		$this->assertEquals(0.0, RejeuLib::getFecAmount($line('', '')), 'une ligne à zéro');

		$expected = [];

		foreach([$line('', '-6816,36'), $line('6816,36', ''), $line('', '500,00')] as $fecLine) {
			$expected['45500200'] = ($expected['45500200'] ?? 0.0) + RejeuLib::getFecAmount($fecLine);
		}

		$cOperation = new \Collection([
			$this->operation('45500200', \journal\Operation::CREDIT, -6816.36),
			$this->operation('45500200', \journal\Operation::DEBIT, 6816.36),
			$this->operation('45500200', \journal\Operation::CREDIT, 500.0),
		]);

		$this->assertEquals([], RejeuLib::compareAmounts($expected, RejeuLib::sumByAccount($cOperation)), 'le FEC et le journal concordent sur un crédit négatif');

	}

	/**
	 * Un écart de dotations déclaré en état ne l'est que sur sa structure, son exercice et ses comptes.
	 */
	public function testStateAmortization(): void {

		$states = [527 => [1 => ['13100000', '13900000']]];

		$this->assertTrue(RejeuLib::isStateAmortization(527, 1, '13100000', $states), 'le compte déclaré');
		$this->assertTrue(RejeuLib::isStateAmortization(527, 1, '13900000', $states), 'l\'autre compte déclaré');
		$this->assertFalse(RejeuLib::isStateAmortization(527, 1, '74700000', $states), 'un autre compte de l\'exercice reste contrôlé');
		$this->assertFalse(RejeuLib::isStateAmortization(527, 1, '139', $states), 'un préfixe ne couvre rien');
		$this->assertFalse(RejeuLib::isStateAmortization(527, 2, '13100000', $states), 'un autre exercice reste contrôlé');
		$this->assertFalse(RejeuLib::isStateAmortization(528, 1, '13100000', $states), 'une autre structure aussi');
		$this->assertFalse(RejeuLib::isStateAmortization(527, 1, '13100000', []), 'une liste vide, celle de la copie publique, ne déclare rien');

	}

	/**
	 * Les soldes des SIG d'un exercice, sur l'archive de 6426 du 09/10 : 405 au 747, rangés dans les subventions
	 * d'exploitation avant 7ea54b4fff ($isBefore), dans les autres produits d'exploitation après.
	 */
	private function sigValues(bool $isBefore): array {

		$values = array_fill_keys(\overview\SigLib::ACCOUNTS_ORDER, 0.0);

		$values[\overview\SigLib::PRODUCTION_VENDUE] = 5620.0;
		$values[\overview\SigLib::CHIFFRE_AFFAIRES] = 5620.0;
		$values[\overview\SigLib::PRODUCTION_EXERCICE] = 5620.0;
		$values[\overview\SigLib::PRODUCTION_EXERCICE_NET_ACHAT_ANIMAUX] = 5620.0;
		$values[\overview\SigLib::MARGE_BRUTE_PRODUCTION] = 5620.0;
		$values[\overview\SigLib::MARGE_TOTALE] = 5620.0;
		$values[\overview\SigLib::CHARGES_EXTERNES] = 4211.53;
		$values[\overview\SigLib::VALEUR_AJOUTEE] = 1408.47;
		$values[\overview\SigLib::SUBVENTIONS_EXPLOITATION] = $isBefore ? 5012.53 : 4607.53;
		$values[\overview\SigLib::EBE] = $isBefore ? 6421.0 : 6016.0;
		$values[\overview\SigLib::AUTRES_PRODUITS_EXPLOITATION] = $isBefore ? 0.0 : 405.0;
		$values[\overview\SigLib::DOTATIONS_AMORTISSEMENTS_PROVISIONS] = 3100.0;
		$values[\overview\SigLib::RESULTAT_EXPLOITATION] = 3321.0;
		$values[\overview\SigLib::CHARGES_FINANCIERES] = 120.0;
		$values[\overview\SigLib::RCAI] = 3201.0;
		$values[\overview\SigLib::RESULTAT_NET] = 3201.0;

		return $values;

	}

	/** Le CSV d'un document tel qu'une archive d'avant 2037110b61 le gardait : sans neutralizeFormulas(). */
	private function csvBeforeFormulas(array $document): string {

		$stream = fopen('php://temp', 'r+');

		foreach($document as $line) {
			fputcsv($stream, $line, ';', escape: '');
		}

		rewind($stream);

		return trim(stream_get_contents($stream));

	}

	/** La ligne du CSV des SIG qui porte un solde : l'en-tête, puis ACCOUNTS_ORDER. */
	private function sigLine(string $account): int {
		return array_search($account, \overview\SigLib::ACCOUNTS_ORDER, TRUE) + 2;
	}

	/** Le classement de l'écart que checkArchives() rend sur une archive des SIG, ou NULL s'il n'y en a pas. */
	private function sigGap(string $csvRegenerated, string $csvArchived, string $archivedAt): ?array {

		$lines = RejeuLib::compareLines(RejeuLib::getSigAsArchived($csvRegenerated, $archivedAt), $csvArchived);

		if($lines['firstBody'] === NULL) {
			return NULL;
		}

		$gap = ['check' => RejeuLib::ARCHIVE, 'key' => 'sig.ligne'.$lines['firstBody'], 'expected' => 38.0, 'base' => 38.0, 'dataDate' => $archivedAt, 'legalCategory' => NULL, 'accountingType' => FinancialYear::ACCRUAL];

		return $gap + RejeuLib::classify($gap);

	}

	/**
	 * L'apostrophe de 2037110b61 se retire sur une archive des SIG plus ancienne, et elle seule : le reste du
	 * document reste contrôlé. Le contre-exemple de la relecture, un montant faux en ligne 25 sur l'archive du
	 * 21/09, sort en régression.
	 */
	public function testSigFormulaApostrophe(): void {

		$archivedAt = '2026-09-21 08:09:47';
		$values = $this->sigValues(TRUE);
		$csvArchived = $this->csvBeforeFormulas(\financialYear\ArchiveDocumentLib::getSigDocument($values));
		$csvRegenerated = \util\CsvLib::toCsv(\financialYear\ArchiveDocumentLib::getSigDocument($values));

		$this->assertTrue(str_contains($csvRegenerated, "\"'+ "), 'la régénération porte l\'apostrophe');
		$this->assertEquals(36, RejeuLib::compareLines(trim($csvRegenerated), $csvArchived)['lines'], 'sans la retirer, 36 lignes diffèrent, de la 3 à la 38');
		$this->assertEquals(NULL, $this->sigGap($csvRegenerated, $csvArchived, $archivedAt), 'archivé avant le commit : aucun écart');

		$this->assertEquals(25, $this->sigLine(\overview\SigLib::DOTATIONS_AMORTISSEMENTS_PROVISIONS), 'les dotations sont la ligne 25');
		$valuesWrong = [\overview\SigLib::DOTATIONS_AMORTISSEMENTS_PROVISIONS => 3150.0] + $values;
		$gap = $this->sigGap(\util\CsvLib::toCsv(\financialYear\ArchiveDocumentLib::getSigDocument($valuesWrong)), $csvArchived, $archivedAt);
		$this->assertEquals('sig.ligne25', $gap['key'], 'un montant faux en ligne 25 : la ligne 25');
		$this->assertEquals(RejeuLib::REGRESSION, $gap['class'], 'régression présumée');

		$gap = $this->sigGap($csvRegenerated, $csvArchived, '2026-09-22 23:30:00');
		$this->assertEquals('sig.ligne3', $gap['key'], 'archivé après le commit, l\'apostrophe n\'est pas retirée');
		$this->assertEquals(RejeuLib::REGRESSION, $gap['class'], 'et l\'écart est une régression présumée');

		$csv = implode("\n", ['"\'+ Vente";12;', '"\'Vente";12;', 'Vente;\'-12;', '\'=Total;12;', '"\'@ Vente";12;']);
		$this->assertEquals(implode("\n", ['"+ Vente";12;', '"\'Vente";12;', 'Vente;\'-12;', '=Total;12;', '"\'@ Vente";12;']), RejeuLib::getSigAsArchived($csv, $archivedAt), 'seule l\'apostrophe en tête du libellé, devant +, - ou =');

	}

	/**
	 * Le 747 que 7ea54b4fff fait passer des subventions d'exploitation aux autres produits d'exploitation se remet à
	 * sa place sur une archive plus ancienne : seules les lignes 19, 22 et 23 bougent, du montant du 747. Le
	 * contre-exemple de la relecture, un montant faux en ligne 30 sur l'archive du 09/10, sort en régression.
	 */
	public function testSigGrantUndone(): void {

		$archivedAt = '2026-10-09 23:07:45';
		$csvArchived = trim(\util\CsvLib::toCsv(\financialYear\ArchiveDocumentLib::getSigDocument($this->sigValues(TRUE))));
		$values = $this->sigValues(FALSE);

		$this->assertEquals([19, 22, 23], [$this->sigLine(\overview\SigLib::SUBVENTIONS_EXPLOITATION), $this->sigLine(\overview\SigLib::EBE), $this->sigLine(\overview\SigLib::AUTRES_PRODUITS_EXPLOITATION)], 'subventions, EBE et autres produits sont les lignes 19, 22 et 23');

		$linesBefore = explode("\n", trim(\util\CsvLib::toCsv(\financialYear\ArchiveDocumentLib::getSigDocument($values))));
		$linesAfter = explode("\n", trim(\util\CsvLib::toCsv(\financialYear\ArchiveDocumentLib::getSigDocument(RejeuLib::getSigGrantUndone($values, 405.0)))));
		$this->assertEquals([19, 22, 23], array_map(fn($index) => $index + 1, array_keys(array_diff_assoc($linesBefore, $linesAfter))), 'remettre le 747 ne change que ces trois lignes');

		$undone = fn(array $values, float $grant) => \util\CsvLib::toCsv(\financialYear\ArchiveDocumentLib::getSigDocument(RejeuLib::getSigGrantUndone($values, $grant)));

		$this->assertEquals(NULL, $this->sigGap($undone($values, 405.0), $csvArchived, $archivedAt), 'le 747 remis : aucun écart');

		$gap = $this->sigGap($undone($values, 400.0), $csvArchived, $archivedAt);
		$this->assertEquals('sig.ligne19', $gap['key'], 'un écart d\'un autre montant que le 747 : la ligne 19');
		$this->assertEquals(RejeuLib::REGRESSION, $gap['class'], 'régression présumée');

		$this->assertEquals(30, $this->sigLine(\overview\SigLib::QP_RESULTAT_NEGATIF), 'la quote-part de résultat négative est la ligne 30');
		$gap = $this->sigGap($undone([\overview\SigLib::QP_RESULTAT_NEGATIF => 75.0] + $values, 405.0), $csvArchived, $archivedAt);
		$this->assertEquals('sig.ligne30', $gap['key'], 'un montant faux en ligne 30 : la ligne 30');
		$this->assertEquals(RejeuLib::REGRESSION, $gap['class'], 'régression présumée');

		$gap = $this->sigGap($undone([\overview\SigLib::SUBVENTIONS_EXPLOITATION => 4700.0] + $values, 405.0), $csvArchived, $archivedAt);
		$this->assertEquals('sig.ligne19', $gap['key'], 'un 74 faux sur la ligne 19 elle-même');
		$this->assertEquals(RejeuLib::REGRESSION, $gap['class'], 'régression présumée');

	}

	/**
	 * La régénération d'une archive des SIG lue sur le journal : le 747 n'est remis dans les subventions
	 * d'exploitation que sur une archive antérieure au 16/10, du montant que porte l'exercice de l'archive, pas
	 * un autre exercice.
	 */
	public function testSigAsArchivedFromJournal(): void {

		[$eFinancialYear] = $this->stageSigGrant(1986);

		$values = \overview\SigLib::compute($eFinancialYear);
		$this->assertEquals(405.0, $values[\overview\SigLib::AUTRES_PRODUITS_EXPLOITATION], 'le 747 de l\'exercice est dans les autres produits d\'exploitation');

		$csv = fn(array $values) => trim(\util\CsvLib::toCsv(\financialYear\ArchiveDocumentLib::getSigDocument($values)));

		$this->assertEquals($csv($values), RejeuLib::generateSigAsArchived($eFinancialYear, '2026-10-17 08:00:00'), 'une archive postérieure au 16/10 : rien n\'est défait');
		$this->assertEquals($csv($values), RejeuLib::generateSigAsArchived($eFinancialYear, RejeuLib::SIG_GRANT_AT), 'une archive de l\'instant du commit non plus');
		$this->assertEquals($csv(RejeuLib::getSigGrantUndone($values, 405.0)), RejeuLib::generateSigAsArchived($eFinancialYear, '2026-10-09 23:07:45'), 'une archive du 09/10 : les 405 du 747 de l\'exercice, et pas les 100 de l\'autre exercice, reviennent dans les subventions');

	}

	/**
	 * Deux exercices au plan agricole : le premier porte 5 012,53 au 74 dont 405 au 747, le second 100 au
	 * 747, pour qu'une lecture du 747 hors de l'exercice de l'archive se voie.
	 */
	private function stageSigGrant(int $year): array {

		$eUser = $this->setMemberOnline();

		$properties = [
			'accountingMode' => FinancialYear::ACCOUNTING,
			'accountingType' => FinancialYear::ACCRUAL,
			'plan' => FinancialYear::AGRICULTURAL,
			'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		];

		$eFinancialYear = FinancialYearLib::initializeFirst($this->eStructure, ['startDate' => $year.'-01-01', 'endDate' => $year.'-12-31'] + $properties, origin: 'onboarding');
		$eFinancialYearOther = FinancialYearLib::initializeFirst($this->eStructure, ['startDate' => ($year + 1).'-01-01', 'endDate' => ($year + 1).'-12-31'] + $properties, origin: 'onboarding');

		$eJournalCodeOd = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach([
			[$eFinancialYear, '706', '70600000', \journal\Operation::CREDIT, 5620.00],
			[$eFinancialYear, '740', '74000000', \journal\Operation::CREDIT, 4607.53],
			[$eFinancialYear, '747', '74700000', \journal\Operation::CREDIT, 405.00],
			[$eFinancialYear, '139', '13900000', \journal\Operation::DEBIT, 405.00],
			[$eFinancialYear, '512', '51200000', \journal\Operation::DEBIT, 10227.53],
			[$eFinancialYearOther, '747', '74700000', \journal\Operation::CREDIT, 100.00],
			[$eFinancialYearOther, '139', '13900000', \journal\Operation::DEBIT, 100.00],
		] as [$eFinancialYearOperation, $accountNumber, $accountLabel, $type, $amount]) {

			// Le décor ne pose que les soldes par compte que SigLib::compute() lit : build() vérifierait les champs de la
			// saisie d'une écriture (tiers, TVA, pièce), dont la lecture des SIG ne dépend pas. Chaque exercice s'équilibre.
			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYearOperation,
				'journalCode' => $eJournalCodeOd,
				'accountNumber' => $accountNumber,
				'accountLabel' => $accountLabel,
				'date' => $eFinancialYearOperation['endDate'],
				'description' => 'Décor rejeu',
				'document' => 'D-rejeu',
				'documentDate' => $eFinancialYearOperation['endDate'],
				'amount' => $amount,
				'type' => $type,
				'hash' => $hash,
				'createdBy' => $eUser,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		return [$eFinancialYear, $eFinancialYearOther];

	}

	public function testRunCheck(): void {

		$played = fn(array &$result) => $result['gaps'][] = 'joué';

		$result = ['gaps' => [], 'errors' => []];
		RejeuLib::runCheck($result, RejeuLib::FEC, [RejeuLib::FEC], fn() => FALSE, $played);
		$this->assertEquals([], $result['gaps'], 'la lecture seule perdue, le contrôle ne joue pas');
		$this->assertEquals([RejeuLib::FEC.' lecture-seule-perdue'], $result['errors'], 'et la perte se compte en erreur');

		RejeuLib::runCheck($result, RejeuLib::FEC, [RejeuLib::FEC], fn() => TRUE, $played);
		$this->assertEquals(['joué'], $result['gaps'], 'sous la lecture seule, il joue');

		RejeuLib::runCheck($result, RejeuLib::VAT, [RejeuLib::FEC], fn() => TRUE, $played);
		$this->assertEquals(['joué'], $result['gaps'], 'un contrôle non demandé ne joue pas');

	}

	public function testIntendedRules(): void {

		foreach(RejeuLib::INTENDED_RULES as $index => $rule) {
			$this->assertEquals(1, preg_match('/^[0-9a-f]{40}$/', $rule['commit']), 'entrée '.$index.' : un commit entier');
			$this->assertEquals(1, preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}:\d{2})?$/', $rule['date']), 'entrée '.$index.' : une date de commit');
			$this->assertTrue(in_array($rule['check'], RejeuLib::CHECKS, TRUE), 'entrée '.$index.' : un contrôle connu');
			$this->assertTrue($rule['keys'] !== [], 'entrée '.$index.' : au moins une clé, une entrée ne couvre jamais tout un contrôle');
		}

	}

	public function testChecks(): void {

		$this->assertEquals([RejeuLib::OPENING, RejeuLib::RESULT], RejeuLib::getChecks([RejeuLib::RESULT]), 'le résultat demandé seul fait jouer les à-nouveaux, qui le portent');
		$this->assertEquals([RejeuLib::FEC, RejeuLib::FEC_ORDER], RejeuLib::getChecks([RejeuLib::FEC_ORDER]), 'l\'ordre des numéros fait jouer le FEC');
		$this->assertEquals([RejeuLib::VAT], RejeuLib::getChecks([RejeuLib::VAT]), 'un contrôle autonome joue seul');
		$this->assertEquals(NULL, RejeuLib::getChecks([RejeuLib::VAT, 'tvaa']), 'un nom inconnu arrête, il ne s\'écarte pas sans le dire');

	}

	public function testReprise(): void {

		$this->assertTrue(RejeuLib::isReprise(1, 0, 0), 'un import terminé');
		$this->assertTrue(RejeuLib::isReprise(0, 10, 6), 'plus de la moitié des lignes importées');
		$this->assertFalse(RejeuLib::isReprise(0, 10, 5), 'la moitié tout juste ne suffit pas');
		$this->assertFalse(RejeuLib::isReprise(0, 0, 0), 'un exercice vide');

	}

	public function testHasDatabase(): void {

		$this->assertTrue(RejeuLib::hasDatabase($this->eStructure), 'la structure du décor a sa base');

		// Un identifiant qu'aucune structure ne porte : sa base n'existe sur aucun serveur
		$this->assertFalse(RejeuLib::hasDatabase(new \structure\Structure(['id' => 2147483647])), 'une structure sans base se compte à part, sans ligne ERREUR');

	}

	/**
	 * Une ligne de proposition tenue en mémoire, avec ce que getEntryBalanceCorrections() lit.
	 */
	private function proposal(string $accountLabel, float $amount, ?string $entryKey, string $entryRule, float $entryHtRatio = 1.0): \journal\Operation {

		return new \journal\Operation([
			'accountLabel' => $accountLabel,
			'type' => \journal\Operation::DEBIT,
			'amount' => $amount,
			'entryKey' => $entryKey,
			'entryRule' => $entryRule,
			'entryProposed' => $amount,
			'entryHtRatio' => $entryHtRatio,
		]);

	}

	public function testEntryBalanceCorrections(): void {

		$cOperationProposal = new \Collection([
			$this->proposal('31000000', 1000.0, 'stock-31000000', EntryBalanceLib::RULE_STOCK),
			$this->proposal('41100000', 50.0, NULL, EntryBalanceLib::RULE_RECEIVABLE),
			$this->proposal('41100000', 120.0, 'receivable-1', EntryBalanceLib::RULE_RECEIVABLE, 100 / 120),
			$this->proposal('41100000', 60.0, 'receivable-2', EntryBalanceLib::RULE_RECEIVABLE),
		]);

		$this->assertEquals([], RejeuLib::getEntryBalanceCorrections($cOperationProposal, ['31000000' => -1000.0, '41100000' => -230.0]), 'une ouverture écrite telle que proposée n\'a aucune correction');

		$this->assertEquals(['stock-31000000' => 600.0], RejeuLib::getEntryBalanceCorrections($cOperationProposal, ['31000000' => -600.0]), 'un stock prend la valeur que porte son compte');
		$this->assertEquals(['stock-31000000' => 0.0], RejeuLib::getEntryBalanceCorrections($cOperationProposal, []), 'un stock retenu à zéro n\'a plus de ligne');
		$this->assertEquals([], RejeuLib::getEntryBalanceCorrections($cOperationProposal, ['31000000' => 10.0]), 'un stock au crédit n\'est pas une valeur retenue');

		$corrections = RejeuLib::getEntryBalanceCorrections($cOperationProposal, ['31000000' => -1000.0, '49100000' => 37.92]);
		$this->assertEquals(['receivable-1'], array_keys($corrections), 'la dépréciation va à la première créance corrigeable, pas à la créance saisie à la main');
		$this->assertEquals(37.92, round((120.0 - $corrections['receivable-1']) * 100 / 120, 2), 'applyCorrections() en retrouve la dépréciation hors taxes au centime');

		$corrections = RejeuLib::getEntryBalanceCorrections($cOperationProposal, ['31000000' => -1000.0, '49100000' => 130.0]);
		$this->assertEquals(['receivable-1', 'receivable-2'], array_keys($corrections), 'au-delà de la part hors taxes d\'une créance, la suivante porte le reste');
		$this->assertEquals([0.0, 30.0], [round($corrections['receivable-1'], 2), round($corrections['receivable-2'], 2)], 'la première retenue à zéro, la seconde à 30');

		$corrections = RejeuLib::getEntryBalanceCorrections($cOperationProposal, ['31000000' => -1000.0, '49100000' => 500.0]);
		$this->assertEquals([0.0, 0.0], [round($corrections['receivable-1'], 2), round($corrections['receivable-2'], 2)], 'un 491 qu\'aucune créance ne porte en entier ne les fait pas descendre sous zéro');

		$this->assertEquals([], RejeuLib::getEntryBalanceCorrections($cOperationProposal, ['31000000' => -1000.0, '49100000' => -20.0]), 'un 491 au débit n\'est pas une dépréciation');

	}

	/**
	 * Un micro-BA tenu en compta complète, clos, puis un premier exercice au réel en trésorerie : un stock et une
	 * créance constatée à la clôture, au journal extournable, tous deux corrigeables, et une créance saisie à la
	 * main, qui ne l'est pas.
	 */
	private function stageEntryBalance(int $year): array {

		$eUser = $this->setMemberOnline();

		$fw = new \FailWatch();

		$eJournalCodeReversable = new \journal\JournalCode();
		$eJournalCodeReversable->build(\journal\JournalCodeLib::getPropertiesCreate(), ['code' => 'CST', 'name' => 'Constatations', 'isReversable' => TRUE]);

		$fw->validate();

		\journal\JournalCodeLib::create($eJournalCodeReversable);

		$properties = [
			'accountingMode' => FinancialYear::ACCOUNTING,
			'accountingType' => FinancialYear::CASH,
			'plan' => FinancialYear::AGRICULTURAL,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		];

		$eFinancialYearPrevious = FinancialYearLib::initializeFirst($this->eStructure, ['startDate' => $year.'-01-01', 'endDate' => $year.'-12-31', 'taxSystem' => FinancialYear::MICRO_BA] + $properties, origin: 'onboarding');
		$eFinancialYearNext = FinancialYearLib::initializeFirst($this->eStructure, ['startDate' => ($year + 1).'-01-01', 'endDate' => ($year + 1).'-12-31', 'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE] + $properties, origin: 'onboarding');

		$eJournalCodeOd = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		$hashWrite = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$hashAccrual = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ACCRUAL);

		foreach([
			['31', '31000000', \journal\Operation::DEBIT, 1000.00, $hashWrite, $eJournalCodeOd],
			['108', '10800000', \journal\Operation::CREDIT, 1000.00, $hashWrite, $eJournalCodeOd],
			['512', '51200000', \journal\Operation::DEBIT, 500.00, $hashWrite, $eJournalCodeOd],
			['706', '70600000', \journal\Operation::CREDIT, 500.00, $hashWrite, $eJournalCodeOd],
			['411', '41100000', \journal\Operation::DEBIT, 100.00, $hashAccrual, $eJournalCodeReversable],
			['706', '70600000', \journal\Operation::CREDIT, 100.00, $hashAccrual, $eJournalCodeReversable],
			['411', '41100000', \journal\Operation::DEBIT, 50.00, $hashWrite, $eJournalCodeOd],
			['108', '10800000', \journal\Operation::CREDIT, 50.00, $hashWrite, $eJournalCodeOd],
		] as [$accountNumber, $accountLabel, $type, $amount, $hash, $eJournalCode]) {

			// Le décor pose les écritures d'un exercice déjà clos, que la saisie refuserait : build() y vérifierait
			// la date dans un exercice ouvert et l'équilibre de chaque pièce, que ce décor équilibre dans son ensemble.
			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYearPrevious,
				'journalCode' => $eJournalCode,
				'accountNumber' => $accountNumber,
				'accountLabel' => $accountLabel,
				'date' => $year.'-12-31',
				'description' => 'Décor rejeu',
				'document' => 'D-rejeu',
				'documentDate' => $year.'-12-31',
				'amount' => $amount,
				'type' => $type,
				'hash' => $hash,
				'createdBy' => $eUser,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		// La clôture passe les refus de `ClosingLib::CLOSE_REFUSALS`, que ce décor n'a pas à rejouer : seul compte
		// l'état clos.
		FinancialYear::model()->update($eFinancialYearPrevious, ['status' => FinancialYear::CLOSE, 'closeDate' => ($year + 1).'-02-01']);
		$eFinancialYearPrevious['status'] = FinancialYear::CLOSE;
		$eFinancialYearPrevious['closeDate'] = ($year + 1).'-02-01';

		return [$eFinancialYearPrevious, $eFinancialYearNext];

	}

	/**
	 * createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas.
	 */
	private function setMemberOnline(): \user\User {

		$eUser = \user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get();

		\user\ConnectionLib::setOnline($eUser);

		return $eUser;

	}

	/**
	 * Un livre des recettes au micro-BA, clos, assujetti ou non, puis un premier exercice au réel, tenu en trésorerie
	 * ou à l'engagement, et deux comptes bancaires sur le même numéro, comme le décor de EntryBalanceBookFixtureTest.
	 */
	private function stageBookEntryBalance(int $year, bool $hasVat, string $accountingType = FinancialYear::CASH): array {

		$this->setMemberOnline();

		$cBankAccount = new \Collection();

		foreach([1, 2] as $position) {

			$eBankAccount = new \bank\BankAccount([
				'description' => 'Compte bancaire du rejeu '.$year.'-'.$position,
				'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS,
			]);

			\bank\BankAccountLib::create($eBankAccount);

			$cBankAccount->append($eBankAccount);

		}

		$financialYears = [];

		foreach([[$year, FinancialYear::MICRO_BA, FinancialYear::CASH_RECEIPTS, FinancialYear::CASH], [$year + 1, FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::ACCOUNTING, $accountingType]] as [$yearCreated, $taxSystem, $accountingMode, $accountingTypeCreated]) {

			$eFinancialYear = FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $yearCreated.'-01-01',
				'endDate' => $yearCreated.'-12-31',
				'taxSystem' => $taxSystem,
				'accountingMode' => $accountingMode,
				'accountingType' => $accountingTypeCreated,
				'plan' => FinancialYear::AGRICULTURAL,
				'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
			], origin: 'onboarding');

			$financialYears[] = FinancialYear::model()->select(FinancialYear::getSelection())->whereId($eFinancialYear['id'])->get();

		}

		[$eFinancialYearPrevious, $eFinancialYearNext] = $financialYears;

		if($hasVat) {

			$eConfiguration = $this->eStructure->conf();

			$fw = new \FailWatch();

			$eConfiguration->build(['hasVat'], ['hasVat' => '1']);

			$fw->validate();

			\structure\ConfigurationLib::updateHasVatForPeriod($eConfiguration, $eFinancialYearPrevious['startDate'], $eFinancialYearPrevious['endDate']);

		}

		// La clôture d'un livre n'écrit rien que l'ouverture lise : seul compte l'état clos.
		FinancialYear::model()->update($eFinancialYearPrevious, ['status' => FinancialYear::CLOSE, 'closeDate' => ($year + 1).'-02-01']);
		$eFinancialYearPrevious['status'] = FinancialYear::CLOSE;
		$eFinancialYearPrevious['closeDate'] = ($year + 1).'-02-01';

		FinancialYearLib::deleteCache($this->eStructure);

		return [$eFinancialYearPrevious, $eFinancialYearNext, $cBankAccount];

	}

	/**
	 * Les écarts du contrôle bilan-entree, tels que checkOpening() les compose, sur des à-nouveaux donnés.
	 */
	private function getEntryBalanceGaps(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYearNext, array $base): array {

		$cOperationProposal = OpeningLib::getRetainedEarningsToWrite($eFinancialYearPrevious, $eFinancialYearNext, 'rejeu');

		return RejeuLib::compareAmounts(RejeuLib::sumByAccount(RejeuLib::getEntryBalanceExpected($eFinancialYearPrevious, $eFinancialYearNext, $cOperationProposal, $base)), $base);

	}

	private function getOpeningBase(FinancialYear $eFinancialYearNext): array {

		return RejeuLib::sumByAccount(\journal\Operation::model()
			->select(['accountLabel', 'amount', 'type'])
			->whereFinancialYear($eFinancialYearNext)
			->whereIsOpening(TRUE)
			->getCollection());

	}

	/**
	 * Le stock retenu à 600 et la créance constatée de 100 retenue à 60 : l'ouverture écrit le 31 à 600, 40 au
	 * 491 et 440 au 108, que le rejeu attend. Une ligne qu'aucune correction n'explique reste un écart.
	 */
	public function testEntryBalanceWithCorrections(): void {

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->stageEntryBalance(1994);

		if($this->assertDecorPresent(EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $eFinancialYearNext), 'un bilan d\'entrée après un micro-BA en compta complète') === FALSE) {
			return;
		}

		$cOperationProposal = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);
		$keyProven = $cOperationProposal->find(fn($eOperation) => $eOperation['entryRule'] === EntryBalanceLib::RULE_RECEIVABLE and $eOperation['entryKey'] !== NULL)->first()['entryKey'] ?? NULL;

		if($this->assertDecorPresent($keyProven !== NULL, 'une créance corrigeable') === FALSE) {
			return;
		}

		$corrections = EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, ['amount' => ['stock-31000000' => '600', $keyProven => '60']]);

		OpeningLib::open($eFinancialYearPrevious, $eFinancialYearNext, [], $corrections);

		$base = $this->getOpeningBase($eFinancialYearNext);

		$this->assertEquals([-600.0, 40.0], [$base['31000000'] ?? 0.0, $base['49100000'] ?? 0.0], 'le décor : le stock à sa valeur retenue, l\'écart de la créance au 491');

		$this->assertEquals([], $this->getEntryBalanceGaps($eFinancialYearPrevious, $eFinancialYearNext, $base), 'une ouverture corrigée par la structure ne fait aucun écart');

		$this->assertEquals(['51200000'], array_column($this->getEntryBalanceGaps($eFinancialYearPrevious, $eFinancialYearNext, ['51200000' => $base['51200000'] - 10.0] + $base), 'key'), 'une ligne qu\'aucune correction n\'explique reste un écart, et seule');
		$this->assertEquals(['10800000'], array_column($this->getEntryBalanceGaps($eFinancialYearPrevious, $eFinancialYearNext, ['10800000' => $base['10800000'] + 5.0] + $base), 'key'), 'un compte de l\'exploitant qui ne suit pas les corrections reste un écart');
		$this->assertEquals(['10800000', '49100000'], array_column($this->getEntryBalanceGaps($eFinancialYearPrevious, $eFinancialYearNext, ['49100000' => 200.0] + $base), 'key'), 'un 491 au-delà de ce que les créances corrigeables portent reste un écart, et le 108 qui ne le suit pas');
		$this->assertEquals(['10800000'], array_column($this->getEntryBalanceGaps($eFinancialYearPrevious, $eFinancialYearNext, ['31000000' => -700.0] + $base), 'key'), 'un stock retenu autrement que le 108 ne le dit fait un écart au 108');

	}

	/**
	 * Une ouverture écrite telle que proposée : aucune correction relue, aucun écart.
	 */
	public function testEntryBalanceWithoutCorrections(): void {

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->stageEntryBalance(1998);

		OpeningLib::open($eFinancialYearPrevious, $eFinancialYearNext, [], []);

		$base = $this->getOpeningBase($eFinancialYearNext);

		$this->assertEquals([], $this->getEntryBalanceGaps($eFinancialYearPrevious, $eFinancialYearNext, $base), 'une ouverture sans correction ne fait aucun écart');
		$this->assertEquals(['10800000'], array_column($this->getEntryBalanceGaps($eFinancialYearPrevious, $eFinancialYearNext, ['10800000' => $base['10800000'] + 1.0] + $base), 'key'), 'un 108 écarté seul reste un écart');
		$this->assertEquals(['10800000'], array_column($this->getEntryBalanceGaps($eFinancialYearPrevious, $eFinancialYearNext, ['49100000' => 37.92] + $base), 'key'), 'un 491 que le 108 ne suit pas fait un écart au 108, le rejeu relisant le 491 comme une valeur saisie');

	}

	/**
	 * Après un livre des recettes, l'ouverture écrit les soldes bancaires et la TVA saisis, et le 108 qui les
	 * équilibre : un compte à découvert de 1 250,50 et l'autre positif de 300 sur le même 512, la TVA de 840 que
	 * l'État doit au 44567, puis chaque sens retourné, la TVA due au 44551. Assujetti ou non, l'exercice ouvert en
	 * trésorerie ou à l'engagement, le rejeu attend ce que la structure a saisi. Un 108 qui ne suit pas les saisies,
	 * ou une TVA écrite au compte de l'autre sens, reste un écart.
	 *
	 * Le parcours ne passe pas par eachRegime() : l'exercice précédent est toujours un livre des recettes, et l'axe
	 * qui reste à parcourir à côté de l'assujettissement est la tenue de l'exercice ouvert.
	 */
	public function testEntryBalanceAfterBook(): void {

		$year = 1830;

		foreach([FinancialYear::CASH, FinancialYear::ACCRUAL] as $accountingType) {

			foreach([TRUE, FALSE] as $hasVat) {

				foreach([
					[\journal\Operation::CREDIT, \journal\Operation::DEBIT, \journal\Operation::DEBIT],
					[\journal\Operation::DEBIT, \journal\Operation::CREDIT, \journal\Operation::CREDIT],
				] as [$typeFirst, $typeSecond, $typeVat]) {

					$label = $accountingType.', '.($hasVat ? 'assujettie' : 'non assujettie').', premier compte au '.$typeFirst.', TVA au '.$typeVat;

					[$eFinancialYearPrevious, $eFinancialYearNext, $cBankAccount] = $this->stageBookEntryBalance($year, $hasVat, $accountingType);
					$year += 3;

					if($this->assertDecorPresent(EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $eFinancialYearNext) and $eFinancialYearPrevious->isCashReceipts() and $eFinancialYearNext['accountingType'] === $accountingType, $label.' : un bilan d\'entrée après un livre des recettes, dans la tenue du cas') === FALSE) {
						return;
					}

					$cOperationProposal = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);

					$input = ['amount' => [], 'type' => []];
					$keysBank = [];

					foreach($cOperationProposal as $eOperation) {

						if($eOperation['eBankAccount']->empty()) {
							continue;
						}

						$input['amount'][$eOperation['entryKey']] = '0';
						$input['type'][$eOperation['entryKey']] = \journal\Operation::DEBIT;

						foreach($cBankAccount as $position => $eBankAccount) {
							if($eOperation['eBankAccount']->is($eBankAccount)) {
								$keysBank[$position] = $eOperation['entryKey'];
							}
						}

					}

					if($this->assertDecorPresent(count($keysBank) === 2, $label.' : les deux comptes bancaires du décor proposés') === FALSE) {
						return;
					}

					$input['amount'][$keysBank[0]] = '1250.50';
					$input['type'][$keysBank[0]] = $typeFirst;
					$input['amount'][$keysBank[1]] = '300';
					$input['type'][$keysBank[1]] = $typeSecond;

					if($hasVat) {
						$input['amount'][EntryBalanceLib::RULE_VAT] = '840';
						$input['type'][EntryBalanceLib::RULE_VAT] = $typeVat;
					}

					\structure\Structure::getConnected()['eFinancialYear'] = $eFinancialYearNext;

					OpeningLib::open($eFinancialYearPrevious, $eFinancialYearNext, [], EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input));

					$base = $this->getOpeningBase($eFinancialYearNext);

					$bank = ($typeFirst === \journal\Operation::CREDIT) ? 950.50 : -950.50;
					$vat = $hasVat ? (($typeVat === \journal\Operation::DEBIT) ? -840.0 : 840.0) : 0.0;
					$accountVat = ($typeVat === \journal\Operation::DEBIT) ? '44567000' : '44551000';

					$this->assertEquals([$bank, $vat, round(-$bank - $vat, 2)], [$base['51200000'] ?? 0.0, $base[$accountVat] ?? 0.0, $base['10800000'] ?? 0.0], $label.' : le décor, le 512 net des deux comptes, la TVA et le 108 qui les équilibre');

					$this->assertEquals([], $this->getEntryBalanceGaps($eFinancialYearPrevious, $eFinancialYearNext, $base), $label.' : une ouverture saisie par la structure ne fait aucun écart');

					$this->assertEquals(['10800000'], array_column($this->getEntryBalanceGaps($eFinancialYearPrevious, $eFinancialYearNext, ['10800000' => $base['10800000'] + 5.0] + $base), 'key'), $label.' : un 108 qui ne suit pas les saisies reste un écart');

					if($hasVat) {

						$accountVatOther = ($accountVat === '44567000') ? '44551000' : '44567000';
						$baseVatMoved = [$accountVatOther => $base[$accountVat]] + $base;
						unset($baseVatMoved[$accountVat]);

						$this->assertEquals(['44551000', '44567000'], array_column($this->getEntryBalanceGaps($eFinancialYearPrevious, $eFinancialYearNext, $baseVatMoved), 'key'), $label.' : une TVA écrite au compte de l\'autre sens reste un écart sur les deux comptes');

					}

				}

			}

		}

	}


	/**
	 * Un bien saisi au livre, sans dotation. Sans build() : le décor veut une fiche mise en service des années avant
	 * l'exercice ouvert, ce que le formulaire borne à l'exercice de la saisie (EntryBalanceBookFixtureTest, dont ce
	 * test n'hérite pas).
	 */
	private function createBookAsset(float $value, string $date): \asset\Asset {

		$eAsset = new \asset\Asset([
			'accountNumber' => '2154',
			'accountLabel' => \account\AccountLabelLib::pad('2154'),
			'value' => $value,
			'residualValue' => 0.0,
			'description' => 'Bien du rejeu',
			'economicMode' => \asset\Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => \asset\Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => FALSE,
			'acquisitionVat' => FALSE,
			'acquisitionDate' => $date,
			'startDate' => $date,
			'status' => \asset\Asset::ONGOING,
			'createdBy' => \user\ConnectionLib::getOnline(),
		]);

		\asset\Asset::model()->insert($eAsset);

		return \asset\AssetLib::getById($eAsset['id']);

	}

	/**
	 * Le contrôle bilan-entree tel que le rejeu le joue (runCheck()) : ses écarts et ses erreurs.
	 */
	private function runEntryBalanceCheck(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYearNext, array $base): array {

		$result = ['gaps' => [], 'errors' => []];

		RejeuLib::runCheck($result, 'bilan-entree', ['bilan-entree'], fn() => TRUE, function(array &$result) use($eFinancialYearPrevious, $eFinancialYearNext, $base) {
			$result['gaps'] = $this->getEntryBalanceGaps($eFinancialYearPrevious, $eFinancialYearNext, $base);
		});

		return $result;

	}

	/**
	 * Un matériel de 1 200 mis en service deux ans avant le passage au réel, repris sur 36 mois restants : sa durée
	 * ne vit que sur sa fiche, que l'ouverture réécrit sur 60 mois. Retenu à sa valeur proposée (720, article 38
	 * sexdecies L de l'annexe III au CGI : 1 200 x 36 / 60), le rejeu compare l'ouverture sans erreur et n'y trouve
	 * aucun écart. Une fiche que l'ouverture n'a pas reprise ne fait pas d'erreur non plus : la ligne du bien sort en
	 * écart.
	 */
	public function testEntryBalanceAfterBookAsset(): void {
		$this->checkEntryBalanceAfterBookAsset(NULL, 'bien à sa valeur proposée');
	}

	/**
	 * Le même bien retenu sous sa valeur proposée, à 600 : la fiche porte le cumul qui le laisse, et le rejeu
	 * attend 600 au 28x.
	 */
	public function testEntryBalanceAfterBookAssetLowered(): void {
		$this->checkEntryBalanceAfterBookAsset('600', 'bien retenu sous sa valeur proposée');
	}

	/**
	 * Un cas par méthode : un bien d'un tour précédent, mis en service avant le livre suivant, y serait repris aussi.
	 */
	private function checkEntryBalanceAfterBookAsset(?string $retained, string $label): void {

		$year = 1700;

		[$eFinancialYearPrevious, $eFinancialYearNext] = $this->stageBookEntryBalance($year, FALSE);
		$eAsset = $this->createBookAsset(1200.00, ($year - 1).'-01-01');

		$cOperationProposal = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYearNext);
		$eOperationAsset = $cOperationProposal->find(fn($eOperation) => $eOperation['eAsset']->is($eAsset))->first() ?? new \journal\Operation();

		if($this->assertDecorPresent($eOperationAsset->notEmpty() and $eOperationAsset['entryKey'] !== NULL and $eOperationAsset['entryElapsed'] === 24, $label.' : le bien repris après deux ans de service') === FALSE) {
			return;
		}

		$input = ['amount' => [], 'type' => [], 'duration' => [$eOperationAsset['entryKey'] => '36']];

		foreach($cOperationProposal as $eOperation) {
			if($eOperation['eBankAccount']->notEmpty()) {
				$input['amount'][$eOperation['entryKey']] = '0';
				$input['type'][$eOperation['entryKey']] = \journal\Operation::DEBIT;
			}
		}

		if($retained !== NULL) {
			$input['amount'][$eOperationAsset['entryKey']] = $retained;
		}

		\structure\Structure::getConnected()['eFinancialYear'] = $eFinancialYearNext;

		OpeningLib::open($eFinancialYearPrevious, $eFinancialYearNext, [], EntryBalanceLib::buildCorrections($eFinancialYearPrevious, $eFinancialYearNext, $input));

		$base = $this->getOpeningBase($eFinancialYearNext);
		$accountLabelAmortization = \account\AccountLabelLib::pad(\account\AccountLabelLib::getAmortizationClassFromClass('2154'));

		$this->assertEquals([-1200.0, ($retained === NULL) ? 480.0 : 600.0, 60], [$base['21540000'] ?? 0.0, $base[$accountLabelAmortization] ?? 0.0, \asset\AssetLib::getById($eAsset['id'])['fiscalDuration']], $label.' : le décor, le bien à sa valeur d\'origine, l\'écart au 28x, la fiche sur 60 mois');

		$this->assertEquals(['gaps' => [], 'errors' => []], $this->runEntryBalanceCheck($eFinancialYearPrevious, $eFinancialYearNext, $base), $label.' : le rejeu relit la durée sur la fiche, sans erreur ni écart');

		// La fiche défaite après l'ouverture, sans build() : c'est l'état d'une fiche que l'ouverture n'a pas reprise,
		// créée ou remise à zéro depuis, que le produit ne fabrique pas d'un geste
		\asset\Asset::model()->update($eAsset, ['resumeDate' => NULL]);

		$result = $this->runEntryBalanceCheck($eFinancialYearPrevious, $eFinancialYearNext, $base);

		$this->assertEquals([[], TRUE], [$result['errors'], in_array($accountLabelAmortization, array_column($result['gaps'], 'key'), TRUE)], $label.' : une fiche que l\'ouverture n\'a pas reprise sort en écart au 28x, sans erreur');


	}

	/**
	 * Un compte bancaire et un cahier de caisse sur le même numéro, le compte bancaire à découvert de 500 et le cahier
	 * à 200 : le 512 ouvert porte 300 au crédit. Le compte bancaire prend le reste, dans son sens, et le cahier garde
	 * son solde ; si le cahier le prenait, il recevrait un montant négatif qu'il ne peut porter. Aucune base ne se lit :
	 * la répartition se juge sur ce que le rejeu poste.
	 */
	public function testEntryBalanceBookTreasurySameAccount(): void {

		$eOperationBank = new \journal\Operation([
			'accountLabel' => '51200000', 'type' => \journal\Operation::DEBIT, 'amount' => 0.0,
			'entryRule' => EntryBalanceLib::RULE_TREASURY, 'entryKey' => 'treasury-bank-1', 'entryProposed' => NULL, 'entryType' => \journal\Operation::DEBIT,
			'entryDuration' => NULL, 'entryDurationFromAsset' => FALSE,
			'eBankAccount' => new \bank\BankAccount(['id' => 1]), 'eRegister' => new \cash\Register(),
		]);

		$eOperationRegister = new \journal\Operation([
			'accountLabel' => '51200000', 'type' => \journal\Operation::DEBIT, 'amount' => 200.0,
			'entryRule' => EntryBalanceLib::RULE_TREASURY, 'entryKey' => 'treasury-cash-1', 'entryProposed' => NULL, 'entryType' => NULL,
			'entryDuration' => NULL, 'entryDurationFromAsset' => FALSE,
			'eBankAccount' => new \bank\BankAccount(), 'eRegister' => new \cash\Register(['id' => 1]),
		]);

		$input = RejeuLib::getEntryBalanceBookInput(new FinancialYear(), new FinancialYear(), new \Collection([$eOperationBank, $eOperationRegister]), ['51200000' => 300.0]);

		$this->assertEquals([['treasury-bank-1' => '500'], ['treasury-bank-1' => \journal\Operation::CREDIT]], [$input['amount'], $input['type']], 'le compte bancaire prend le découvert, le cahier garde son solde');

	}

}
?>
