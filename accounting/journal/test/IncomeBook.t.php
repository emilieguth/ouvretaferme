<?php
namespace journal;

/**
 * Le livre-journal des recettes d'une entreprise individuelle au micro-BA qui déclare une activité annexe.
 *
 * Le décor se monte sur F1 dans la transaction de la méthode : F1 est une EARL au réel, sans activité
 * annexe ni cahier de caisse, et chaque cas en fait l'entreprise individuelle au micro-BA qu'il lui faut.
 * Les recettes du décor portent des sous-comptes que le plan de F1 n'a pas (7079x, 7419x) et une
 * description propre au test, pour que les sommes ne lisent que ce que le cas a posé, à côté des
 * écritures de F1 qui tombent dans les mêmes sections.
 *
 * Lancement : dev/test package=journal file=IncomeBook
 */
class IncomeBookTest extends MicroBookFixtureTest {

	const YEAR = 2025;
	const DESCRIPTION = 'Recette du décor du livre-journal';

	const CLASS_SALES = '70791';
	const CLASS_SERVICES = '70792';
	const CLASS_NON_COMMERCIAL = '70793';
	const CLASS_SALES_UNCATEGORIZED = '70794';
	const CLASS_FURNISHED_CLASSIFIED = '70795';
	const CLASS_GRANT_ANCILLARY = '74191';

