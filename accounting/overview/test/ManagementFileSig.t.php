<?php
namespace overview;

/**
 * La page « Les soldes » du dossier de gestion et les lignes des aides de « L'année » : les soldes de l'écran des
 * SIG (R70, R71), leurs ratios de rentabilité (R73, R74), les aides, l'EBE hors aides et le produit brut (R76, R77,
 * R102), puis les deux phrases au-dessus du tableau, le changement d'assujettissement (R110) et les exercices
 * d'avant le règlement ANC 2022-06 (R72).
 *
 * Le décor est celui de `ManagementFileTest` : 2024 et 2025 clos en comptabilité avant l'exercice du jour, sans
 * aucune écriture. Un cas qui ne parcourt qu'un régime lit donc ses montants tels quels ; un cas qui les parcourt
 * tous trouve les écritures des régimes précédents, et lit la différence avant et après la sienne.
 *
 * Lancement : dev/test package=overview file=ManagementFileSig
 */
class ManagementFileSigTest extends \preaccounting\FecFixtureTest {

	/**
	 * Chaque solde est celui de l'écran des SIG pour le même exercice (R71) : le dossier n'en recalcule aucun. Le
	 * dossier allégé n'a pas de soldes (R50).
	 */
	public function testSameAsSigScreen(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				return;
			}

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode);
			$this->setVatHistory(['2024-01-01' => $hasVat]);

			$this->write('vente', [['5120', 'debit', 1000.0], ['7060', 'credit', 1000.0]]);
			$this->write('achat', [['6010', 'debit', 400.0], ['5120', 'credit', 400.0]]);

			$eFinancialYear = $this->getFinancialYear();

			$sig = ManagementFileLib::computeFinancialYear($eFinancialYear)['sig'];
			$sigScreen = SigLib::compute($eFinancialYear);

			foreach([...SigLib::KEY_BALANCES, SigLib::RESULTAT_EXCEPTIONNEL] as $balance) {
				$this->assertEquals($sigScreen[$balance], $sig[$balance], $label.' : '.$balance.' est celui de l\'écran des SIG');
			}

		});

	}

	/**
	 * Un exercice sans écriture a ses soldes à zéro, et aucun ratio : chaque base est nulle (CL-62).
	 */
	public function testEmptyExercise(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$values = ManagementFileLib::computeFinancialYear($this->getFinancialYear());

		foreach([...SigLib::KEY_BALANCES, SigLib::RESULTAT_EXCEPTIONNEL] as $balance) {
			$this->assertEquals(0.0, $values['sig'][$balance], $balance.' à zéro');
		}

		$this->assertEquals(0.0, $values['grossProduct'], 'aucun produit brut');
		$this->assertEquals([SigLib::VALEUR_AJOUTEE => NULL, SigLib::EBE => NULL, SigLib::RESULTAT_EXPLOITATION => NULL, SigLib::RESULTAT_NET => NULL], $values['sigRatios'], 'aucun ratio');
		$this->assertEquals(NULL, $values['aidsRatio'], 'aucune part des aides');
		$this->assertEquals(0.0, $values['aids'], 'aucune aide');

	}

	/**
	 * Les ratios rapportent chaque solde à la production de l'exercice nette d'achats d'animaux, en pour cent (R73) :
	 * 1 000 de prestations et 200 d'approvisionnements donnent une valeur ajoutée de 800, soit 80 %, et sans autre
	 * charge l'EBE, le résultat d'exploitation et le résultat net valent aussi 800.
	 */
	public function testRatios(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->write('vente', [['5120', 'debit', 1000.0], ['7060', 'credit', 1000.0]]);
		$this->write('achat', [['6010', 'debit', 200.0], ['5120', 'credit', 200.0]]);

		$values = ManagementFileLib::computeFinancialYear($this->getFinancialYear());

		foreach([SigLib::VALEUR_AJOUTEE, SigLib::EBE, SigLib::RESULTAT_EXPLOITATION, SigLib::RESULTAT_NET] as $balance) {
			$this->assertEquals(80.0, round($values['sigRatios'][$balance], 2), $balance.' : 800 sur 1 000');
		}

	}

	/**
	 * Une base négative ne donne aucun ratio (R74, CL-79) : 1 500 d'achats d'animaux contre 1 000 de prestations
	 * laissent une production nette de -500.
	 */
	public function testRatiosOnNegativeBase(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->write('vente', [['5120', 'debit', 1000.0], ['7060', 'credit', 1000.0]]);
		$this->write('achat d\'animaux', [['60117', 'debit', 1500.0], ['5120', 'credit', 1500.0]]);

		$values = ManagementFileLib::computeFinancialYear($this->getFinancialYear());

		$this->assertEquals([SigLib::VALEUR_AJOUTEE => NULL, SigLib::EBE => NULL, SigLib::RESULTAT_EXPLOITATION => NULL, SigLib::RESULTAT_NET => NULL], $values['sigRatios'], 'aucun ratio sur une base négative');

	}

	/**
	 * Au plan agricole, les aides sont le 74 sans le 741 ni le 747 (R76) : 300 au 742, 100 au 741 et 50 au 747 font
	 * 300 d'aides. Le produit brut compte les subventions d'exploitation, le 741 compris et le 747 non (R102) : il
	 * monte de 400, comme l'EBE, et l'EBE hors aides de 100 (R77, CL-97).
	 */
	public function testAids(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				return;
			}

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode);
			$this->setVatHistory(['2024-01-01' => $hasVat]);

			$eFinancialYear = $this->getFinancialYear();
			$this->assertTrue($eFinancialYear->isAgriculturalPlan(), $label.' : le décor est au plan agricole');

			$before = ManagementFileLib::computeFinancialYear($eFinancialYear);

			$this->write('aides', [['5120', 'debit', 450.0], ['7420', 'credit', 300.0], ['7410', 'credit', 100.0], ['7470', 'credit', 50.0]]);

			$after = ManagementFileLib::computeFinancialYear($eFinancialYear);

			$this->assertEquals(300.0, round($after['aids'] - $before['aids'], 2), $label.' : le 742 seul est une aide');
			$this->assertEquals(400.0, round($after['grossProduct'] - $before['grossProduct'], 2), $label.' : le produit brut compte le 741 et non le 747');
			$this->assertEquals(100.0, round($after['ebeWithoutAids'] - $before['ebeWithoutAids'], 2), $label.' : l\'EBE hors aides garde le 741');

		});

	}

	/**
	 * Au plan général, le 741 est une subvention comme les autres (R76) : 300 au 742 et 100 au 741 font 400 d'aides.
	 */
	public function testAidsGeneralPlan(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		// Sans build() : le plan d'un exercice qui a des écritures ne se change pas par un formulaire, et le rollback le défait
		\financialYear\FinancialYear::model()
			->whereId($this->getFinancialYear()['id'])
			->update(['plan' => \financialYear\FinancialYear::GENERAL]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->write('aides', [['5120', 'debit', 400.0], ['7420', 'credit', 300.0], ['7410', 'credit', 100.0]]);

		$values = ManagementFileLib::computeFinancialYear($this->getFinancialYear());

		$this->assertEquals(400.0, $values['aids'], 'le 741 compte');

	}

	/**
	 * Une subvention constatée en créance à la clôture d'un exercice de trésorerie est extournée au premier jour du
	 * suivant, puis encaissée : les aides de l'exercice lisent l'extourne comme `SigLib` (R76, R77). L'encaissement et
	 * l'extourne s'annulent, et l'EBE hors aides reste l'EBE moins les aides.
	 */
	public function testAidsReversed(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$this->write('extourne de la subvention à recevoir', [['7420', 'debit', 300.0], ['4687', 'credit', 300.0]], opening: TRUE);
		$this->write('subvention encaissée', [['5120', 'debit', 300.0], ['7420', 'credit', 300.0]]);

		$eFinancialYear = $this->getFinancialYear();

		$values = ManagementFileLib::computeFinancialYear($eFinancialYear);
		$sig = SigLib::compute($eFinancialYear);

		$this->assertEquals(0.0, $values['aids'], 'l\'extourne annule l\'encaissement');
		$this->assertEquals(round($sig[SigLib::EBE] - $values['aids'], 2), round($values['ebeWithoutAids'], 2), 'l\'EBE hors aides est l\'EBE des SIG moins les aides');

	}

	/**
	 * L'EBE hors aides d'un EBE négatif s'éloigne encore de zéro (CL-80) : 300 d'aides et 1 000 d'approvisionnements
	 * donnent un EBE de -700 et un EBE hors aides de -1 000.
	 */
	public function testEbeNegativeWithAids(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->write('aide', [['5120', 'debit', 300.0], ['7420', 'credit', 300.0]]);
		$this->write('achat', [['6010', 'debit', 1000.0], ['5120', 'credit', 1000.0]]);

		$values = ManagementFileLib::computeFinancialYear($this->getFinancialYear());

		$this->assertEquals(-700.0, round($values['ebe'], 2), 'l\'EBE');
		$this->assertEquals(-1000.0, round($values['ebeWithoutAids'], 2), 'l\'EBE hors aides');

	}

	/**
	 * Le produit brut a déjà déduit les achats d'animaux (R102, CL-130) : 100 au 60117 le baissent de 100.
	 */
	public function testGrossProduct60117(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->write('vente', [['5120', 'debit', 1000.0], ['7060', 'credit', 1000.0]]);
		$this->write('achat d\'animaux', [['60117', 'debit', 100.0], ['5120', 'credit', 100.0]]);

		$values = ManagementFileLib::computeFinancialYear($this->getFinancialYear());

		$this->assertEquals(900.0, round($values['grossProduct'], 2), '1 000 de production moins 100 d\'achats d\'animaux');

	}

	/**
	 * Un exercice porte un compte déplacé par le règlement ANC 2022-06 quand il a un mouvement au 675, au 775, au 777
	 * ou au 6712, et non sur un autre sous-compte du 671 (R72). La phrase nomme ces exercices quand d'autres de
	 * l'historique n'en portent pas, du plus ancien au plus récent ; tous ou aucun, elle se tait (CL-91).
	 */
	public function testExceptionalYears(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eFinancialYear = $this->getFinancialYear();

		$this->write('pénalité hors du 6712', [['6718', 'debit', 100.0], ['5120', 'credit', 100.0]]);
		$this->assertFalse(ManagementFileLib::computeFinancialYear($eFinancialYear)['hasExceptionalReclassification'], 'un 6718 ne compte pas');

		$this->write('pénalité', [['6712', 'debit', 100.0], ['5120', 'credit', 100.0]]);
		$this->assertTrue(ManagementFileLib::computeFinancialYear($eFinancialYear)['hasExceptionalReclassification'], 'un 6712 compte');

		$cFinancialYearHistory = ManagementFileLib::getHistory($eFinancialYear, []);
		[$id2026, $id2025, $id2024] = $cFinancialYearHistory->getIds();

		foreach([
			'le dernier seul' => [[$id2026 => TRUE, $id2025 => FALSE, $id2024 => FALSE], ['2026']],
			'le premier et le dernier' => [[$id2026 => TRUE, $id2025 => FALSE, $id2024 => TRUE], ['2024', '2026']],
			'tous' => [[$id2026 => TRUE, $id2025 => TRUE, $id2024 => TRUE], []],
			'aucun' => [[$id2026 => FALSE, $id2025 => FALSE, $id2024 => FALSE], []],
		] as $case => [$flags, $expected]) {

			$values = array_map(fn(bool $flag) => ['hasExceptionalReclassification' => $flag], $flags);

			$this->assertEquals($expected, ManagementFileLib::getExceptionalYears($cFinancialYearHistory, $values), $case);

		}

	}

	/**
	 * En comptabilité, un changement d'assujettissement garde toutes les colonnes et se dit au-dessus du tableau
	 * (R110). Au premier jour d'un exercice, la phrase nomme le dernier exercice d'avant (CL-120, CL-145) ; en cours
	 * d'exercice, elle donne le jour et la veille, ceux de la carte de présentation (CL-143), y compris pour une sortie
	 * en cours du dernier exercice (CL-144). Deux changements ne disent que le plus récent (CL-145). Le livre des
	 * recettes, qui coupe son historique sur l'assujettissement (R7), n'a pas cette phrase.
	 */
	public function testVatChange(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eFinancialYear = $this->getFinancialYear();

		foreach([
			'entrée au 01/01/2025' => [['2024-01-01' => FALSE, '2025-01-01' => TRUE], ['in' => TRUE, 'label' => '2024', 'date' => NULL, 'dateBefore' => NULL]],
			'sortie au 01/01/2026' => [['2024-01-01' => TRUE, '2026-01-01' => FALSE], ['in' => FALSE, 'label' => '2025', 'date' => NULL, 'dateBefore' => NULL]],
			'entrée au 01/06/2025' => [['2024-01-01' => FALSE, '2025-06-01' => TRUE], ['in' => TRUE, 'label' => NULL, 'date' => '2025-06-01', 'dateBefore' => '2025-05-31']],
			'sortie au 01/06/2026, dans le dernier exercice' => [['2024-01-01' => TRUE, '2026-06-01' => FALSE], ['in' => FALSE, 'label' => NULL, 'date' => '2026-06-01', 'dateBefore' => '2026-05-31']],
			'sortie puis entrée au premier jour' => [['2024-01-01' => TRUE, '2025-01-01' => FALSE, '2026-01-01' => TRUE], ['in' => TRUE, 'label' => '2025', 'date' => NULL, 'dateBefore' => NULL]],
			'entrée au premier jour puis sortie en cours' => [['2024-01-01' => FALSE, '2025-01-01' => TRUE, '2026-06-01' => FALSE], ['in' => FALSE, 'label' => NULL, 'date' => '2026-06-01', 'dateBefore' => '2026-05-31']],
			'entrée en cours puis sortie au premier jour' => [['2024-01-01' => FALSE, '2024-06-01' => TRUE, '2026-01-01' => FALSE], ['in' => FALSE, 'label' => '2025', 'date' => NULL, 'dateBefore' => NULL]],
			'toujours assujettie' => [['2024-01-01' => TRUE], NULL],
			'jamais assujettie' => [['2024-01-01' => FALSE], NULL],
		] as $case => [$history, $expected]) {

			$this->setVatHistory($history);

			$managementFile = ManagementFileLib::computePages($this->eStructure, $eFinancialYear, [ManagementFileLib::PAGE_SIG])[ManagementFileLib::PAGE_SIG];

			$this->assertEquals($expected, $managementFile['vatChange'], $case);
			$this->assertEquals(3, $managementFile['cFinancialYearHistory']->count(), $case.' : les trois colonnes restent');

		}

		// La phrase datée et la carte de présentation donnent le même jour (CL-143)
		$this->setVatHistory(['2024-01-01' => TRUE, '2026-06-01' => FALSE]);

		$managementFile = ManagementFileLib::computePages($this->eStructure, $eFinancialYear, [ManagementFileLib::PAGE_YEAR, ManagementFileLib::PAGE_SIG]);

		$this->assertEquals($managementFile[ManagementFileLib::PAGE_YEAR]['presentation']['vatChangeDate'], $managementFile[ManagementFileLib::PAGE_SIG]['vatChange']['date'], 'le jour de la carte');

		$this->setVatHistory(['2024-01-01' => FALSE, '2025-01-01' => TRUE]);
		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);

		$managementFile = ManagementFileLib::computePages($this->eStructure, $this->getFinancialYear(), [ManagementFileLib::PAGE_RECEIPTS])[ManagementFileLib::PAGE_RECEIPTS];

		$this->assertEquals(NULL, $managementFile['vatChange'], 'au livre des recettes, aucune phrase');

	}

	/**
	 * Les lignes des aides paraissent dès qu'un exercice de l'historique porte une aide, et sur aucun autre cas (R78,
	 * CL-66) : sans 74, aucune ; une aide sur l'exercice du dossier seul les fait paraître ; une aide annulée par son
	 * extourne ne les fait pas paraître.
	 */
	public function testHasAids(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$this->write('vente', [['5120', 'debit', 1000.0], ['7060', 'credit', 1000.0]]);
		$this->assertFalse($this->hasAids(), 'sans 74, aucune ligne');

		$this->write('extourne de la subvention à recevoir', [['7420', 'debit', 300.0], ['4687', 'credit', 300.0]], opening: TRUE);
		$this->write('subvention encaissée', [['5120', 'debit', 300.0], ['7420', 'credit', 300.0]]);
		$this->assertFalse($this->hasAids(), 'une aide annulée par son extourne, aucune ligne');

		$this->write('aide', [['5120', 'debit', 200.0], ['7420', 'credit', 200.0]]);
		$this->assertTrue($this->hasAids(), 'une aide sur un seul exercice, les lignes');

	}

	private function hasAids(): bool {
		return ManagementFileLib::computePages($this->eStructure, $this->getFinancialYear(), [ManagementFileLib::PAGE_YEAR])[ManagementFileLib::PAGE_YEAR]['hasAids'];
	}

	/**
	 * Les phrases nomment un exercice par son libellé de colonne, comme l'en-tête du tableau (CL-146) : un exercice
	 * ouvert le 01/07/2023 et clos le 31/12/2024 est « 2023 - 2024 » dans le changement de forme juridique de la
	 * présentation (R63), dans le changement d'assujettissement au premier jour de l'exercice suivant (R110) et dans
	 * la liste des exercices de R72.
	 */
	public function testStraddlingLabel(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eFinancialYear = $this->getFinancialYear();
		$id2024 = ManagementFileLib::getHistory($eFinancialYear, [])->last()['id'];

		// Sans build() : les dates et la forme d'un exercice clos ne se changent pas par un formulaire, et le rollback le défait
		\financialYear\FinancialYear::model()
			->whereId($id2024)
			->update(['startDate' => '2023-07-01', 'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->setVatHistory(['2023-07-01' => FALSE, '2025-01-01' => TRUE]);

		$eFinancialYear = $this->getFinancialYear();
		$managementFile = ManagementFileLib::computePages($this->eStructure, $eFinancialYear, [ManagementFileLib::PAGE_YEAR, ManagementFileLib::PAGE_SIG]);

		// Le libellé lie les deux années par des espaces insécables, comme l'en-tête du tableau
		$label = "2023\u{00A0}-\u{00A0}2024";

		$this->assertEquals($label, $managementFile[ManagementFileLib::PAGE_YEAR]['presentation']['changes'][0]['label'], 'R63, le changement de forme juridique');
		$this->assertEquals($label, $managementFile[ManagementFileLib::PAGE_SIG]['vatChange']['label'], 'R110, l\'entrée dans la TVA au premier jour de l\'exercice suivant');

		$cFinancialYearHistory = $managementFile[ManagementFileLib::PAGE_SIG]['cFinancialYearHistory'];
		$values = array_map(fn(int $id) => ['hasExceptionalReclassification' => ($id === $id2024)], array_combine($cFinancialYearHistory->getIds(), $cFinancialYearHistory->getIds()));

		$this->assertEquals([$label], ManagementFileLib::getExceptionalYears($cFinancialYearHistory, $values), 'R72, la liste des exercices');

	}

	/**
	 * Le premier exercice de la structure n'a qu'une colonne, et aucune phrase au-dessus de ses soldes (CL-72).
	 */
	public function testOneColumn(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eFinancialYearFirst = $this->financialYearByYear('2024');

		$managementFile = ManagementFileLib::computePages($this->eStructure, $eFinancialYearFirst, [ManagementFileLib::PAGE_SIG])[ManagementFileLib::PAGE_SIG];

		$this->assertEquals([$eFinancialYearFirst['id']], $managementFile['cFinancialYearHistory']->getIds(), 'une colonne');
		$this->assertEquals(NULL, $managementFile['vatChange'], 'aucun changement d\'assujettissement');
		$this->assertEquals([], $managementFile['exceptionalYears'], 'aucun exercice à part');

	}

	/**
	 * L'écriture sous un seul hash, au jour du test ; une écriture d'ouverture se date du premier jour de l'exercice
	 * sous la lettre des à-nouveaux, celle de l'extourne, que `OperationLib::applyOpening()` lit. Le même décor que
	 * `ManagementFileTest::write()`, dont les cas sont privés.
	 */
	private function write(string $name, array $lines, bool $opening = FALSE): void {

		$eFinancialYear = $this->getFinancialYear();

		$hash = \journal\OperationLib::generateHash($opening ? \journal\JournalSetting::HASH_LETTER_RETAINED : \journal\JournalSetting::HASH_LETTER_WRITE);

		foreach($lines as [$class, $type, $amount]) {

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

	}

	/**
	 * L'historique de l'assujettissement, écrit hors build() comme `ManagementFileTest::setVatHistory()` : le cas a
	 * besoin de dates d'effet passées, que le formulaire vérifierait contre le jour.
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
}
?>
