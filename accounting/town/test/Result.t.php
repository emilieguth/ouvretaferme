<?php
namespace town;

/**
 * Le résultat du bourg face à celui de l'onglet Résultat des analyses : mêmes mois, mêmes produits, mêmes
 * charges, même cumul, au centime. Puis ce que la charge ajoute sur un exercice clos, et sur lui seul : les
 * écritures du dernier jour passées hors de la trésorerie, par classe de compte à deux chiffres.
 *
 * Le test pose ses pièces dans l'exercice ouvert de F1 et fige l'horloge à son dernier jour, pour que tous
 * les mois soient montrés. Le statut clos se pose sur l'élément : la charge ne lit rien d'autre de la clôture.
 *
 * Lancement : dev/test package=town file=Result
 */
class ResultTest extends \account\AccountingTest {

	public function setUp(): void {

		parent::setUp();

		$this->setClock('2026-12-31 18:00:00');

	}

	private function eFinancialYear(): \financialYear\FinancialYear {
		return $this->financialYearByYear('2026');
	}

	private function eFinancialYearClosed(): \financialYear\FinancialYear {

		// Une copie : l'élément que rend le Lib est celui de sa mémoïsation, et un exercice clos n'accepte plus d'écriture
		$eFinancialYear = clone $this->eFinancialYear();
		$eFinancialYear['status'] = \financialYear\FinancialYear::CLOSE;
		$eFinancialYear['closeDate'] = '2027-01-15';

		return $eFinancialYear;

	}

