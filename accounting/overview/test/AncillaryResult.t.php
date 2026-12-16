<?php
namespace overview;

/**
 * Le résultat de l'activité annexe d'un exercice (bout 4 du chantier multi-activités) : qui le voit, ce qu'il
 * compte, et ce que l'onglet, le document et la route du PDF en font.
 *
 * Le décor se monte sur F1 dans la transaction de la méthode, par celui des éditions du micro : F1 est une
 * EARL au réel sans activité annexe, et chaque cas en fait la forme et le régime qu'il lui faut. Les comptes
 * rangés sont des sous-comptes que le plan de F1 n'a pas (70795, 60795…) : le résultat ne lit que les comptes
 * rangés, il ne lit donc que ce que le cas a posé.
 *
 * Lancement : dev/test package=overview file=AncillaryResult
 */
class AncillaryResultTest extends \journal\MicroBookFixtureTest {

	const YEAR = 2025;
	const YEAR_OPEN = 2026;
	const DESCRIPTION = 'Écriture du décor du résultat de l\'activité annexe';

	const CLASS_SALES = '70795';
	const CLASS_SERVICES = '70796';
	const CLASS_PURCHASE = '60795';
	const CLASS_DEPRECIATION = '68115';
	const CLASS_AMORTIZATION = '68117';
	const CLASS_RENTAL = '61395';
	const CLASS_REPAIR = '61595';
	const CLASS_INSURANCE = '61695';

	/**
	 * La population (B4-1, B4-A6) : une société au micro-BA ou au réel, une entreprise individuelle au réel,
	 * pas à l'impôt sur les sociétés, et seulement si l'activité annexe est déclarée. L'impôt de l'exercice
	 * prime sur celui que propose la forme juridique.
	 */
	public function testThePopulation(): void {

		$this->setAncillaryActivity(TRUE);

		$eFinancialYear = $this->financialYearByYear((string)self::YEAR);

		$cases = [
			['EI au micro-BA (CL-05)', \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, \financialYear\FinancialYear::MICRO_BA, NULL, FALSE],
			['EI au réel simplifié', \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, NULL, TRUE],
			['EARL au réel normal', 6598, \financialYear\FinancialYear::BA_REEL_NORMAL, \financialYear\FinancialYear::IR, TRUE],
			['GAEC au micro-BA', 6533, \financialYear\FinancialYear::MICRO_BA, NULL, TRUE],
			['EARL à l\'impôt sur les sociétés', 6598, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::IS, FALSE],
			['SAS sans impôt renseigné', 5710, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, NULL, FALSE],
			['EARL sans impôt renseigné', 6598, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, NULL, TRUE],
			['SARL sans impôt renseigné (B4-A6)', 5499, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, NULL, TRUE],
			['EARL en micro-entreprise', 6598, \financialYear\FinancialYear::MICRO_ENTREPRISE, NULL, FALSE],
		];

		foreach($cases as [$case, $legalCategory, $taxSystem, $incomeTax, $expected]) {

			$this->updateFinancialYear($eFinancialYear, ['legalCategory' => $legalCategory, 'taxSystem' => $taxSystem, 'incomeTax' => $incomeTax]);

			$this->assertEquals($expected, $this->getFinancialYear()->acceptAncillaryResult(), $case);

		}

		$this->setAncillaryActivity(FALSE);
		$this->assertFalse($this->getFinancialYear()->acceptAncillaryResult(), 'activité annexe non déclarée : personne');

	}

