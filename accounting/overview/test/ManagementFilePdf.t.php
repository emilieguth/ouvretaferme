<?php
namespace overview;

/**
 * Le PDF du dossier de gestion : son type de document, les pages qu'il enchaîne dans chaque régime, et la lecture
 * unique qu'il partage avec l'écran (`ManagementFileLib::computePages()`), puis les préparations des annexes,
 * sorties des pages du bilan, du compte de résultat et des soldes pour que le dossier les reprenne.
 *
 * Le décor est celui de `ManagementFileTest` : 2024 et 2025 clos en comptabilité avant l'exercice du jour, que le
 * calcul lit sans le clore. Un cas ne lit le rendu que pour ce que le document remis à un tiers doit porter, et la
 * mise en page de la couverture, des feuilles et des annexes se juge sur le PDF produit en dev. Le GAEC aux 60 % est
 * éprouvé par `ManagementFileAiThresholdTest::testAGaecLimit()`.
 *
 * Lancement : dev/test package=overview file=ManagementFilePdf
 */
class ManagementFilePdfTest extends \preaccounting\FecFixtureTest {

	public function testType(): void {

		$this->assertTrue(in_array(\financialYear\DocumentLib::MANAGEMENT_FILE, \financialYear\DocumentLib::getTypes(), TRUE), 'le dossier est un document de l\'exercice');

	}

