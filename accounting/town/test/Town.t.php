<?php
namespace town;

/**
 * La trésorerie du bourg face à celle de l'onglet Trésorerie des analyses : mêmes mois, mêmes
 * soldes, au centime. Les deux lisent les mêmes écritures par deux requêtes distinctes, l'une
 * jour par jour et l'autre mois par mois : un écart entre elles est une écriture que l'une compte
 * et l'autre pas.
 *
 * Le test pose ses écritures dans l'exercice ouvert de F1, à des dates qui couvrent plusieurs mois,
 * et fige l'horloge à la clôture pour que tous les mois de l'exercice soient montrés.
 *
 * Lancement : dev/test package=town file=Town
 */
class TownTest extends \account\AccountingTest {

	public function setUp(): void {

		parent::setUp();

		$this->setClock('2026-12-31 18:00:00');

	}

	private function eFinancialYear(): \financialYear\FinancialYear {
		return $this->financialYearByYear('2026');
	}

	private function createOperation(string $date, string $type, float $amount, string $accountNumber = '512'): \journal\Operation {

		return \journal\OperationLib::createFromValues([
			'financialYear' => $this->eFinancialYear()['id'],
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => $accountNumber,
			'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
			'date' => $date,
			'paymentDate' => NULL,
			'description' => 'Test du bourg',
			'document' => 'Test du bourg',
			'amount' => $amount,
			'type' => $type,
			'vatRate' => 0,
		]);

	}

