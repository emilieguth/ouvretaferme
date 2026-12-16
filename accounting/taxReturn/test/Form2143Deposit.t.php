<?php
namespace taxReturn;

/**
 * Le dépôt de la 2143 (lot 2143, B5) : sa photo se relit sans rien changer, la carte « Vos écritures ont changé »
 * compare ses cases, les lignes du 2152 et les parts du cadre C au calcul du jour, et ses cessions déposées se lisent
 * comme celles de la 2139.
 *
 * Tout s'écrit dans la transaction d'AccountingTest, sur l'exercice 2026 de F5 passé au réel normal, comme
 * `ControlTest::testDeclarationParts()`. Les photos sont posées par le test plutôt que calculées par le geste : le décor
 * ne choisit ni les cessions ni les parts d'un exercice.
 *
 * Lancement : dev/test package=taxReturn file=Form2143Deposit
 */
class Form2143DepositTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	private \financialYear\FinancialYear $eFinancialYear;

	/**
	 * Un dépôt porte son auteur, et le CLI n'a personne de connecté. Le régime fait la 2143.
	 */
	public function setUp(): void {

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getAdministrator());

		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYear['taxSystem'] = \financialYear\FinancialYear::BA_REEL_NORMAL;
		$eFinancialYear['incomeTax'] = \financialYear\FinancialYear::IR;

		// build() ne s'applique pas à un décor qui pose le régime sans formulaire
		\financialYear\FinancialYear::model()->update($eFinancialYear, $eFinancialYear->extracts(['taxSystem', 'incomeTax']));

		$this->eFinancialYear = $eFinancialYear;

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

	}

	/** La photo d'une 2143 se dépose sous son formulaire, et relue elle ne diffère du calcul du jour par rien. */
	public function testPhoto(): void {

		$eFinancialYear = $this->eFinancialYear;

		$this->assertEquals(TaxReturnLib::FORM_2143, TaxReturnLib::getForm($eFinancialYear), 'F5 passé au réel normal dépose une 2143');

		$eDeposit = $this->insertDeposit($eFinancialYear, DepositLib::getPhoto($this->getStructure(), $eFinancialYear, TaxReturnLib::FORM_2143));

		$read = DepositLib::getFromPhoto(DepositLib::getByIdForFinancialYear($eDeposit['id'], $eFinancialYear));

		$this->assertEquals(TaxReturnLib::NO_CHANGES, TaxReturnLib::getChanges2143($read['taxReturnData'], $this->getData($eFinancialYear)), 'relue, la photo ne diffère du jour par rien');

	}

	/** Une 2143 au format 3 ne minorait pas le plafond de l'article 73 A : relue, elle porte le plafond qu'elle disait, sans alerte de minoration. */
	public function testPhotoCowsUnreduced(): void {

		$photo = DepositLib::getPhoto($this->getStructure(), $this->eFinancialYear, TaxReturnLib::FORM_2143);

		$gap = ['dotation' => 16000, 'ceiling' => 15000];
		unset($photo['taxReturnData']['gaps']['cowsReduction']);
		$photo['taxReturnData']['gaps']['cowsCeiling'] = $gap;
		$photo['taxReturnData']['controls'][] = ['code' => 'cowsCeiling', 'level' => ControlLib::ALERT, 'case' => Form2143_2026Lib::PROVISIONS[ProvisionLib::COWS][1], 'key' => NULL, 'associate' => new Associate(), 'amount' => 1000, 'gap' => $gap];

		$taxReturnData = DepositLib::getFromPhoto(new Deposit([
			'form' => TaxReturnLib::FORM_2143,
			'photo' => ['version' => 3] + DepositLib::encodePhoto($photo, TaxReturnLib::FORM_2143),
		]))['taxReturnData'];

		$unreduced = ['dotation' => 16000, 'ceiling' => 15000, 'reducedCeiling' => 15000, 'reduction' => 0, 'year' => NULL];
		$controls = array_values(array_filter($taxReturnData['controls'], fn(array $control) => $control['code'] === 'cowsCeiling'));

		$this->assertEquals([], $taxReturnData['gaps']['cowsReduction'], 'aucune minoration n\'était relevée');
		$this->assertEquals($unreduced, $taxReturnData['gaps']['cowsCeiling']);
		$this->assertEquals([$unreduced], array_map(fn(array $control) => $control['gap'], $controls), 'son contrôle non plus');

	}

	/** Comparée à elle-même, une 2143 n'a rien changé ; une case de la 2151, une cession, la ligne 15, une part et un montant du 2143-SD qui bougent se disent chacun. */
	public function testChanges(): void {

		$eFinancialYear = $this->eFinancialYear;

		$deposited = $this->getData($eFinancialYear);

		$this->assertEquals(TaxReturnLib::NO_CHANGES, TaxReturnLib::getChanges2143($deposited, $deposited), 'rien n\'a changé');

		$deposited['disposals']['disposals'] = [$this->getDisposalRow(101, 5000, 1200)];
		$deposited['shares']['associates'] = [1 => ['F-result' => ['value' => 3000]]];
		$deposited['cAssociate'] = new \Collection([1 => new Associate(['id' => 1, 'type' => Associate::NATURAL, 'firstNames' => 'Anatole', 'lastName' => 'Recette', 'usageName' => NULL])]);

		$today = $deposited;
		$today['result']['cases']['WB']['value'] = (int)$deposited['result']['cases']['WB']['value'] + 250;
		$today['disposals']['disposals'] = [$this->getDisposalRow(101, 5000, 1500)];
		$today['disposals']['lines'][Form2143_2026Lib::DISPOSAL_LINE_DEFERRED]['short'] = (int)$deposited['disposals']['lines'][Form2143_2026Lib::DISPOSAL_LINE_DEFERRED]['short'] + 400;
		$today['shares']['associates'] = [1 => ['F-result' => ['value' => 2800]]];

		$changes = TaxReturnLib::getChanges2143($deposited, $today);

		$this->assertEquals(['2143-WB' => ['deposited' => (int)$deposited['result']['cases']['WB']['value'], 'today' => (int)$deposited['result']['cases']['WB']['value'] + 250]], $changes['cases'], 'WB, sous le code de sa saisie');
		$this->assertEquals([10 => ['deposited' => 1200, 'today' => 1500], 12 => ['deposited' => 1200, 'today' => 1500]], $changes['disposals']['asset-101']['cases'], 'la cession, sous ses colonnes de l\'imprimé, sans le prix qui n\'a pas bougé');
		$this->assertEquals([11 => ['deposited' => (int)$deposited['disposals']['lines'][15]['short'], 'today' => (int)$deposited['disposals']['lines'][15]['short'] + 400]], $changes['disposals']['line-15']['cases'], 'la ligne 15, en court terme');
		$this->assertEquals(['F-result'], array_keys($changes['shares']['1']['cases']), 'la part de l\'associé');

		$today = $deposited;
		$today['declaration']['cases'][Form2143_2026Lib::DECLARATION_DEP]['value'] = (int)$deposited['declaration']['cases'][Form2143_2026Lib::DECLARATION_DEP]['value'] + 700;

		$this->assertEquals([Form2143_2026Lib::DECLARATION_DEP], array_keys(TaxReturnLib::getChanges2143($deposited, $today)['cases']), 'un montant du 2143-SD, sous son code');

	}

	/** Une 2143 déposée ne compte que les cessions de fiche qu'elle porte avec un montant au 2152. */
	public function testDepositedAssets(): void {

		$eFinancialYear = $this->eFinancialYear;

		$photo = DepositLib::getPhoto($this->getStructure(), $eFinancialYear, TaxReturnLib::FORM_2143);

		$empty = $this->getDisposalRow(103, 0, 0);
		$empty['cases'] = array_fill_keys(array_keys(Form2143_2026Lib::DISPOSAL_COLUMNS), NULL);

		$operation = $this->getDisposalRow(104, 1000, 1000);
		$operation['disposal'] = ['type' => 'operation', 'operation' => 104, 'asset' => NULL, 'description' => 'Vente sans fiche'];

		$photo['taxReturnData']['disposals']['disposals'] = [
			$this->getDisposalRow(101, 0, -800),
			$this->getDisposalRow(102, 800, 800),
			$empty,
			$operation,
		];

		$this->insertDeposit($eFinancialYear, $photo);

		$this->assertEquals([101, 102], DepositLib::getDepositedAssets($eFinancialYear), 'les fiches portées avec un montant, une moins-value comprise');

	}

	/** Chaque ligne de la carte a son libellé et son lieu : une case de la 2151 et une du 2143-SD, une cession, une ligne du 2152, la ligne 22 et une part. */
	public function testChangeLines(): void {

		$eFinancialYear = $this->eFinancialYear;

		$deposited = $this->getData($eFinancialYear);
		$deposited['cAssociate'] = new \Collection([1 => new Associate(['id' => 1, 'type' => Associate::NATURAL, 'firstNames' => 'Anatole', 'lastName' => 'Recette', 'usageName' => NULL])]);
		$deposited['shares']['associates'] = [1 => ['F-result' => ['value' => 3000]]];

		$today = $deposited;
		$today['result']['cases']['WB']['value'] = (int)$deposited['result']['cases']['WB']['value'] + 250;
		$today['disposals']['disposals'] = [$this->getDisposalRow(101, 5000, 1500)];
		$today['disposals']['lines'][Form2143_2026Lib::DISPOSAL_LINE_DEFERRED]['short'] = 400;
		$today['disposals']['net']['short'] = (int)$deposited['disposals']['net']['short'] + 400;
		$today['shares']['associates'] = [1 => ['F-result' => ['value' => 2800]]];
		$today['declaration']['cases'][Form2143_2026Lib::DECLARATION_DEP]['value'] = (int)$deposited['declaration']['cases'][Form2143_2026Lib::DECLARATION_DEP]['value'] + 700;

		$uiDeposit = new class extends DepositUi {
			public function getLines(array $changes): array {
				return $this->getChangeLines($changes, TaxReturnLib::FORM_2143);
			}
		};

		$lines = $uiDeposit->getLines(TaxReturnLib::getChanges2143($deposited, $today));

		$this->assertEquals(TRUE, count($lines) >= 7, 'les deux cases, les colonnes de la cession, la ligne 15, la ligne 22 et la part');

		foreach($lines as $line) {
			$this->assertEquals([TRUE, TRUE], [$line['label'] !== '', $line['where'] !== ''], 'une ligne a son libellé et son lieu : '.$line['where']);
		}

		$this->assertEquals(TRUE, in_array(s("2152, ligne {line}, colonne {column}", ['line' => 15, 'column' => 11]), array_column($lines, 'where'), TRUE), 'la ligne 15 se situe par son numéro et sa colonne');
		$this->assertEquals(TRUE, in_array(s("2152, ligne 22, colonne {column}", ['column' => 11]), array_column($lines, 'where'), TRUE), 'la ligne 22 aussi');

	}

	/** Les trois cases d'une ligne des ventes du 2146 se distinguent par leur colonne, sur la carte comme dans les contrôles. */
	public function testSalesLabels(): void {

		$codes = array_merge(array_keys(Form2143_2026Lib::SALES), array_merge(...array_values(Form2143_2026Lib::SALES)), Form2143_2026Lib::SALES_TOTAL);
		$labels = array_map(fn(string $code) => new Form2143ControlUi()->getCaseLabel($code, NULL), $codes);

		$this->assertEquals(count($codes), count(array_unique($labels)), 'un libellé par case');

	}

	/**
	 * Une ligne de la carte nomme sa case par son libellé et son lieu, et deux cases de la 2143 ne se confondent jamais
	 * sur les deux : une case d'un tableau à plusieurs colonnes se lit avec sa colonne. Seule une saisie et la case
	 * qu'elle remplit, la même cellule à l'écran, partagent les deux, et deux saisies sans code de lignes de même libellé.
	 */
	public function testCaseLabels(): void {

		$ui = new Form2143Ui();
		$uiControl = new Form2143ControlUi();
		$groups = [];

		foreach(array_keys(TaxReturnLib::getCaseValues2143($this->getData($this->eFinancialYear))) as $code) {
			$groups[$uiControl->getCaseLabel($code, NULL).' | '.$uiControl->getCaseWhere($code, NULL)][] = (string)$code;
		}

		$shared = array_values(array_filter($groups, fn(array $codes) => count($codes) > 1));
		sort($shared);

		$cells = array_map(fn(string $entry) => [$entry, substr($entry, strlen('2143-'))], array_merge(Form2143_2026Lib::FIXED_ASSETS_REVALUATIONS, Form2143_2026Lib::PROVISIONS_ENTRIES));
		$cells = array_merge($cells, [['2143-6A3', '6C'], ['2143-6D3', '6F'], ['2143-6G3', '6I']]);
		// Les virements des avances et acomptes, deux lignes de même libellé que le Cerfa ne code pas : leur lieu est le cadre
		$cells[] = ['2143-VMI', '2143-VNR'];

		foreach($cells as $key => $codes) {
			sort($codes);
			$cells[$key] = $codes;
		}

		sort($cells);

		$this->assertEquals($cells, $shared, 'seule une saisie partage le libellé et le lieu de sa case');

		// Le lieu porte le code de la case, et ne verrait pas une colonne retirée : le libellé seul se compare aussi
		$labels = [];

		foreach(array_keys(TaxReturnLib::getCaseValues2143($this->getData($this->eFinancialYear))) as $code) {
			$labels[$uiControl->getCaseLabel($code, NULL)][] = (string)$code;
		}

		$sharedLabels = [];

		foreach($labels as $codes) {

			$codesShown = array_values(array_filter($codes, fn(string $code) => in_array(substr($code, strlen('2143-')), $codes, TRUE) === FALSE));

			if(count($codesShown) > 1) {
				sort($codesShown);
				$sharedLabels[] = $codesShown;
			}

		}

		sort($sharedLabels);

		$expected = [
			// Une ligne que le Cerfa répète d'un cadre à l'autre : avances et acomptes incorporels et corporels
			['AF', 'BB'], ['AG', 'BC'], ['KG', 'LN'], ['KH', 'LO'], ['KI', 'LP'], ['MI', 'NR'], ['MJ', 'NS'], ['2143-VMI', '2143-VNR'],
			// Les créances et les dettes du 2150, à mêmes ligne et colonne
			['2143-6A3', '6C'], ['2143-6D3', '6F'], ['2143-6G3', '6I'], ['6L', 'VG'], ['6M', 'VH'], ['6N', 'VJ'], ['6Q', 'VM'],
			// Les totaux de dotations, au 2148 et au 2149
			['8B', 'TM'], ['QR', 'TS'], ['TV', 'UB'],
			// Les 2151, hors du périmètre des colonnes
			['2143-7D', '2143-7E'], ['2143-7F', '2143-7G', '2143-7H', '2143-7I', '2143-7J', '2143-7K'], ['2143-7L', '2143-7M'],
			['2143-7N', '2143-7O', '2143-7P', '2143-7Q'], ['2143-7R', '2143-7S', '2143-7T', '2143-7U', '2143-7V', '2143-7W', '2143-7X', '2143-7Y'],
			['2143-XL', '2143-XM'], ['2143-XQ', '2143-XR'], ['2143-ZJ', '2143-ZT'],
		];

		foreach($expected as $key => $codes) {
			sort($codes);
			$expected[$key] = $codes;
		}

		sort($expected);
		$this->assertEquals($expected, $sharedLabels, 'les cases à libellé partagé sont celles qu\'aucune colonne ne sépare');

		// Une colonne retirée laisse la case sous le libellé nu de sa ligne, que ses voisines de ligne ne partagent pas
		$lines = [];

		foreach(array_keys(TaxReturnLib::getCaseValues2143($this->getData($this->eFinancialYear))) as $code) {
			$lines[$ui->getLineLabel((string)$code)][] = (string)$code;
		}

		$codesBare = [];

		foreach($lines as $codes) {

			if(count($codes) > 1) {
				$codesBare = array_merge($codesBare, array_filter($codes, fn(string $code) => $uiControl->getCaseLabel($code, NULL) === $ui->getLineLabel($code)));
			}

		}

		sort($codesBare);

		$expectedBare = [
			// Le passif n'a qu'une colonne, et le 2150 reprend ces lignes avec les siennes
			'DW', 'DX', 'DY',
			// Les 2151, hors du périmètre des colonnes
			'2143-7D', '2143-7E', '2143-7F', '2143-7G', '2143-7H', '2143-7I', '2143-7J', '2143-7K', '2143-7L', '2143-7M', '2143-7N',
			'2143-7O', '2143-7P', '2143-7Q', '2143-7R', '2143-7S', '2143-7T', '2143-7U', '2143-7V', '2143-7W', '2143-7X', '2143-7Y',
			'2143-WP', '2143-XA', '2143-XL', '2143-XM', '2143-XQ', '2143-XR', '2143-ZJ', '2143-ZT',
		];
		sort($expectedBare);

		$this->assertEquals($expectedBare, $codesBare, 'une case qui partage sa ligne avec d\'autres porte sa colonne');

	}

	/**
	 * Le lieu d'une case nomme une case du Cerfa ou un cadre, jamais le code sous lequel une saisie se range : une part à
	 * plus d'un an d'une créance immobilisée se situe par la case de sa cellule, une saisie que le Cerfa ne code pas par
	 * son cadre.
	 */
	public function testCaseWhere(): void {

		$uiControl = new Form2143ControlUi();
		$codes = array_unique(array_merge(array_map(strval(...), array_keys(TaxReturnLib::getCaseValues2143($this->getData($this->eFinancialYear)))), Form2143_2026Lib::TO_FILL));

		// Le 2143-SD est un feuillet, pas une saisie
		$prefixed = array_values(array_filter($codes, fn(string $code) => preg_match('/2143-(?!SD\b)/', $uiControl->getCaseWhere($code, NULL)) === 1));

		$this->assertEquals([], $prefixed, 'aucun lieu ne porte le préfixe d\'une saisie');

		$this->assertEquals(
			[s("2150, case {value}", '6C'), s("2150, case {value}", '6F'), s("2150, case {value}", '6I')],
			array_map(fn(string $code) => $uiControl->getCaseWhere($code, NULL), ['2143-6A3', '2143-6D3', '2143-6G3']),
			'la part à plus d\'un an d\'une créance immobilisée se situe par la case de sa cellule'
		);

		$uncoded = array_merge(
			array_diff(Form2143_2026Lib::RECEIVABLES_ENTRIES, ['2143-6A3', '2143-6D3', '2143-6G3']),
			Form2143_2026Lib::DEBTS_ENTRIES,
			Form2143_2026Lib::FIXED_ASSETS_TRANSFERS,
			Form2143_2026Lib::TEXTS
		);

		$named = array_values(array_filter($uncoded, fn(string $code) => str_contains($uiControl->getCaseWhere($code, NULL), s("case"))));

		$this->assertEquals([], $named, 'une saisie que le Cerfa ne code pas ne se situe par aucune case');

	}

	/**
	 * Une cession de fiche au 2152, classée, à plus-value à long terme.
	 */
	private function getDisposalRow(int $asset, int $price, int $result): array {

		return [
			'disposal' => ['type' => 'asset', 'asset' => $asset, 'accountLabel' => '21540000', 'description' => 'Matériel '.$asset],
			'cases' => [
				'gross' => 5000,
				'amortization' => 5000,
				'residual' => 0,
				'price' => $price,
				'result' => $result,
				'short' => NULL,
				'long' => $result,
			],
		];

	}

	private function insertDeposit(\financialYear\FinancialYear $eFinancialYear, array $photo): Deposit {

		$eDeposit = new Deposit([
			'financialYear' => $eFinancialYear,
			'depositedOn' => \Clock::date(),
			'withdrawnAt' => NULL,
			'photo' => DepositLib::encodePhoto($photo, TaxReturnLib::FORM_2143),
		]);

		// Hors Lib et hors build() : DepositLib::create() calcule lui-même la photo et refuse une liasse qui porte un
		// contrôle bloquant, quand le test pose la photo dont il éprouve la lecture
		Deposit::model()->insert($eDeposit);

		return $eDeposit;

	}

	private function getData(\financialYear\FinancialYear $eFinancialYear): array {

		$eStructure = $this->getStructure();

		return TaxReturnLib::getData2143(
			$eStructure,
			$eFinancialYear,
			\structure\ConfigurationLib::getHasVatByDate($eStructure, $eFinancialYear['startDate']),
			TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear))
		);

	}

	/**
	 * L'identité de la liasse lit le nom et le SIRET de la structure.
	 */
	private function getStructure(): \structure\Structure {

		return \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($this->eStructure['id'])
			->get();

	}

	private function getAdministrator(): \user\User {

		return \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
			->where('m1.structure', $this->eStructure['id'])
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get()['user'];

	}

}
?>