	/**
	 * CL-01 : sans compte rangé, l'onglet s'ouvre sur son état vide, mais il n'y a ni document ni PDF. Un compte
	 * rangé suffit à les ouvrir.
	 */
	public function testWithoutRangedAccountThereIsNoDocument(): void {

		$this->setCompany();

		$eFinancialYear = $this->getFinancialYear();

		$this->assertTrue($eFinancialYear->acceptAncillaryResult(), 'l\'EARL au réel qui déclare une annexe a son onglet');
		$this->assertFalse(AncillaryResultLib::hasContent($eFinancialYear), 'aucun compte rangé');

		$result = AncillaryResultLib::getResult($eFinancialYear);
		$this->assertFalse($result['hasContent'], 'le résultat le dit');
		$this->assertEquals([], $result['categories'], 'sans catégorie');

		$this->assertEquals(\NotExistsAction::class, $this->callPdf('overview/pdf/ancillaryResult', $eFinancialYear, \financialYear\DocumentLib::ANCILLARY_RESULT)->action, 'sans compte rangé, la route du PDF est introuvable');

		$this->createAccount(self::CLASS_SALES, $eFinancialYear, \account\Account::COMMERCIAL_SALES);

		$this->assertTrue(AncillaryResultLib::hasContent($eFinancialYear), 'un compte rangé');

		$data = $this->callPdf('overview/pdf/ancillaryResult', $eFinancialYear, \financialYear\DocumentLib::ANCILLARY_RESULT);
		$this->assertEquals(\ViewAction::class, $data->action, 'un compte rangé, même sans écriture, ouvre la route');
		$this->assertEquals([], $data->result['categories'], 'et le résultat est vide');

		$this->setAncillaryActivity(FALSE);
		$this->assertEquals(\NotExistsAction::class, $this->callPdf('overview/pdf/ancillaryResult', $eFinancialYear, \financialYear\DocumentLib::ANCILLARY_RESULT)->action, 'hors de la population, la route est introuvable');

	}

	/**
	 * Les produits se lisent au crédit, les charges au débit, par catégorie et au numéro exact du compte. Le
	 * 681x rangé tombe dans les charges (CL-03), l'à-nouveau et les comptes non rangés n'entrent pas, et les
	 * catégories suivent l'ordre du livre-journal. Le résultat peut être négatif (CL-04).
	 */
	public function testTheResultReadsRangedAccountsByCategory(): void {

		$this->setCompany();

		$eFinancialYear = $this->getFinancialYear();

		$this->createAccount(self::CLASS_SERVICES, $eFinancialYear, \account\Account::COMMERCIAL_SERVICES);
		$this->createAccount(self::CLASS_SALES, $eFinancialYear, \account\Account::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_PURCHASE, $eFinancialYear, \account\Account::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_DEPRECIATION, $eFinancialYear, \account\Account::COMMERCIAL_SERVICES);

		$this->createOperation($eFinancialYear, self::CLASS_SALES, \journal\Operation::CREDIT, 500.0);
		$this->createOperation($eFinancialYear, self::CLASS_SALES, \journal\Operation::DEBIT, 20.0);
		$this->createOperation($eFinancialYear, self::CLASS_SALES, \journal\Operation::CREDIT, 999.0, isOpening: TRUE);
		$this->createOperation($eFinancialYear, self::CLASS_PURCHASE, \journal\Operation::DEBIT, 300.0);
		$this->createOperation($eFinancialYear, self::CLASS_PURCHASE, \journal\Operation::CREDIT, 30.0);
		$this->createOperation($eFinancialYear, self::CLASS_SERVICES, \journal\Operation::CREDIT, 100.0);
		$this->createOperation($eFinancialYear, self::CLASS_DEPRECIATION, \journal\Operation::DEBIT, 250.0);

		$result = AncillaryResultLib::getResult($eFinancialYear);

		$this->assertEquals(AncillaryResultLib::COMPANY_REAL, $result['kind'], 'une EARL au réel');
		$this->assertTrue($result['hasChargeClasses'], 'des charges sont rangées');

		$this->assertEquals([\account\Account::COMMERCIAL_SALES, \account\Account::COMMERCIAL_SERVICES], array_keys($result['categories']), 'deux catégories, dans l\'ordre du livre-journal');

		$this->assertEquals(['products' => 480.0, 'charges' => 270.0, 'result' => 210.0], $result['categories'][\account\Account::COMMERCIAL_SALES], 'l\'avoir en moins des ventes, l\'avoir d\'achat en moins des charges, sans l\'à-nouveau');
		$this->assertEquals(['products' => 100.0, 'charges' => 250.0, 'result' => -150.0], $result['categories'][\account\Account::COMMERCIAL_SERVICES], 'le 681x rangé est une charge, et la catégorie est en déficit (CL-04)');
		$this->assertEquals(['products' => 580.0, 'charges' => 520.0, 'result' => 60.0], $result['total'], 'le total de l\'annexe');

		$this->assertEquals([self::CLASS_SALES, self::CLASS_SERVICES], array_column($result['products'], 'class'), 'les produits, par numéro');
		$this->assertEquals([self::CLASS_PURCHASE, self::CLASS_DEPRECIATION], array_column($result['charges'], 'class'), 'les charges, par numéro');
		$this->assertEquals('Compte du décor des éditions du micro', $result['products'][0]['description'], 'le libellé vient du plan de l\'exercice');

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		// Posé par la page de l'onglet, qui seule a un utilisateur à interroger
		$eFinancialYear['canUpdateIncomeCategory'] = FALSE;

		$this->assertDiffer('', new AncillaryResultUi()->display($eStructure, $eFinancialYear, $result), 'l\'onglet est rendu');
		$this->assertTrue(str_contains(new AncillaryResultUi()->getPdf($eStructure, $eFinancialYear, $result), self::CLASS_DEPRECIATION), 'PDF : le 681x rangé est listé');

		$this->createOperation($eFinancialYear, self::CLASS_PURCHASE, \journal\Operation::DEBIT, 400.0);

		$this->assertEquals(-340.0, AncillaryResultLib::getResult($eFinancialYear)['total']['result'], 'l\'annexe entière en déficit (CL-04)');

	}

