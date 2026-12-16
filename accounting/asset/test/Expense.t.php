<?php
namespace asset;

/**
 * Les frais imputés à un bien (lot frais-immo, F-01 à F-12) : ce qu'une ligne de charge peut recevoir, le
 * plafond de la ligne, le sens d'un avoir, et ce que les suppressions emportent.
 *
 * Lancement : dev/test package=asset file=Expense
 */
class ExpenseTest extends AssetFixtureTest {

	private function eFinancialYear(): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

	}

	private function connect(): void {

		\user\ConnectionLib::setOnline($this->getUser());
		\structure\Structure::getConnected()['eFinancialYear'] = $this->eFinancialYear();

	}

	/**
	 * Une ligne d'écriture posée sans build() : le décor veut exactement ce compte, ce sens et ce montant,
	 * y compris une ligne de 0 € que la saisie refuserait, et aucune contrepartie, qu'un frais ne lit pas.
	 */
	private function createOperation(string $accountClass, float $amount, string $type = \journal\Operation::DEBIT, ?string $date = NULL, ?string $hash = NULL): \journal\Operation {

		$eFinancialYear = $this->eFinancialYear();
		$date ??= $eFinancialYear['startDate'];
		$hash ??= \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		$e = new \journal\Operation([
			'accountNumber' => $accountClass,
			'accountLabel' => \account\AccountLabelLib::pad($accountClass),
			'date' => $date,
			'paymentDate' => $date,
			'description' => 'TEST frais '.$accountClass,
			'amount' => $amount,
			'type' => $type,
			'financialYear' => $eFinancialYear,
			'hash' => $hash,
			'journalCode' => \journal\JournalCodeLib::getByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
		]);

		$e['occurredAt'] ??= $e['date'];
		\journal\Operation::model()->insert($e);

		return $e;

	}

	/** L'imputation d'une ligne telle que le panneau la poste. Rend le nom des refus. */
	private function impute(Asset $eAsset, \journal\Operation $eOperation, float $amount): array {

		return array_column($this->imputeSeveral($eAsset, [$eOperation['id'] => $amount]), 1);

	}

	/**
	 * Le POST du panneau, `operation[]` et `amount[<ligne>]`, joué comme `asset/expense:doCreateCollection`.
	 * Rend les refus entiers, leur wrapper compris, qui dit sous quelle ligne chacun s'affiche.
	 *
	 * @param array<int, float> $amounts le montant imputé, par identifiant de ligne
	 */
	private function imputeSeveral(Asset $eAsset, array $amounts): array {

		$this->connect();

		$fw = new \FailWatch();

		$cExpense = ExpenseLib::buildCollection($eAsset, array_keys($amounts), array_map(fn(float $amount) => (string)$amount, $amounts));

		if($fw->ok()) {
			ExpenseLib::createCollection($cExpense);
		}

		return $fw->get();

	}

	/** La modification du montant, comme le champ rapide de l'onglet. */
	private function changeAmount(\journal\Operation $eOperation, Asset $eAsset, float $amount): array {

		$this->connect();

		$eExpense = Expense::model()
			->select(Expense::getSelection())
			->whereAsset($eAsset)
			->whereOperation($eOperation)
			->get();

		$fw = new \FailWatch();

		$eExpense->build(ExpenseLib::getPropertiesUpdate(), ['amount' => (string)$amount]);

		if($fw->ok()) {
			ExpenseLib::update($eExpense, ['amount']);
		}

		return array_column($fw->get(), 1);

	}

	private function getAmount(\journal\Operation $eOperation, Asset $eAsset): ?float {

		$eExpense = Expense::model()
			->select('amount')
			->whereAsset($eAsset)
			->whereOperation($eOperation)
			->get();

		return $eExpense->empty() ? NULL : $eExpense['amount'];

	}

	/**
	 * La correction d'un groupe, jouée comme `journal/operation:doUpdate` : le formulaire reposte chaque ligne
	 * avec son identifiant, `$lines` ne disant que ce qui change. Rend le nom des refus.
	 *
	 * @param array<int, array> $lines les lignes postées, chacune avec son écriture sous `operation`
	 */
	private function updateGroup(array $lines, array $input = []): array {

		$this->connect();

		$_POST['journalCode'] = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'];

		foreach($lines as $index => $line) {

			$eOperation = \journal\OperationLib::getById($line['operation']['id']);

			$input['hash'] ??= $eOperation['hash'];
			$input['financialYear'] = $eOperation['financialYear']['id'];
			$input['id'][$index] ??= $eOperation['id'];
			$input['date'][$index] = $line['date'] ?? $eOperation['date'];
			$input['accountNumber'][$index] = $line['accountNumber'] ?? $eOperation['accountNumber'];
			$input['accountLabel'][$index] = $line['accountLabel'] ?? $eOperation['accountLabel'];
			$input['description'][$index] = $eOperation['description'];
			$input['type'][$index] = $line['type'] ?? $eOperation['type'];
			$input['amount'][$index] = $line['amount'] ?? $eOperation['amount'];

		}

		$fw = new \FailWatch();

		try {
			\journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), $input, 'update');
		} catch(\FailAction) {
		}

		return array_column($fw->get(), 1);

	}

	public function testSharedLineCeiling(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eAssetTractor = self::asset($eFinancialYear, ['description' => 'TEST tracteur']);
		$eAssetTrailer = self::asset($eFinancialYear, ['description' => 'TEST remorque']);

		$eOperation = $this->createOperation('6155', 240.0);

		$this->assertEquals([], $this->impute($eAssetTrailer, $eOperation, 80.0), 'une part de la ligne s\'impute');
		$this->assertEquals(['Expense::amount.ceiling'], $this->impute($eAssetTractor, $eOperation, 240.0), 'la ligne entière ne passe plus : 80 € sont déjà imputés (FI-07)');
		$this->assertEquals(NULL, $this->getAmount($eOperation, $eAssetTractor), 'et rien n\'est écrit');
		$this->assertEquals([], $this->impute($eAssetTractor, $eOperation, 160.0), 'le reste passe');

		$this->assertEquals(['Expense::amount.ceiling'], $this->changeAmount($eOperation, $eAssetTractor, 170.0), 'un montant porté au-dessus du reste est refusé');
		$this->assertEquals([], $this->changeAmount($eOperation, $eAssetTractor, 150.0), 'un montant baissé passe');
		$this->assertEquals([], $this->changeAmount($eOperation, $eAssetTractor, 160.0), 'et remonte jusqu\'au reste, sans se compter contre lui-même');
		$this->assertEquals(160.0, $this->getAmount($eOperation, $eAssetTractor), 'le montant modifié est écrit');

		$eOperationRoom = $this->createOperation('6155', 100.0);
		$this->impute($eAssetTrailer, $eOperationRoom, 50.0);

		$this->assertEquals(['Expense::operation.duplicate'], $this->impute($eAssetTrailer, $eOperationRoom, 10.0), 'une ligne et un bien ne font qu\'un frais, même avec du reste (FI-17)');

	}

	/** Le panneau écrit toutes ses lignes ou aucune, et chaque refus s'affiche sous la ligne qui le cause. */
	public function testPanelAllOrNothing(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eAsset = self::asset($eFinancialYear);

		$eOperationFuel = $this->createOperation('60614', 104.3);
		$eOperationTyres = $this->createOperation('6155', 240.0);

		$this->impute(self::asset($eFinancialYear), $eOperationTyres, 80.0);

		$fails = $this->imputeSeveral($eAsset, [$eOperationFuel['id'] => 104.3, $eOperationTyres['id'] => 240.0]);

		$this->assertEquals([['Expense::amount.ceiling', 'amount['.$eOperationTyres['id'].']']], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fails), 'le plafond se lit sous la ligne qui le dépasse');
		$this->assertEquals(NULL, $this->getAmount($eOperationFuel, $eAsset), 'et la ligne qui passait n\'est pas écrite seule');

		$this->assertEquals([], $this->imputeSeveral($eAsset, [$eOperationFuel['id'] => 104.3, $eOperationTyres['id'] => 160.0]), 'les deux passent ensemble');
		$this->assertEquals([104.3, 160.0], [$this->getAmount($eOperationFuel, $eAsset), $this->getAmount($eOperationTyres, $eAsset)], 'et sont écrites');

		$fails = $this->imputeSeveral($eAsset, [$eOperationFuel['id'] => 1.0]);
		$this->assertEquals([['Expense::operation.duplicate', 'operation['.$eOperationFuel['id'].']']], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fails), 'une ligne déjà imputée au bien se refuse sous son nom');

		$this->assertEquals(['Expense::operation.empty'], array_column($this->imputeSeveral($eAsset, []), 1), 'un panneau sans ligne choisie se refuse');

	}

	/**
	 * Les lignes que le panneau propose. La recherche se fait par montant et par date : l'index plein texte
	 * d'InnoDB ne voit une ligne qu'une fois sa transaction validée, et le test n'en valide aucune.
	 */
	public function testOperationsForQuery(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eAsset = self::asset($eFinancialYear);

		$eOperationFuel = $this->createOperation('60614', 1234.56);
		$eOperationShared = $this->createOperation('6155', 1234.56);
		$eOperationDepreciation = $this->createOperation('68112', 1234.56);
		$eOperationImputed = $this->createOperation('6155', 1234.56);
		$eOperationCovered = $this->createOperation('6155', 1234.56);
		$eOperationCoveredCredit = $this->createOperation('6155', 1234.56, \journal\Operation::CREDIT);

		$eOperationAdd = $this->createOperation('6155', 1234.56);
		AssetLib::attach(new \journal\OperationAsset([
			'operation' => $eOperationAdd,
			'asset' => self::asset($eFinancialYear),
			'amount' => 1234.56,
			'mode' => \journal\OperationAsset::ADD,
		]));

		$eAssetOther = self::asset($eFinancialYear, ['description' => 'TEST remorque']);
		$this->impute($eAssetOther, $eOperationShared, 34.56);
		$this->impute($eAsset, $eOperationImputed, 1234.56);
		$this->impute($eAssetOther, $eOperationCovered, 1234.56);
		$this->impute($eAssetOther, $eOperationCoveredCredit, -1234.56);

		$this->connect();

		$cOperation = ExpenseLib::getOperationsForQuery($eAsset, '1234,56');

		$this->assertTrue($cOperation->offsetExists($eOperationFuel['id']), 'une ligne de charge se trouve par son montant');
		$this->assertTrue($cOperation->offsetExists($eOperationShared['id']), 'une ligne imputée à un autre bien reste proposée');
		$this->assertEquals([34.56], $cOperation[$eOperationShared['id']]['cExpense']->getColumn('amount'), 'avec ce qu\'elle porte ailleurs');
		$this->assertEquals(1200.0, $cOperation[$eOperationShared['id']]['expenseRemaining'], 'et le reste à imputer, que le champ propose');
		$this->assertFalse($cOperation->offsetExists($eOperationImputed['id']), 'une ligne déjà imputée à ce bien ne l\'est plus (FI-17)');
		$this->assertFalse($cOperation->offsetExists($eOperationCovered['id']), 'ni une ligne que ses frais couvrent en entier (FI-33)');
		$this->assertFalse($cOperation->offsetExists($eOperationCoveredCredit['id']), 'avoir compris');
		$this->assertFalse($cOperation->offsetExists($eOperationDepreciation['id']), 'une dotation n\'est pas proposée (F-01)');
		$this->assertFalse($cOperation->offsetExists($eOperationAdd['id']), 'ni une dépense complémentaire (FI-28)');

		$cOperationExcluded = ExpenseLib::getOperationsForQuery($eAsset, '1234,56', [$eOperationFuel['id']]);
		$this->assertFalse($cOperationExcluded->offsetExists($eOperationFuel['id']), 'une ligne déjà choisie dans le panneau n\'est plus proposée');
		$this->assertTrue($cOperationExcluded->offsetExists($eOperationShared['id']), 'les autres le restent');

		$date = \util\DateUi::numeric($eOperationFuel['date']);
		$this->assertTrue(ExpenseLib::getOperationsForQuery($eAsset, $date)->find(fn($e) => $e['date'] !== $eOperationFuel['date'])->empty(), 'une date ne rend que les lignes de ce jour');

		Asset::model()->update($eAsset, ['endedDate' => date('Y-m-d', strtotime($eOperationFuel['date'].' - 1 day')), 'status' => Asset::SOLD]);

		$this->assertTrue(ExpenseLib::getOperationsForQuery(AssetLib::getById($eAsset['id']), '1234,56')->empty(), 'un bien sorti ne se voit rien proposer de postérieur (FI-12)');

	}

	/** L'onglet Frais : un exercice, ses comptes, et chaque frais avec ce que sa ligne porte ailleurs. */
	public function testByAsset(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eAsset = self::asset($eFinancialYear);
		$eAssetOther = self::asset($eFinancialYear);

		$eOperationTyres = $this->createOperation('6155', 240.0);

		$this->impute($eAsset, $this->createOperation('60614', 104.3), 104.3);
		$this->impute($eAsset, $this->createOperation('60614', 88.6), 88.6);
		$this->impute($eAsset, $eOperationTyres, 160.0);
		$this->impute($eAssetOther, $eOperationTyres, 80.0);

		$exercises = ExpenseLib::getByAsset($eAsset);

		$this->assertEquals(1, count($exercises), 'un seul exercice');
		$this->assertEquals(352.9, $exercises[0]['total'], 'son total');
		$this->assertEquals(['60614000', '61550000'], array_column($exercises[0]['accounts'], 'accountLabel'), 'les comptes, dans l\'ordre du plan');
		$this->assertEquals([192.9, 160.0], array_column($exercises[0]['accounts'], 'total'), 'chacun avec son total');
		$this->assertEquals([80.0], $exercises[0]['accounts'][1]['cExpense']->first()['cExpenseOther']->getColumn('amount'), 'la ligne partagée dit ce qu\'elle porte ailleurs');

	}

	public function testSign(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = self::asset($this->eFinancialYear());

		$eOperationDebit = $this->createOperation('6155', 100.0);

		$this->assertEquals(['Expense::amount.sign'], $this->impute($eAsset, $eOperationDebit, -10.0), 'un montant négatif sur une dépense est refusé (FI-08)');
		$this->assertEquals(['Expense::amount.sign'], $this->impute($eAsset, $eOperationDebit, 0.0), 'un montant nul aussi');

		$eOperationCredit = $this->createOperation('6155', 96.5, \journal\Operation::CREDIT);

		$this->assertEquals(['Expense::amount.sign'], $this->impute($eAsset, $eOperationCredit, 96.5), 'un avoir ne s\'impute pas en positif');
		$this->assertEquals([], $this->impute($eAsset, $eOperationCredit, -96.5), 'il s\'impute en négatif et fait baisser le coût (FI-06)');
		$this->assertEquals(['Expense::amount.ceiling'], $this->impute(self::asset($this->eFinancialYear()), $eOperationCredit, -1.0), 'et son plafond se lit en valeur absolue');

	}

	public function testEligibleOperations(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = self::asset($this->eFinancialYear());

		$this->assertEquals([], $this->impute($eAsset, $this->createOperation('60614', 50.0), 50.0), 'le carburant s\'impute');
		$this->assertEquals(['Expense::operation.eligible'], $this->impute($eAsset, $this->createOperation('68112', 50.0), 50.0), 'une dotation non : la fiche la montre déjà (F-01)');
		$this->assertEquals(['Expense::operation.eligible'], $this->impute($eAsset, $this->createOperation('695', 50.0), 50.0), 'l\'impôt sur les bénéfices non plus');
		$this->assertEquals(['Expense::operation.eligible'], $this->impute($eAsset, $this->createOperation('2154', 50.0), 50.0), 'ni une ligne de classe 2 (FI-16)');
		$this->assertEquals(['Expense::operation.eligible'], $this->impute($eAsset, $this->createOperation('6155', 0.0), 0.0), 'ni une ligne de 0 € (FI-05)');

		// Une ligne qui augmente la valeur d'une fiche ne peut pas aussi en être un coût (FI-28)
		$eOperationAdd = $this->createOperation('6155', 300.0);
		AssetLib::attach(new \journal\OperationAsset([
			'operation' => $eOperationAdd,
			'asset' => self::asset($this->eFinancialYear()),
			'amount' => 300.0,
			'mode' => \journal\OperationAsset::ADD,
		]));

		$this->assertEquals(['Expense::operation.eligible'], $this->impute($eAsset, $eOperationAdd, 300.0), 'une dépense complémentaire n\'est pas un frais');

		$eFinancialYear = new \financialYear\FinancialYear(['id' => $this->eFinancialYear()['id'], 'accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS]);
		$this->assertFalse(new \journal\Operation(['accountLabel' => '61550000'])->acceptExpenseSelection($eFinancialYear), 'le livre des recettes ne porte aucun frais (F-12)');

	}

	public function testEligibleAssets(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		$eAssetGrant = self::asset($eFinancialYear, ['accountNumber' => '131', 'accountLabel' => '13100000', 'economicMode' => Asset::WITHOUT, 'fiscalMode' => Asset::WITHOUT]);
		$this->assertEquals(['Expense::asset.eligible'], $this->impute($eAssetGrant, $this->createOperation('6155', 50.0), 50.0), 'une subvention ne reçoit pas de frais (F-07)');

		$eAsset = self::asset($eFinancialYear);
		$eOperationAfter = $this->createOperation('6155', 50.0, date: $eFinancialYear['endDate']);

		// La sortie se pose sans le panneau de cession, dont les écritures n'ont pas leur place ici : seule la date compte
		Asset::model()->update($eAsset, ['endedDate' => date('Y-m-d', strtotime($eFinancialYear['endDate'].' - 1 day')), 'status' => Asset::SOLD]);

		$this->assertEquals(['Expense::operation.date'], $this->impute($eAsset, $eOperationAfter, 50.0), 'un bien sorti ne reçoit pas une écriture postérieure (FI-12)');
		$this->assertEquals([], $this->impute($eAsset, $this->createOperation('6155', 50.0), 50.0), 'il reçoit une écriture antérieure (F-07)');

	}

	public function testDeletions(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eAsset = self::asset($eFinancialYear);
		$eAssetOther = self::asset($eFinancialYear);

		$eOperation = $this->createOperation('6155', 100.0);
		$this->impute($eAsset, $eOperation, 60.0);
		$this->impute($eAssetOther, $eOperation, 40.0);

		AssetLib::delete(AssetLib::getById($eAsset['id']));

		$this->assertEquals(NULL, $this->getAmount($eOperation, $eAsset), 'un bien supprimé emporte ses frais (FI-21)');
		$this->assertEquals(40.0, $this->getAmount($eOperation, $eAssetOther), 'pas ceux des autres biens');
		$this->assertTrue(\journal\Operation::model()->whereId($eOperation)->exists(), 'et l\'écriture reste');

		ExpenseLib::deleteByOperations(new \Collection([$eOperation]));

		$this->assertEquals(NULL, $this->getAmount($eOperation, $eAssetOther), 'une écriture supprimée emporte ses frais (FI-20)');

	}

	public function testWholeExpenseFollowsLine(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = self::asset($this->eFinancialYear());
		$eOperation = $this->createOperation('6155', 100.0);
		$this->impute($eAsset, $eOperation, 100.0);

		$this->assertEquals([], $this->updateGroup([['operation' => $eOperation, 'amount' => 120.0]]), 'la ligne entière se corrige');
		$this->assertEquals(120.0, $this->getAmount($eOperation, $eAsset), 'et son frais la suit (F-04, FI-10)');

		$this->assertEquals([], $this->updateGroup([['operation' => $eOperation, 'amount' => 40.0, 'type' => \journal\Operation::CREDIT]]), 'elle devient un avoir');
		$this->assertEquals(-40.0, $this->getAmount($eOperation, $eAsset), 'le frais aussi (FI-06)');

		$this->assertEquals([], $this->updateGroup([['operation' => $eOperation, 'accountNumber' => '2154', 'accountLabel' => '21540000']]), 'elle passe hors des charges');
		$this->assertEquals(NULL, $this->getAmount($eOperation, $eAsset), 'et perd son frais, qui ne fige rien (F-05)');

	}

	public function testSharedLineRefusesLowerAmount(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eAssetTractor = self::asset($eFinancialYear, ['description' => 'TEST tracteur']);
		$eAssetTrailer = self::asset($eFinancialYear, ['description' => 'TEST remorque']);

		$eOperation = $this->createOperation('6155', 100.0);
		$this->impute($eAssetTractor, $eOperation, 50.0);
		$this->impute($eAssetTrailer, $eOperation, 50.0);

		$this->assertEquals(['Operation::amount.expense'], $this->updateGroup([['operation' => $eOperation, 'amount' => 80.0]]), 'une ligne partagée ne descend pas sous ses frais (FI-09)');
		$this->assertEquals(100.0, \journal\OperationLib::getById($eOperation['id'])['amount'], 'et rien n\'est écrit');

		$this->assertEquals(['Operation::amount.expense'], $this->updateGroup([['operation' => $eOperation, 'type' => \journal\Operation::CREDIT]]), 'ni ne change de sens');

		$this->assertEquals(['Operation::expense.shared'], $this->updateGroup([['operation' => $eOperation]], ['expense' => [0 => $eAssetTractor['id']]]), 'un champ ouvert avant le partage ne la réécrit pas');
		$this->assertEquals(50.0, $this->getAmount($eOperation, $eAssetTrailer), 'et les frais des autres biens restent');

		$this->assertEquals([], $this->updateGroup([['operation' => $eOperation, 'amount' => 150.0]]), 'elle monte');
		$this->assertEquals(50.0, $this->getAmount($eOperation, $eAssetTractor), 'et chaque part garde son montant (F-04)');
		$this->assertEquals(50.0, $this->getAmount($eOperation, $eAssetTrailer), 'les deux');

		$eOperationPart = $this->createOperation('6155', 100.0);
		$this->impute($eAssetTractor, $eOperationPart, 30.0);

		$this->assertEquals(['Operation::amount.expense'], $this->updateGroup([['operation' => $eOperationPart, 'amount' => 20.0]]), 'une part seule est aussi un frais partagé');
		$this->assertEquals([], $this->updateGroup([['operation' => $eOperationPart, 'amount' => 30.0]]), 'jusqu\'à la valeur de la part');
		$this->assertEquals(30.0, $this->getAmount($eOperationPart, $eAssetTractor), 'qui ne bouge pas');

	}

	public function testRedatedLineAfterDisposal(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eAssetWhole = self::asset($eFinancialYear, ['description' => 'TEST tracteur']);
		$eAssetShared = self::asset($eFinancialYear, ['description' => 'TEST remorque']);
		$eAssetKept = self::asset($eFinancialYear, ['description' => 'TEST pulvérisateur']);

		$eOperationWhole = $this->createOperation('6155', 100.0);
		$this->impute($eAssetWhole, $eOperationWhole, 100.0);

		$eOperationShared = $this->createOperation('6155', 100.0);
		$this->impute($eAssetShared, $eOperationShared, 40.0);
		$this->impute($eAssetKept, $eOperationShared, 60.0);

		$endedDate = date('Y-m-d', strtotime($eFinancialYear['endDate'].' - 1 day'));

		// La sortie se pose sans le panneau de cession, dont les écritures n'ont pas leur place ici : seule la date compte
		Asset::model()->update($eAssetWhole, ['endedDate' => $endedDate, 'status' => Asset::SOLD]);
		Asset::model()->update($eAssetShared, ['endedDate' => $endedDate, 'status' => Asset::SOLD]);

		$this->assertEquals(['Operation::date.expense'], $this->updateGroup([['operation' => $eOperationWhole, 'date' => $eFinancialYear['endDate']]]), 'un frais entier ne suit pas sa ligne après la sortie du bien (F-07, FI-12)');
		$this->assertEquals($eFinancialYear['startDate'], \journal\OperationLib::getById($eOperationWhole['id'])['date'], 'et la ligne ne change pas');
		$this->assertEquals(100.0, $this->getAmount($eOperationWhole, $eAssetWhole), 'ni son frais');

		$this->assertEquals(['Operation::date.expense'], $this->updateGroup([['operation' => $eOperationShared, 'date' => $eFinancialYear['endDate']]]), 'un frais partagé non plus');
		$this->assertEquals(40.0, $this->getAmount($eOperationShared, $eAssetShared), 'qui reste en place');

		$this->assertEquals([], $this->updateGroup([['operation' => $eOperationWhole, 'date' => $endedDate]]), 'la ligne se redate jusqu\'au jour de la sortie');
		$this->assertEquals(100.0, $this->getAmount($eOperationWhole, $eAssetWhole), 'avec son frais');

		$this->assertEquals([], $this->updateGroup([['operation' => $eOperationWhole, 'date' => $eFinancialYear['endDate']]], ['expense' => [0 => $eAssetKept['id']]]), 'le champ qui désigne un autre bien la redate');
		$this->assertEquals(100.0, $this->getAmount($eOperationWhole, $eAssetKept), 'qui la reçoit entière');

	}

	public function testAttachToValueRemovesExpenses(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eAssetUsed = self::asset($eFinancialYear, ['description' => 'TEST tracteur']);
		$eAssetImproved = self::asset($eFinancialYear, ['description' => 'TEST remorque']);

		$eOperation = $this->createOperation('6155', 100.0);
		$this->impute($eAssetUsed, $eOperation, 100.0);

		// Le rattachement du registre, construit comme doAttach le construit
		$fw = new \FailWatch();

		$eOperationAsset = new \journal\OperationAsset();
		$eOperationAsset->build(['mode', 'asset', 'operation', 'amount'], [
			'mode' => \journal\OperationAsset::ADD,
			'asset' => $eAssetImproved['id'],
			'operation' => $eOperation['id'],
			'amount' => '100',
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('rattachement du décor refusé : '.json_encode($fw->get())));

		AssetLib::attach($eOperationAsset);

		$this->assertEquals(NULL, $this->getAmount($eOperation, $eAssetUsed), 'une ligne ajoutée à la valeur d\'un bien perd ses frais (FI-28)');
		$this->assertEquals(1300.0, AssetLib::getById($eAssetImproved['id'])['value'], 'et augmente celle du bien');

	}

	public function testEntryField(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eAsset = self::asset($eFinancialYear);
		$eAssetGrant = self::asset($eFinancialYear, ['accountNumber' => '131', 'accountLabel' => '13100000', 'economicMode' => Asset::WITHOUT, 'fiscalMode' => Asset::WITHOUT]);

		$eOperation = $this->createOperation('60614', 70.0);

		$this->assertEquals([], $this->updateGroup([['operation' => $eOperation]], ['expense' => [0 => $eAsset['id']]]), 'le champ « Immobilisation » d\'une charge impute la ligne');
		$this->assertEquals(70.0, $this->getAmount($eOperation, $eAsset), 'entière');

		$expenseId = Expense::model()->select('id')->whereOperation($eOperation)->get()['id'];

		$this->assertEquals([], $this->updateGroup([['operation' => $eOperation, 'amount' => 90.0]], ['expense' => [0 => $eAsset['id']]]), 'le champ qui désigne le même bien se renvoie avec la ligne');
		$this->assertEquals(90.0, $this->getAmount($eOperation, $eAsset), 'le frais suit son nouveau montant');
		$this->assertEquals($expenseId, Expense::model()->select('id')->whereOperation($eOperation)->get()['id'], 'sans être recréé');

		$this->assertEquals(['Expense::asset.eligible'], $this->updateGroup([['operation' => $eOperation]], ['expense' => [0 => $eAssetGrant['id']]]), 'pas à une subvention, que build() refuse');

		$this->assertEquals([], $this->updateGroup([['operation' => $eOperation]], ['expense' => [0 => '']]), 'le champ se vide');
		$this->assertEquals(NULL, $this->getAmount($eOperation, $eAsset), 'et la ligne n\'est plus imputée');

	}

	/**
	 * La réponse est gardée pour le processus (FI-01) : chaque écriture de fiche qui peut la changer la remet en
	 * question, sans quoi le champ resterait absent après la création du premier bien.
	 */
	public function testEntryFieldFollowsAssets(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eOperation = new \journal\Operation(['accountLabel' => '60614000']);

		$this->assertEquals(0, Asset::model()->count(), 'contrôle du décor : la structure n\'a aucun bien');
		$this->assertEquals(FALSE, $eOperation->acceptExpenseField($eFinancialYear), 'sans bien, une charge n\'a pas de champ « Immobilisation »');

		self::asset($eFinancialYear, ['accountNumber' => '231', 'accountLabel' => '23100000', 'economicMode' => Asset::WITHOUT, 'fiscalMode' => Asset::WITHOUT]);
		$this->assertEquals(FALSE, $eOperation->acceptExpenseField($eFinancialYear), 'une immobilisation en cours ne reçoit pas de frais');

		$eAsset = self::asset($eFinancialYear);
		$this->assertEquals(TRUE, $eOperation->acceptExpenseField($eFinancialYear), 'le premier bien fait paraître le champ');

		$eAsset['accountNumber'] = '231';
		$eAsset['accountLabel'] = '23100000';
		AssetLib::update($eAsset, ['accountNumber', 'accountLabel']);
		$this->assertEquals(FALSE, $eOperation->acceptExpenseField($eFinancialYear), 'passé en cours, il ne le porte plus');

		$eAsset['accountNumber'] = '215';
		$eAsset['accountLabel'] = '21540000';
		AssetLib::update($eAsset, ['accountNumber', 'accountLabel']);
		$this->assertEquals(TRUE, $eOperation->acceptExpenseField($eFinancialYear), 'revenu à son compte, il le porte de nouveau');
		$this->assertEquals(FALSE, new \journal\Operation(['accountLabel' => '70110000'])->acceptExpenseField($eFinancialYear), 'un produit n\'a jamais le champ');

		AssetLib::delete($eAsset);
		$this->assertEquals(FALSE, $eOperation->acceptExpenseField($eFinancialYear), 'supprimé, il le retire');

	}

	public function testRemovedLineAndRebuiltGroup(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eAsset = self::asset($this->eFinancialYear());

		$eOperationKept = $this->createOperation('6155', 100.0);
		$eOperationRemoved = $this->createOperation('6288', 20.0, hash: $eOperationKept['hash']);
		$this->impute($eAsset, $eOperationKept, 100.0);
		$this->impute($eAsset, $eOperationRemoved, 20.0);

		$this->assertEquals([], $this->updateGroup([['operation' => $eOperationKept]]), 'une ligne se retire du groupe');
		$this->assertEquals(NULL, $this->getAmount($eOperationRemoved, $eAsset), 'avec ses frais (FI-20)');
		$this->assertEquals(100.0, $this->getAmount($eOperationKept, $eAsset), 'pas ceux de la ligne gardée');

		$eOperationForeign = $this->createOperation('6155', 500.0);
		$this->impute(self::asset($this->eFinancialYear()), $eOperationForeign, 500.0);

		// Un identifiant qui n'est pas du groupe renvoie sur la reconstruction, où chaque ligne naît de nouveau
		$this->assertEquals([], $this->updateGroup(
			[['operation' => $eOperationKept, 'amount' => 90.0], ['operation' => $eOperationKept, 'amount' => 10.0]],
			['id' => [0 => $eOperationKept['id'], 1 => $eOperationForeign['id']]]
		), 'le groupe se reconstruit');

		$this->assertFalse(\journal\Operation::model()->whereId($eOperationKept)->exists(), 'sous de nouvelles écritures');
		$cExpense = Expense::model()
			->select(['amount', 'operation' => ['hash']])
			->whereAsset($eAsset)
			->getCollection();

		$this->assertEquals([90.0], $cExpense->getColumn('amount'), 'le frais entier revient sur la ligne recréée, au nouveau montant, et la ligne venue d\'ailleurs ne prête pas les siens');
		$this->assertTrue($cExpense->first()['operation']['hash'] !== $eOperationKept['hash'], 'sur le groupe recréé');

	}

	public function testCost(): void {

		if($this->requireUser() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();
		$eAsset = self::asset($eFinancialYear, ['value' => 6000.0]);

		$this->assertEquals(NULL, ExpenseLib::getCost($eAsset, $eFinancialYear), 'sans frais, pas de coût (FI-30)');

		$this->impute($eAsset, $this->createOperation('60614', 120.0), 120.0);
		$this->impute($eAsset, $this->createOperation('6155', 30.5, \journal\Operation::CREDIT), -30.5);

		$cost = ExpenseLib::getCost($eAsset, $eFinancialYear);

		$this->assertEquals(89.5, $cost['expenses'], 'les frais de l\'exercice se somment, avoir déduit');
		$this->assertEquals(AmortizationLib::getPeriodAmortization(AssetLib::getById($eAsset['id']), $eFinancialYear), $cost['amortization'], 'la dotation est celle du plan pour l\'exercice (F-10)');
		$this->assertTrue($cost['amortization'] > 0.0, 'et le bien en porte une');

	}

}
?>
