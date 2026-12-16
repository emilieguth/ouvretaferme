<?php
namespace overview;

/**
 * La page du seuil du micro-BA du dossier de gestion (R45 à R49) et la lecture des recettes qu'elle partage avec la
 * carte (R47).
 *
 * Le décor est celui des cartes du micro (`journal\MicroBookFixtureTest`), qui sait ranger un compte dans une
 * catégorie annexe : F1, une EARL avec des exercices civils de 2024 à 2027, devient dans la transaction de chaque
 * méthode l'exploitation au micro-BA qu'il faut. F1 n'a aucune écriture de classe 7 : les montants attendus sont
 * ceux que le cas écrit, calculés à la main depuis la spécification. Ses exercices sont tenus à l'engagement, qui ne
 * couvre pas une année du micro-BA (R45) : le décor les passe en trésorerie, et les clôt jusqu'à celui du dossier.
 *
 * La page s'ouvre au micro-BA tenu en comptabilité de trésorerie comme au livre des recettes (R45, R54) : les cas où
 * le régime compte passent par les quatre régimes (`eachRegime()`), et chaque tour efface les recettes du précédent.
 *
 * Lancement : dev/test package=overview file=ManagementFileAiThreshold
 */
class ManagementFileAiThresholdTest extends \journal\MicroBookFixtureTest {

	const DESCRIPTION = 'Recette du décor du seuil du dossier';

	const CLASS_AGRICULTURAL = '70111';
	const CLASS_ANCILLARY = '70791';

	// La tenue que `prepare()` pose, la comptabilité hors des cas qui parcourent les régimes
	private string $accountingMode = \financialYear\FinancialYear::ACCOUNTING;