	/**
	 * Une pièce : ses lignes partagent un hash. Chaque ligne donne son compte, son sens et son montant.
	 */
	private function createPiece(string $date, array $lines): void {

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
				'description' => 'Test du résultat du bourg',
				'document' => 'Test du résultat du bourg',
				'amount' => $amount,
				'type' => $type,
				'vatRate' => 0,
			]);

		}

	}

	private function createMovements(): void {

		$this->createPiece('2026-01-10', [['512', \journal\Operation::DEBIT, 1200.00], ['701', \journal\Operation::CREDIT, 1000.00], ['44571', \journal\Operation::CREDIT, 200.00]]);
		$this->createPiece('2026-01-20', [['601', \journal\Operation::DEBIT, 300.30], ['401', \journal\Operation::CREDIT, 300.30]]);
		// Un avoir : le produit passé au débit vient en moins des produits du mois
		$this->createPiece('2026-04-02', [['701', \journal\Operation::DEBIT, 50.05], ['411', \journal\Operation::CREDIT, 50.05]]);
		$this->createPiece('2026-04-30', [['641', \journal\Operation::DEBIT, 1500.00], ['421', \journal\Operation::CREDIT, 1500.00]]);
		// Une charge rendue : passée au crédit, elle vient en moins des charges du mois
		$this->createPiece('2026-09-09', [['401', \journal\Operation::DEBIT, 20.20], ['601', \journal\Operation::CREDIT, 20.20]]);
		$this->createPiece('2026-12-31', [['411', \journal\Operation::DEBIT, 777.77], ['706', \journal\Operation::CREDIT, 777.77]]);

		// Ni charge ni produit : hors du résultat
		$this->createPiece('2026-06-06', [['512', \journal\Operation::CREDIT, 9000.00], ['2154', \journal\Operation::DEBIT, 9000.00]]);

	}

	private function assertSameAsDashboard(\financialYear\FinancialYear $eFinancialYear, string $label): void {

		$months = \overview\AnalysisLib::getPeriods($eFinancialYear);
		$result = TownLib::getResult($eFinancialYear, $months, []);
		$dashboard = \overview\AnalysisLib::getMonthlyResult($eFinancialYear);

		$this->assertEquals(count($dashboard), count($result['income']), $label.' : autant de mois que le tableau de bord');
		$this->assertEquals(count($result['income']), count($result['expense']), $label.' : une charge par mois de produits');

		$cumulated = 0.0;

		// Le tableau de bord rend l'entier 0 pour un mois sans écriture, le bourg un flottant partout
		foreach($dashboard as $index => $month) {

			$cumulated += $result['income'][$index] - $result['expense'][$index];

			$this->assertEquals((float)$month['income'], $result['income'][$index], $label.' : produits de '.$month['period']);
			$this->assertEquals((float)$month['expense'], $result['expense'][$index], $label.' : charges de '.$month['period']);
			$this->assertEquals((float)$month['result'], round($cumulated, 2), $label.' : résultat cumulé à la fin de '.$month['period']);

		}

	}

	public function testSameAsDashboardInEveryRegime(): void {

		$this->createMovements();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$eFinancialYear = $this->eFinancialYear();
			$eFinancialYear['accountingMode'] = $accountingMode;

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertFalse($eFinancialYear->acceptScene(), $label.' : pas de bourg au livre des recettes, donc pas de courbe');
				return;
			}

			$this->assertSameAsDashboard($eFinancialYear, $label);

		});

	}

	public function testSignsOfAMonth(): void {

		$eFinancialYear = $this->eFinancialYear();
		$months = \overview\AnalysisLib::getPeriods($eFinancialYear);

		$before = TownLib::getResult($eFinancialYear, $months, []);

		$this->createMovements();

		$after = TownLib::getResult($eFinancialYear, $months, []);

		$this->assertEquals(round($before['income'][0] + 1000.00, 2), $after['income'][0], 'la vente de janvier, sans sa TVA');
		$this->assertEquals(round($before['expense'][0] + 300.30, 2), $after['expense'][0], 'l\'achat de janvier, payé ou non');
		$this->assertEquals(round($before['income'][3] - 50.05, 2), $after['income'][3], 'l\'avoir d\'avril vient en moins des produits');
		$this->assertEquals(round($before['expense'][3] + 1500.00, 2), $after['expense'][3], 'la paie d\'avril');
		$this->assertEquals(round($before['expense'][8] - 20.20, 2), $after['expense'][8], 'la charge rendue en septembre vient en moins des charges');
		$this->assertEquals($before['expense'][5], $after['expense'][5], 'un matériel n\'est pas une charge');
		$this->assertEquals(round($before['income'][11] + 777.77, 2), $after['income'][11], 'le dernier jour de l\'exercice est dans son mois');

	}

	/**
	 * Un exercice ouvert au 1er avril : la fenêtre seule change, les écritures restent celles de l'exercice de F1.
	 */
	public function testFinancialYearStartingInApril(): void {

		$this->createMovements();

		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYear['startDate'] = '2026-04-01';

		$months = \overview\AnalysisLib::getPeriods($eFinancialYear);

		$this->assertEquals(9, count($months), 'avril à décembre');
		$this->assertSameAsDashboard($eFinancialYear, 'exercice d\'avril');

		$this->assertEquals(-50.05, TownLib::getResult($eFinancialYear, $months, [])['income'][0], 'janvier est sorti, avril est le premier mois');

	}

	/**
	 * Les deux lectures se bornent par l'exercice, pas par les seules dates : un exercice sans écriture ne lit rien de
	 * celles d'un autre, datées dans les mêmes bornes.
	 */
	public function testReadsAreBoundedByTheFinancialYear(): void {

		$this->createMovements();
		$this->createPiece('2026-12-31', [['6811', \journal\Operation::DEBIT, 400.00], ['2815', \journal\Operation::CREDIT, 400.00]]);

		// Les dates de l'exercice ouvert sous l'identifiant de l'exercice 2024, qui n'a aucune écriture à ces dates
		$eFinancialYear = $this->eFinancialYearClosed();
		$eFinancialYear['id'] = $this->financialYearByYear('2024')['id'];

		$months = \overview\AnalysisLib::getPeriods($this->eFinancialYear());
		$result = TownLib::getResult($eFinancialYear, $months, []);

		$this->assertEquals(0.0, array_sum($result['income']), 'aucun produit de l\'exercice voisin');
		$this->assertEquals(0.0, array_sum($result['expense']), 'aucune de ses charges');
		$this->assertEquals([], TownLib::getLastDay($eFinancialYear, []), 'ni son dernier jour');
		$this->assertTrue(count(TownLib::getLastDay($this->eFinancialYearClosed(), [])) > 0, 'que l\'exercice lui-même porte bien');

	}

	public function testOpenFinancialYearCarriesNoClosing(): void {

		$this->createMovements();

		$payload = TownLib::getPayload($this->eStructure, $this->eFinancialYear());

		$this->assertEquals(['income', 'expense', 'accounts'], array_keys($payload['result']), 'ni dernier jour dans le résultat d\'un exercice ouvert');
		$this->assertFalse(array_key_exists('closing', $payload), 'ni clôture dans sa charge');
		$this->assertEquals(12, count($payload['result']['income']), 'une valeur par mois');

	}

	public function testClosedFinancialYearCarriesItsLastDay(): void {

		$this->assertTrue($this->financialYearByYear('2025')->isClosed(), 'l\'exercice clos du décor se reconnait sur l\'élément que rend le Lib');

		$this->createMovements();

		$payload = TownLib::getPayload($this->eStructure, $this->eFinancialYearClosed());

		$this->assertEquals(['income', 'expense', 'accounts', 'lastDay', 'remunerations', 'staff'], array_keys($payload['result']), 'le dernier jour, les rémunérations des associés et les écritures du 64 de ce jour s\'ajoutent au résultat');
		$this->assertEquals(['date' => '2026-12-31'], $payload['closing'], 'la clôture porte la date de fin d\'exercice et rien d\'autre');
		$this->assertEquals(['class', 'label', 'debit', 'credit'], array_keys($payload['result']['lastDay'][0]), 'ni libellé d\'écriture, ni tiers, ni pièce, ni numéro de compte entier');

	}

	/**
	 * Le détail par compte que lit la fiche d'un mois : chaque compte de charge ou de produit, signé comme son total, et
	 * dont la somme refait au centime les produits et les charges de chaque mois.
	 */
	public function testResultCarriesItsAccounts(): void {

		$this->createMovements();

		$eFinancialYear = $this->eFinancialYear();
		$months = \overview\AnalysisLib::getPeriods($eFinancialYear);
		$result = TownLib::getResult($eFinancialYear, $months, []);

		$accounts = array_column($result['accounts'], NULL, 'account');

		$this->assertEquals(['60100000', '64', '70100000', '70600000'], array_map(strval(...), array_keys($accounts)), 'un compte par numéro, sans le bilan, et la paie à sa racine : elle nomme les personnes payées');
		$this->assertEquals(['account', 'label', 'months'], array_keys($accounts['70100000']), 'ni pièce, ni tiers, ni libellé d\'écriture');
		$this->assertEquals(-50.05, $accounts['70100000']['months'][3], 'l\'avoir vient en moins du produit, comme dans le total');
		$this->assertEquals(-20.20, $accounts['60100000']['months'][8], 'la charge rendue vient en moins de la charge');

		foreach(['income' => '7', 'expense' => '6'] as $side => $class) {

			foreach($months as $position => $month) {

				$sum = 0.0;

				foreach($accounts as $account) {
					if(str_starts_with((string)$account['account'], $class)) {
						$sum += $account['months'][$position];
					}
				}

				$this->assertEquals($result[$side][$position], round($sum, 2), $side.' de '.$month.' refait par ses comptes');

			}

		}

	}

	private function getLastDay(array $labels = []): array {

		$lastDay = [];

		foreach(TownLib::getLastDay($this->eFinancialYearClosed(), $labels) as $line) {
			$lastDay[$line['class']] = $line;
		}

		return $lastDay;

	}

	public function testLastDayGroupsByTwoDigits(): void {

		$before = $this->getLastDay();

		// Deux comptes de la même classe, passés le dernier jour sans trésorerie
		$this->createPiece('2026-12-31', [['6811', \journal\Operation::DEBIT, 400.00], ['2815', \journal\Operation::CREDIT, 400.00]]);
		$this->createPiece('2026-12-31', [['6815', \journal\Operation::DEBIT, 100.10], ['151', \journal\Operation::CREDIT, 100.10]]);
		$this->createPiece('2026-12-31', [['411', \journal\Operation::DEBIT, 250.00], ['701', \journal\Operation::CREDIT, 250.00]]);
		// La veille : hors du dernier jour
		$this->createPiece('2026-12-30', [['6811', \journal\Operation::DEBIT, 999.00], ['2815', \journal\Operation::CREDIT, 999.00]]);

		$after = $this->getLastDay();

		$this->assertEquals(round(($before['68']['debit'] ?? 0.0) + 500.10, 2), $after['68']['debit'], 'les deux comptes 68 font une seule ligne');
		$this->assertEquals(round(($before['70']['credit'] ?? 0.0) + 250.00, 2), $after['70']['credit'], 'un produit au crédit de sa classe');
		$this->assertEquals(array_keys($after), array_values(array_filter(array_keys($after), fn($class) => mb_strlen((string)$class) === 2)), 'jamais plus fin que deux chiffres');
		$this->assertFalse(array_key_exists('28', $after), 'ni compte de bilan');

		$sorted = array_keys($after);
		sort($sorted);

		$this->assertEquals($sorted, array_keys($after), 'dans l\'ordre des classes');

	}

	public function testLastDayLeavesOutPiecesOfTreasury(): void {

		$before = $this->getLastDay();

		// Une vente encaissée le dernier jour : le bourg l'a déjà montrée par ses lieux
		$this->createPiece('2026-12-31', [['512', \journal\Operation::DEBIT, 333.33], ['707', \journal\Operation::CREDIT, 333.33]]);

		$this->assertEquals($before, $this->getLastDay(), 'une pièce qui touche la trésorerie n\'est pas du dernier jour');

	}

	public function testLastDayKeepsALineWithoutPiece(): void {

		$eFinancialYear = $this->eFinancialYear();
		$before = $this->getLastDay();

		// Sans build() : aucun formulaire n'écrit une ligne sans pièce, `hash` étant posé par la saisie. Un import
		// repris d'un autre logiciel en laisse, et c'est ce cas que le test éprouve
		\journal\OperationLib::create(new \journal\Operation([
			'accountNumber' => '6037',
			'accountLabel' => \account\AccountLabelLib::pad('6037'),
			'thirdParty' => new \thirdParty\ThirdParty(),
			'date' => '2026-12-31',
			'paymentDate' => NULL,
			'description' => 'Test du résultat du bourg, sans pièce',
			'amount' => 64.64,
			'document' => 'Test du résultat du bourg',
			'documentDate' => '2026-12-31',
			'type' => \journal\Operation::DEBIT,
			'financialYear' => $eFinancialYear,
			'hash' => NULL,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
		]));

		// Une pièce de trésorerie le même jour : sa présence ne doit pas faire sortir la ligne sans pièce
		$this->createPiece('2026-12-31', [['512', \journal\Operation::DEBIT, 10.00], ['758', \journal\Operation::CREDIT, 10.00]]);

		$after = $this->getLastDay();

		$this->assertEquals(round(($before['60']['debit'] ?? 0.0) + 64.64, 2), $after['60']['debit'], 'une ligne sans pièce reste au dernier jour');
		$this->assertEquals($before['75'] ?? NULL, $after['75'] ?? NULL, 'la pièce de trésorerie reste dehors');

	}

	public function testLastDayLabelIsReadAtItsExactKey(): void {

		$this->createPiece('2026-12-31', [['6811', \journal\Operation::DEBIT, 400.00], ['2815', \journal\Operation::CREDIT, 400.00]]);
		$this->createPiece('2026-12-31', [['641', \journal\Operation::DEBIT, 80.00], ['421', \journal\Operation::CREDIT, 80.00]]);

		$lastDay = $this->getLastDay(['6' => 'Charges', '68' => 'Dotations', '6811' => 'Dotations aux amortissements']);

		$this->assertEquals('Dotations', $lastDay['68']['label'], 'le libellé de la classe à deux chiffres');
		$this->assertEquals('', $lastDay['64']['label'], 'une classe que le plan ne nomme pas reste sans libellé, sans remonter aux charges');

	}

	/**
	 * La lecture d'un exercice clos arrête décembre avant son dernier jour, puis la clôture le joue : à sa part 1, l'étiquette
	 * du résultat dit celui de l'exercice. Les lignes de la carte des écritures, de la charge la plus lourde au plus gros
	 * produit, arrivent l'une après l'autre, la dernière avant la fin.
	 */
	public function testClosingPlaysTheLastDayAfterDecember(): void {

		$this->createMovements();
		$this->createPiece('2026-12-31', [['6811', \journal\Operation::DEBIT, 2400.00], ['2815', \journal\Operation::CREDIT, 2400.00]]);
		$this->createPiece('2026-12-31', [['4181', \journal\Operation::DEBIT, 1200.00], ['706', \journal\Operation::CREDIT, 1200.00]]);
		$this->createPiece('2026-12-31', [['6037', \journal\Operation::DEBIT, 300.00], ['37', \journal\Operation::CREDIT, 300.00]]);

		$payload = TownLib::getPayload($this->eStructure, $this->eFinancialYearClosed());

		$year = round(array_sum($payload['result']['income']) - array_sum($payload['result']['expense']), 2);
		$lastDay = round(array_sum(array_map(fn(array $line) => $line['credit'] - $line['debit'], $payload['result']['lastDay'])), 2);

		$read = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownScene, TownResult, TownClosingCard } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownScene, TownResult, TownClosingCard };")(document);

			const payload = '.json_encode($payload).';
			const result = new TownResult(payload.result, TownScene.MONTH);

			const scene = Object.assign(Object.create(TownScene.prototype), {
				closes: (payload.closing !== undefined),
				treasury: { duration: payload.financialYear.months.length * TownScene.MONTH }
			});

			const [december, end] = [scene.getYearEnd(), scene.getEnd()];
			const resultAt = time => result.resultAt(time, scene.getClosingPart(time));

			// Les lignes de la carte, sans DOM, dans sa forme entière : `update()` ne lit que leur nombre et bascule leur classe
			const lines = TownClosingCard.getLines(result.getLastDay());
			const card = Object.assign(Object.create(TownClosingCard.prototype), { lines: lines.map(() => ({ classList: { toggle() {} } })), total: { classList: { toggle() {} } }, form: TownClosingCard.WHOLE, reached: 0, shown: null });
			const shownAt = part => {
				card.update(part);
				return card.reached;
			};

			process.stdout.write(JSON.stringify({
				december: resultAt(december),
				half: resultAt(december + (end - december) / 2),
				end: resultAt(end),
				classes: lines.map(line => line.class),
				shownSum: lines.reduce((total, { shown }) => total + shown, 0),
				noted: result.getLastDayTotal(),
				shown: [.1, .2, .6, 1].map(shownAt)
			}));
		');

		// Le résultat d'avant le dernier jour en retire le total de ce jour à l'euro (`TownResult.getBeforeLastDay()`)
		$this->assertEquals(round($year - round($lastDay), 2), $read['december'], 'décembre s\'arrête avant les écritures du dernier jour');
		$this->assertEquals(round($year - round($lastDay) / 2, 2), $read['half'], 'la clôture les joue au rythme de sa part');
		$this->assertEquals((int)round($lastDay), $read['noted'], 'le total du dernier jour est sa somme à l\'euro');
		$this->assertEquals($year, $read['end'], 'à sa part 1, le résultat de l\'exercice');
		$this->assertEquals(['68', '60', '70'], $read['classes'], 'une ligne par classe, la charge la plus lourde d\'abord, et la seule classe sous 1 000 € garde la sienne');
		$this->assertEquals($read['noted'], $read['shownSum'], 'les lignes de la carte refont, à l\'euro, ce que le dernier jour change au résultat, la classe sous 1 000 € comprise');
		$this->assertEquals([0, 1, 2, 3], $read['shown'], 'ses lignes arrivent l\'une après l\'autre, la dernière avant la fin');

	}

	/**
	 * Les lignes de la carte du dernier jour, sur des dernier jours écrits ici : les classes sous 1 000 € ne se regroupent en
	 * « Autres écritures » qu'à partir de deux, à côté d'une classe qui atteint le seuil, et les montants s'arrondissent au
	 * plus fort reste. Leur somme refait le total à l'euro, aucun ne s'écarte d'un euro de sa valeur, et l'ordre des classes
	 * dans la charge ne change rien.
	 */
	public function testClosingCardLines(): void {

		$read = $this->node('
			const { readFileSync } = require("node:fs");

			const document = { addEventListener() {} };
			const { TownClosingCard, TownResult } = new Function("document", readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/town.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townVehicles.js').', "utf8") + readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/townCurves.js').', "utf8") + "; return { TownClosingCard, TownResult };")(document);

			const cases = {
				small: [{ class: "65", effect: -27.44 }, { class: "62", effect: -279.8 }, { class: "75", effect: 1.11 }],
				one: [{ class: "68", effect: -2400.4 }, { class: "70", effect: 1200.6 }, { class: "65", effect: -300.4 }],
				grouped: [{ class: "68", effect: -2400.4 }, { class: "70", effect: 1200.6 }, { class: "65", effect: -300.4 }, { class: "62", effect: -0.45 }],
				none: [{ class: "68", effect: -2400.4 }, { class: "70", effect: 1200.6 }, { class: "64", effect: -1500.4 }],
				// 11 000,50 € tout juste, que la somme des flottants rend 11 000,499… : le total se compte en centimes
				float: [{ class: "68", effect: 10000.3 }, { class: "70", effect: 1000.15 }, { class: "65", effect: 0.05 }],
				// Des autres écritures de −300,55 €, écrites −300 au plus fort reste, quand leur arrondi seul ferait −301
				spread: [{ class: "68", effect: -2400.2 }, { class: "70", effect: 1200.3 }, { class: "65", effect: -200.3 }, { class: "62", effect: -100.25 }],
				// Un total de 479,50 € tout juste, que la somme des flottants rend 479,4999…
				half: [{ class: "68", effect: -1000 }, { class: "70", effect: 1479.5 }]
			};

			const read = lastDay => {
				const lines = TownClosingCard.getLines(lastDay);
				const others = lines.find(({ class: number }) => number === TownClosingCard.OTHERS) ?? null;
				return {
					lines: lines.map(({ class: number, shown }) => [number, shown]),
					members: (others === null) ? null : others.classes.map(({ class: number, shown }) => [number, shown]),
					sum: lines.reduce((total, { shown }) => total + shown, 0) === Math.round(Math.round(lastDay.reduce((total, { effect }) => total + effect * 100, 0)) / 100),
					close: [...lines, ...(others?.classes ?? [])].every(({ effect, shown }) => Math.abs(shown - effect) <= 1),
					membersSum: (others === null) ? null : others.classes.reduce((total, { shown }) => total + shown, 0) === others.shown,
					total: TownResult.getTotal(lastDay),
					// La ligne de total de la forme courte, toutes les lignes atteintes
					short: TownClosingCard.getSums(lines).at(-1) === TownResult.getTotal(lastDay),
					reversed: JSON.stringify(TownClosingCard.getLines([...lastDay].reverse()).map(({ class: number, shown }) => [number, shown])) === JSON.stringify(lines.map(({ class: number, shown }) => [number, shown]))
				};
			};

			// Le panneau du dernier jour, comme `fillLastDay()` l écrit : le résultat de l exercice, celui d avant le dernier jour et
			// ce que ce jour change, chacun à l euro. Un résultat de −18 881,38 € et des écritures de −52 868,68 € s arrondissent
			// séparément à +33 987 et −18 881, soit −52 868, contre −52 869 à la carte
			const amount = value => Math.round(value) || 0;
			const panel = (income, expense, lastDay) => {
				const result = new TownResult({ income: [income], expense: [expense], lastDay }, 1);
				const after = result.results[0];
				const before = result.getBeforeLastDay();
				const truth = TownResult.cents(after - lastDay.reduce((total, { credit, debit }) => total + credit - debit, 0));
				return {
					shown: [amount(before), result.getLastDayTotal(), amount(after)],
					card: TownClosingCard.getLines(result.getLastDay()).reduce((total, { shown }) => total + shown, 0),
					short: TownClosingCard.getSums(TownClosingCard.getLines(result.getLastDay())).at(-1),
					close: Math.abs(before - truth) < 1
				};
			};

			process.stdout.write(JSON.stringify({
				...Object.fromEntries(Object.entries(cases).map(([name, lastDay]) => [name, read(lastDay)])),
				panels: {
					half: panel(1479.5, 1000, [{ class: "68", debit: 1000, credit: 0 }, { class: "70", debit: 0, credit: 1479.5 }]),
					rounded: panel(100000, 118881.38, [{ class: "64", debit: 52868.68, credit: 0 }])
				}
			}));
		');

		$this->assertEquals([['62', -280], ['65', -27], ['75', 1]], $read['small']['lines'], 'toutes les classes sous le seuil gardent chacune leur ligne');
		$this->assertEquals([['68', -2400], ['65', -300], ['70', 1200]], $read['one']['lines'], 'une seule classe sous le seuil garde la sienne, et à restes égaux de 0,60 € les euros qui manquent vont aux plus petites classes, 65 puis 68');
		$this->assertEquals([['68', -2400], ['others', -301], ['70', 1200]], $read['grouped']['lines'], 'deux classes sous le seuil forment les autres écritures, et l\'euro qui manque au total de −1 501 € va au plus fort reste à égalité, la plus petite classe');
		$this->assertEquals([['65', -300], ['62', -1]], $read['grouped']['members'], 'qui portent chacune de leurs classes au plus fort reste');
		$this->assertEquals([['68', -2400], ['others', -300], ['70', 1200]], $read['spread']['lines'], 'les autres écritures de −300,55 € prennent un des deux euros qui manquent au total de −1 500 €');
		$this->assertEquals([['65', -200], ['62', -100]], $read['spread']['members'], 'leurs classes se répartissent les −300 € que la ligne écrit, et non les −301 € de son arrondi seul');
		$this->assertEquals([['68', -1000], ['70', 1480]], $read['half']['lines'], 'un total de 479,50 € s\'arrondit à 480 €, compté en centimes');
		$this->assertEquals(480, $read['half']['total'], 'et le total que lisent le panneau et les fiches est le même');

		$panels = $read['panels'];
		unset($read['panels']);

		$this->assertEquals([0, 480, 480], $panels['half']['shown'], 'le panneau d\'un total de 479,50 € écrit 480 €, comme la carte');
		$this->assertEquals(480, $panels['half']['card'], 'dont les lignes font 480 €');
		$this->assertEquals([33988, -52869, -18881], $panels['rounded']['shown'], 'quand leurs arrondis séparés divergent, le résultat d\'avant, le dernier jour et le résultat de l\'exercice se refont à l\'euro');
		$this->assertEquals(-52869, $panels['rounded']['card'], 'et la carte fait le total du panneau');
		$this->assertEquals([480, -52869], [$panels['half']['short'], $panels['rounded']['short']], 'la ligne de total de la forme courte écrit le chiffre de la note du dernier jour, toutes ses lignes atteintes (mutant : cumul des effets au centime)');

		foreach(['small', 'one', 'grouped', 'none', 'float', 'spread', 'half'] as $name) {
			$this->assertTrue($read[$name]['short'], $name.' : le total de la forme courte refait celui du dernier jour à l\'euro');
		}

		foreach($panels as $name => $panel) {
			$this->assertEquals($panel['shown'][2], $panel['shown'][0] + $panel['shown'][1], $name.' : le résultat d\'avant et le dernier jour font le résultat de l\'exercice');
			$this->assertTrue($panel['close'], $name.' : le résultat d\'avant reste à moins d\'un euro de sa valeur');
		}

		foreach($read as $name => $case) {
			$this->assertTrue($case['sum'], $name.' : la somme des lignes refait le total à l\'euro');
			$this->assertTrue($case['close'], $name.' : aucune ligne ni classe regroupée à plus d\'un euro de sa valeur');
			$this->assertTrue($case['reversed'], $name.' : l\'ordre des classes dans la charge ne change pas les montants');
			$this->assertEquals($case['total'], array_sum(array_column($case['lines'], 1)), $name.' : la carte fait le total du panneau');
		}

		$this->assertTrue($read['grouped']['membersSum'], 'les classes regroupées refont la ligne des autres écritures');
		$this->assertTrue($read['spread']['membersSum'], 'même quand la ligne s\'écarte de l\'arrondi de sa somme');

	}

	/**
	 * Un exercice qui finit en avril se clôt le 30 avril : son dernier jour est celui-là, et la page en dit la date.
	 */
	public function testFinancialYearEndingInAprilClosesOnItsLastDay(): void {

		$this->createMovements();

		$eFinancialYear = $this->eFinancialYearClosed();
		$eFinancialYear['startDate'] = '2025-05-01';
		$eFinancialYear['endDate'] = '2026-04-30';

		$payload = TownLib::getPayload($this->eStructure, $eFinancialYear);

		// `getTexts()` est protégée : la page ne la lit que par `get()`, qui demande une paire cuite
		$ui = new class extends TownUi {
			public function readTexts(\structure\Structure $eStructure, array $payload): array {
				return $this->getTexts($eStructure, $payload, new \Collection());
			}
		};

		$texts = $ui->readTexts(\structure\StructureLib::getById($this->eStructure['id']), $payload);
		$lastDay = array_column($payload['result']['lastDay'], NULL, 'class');

		$this->assertEquals(['date' => '2026-04-30'], $payload['closing'], 'la clôture est à la fin de l\'exercice');
		$this->assertEquals(1500.00, $lastDay['64']['debit'], 'la paie du 30 avril est du dernier jour');
		$this->assertFalse(array_key_exists('70', $lastDay), 'la vente du 31 décembre n\'en est pas');
		$this->assertEquals(\util\DateUi::textual('2026-04-30', \util\DateUi::DAY_MONTH), $texts['head']['closing'], 'l\'en-tête dit la date de la clôture');

		// Chaque texte que la scène complète garde les places qu'elle remplace : sans argument, `s()` traduit `{value}` en « value »
		$places = [
			'la saison' => [$texts['head']['season'], ['{value}']],
			'le plus bas de la trésorerie' => [$texts['treasury']['lowestOn'], ['{value}']],
			'la dette des associés' => [$texts['associates']['owed'], ['{value}']],
			'la créance des associés' => [$texts['associates']['owing'], ['{value}']],
			'la trésorerie du dernier jour' => [$texts['result']['lastDayCard']['opening'], ['{value}']],
			'le résultat d\'avant clôture' => [$texts['result']['lastDayCard']['before'], ['{value}']],
			'l\'effet de la clôture' => [$texts['result']['lastDayCard']['note'], ['{value}', '{income}', '{expense}']],
		];

		foreach($places as $label => [$text, $holes]) {
			$this->assertEquals($holes, array_values(array_filter($holes, fn(string $hole) => str_contains($text, $hole))), $label.' garde les places que la scène remplit');
		}

	}

	private function node(string $script): array {

		return \scene\NodeTest::run($this, $script, 'ce test éprouve la clôture');

	}

}
?>