	/**
	 * Le PDF enchaîne les pages de l'écran, dans leur ordre (R50) : celles de la comptabilité, ou au livre des
	 * recettes les deux du dossier allégé, et la page du seuil au micro-BA tenu en encaissements (R45).
	 */
	public function testPages(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			foreach([\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::MICRO_BA] as $taxSystem) {

				$eFinancialYear = clone $this->getFinancialYear();
				$eFinancialYear['taxSystem'] = $taxSystem;
				$eFinancialYear['accountingType'] = \financialYear\FinancialYear::CASH;

				$pages = ManagementFileLib::getPages($eFinancialYear);

				$expected = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING) ?
					['annee', 'argent', 'revenu', 'soldes', 'equilibre', 'endettement', 'amortissements'] :
					['recettes', 'argent'];

				if($taxSystem === \financialYear\FinancialYear::MICRO_BA) {
					$expected[] = 'seuil';
				}

				$this->assertEquals($expected, array_keys(ManagementFileLib::computePages($this->eStructure, $eFinancialYear, $pages)), $label.', '.$taxSystem.' : les feuilles du PDF, dans l\'ordre des onglets');

			}

		});

	}

	/**
	 * Le PDF et l'écran lisent la même chose : toutes les pages lues ensemble rendent, page par page, ce que rend
	 * la page lue seule, qui est ce que montre l'écran. En comptabilité, la lecture d'ensemble est celle de
	 * l'endettement, qui ajoute les bilans de clôture aux chiffres des autres pages : chacune y retrouve les siens.
	 */
	public function testOneReading(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eFinancialYear = clone $this->getFinancialYear();
			$eFinancialYear['taxSystem'] = \financialYear\FinancialYear::MICRO_BA;
			$eFinancialYear['accountingType'] = \financialYear\FinancialYear::CASH;

			$pages = ManagementFileLib::getPages($eFinancialYear);
			$managementFile = ManagementFileLib::computePages($this->eStructure, $eFinancialYear, $pages);

			foreach($pages as $page) {

				$managementFilePage = ManagementFileLib::computePages($this->eStructure, $eFinancialYear, [$page])[$page];

				$this->assertEquals($managementFilePage['cFinancialYearHistory']->getIds(), $managementFile[$page]['cFinancialYearHistory']->getIds(), $label.', '.$page.' : le même historique');
				$values = $managementFile[$page]['values'];

				if($eFinancialYear->isCashReceipts() === FALSE and $page !== ManagementFileLib::PAGE_THRESHOLD) {

					foreach($managementFilePage['values'] as $financialYearId => $valuesPage) {
						$values[$financialYearId] = array_intersect_key($values[$financialYearId], $valuesPage);
					}

				}

				$this->assertEquals($managementFilePage['values'], $values, $label.', '.$page.' : les mêmes chiffres');
				$this->assertEquals($managementFilePage['historyStop'], $managementFile[$page]['historyStop'], $label.', '.$page.' : le même arrêt de l\'historique');

			}

		});

	}

	/**
	 * La feuille des amortissements à venir lit les fiches seules. Le décor n'en a pas : elle dit pourquoi au lieu
	 * d'un tableau (R57), et l'exercice de la reprise, que seul un exercice d'avant la reprise lit, reste vide.
	 */
	public function testProjectionWithoutAsset(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$projection = ManagementFileLib::computePages($this->eStructure, $this->getFinancialYear(), [ManagementFileLib::PAGE_PROJECTION])[ManagementFileLib::PAGE_PROJECTION]['projection'];

		$this->assertTrue(in_array($projection['empty'], [ManagementFileLib::PROJECTION_EMPTY_NO_FIXED_ASSET, ManagementFileLib::PROJECTION_EMPTY_NO_ASSET], TRUE), 'sans fiche, la feuille dit pourquoi');
		$this->assertFalse($projection['isBeforeResume'], 'l\'exercice n\'est pas antérieur à une reprise');
		$this->assertTrue($projection['eFinancialYearResume']->empty(), 'aucun exercice de reprise à lire');

	}

	/**
	 * Le premier exercice de la structure n'a qu'une colonne et rien ne l'a coupé : aucune phrase d'historique.
	 */
	public function testFirstFinancialYear(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eFinancialYearFirst = $this->financialYearByYear('2024');

		$managementFile = ManagementFileLib::computePages($this->eStructure, $eFinancialYearFirst, [ManagementFileLib::PAGE_YEAR])[ManagementFileLib::PAGE_YEAR];

		$this->assertEquals([$eFinancialYearFirst['id']], $managementFile['cFinancialYearHistory']->getIds(), 'une colonne');
		$this->assertEquals(NULL, $managementFile['historyStop'], 'pas de phrase d\'historique');

	}

	/**
	 * Les deux tableaux d'immobilisations n'entrent en annexe que s'ils ont une ligne (R95, R96) : aucun sans fiche,
	 * les deux pour une fiche acquise et amortie dans l'exercice, les amortissements seuls pour une fiche acquise
	 * avant lui. Le sommaire du PDF, remis à un tiers, liste les annexes que `getAnnexDocuments()` rend : trois sans
	 * fiche, cinq avec les deux tableaux. Les fiches passent par `build()` (`AssetFixtureTest::asset()`).
	 */
	public function testAnnexes(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eFinancialYear = $this->getFinancialYear();

		$annexes = ManagementFileLib::getAssetAnnexes($eFinancialYear);

		$this->assertFalse($annexes['hasAmortizations'], 'sans fiche, pas de tableau des amortissements');
		$this->assertFalse($annexes['hasAcquisitions'], 'sans fiche, pas de tableau des acquisitions');
		$this->assertEquals(3, count(new ManagementFileUi()->getAnnexDocuments($annexes)), 'sans fiche, trois annexes au sommaire');

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		// L'exercice précédent est clos : la fiche en service dedans entre avec sa reprise (`Asset::startDate.closed`)
		\asset\AssetFixtureTest::asset($eFinancialYear, [
			'acquisitionDate' => $eFinancialYearPrevious['startDate'],
			'startDate' => $eFinancialYearPrevious['startDate'],
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => 240.0,
		]);

		$annexes = ManagementFileLib::getAssetAnnexes($eFinancialYear);

		$this->assertTrue($annexes['hasAmortizations'], 'une fiche acquise avant l\'exercice et amortie dedans donne le tableau des amortissements');
		$this->assertFalse($annexes['hasAcquisitions'], 'mais pas celui des acquisitions');

		\asset\AssetFixtureTest::asset($eFinancialYear);

		$annexes = ManagementFileLib::getAssetAnnexes($eFinancialYear);

		$this->assertTrue($annexes['hasAmortizations'], 'une fiche acquise dans l\'exercice garde le tableau des amortissements');
		$this->assertTrue($annexes['hasAcquisitions'], 'et donne celui des acquisitions');
		$this->assertEquals(5, count(new ManagementFileUi()->getAnnexDocuments($annexes)), 'avec les deux tableaux, cinq annexes au sommaire');

	}

	/**
	 * Les préparations sorties des pages des annexes : rien à lire dans le plan sans ligne, et un exercice comparé
	 * qui n'apprend rien ne donne pas de colonne, au bilan, au compte de résultat et aux soldes.
	 */
	public function testAnnexPreparations(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->assertEquals([], BalanceSheetLib::getAccountClasses([]), 'un bilan vide ne demande aucun compte');
		$this->assertEquals([], IncomeStatementLib::getAccountClasses([]), 'un compte de résultat vide non plus');

		$classes = BalanceSheetLib::getAccountClasses(['fixedAssets' => [['class' => '21540000']]]);

		foreach(['21', '2154', \account\AccountSetting::LOSS_RESULT_CLASS, \account\AccountSetting::PROFIT_RESULT_CLASS] as $class) {
			$this->assertTrue(in_array($class, $classes), 'le bilan lit le compte '.$class);
		}

		$resultData = [
			'expenses' => ['operating' => [['class' => '601']], 'financial' => [], 'exceptional' => []],
			'incomes' => ['operating' => [['class' => '701']], 'financial' => [], 'exceptional' => []],
		];

		$this->assertEquals([601, 701, 60, 70], array_values(IncomeStatementLib::getAccountClasses($resultData)), 'le compte de résultat lit chaque compte et son compte à deux chiffres');

		$eFinancialYear = $this->getFinancialYear();
		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		$this->assertTrue(IncomeStatementLib::getComparison([], $eFinancialYearPrevious)->empty(), 'un exercice comparé sans montant ne donne pas de colonne');

		$sig = SigLib::computeByFinancialYear($eFinancialYear, new \financialYear\FinancialYear());

		$this->assertEquals([$eFinancialYear['id']], array_keys($sig['values']), 'sans exercice comparé, les soldes de l\'exercice seuls');
		$this->assertTrue($sig['eFinancialYearComparison']->empty(), 'et aucune colonne comparée');

		$sig = SigLib::computeByFinancialYear($eFinancialYear, $eFinancialYearPrevious);

		$this->assertEquals(
			SigLib::hasComparison(SigLib::compute($eFinancialYearPrevious)),
			$sig['eFinancialYearComparison']->notEmpty(),
			'l\'exercice comparé ne garde sa colonne que s\'il a un solde'
		);

	}

	/**
	 * Le PDF remis à un tiers ne dit pas que le dossier est en bêta, ni sur la couverture, ni sur les pages, ni dans les
	 * annexes (R137, décision du 2026-11-29). Le dossier est rendu par sa route signée et sa vue, comme `pdf.js`
	 * l'imprime, sur l'exercice 2025 clos dans les deux tenues : en comptabilité avec ses annexes, au livre des recettes
	 * sans. L'exercice est posé au micro-BA en trésorerie pour que la page du seuil y soit aussi.
	 */
	public function testNoBetaStamp(): void {

		$this->setClock('2026-10-23 12:00:00');

		$eFinancialYear = $this->findFinancialYearByYear('2025');

		if($this->assertDecorPresent($eFinancialYear->notEmpty() and $eFinancialYear->isClosed(), 'F1 a son exercice 2025 clos') === FALSE) {
			return;
		}

		foreach([\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH_RECEIPTS] as $accountingMode) {

			// Sans build() : l'écran de l'exercice refuserait de changer la tenue et le régime d'un exercice clos
			\financialYear\FinancialYear::model()
				->whereId($eFinancialYear['id'])
				->update([
					'accountingMode' => $accountingMode,
					'accountingType' => \financialYear\FinancialYear::CASH,
					'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
				]);

			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			$data = $this->callPdf($eFinancialYear, [], render: TRUE);

			$this->assertEquals(\ViewAction::class, $data->action, $accountingMode.' : le dossier se rend');
			$this->assertEquals($accountingMode === \financialYear\FinancialYear::ACCOUNTING, $data->hasAnnexes, $accountingMode.' : les annexes en comptabilité seulement');
			$this->assertTrue(in_array(ManagementFileLib::PAGE_THRESHOLD, $data->managementFilePages, TRUE), $accountingMode.' : la page du seuil');
			$this->assertTrue(str_contains($data->html, encode(ManagementFileUi::p('pageTitle')->values[ManagementFileLib::PAGE_THRESHOLD])), $accountingMode.' : la page du seuil est rendue');
			$this->assertFalse(str_contains($data->html, 'util-stamp'), $accountingMode.' : aucun cachet dans le document');
			$this->assertFalse(str_contains($data->html, s("Bêta")), $accountingMode.' : jamais le mot');

		}

	}

	/**
	 * La page du seuil du PDF est un texte de document (décision du 2026-11-29) : ni carte, ni liseré, ni marque
	 * d'état. La page est la feuille qui suit son titre, jusqu'à la suivante. Dans les
	 * quatre régimes, sur l'exercice du jour posé au micro-BA en trésorerie comme dans `testOneReading()`.
	 */
	public function testThresholdSheet(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eStructure = $this->getStructureAccounting();

			$eFinancialYear = clone $this->getFinancialYear();
			$eFinancialYear['taxSystem'] = \financialYear\FinancialYear::MICRO_BA;
			$eFinancialYear['accountingType'] = \financialYear\FinancialYear::CASH;

			$pages = ManagementFileLib::getPages($eFinancialYear);
			$managementFile = ManagementFileLib::computePages($eStructure, $eFinancialYear, $pages);

			$pdf = new ManagementFileUi()->getPdf($eStructure, $eFinancialYear, $pages, $managementFile, []);
			$sheet = explode('<div class="management-file-pdf-sheet">', explode(\main\PdfUi::getTitle(ManagementFileUi::p('pageTitle')->values[ManagementFileLib::PAGE_THRESHOLD]), $pdf)[1])[0];

			$this->assertTrue(str_contains($sheet, encode(ThresholdUi::getName($managementFile[ManagementFileLib::PAGE_THRESHOLD]['values']))), $label.' : la feuille du seuil nomme son seuil');
			$this->assertFalse(str_contains($sheet, 'util-card'), $label.' : pas de carte au PDF');
			$this->assertFalse(str_contains($sheet, 'util-card-accent'), $label.' : pas de liseré au PDF');
			$this->assertFalse(str_contains($sheet, 'badge'), $label.' : pas de marque au PDF');
			$this->assertTrue(str_contains($sheet, 'pdf-table-bordered'), $label.' : les recettes de chaque année dans un tableau du PDF');

		});

	}

	/**
	 * Le pied du PDF tient au bas de chaque page, même sous une feuille courte (décision du 2026-11-29) : un seul pied,
	 * posé avant le document par `\main\PdfUi::getPinned()`, aucun dans les feuilles, et celui d'une annexe reste
	 * dans son HTML, où `pdf.css` le masque à l'impression. L'annexe est ici un document qui porte son pied, comme le
	 * bilan. L'effet d'impression se voit sur le PDF rendu, pas dans ce test.
	 */
	public function testPinnedFooter(): void {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		$pages = ManagementFileLib::getPages($eFinancialYear);
		$managementFile = ManagementFileLib::computePages($eStructure, $eFinancialYear, $pages);

		$footer = PdfUi::getFooter($eStructure);
		$annex = '<p>annexe</p>'.$footer;

		$pdf = new ManagementFileUi()->getPdf($eStructure, $eFinancialYear, $pages, $managementFile, ['Bilan' => $annex]);

		$this->assertTrue(str_starts_with($pdf, '<div class="pdf-pinned-footer">'.$footer.'</div>'), 'le pied tenu ouvre le document');
		$this->assertEquals(2, substr_count($pdf, $footer), 'le pied tenu, et celui de l\'annexe');

		[, $content] = explode('<table class="pdf-pinned table-unstyled">', $pdf, 2);

		$this->assertEquals(1, substr_count($content, $footer), 'dans le document, seule l\'annexe a un pied');
		$this->assertTrue(str_contains($content, $annex), 'l\'annexe garde le sien');

	}

	/**
	 * La marque du pied est le logo de l'en-tête, trèfle et nom dans leur proportion d'origine, et non un nom recomposé
	 * dans la police du document (décision du 2026-11-29). Son texte alternatif nomme la marque.
	 */
	public function testFooterBrand(): void {

		$footer = PdfUi::getFooter($this->getStructureAccounting());

		$this->assertTrue(str_contains($footer, '<div class="pdf-footer-brand">'.\main\PdfUi::getBrand().'</div>'), 'le pied pose le logo');
		$this->assertTrue(str_contains(\main\PdfUi::getHeader(), \main\PdfUi::getBrand()), 'le même que l\'en-tête');
		$this->assertTrue(str_contains(\main\PdfUi::getBrand(), 'logo.png'), 'le logo et son nom');
		$this->assertTrue(str_contains(\main\PdfUi::getBrand(), 'alt="'.encode(s("Ouvretaferme")).'"'), 'le texte alternatif nomme la marque');
		$this->assertFalse(str_contains($footer, '<svg'), 'plus de trèfle seul');

	}

	/**
	 * La couverture reprend la présentation de la première page du dossier (R64), dans les deux tenues : la forme
	 * juridique de l'exercice du dossier, EARL au décor.
	 */
	public function testCover(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eFinancialYear = $this->getFinancialYear();
			$pages = ManagementFileLib::getPages($eFinancialYear);

			$managementFile = ManagementFileLib::computePages($this->eStructure, $eFinancialYear, $pages);

			$this->assertEquals(\structure\StructureSetting::CATEGORIE_EARL, $managementFile[$pages[0]]['presentation']['legalCategory'], $label.' : la forme juridique sur la couverture');

		});

	}

	/**
	 * La feuille de l'endettement du PDF porte l'état des emprunts (R92), remis à un tiers avec le dossier : le nom
	 * échappé (CL-117) et le total du capital restant dû. 24 000 € à 0 % en 24 mensualités de 1 000 € à partir du
	 * 15/01/2026 en doivent 12 000 au 31/12/2026, clôture de l'exercice du jour du décor.
	 */
	public function testLoanStatement(): void {

		$this->setClock('2026-10-23 12:00:00');
		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAdminOnline();

		$eFinancialYear = $this->getFinancialYear();

		if(
			$this->assertDecorPresent($eFinancialYear['endDate'] === '2026-12-31', 'un exercice clos le 31/12/2026') === FALSE or
			$this->assertDecorPresent(\loan\LoanLib::getAll()->empty(), 'aucun emprunt saisi') === FALSE
		) {
			return;
		}

		$name = 'Prêt <atelier> & « séchoir » d\'été n°2, 2026-2036';

		$eLoan = new \loan\Loan(['eFinancialYear' => \loan\LoanLib::getFinancialYear(\structure\Structure::getConnected())]);

		$fw = new \FailWatch();

		$eLoan->build(\loan\LoanLib::getPropertiesCreate()($eLoan), [
			'name' => $name,
			'status' => \loan\Loan::SIGNED,
			'accountLabel' => '16470000',
			'capital' => '24000',
			'releasedAt' => '2026-01-01',
			'firstDueAt' => '2026-01-15',
			'frequency' => \loan\Loan::MONTHLY,
			'dues' => '24',
			'rate' => '0',
			'method' => \loan\Loan::CONSTANT_PAYMENT,
			'deferral' => '0',
			'deferralType' => '',
			'insurance' => '',
			'fees' => '',
			'knownAt' => '',
			'knownCapital' => '',
		]);

		$this->assertTrue($fw->ok(), 'l\'emprunt se crée sans refus');

		\loan\LoanLib::create($eLoan);

		$pages = ManagementFileLib::getPages($eFinancialYear);
		$managementFile = ManagementFileLib::computePages($this->eStructure, $eFinancialYear, $pages, TRUE);

		$eStructure = \structure\Structure::getConnected();

		$pdf = new ManagementFileUi()->getPdf($eStructure, $eFinancialYear, $pages, $managementFile, []);

		$this->assertTrue(str_contains($pdf, encode($name)), 'le nom de l\'emprunt, échappé');
		$this->assertFalse(str_contains($pdf, '<atelier>'), 'jamais le nom brut');
		$this->assertTrue(str_contains($pdf, \util\TextUi::money(12000.0, precision: 0)), 'le capital restant dû au 31/12/2026');

	}

	/**
	 * Le droit de lire les emprunts arrive à la route signée du PDF dans ses arguments (`loans`), que
	 * `PdfLib::generateDocument()` pose pour qui peut les lire : sans l'argument, le dossier sort sans l'état des
	 * emprunts, avec lui il le porte. La route est appelée par sa seule signature, sans membre ni structure connectée,
	 * comme `\journal\MicroBookFixtureTest::callPdf()`, sur l'exercice 2025 clos. L'argument ajouté à une adresse
	 * signée sans lui ne passe pas la signature.
	 */
	public function testLoanStatementRight(): void {

		$this->setClock('2026-10-23 12:00:00');
		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAdminOnline();

		$eFinancialYear = $this->findFinancialYearByYear('2025');

		if(
			$this->assertDecorPresent($eFinancialYear->notEmpty() and $eFinancialYear->isClosed(), 'F1 a son exercice 2025 clos') === FALSE or
			$this->assertDecorPresent(\loan\LoanLib::getAll()->empty(), 'aucun emprunt saisi') === FALSE
		) {
			return;
		}

		$eLoan = new \loan\Loan(['eFinancialYear' => \loan\LoanLib::getFinancialYear(\structure\Structure::getConnected())]);

		$fw = new \FailWatch();

		$eLoan->build(\loan\LoanLib::getPropertiesCreate()($eLoan), [
			'name' => 'Prêt tracteur',
			'status' => \loan\Loan::SIGNED,
			'accountLabel' => '16470000',
			'capital' => '24000',
			'releasedAt' => '2025-01-01',
			'firstDueAt' => '2025-01-15',
			'frequency' => \loan\Loan::MONTHLY,
			'dues' => '24',
			'rate' => '0',
			'method' => \loan\Loan::CONSTANT_PAYMENT,
			'deferral' => '0',
			'deferralType' => '',
			'insurance' => '',
			'fees' => '',
			'knownAt' => '',
			'knownCapital' => '',
		]);

		$this->assertTrue($fw->ok(), 'l\'emprunt se crée sans refus');

		\loan\LoanLib::create($eLoan);

		$data = $this->callPdf($eFinancialYear, []);
		$this->assertEquals(\ViewAction::class, $data->action, 'sans l\'argument : le dossier se rend');
		$this->assertEquals(NULL, $data->managementFile[ManagementFileLib::PAGE_DEBT]['loanStatement'], 'sans l\'argument : aucun état des emprunts');

		$data = $this->callPdf($eFinancialYear, [], ['loans' => '1']);
		$this->assertEquals(\NotAllowedAction::class, $data->action, 'l\'argument ajouté à une adresse signée sans lui : refusée');

		$data = $this->callPdf($eFinancialYear, ['loans' => 1]);
		$this->assertEquals(\ViewAction::class, $data->action, 'avec l\'argument : le dossier se rend');
		$this->assertEquals([$eLoan['id']], array_keys($data->managementFile[ManagementFileLib::PAGE_DEBT]['loanStatement']['loans'] ?? []), 'avec l\'argument : l\'état des emprunts');

	}

	/**
	 * `PdfLib::getDocumentArguments()` ne pose `loans` que pour le dossier de gestion, et pour qui peut lire les
	 * emprunts : l'administrateur, pas le membre qui n'a que l'analyse de la comptabilité (son rôle est posé comme
	 * dans `ManagementFileLoansTest::testReadRight()`), ni personne quand aucun utilisateur n'est en ligne, comme
	 * dans la file. Les filtres reçus passent tels quels.
	 */
	public function testDocumentArguments(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAdminOnline();
		\structure\MemberLib::clearCache();

		$eFinancialYear = $this->getFinancialYear();
		$type = \financialYear\DocumentLib::MANAGEMENT_FILE;

		$expected = [
			'structure' => $this->eStructure['id'],
			'financialYear' => $eFinancialYear['id'],
			'type' => $type,
			'precision' => 2,
		];

		$this->assertEquals($expected + ['loans' => 1], PdfLib::getDocumentArguments($this->eStructure, $eFinancialYear, $type, ['precision' => 2]), 'administrateur : le dossier porte les emprunts');
		$this->assertEquals(array_replace($expected, ['type' => \financialYear\DocumentLib::SIG]), PdfLib::getDocumentArguments($this->eStructure, $eFinancialYear, \financialYear\DocumentLib::SIG, ['precision' => 2]), 'administrateur, un autre document : aucun argument des emprunts');

		\structure\MemberLib::clearCache();
		\structure\MemberLib::getOnline()[$this->eStructure['id']]['role'] = new \structure\Role([
			'admin' => FALSE,
			'accounting' => \structure\Role::DENIED,
			'accountingAnalyze' => TRUE,
			'selling' => FALSE,
			'planning' => \structure\Role::DENIED,
			'productionAnalyze' => FALSE,
			'productionObserve' => FALSE,
			'commercialisationAnalyze' => FALSE,
		]);

		$this->assertEquals($expected, PdfLib::getDocumentArguments($this->eStructure, $eFinancialYear, $type, ['precision' => 2]), 'analyse seule : aucun argument des emprunts');

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(new \user\User());
		\structure\MemberLib::clearCache();

		try {
			$this->assertEquals($expected, PdfLib::getDocumentArguments($this->eStructure, $eFinancialYear, $type, ['precision' => 2]), 'personne en ligne : aucun argument des emprunts');
		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
			\structure\MemberLib::clearCache();
		}

	}

	/**
	 * La route distante du dossier, appelée par sa seule signature, sans utilisateur ni structure connectée, comme
	 * `\journal\MicroBookFixtureTest::callPdf()`. `$added` s'ajoute aux arguments après la signature. `$render` joue
	 * aussi la vue, comme pour `pdf.js`, et pose le document rendu dans `html`. Le membre et la structure du cas sont
	 * rendus ensuite.
	 */
	private function callPdf(\financialYear\FinancialYear $eFinancialYear, array $more, array $added = [], bool $render = FALSE): \stdClass {

		$route = 'overview/pdf/managementFile';

		$url = \Lime::signRemote('accounting', '/'.$route.'?'.http_build_query([
			'structure' => $this->eStructure['id'],
			'financialYear' => $eFinancialYear['id'],
			'type' => \financialYear\DocumentLib::MANAGEMENT_FILE,
		] + $more));

		parse_str(parse_url($url, PHP_URL_QUERY), $get);
		$get = $added + $get;

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		$requestUriInitial = $_SERVER['REQUEST_URI'] ?? NULL;
		$_SERVER['REQUEST_URI'] = $url;

		[$getInitial, $requestInitial] = [$_GET, $_REQUEST];
		[$_GET, $_REQUEST] = [$get, $get];

		$eUserInitial = \user\ConnectionLib::getOnline();
		$eStructureInitial = \structure\Structure::getConnected();
		\user\ConnectionLib::setOnline(new \user\User());
		\structure\Structure::resetConnected();

		$data = new \stdClass();

		try {
			\Page::execute([new \ReflectionMethod(\Page::class, 'getIndexPages')->invoke(NULL, $route)], $data);
			$data->action = 'aucune action';
		} catch(\ViewAction $action) {
			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
			$data->action = \ViewAction::class;
			if($render) {
				ob_start();
				try {
					$action->run();
				} finally {
					$data->html = ob_get_clean();
				}
			}
		} catch(\Action $action) {
			$data->action = get_class($action);
		} finally {
			[$_GET, $_REQUEST] = [$getInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
			\structure\Structure::setConnected($eStructureInitial);

			if($requestUriInitial === NULL) {
				unset($_SERVER['REQUEST_URI']);
			} else {
				$_SERVER['REQUEST_URI'] = $requestUriInitial;
			}

			\structure\StructureLib::connectDatabase($this->eStructure);
		}

		return $data;

	}

	/**
	 * L'assujettissement écrit sans `build()` : le test pose l'état dont il a besoin, que le formulaire de la
	 * configuration n'a pas à valider ici, et `AccountingTest::setUp()` a retiré l'historique qui primerait sur lui.
	 */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

	}

}
?>