	/**
	 * Une recette par racine du classement (spécification :146-153), racines nues comprises, écrite au crédit, et le
	 * 709 au débit. Le 750 tient la racine 75 nue, un compte s'écrivant sur huit chiffres. Ce qui entre : 700 (1 000)
	 * et 709 (moins 100), puis 100 pour chacun de 701, 704, 706, 708, 740, 742, 743, 744, 745, 748, 750, 754, 755,
	 * 758, 7581, 7583, 7587, 7588 et du 7460 qu'aucune racine ne couvre, soit 900 + 1 900 = 2 800.
	 */
	public function testEachRootIsClassified(): void {

		$this->eachThresholdRegime(function(string $label) {

			$eFinancialYear = $this->prepare(2026);

			$expected = [
				'700' => ThresholdLib::RECEIPT_RETAINED,
				'709' => ThresholdLib::RECEIPT_RETAINED,
				'701' => ThresholdLib::RECEIPT_RETAINED,
				'704' => ThresholdLib::RECEIPT_RETAINED,
				'7041' => ThresholdLib::RECEIPT_EXCLUDED,
				'706' => ThresholdLib::RECEIPT_RETAINED,
				'707' => ThresholdLib::RECEIPT_EXCLUDED,
				'708' => ThresholdLib::RECEIPT_RETAINED,
				'7082' => ThresholdLib::RECEIPT_EXCLUDED,
				'7083' => ThresholdLib::RECEIPT_EXCLUDED,
				'7084' => ThresholdLib::RECEIPT_EXCLUDED,
				'712' => ThresholdLib::RECEIPT_EXCLUDED,
				'713' => ThresholdLib::RECEIPT_EXCLUDED,
				'720' => ThresholdLib::RECEIPT_EXCLUDED,
				'730' => ThresholdLib::RECEIPT_EXCLUDED,
				'740' => ThresholdLib::RECEIPT_RETAINED,
				'741' => ThresholdLib::RECEIPT_EXCLUDED,
				'742' => ThresholdLib::RECEIPT_RETAINED,
				'743' => ThresholdLib::RECEIPT_RETAINED,
				'744' => ThresholdLib::RECEIPT_RETAINED,
				'745' => ThresholdLib::RECEIPT_RETAINED,
				'7460' => ThresholdLib::RECEIPT_RETAINED,
				'747' => ThresholdLib::RECEIPT_EXCLUDED,
				'748' => ThresholdLib::RECEIPT_RETAINED,
				'750' => ThresholdLib::RECEIPT_RETAINED,
				'751' => ThresholdLib::RECEIPT_EXCLUDED,
				'752' => ThresholdLib::RECEIPT_EXCLUDED,
				'753' => ThresholdLib::RECEIPT_EXCLUDED,
				'754' => ThresholdLib::RECEIPT_RETAINED,
				'755' => ThresholdLib::RECEIPT_RETAINED,
				'756' => ThresholdLib::RECEIPT_EXCLUDED,
				'757' => ThresholdLib::RECEIPT_EXCLUDED,
				'758' => ThresholdLib::RECEIPT_RETAINED,
				'7581' => ThresholdLib::RECEIPT_RETAINED,
				'7582' => ThresholdLib::RECEIPT_EXCLUDED,
				'7583' => ThresholdLib::RECEIPT_RETAINED,
				'7584' => ThresholdLib::RECEIPT_EXCLUDED,
				'7585' => ThresholdLib::RECEIPT_EXCLUDED,
				'7586' => ThresholdLib::RECEIPT_EXCLUDED,
				'7587' => ThresholdLib::RECEIPT_RETAINED,
				'7588' => ThresholdLib::RECEIPT_RETAINED,
				'760' => ThresholdLib::RECEIPT_EXCLUDED,
				'770' => ThresholdLib::RECEIPT_EXCLUDED,
				'781' => ThresholdLib::RECEIPT_EXCLUDED,
				'791' => ThresholdLib::RECEIPT_EXCLUDED,
			];

			foreach(array_keys($expected) as $class) {

				[$type, $amount] = match((string)$class) {
					'700' => [\journal\Operation::CREDIT, 1000.0],
					'709' => [\journal\Operation::DEBIT, 100.0],
					default => [\journal\Operation::CREDIT, 100.0],
				};

				$this->createOperation($eFinancialYear, (string)$class, $type, $amount, '2026-06-01');

			}

			$reading = $this->getReading($eFinancialYear, 2026);

			foreach($expected as $class => $rule) {
				$this->assertEquals($rule, $reading['accounts'][\account\AccountLabelLib::pad((string)$class)]['rule'], $label.' : le '.$class.' est rangé « '.$rule.' »');
			}

			$this->assertEquals(-100.0, $reading['accounts'][\account\AccountLabelLib::pad('709')]['amount'], $label.' : le 709 se lit en crédit moins débit');
			$this->assertEquals(2800.0, $reading['receipts'], $label.' : le 709 se soustrait sous le 70, 1 000 moins 100, plus les dix-neuf recettes de 100');
			$this->assertEquals([\account\AccountLabelLib::pad('7460') => 100.0], $reading['unlisted'], $label.' : seul le 7460 n\'a pas de racine, il entre et se nomme');

			$threshold = ManagementFileLib::computeMicroThreshold($eFinancialYear);

			$this->assertEquals(2800.0, $threshold['receipts'][2026], $label.' : la page du seuil lit la même somme');
			$this->assertEquals([\account\AccountLabelLib::pad('7460') => 100.0], $threshold['unlisted'], $label.' : et nomme le même compte');

		});

	}

	/** Les à-nouveaux, leurs extournes et les produits constatés à l'engagement ou d'avance n'encaissent rien (§ 1). */
	public function testHashesAndOpeningAreNotReceipts(): void {

		$this->eachThresholdRegime(function(string $label) {

			$eFinancialYear = $this->prepare(2026);

			$this->createOperation($eFinancialYear, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 1000.0, '2026-06-01');
			$this->createOperation($eFinancialYear, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 2000.0, '2026-06-01', hash: \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ACCRUAL));
			$this->createOperation($eFinancialYear, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 4000.0, '2026-06-01', hash: \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ACCRUAL.\journal\JournalSetting::HASH_LETTER_RETAINED));
			$this->createOperation($eFinancialYear, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 8000.0, '2026-06-01', hash: \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_DEFERRAL));
			$this->createOperation($eFinancialYear, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 16000.0, '2026-01-01', isOpening: TRUE);