	/** CL-02 : des produits rangés et aucune charge, l'écran le signale par `hasChargeClasses`. */
	public function testProductsOnly(): void {

		$this->setCompany();

		$eFinancialYear = $this->getFinancialYear();

		$this->createAccount(self::CLASS_SALES, $eFinancialYear, \account\Account::COMMERCIAL_SALES);
		$this->createOperation($eFinancialYear, self::CLASS_SALES, \journal\Operation::CREDIT, 120.0);

		$result = AncillaryResultLib::getResult($eFinancialYear);

		$this->assertFalse($result['hasChargeClasses'], 'aucune charge rangée');
		$this->assertEquals(['products' => 120.0, 'charges' => 0.0, 'result' => 120.0], $result['total'], 'le résultat est la recette');
		$this->assertEquals([], $result['charges'], 'aucune ligne de charge');

	}

	/** Le texte qui accompagne le résultat suit la forme et le régime (B4-7). */
	public function testTheKindFollowsFormAndRegime(): void {

		$this->setAncillaryActivity(TRUE);

		$eFinancialYear = $this->financialYearByYear((string)self::YEAR);

		$this->updateFinancialYear($eFinancialYear, ['legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, 'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE]);
		$this->assertEquals(AncillaryResultLib::INDIVIDUAL, AncillaryResultLib::getKind($this->getFinancialYear()), 'entreprise individuelle');

		$this->updateFinancialYear($eFinancialYear, ['legalCategory' => 6533, 'taxSystem' => \financialYear\FinancialYear::MICRO_BA]);
		$this->assertEquals(AncillaryResultLib::COMPANY_MICRO, AncillaryResultLib::getKind($this->getFinancialYear()), 'société au micro-BA');

		$this->updateFinancialYear($eFinancialYear, ['legalCategory' => 6598, 'taxSystem' => \financialYear\FinancialYear::BA_REEL_NORMAL]);
		$this->assertEquals(AncillaryResultLib::COMPANY_REAL, AncillaryResultLib::getKind($this->getFinancialYear()), 'société au réel');

	}