	private function createOpening(float $amount): void {

		$eFinancialYear = $this->eFinancialYear();

		// Sans build() : `isOpening` n'est pas une propriété de saisie, aucun formulaire ne la construit. L'ouverture
		// de l'exercice écrit ses à-nouveaux ainsi (OpeningLib::getRetainedEarnings()), sur le premier jour
		\journal\OperationLib::create(new \journal\Operation([
			'accountNumber' => '512',
			'accountLabel' => \account\AccountLabelLib::pad('512'),
			'thirdParty' => new \thirdParty\ThirdParty(),
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => 'Test du bourg, à-nouveau',
			'amount' => $amount,
			'document' => 'Test du bourg',
			'documentDate' => $eFinancialYear['startDate'],
			'type' => \journal\Operation::DEBIT,
			'financialYear' => $eFinancialYear,
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_RETAINED),
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN),
			'isOpening' => TRUE,
		]));

	}

	private function createMovements(): void {

		$this->createOpening(1234.56);

		$this->createOperation('2026-01-01', \journal\Operation::DEBIT, 100.10);
		$this->createOperation('2026-02-14', \journal\Operation::CREDIT, 50.05, '531');
		$this->createOperation('2026-03-31', \journal\Operation::DEBIT, 999.99, '514');
		$this->createOperation('2026-04-01', \journal\Operation::CREDIT, 0.01);
		$this->createOperation('2026-11-30', \journal\Operation::DEBIT, 42.42);

		// Hors trésorerie : ni le bourg ni l'onglet ne la comptent
		$this->createOperation('2026-05-05', \journal\Operation::DEBIT, 777.77, '601');

	}

	/**
	 * Le bourg contre le tableau de bord, mois par mois : le report d'ouverture est compté par le
	 * tableau de bord comme une entrée du premier mois et par le bourg à part, d'où la comparaison
	 * du premier mois par son solde.
	 */
	private function assertSameAsDashboard(\financialYear\FinancialYear $eFinancialYear, string $label): void {

		$months = \overview\AnalysisLib::getPeriods($eFinancialYear);
		$treasury = TownLib::getTreasury($eFinancialYear, $months, []);
		$dashboard = \overview\AnalysisLib::getMonthlyTreasury($eFinancialYear);

		$this->assertEquals(count($dashboard), count($treasury['balance']), $label.' : autant de mois que le tableau de bord');

		// Le tableau de bord rend l'entier 0 pour un mois sans écriture, le bourg un flottant partout
		foreach($dashboard as $index => $month) {

			$this->assertEquals((float)$month['balance'], $treasury['balance'][$index], $label.' : solde de '.$month['period']);

			if($index > 0) {
				$this->assertEquals((float)$month['in'], $treasury['in'][$index], $label.' : entrées de '.$month['period']);
				$this->assertEquals((float)$month['out'], $treasury['out'][$index], $label.' : sorties de '.$month['period']);
			}

		}

		$this->assertEquals(
			round($treasury['opening'] + array_sum($treasury['in']) - array_sum($treasury['out']), 2),
			last($treasury['balance']),
			$label.' : ouverture, entrées et sorties font le solde final'
		);

		$this->assertEquals(last($treasury['balance']), last($treasury['weeks'])['balance'], $label.' : la dernière semaine finit sur le solde final');

	}

	/**
	 * Le solde de chaque compte de trésorerie, que lit la fiche du cochon : à l'ouverture et à chaque fin de mois, leur
	 * somme refait au centime le report et le solde de la trésorerie.
	 */
	public function testTreasuryCarriesItsAccounts(): void {

		$this->createMovements();

		$eFinancialYear = $this->eFinancialYear();
		$months = \overview\AnalysisLib::getPeriods($eFinancialYear);
		$treasury = TownLib::getTreasury($eFinancialYear, $months, []);

		$accounts = array_column($treasury['accounts'], NULL, 'account');

		$this->assertEquals(['51200000', '51400000', '53100000'], array_map(strval(...), array_keys($accounts)), 'un compte par numéro de trésorerie, triés');
		$this->assertEquals(['account', 'label', 'opening', 'months'], array_keys($accounts['51200000']), 'ni pièce ni libellé d\'écriture');
		$this->assertEquals(1234.56, $accounts['51200000']['opening'], 'le report reste au compte qui le porte');
		$this->assertEquals(-50.05, $accounts['53100000']['months'][1], 'la caisse sortie en février, fin de mois');
		$this->assertEquals(-50.05, $accounts['53100000']['months'][11], 'et à la fin de l\'exercice, sans autre mouvement');

		$this->assertEquals($treasury['opening'], round(array_sum(array_column($accounts, 'opening')), 2), 'les reports refont celui de la trésorerie');

		foreach($months as $position => $month) {
			$this->assertEquals($treasury['balance'][$position], round(array_sum(array_map(fn(array $account) => $account['months'][$position], $accounts)), 2), 'les soldes refont celui de '.$month);
		}

	}

	public function testSameAsDashboardInEveryRegime(): void {

		$this->createMovements();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$eFinancialYear = $this->eFinancialYear();
			$eFinancialYear['accountingMode'] = $accountingMode;

			// Le bourg ne s'ouvre que sur un exercice clos. La clôture se porte sur l'élément mémoïsé de `getAll()`, sans
			// rien écrire en base : `ClosingLib::closeFinancialYear()` passerait par les contrôles de clôture et l'à-nouveau,
			// que ce test n'éprouve pas, et la garde ne lit que ces deux colonnes. `tearDown()` oublie l'élément avec la
			// mémoïsation
			$eFinancialYear['status'] = \financialYear\FinancialYear::CLOSE;
			$eFinancialYear['closeDate'] = '2026-12-31';

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertFalse($eFinancialYear->acceptScene(), $label.' : le livre des recettes ne tient pas de trésorerie, pas de bourg');
				return;
			}

			$this->assertTrue($eFinancialYear->acceptScene(), $label.' : bourg ouvert');
			$this->assertSameAsDashboard($eFinancialYear, $label);

		});

	}

	public function testOpeningIsKeptApart(): void {

		$eFinancialYear = $this->eFinancialYear();
		$months = \overview\AnalysisLib::getPeriods($eFinancialYear);

		$before = TownLib::getTreasury($eFinancialYear, $months, []);

		$this->createMovements();

		$after = TownLib::getTreasury($eFinancialYear, $months, []);

		$this->assertEquals(round($before['opening'] + 1234.56, 2), $after['opening'], 'l\'à-nouveau va au report');
		$this->assertEquals(round($before['in'][0] + 100.10, 2), $after['in'][0], 'l\'écriture du premier jour reste une entrée de janvier');
		$this->assertEquals(round($before['out'][1] + 50.05, 2), $after['out'][1], 'la caisse compte en sortie de février');
		$this->assertEquals(round($before['in'][2] + 999.99, 2), $after['in'][2], 'les chèques postaux comptent en entrée de mars');
		$this->assertEquals($before['in'][4], $after['in'][4], 'une charge n\'est pas de la trésorerie');

	}

	/**
	 * Un exercice ouvert au 1er avril : la fenêtre seule change, les écritures restent celles de
	 * l'exercice de F1. Celles d'avant avril, l'à-nouveau compris, sortent des deux lectures.
	 */
	public function testFinancialYearStartingInApril(): void {

		$this->createMovements();

		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYear['startDate'] = '2026-04-01';

		$months = \overview\AnalysisLib::getPeriods($eFinancialYear);

		$this->assertEquals('2026-04', $months[0], 'le premier mois est celui de l\'ouverture');
		$this->assertEquals(9, count($months), 'avril à décembre');

		$this->assertSameAsDashboard($eFinancialYear, 'exercice d\'avril');

		$this->assertEquals('2026-04-05', TownLib::getTreasury($eFinancialYear, $months, [])['weeks'][0]['end'], 'la première semaine finit le premier dimanche');

	}

	/**
	 * Le plus bas se lit au soir du jour : une sortie et son retour le lendemain creusent le jour
	 * de la sortie, que le mois n'aurait pas vu.
	 */
	public function testLowestIsTheEveningOfTheDay(): void {

		$this->createMovements();

		$eFinancialYear = $this->eFinancialYear();
		$months = \overview\AnalysisLib::getPeriods($eFinancialYear);

		$this->createOperation('2026-06-10', \journal\Operation::CREDIT, 10000000);
		$this->createOperation('2026-06-11', \journal\Operation::DEBIT, 10000000);

		$first = TownLib::getTreasury($eFinancialYear, $months, [])['lowest'];

		$this->assertEquals('2026-06-10', $first['date'], 'le jour de la sortie');

		$this->createOperation('2026-06-10', \journal\Operation::CREDIT, 1000);

		$second = TownLib::getTreasury($eFinancialYear, $months, [])['lowest'];

		$this->assertEquals('2026-06-10', $second['date'], 'toujours le même jour');
		$this->assertEquals(round($first['balance'] - 1000, 2), $second['balance'], 'les sorties d\'un jour s\'additionnent');

	}

	public function testPayload(): void {

		$eFinancialYear = $this->eFinancialYear();
		$payload = TownLib::getPayload($this->eStructure, $eFinancialYear);

		$this->assertEquals(TownSetting::PAYLOAD_VERSION, $payload['version'], 'la version du format');
		$this->assertEquals(\overview\AnalysisLib::getPeriods($eFinancialYear), $payload['financialYear']['months'], 'les mois du tableau de bord');
		$this->assertEquals(count($payload['financialYear']['months']), count($payload['treasury']['balance']), 'un solde par mois');

	}

	/**
	 * Un compte de trésorerie que la structure a ouvert part dans la charge sous le libellé du compte du plan dont il
	 * dépend : le libellé qu'elle a saisi est libre, il peut désigner le compte personnel de quelqu'un. Un compte du plan
	 * garde le sien.
	 */
	public function testTreasuryAccountCustomTakesItsPlanLabel(): void {

		$eFinancialYear = $this->eFinancialYear();
		$description = 'Compte perso de Paulette Bourg';

		// Sans build(), qui vérifierait que la classe est libre et rattachée au plan : 5122 ne l'est pas sur F1, et le cas
		// ne lit que le libellé
		\account\AccountLib::create(new \account\Account([
			'financialYear' => $eFinancialYear,
			'class' => '5122',
			'description' => $description,
			'custom' => TRUE,
			'visible' => TRUE,
			'status' => \account\Account::ACTIVE,
			// SPECIAL(user) ne se peuple pas hors session web
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]));

		$this->createOperation('2026-03-03', \journal\Operation::DEBIT, 12.34, '5122');
		$this->createOperation('2026-03-04', \journal\Operation::DEBIT, 56.78, '512');

		$labels = \account\AccountLib::getLabels($this->eStructure, $eFinancialYear);
		$this->assertEquals($description, $labels['5122'], 'la carte des libellés porte bien celui que la structure a saisi');

		$payload = TownLib::getPayload($this->eStructure, $eFinancialYear);
		$accounts = array_column($payload['treasury']['accounts'], 'label', 'account');

		$this->assertEquals(\account\AccountLib::findLabel($labels, '512'), $accounts['51220000'], 'le compte ouvert par la structure prend le libellé du 512');
		$this->assertEquals(\account\AccountLib::findLabel($labels, '512'), $accounts['51200000'], 'le compte du plan garde le sien');
		$this->assertFalse(str_contains(json_encode($payload, JSON_UNESCAPED_UNICODE), $description), 'le libellé saisi n\'est nulle part dans la charge');

	}

	/**
	 * Tout compte que la structure a ouvert part sous le libellé du compte du plan dont il dépend, et non plus seulement en
	 * trésorerie : dans les lieux, le résultat, le dernier jour et les écritures de clôture. Le libellé saisi est libre, il
	 * peut nommer un client, un associé ou un salarié.
	 */
	public function testCustomAccountsTakeTheirPlanLabelEverywhere(): void {

		$eFinancialYear = $this->eFinancialYear();
		$descriptions = [
			'70119' => 'Ventes à Paulette Bourg',
			'41619' => 'Créance sur Paulette Bourg',
			'43119' => 'Cotisations de Paulette Bourg',
		];

		foreach($descriptions as $class => $description) {

			// Sans build(), qui vérifierait que la classe est libre et rattachée au plan : le cas ne lit que le libellé
			\account\AccountLib::create(new \account\Account([
				'financialYear' => $eFinancialYear,
				'class' => (string)$class,
				'description' => $description,
				'custom' => TRUE,
				'visible' => TRUE,
				'status' => \account\Account::ACTIVE,
				// SPECIAL(user) ne se peuple pas hors session web
				'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
			]));

		}

		$voucher = function(string $date, array $lines): void {

			$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

			foreach($lines as [$accountNumber, $type, $amount]) {
				\journal\OperationLib::createFromValues([
					'financialYear' => $this->eFinancialYear()['id'],
					'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
					'hash' => $hash,
					'accountNumber' => $accountNumber,
					'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
					'date' => $date,
					'paymentDate' => NULL,
					'description' => 'Test du bourg',
					'document' => 'Test du bourg',
					'amount' => $amount,
					'type' => $type,
					'vatRate' => 0,
				]);
			}

		};

		$voucher('2026-03-03', [['512', \journal\Operation::DEBIT, 100.0], ['70119', \journal\Operation::CREDIT, 100.0]]);
		$voucher('2026-04-04', [['512', \journal\Operation::DEBIT, 50.0], ['41619', \journal\Operation::CREDIT, 50.0]]);
		$voucher('2026-12-31', [['641', \journal\Operation::DEBIT, 300.0], ['43119', \journal\Operation::CREDIT, 300.0]]);
		$voucher('2026-12-31', [['41619', \journal\Operation::DEBIT, 20.0], ['70119', \journal\Operation::CREDIT, 20.0]]);

		$labels = \account\AccountLib::getLabels($this->eStructure, $eFinancialYear);
		$this->assertEquals($descriptions['70119'], $labels['70119'], 'la carte des libellés porte bien ceux que la structure a saisis');

		// Une copie close, après l'écriture : seul un exercice clos porte son dernier jour et ses écritures de clôture
		$eFinancialYearClosed = clone $eFinancialYear;
		$eFinancialYearClosed['status'] = \financialYear\FinancialYear::CLOSE;
		$eFinancialYearClosed['closeDate'] = '2027-01-15';

		$payload = TownLib::getPayload($this->eStructure, $eFinancialYearClosed);

		$income = array_column($payload['result']['accounts'], 'label', 'account');
		$customers = array_column($payload['places'][TownSetting::PLACE_CUSTOMERS], 'label', 'account');
		$credited = array_column($payload['result']['staff']['credited'], 'label', 'account');

		$this->assertEquals(\account\AccountLib::findLabel($labels, '7011'), $income['70119000'], 'un produit ouvert par la structure prend le libellé du 7011');
		$this->assertEquals(\account\AccountLib::findLabel($labels, '7011'), $customers['70119000'], 'au lieu des clients aussi');
		$this->assertEquals(\account\AccountLib::findLabel($labels, '416'), $customers['416'], 'une créance ouverte par la structure part sous son collectif, avec le libellé du 416');
		$this->assertEquals(\account\AccountLib::findLabel($labels, '4311'), $credited['43119000'], 'les cotisations de la clôture, celui du 4311');

		foreach($descriptions as $description) {
			$this->assertFalse(str_contains(json_encode($payload, JSON_UNESCAPED_UNICODE), $description), 'le libellé saisi « '.$description.' » n\'est nulle part dans la charge');
		}

	}

	/**
	 * Une rémunération inscrite le dernier jour au compte courant d'un associé est une pièce de ce jour, sans trésorerie, qui
	 * débite le 64 et crédite le 455. Les autres pièces de ce jour, celle d'un autre jour et celle qui passe par la banque
	 * n'en sont pas. Le compte de l'associé reste rangé sous le 455.
	 */
	public function testRemunerationsCreditedToTheAssociates(): void {

		$eFinancialYear = $this->eFinancialYear();

		$voucher = function(string $date, array $lines): void {

			$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

			foreach($lines as [$accountNumber, $type, $amount]) {
				\journal\OperationLib::createFromValues([
					'financialYear' => $this->eFinancialYear()['id'],
					'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
					'hash' => $hash,
					'accountNumber' => $accountNumber,
					'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
					'date' => $date,
					'paymentDate' => NULL,
					'description' => 'Test du bourg',
					'document' => 'Test du bourg',
					'amount' => $amount,
					'type' => $type,
					'vatRate' => 0,
				]);
			}

		};

		$voucher('2026-12-31', [['641', \journal\Operation::DEBIT, 1000.0], ['4551', \journal\Operation::CREDIT, 800.0], ['431', \journal\Operation::CREDIT, 200.0]]);
		$voucher('2026-12-31', [['641', \journal\Operation::DEBIT, 500.0], ['421', \journal\Operation::CREDIT, 500.0]]);
		$voucher('2026-12-31', [['6811', \journal\Operation::DEBIT, 300.0], ['4552', \journal\Operation::CREDIT, 300.0]]);
		$voucher('2026-12-30', [['641', \journal\Operation::DEBIT, 70.0], ['4551', \journal\Operation::CREDIT, 70.0]]);
		$voucher('2026-12-31', [['641', \journal\Operation::DEBIT, 90.0], ['4551', \journal\Operation::CREDIT, 90.0], ['4551', \journal\Operation::DEBIT, 90.0], ['512', \journal\Operation::CREDIT, 90.0]]);
		$voucher('2026-12-31', [['641', \journal\Operation::DEBIT, 400.0], ['4552', \journal\Operation::CREDIT, 550.0], ['4551', \journal\Operation::DEBIT, 150.0]]);
		$voucher('2026-12-31', [['4551', \journal\Operation::CREDIT, 60.0], ['641', \journal\Operation::CREDIT, 40.0], ['6811', \journal\Operation::DEBIT, 100.0]]);
		$voucher('2026-12-31', [['641', \journal\Operation::DEBIT, 200.0], ['4551', \journal\Operation::DEBIT, 50.0], ['421', \journal\Operation::CREDIT, 250.0]]);

		$labels = \account\AccountLib::getLabels($this->eStructure, $eFinancialYear);
		$remunerations = TownLib::getRemunerations($eFinancialYear, $labels);

		$this->assertEquals(1200.0, $remunerations['amount'], 'seules les pièces du dernier jour qui débitent le 64 et créditent le 455 sans trésorerie comptent, pour leur net au 455 ; une pièce qui crédite le 64 n\'en est pas une, ni une paie qui débite le 455 sans le créditer');
		$this->assertEquals([
			['account' => '455', 'label' => \account\AccountLib::findLabel($labels, '455') ?? '', 'amount' => 150.0],
			['account' => '64', 'label' => \account\AccountLib::findLabel($labels, '64') ?? '', 'amount' => 1400.0],
		], $remunerations['debited'], 'le 64 et le 455 débités, sous leur racine');
		$this->assertEquals([
			['account' => '43100000', 'label' => \account\AccountLib::findLabel($labels, '43100000') ?? '', 'amount' => 200.0],
			['account' => '455', 'label' => \account\AccountLib::findLabel($labels, '455') ?? '', 'amount' => 1350.0],
		], $remunerations['credited'], 'les comptes crédités, le compte de l\'associé sous la racine 455');

		// Les écritures du 64 de ce jour sont toutes les pièces sans trésorerie qui touchent un 64, paie au 421 comprise : leurs
		// comptes 64 refont ce que le dernier jour compte à la classe
		$staff = TownLib::getStaffEntries($eFinancialYear, $labels);
		$line = array_column(TownLib::getLastDay($eFinancialYear, $labels), NULL, 'class')['64'];
		$staffOf = fn(array $accounts) => round(array_sum(array_column(array_filter($accounts, fn(array $account) => str_starts_with($account['account'], '64')), 'amount')), 2);

		$this->assertEquals([$line['debit'], $line['credit']], [$staffOf($staff['debited']), $staffOf($staff['credited'])], 'les comptes 64 des écritures du jour refont la classe du dernier jour, au débit et au crédit');
		$this->assertEquals([2100.0, 40.0], [$line['debit'], $line['credit']], 'la paie au 421 et le 64 crédité sont de la classe, la pièce de trésorerie et celle de la veille n\'en sont pas');
		$this->assertEquals(round(array_sum(array_column($staff['debited'], 'amount')), 2), round(array_sum(array_column($staff['credited'], 'amount')), 2), 'des pièces entières, équilibrées');
		$this->assertEquals(['421', '431', '455', '64'], array_map(fn(array $account) => substr($account['account'], 0, 3), $staff['credited']), 'la paie au 421 et les cotisations au 431 parmi les comptes crédités, et non les seules rémunérations');

	}

	/**
	 * Une ligne de 64 du dernier jour sans pièce (`hash` vide, que le schéma admet) n'a pas de contrepartie à retrouver : les
	 * écritures du 64 la lisent quand même par son compte, et refont la classe du dernier jour.
	 */
	public function testStaffEntriesKeepALineWithoutPiece(): void {

		$eFinancialYear = $this->eFinancialYear();

		foreach([['641', \journal\Operation::DEBIT, 30.0], ['421', \journal\Operation::CREDIT, 30.0]] as [$accountNumber, $type, $amount]) {
			\journal\OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => NULL,
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'date' => '2026-12-31',
				'paymentDate' => NULL,
				'description' => 'Test du bourg',
				'document' => 'Test du bourg',
				'amount' => $amount,
				'type' => $type,
				'vatRate' => 0,
			]);
		}

		$labels = \account\AccountLib::getLabels($this->eStructure, $eFinancialYear);
		$staff = TownLib::getStaffEntries($eFinancialYear, $labels);
		$line = array_column(TownLib::getLastDay($eFinancialYear, $labels), NULL, 'class')['64'];

		$this->assertEquals(30.0, $line['debit'], 'la ligne sans pièce est de la classe du dernier jour');
		$this->assertEquals([['account' => '64', 'label' => \account\AccountLib::findLabel($labels, '64') ?? '', 'amount' => 30.0]], $staff['debited'], 'et les écritures du 64 la lisent par son compte');
		$this->assertEquals([], $staff['credited'], 'sans pièce, le 421 sans hash n\'est pas sa contrepartie, et les crédités restent vides');

	}

	/**
	 * Une pièce de rémunération qui crédite et débite le même compte courant : ce qu'elle ajoute à ce qui est dû aux
	 * associés est son net au 455, celui que le solde du dernier jour porte (`getBalances()`), pas ce qu'elle y crédite.
	 * Décidé le 2026-10-27.
	 */
	public function testRemunerationsMatchTheAssociatesDue(): void {

		$eFinancialYear = $this->eFinancialYear();
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach([['641', \journal\Operation::DEBIT, 1000.0], ['4551', \journal\Operation::CREDIT, 800.0], ['4551', \journal\Operation::DEBIT, 300.0], ['431', \journal\Operation::CREDIT, 500.0]] as [$accountNumber, $type, $amount]) {
			\journal\OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'date' => $eFinancialYear['endDate'],
				'paymentDate' => NULL,
				'description' => 'Test du bourg',
				'document' => 'Test du bourg',
				'amount' => $amount,
				'type' => $type,
				'vatRate' => 0,
			]);
		}

		// Une copie close, après l'écriture : l'élément que rend le Lib est celui de sa mémoïsation, et seul un exercice clos
		// porte le dernier jour de ses soldes
		$eFinancialYearClosed = clone $eFinancialYear;
		$eFinancialYearClosed['status'] = \financialYear\FinancialYear::CLOSE;
		$eFinancialYearClosed['closeDate'] = '2027-01-15';

		$remunerations = TownLib::getRemunerations($eFinancialYearClosed, \account\AccountLib::getLabels($this->eStructure, $eFinancialYearClosed));
		$balances = TownLib::getBalances($eFinancialYearClosed, \overview\AnalysisLib::getPeriods($eFinancialYearClosed), ['455']);

		$this->assertEquals(500.0, round($balances['455']['lastDay'], 2), 'le dernier jour fait monter de 500 € ce qui est dû aux associés');
		$this->assertEquals(500.0, $remunerations['amount'], 'les rémunérations refont ce que le dernier jour ajoute au dû : 800 crédités moins 300 débités au même compte courant');

	}

	public function testSeasons(): void {

		$this->assertEquals([2026], TownLib::getSeasons(['2026-01', '2026-06', '2026-12']), 'un exercice civil, une saison');
		$this->assertEquals([2025, 2026], TownLib::getSeasons(['2025-10', '2025-12', '2026-01', '2026-09']), 'un exercice à cheval, deux saisons dans l\'ordre');
		$this->assertEquals([2025, 2026, 2027], TownLib::getSeasons(['2025-07', '2026-07', '2027-06']), 'un exercice de 24 mois, trois saisons');

	}

	/**
	 * Le plan ne part que pour qui a le droit de la production (`withPlan`, posé par la page), et seulement pour une saison
	 * qui a une parcelle tracée. La parcelle se pose dans la transaction de la méthode, sur F1, qui n'en a aucune.
	 */
	public function testPlan(): void {

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);
		$eFinancialYear = $this->eFinancialYear();

		$this->assertFalse(array_key_exists('plan', TownLib::getPayload($eStructure, $eFinancialYear, withPlan: TRUE)), 'sans parcelle tracée, aucun plan');

		$eZone = new \map\Zone([
			'name' => 'Parcelle du bourg',
			'structure' => $eStructure,
			'area' => 10000,
			'coordinates' => [[3.0994, 45.5996], [3.1006, 45.5996], [3.1006, 45.6004], [3.0994, 45.6004], [3.0994, 45.5996]],
			'seasonFirst' => NULL,
			'seasonLast' => NULL,
		]);

		// Une parcelle porte son auteur (SPECIAL(user)), qu'aucune session ne pose en ligne de commande
		$eUserInitial = \user\ConnectionLib::getOnline();

		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

		try {
			// Sans build(), qui vérifierait que le polygone posté est fermé et sans croisement : ce carré fermé l'est, et le cas
			// ne lit que son existence
			\map\ZoneLib::create($eZone);
		} finally {
			\user\ConnectionLib::setOnline($eUserInitial);
		}

		$this->assertFalse(array_key_exists('plan', TownLib::getPayload($eStructure, $eFinancialYear)), 'sans le droit de la production, aucun plan');

		$payload = TownLib::getPayload($eStructure, $eFinancialYear, withPlan: TRUE);

		$this->assertEquals([2026], array_column($payload['plan'] ?? [], 'season'), 'un plan pour la saison de l\'exercice');
		$this->assertEquals([$eZone['id']], array_column($payload['plan'][0]['zones'] ?? [], 'id'), 'le plan porte la parcelle tracée');
		$this->assertTrue(($payload['plan'][0]['center'] ?? NULL) !== NULL, 'le plan a son centre');

		$eFinancialYear['startDate'] = '2025-10-01';
		$eFinancialYear['endDate'] = '2026-09-30';

		$this->assertEquals([2025, 2026], array_column(TownLib::getPayload($eStructure, $eFinancialYear, withPlan: TRUE)['plan'] ?? [], 'season'), 'un exercice à cheval porte le plan de ses deux saisons');

	}

}
?>