			$this->assertEquals(1000.0, $this->getReading($eFinancialYear, 2026)['receipts'], $label.' : seule la recette écrite compte');
			$this->assertEquals(1000.0, ManagementFileLib::computeMicroThreshold($eFinancialYear)['receipts'][2026], $label.' : sur la page aussi');

		});

	}

	/**
	 * Un compte d'une racine qui entre, rangé dans une catégorie annexe, sort de la moyenne et se compte à part
	 * (R47, BOI-BA-CHAMP-10-40 § 200 et § 210), sur la page comme sur la carte ; le même compte non rangé entre.
	 */
	public function testAnAncillaryAccountLeaves(): void {

		$this->eachThresholdRegime(function(string $label) {

			$eFinancialYear = $this->prepare(2026);
			$this->rankAncillary();

			$this->createOperation($eFinancialYear, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 1000.0, '2026-06-01');
			$this->createOperation($eFinancialYear, self::CLASS_ANCILLARY, \journal\Operation::CREDIT, 2000.0, '2026-06-01');

			$threshold = ManagementFileLib::computeMicroThreshold($eFinancialYear);

			$this->assertEquals(1000.0, $threshold['receipts'][2026], $label.' : le 70791 rangé en annexe sort, le 70111 non rangé entre');
			$this->assertEquals(2000.0, $threshold['ancillary'], $label.' : le 70791 se compte à part');
			$this->assertEquals(1000.0, $this->getCard()['receipts'][2026], $label.' : la carte lit la même chose');

		});

	}

	/** R49 : la page rend l'état et la conséquence de la carte. */
	public function testTheStateIsTheOneOfTheCard(): void {

		$eFinancialYear = $this->prepare(2026);

		$this->createReceipts([2024 => 129200.0, 2025 => 129200.0, 2026 => 129200.0]);

		$threshold = ManagementFileLib::computeMicroThreshold($eFinancialYear);

		$this->assertEquals([[ThresholdLib::CEILING, 129200.0, 129200]], $this->getLines($threshold), 'la moyenne égale au seuil ne le dépasse pas');
		$this->assertEquals(ThresholdLib::UNDER, $threshold['state'], 'sous le seuil');
		$this->assertEquals(NULL, $threshold['consequence'], 'aucune conséquence');

		$this->createOperation($this->getFinancialYear($this->financialYearByYear('2024')['id']), self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 3.0, '2024-06-01');

		$threshold = ManagementFileLib::computeMicroThreshold($eFinancialYear);

		$this->assertEquals(129201.0, $threshold['lines'][0]['amount'], 'trois euros de plus sur trois ans');
		$this->assertEquals(ThresholdLib::OVER, $threshold['state'], 'au-dessus du seuil');
		$this->assertEquals(ThresholdLib::CONSEQUENCE_REAL, $threshold['consequence'], 'le régime réel');

	}

	public function testThreeKnownYears(): void {

		$this->eachThresholdRegime(function(string $label) {

			$eFinancialYear = $this->prepare(2026);

			$this->createReceipts([2024 => 90000.0, 2025 => 120000.0, 2026 => 150000.0]);

			$threshold = ManagementFileLib::computeMicroThreshold($eFinancialYear);

			$this->assertEquals(2027, $threshold['year'], $label.' : le dossier 2026 juge les revenus 2027');
			$this->assertEquals([2024, 2025, 2026], $threshold['years'], $label.' : sur 2024 à 2026');
			$this->assertEquals([], $threshold['missing'], $label.' : trois années connues');
			$this->assertEquals([[ThresholdLib::CEILING, 120000.0, 129200]], $this->getLines($threshold), $label.' : 360 000 sur trois ans, sous le seuil de 2027');
			$this->assertEquals([2024 => 90000.0, 2025 => 120000.0, 2026 => 150000.0], $threshold['receipts'], $label.' : le détail des trois années');
			$this->assertEquals(NULL, $threshold['conditional'], $label.' : aucune moyenne conditionnelle quand rien ne manque');

		});

	}

	/**
	 * Moins de trois années : le dossier 2025 lit 2023, que rien ne couvre (R48). Le premier exercice de F1 commence
	 * en 2024 : la moyenne conditionnelle compte 2023 pour zéro et divise par trois.
	 */
	public function testFewerThanThreeYears(): void {

		$eFinancialYear = $this->prepare(2025);

		$this->createReceipts([2024 => 30000.0, 2025 => 60000.0]);

		$threshold = ManagementFileLib::computeMicroThreshold($eFinancialYear);

		$this->assertEquals([2023], $threshold['missing'], '2023 manque');
		$this->assertEquals(ThresholdLib::INCOMPLETE, $threshold['state'], 'la page est incomplète');
		$this->assertEquals([], $threshold['lines'], 'sans moyenne');
		$this->assertEquals(['yearFirst' => 2024, 'average' => 30000.0], $threshold['conditional'], '0 + 30 000 + 60 000 divisés par trois');
		$this->assertEquals(NULL, $threshold['vatRefund'], 'sans moyenne, pas de phrase du remboursement');
		$this->assertEquals([2023 => NULL, 2024 => 30000.0, 2025 => 60000.0], $threshold['receipts'], 'les deux années lues en regard de celle qui manque');
		$this->assertEquals(129200, $threshold['limit'], 'la limite des revenus 2026, montrée sans moyenne');

	}

	/**
	 * Q13 : le premier exercice commence au 01/07/2025, et ses recettes comptent entières dans la moyenne
	 * conditionnelle, sans prorata. L'exercice 2024 de F1 est reporté après 2027 pour que 2025 soit la première
	 * année ; le rollback le défait.
	 */
	public function testTheFirstYearCountsWhole(): void {

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$eFinancialYear2025 = $this->financialYearByYear('2025');

		$eFinancialYear = $this->prepare(2026);

		$this->updateFinancialYear($eFinancialYear2024, ['startDate' => '2028-01-01', 'endDate' => '2028-12-31']);
		$this->updateFinancialYear($eFinancialYear2025, ['startDate' => '2025-07-01']);

		$this->createOperation($eFinancialYear2025, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 60000.0, '2025-08-01');
		$this->createOperation($eFinancialYear, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 90000.0, '2026-06-01');

		$threshold = ManagementFileLib::computeMicroThreshold($this->getFinancialYear($eFinancialYear['id']));

		$this->assertEquals([2024, 2025], $threshold['missing'], 'sans startedAt, 2024 et l\'année entamée au 01/07 manquent');
		$this->assertEquals(['yearFirst' => 2025, 'average' => 50000.0], $threshold['conditional'], '0 + 60 000 + 90 000 divisés par trois, 2025 entière');

	}

	public function testAnOpenExerciseLeavesItsYear(): void {

		$eFinancialYear = $this->prepare(2026);

		$this->updateFinancialYear($this->financialYearByYear('2025'), ['status' => \financialYear\FinancialYear::OPEN, 'closeDate' => NULL]);

		$threshold = ManagementFileLib::computeMicroThreshold($eFinancialYear);

		$this->assertEquals([2025], $threshold['missing'], 'un exercice rouvert ne couvre pas son année');
		$this->assertEquals(NULL, $threshold['conditional'], 'le premier exercice est de 2024, l\'année manquante est après lui');

	}

	public function testAnAccrualExerciseLeavesItsYear(): void {

		$eFinancialYear = $this->prepare(2026);

		$this->updateFinancialYear($this->financialYearByYear('2025'), ['accountingType' => \financialYear\FinancialYear::ACCRUAL]);

		$this->assertEquals([2025], ManagementFileLib::computeMicroThreshold($eFinancialYear)['missing'], 'un exercice à l\'engagement ne couvre pas son année');

	}

	/**
	 * Un exercice décalé du 01/07 au 30/06 : chaque recette tombe dans l'année de sa date, et l'année de la clôture
	 * manque tant que l'exercice suivant, qui la termine, n'est pas clos. Les dates se déplacent dans la transaction.
	 */
	public function testAShiftedExerciseReadsByDate(): void {

		$eFinancialYear2025 = $this->financialYearByYear('2025');
		$eFinancialYear2026 = $this->financialYearByYear('2026');
		$eFinancialYear2027 = $this->financialYearByYear('2027');

		$this->prepare(2026);

		$this->updateFinancialYear($eFinancialYear2025, ['endDate' => '2025-06-30']);
		$this->updateFinancialYear($eFinancialYear2026, ['startDate' => '2025-07-01', 'endDate' => '2026-06-30']);
		$this->updateFinancialYear($eFinancialYear2027, ['startDate' => '2026-07-01', 'endDate' => '2027-06-30', 'accountingType' => \financialYear\FinancialYear::CASH]);

		$this->createOperation($eFinancialYear2026, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 1000.0, '2025-12-15');
		$this->createOperation($eFinancialYear2026, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 2000.0, '2026-01-15');
		$this->createOperation($eFinancialYear2027, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 4000.0, '2026-08-15');

		$threshold = ManagementFileLib::computeMicroThreshold($this->getFinancialYear($eFinancialYear2026['id']));

		$this->assertEquals(2027, $threshold['year'], 'l\'exercice qui se clôt en 2026 juge 2027');
		$this->assertEquals([2026], $threshold['missing'], '2026 manque tant que l\'exercice suivant est ouvert');

		$this->close($eFinancialYear2027);

		$threshold = ManagementFileLib::computeMicroThreshold($this->getFinancialYear($eFinancialYear2026['id']));

		$this->assertEquals([], $threshold['missing'], 'l\'exercice suivant clos, 2026 est couverte');
		$this->assertEquals(1000.0, $threshold['receipts'][2025], 'la recette de décembre tombe en 2025');
		$this->assertEquals(6000.0, $threshold['receipts'][2026], 'celles de janvier et d\'août en 2026');

	}

	/**
	 * Le GAEC du dossier 2026, limite de 2027 : 129 200 par associé jusqu'à quatre et sous 517 000 de moyenne, 60 %
	 * sinon (article 71, 1°).
	 */
	public function testAGaecLimit(): void {

		$eFinancialYear = $this->prepare(2026);

		// 129 200 € est la limite d'un exploitant que les lignes divisent : 387 600 € pour trois associés
		foreach([
			[3, 400000.0, 387600, NULL],
			[3, 520000.0, 232560.0, ['share' => 0.6, 'limit' => 129200, 'associates' => 3, 'total' => 232560.0, 'ceiling' => 517000]],
			[5, 400000.0, 387600.0, ['share' => 0.6, 'limit' => 129200, 'associates' => 5, 'total' => 387600.0, 'ceiling' => NULL]],
			[6, 400000.0, 465120.0, ['share' => 0.6, 'limit' => 129200, 'associates' => 6, 'total' => 465120.0, 'ceiling' => NULL]],
			[NULL, 400000.0, NULL, NULL],
			[0, 400000.0, NULL, NULL],
		] as [$associates, $average, $limit, $groupShare]) {

			$label = ($associates ?? 'aucun').' associés à '.$average;

			$this->updateFinancialYear($eFinancialYear, ['legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC, 'associates' => $associates]);

			// Sans OperationLib : le décor efface les recettes du tour précédent, qu'aucune règle du journal ne garde ici
			\journal\Operation::model()->whereDescription(self::DESCRIPTION)->delete();
			$this->createReceipts([2024 => $average, 2025 => $average, 2026 => $average]);

			$threshold = ManagementFileLib::computeMicroThreshold($this->getFinancialYear($eFinancialYear['id']));

			$this->assertEquals(ThresholdLib::GROUP, $threshold['lines'][0]['kind'], $label.' : la ligne du groupement');
			$this->assertEquals($limit, $threshold['lines'][0]['limit'], $label.' : limite '.($limit ?? 'inconnue'));
			$this->assertEquals($limit === NULL, $threshold['associatesMissing'], $label.' : le nombre d\'associés manque');
			$this->assertEquals($groupShare, $threshold['groupShare'], $label.' : le calcul à 60 % que la carte détaille, et le plafond qui y a fait passer');

		}

		// Sans moyenne, cinq associés passent aux 60 % sans condition, et la carte détaille toujours le calcul : un
		// exercice rouvert laisse son année manquante (`testAnOpenExerciseLeavesItsYear()`)
		$this->updateFinancialYear($eFinancialYear, ['legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC, 'associates' => 5]);
		$this->updateFinancialYear($this->financialYearByYear('2025'), ['status' => \financialYear\FinancialYear::OPEN, 'closeDate' => NULL]);

		$threshold = ManagementFileLib::computeMicroThreshold($this->getFinancialYear($eFinancialYear['id']));

		$this->assertEquals([2025], $threshold['missing'], 'une année manque à la moyenne');
		$this->assertEquals(['share' => 0.6, 'limit' => 129200, 'associates' => 5, 'total' => 387600.0, 'ceiling' => NULL], $threshold['groupShare'], 'cinq associés sans moyenne : le calcul à 60 %');

	}

	/**
	 * Au plan agricole, le 741 porte le remboursement forfaitaire de TVA : il sort du seuil et la page le rappelle
	 * (Q11). Au plan général, c'est une subvention d'exploitation, qui entre (Q15).
	 */
	public function testTheVatRefundDependsOnThePlan(): void {

		$eFinancialYear = $this->prepare(2026);

		$this->createOperation($eFinancialYear, self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, 1000.0, '2026-06-01');
		$this->createOperation($eFinancialYear, '74111', \journal\Operation::CREDIT, 500.0, '2026-06-01');

		$threshold = ManagementFileLib::computeMicroThreshold($eFinancialYear);

		$this->assertEquals(1000.0, $threshold['receipts'][2026], 'le 741 sort au plan agricole');
		$this->assertEquals(500.0, $threshold['vatRefund'], 'et la page le rappelle');

		$this->updateFinancialYear($eFinancialYear, ['plan' => \financialYear\FinancialYear::GENERAL]);

		$threshold = ManagementFileLib::computeMicroThreshold($this->getFinancialYear($eFinancialYear['id']));

		$this->assertEquals(1500.0, $threshold['receipts'][2026], 'le 741 entre au plan général');
		$this->assertEquals(0.0, $threshold['vatRefund'], 'sans phrase du remboursement');

	}

	/**
	 * Le contrat de la page : sans saisie ni `startedAt` qui la départage, la page du dossier N rend la moyenne de la
	 * carte de l'exercice N+1, qui juge la même année sur les mêmes recettes.
	 */
	public function testThePageIsTheCardOfTheNextExercise(): void {

		$this->eachThresholdRegime(function(string $label) {

			$eFinancialYear = $this->prepare(2026);
			$this->rankAncillary();

			$this->createReceipts([2024 => 100000.0, 2025 => 110000.0, 2026 => 150000.0]);
			$this->createOperation($eFinancialYear, self::CLASS_ANCILLARY, \journal\Operation::CREDIT, 5000.0, '2026-06-01');

			$threshold = ManagementFileLib::computeMicroThreshold($eFinancialYear);
			$card = $this->getCard();

			$this->assertEquals(120000.0, $threshold['lines'][0]['amount'], $label.' : 360 000 divisés par trois, l\'annexe à part');
			$this->assertEquals($card['lines'], $threshold['lines'], $label.' : la page et la carte de 2027 ont la même moyenne et la même limite');
			$this->assertEquals($card['receipts'], $threshold['receipts'], $label.' : et le même détail');

			// Sans build() : la catégorie d'un compte se retire au formulaire du plan, que le bout 1 éprouve ; le décor
			// laisse l'exercice 2026 sans aucun compte rangé
			\account\Account::model()
				->whereFinancialYear($eFinancialYear)
				->whereClass(self::CLASS_ANCILLARY)
				->update(['incomeCategory' => NULL]);

			$this->forget();

			$threshold = ManagementFileLib::computeMicroThreshold($this->getFinancialYear($eFinancialYear['id']));
			$card = $this->getCard();

			$this->assertEquals([2026], $threshold['missing'], $label.' : avec une activité annexe, l\'exercice qui ne range rien laisse son année manquante');
			$this->assertEquals(ThresholdLib::INCOMPLETE, $threshold['state'], $label.' : la page est incomplète');
			$this->assertEquals([2026], $card['missing'], $label.' : la carte aussi, sans saisie pour la remplacer');
			$this->assertEquals(ThresholdLib::INCOMPLETE, $card['state'], $label.' : et incomplète');

			$this->setAncillaryActivity(FALSE);

			$this->assertEquals([], ManagementFileLib::computeMicroThreshold($this->getFinancialYear($eFinancialYear['id']))['missing'], $label.' : sans activité annexe, rien n\'est à ranger et l\'année se lit');

			// Le tour suivant retrouve l'exercice rangé, `createAccount()` ne repassant pas sur un compte qui existe
			\account\Account::model()
				->whereFinancialYear($eFinancialYear)
				->whereClass(self::CLASS_ANCILLARY)
				->update(['incomeCategory' => \financialYear\Income::COMMERCIAL_SALES]);

			$this->forget();

		});

	}

	/**
	 * L'exercice du dossier au micro-BA, en entreprise individuelle, et les exercices de 2024 à `$year` tenus en
	 * trésorerie et clos. Sans build(), comme `updateFinancialYear()` : ni la tenue ni l'état d'un exercice clos ne
	 * se changent par un formulaire.
	 */
	private function prepare(int $year): \financialYear\FinancialYear {

		for($yearRead = 2024; $yearRead <= $year; $yearRead++) {

			$eFinancialYearRead = $this->financialYearByYear((string)$yearRead);

			$this->updateFinancialYear($eFinancialYearRead, ['accountingMode' => $this->accountingMode, 'accountingType' => \financialYear\FinancialYear::CASH]);
			$this->close($eFinancialYearRead);

		}

		$eFinancialYear = $this->financialYearByYear((string)$year);

		$this->updateFinancialYear($eFinancialYear, [
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
			'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
		]);

		return $this->getFinancialYear($eFinancialYear['id']);

	}

	/**
	 * Les quatre régimes, sur des exercices tenus en trésorerie : la comptabilité et le livre des recettes, assujettis ou
	 * non. Chaque tour réécrit ses recettes et rend l'activité annexe telle qu'il l'a trouvée. Sans build() ni
	 * OperationLib : le décor efface ce que le tour précédent a écrit, qu'aucune règle du journal ne garde ici, et
	 * pose l'assujettissement que le formulaire de la configuration n'a pas à valider.
	 */
	private function eachThresholdRegime(\Closure $scenario): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($scenario) {

			$this->accountingMode = $accountingMode;

			\journal\Operation::model()->whereDescription(self::DESCRIPTION)->delete();

			\structure\Configuration::model()
				->whereStructure($this->eStructure)
				->update(['hasVat' => $hasVat]);

			$this->setAncillaryActivity(FALSE);

			$scenario($accountingMode.($hasVat ? ', assujettie' : ', non assujettie'));

		});

		$this->accountingMode = \financialYear\FinancialYear::ACCOUNTING;

	}

	private function close(\financialYear\FinancialYear $eFinancialYear): void {
		$this->updateFinancialYear($eFinancialYear, ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => $eFinancialYear['endDate']]);
	}

	/**
	 * L'activité annexe, et le 70791 rangé en catégorie commerciale sur 2024 à 2026, pour que la carte lise ces années
	 * par leurs exercices.
	 */
	private function rankAncillary(): void {

		$this->setAncillaryActivity(TRUE);

		// À rebours : un compte créé se recopie sur les exercices suivants qui ne l'ont pas encore
		foreach(['2026', '2025', '2024'] as $year) {
			$this->createAccount(self::CLASS_ANCILLARY, $this->financialYearByYear($year), \financialYear\Income::COMMERCIAL_SALES);
		}

	}

	private function createReceipts(array $receipts): void {

		foreach($receipts as $year => $amount) {
			$this->createOperation($this->financialYearByYear((string)$year), self::CLASS_AGRICULTURAL, \journal\Operation::CREDIT, $amount, $year.'-06-01');
		}

	}

	/** Par son id, relu après un changement : un exercice déplacé ne se retrouve plus par son année. */
	private function getFinancialYear(int $id): \financialYear\FinancialYear {
		return \financialYear\FinancialYearLib::getAll()->find(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear['id'] === $id)->first();
	}

	private function getReading(\financialYear\FinancialYear $eFinancialYear, int $year): array {

		$cFinancialYear = new \Collection([$eFinancialYear['id'] => $eFinancialYear]);

		return ThresholdLib::getMicroBaReceipts([$year => $cFinancialYear], \journal\IncomeBookLib::getCategoriesByClass($cFinancialYear))['years'][$year];

	}

	/** La carte du micro-BA de l'exercice 2027, qui juge l'année que la page du dossier 2026 juge. */
	private function getCard(): array {

		$eFinancialYear = $this->financialYearByYear('2027');

		$this->updateFinancialYear($eFinancialYear, ['taxSystem' => \financialYear\FinancialYear::MICRO_BA, 'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL]);
		$this->eStructure['startedAt'] = 2010;
		$this->setAncillaryActivity(TRUE);

		return ThresholdLib::getMicroBa($this->eStructure, $this->financialYearByYear('2027'))[ThresholdLib::MICRO_BA];

	}

	private function getLines(array $threshold): array {
		return array_map(fn(array $line) => [$line['kind'], $line['amount'], $line['limit']], $threshold['lines']);
	}

}
?>