	/**
	 * CL-07 : la catégorie d'un compte vit sur son exercice. Ranger autrement le même numéro sur l'exercice
	 * suivant ne change rien au résultat d'un exercice clos, qui devient définitif.
	 */
	public function testAClosedExerciseKeepsItsResult(): void {

		$this->setCompany();

		// L'exercice 2025 de F1 peut être clos : le cas part d'un exercice ouvert pour le voir passer à définitif
		$this->updateFinancialYear($this->getFinancialYear(), ['status' => \financialYear\FinancialYear::OPEN, 'closeDate' => NULL]);

		$eFinancialYear = $this->getFinancialYear();

		$this->createAccount(self::CLASS_SALES, $eFinancialYear, \account\Account::COMMERCIAL_SALES);
		$this->createOperation($eFinancialYear, self::CLASS_SALES, \journal\Operation::CREDIT, 75.0);

		$this->assertTrue(AncillaryResultLib::getResult($eFinancialYear)['isProvisional'], 'exercice ouvert : provisoire');

		// La clôture passe d'ordinaire par ClosingLib, qui écrit les à-nouveaux : le décor ne veut que l'état clos
		$this->updateFinancialYear($eFinancialYear, ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => '2026-01-15']);

		$this->createAccount(self::CLASS_SALES, $this->financialYearByYear('2026'), \account\Account::COMMERCIAL_SERVICES);

		$result = AncillaryResultLib::getResult($this->getFinancialYear());

