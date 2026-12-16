<?php
namespace overview;

/**
 * Le dossier de gestion d'un exercice : qui y a droit, et ce que chaque sorte d'écriture déplace dans le tableau
 * de financement (R13 à R18), le bilan fonctionnel (R27 à R30) et le partage de l'EBE (R21 à R23).
 *
 * Chaque cas mesure `computeFinancialYear()` avant et après une écriture équilibrée, et lit la différence : tous
 * les cas et les quatre régimes écrivent sur le même exercice, chacun trouve donc les écritures des précédents.
 * Les montants attendus viennent de la spécification, ligne par ligne, et non de la sortie du calcul. Après
 * chaque écriture, les gardes de R18 et R30 ne bougent pas : une écriture équilibrée qui casse l'identité est un
 * défaut du tableau.
 *
 * Le calcul ne lit pas l'état de l'exercice, que seul `acceptManagementFile()` garde : les écritures se passent
 * donc sur l'exercice ouvert du jour, sans le clore.
 *
 * Lancement : dev/test package=overview file=ManagementFile
 */
class ManagementFileTest extends \preaccounting\FecFixtureTest {

	/**
	 * Le dossier existe pour un exercice clos, en comptabilité comme au livre des recettes, qui a son dossier allégé,
	 * hors plan associatif (R1, R3, R50). L'exercice se ferme en mémoire : `acceptManagementFile()` ne lit que ses
	 * propriétés.
	 *
	 * La liste bêta ne se prouve pas en dev, où `IS_MANAGEMENT_FILE_ACTIVE` vaut TRUE et ouvre le dossier à toutes
	 * les structures : le cas d'une structure hors liste ne peut y être que vrai.
	 */
	public function testAcceptClosedOutsideAssociation(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eFinancialYear = $this->getFinancialYear();

			$eFinancialYearClosed = clone $eFinancialYear;
			$eFinancialYearClosed['status'] = \financialYear\FinancialYear::CLOSE;
			$eFinancialYearClosed['closeDate'] = \Clock::date();

			$this->assertTrue($eFinancialYearClosed->acceptManagementFile(), $label.' : un exercice clos a son dossier');

			$eFinancialYearOpen = clone $eFinancialYearClosed;
			$eFinancialYearOpen['status'] = \financialYear\FinancialYear::OPEN;
			$eFinancialYearOpen['closeDate'] = NULL;

			$this->assertFalse($eFinancialYearOpen->acceptManagementFile(), $label.' : un exercice ouvert ou rouvert n\'a pas de dossier');

			$eFinancialYearAssociation = clone $eFinancialYearClosed;
			$eFinancialYearAssociation['plan'] = \financialYear\FinancialYear::ASSOCIATION;

			$this->assertFalse($eFinancialYearAssociation->acceptManagementFile(), $label.' : le plan associatif n\'a pas de dossier');

		});

	}

	/**
	 * Les pages de chaque tenue (R50), et celle du seuil au micro-BA quand l'exercice se lit en encaissements (R45) :
	 * au livre des recettes, ou en comptabilité de trésorerie. F1 passe la porte de l'engagement, qu'un exercice à
	 * l'engagement met donc en service.
	 */
	public function testPages(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			foreach([\financialYear\FinancialYear::MICRO_BA, \financialYear\FinancialYear::MICRO_ENTREPRISE, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE] as $taxSystem) {

				// Le livre des recettes ne se tient qu'en trésorerie (`FinancialYear::properties()`, étape `cashReceipts`)
				$accountingTypes = $isAccounting ? [\financialYear\FinancialYear::CASH, \financialYear\FinancialYear::ACCRUAL] : [\financialYear\FinancialYear::CASH];

				foreach($accountingTypes as $accountingType) {

					$eFinancialYear = clone $this->getFinancialYear();
					$eFinancialYear['taxSystem'] = $taxSystem;
					$eFinancialYear['accountingType'] = $accountingType;

					$pages = $isAccounting ?
						['annee', 'argent', 'revenu', 'soldes', 'equilibre', 'endettement', 'amortissements'] :
						['recettes', 'argent'];

					if($taxSystem === \financialYear\FinancialYear::MICRO_BA and $accountingType === \financialYear\FinancialYear::CASH) {
						$pages[] = 'seuil';
					}

					$this->assertEquals($pages, ManagementFileLib::getPages($eFinancialYear), $label.', '.$taxSystem.', '.$accountingType.' : les pages du dossier');

				}

			}

			$this->assertEquals('argent', ManagementFileLib::getPage(['recettes', 'argent'], 'argent'), $label.' : une page de la liste s\'ouvre');
			$this->assertEquals('recettes', ManagementFileLib::getPage(['recettes', 'argent'], 'endettement'), $label.' : une page hors de la liste ouvre la première');

		});

	}

	public function testEachEntryMovesTheTable(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			// Un emprunt encaissé est une ressource stable, son remboursement un emploi et une part des annuités (R16, R17, R33)
			$this->assertMoves('emprunt encaissé', [['5120', 'debit'], ['1640', 'credit']], [
				'financing.loans' => 1000.0, 'resources' => 1000.0, 'uses' => 0.0, 'treasuryVariation' => 1000.0, 'workingCapitalVariation' => 0.0,
			], $label);

			$this->assertMoves('emprunt remboursé', [['1640', 'debit'], ['5120', 'credit']], [
				'financing.loanRepayments' => 1000.0, 'uses' => 1000.0, 'annuities' => 1000.0, 'share.annuities' => 1000.0, 'treasuryVariation' => -1000.0,
			], $label);

			// Un investissement payé à crédit est un emploi, la dette au fournisseur baisse le BFR et non la trésorerie (R17, R29)
			$this->assertMoves('investissement à crédit', [['2154', 'debit'], ['4040', 'credit']], [
				'financing.investments' => 1000.0, 'uses' => 1000.0, 'workingCapitalVariation' => -1000.0, 'treasuryVariation' => 0.0,
			], $label);

			$this->assertMoves('subvention d\'investissement', [['5120', 'debit'], ['1310', 'credit']], [
				'financing.grants' => 1000.0, 'resources' => 1000.0, 'treasuryVariation' => 1000.0,
			], $label);

			$this->assertMoves('augmentation de capital', [['5120', 'debit'], ['1010', 'credit']], [
				'financing.capitalIncreases' => 1000.0, 'resources' => 1000.0, 'treasuryVariation' => 1000.0,
			], $label);

			// Un prélèvement et un apport de l'exploitant entrent dans sa part de l'EBE, en sens contraire (R23)
			$this->assertMoves('prélèvement de l\'exploitant', [['1080', 'debit'], ['5120', 'credit']], [
				'financing.ownerWithdrawals' => 1000.0, 'uses' => 1000.0, 'share.rest' => -1000.0, 'treasuryVariation' => -1000.0,
			], $label);

			$this->assertMoves('apport de l\'exploitant', [['5120', 'debit'], ['1080', 'credit']], [
				'financing.ownerContributions' => 1000.0, 'resources' => 1000.0, 'share.rest' => 1000.0, 'treasuryVariation' => 1000.0,
			], $label);

			// La rémunération de l'exploitant créditée à son compte ne se décaisse pas : elle sort de l'EBE, revient à la CAF,
			// sa contrepartie au 108 n'est pas un apport, et elle n'entre dans sa part qu'au prélèvement qui la solde (R13,
			// R21, R23, R60, CL-57)
			$this->assertMoves('rémunération de l\'exploitant créditée au 108', [['6440', 'debit'], ['1080', 'credit']], [
				'result' => -1000.0, 'ebe' => -1000.0, 'remuneration' => 1000.0, 'ebeBeforeRemuneration' => 0.0, 'caf' => 0.0,
				'financing.ownerContributions' => 0.0, 'financing.ownerWithdrawals' => 0.0, 'share.rest' => 0.0, 'share.available' => 0.0,
			], $label);

			$this->assertMoves('rémunération de l\'exploitant prélevée', [['1080', 'debit'], ['5120', 'credit']], [
				'financing.ownerWithdrawals' => 1000.0, 'share.rest' => -1000.0, 'treasuryVariation' => -1000.0,
			], $label);

			// Payée par la banque, elle est un prélèvement, compté une fois (R60, CL-57)
			$this->assertMoves('rémunération de l\'exploitant payée par la banque', [['6440', 'debit'], ['5120', 'credit']], [
				'result' => -1000.0, 'remuneration' => 1000.0, 'caf' => 0.0, 'financing.ownerWithdrawals' => 1000.0,
				'share.rest' => -1000.0, 'treasuryVariation' => -1000.0,
			], $label);

			// Les cotisations personnelles restent une charge, payée par la trésorerie (R22)
			$this->assertMoves('cotisations de l\'exploitant', [['6460', 'debit'], ['5120', 'credit']], [
				'result' => -1000.0, 'contributions' => 1000.0, 'caf' => -1000.0, 'treasuryVariation' => -1000.0,
			], $label);

			// Une dotation est réintégrée à la CAF : elle ne change ni les ressources ni la trésorerie (R13)
			$this->assertMoves('dotation aux amortissements', [['6811', 'debit'], ['28154', 'credit']], [
				'result' => -1000.0, 'caf' => 0.0, 'resources' => 0.0, 'fundsVariation' => 0.0,
			], $label);

			// Des intérêts courus pèsent sur la CAF et entrent aux annuités, leur dette au BFR et non aux emprunts (R27, R33)
			$this->assertMoves('intérêts courus', [['6611', 'debit'], ['1688', 'credit']], [
				'result' => -1000.0, 'caf' => -1000.0, 'interests' => 1000.0, 'annuities' => 1000.0, 'financing.loans' => 0.0,
				'workingCapitalVariation' => -1000.0, 'treasuryVariation' => 0.0,
			], $label);

			$this->assertMoves('vente à crédit', [['4110', 'debit'], ['7010', 'credit']], [
				'revenue' => 1000.0, 'result' => 1000.0, 'caf' => 1000.0, 'workingCapitalVariation' => 1000.0, 'treasuryVariation' => 0.0,
			], $label);

			// Une écriture dont les deux lignes tombent dans la même catégorie n'est ni une ressource ni un emploi (R58)
			$this->assertMoves('immobilisation en cours mise en service', [['2154', 'debit'], ['2313', 'credit']], [
				'financing.investments' => 0.0, 'uses' => 0.0, 'fundsVariation' => 0.0,
			], $label);

			$this->assertMoves('compte de l\'exploitant viré au capital', [['1080', 'debit'], ['1010', 'credit']], [
				'financing.ownerWithdrawals' => 0.0, 'financing.capitalIncreases' => 0.0, 'resources' => 0.0, 'uses' => 0.0,
			], $label);

		});

	}

	/**
	 * Les comptes que la catégorie de leur classe ne suffit pas à lire : intérêts courus d'un emprunt du 164,
	 * rémunération de l'exploitant au plan agricole, TVA d'un achat payé par l'exploitant, cession, titres et
	 * créances immobilisées remboursés, dividendes.
	 */
	public function testEachAccountMovesTheTable(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			// Les intérêts courus d'un emprunt bancaire, au 16480, sont une dette d'exploitation et non un emprunt, à leur
			// constatation comme à leur paiement (R27, reprise 5 du plan : 48 lignes au débit et 48 au crédit sur une structure)
			$this->assertMoves('intérêts courus du 164 constatés', [['6611', 'debit'], ['16480', 'credit']], [
				'interests' => 1000.0, 'caf' => -1000.0, 'financing.loans' => 0.0, 'workingCapitalVariation' => -1000.0,
			], $label);

			$this->assertMoves('intérêts courus du 164 payés', [['16480', 'debit'], ['5120', 'credit']], [
				'financing.loanRepayments' => 0.0, 'annuities' => 0.0, 'uses' => 0.0, 'workingCapitalVariation' => 1000.0, 'treasuryVariation' => -1000.0,
			], $label);

			// Au plan agricole, la rémunération de l'exploitant d'une société se passe au 64116 ou au 64117 contre son
			// compte courant : comme le 644, elle revient à la CAF, sa contrepartie n'est pas un apport, et elle attend son
			// prélèvement pour entrer dans sa part (R13, R21, R23, R60)
			foreach(['64116', '64117'] as $class) {

				$this->assertMoves('rémunération de l\'exploitant au '.$class, [[$class, 'debit'], ['4551', 'credit']], [
					'ebe' => -1000.0, 'remuneration' => 1000.0, 'ebeBeforeRemuneration' => 0.0, 'caf' => 0.0,
					'financing.ownerContributions' => 0.0, 'share.rest' => 0.0, 'treasuryVariation' => 0.0,
				], $label);

			}

			// Un achat que l'exploitant paie de sa poche est un apport de son montant TTC ; la TVA déductible en est une
			// créance, au BFR (R23)
			$this->assertMoves('achat payé par l\'exploitant', [['6060', 'debit', 100.0], ['44566', 'debit', 20.0], ['1080', 'credit', 120.0]], [
				'result' => -100.0, 'caf' => -100.0, 'financing.ownerContributions' => 120.0, 'share.rest' => 20.0,
				'resources' => 20.0, 'workingCapitalVariation' => 20.0, 'treasuryVariation' => 0.0,
			], $label);

			// Une cession compte par son produit, que la CAF retranche du résultat ; la sortie de l'actif n'est ni une
			// ressource ni un emploi (R13, R16, CL-25). Le 775 et le 675 d'avant 2025 se lisent comme le 757 et le 657
			// (R10, CL-18).
			foreach([['7750', '6750'], ['7570', '6570']] as [$product, $netValue]) {

				$this->assertMoves('produit de cession au '.$product, [['4620', 'debit', 600.0], [$product, 'credit', 600.0]], [
					'result' => 600.0, 'caf' => 0.0, 'disposals' => 600.0, 'resources' => 600.0, 'workingCapitalVariation' => 600.0,
				], $label);

				$this->assertMoves('sortie de l\'actif au '.$netValue, [['28154', 'debit', 400.0], [$netValue, 'debit', 600.0], ['2154', 'credit', 1000.0]], [
					'result' => -600.0, 'caf' => 0.0, 'financing.investments' => 0.0, 'resources' => 0.0, 'uses' => 0.0,
				], $label);

			}

			// La quote-part d'une subvention virée au résultat ne se reçoit ni ne se rend : la CAF la retranche par le 747,
			// et le 139 débité n'est pas une subvention rendue (R13, R16)
			$this->assertMoves('quote-part de subvention virée au résultat', [['1390', 'debit'], ['7470', 'credit']], [
				'result' => 1000.0, 'caf' => 0.0, 'financing.grants' => 0.0, 'resources' => 0.0,
			], $label);

			// La même quote-part virée directement depuis le 13, sans passer par le 139 (R16, CL-61)
			$this->assertMoves('quote-part de subvention virée au résultat par le 130', [['1300', 'debit'], ['7470', 'credit']], [
				'result' => 1000.0, 'caf' => 0.0, 'financing.grants' => 0.0, 'resources' => 0.0,
			], $label);

			// Sans 747 en face, le 13 débité est une subvention rendue
			$this->assertMoves('subvention rendue', [['1300', 'debit'], ['5120', 'credit']], [
				'result' => 0.0, 'financing.grants' => -1000.0, 'resources' => -1000.0, 'treasuryVariation' => -1000.0,
			], $label);

			// Le 747 de l'écriture ne couvre du 13 débité que son propre montant : le reste est rendu
			$this->assertMoves('quote-part et subvention rendue dans une même écriture', [['1300', 'debit', 1000.0], ['7470', 'credit', 600.0], ['5120', 'credit', 400.0]], [
				'result' => 600.0, 'caf' => 0.0, 'financing.grants' => -400.0, 'resources' => -400.0, 'treasuryVariation' => -400.0,
			], $label);

			// Le 747 se partage entre les 13 débités de l'écriture, et seul le reste est rendu
			$this->assertMoves('quote-part sur deux comptes de subvention', [['1310', 'debit', 600.0], ['1300', 'debit', 600.0], ['7470', 'credit', 1000.0], ['5120', 'credit', 200.0]], [
				'result' => 1000.0, 'caf' => 0.0, 'financing.grants' => -200.0, 'resources' => -200.0, 'treasuryVariation' => -200.0,
			], $label);

			// Le 139 crédité solde la subvention amortie, et le 747 vire le reste du 13 au résultat : rien n'est rendu
			$this->assertMoves('subvention amortie soldée et quote-part virée', [['1300', 'debit', 1600.0], ['1390', 'credit', 1000.0], ['7470', 'credit', 600.0]], [
				'result' => 600.0, 'caf' => 0.0, 'financing.grants' => 0.0, 'resources' => 0.0, 'treasuryVariation' => 0.0,
			], $label);

			// La quote-part ne couvre que le 13 débité : une subvention reçue sur un autre 13 de l'écriture reste reçue
			$this->assertMoves('quote-part et subvention reçue dans une même écriture', [['1300', 'debit'], ['7470', 'credit'], ['5120', 'debit'], ['1310', 'credit']], [
				'result' => 1000.0, 'caf' => 0.0, 'financing.grants' => 1000.0, 'resources' => 1000.0, 'treasuryVariation' => 1000.0,
			], $label);

			// La contre-passation d'une quote-part n'est pas une subvention reçue (R16, CL-61)
			$this->assertMoves('contre-passation d\'une quote-part', [['7470', 'debit'], ['1300', 'credit']], [
				'result' => -1000.0, 'caf' => 0.0, 'financing.grants' => 0.0, 'resources' => 0.0,
			], $label);

			$this->assertMoves('contre-passation d\'une quote-part par le 139', [['7470', 'debit'], ['1390', 'credit']], [
				'result' => -1000.0, 'caf' => 0.0, 'financing.grants' => 0.0, 'resources' => 0.0,
			], $label);

			$this->assertMoves('contre-passation d\'une quote-part au 777', [['7770', 'debit'], ['1300', 'credit']], [
				'result' => -1000.0, 'caf' => 0.0, 'financing.grants' => 0.0, 'resources' => 0.0,
			], $label);

			// Une quote-part puis sa contre-passation dans l'exercice ne laissent rien au tableau
			$before = ManagementFileLib::computeFinancialYear($this->getFinancialYear());

			$this->write('quote-part virée par le 130', [['1300', 'debit'], ['7470', 'credit']]);
			$this->write('quote-part contre-passée', [['7470', 'debit'], ['1300', 'credit']]);

			$after = ManagementFileLib::computeFinancialYear($this->getFinancialYear());

			foreach(['result', 'caf', 'financing.grants', 'resources', 'treasuryVariation', 'gaps.financing', 'gaps.treasury', 'financingGap'] as $key) {
				$this->assertEquals(0.0, round($this->read($after, $key) - $this->read($before, $key), 2), $label.' : une quote-part puis sa contre-passation ne déplacent pas '.$key);
			}

			// Avant 2025, la quote-part se virait au 777 (R10, CL-61)
			$this->assertMoves('quote-part de subvention virée au résultat par le 777', [['1300', 'debit'], ['7770', 'credit']], [
				'result' => 1000.0, 'caf' => 0.0, 'financing.grants' => 0.0, 'resources' => 0.0,
			], $label);

			// Des titres et des créances immobilisées remboursés au nominal sont des désinvestissements (R16, reprise 7)
			foreach(['2620', '2715'] as $class) {

				$this->assertMoves('remboursement au '.$class, [['5120', 'debit'], [$class, 'credit']], [
					'financing.financialAssetRepayments' => 1000.0, 'financing.investments' => 0.0, 'resources' => 1000.0, 'treasuryVariation' => 1000.0,
				], $label);

			}

			// Les dividendes se décident au 457 contre le 12, sans flux, et deviennent un emploi quand ils se paient (R17, R19, R58)
			$this->assertMoves('dividendes décidés', [['1200', 'debit'], ['4570', 'credit']], [
				'financing.dividends' => 0.0, 'financing.ownerWithdrawals' => 0.0, 'uses' => 0.0,
			], $label);

			$this->assertMoves('dividendes payés', [['4570', 'debit'], ['5120', 'credit']], [
				'financing.dividends' => 1000.0, 'uses' => 1000.0, 'treasuryVariation' => -1000.0,
			], $label);

		});

	}

	/**
	 * Une écriture d'à-nouveau ou d'affectation du résultat, au premier jour de l'exercice, appartient au bilan
	 * d'ouverture : elle déplace les soldes d'ouverture et de clôture ensemble, et rien du tableau de financement
	 * (R26, R19).
	 */
	public function testOpeningIsNotAMovement(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$this->assertMoves('emprunt repris à l\'ouverture', [['5120', 'debit'], ['1640', 'credit']], [
				'opening.treasury' => 1000.0, 'opening.funds' => 1000.0, 'closing.treasury' => 1000.0,
				'treasuryVariation' => 0.0, 'financing.loans' => 0.0, 'resources' => 0.0,
			], $label, opening: TRUE);

			$this->assertMoves('résultat affecté à l\'exploitant à l\'ouverture', [['1200', 'debit'], ['4558', 'credit']], [
				'opening.funds' => -1000.0, 'opening.workingCapital' => -1000.0, 'workingCapitalVariation' => 0.0,
				'financing.ownerWithdrawals' => 0.0, 'share.rest' => 0.0, 'uses' => 0.0,
			], $label, opening: TRUE);

		});

	}

	/**
	 * Le bilan de clôture que lit la page de l'endettement (R9, R31, R32). Un emprunt encaissé grossit les dettes
	 * et le total, un apport les capitaux propres et le total ; les ratios rapportent chacun au total.
	 */
	public function testSheet(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eFinancialYear = $this->getFinancialYear();

			$before = ManagementFileLib::computeSheet($eFinancialYear);

			$this->write('emprunt encaissé', [['5120', 'debit'], ['1640', 'credit']]);

			$afterLoan = ManagementFileLib::computeSheet($eFinancialYear);

			$this->assertEquals(1000.0, round($afterLoan['debts'] - $before['debts'], 2), $label.' : un emprunt grossit les dettes');
			$this->assertEquals(1000.0, round($afterLoan['total'] - $before['total'], 2), $label.' : un emprunt grossit le total du bilan');
			$this->assertEquals(0.0, round($afterLoan['equity'] - $before['equity'], 2), $label.' : un emprunt ne change pas les capitaux propres');

			$this->write('apport de l\'exploitant', [['5120', 'debit'], ['1080', 'credit']]);

			$afterContribution = ManagementFileLib::computeSheet($eFinancialYear);

			$this->assertEquals(1000.0, round($afterContribution['equity'] - $afterLoan['equity'], 2), $label.' : un apport grossit les capitaux propres');
			$this->assertEquals(1000.0, round($afterContribution['total'] - $afterLoan['total'], 2), $label.' : un apport grossit le total du bilan');

			$total = $before['total'] + 2000.0;

			$this->assertEquals(round(($before['equity'] + 1000.0) / $total * 100, 2), round($afterContribution['autonomy'], 2), $label.' : l\'autonomie rapporte les capitaux propres au total (R31)');
			$this->assertEquals(round(($before['debts'] + 1000.0) / $total * 100, 2), round($afterContribution['debtRatio'], 2), $label.' : le taux d\'endettement rapporte les dettes au total (R32)');

		});

	}

	/**
	 * L'historique remonte les exercices clos qui précèdent sans interruption, dans la même tenue et sur le même
	 * plan (R5, R7). Le décor porte 2024 et 2025 clos avant l'exercice du jour : le plafond de cinq exercices n'y
	 * est pas atteignable.
	 */
	public function testHistory(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eFinancialYear = $this->getFinancialYear();
			$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

			// Le décor tient 2024 et 2025 en comptabilité complète : un exercice du jour au livre des recettes n'a pas d'historique
			$this->assertEquals(
				$accountingMode === \financialYear\FinancialYear::ACCOUNTING ? [$eFinancialYear['id'], $eFinancialYearPrevious['id'], \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYearPrevious)['id']] : [$eFinancialYear['id']],
				ManagementFileLib::getHistory($eFinancialYear, [])->getIds(),
				$label.' : l\'historique remonte les exercices clos de la même tenue, le plus récent en premier'
			);

			foreach([
				'un exercice rouvert' => ['status' => \financialYear\FinancialYear::OPEN],
				'un changement de plan' => ['plan' => \financialYear\FinancialYear::ASSOCIATION],
			] as $case => $values) {

				// Le décor change l'exercice précédent sans `build()` : il pose l'état que l'historique lit, que ni la
				// réouverture ni le plan ne prennent par un formulaire ici, et le rollback le défait
				\financialYear\FinancialYear::model()
					->whereId($eFinancialYearPrevious['id'])
					->update($values);

				$this->assertEquals([$eFinancialYear['id']], ManagementFileLib::getHistory($eFinancialYear, [])->getIds(), $label.' : '.$case.' arrête l\'historique');

				\financialYear\FinancialYear::model()
					->whereId($eFinancialYearPrevious['id'])
					->update(array_intersect_key($eFinancialYearPrevious->getArrayCopy(), $values));

			}

		});

	}

	/**
	 * Au livre des recettes, les montants restent natifs (R52) : une vente de 100 HT et 5,50 de TVA vaut 100 pour une
	 * structure assujettie, dont la TVA va au 445, et 105,50 pour une structure qui ne l'est pas. Les aides sont le 74
	 * sans le 741 du remboursement forfaitaire ni le 747 (R51), et leur part se rapporte aux recettes. F1 n'a aucune
	 * écriture de classe 7 : les recettes et les aides se lisent telles quelles, les dépenses par différence.
	 */
	public function testReceipts(): void {

		foreach([TRUE, FALSE] as $hasVat) {

			$label = $hasVat ? 'assujettie' : 'non assujettie';

			$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);
			$this->setVatHistory([$this->getFinancialYear()['startDate'] => $hasVat]);

			// Le tour précédent a écrit sur le même exercice : sans OperationLib, le décor efface ses lignes de classe 7
			\journal\Operation::model()->whereFinancialYear($this->getFinancialYear())->whereAccountLabel('LIKE', '7%')->delete();

			$before = $this->computeReceipts();

			if($hasVat) {
				$this->write('vente assujettie', [['5120', 'debit', 105.5], ['7011', 'credit', 100.0], ['44571', 'credit', 5.5]]);
			} else {
				$this->write('vente non assujettie', [['5120', 'debit', 105.5], ['7011', 'credit', 105.5]]);
			}

			$this->write('aides', [['5120', 'debit', 900.0], ['7440', 'credit', 300.0], ['74111', 'credit', 200.0], ['7470', 'credit', 400.0]]);
			$this->write('achat', [['6011', 'debit', 50.0], ['5120', 'credit', 50.0]]);

			$after = $this->computeReceipts();

			$receipts = $hasVat ? 1000.0 : 1005.5;

			$this->assertEquals($receipts, $after['receipts'], $label.' : la vente native et les trois produits du 74');
			$this->assertEquals(300.0, $after['aids'], $label.' : l\'aide du 744, sans le 741 ni le 747');
			$this->assertEquals(round(300 / $receipts * 100, 6), round($after['aidsShare'], 6), $label.' : la part des aides dans les recettes');
			$this->assertEquals(50.0, round($after['expenses'] - $before['expenses'], 2), $label.' : l\'achat est une dépense');
			$this->assertEquals(round($after['receipts'] - $after['expenses'], 2), $after['balance'], $label.' : le solde des recettes et des dépenses');
			$this->assertEquals($hasVat, $after['hasVat'], $label.' : l\'en-tête dit l\'assujettissement');
			$this->assertEquals([], $after['vatChanges'], $label.' : sans changement dans l\'exercice');

		}

	}

	/**
	 * R53 : chaque poste de l'argent du livre des recettes, en entrée positive et sortie négative, et le solde des
	 * encaissements et des décaissements qui en est la somme, hors classe 5. Les écarts attendus viennent des
	 * écritures : 1 000 - 400 - 300 + 200 + 50 + 2 000 - 1 500 - 10 = 1 040, ce que la banque a gagné.
	 */
	public function testCashReceiptsMoney(): void {

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);
		$this->setHasVat(TRUE);

		$before = $this->computeMoney();

		$this->write('vente', [['5120', 'debit', 1000.0], ['7011', 'credit', 1000.0]]);
		$this->write('achat', [['6011', 'debit', 400.0], ['5120', 'credit', 400.0]]);
		$this->write('prélèvement', [['1080', 'debit', 300.0], ['5120', 'credit', 300.0]]);
		$this->write('apport', [['5120', 'debit', 200.0], ['1080', 'credit', 200.0]]);
		$this->write('TVA', [['5120', 'debit', 50.0], ['44571', 'credit', 50.0]]);
		$this->write('emprunt', [['5120', 'debit', 2000.0], ['1640', 'credit', 2000.0]]);
		$this->write('immobilisation', [['2154', 'debit', 1500.0], ['5120', 'credit', 1500.0]]);
		$this->write('autre', [['4670', 'debit', 10.0], ['5120', 'credit', 10.0]]);

		$after = $this->computeMoney();

		foreach([
			'receipts' => 1000.0,
			'expenses' => -400.0,
			'withdrawals' => -300.0,
			'contributions' => 200.0,
			'vat' => 50.0,
			'loans' => 2000.0,
			'assets' => -1500.0,
			'other' => -10.0,
		] as $line => $amount) {
			$this->assertEquals($amount, round($after['lines'][$line] - $before['lines'][$line], 2), 'le poste '.$line);
		}

		$this->assertEquals(1040.0, round($after['balance'] - $before['balance'], 2), 'le solde bouge de ce que la banque a gagné');
		$this->assertEquals(round(array_sum($after['lines']), 2), $after['balance'], 'la somme des postes vaut le solde affiché');

	}

	/**
	 * Au livre des recettes, deux colonnes ne se comparent que si leurs exercices sont assujettis de bout en bout, ou
	 * jamais, comme celui du dossier (R7, R52, CL-48). Un changement dans l'exercice du dossier le laisse seul et
	 * donne sa date, dans les deux sens. 2025 passe au livre des recettes dans la transaction ; 2024, en
	 * comptabilité, arrête toujours l'historique.
	 */
	public function testVatHistory(): void {

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);

		$eFinancialYear = $this->getFinancialYear();
		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		// Sans build() : le mode d'un exercice clos ne se change pas par un formulaire, et le rollback le défait
		\financialYear\FinancialYear::model()
			->whereId($eFinancialYearPrevious['id'])
			->update(['accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS, 'accountingType' => \financialYear\FinancialYear::CASH]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eFinancialYear = $this->getFinancialYear();
		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		$both = [$eFinancialYear['id'], $eFinancialYearPrevious['id']];
		$alone = [$eFinancialYear['id']];

		foreach([
			'toujours assujettie' => [['2024-01-01' => TRUE], $both, []],
			'jamais assujettie' => [['2024-01-01' => FALSE], $both, []],
			'assujettie au 01/01/2026' => [['2024-01-01' => FALSE, '2026-01-01' => TRUE], $alone, []],
			'assujettie au 01/06/2026' => [['2024-01-01' => FALSE, '2026-06-01' => TRUE], $alone, [['date' => '2026-05-31', 'hasVat' => TRUE]]],
			'plus assujettie au 01/06/2026' => [['2024-01-01' => TRUE, '2026-06-01' => FALSE], $alone, [['date' => '2026-05-31', 'hasVat' => FALSE]]],
			'assujettie au 01/06/2025' => [['2024-01-01' => FALSE, '2025-06-01' => TRUE], $alone, []],
		] as $case => [$history, $expected, $vatChanges]) {

			$this->setVatHistory($history);

			$vatPeriods = ManagementFileLib::getVatPeriods($this->eStructure, $eFinancialYear);
			$cFinancialYearHistory = ManagementFileLib::getHistory($eFinancialYear, $vatPeriods);

			$this->assertEquals($expected, $cFinancialYearHistory->getIds(), $case.' : l\'historique');
			$this->assertEquals($vatChanges, ManagementFileLib::compute($cFinancialYearHistory, ManagementFileLib::PAGE_RECEIPTS, $vatPeriods)[$eFinancialYear['id']]['vatChanges'], $case.' : la date du changement et le régime d\'après');

		}

		$this->setVatHistory(['2024-01-01' => FALSE, '2025-06-01' => TRUE]);

		$vatPeriods = ManagementFileLib::getVatPeriods($this->eStructure, $eFinancialYearPrevious);
		$cFinancialYearHistory = ManagementFileLib::getHistory($eFinancialYearPrevious, $vatPeriods);

		$this->assertEquals([$eFinancialYearPrevious['id']], $cFinancialYearHistory->getIds(), 'un dossier dont l\'assujettissement change reste seul');
		$this->assertEquals([['date' => '2025-05-31', 'hasVat' => TRUE]], ManagementFileLib::compute($cFinancialYearHistory, ManagementFileLib::PAGE_RECEIPTS, $vatPeriods)[$eFinancialYearPrevious['id']]['vatChanges'], 'et l\'en-tête donne la date de l\'entrée');

	}

	/**
	 * Ce qui coupe l'historique avant ses cinq exercices, que les pages disent au-dessus de leur tableau (R7,
	 * arbitrage CdP 6) : la tenue qui change, puis au livre des recettes l'assujettissement, dans les deux sens. Le
	 * décor tient 2024 et 2025 clos en comptabilité avant l'exercice du jour ; un exercice d'avant qui manque, est
	 * ouvert ou change de plan coupe sans phrase, comme un historique plein. Avec deux changements, le plus récent
	 * coupe seul : il est le seul que la boucle de `getHistory()` rencontre.
	 *
	 * L'exercice d'avant s'écrit sans `build()`, comme dans `testVatHistory()` : ni sa tenue ni son état d'exercice
	 * clos ne se changent par un formulaire, et le rollback défait le décor.
	 */
	public function testHistoryStop(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);
			$this->setVatHistory(['2024-01-01' => $hasVat]);

			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$eFinancialYear = $this->getFinancialYear();
			$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

			$this->assertEquals(
				$isCashReceipts ? ManagementFileLib::HISTORY_STOP_CASH_RECEIPTS : NULL,
				$this->getHistoryStop($eFinancialYear),
				$label.' : 2025 en comptabilité coupe le livre des recettes, et le premier exercice de la structure ne coupe rien'
			);

			\financialYear\FinancialYear::model()
				->whereId($eFinancialYearPrevious['id'])
				->update(['accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS, 'accountingType' => \financialYear\FinancialYear::CASH]);

			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			if($isCashReceipts) {

				$this->assertEquals(ManagementFileLib::HISTORY_STOP_CASH_RECEIPTS, $this->getHistoryStop($eFinancialYear), $label.' : 2025 au livre des recettes entre, 2024 en comptabilité coupe');

				$this->setVatHistory(['2024-01-01' => ($hasVat === FALSE), '2026-01-01' => $hasVat]);

				$this->assertEquals(
					$hasVat ? ManagementFileLib::HISTORY_STOP_VAT_IN : ManagementFileLib::HISTORY_STOP_VAT_OUT,
					$this->getHistoryStop($eFinancialYear),
					$label.' : l\'assujettissement de 2025 coupe avant la tenue de 2024, qui est plus ancienne'
				);

				$this->setVatHistory(['2024-01-01' => ($hasVat === FALSE), '2026-06-01' => $hasVat]);

				$this->assertEquals(NULL, $this->getHistoryStop($eFinancialYear), $label.' : un assujettissement qui change dans l\'exercice du dossier le laisse seul, sans phrase');

			} else {

				$this->assertEquals(ManagementFileLib::HISTORY_STOP_ACCOUNTING, $this->getHistoryStop($eFinancialYear), $label.' : 2025 au livre des recettes coupe la comptabilité');

			}

			\financialYear\FinancialYear::model()
				->whereId($eFinancialYearPrevious['id'])
				->update(['accountingMode' => \financialYear\FinancialYear::ACCOUNTING, 'accountingType' => $eFinancialYearPrevious['accountingType'], 'status' => \financialYear\FinancialYear::OPEN]);

			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			$this->assertEquals(NULL, $this->getHistoryStop($eFinancialYear), $label.' : un exercice d\'avant rouvert coupe sans phrase');

			\financialYear\FinancialYear::model()
				->whereId($eFinancialYearPrevious['id'])
				->update(['status' => $eFinancialYearPrevious['status']]);

			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			$cFinancialYearFull = new \Collection(array_fill(0, ManagementFileLib::HISTORY, $eFinancialYear));

			$this->assertEquals(NULL, ManagementFileLib::getHistoryStop($eFinancialYear, $cFinancialYearFull, []), $label.' : un historique plein ne dit rien');

		});

	}

	/**
	 * Une perte de l'activité sort du côté de ce qui est sorti, en montant positif, avant les annuités (planche du
	 * tour 5, 2 A), et ce qui reste n'en change pas : l'EBE, plus les apports, moins les annuités et la part de
	 * l'exploitant. Le partage n'existe qu'en comptabilité d'engagement, sur « L'argent » (`testPages()`), et
	 * l'assujettissement ne touche ni les charges ni les apports du décor : un seul régime suffit. Une charge d'un
	 * million rend l'EBE négatif quoi que les cas précédents aient écrit ; un apport de deux millions donne des apports
	 * nets, puis un prélèvement de quatre millions une part de l'exploitant, la perte du premier cas restant écrite.
	 */
	public function testShareLoss(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(FALSE);

		$this->write('charge', [['6011', 'debit', 1000000.0], ['5120', 'credit', 1000000.0]]);

		foreach([
			'apports nets' => [[['5120', 'debit', 2000000.0], ['1080', 'credit', 2000000.0]], TRUE],
			'prélèvements nets' => [[['1080', 'debit', 4000000.0], ['5120', 'credit', 4000000.0]], FALSE],
		] as $case => [$lines, $hasContributions]) {

			$this->write($case, $lines);

			$share = ManagementFileLib::computeFinancialYear($this->getFinancialYear())['share'];

			$this->assertTrue($share['available'] < 0.0, $case.' : l\'EBE avant rémunération est négatif');
			$this->assertEquals($hasContributions, $share['contributions'] > 0.0, $case.' : les apports nets, ou la part de l\'exploitant');
			$this->assertEquals($hasContributions, $share['owner'] === 0.0, $case.' : jamais les deux à la fois');
			$this->assertEquals(-$share['available'], $share['loss'], $case.' : la perte est l\'opposé de l\'EBE');
			$this->assertEquals($share['contributions'], $share['in'], $case.' : ce qui est entré ne porte que les apports');
			$this->assertEquals(round($share['loss'] + $share['annuities'] + $share['owner'], 2), round($share['out'], 2), $case.' : ce qui est sorti porte la perte');
			$this->assertEquals(round($share['available'] + $share['contributions'] - $share['annuities'] - $share['owner'], 2), round($share['rest'], 2), $case.' : ce qui reste n\'en change pas');

		}

	}

	private function getHistoryStop(\financialYear\FinancialYear $eFinancialYear): ?string {

		$vatPeriods = $eFinancialYear->isCashReceipts() ? ManagementFileLib::getVatPeriods($this->eStructure, $eFinancialYear) : [];

		return ManagementFileLib::getHistoryStop($eFinancialYear, ManagementFileLib::getHistory($eFinancialYear, $vatPeriods), $vatPeriods);

	}

	/**
	 * Une annuité nulle donne un ratio nul, et non absent : la page l'affiche « 0 % », et réserve « < 1 % » à une
	 * annuité qui existe mais pèse moins d'un pour cent de l'EBE (arbitrage du 20/10/2026). La page
	 * de l'endettement n'existe qu'en comptabilité d'engagement (`testPages()`), et l'assujettissement ne touche ni
	 * l'emprunt ni la vente sans TVA du décor : un seul régime suffit, et le zéro exact demande un exercice qu'aucun
	 * remboursement d'un autre régime n'a touché.
	 */
	public function testAnnuitiesRatioTellsNothingFromLittle(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(FALSE);

		$this->write('vente', [['5120', 'debit', 10000.0], ['7010', 'credit', 10000.0]]);

		$values = ManagementFileLib::computeFinancialYear($this->getFinancialYear());

		$this->assertEquals(0.0, $values['annuities'], 'aucun emprunt, aucune annuité');
		$this->assertTrue($values['annuitiesRatio'] === 0.0, 'une annuité nulle donne un ratio nul');

		$this->write('remboursement minuscule', [['1640', 'debit', 0.01], ['5120', 'credit', 0.01]]);

		$values = ManagementFileLib::computeFinancialYear($this->getFinancialYear());

		$this->assertTrue($values['annuitiesRatio'] > 0.0 and $values['annuitiesRatio'] < 1.0, 'une annuité minuscule donne un ratio positif sous 1 %');

	}

	/**
	 * Le résultat net sur les capitaux propres de clôture (R90) : 10 000 de capital et 1 000 de résultat font
	 * 11 000 de capitaux propres, le résultat compris, soit 1 000 / 11 000. Une perte qui dépasse le capital rend
	 * les capitaux propres négatifs, et le ratio n'a plus de sens (R12, CL-81).
	 */
	public function testReturnOnEquity(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(FALSE);

		$this->write('capital', [['5120', 'debit', 10000.0], ['1013', 'credit', 10000.0]]);
		$this->write('vente', [['5120', 'debit', 1000.0], ['7060', 'credit', 1000.0]]);

		$this->assertEquals(round(1000 / 11000 * 100, 6), round($this->computeDebt()['returnOnEquity'], 6), 'le résultat sur les capitaux propres');

		$this->write('perte', [['6010', 'debit', 20000.0], ['5120', 'credit', 20000.0]]);

		$this->assertEquals(NULL, $this->computeDebt()['returnOnEquity'], 'des capitaux propres négatifs ne donnent aucun ratio');

	}

	/**
	 * La ligne du résultat sur les capitaux propres suit la forme de l'exercice du dossier, et chaque case celle de son
	 * exercice (R91). Une société passée par l'entreprise individuelle a la ligne, sans ratio sur ses exercices
	 * individuels (CL-121) ; une entreprise individuelle venue d'une société n'a pas la ligne, et aucun ratio (CL-142).
	 */
	public function testReturnOnEquityLegalCategory(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(FALSE);

		$this->write('capital', [['5120', 'debit', 10000.0], ['1013', 'credit', 10000.0]]);
		$this->write('vente', [['5120', 'debit', 1000.0], ['7060', 'credit', 1000.0]]);

		// Les écritures sont sur l'exercice en cours, clos ici pour entrer dans l'historique du suivant, l'exercice du
		// dossier ; sans build() ni clôture : le rollback défait tout
		$eFinancialYearPrevious = $this->getFinancialYear();
		$eFinancialYear = \financialYear\FinancialYearLib::getNextFinancialYear($eFinancialYearPrevious);

		\financialYear\FinancialYear::model()->whereId($eFinancialYearPrevious['id'])->update(['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => $eFinancialYearPrevious['endDate']]);

		foreach([
			'CL-121, société passée par l\'entreprise individuelle' => [\structure\StructureSetting::CATEGORIE_EARL, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, NULL],
			'CL-142, entreprise individuelle venue d\'une société' => [\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, \structure\StructureSetting::CATEGORIE_EARL, round(1000 / 11000 * 100, 6)],
		] as $case => [$legalCategory, $legalCategoryPrevious, $expectedPrevious]) {

			\financialYear\FinancialYear::model()->whereId($eFinancialYear['id'])->update(['legalCategory' => $legalCategory]);
			\financialYear\FinancialYear::model()->whereId($eFinancialYearPrevious['id'])->update(['legalCategory' => $legalCategoryPrevious]);
			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			$eFinancialYearDossier = \financialYear\FinancialYearLib::getNextFinancialYear($this->getFinancialYear());

			$managementFile = ManagementFileLib::computePages($this->eStructure, $eFinancialYearDossier, [ManagementFileLib::PAGE_DEBT])[ManagementFileLib::PAGE_DEBT];
			$returnOnEquity = $managementFile['values'][$eFinancialYearPrevious['id']]['returnOnEquity'];

			$this->assertEquals($legalCategory === \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, $managementFile['cFinancialYearHistory']->first()->isIndividual(), $case.' : la ligne suit l\'exercice du dossier');
			$this->assertEquals($expectedPrevious, ($returnOnEquity === NULL) ? NULL : round($returnOnEquity, 6), $case.' : la case suit son exercice');

		}

	}

	private function computeDebt(): array {

		$eFinancialYear = $this->getFinancialYear();

		return ManagementFileLib::compute(new \Collection([$eFinancialYear['id'] => $eFinancialYear]), ManagementFileLib::PAGE_DEBT, [])[$eFinancialYear['id']];

	}

	private function computeReceipts(): array {

		$eFinancialYear = $this->getFinancialYear();
		$vatPeriods = ManagementFileLib::getVatPeriods($this->eStructure, $eFinancialYear);

		return ManagementFileLib::compute(new \Collection([$eFinancialYear['id'] => $eFinancialYear]), ManagementFileLib::PAGE_RECEIPTS, $vatPeriods)[$eFinancialYear['id']];

	}

	private function computeMoney(): array {

		$eFinancialYear = $this->getFinancialYear();

		return ManagementFileLib::compute(new \Collection([$eFinancialYear['id'] => $eFinancialYear]), ManagementFileLib::PAGE_MONEY, [])[$eFinancialYear['id']];

	}

	/**
	 * L'historique de l'assujettissement, que `getHasVatPeriods()` lit avant la configuration. Écrit hors build() :
	 * il y vérifierait la date d'effet contre le jour, et le test a besoin de dates d'effet fixées par le cas ;
	 * l'historique du cas précédent s'efface de la même façon.
	 */
	private function setVatHistory(array $history): void {

		\structure\ConfigurationHistory::model()
			->whereStructure($this->eStructure)
			->whereField('hasVat')
			->delete();

		foreach($history as $effectiveAt => $hasVat) {

			$eConfigurationHistory = new \structure\ConfigurationHistory([
				'structure' => $this->eStructure,
				'field' => 'hasVat',
				'value' => ['hasVat' => $hasVat],
				'effectiveAt' => $effectiveAt,
			]);

			\structure\ConfigurationHistory::model()->insert($eConfigurationHistory);

		}

	}

	/**
	 * La part de l'exploitant se lit par ce qu'il reste après le partage (`share.rest`), et non par `share.owner` :
	 * celle-ci est bornée à zéro, un apport net passant aux entrées, et son écart dépendrait des écritures des cas
	 * précédents. Ce qu'il reste baisse de ce que l'exploitant a reçu, et monte de ce qu'il a apporté (R60).
	 *
	 * Une écriture sur ces comptes, de 1 000 € par ligne sauf montant donné, déplace chaque valeur attendue de son
	 * montant ; une valeur attendue à zéro est une que l'écriture ne doit pas toucher. Les gardes de R18 et R30 ne
	 * bougent pas.
	 */
	private function assertMoves(string $name, array $lines, array $expected, string $label, bool $opening = FALSE): void {

		$eFinancialYear = $this->getFinancialYear();

		$before = ManagementFileLib::computeFinancialYear($eFinancialYear);

		$hash = $this->write($name, $lines, $opening);

		$after = ManagementFileLib::computeFinancialYear($eFinancialYear);

		foreach($expected as $key => $amount) {
			$this->assertEquals($amount, round($this->read($after, $key) - $this->read($before, $key), 2), $label.' : '.$name.' déplace '.$key.' de '.$amount);
		}

		foreach(['gaps.financing', 'gaps.treasury', 'gaps.opening', 'gaps.closing', 'gaps.result', 'financingGap'] as $key) {
			$this->assertEquals(0.0, round($this->read($after, $key) - $this->read($before, $key), 2), $label.' : '.$name.' ne déplace pas '.$key);
		}

		$this->assertFalse(array_key_exists($hash, $after['gaps']['hashes']), $label.' : '.$name.' est lue par le tableau');

	}

	/**
	 * L'écriture sous un seul hash, au jour du test ; une écriture d'ouverture se date du premier jour de l'exercice
	 * sous la lettre des à-nouveaux, que `OperationLib::applyOpening()` lit.
	 */
	private function write(string $name, array $lines, bool $opening = FALSE): string {

		$eFinancialYear = $this->getFinancialYear();

		$hash = \journal\OperationLib::generateHash($opening ? \journal\JournalSetting::HASH_LETTER_RETAINED : \journal\JournalSetting::HASH_LETTER_WRITE);

		foreach($lines as $line) {

			[$class, $type] = $line;
			$amount = $line[2] ?? 1000.0;

			$this->openAccount($class, 'Compte '.$class.' du décor');

			\journal\OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'date' => $opening ? $eFinancialYear['startDate'] : \Clock::date(),
				'paymentDate' => NULL,
				'description' => 'TEST '.$name,
				'document' => 'TEST-'.$class,
				'amount' => $amount,
				'type' => match($type) {
					'debit' => \journal\Operation::DEBIT,
					'credit' => \journal\Operation::CREDIT,
				},
				'vatRate' => 0,
			]);

		}

		return $hash;

	}

	private function read(array $values, string $key): float {

		foreach(explode('.', $key) as $part) {
			$values = $values[$part];
		}

		return (float)$values;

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