	public function testTheBookOpensOnlyToAnIndividualWithAnAncillaryActivity(): void {

		$this->setMicroBa(self::YEAR);

		$this->setAncillaryActivity(FALSE);
		$this->assertEquals([], IncomeBookLib::getYears(), 'sans activité annexe déclarée, aucune année');

		$this->setAncillaryActivity(TRUE);
		$this->assertEquals([self::YEAR], IncomeBookLib::getYears(), 'l\'exercice 2025 au micro-BA ouvre son année, et lui seul');

		$eFinancialYear = $this->financialYearByYear((string)self::YEAR);

		$this->updateFinancialYear($eFinancialYear, ['taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE]);
		$this->assertEquals([self::YEAR], IncomeBookLib::getYears(), 'au réel simplifié, l\'entreprise individuelle garde son livre-journal (CL-06)');

		$this->updateFinancialYear($eFinancialYear, ['taxSystem' => \financialYear\FinancialYear::BA_REEL_NORMAL]);
		$this->assertEquals([self::YEAR], IncomeBookLib::getYears(), 'au réel normal aussi');

		$this->updateFinancialYear($eFinancialYear, ['legalCategory' => 6598, 'taxSystem' => \financialYear\FinancialYear::MICRO_BA]);
		$this->assertEquals([], IncomeBookLib::getYears(), 'une EARL au micro-BA n\'a pas de livre-journal');

		$this->updateFinancialYear($eFinancialYear, ['legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, 'taxSystem' => \financialYear\FinancialYear::MICRO_ENTREPRISE]);
		$this->assertEquals([self::YEAR], IncomeBookLib::getYears(), 'la micro-entreprise ouvre l\'édition par sa propre porte');

	}

	/**
	 * Ce que lit chaque section, dans les deux régimes de tenue : les comptes agricoles, les ventes rangées en
	 * catégorie annexe, l'avoir en moins, et rien d'un 74 rangé en annexe. L'assujettissement ne change rien à l'édition, qui lit des
	 * montants d'écriture déjà hors taxe : il est parcouru pour le prouver.
	 */
	public function testEachSectionReadsItsAccounts(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setMicroBa(self::YEAR);
			$this->setAncillaryActivity(TRUE);

			$eFinancialYear = $this->financialYearByYear((string)self::YEAR);
			$this->updateFinancialYear($eFinancialYear, ['accountingMode' => $accountingMode]);

			$before = $this->getTotals();

			$this->createAccount(self::CLASS_SALES, $eFinancialYear, \account\Account::COMMERCIAL_SALES);
			$this->createAccount(self::CLASS_GRANT_ANCILLARY, $eFinancialYear, \account\Account::COMMERCIAL_SALES);

			$this->createOperation($eFinancialYear, '701', Operation::CREDIT, 100.0);
			$this->createOperation($eFinancialYear, '741', Operation::CREDIT, 50.0);
			$this->createOperation($eFinancialYear, '754', Operation::CREDIT, 20.0);
			$this->createOperation($eFinancialYear, '7587', Operation::CREDIT, 30.0);
			$this->createOperation($eFinancialYear, '747', Operation::CREDIT, 40.0);
			$this->createOperation($eFinancialYear, '757', Operation::CREDIT, 60.0);
			$this->createOperation($eFinancialYear, '7588', Operation::CREDIT, 70.0);
			$this->createOperation($eFinancialYear, '709', Operation::DEBIT, 10.0);
			$this->createOperation($eFinancialYear, self::CLASS_SALES, Operation::CREDIT, 80.0);
			$this->createOperation($eFinancialYear, self::CLASS_SALES, Operation::DEBIT, 15.0);
			$this->createOperation($eFinancialYear, self::CLASS_GRANT_ANCILLARY, Operation::CREDIT, 45.0);
			$this->createOperation($eFinancialYear, '701', Operation::CREDIT, 25.0, isOpening: TRUE);

			$after = $this->getTotals();

			$this->assertEquals(190.0, round($after[IncomeBookLib::AGRICULTURAL] - ($before[IncomeBookLib::AGRICULTURAL] ?? 0.0), 2), $regime.' : Agricole compte 701, 741, 754 et 7587, rabais du 709 déduit, sans 747, 757, 7588 ni à-nouveau');
			$this->assertEquals(65.0, round($after[\account\Account::COMMERCIAL_SALES] - ($before[\account\Account::COMMERCIAL_SALES] ?? 0.0), 2), $regime.' : l\'avoir vient en moins de sa section, et le 74191 rangé en annexe n\'y entre pas');

			$sections = IncomeBookLib::getSections(IncomeBookLib::getStartDate(self::YEAR), IncomeBookLib::getEndDate(self::YEAR), IncomeBookLib::getFinancialYears(self::YEAR));
			$cOperationGrant = $this->findMine($sections, self::CLASS_GRANT_ANCILLARY);
			$this->assertEquals(0, $cOperationGrant->count(), $regime.' : un 74 rangé en catégorie annexe n\'est lu par aucune section');

			$cOperationCreditNote = $this->findMine($sections, self::CLASS_SALES)->find(fn($eOperation) => $eOperation['type'] === Operation::DEBIT);
			$this->assertEquals(-15.0, $cOperationCreditNote->first()['income'], $regime.' : l\'avoir est en négatif à sa date');

			$this->assertEquals(array_values(array_intersect(IncomeBookLib::CATEGORIES, array_keys($sections))), array_keys($sections), $regime.' : les sections suivent l\'ordre de CATEGORIES');

			$this->assertEquals(
				$accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS ? \financialYear\FinancialYear::CASH_RECEIPTS : $eFinancialYear['accountingType'],
				IncomeBookLib::getTenure($this->financialYearByYear((string)self::YEAR)),
				$regime.' : la tenue suit le livre des recettes, sinon le type de comptabilité'
			);

		});

	}

	/**
	 * Ce que lit le livre d'une micro-entreprise : les comptes de la section agricole, dans une section à elle,
	 * le 709 en moins, le 747 dehors ; la part hors des ventes à part, pour qu'une structure au micro-BIC la
	 * retire (BOI-BIC-DECLA-10-10-20 § 1). Attendus posés à la main : 100 - 10 + 50 + 20 + 30 = 190, dont
	 * 50 + 20 + 30 = 100 hors ventes. Un compte de vente rangé garde sa section. Une année qui mêle le micro-BA
	 * et la micro-entreprise rend les deux sections, à l'écran comme au PDF.
	 */
	public function testTheMicroEntrepriseBookReadsItsIncome(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setAncillaryActivity(FALSE);

			$eFinancialYear = $this->financialYearByYear((string)self::YEAR);
			$this->updateFinancialYear($eFinancialYear, ['taxSystem' => \financialYear\FinancialYear::MICRO_ENTREPRISE, 'accountingMode' => $accountingMode]);

			$this->createAccount(self::CLASS_SALES, $eFinancialYear, \account\Account::COMMERCIAL_SALES);

			$before = $this->getSectionsOfYear();

			$this->createOperation($eFinancialYear, '701', Operation::CREDIT, 100.0);
			$this->createOperation($eFinancialYear, '709', Operation::DEBIT, 10.0);
			$this->createOperation($eFinancialYear, '741', Operation::CREDIT, 50.0);
			$this->createOperation($eFinancialYear, '754', Operation::CREDIT, 20.0);
			$this->createOperation($eFinancialYear, '7587', Operation::CREDIT, 30.0);
			$this->createOperation($eFinancialYear, '747', Operation::CREDIT, 40.0);
			$this->createOperation($eFinancialYear, '757', Operation::CREDIT, 60.0);
			$this->createOperation($eFinancialYear, self::CLASS_SALES, Operation::CREDIT, 80.0);

			$after = $this->getSectionsOfYear();

			$this->assertFalse(array_key_exists(IncomeBookLib::AGRICULTURAL, $after), $regime.' : aucune section agricole sur un exercice en micro-entreprise');
			$this->assertEquals(190.0, round($after[IncomeBookLib::MICRO_ENTREPRISE]['total'] - ($before[IncomeBookLib::MICRO_ENTREPRISE]['total'] ?? 0.0), 2), $regime.' : 701, 741, 754 et 7587, rabais du 709 déduit, sans 747 ni 757');
			$this->assertEquals(100.0, round($after[IncomeBookLib::MICRO_ENTREPRISE]['aid'] - ($before[IncomeBookLib::MICRO_ENTREPRISE]['aid'] ?? 0.0), 2), $regime.' : la part hors ventes, 741, 754 et 7587');
			$this->assertEquals(80.0, round($after[\account\Account::COMMERCIAL_SALES]['total'] - ($before[\account\Account::COMMERCIAL_SALES]['total'] ?? 0.0), 2), $regime.' : un compte de vente rangé fait sa section');
			$this->assertEquals(IncomeBookLib::MICRO_ENTREPRISE, array_key_first($after), $regime.' : la section de la micro-entreprise vient en tête');

			$book = IncomeBookLib::getBook(self::YEAR);
			$this->assertEquals(188700, $book['activities'][\overview\ThresholdLib::SALES_GOODS]['threshold'], $regime.' : le livre 2025 porte les seuils de 2025');

			// Un exercice décalé : la première moitié de 2025 au micro-BA, la seconde en micro-entreprise
			$eFinancialYear2026 = $this->financialYearByYear('2026');

			$this->updateFinancialYear($eFinancialYear, ['endDate' => '2025-06-30', 'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, 'taxSystem' => \financialYear\FinancialYear::MICRO_BA]);
			$this->updateFinancialYear($eFinancialYear2026, ['startDate' => '2025-07-01', 'taxSystem' => \financialYear\FinancialYear::MICRO_ENTREPRISE, 'accountingMode' => $accountingMode]);

			$eFinancialYear2026 = \financialYear\FinancialYearLib::getAll()[$eFinancialYear2026['id']];
			$this->createOperation($eFinancialYear2026, '701', Operation::CREDIT, 7.0, date: '2025-09-01');

			$book = IncomeBookLib::getBook(self::YEAR);

			$this->assertEquals([IncomeBookLib::MICRO_ENTREPRISE, IncomeBookLib::AGRICULTURAL, \account\Account::COMMERCIAL_SALES], array_keys($book['sections']), $regime.' : l\'année mixte rend les deux sections, et la catégorie rangée');
			// L'écran et le PDF se rendent sans lever : leur allure se juge dans Chrome
			$this->assertTrue(new IncomeBookUi()->getBook(\structure\StructureLib::getById($this->eStructure['id']), self::YEAR, $book) !== '', $regime.' : l\'écran de l\'année mixte se rend');
			$this->assertTrue(new IncomeBookUi()->getPdf(\structure\StructureLib::getById($this->eStructure['id']), self::YEAR, $book) !== '', $regime.' : le PDF de l\'année mixte se rend');

			// Les dates reviennent pour le régime suivant
			$this->updateFinancialYear($eFinancialYear2026, ['startDate' => '2026-01-01']);
			$this->updateFinancialYear($eFinancialYear, ['endDate' => '2025-12-31']);

		});

	}

	/**
	 * La micro-entreprise a sa porte : la case de l'activité annexe ne l'ouvre ni ne la ferme, la forme juridique
	 * n'est pas lue, et une structure hors de la liste bêta ne l'a pas.
	 */
	public function testTheMicroEntrepriseGateIsItsOwn(): void {

		$eFinancialYear = $this->financialYearByYear((string)self::YEAR);

		$this->updateFinancialYear($eFinancialYear, ['legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_AUTRE, 'taxSystem' => \financialYear\FinancialYear::MICRO_ENTREPRISE]);

		$this->setAncillaryActivity(FALSE);
		$this->assertEquals([self::YEAR], IncomeBookLib::getYears(), 'sans activité annexe, une association en micro-entreprise ouvre son année');

		$this->setAncillaryActivity(TRUE);
		$this->assertEquals([self::YEAR], IncomeBookLib::getYears(), 'la case de l\'activité annexe n\'y change rien');

		$this->assertTrue(\financialYear\FinancialYear::isMicroEntrepriseOpenForStructure($this->eStructure), 'F1 est dans la liste bêta');
		$this->assertFalse(\financialYear\FinancialYear::isMicroEntrepriseOpenForStructure(new \structure\Structure(['id' => \structure\FixtureLib::F7])), 'une structure hors de la liste ne l\'a pas');

		$this->updateFinancialYear($eFinancialYear, ['taxSystem' => \financialYear\FinancialYear::MICRO_BA]);
		$this->assertEquals([], IncomeBookLib::getYears(), 'une association au micro-BA reste hors du livre');

	}

	/**
	 * Hors de la liste bêta, une micro-entreprise n'atteint ni le livre ni le registre, que leurs routes et leurs PDF
	 * refusent faute d'année. La porte ne lit que l'id de la structure connectée : un id hors de la liste la ferme le
	 * temps du cas, la base restant celle de F1.
	 */
	public function testAMicroEntrepriseOutsideTheBetaHasNoBook(): void {

		$this->setAncillaryActivity(FALSE);
		$this->updateFinancialYear($this->financialYearByYear((string)self::YEAR), ['taxSystem' => \financialYear\FinancialYear::MICRO_ENTREPRISE]);

		$this->assertEquals([self::YEAR], IncomeBookLib::getYears(), 'dans la liste, le livre ouvre son année');
		$this->assertEquals([self::YEAR], PurchaseBookLib::getYears(), 'dans la liste, le registre ouvre son année');

		$eStructure = \structure\Structure::getConnected();
		\structure\Structure::setConnected(new \structure\Structure(['id' => PHP_INT_MAX]));

		try {
			$this->assertEquals([], IncomeBookLib::getYears(), 'hors de la liste, le livre n\'a aucune année');
			$this->assertEquals([], PurchaseBookLib::getYears(), 'hors de la liste, le registre n\'a aucune année');
		} finally {
			\structure\Structure::setConnected($eStructure);
		}

	}

	/**
	 * La clôture d'une micro-entreprise au livre des recettes fige son livre et son registre, que l'année n'ait ni
	 * compte rangé ni activité annexe : `ClosingLib::getBooksMadeFinal()`, que seule cette clôture appelle, les rend
	 * dès que l'année n'est plus provisoire.
	 */
	public function testAMicroEntrepriseClosingFreezesItsBooks(): void {

		$this->setAncillaryActivity(FALSE);

		$eFinancialYear = $this->financialYearByYear((string)self::YEAR);
		$this->updateFinancialYear($eFinancialYear, ['taxSystem' => \financialYear\FinancialYear::MICRO_ENTREPRISE, 'accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS, 'status' => \financialYear\FinancialYear::OPEN, 'closeDate' => NULL]);

		$this->assertEquals([], \financialYear\ClosingLib::getBooksMadeFinal($this->financialYearByYear((string)self::YEAR)), 'exercice ouvert : rien de définitif');

		// La clôture passe d'ordinaire par ClosingLib, qui écrit les à-nouveaux : le décor ne veut que l'état clos
		$this->updateFinancialYear($eFinancialYear, ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => '2026-01-15']);

		$this->assertEquals(
			[\financialYear\Document::getYearlyType(\financialYear\DocumentLib::INCOME_BOOK, self::YEAR), \financialYear\Document::getYearlyType(\financialYear\DocumentLib::PURCHASE_BOOK, self::YEAR)],
			\financialYear\ClosingLib::getBooksMadeFinal($this->financialYearByYear((string)self::YEAR)),
			'exercice clos : le livre et le registre deviennent définitifs'
		);

	}

	/**
	 * Une vente de 1 000 € livrée le 15/12 et encaissée le 10/01, en comptabilité complète tenue en
	 * trésorerie : la créance constatée à la clôture n'est pas une recette, ni son extourne à
	 * l'ouverture suivante ; seul l'encaissement l'est. Chaque écriture se lit à part, l'extourne
	 * annulant sinon la constatation dans la somme.
	 */
	public function testAccrualEntriesAreNotIncome(): void {

		$this->setMicroBa(self::YEAR);
		$this->setAncillaryActivity(TRUE);

		$eFinancialYear = $this->financialYearByYear((string)self::YEAR);
		$this->updateFinancialYear($eFinancialYear, ['accountingMode' => \financialYear\FinancialYear::ACCOUNTING, 'accountingType' => \financialYear\FinancialYear::CASH]);

		$income = fn(array $before) => round(($this->getTotals()[IncomeBookLib::AGRICULTURAL] ?? 0.0) - ($before[IncomeBookLib::AGRICULTURAL] ?? 0.0), 2);

		$before = $this->getTotals();

		$this->createOperation($eFinancialYear, '701', Operation::CREDIT, 1000.0, date: self::YEAR.'-12-31', hash: OperationLib::generateHash(JournalSetting::HASH_LETTER_ACCRUAL));
		$this->assertEquals(0.0, $income($before), 'la créance constatée au 31/12 n\'est pas une recette de l\'année');

		$this->createOperation($eFinancialYear, '701', Operation::DEBIT, 1000.0, date: self::YEAR.'-01-01', hash: OperationLib::generateHash(JournalSetting::HASH_LETTER_ACCRUAL.JournalSetting::HASH_LETTER_RETAINED));
		$this->assertEquals(0.0, $income($before), 'son extourne à l\'ouverture n\'en retire rien');

		$this->createOperation($eFinancialYear, '701', Operation::CREDIT, 1000.0, date: self::YEAR.'-01-10');
		$this->assertEquals(1000.0, $income($before), 'l\'encaissement du 10/01 est la recette');

	}

	/**
	 * Au réel, la section agricole reste, sans sa case ni ce qui en accompagne le report, à l'écran comme au
	 * PDF ; les sections annexes gardent la leur. Au micro-BA, la case 5XB revient (B4-A7).
	 */
	public function testTheAgriculturalSectionHasNoBoxAtReal(): void {

		$this->setMicroBa(self::YEAR);
		$this->setAncillaryActivity(TRUE);

		$eFinancialYear = $this->financialYearByYear((string)self::YEAR);

		$this->createAccount(self::CLASS_SALES, $eFinancialYear, \account\Account::COMMERCIAL_SALES);
		$this->createOperation($eFinancialYear, '701', Operation::CREDIT, 100.0);
		$this->createOperation($eFinancialYear, self::CLASS_SALES, Operation::CREDIT, 80.0);

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		foreach([\financialYear\FinancialYear::MICRO_BA => TRUE, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE => FALSE] as $taxSystem => $hasBox) {

			$this->updateFinancialYear($eFinancialYear, ['taxSystem' => $taxSystem, 'accountingType' => \financialYear\FinancialYear::ACCRUAL, 'accountingMode' => \financialYear\FinancialYear::ACCOUNTING]);

			$book = IncomeBookLib::getBook(self::YEAR);
			$this->assertEquals($hasBox === FALSE, $book['isReal'], $taxSystem.' : l\'année se lit au réel dès qu\'un de ses exercices n\'est pas au micro-BA');
			$this->assertTrue(array_key_exists(IncomeBookLib::AGRICULTURAL, $book['sections']), $taxSystem.' : la section agricole reste');

			$screen = new IncomeBookUi()->getBook(\structure\StructureLib::getById($this->eStructure['id']), self::YEAR, $book);

			$this->assertEquals($hasBox, str_contains($screen, IncomeBookLib::BOXES[IncomeBookLib::AGRICULTURAL][0]), $taxSystem.', écran : case '.IncomeBookLib::BOXES[IncomeBookLib::AGRICULTURAL][0]);

			$pdf = new IncomeBookUi()->getPdf($eStructure, self::YEAR, $book);

			foreach(IncomeBookLib::BOXES[IncomeBookLib::AGRICULTURAL] as $box) {
				$this->assertEquals($hasBox, str_contains($pdf, $box), $taxSystem.', PDF : case '.$box);
			}

			$this->assertTrue(str_contains($pdf, IncomeBookLib::BOXES[\account\Account::COMMERCIAL_SALES][0]), $taxSystem.', PDF : la section annexe garde sa case');
			$this->assertEquals($hasBox, str_contains($pdf, 'est tenue à l\'engagement'), $taxSystem.', PDF : au réel, la section agricole ne signale pas la datation par la facture, que le bénéfice réel suit');

		}

	}

	/**
	 * Le meublé classé et les chambres d'hôtes ont leur section, après les services : les services se déclarent en
	 * 5KP, ces locations en 5NJ (2042 C PRO n° 11222*28, page 4), donc leurs totaux ne se mêlent pas.
	 */
	public function testFurnishedClassifiedHasItsOwnSection(): void {

		$this->setMicroBa(self::YEAR);
		$this->setAncillaryActivity(TRUE);

		$eFinancialYear = $this->financialYearByYear((string)self::YEAR);

		$this->createAccount(self::CLASS_SERVICES, $eFinancialYear, \account\Account::COMMERCIAL_SERVICES);
		$this->createAccount(self::CLASS_FURNISHED_CLASSIFIED, $eFinancialYear, \account\Account::COMMERCIAL_FURNISHED_CLASSIFIED);

		$this->createOperation($eFinancialYear, self::CLASS_SERVICES, Operation::CREDIT, 90.0);
		$this->createOperation($eFinancialYear, self::CLASS_FURNISHED_CLASSIFIED, Operation::CREDIT, 400.0);

		$sections = IncomeBookLib::getSections(IncomeBookLib::getStartDate(self::YEAR), IncomeBookLib::getEndDate(self::YEAR), IncomeBookLib::getFinancialYears(self::YEAR));

		$this->assertEquals(400.0, $sections[\account\Account::COMMERCIAL_FURNISHED_CLASSIFIED]['total'], 'la recette de chambres d\'hôtes dans sa section');
		$this->assertEquals(90.0, $sections[\account\Account::COMMERCIAL_SERVICES]['total'], 'les services sans elle');

		$keys = array_keys($sections);
		$this->assertEquals(array_search(\account\Account::COMMERCIAL_SERVICES, $keys) + 1, array_search(\account\Account::COMMERCIAL_FURNISHED_CLASSIFIED, $keys), 'la section suit celle des services');

	}

	/** Seule la section Non commerciale compte les recettes sans client ou sans versement. */
	public function testOnlyNonCommercialCountsMissingClientOrPayment(): void {

		$this->setMicroBa(self::YEAR);
		$this->setAncillaryActivity(TRUE);

		$eFinancialYear = $this->financialYearByYear((string)self::YEAR);

		$this->createAccount(self::CLASS_NON_COMMERCIAL, $eFinancialYear, \account\Account::NON_COMMERCIAL);
		$this->createAccount(self::CLASS_SERVICES, $eFinancialYear, \account\Account::COMMERCIAL_SERVICES);

		$eMethodCash = $this->getMethodCash();
		$eThirdParty = $this->createThirdParty();

		$before = IncomeBookLib::getSections(IncomeBookLib::getStartDate(self::YEAR), IncomeBookLib::getEndDate(self::YEAR), IncomeBookLib::getFinancialYears(self::YEAR))[\account\Account::NON_COMMERCIAL]['missing'] ?? 0;

		$this->createOperation($eFinancialYear, self::CLASS_NON_COMMERCIAL, Operation::CREDIT, 50.0, eMethod: $eMethodCash);
		$this->createOperation($eFinancialYear, self::CLASS_NON_COMMERCIAL, Operation::CREDIT, 76.0, eMethod: $eMethodCash);
		$this->createOperation($eFinancialYear, self::CLASS_NON_COMMERCIAL, Operation::CREDIT, 70.0, eMethod: $eMethodCash, vatRate: 20.0);
		$this->createOperation($eFinancialYear, self::CLASS_NON_COMMERCIAL, Operation::CREDIT, 100.0, eThirdParty: $eThirdParty);
		$this->createOperation($eFinancialYear, self::CLASS_NON_COMMERCIAL, Operation::CREDIT, 120.0, eThirdParty: $eThirdParty, eMethod: $eMethodCash);
		$this->createOperation($eFinancialYear, self::CLASS_SERVICES, Operation::CREDIT, 90.0);

		$sections = IncomeBookLib::getSections(IncomeBookLib::getStartDate(self::YEAR), IncomeBookLib::getEndDate(self::YEAR), IncomeBookLib::getFinancialYears(self::YEAR));

		$this->assertEquals(3, $sections[\account\Account::NON_COMMERCIAL]['missing'] - $before, 'les espèces de 76 € sans client, celles de 70 € HT qui font 84 € TTC et la recette sans versement manquent, pas les espèces de 50 €');
		$this->assertEquals(0, $sections[\account\Account::COMMERCIAL_SERVICES]['missing'], 'une recette commerciale sans client ne se signale pas');

	}

	/**
	 * Une année civile lit les deux exercices qui la recoupent, chacun avec sa
	 * catégorie, et dit le changement de tenue quand la date des recettes change de sens.
	 */
	public function testShiftedExercisesShareTheCivilYear(): void {

		$eFinancialYear2025 = $this->financialYearByYear('2025');
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		$this->updateFinancialYear($eFinancialYear2025, ['endDate' => '2025-06-30']);
		$this->updateFinancialYear($eFinancialYear2026, ['startDate' => '2025-07-01']);

		$this->setAncillaryActivity(TRUE);

		// Les deux exercices commencent désormais en 2025 : ils se relisent par leur id
		$eFinancialYear2025 = \financialYear\FinancialYearLib::getAll()[$eFinancialYear2025['id']];
		$eFinancialYear2026 = \financialYear\FinancialYearLib::getAll()[$eFinancialYear2026['id']];

		foreach([$eFinancialYear2025, $eFinancialYear2026] as $eFinancialYear) {
			$this->updateFinancialYear($eFinancialYear, [
				'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
				'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
			]);
		}

		$eFinancialYear2025 = \financialYear\FinancialYearLib::getAll()[$eFinancialYear2025['id']];
		$eFinancialYear2026 = \financialYear\FinancialYearLib::getAll()[$eFinancialYear2026['id']];

		$this->assertEquals([2026, 2025], IncomeBookLib::getYearsByFinancialYear($eFinancialYear2026), 'l\'exercice décalé porte deux années');
		$this->assertEquals([\financialYear\Document::getYearlyType(\financialYear\DocumentLib::INCOME_BOOK, 2026), \financialYear\Document::getYearlyType(\financialYear\DocumentLib::INCOME_BOOK, 2025)], IncomeBookLib::getDocuments($eFinancialYear2026), 'un document par année, que la clé (exercice, type) distingue');
		$this->assertEquals([$eFinancialYear2025['id'], $eFinancialYear2026['id']], IncomeBookLib::getFinancialYears(2025)->getIds(), 'l\'année 2025 lit les deux exercices, du plus ancien au plus récent');

		// Le compte rangé sur 2025 se recopie sur 2026 avec sa catégorie : 2026 le range autrement
		$this->createAccount(self::CLASS_SALES_UNCATEGORIZED, $eFinancialYear2025, \account\Account::COMMERCIAL_SALES);

		// build() vérifierait que la catégorie posée est une valeur de l'enum ; le décor retire la catégorie de la copie pour éprouver une catégorie par exercice
		\account\Account::model()
			->whereFinancialYear($eFinancialYear2026)
			->whereClass(self::CLASS_SALES_UNCATEGORIZED)
			->update(['incomeCategory' => NULL]);

		\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear2026);

		$this->createOperation($eFinancialYear2025, self::CLASS_SALES_UNCATEGORIZED, Operation::CREDIT, 11.0, date: '2025-03-01');
		$this->createOperation($eFinancialYear2026, self::CLASS_SALES_UNCATEGORIZED, Operation::CREDIT, 13.0, date: '2025-09-01');

		$sections = IncomeBookLib::getSections(IncomeBookLib::getStartDate(2025), IncomeBookLib::getEndDate(2025), IncomeBookLib::getFinancialYears(2025));

		$this->assertEquals([11.0], array_values($this->findMine($sections, self::CLASS_SALES_UNCATEGORIZED, \account\Account::COMMERCIAL_SALES)->getColumn('amount')), 'la recette de l\'exercice 2025 suit la catégorie de 2025');
		$this->assertEquals([13.0], array_values($this->findMine($sections, self::CLASS_SALES_UNCATEGORIZED, IncomeBookLib::AGRICULTURAL)->getColumn('amount')), 'la recette de l\'exercice suivant suit la catégorie de cet exercice');

		$this->updateFinancialYear($eFinancialYear2025, ['accountingType' => \financialYear\FinancialYear::CASH, 'accountingMode' => \financialYear\FinancialYear::ACCOUNTING]);
		$this->updateFinancialYear($eFinancialYear2026, ['accountingType' => \financialYear\FinancialYear::ACCRUAL, 'accountingMode' => \financialYear\FinancialYear::ACCOUNTING]);

		$this->assertEquals(
			['date' => '2025-06-30', 'before' => \financialYear\FinancialYear::CASH, 'after' => \financialYear\FinancialYear::ACCRUAL],
			IncomeBookLib::getTenureChange(IncomeBookLib::getFinancialYears(2025)),
			'de la trésorerie à l\'engagement, le changement se dit à la fin du premier exercice'
		);
		$this->assertTrue(IncomeBookLib::getBook(2025)['isAccrual'], 'un exercice à l\'engagement suffit à dater de la facture');

		$this->updateFinancialYear($eFinancialYear2026, ['accountingType' => \financialYear\FinancialYear::CASH, 'accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS]);

		$this->assertEquals(NULL, IncomeBookLib::getTenureChange(IncomeBookLib::getFinancialYears(2025)), 'de la trésorerie au livre des recettes, la date ne change pas de sens : rien à dire');

		$this->assertTrue(IncomeBookLib::isProvisional(2025), 'deux exercices ouverts : le livre est provisoire');

		// La clôture passe d'ordinaire par ClosingLib, qui écrit les à-nouveaux : le décor ne veut que l'état clos
		$this->updateFinancialYear($eFinancialYear2025, ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => '2025-07-15']);

		$this->assertTrue(IncomeBookLib::isProvisional(2025), 'l\'exercice qui porte la fin de l\'année est ouvert : le livre reste provisoire');
		$this->assertTrue(IncomeBookLib::isProvisionalByFinancialYear(IncomeBookLib::getFinancialYears(2025)->first()), 'la pile de l\'exercice clos suit les exercices de ses années');

		$this->updateFinancialYear($eFinancialYear2026, ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => '2026-07-15']);

		$this->assertFalse(IncomeBookLib::isProvisional(2025), 'les deux exercices de l\'année clos : le livre est définitif');

	}

	/**
	 * Les ventes validées du cahier pas encore en comptabilité, remboursements déduits. Sur une structure,
	 * le même compte rend 98 lignes et 2 684,42 € HT sur 2025 (mesuré le 07/10/2026 en base de dev, et lu
	 * à l'écran) ; le test pose sa propre caisse plutôt que d'emprunter ces lignes.
	 */
	public function testCashPendingCountsValidSalesNotYetImported(): void {

		$before = IncomeBookLib::getCashPending(self::YEAR, IncomeBookLib::CASH_SOURCES, \cash\Cash::CREDIT);

		$eRegister = $this->createRegister();

		$this->createCash($eRegister, '2025-02-01', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 100.0);
		$this->createCash($eRegister, '2025-03-01', \cash\Cash::CREDIT, \cash\Cash::SELL_SALE, 40.0);
		$this->createCash($eRegister, '2025-04-01', \cash\Cash::CREDIT, \cash\Cash::SELL_INVOICE, 25.5);
		$this->createCash($eRegister, '2025-05-01', \cash\Cash::DEBIT, \cash\Cash::SELL_SALE, 10.0);
		$this->createCash($eRegister, '2025-05-02', \cash\Cash::CREDIT, \cash\Cash::SELL_SALE, 900.0, status: \cash\Cash::DRAFT);
		$this->createCash($eRegister, '2025-05-03', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 800.0, accountingHash: OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE));
		$this->createCash($eRegister, '2025-05-04', \cash\Cash::CREDIT, \cash\Cash::OTHER, 700.0);
		$this->createCash($eRegister, '2026-01-01', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 600.0);

		$after = IncomeBookLib::getCashPending(self::YEAR, IncomeBookLib::CASH_SOURCES, \cash\Cash::CREDIT);

		$this->assertEquals(4, $after['count'] - $before['count'], 'trois ventes et un remboursement, sans brouillon, sans ligne importée, sans autre source, sans 2026');
		$this->assertEquals(155.5, round($after['amount'] - $before['amount'], 2), 'le remboursement vient en moins');

	}

	/**
	 * La route du PDF, ouverte par sa seule clé distante, sans utilisateur ni structure
	 * connectée. La structure que la route connecte est celle que lit la porte : fermée, introuvable ;
	 * ouverte, la vue reçoit l'année.
	 */
	public function testTheRemoteRouteReadsTheGateOfTheStructureItConnects(): void {

		$this->setMicroBa(self::YEAR);

		$eFinancialYear = $this->financialYearByYear((string)self::YEAR);
		$type = \financialYear\Document::getYearlyType(\financialYear\DocumentLib::INCOME_BOOK, self::YEAR);

		$this->setAncillaryActivity(FALSE);
		$this->assertEquals(\NotExistsAction::class, $this->callPdf('journal/pdf/incomeBook', $eFinancialYear, $type)->action, 'porte fermée : la route est introuvable');

		$this->setAncillaryActivity(TRUE);
		$data = $this->callPdf('journal/pdf/incomeBook', $eFinancialYear, $type);
		$this->assertEquals(\ViewAction::class, $data->action, 'porte ouverte : la route rend sa vue');
		$this->assertEquals(self::YEAR, $data->year, 'l\'année vient du type du document');

		$this->assertEquals(\NotExistsAction::class, $this->callPdf('journal/pdf/incomeBook', $eFinancialYear, \financialYear\Document::getYearlyType(\financialYear\DocumentLib::INCOME_BOOK, 2024))->action, 'une année hors de l\'édition est introuvable');

	}

	public function testTheIncomeBookTypeCarriesItsYear(): void {

		$type = \financialYear\Document::getYearlyType(\financialYear\DocumentLib::INCOME_BOOK, 2025);

		$this->assertEquals('income-book-2025', $type, 'le type porte l\'année ');
		$this->assertEquals(2025, \financialYear\Document::getYear($type), 'l\'année se relit du type');
		$this->assertEquals(\financialYear\DocumentLib::INCOME_BOOK, \financialYear\Document::getKind($type), 'le genre du document est le livre-journal');
		$this->assertTrue(\financialYear\Document::isType($type), 'le type est un document de l\'exercice');
		$this->assertEquals(NULL, \financialYear\Document::getYear('income-book-25'), 'une année tronquée n\'est pas un type');
		$this->assertFalse(\financialYear\Document::isType('income-book'), 'le préfixe seul n\'est pas un type');
		$this->assertEquals(\financialYear\DocumentLib::BOOK, \financialYear\Document::getKind(\financialYear\DocumentLib::BOOK), 'les autres types sont leur propre genre');

	}

	/**
	 * La carte « Recettes » de la synthèse au livre lit toute la classe 7 sur les dates de l'exercice, comme
	 * l'écran du livre des recettes (`CashReceiptsBookLib`) : une vente entre, son rabais du 709 au débit vient
	 * en moins, une aide du 741, une cession au 757, un produit financier au 76 et un produit exceptionnel au 77
	 * entrent. Attendu posé à la main : 100 - 2 + 30 + 60 + 7 + 9 = 204. Le livre-journal annuel, lui, écarte
	 * les trois derniers (128) : la carte ne le lit plus.
	 *
	 * La micro-entreprise lit la même carte. Tenu en comptabilité, l'exercice n'a pas de carte au livre.
	 */
	public function testTheCashReceiptsSummaryReadsTheWholeClassSeven(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setMicroBa(self::YEAR);

			$eFinancialYear = $this->financialYearByYear((string)self::YEAR);
			$this->updateFinancialYear($eFinancialYear, ['accountingMode' => $accountingMode]);

			$before = $this->getSummaryRevenues($eFinancialYear);
			$beforeChart = $this->getChartRevenues($eFinancialYear);

			$this->createOperation($eFinancialYear, '701', Operation::CREDIT, 100.0);
			$this->createOperation($eFinancialYear, '709', Operation::DEBIT, 2.0);
			$this->createOperation($eFinancialYear, '741', Operation::CREDIT, 30.0);
			$this->createOperation($eFinancialYear, '757', Operation::CREDIT, 60.0);
			$this->createOperation($eFinancialYear, '761', Operation::CREDIT, 7.0);
			$this->createOperation($eFinancialYear, '771', Operation::CREDIT, 9.0);

			$expected = match($accountingMode) {
				\financialYear\FinancialYear::CASH_RECEIPTS => 204.0,
				\financialYear\FinancialYear::ACCOUNTING => 0.0,
			};

			$this->assertEquals($expected, round($this->getSummaryRevenues($eFinancialYear) - $before, 2), $regime.' : la synthèse compte toute la classe 7, rabais du 709 déduit');

			// Les barres de recettes des graphiques mensuels égalent la carte au livre, et lisent toute la classe 7 en comptabilité complète
			$this->assertEquals(204.0, round($this->getChartRevenues($eFinancialYear) - $beforeChart, 2), $regime.' : les recettes des graphiques mensuels');

			$this->updateFinancialYear($eFinancialYear, ['taxSystem' => \financialYear\FinancialYear::MICRO_ENTREPRISE]);

			$this->assertEquals($expected, round($this->getSummaryRevenues($eFinancialYear) - $before, 2), $regime.' : la micro-entreprise lit la même carte');

		});

	}

	/**
	 * Les recettes de la synthèse d'un exercice, lues comme la page de la synthèse les lit. L'exercice se relit :
	 * `updateFinancialYear()` écrit le régime en base sans le porter sur l'élément de l'appelant.
	 */
	private function getSummaryRevenues(\financialYear\FinancialYear $eFinancialYear): float {

		$this->forget();

		$eFinancialYearRead = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

		return CashReceiptsBookLib::getSynthesis(
			$eFinancialYearRead['startDate'],
			$eFinancialYearRead['endDate'],
			new \Collection([$eFinancialYearRead['id'] => $eFinancialYearRead])
		)['summary']['receipts'];

	}

	/**
	 * La somme des recettes mois par mois des graphiques de la synthèse. L'exercice se relit comme la page le
	 * lit : `updateFinancialYear()` écrit le régime en base sans le porter sur l'élément de l'appelant.
	 */
	private function getChartRevenues(\financialYear\FinancialYear $eFinancialYear): float {

		$this->forget();

		$eFinancialYearRead = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

		return array_sum(array_column(\overview\AnalysisLib::getMonthlyResult($eFinancialYearRead), 'income'));

	}

	/** Les sections de l'année, relues après avoir oublié les mémos. */
	private function getSectionsOfYear(): array {

		$this->forget();

		return IncomeBookLib::getSections(IncomeBookLib::getStartDate(self::YEAR), IncomeBookLib::getEndDate(self::YEAR), IncomeBookLib::getFinancialYears(self::YEAR));

	}

	/** Les totaux des sections de l'année, par catégorie. */
	private function getTotals(): array {

		$this->forget();

		return array_map(fn(array $section) => $section['total'], IncomeBookLib::getSections(IncomeBookLib::getStartDate(self::YEAR), IncomeBookLib::getEndDate(self::YEAR), IncomeBookLib::getFinancialYears(self::YEAR)));

	}

	/** Les lignes du décor d'un compte, dans une section ou dans toutes. */
	private function findMine(array $sections, string $class, ?string $category = NULL): \Collection {

		$cOperation = new \Collection();

		foreach($sections as $categorySection => $section) {

			if($category !== NULL and $categorySection !== $category) {
				continue;
			}

			foreach($section['cOperation'] as $eOperation) {
				if($eOperation['accountNumber'] === $class) {
					$cOperation[$eOperation['id']] = $eOperation;
				}
			}

		}

		return $cOperation;

	}

}
?>