		$this->assertFalse($result['isProvisional'], 'exercice clos : définitif');
		$this->assertEquals([\account\Account::COMMERCIAL_SALES], array_keys($result['categories']), 'la catégorie reste celle de l\'exercice clos');
		$this->assertEquals(75.0, $result['total']['result'], 'et le montant ne bouge pas');

	}

	/**
	 * La part des dotations des fiches affectées (bout 5) : sur un exercice ouvert, la dotation de la période
	 * sur le plan, multipliée par la part et arrondie fiche par fiche, puis ajoutée aux charges de sa
	 * catégorie. Deux fiches à 33,33 % d'une dotation de 120 € donnent 40,00 € chacune : le total est la somme
	 * de ce que la table montre, 80,00 €, et non l'arrondi de 240 × 33,33 %, qui donnerait 79,99 €.
	 *
	 * Un sous-compte de 681 rangé dans la même catégorie reste listé, mais n'est plus compté (B5-P2).
	 */
	public function testTheAssetsShareCountsOncePerAsset(): void {

		$eFinancialYear = $this->setOpenCompany();

		$this->createAccount(self::CLASS_SALES, $eFinancialYear, \account\Account::COMMERCIAL_SALES);
		$this->createAccount(self::CLASS_AMORTIZATION, $eFinancialYear, \account\Account::COMMERCIAL_SALES);

		$this->createOperation($eFinancialYear, self::CLASS_SALES, \journal\Operation::CREDIT, 500.0, '2026-06-01');
		$this->createOperation($eFinancialYear, self::CLASS_AMORTIZATION, \journal\Operation::DEBIT, 70.0, '2026-06-01');

		$result = AncillaryResultLib::getResult($eFinancialYear);

		$this->assertFalse($result['hasAssets'], 'aucune fiche affectée');
		$this->assertTrue($result['hasAmortization'], 'le 681 rangé est compté tant qu\'aucune fiche ne l\'est');
		$this->assertEquals(70.0, $result['total']['charges'], 'et entre dans les charges');

		foreach([1, 2] as $position) {
			$this->affect(\asset\AssetFixtureTest::asset($eFinancialYear, ['value' => 600.0, 'description' => 'Fiche '.$position]), $eFinancialYear, '33.33');
		}

		$result = AncillaryResultLib::getResult($eFinancialYear);

		$this->assertTrue($result['hasAssets'], 'deux fiches affectées');
		$this->assertTrue($result['isProvisional'], 'sur un exercice ouvert');
		$this->assertEquals([120.0, 120.0], array_column($result['assets'], 'amortization'), 'la dotation de la période sur le plan');
		$this->assertEquals([40.0, 40.0], array_column($result['assets'], 'amount'), '39,996 s\'arrondit fiche par fiche');
		$this->assertEquals(80.0, $result['assetsTotal'], 'le total est la somme des parts arrondies');

		$this->assertEquals([FALSE], array_column($result['charges'], 'isCounted'), 'le 681 rangé est listé, mais n\'est plus compté');
		$this->assertEquals(['products' => 500.0, 'charges' => 80.0, 'result' => 420.0], $result['categories'][\account\Account::COMMERCIAL_SALES], 'la catégorie ne compte que la part des fiches');
		$this->assertEquals(80.0, $result['total']['charges'], 'le total aussi');

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		$html = new AncillaryResultUi()->getPdf($eStructure, $eFinancialYear, $result);

		$this->assertTrue(str_contains($html, 'Part des dotations des immobilisations affectées'), 'PDF : la ligne de la part');
		$this->assertTrue(str_contains($html, 'compté par les immobilisations affectées'), 'PDF : la mention du 681 écarté');
		$this->assertTrue(str_contains($html, 'Fiche 2'), 'PDF : la table des fiches');
		$this->assertTrue(str_contains($html, 'la part des dotations suit le plan'), 'PDF : la phrase de l\'exercice ouvert');

		// Une seconde catégorie fait paraître la colonne Catégorie, dans la table des fiches comme dans celle des comptes (B5-A9)
		$this->createAccount(self::CLASS_SERVICES, $eFinancialYear, \account\Account::COMMERCIAL_SERVICES);
		$this->createOperation($eFinancialYear, self::CLASS_SERVICES, \journal\Operation::CREDIT, 50.0, '2026-06-01');

		$result = AncillaryResultLib::getResult($eFinancialYear);

		$html = new AncillaryResultUi()->getPdf($eStructure, $eFinancialYear, $result);
		$assets = substr($html, strpos($html, 'Immobilisation'));

		$this->assertTrue(str_contains($assets, 'Catégorie'), 'PDF : la table des fiches dit la catégorie de chacune');
		$this->assertTrue(str_contains($assets, \journal\IncomeBookUi::getCategoryName(\account\Account::COMMERCIAL_SALES)), 'PDF : celle de la fiche');

	}

	/**
	 * Sur un exercice clos, la dotation est celle qu'OTF a enregistrée : la dotation économique de la fiche sur
	 * cet exercice, jamais le dérogatoire ni la dotation d'un autre exercice (B5-P1).
	 */
	public function testAClosedExerciseReadsTheRecordedAmortization(): void {

		$eFinancialYear = $this->setOpenCompany();

		$this->createAccount(self::CLASS_SALES, $eFinancialYear, \account\Account::COMMERCIAL_SALES);

		$eAsset = \asset\AssetFixtureTest::asset($eFinancialYear, ['value' => 600.0]);
		$this->affect($eAsset, $eFinancialYear, '50');

		$eFinancialYearNext = $this->financialYearByYear('2027');

		// Sans build() : une dotation ne s'enregistre qu'à la clôture, que le décor ne joue pas ; il ne veut
		// que les lignes qu'elle laisse, sur l'exercice et sur le suivant
		foreach([
			[$eFinancialYear, \asset\Amortization::ECONOMIC, 110.0],
			[$eFinancialYear, \asset\Amortization::EXCESS, 30.0],
			[$eFinancialYearNext, \asset\Amortization::ECONOMIC, 999.0],
		] as [$eFinancialYearAmortization, $type, $amount]) {
			$eAmortization = new \asset\Amortization([
				'asset' => $eAsset,
				'financialYear' => $eFinancialYearAmortization,
				'type' => $type,
				'amount' => $amount,
				'date' => $eFinancialYearAmortization['endDate'],
			]);

			\asset\Amortization::model()->insert($eAmortization);
		}

		// La clôture passe d'ordinaire par ClosingLib, qui écrit les à-nouveaux : le décor ne veut que l'état clos
		$this->updateFinancialYear($eFinancialYear, ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => '2027-01-15']);

		$result = AncillaryResultLib::getResult($this->financialYearByYear((string)self::YEAR_OPEN));

		$this->assertFalse($result['isProvisional'], 'exercice clos');
		$this->assertEquals([110.0], array_column($result['assets'], 'amortization'), 'la dotation économique enregistrée sur l\'exercice');
		$this->assertEquals(55.0, $result['assetsTotal'], 'à 50 %');

	}

	/**
	 * Sur un exercice clos sans dotation enregistrée, la part de la fiche est nulle (CL-01) : elle ouvre quand
	 * même la colonne de sa catégorie, et le 681 rangé qu'elle écarte ne fait pas reparaître le rappel du 681.
	 */
	public function testAZeroShareKeepsItsCategoryAndHidesThe681Reminder(): void {

		$eFinancialYear = $this->setOpenCompany();

		$this->createAccount(self::CLASS_AMORTIZATION, $eFinancialYear, \account\Account::COMMERCIAL_SALES);
		$this->createOperation($eFinancialYear, self::CLASS_AMORTIZATION, \journal\Operation::DEBIT, 70.0, '2026-06-01');

		$this->affect(\asset\AssetFixtureTest::asset($eFinancialYear, ['value' => 600.0, 'description' => 'Fiche sans dotation']), $eFinancialYear, '50');

		// La clôture passe d'ordinaire par ClosingLib, qui écrit les à-nouveaux et les dotations : le décor ne veut
		// que l'état clos, sans aucune dotation enregistrée
		$this->updateFinancialYear($eFinancialYear, ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => '2027-01-15']);

		$eFinancialYear = $this->financialYearByYear((string)self::YEAR_OPEN);

		$result = AncillaryResultLib::getResult($eFinancialYear);

		$this->assertEquals([0.0], array_column($result['assets'], 'amount'), 'aucune dotation enregistrée, la part est nulle');
		$this->assertEquals([FALSE], array_column($result['charges'], 'isCounted'), 'le 681 rangé est écarté par la fiche');
		$this->assertEquals(['products' => 0.0, 'charges' => 0.0, 'result' => 0.0], $result['categories'][\account\Account::COMMERCIAL_SALES], 'la catégorie de la fiche a sa colonne, à zéro');
		$this->assertTrue($result['hasAmortization'], 'la fiche suit la dotation de la catégorie');

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		$html = new AncillaryResultUi()->getPdf($eStructure, $eFinancialYear, $result);

		$this->assertTrue(str_contains($html, '<th class="text-end">'.\journal\IncomeBookUi::getCategoryName(\account\Account::COMMERCIAL_SALES).'</th>'), 'PDF : la colonne de la catégorie dans la synthèse');
		$this->assertTrue(str_contains($html, 'Fiche sans dotation'), 'PDF : la table des fiches');
		$this->assertFalse(str_contains($html, 'sous-compte de 681 de l\'activité annexe'), 'PDF : pas de rappel du 681');

	}

	/**
	 * La part des charges partagées (bout 10) : le solde de charge du compte, débit moins crédit, avoirs et part
	 * privée créditée à la clôture déduits (CL-02, CL-03), multiplié par la part et arrondi compte par compte,
	 * puis ajouté aux charges de sa catégorie (CL-01). Deux comptes à 33,33 % d'un solde de 100 € donnent 33,33 €
	 * chacun : le total est la somme de ce que la table montre. L'à-nouveau n'entre pas.
	 */
	public function testTheSharedChargesCountTheirPart(): void {

		$this->setCompany();

		$eFinancialYear = $this->getFinancialYear();

		$this->createAccount(self::CLASS_SALES, $eFinancialYear, \account\Account::COMMERCIAL_SALES);
		$this->createShared(self::CLASS_INSURANCE, $eFinancialYear, 30.0);
		$this->createShared(self::CLASS_REPAIR, $eFinancialYear, 33.33);
		$this->createShared(self::CLASS_RENTAL, $eFinancialYear, 33.33);

		$this->createOperation($eFinancialYear, self::CLASS_SALES, \journal\Operation::CREDIT, 500.0);
		$this->createOperation($eFinancialYear, self::CLASS_INSURANCE, \journal\Operation::DEBIT, 250.0);
		$this->createOperation($eFinancialYear, self::CLASS_INSURANCE, \journal\Operation::CREDIT, 20.0);
		$this->createOperation($eFinancialYear, self::CLASS_INSURANCE, \journal\Operation::CREDIT, 50.0, '2025-12-31');
		$this->createOperation($eFinancialYear, self::CLASS_INSURANCE, \journal\Operation::DEBIT, 999.0, isOpening: TRUE);
		$this->createOperation($eFinancialYear, self::CLASS_REPAIR, \journal\Operation::DEBIT, 100.0);
		$this->createOperation($eFinancialYear, self::CLASS_RENTAL, \journal\Operation::DEBIT, 100.0);

		$result = AncillaryResultLib::getResult($eFinancialYear);

		$this->assertTrue($result['hasShares'], 'des charges partagées');
		$this->assertTrue($result['hasChargeClasses'], 'qui sont des charges de l\'annexe');

		$this->assertEquals([
			[self::CLASS_RENTAL, 100.0, 33.33, 33.33],
			[self::CLASS_REPAIR, 100.0, 33.33, 33.33],
			[self::CLASS_INSURANCE, 180.0, 30.0, 54.0],
		], array_map(fn($share) => [$share['class'], $share['balance'], $share['partPercent'], $share['amount']], $result['shares']), 'par numéro : le solde sans l\'avoir, la part privée ni l\'à-nouveau, la part, le montant arrondi');

		$this->assertEquals(120.66, $result['sharesTotal'], 'le total est la somme des montants arrondis');
		$this->assertEquals(['products' => 500.0, 'charges' => 120.66, 'result' => 379.34], $result['categories'][\account\Account::COMMERCIAL_SALES], 'la part s\'ajoute aux charges de sa catégorie');
		$this->assertEquals(['products' => 500.0, 'charges' => 120.66, 'result' => 379.34], $result['total'], 'et au total de l\'annexe');
		$this->assertEquals([], $result['charges'], 'un compte à part n\'est pas une charge rangée en entier');

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		// Posé par la page de l'onglet, qui seule a un utilisateur à interroger
		$eFinancialYear['canUpdateIncomeCategory'] = FALSE;

		$this->assertDiffer('', new AncillaryResultUi()->display($eStructure, $eFinancialYear, $result), 'l\'onglet est rendu');
		$this->assertDiffer('', new AncillaryResultUi()->getPdf($eStructure, $eFinancialYear, $result), 'le PDF est rendu');

	}

	/** Une part seule, sans compte rangé en entier, ouvre le document ; une part sans écriture n'a pas de ligne. */
	public function testAShareAloneOpensTheDocument(): void {

		$this->setCompany();

		$eFinancialYear = $this->getFinancialYear();

		$this->createShared(self::CLASS_INSURANCE, $eFinancialYear, 30.0);

		$this->assertTrue(AncillaryResultLib::hasContent($eFinancialYear), 'une part posée');

		$result = AncillaryResultLib::getResult($eFinancialYear);
		$this->assertTrue($result['hasContent'], 'le résultat le dit');
		$this->assertEquals([FALSE, [], 0.0], [$result['hasShares'], $result['shares'], $result['sharesTotal']], 'sans écriture, aucune ligne');

		$this->assertEquals(\ViewAction::class, $this->callPdf('overview/pdf/ancillaryResult', $eFinancialYear, \financialYear\DocumentLib::ANCILLARY_RESULT)->action, 'la route du PDF s\'ouvre');

	}

	/** CL-08 : l'annexe retirée ferme le résultat, et la part reste en base pour le jour où elle revient. */
	public function testRemovingTheActivityKeepsTheShare(): void {

		$this->setCompany();

		$eFinancialYear = $this->getFinancialYear();

		$this->createShared(self::CLASS_INSURANCE, $eFinancialYear, 30.0);

		$this->setAncillaryActivity(FALSE);

		$this->assertFalse($this->getFinancialYear()->acceptAncillaryResult(), 'plus de résultat de l\'annexe');
		$this->assertEquals(30.0, \account\AccountLib::getShared($eFinancialYear)[self::CLASS_INSURANCE]['partPercent'], 'la part reste sur le compte');

	}

	/**
	 * Un sous-compte de charge partagée et sa part. Sans build() : la part se pose au panneau du compte, que
	 * `account\AncillaryShareTest` éprouve, et build() la refuserait sur l'exercice clos de F1 ; le décor la fixe
	 * d'emblée sur un numéro que le plan de F1 n'a pas.
	 */
	private function createShared(string $class, \financialYear\FinancialYear $eFinancialYear, float $partPercent): void {

		\account\AccountLib::create(new \account\Account([
			'financialYear' => $eFinancialYear,
			'class' => $class,
			'description' => 'Charge partagée du décor',
			'visible' => TRUE,
			'status' => \account\Account::ACTIVE,
			'sharedIncomeCategory' => \account\Account::COMMERCIAL_SALES,
			'sharedPartPercent' => $partPercent,
			// SPECIAL(user) ne se peuple pas hors session web
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]));

		$this->forget();

	}

	/** La saisie du panneau, par `build()`. */
	private function affect(\asset\Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, string $partPercent): void {

		$eAncillary = new \asset\Ancillary([
			'asset' => $eAsset,
			'financialYear' => $eFinancialYear,
		]);

		$fw = new \FailWatch();

		$eAncillary->build(\asset\AncillaryLib::getPropertiesCreate(), ['incomeCategory' => \account\Account::COMMERCIAL_SALES, 'partPercent' => $partPercent]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('affectation du décor refusée : '.json_encode($fw->get())));

		$eAncillary['createdBy'] = \asset\AssetFixtureTest::getUserByStructure($this->eStructure);

		\asset\AncillaryLib::create($eAncillary);

	}

	/**
	 * L'exercice 2026 de F1, ouvert, en EARL au réel qui déclare une activité annexe : seul un exercice
	 * ouvert reçoit une affectation.
	 */
	private function setOpenCompany(): \financialYear\FinancialYear {

		$this->setAncillaryActivity(TRUE);

		$this->updateFinancialYear($this->financialYearByYear((string)self::YEAR_OPEN), [
			'legalCategory' => 6598,
			'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
			'incomeTax' => \financialYear\FinancialYear::IR,
		]);

		return $this->financialYearByYear((string)self::YEAR_OPEN);

	}

	/** Une EARL au réel imposée à l'impôt sur le revenu, qui déclare une activité annexe. */
	private function setCompany(): void {

		$this->setAncillaryActivity(TRUE);

		$this->updateFinancialYear($this->financialYearByYear((string)self::YEAR), [
			'legalCategory' => 6598,
			'taxSystem' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE,
			'incomeTax' => \financialYear\FinancialYear::IR,
		]);

	}

	/** L'exercice tel que le relisent les pages, après les changements du décor. */
	private function getFinancialYear(): \financialYear\FinancialYear {

		return $this->financialYearByYear((string)self::YEAR);

	}

}
?>
