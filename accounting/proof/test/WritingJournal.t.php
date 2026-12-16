<?php
namespace proof;

/**
 * L'écriture créée depuis un justificatif payé de sa poche (lot 3 du chantier pieces-justificatives,
 * L3b, planche 9 scènes e1 à e4) :
 * - « Payé par » propose l'exploitant ou les associés selon la forme juridique, puis un salarié ;
 * - la contrepartie solde les écritures de charge, au compte de celui qui a payé ;
 * - une écriture au 421 sans tiers est refusée, et le refus n'écrit ni l'écriture ni le lien ;
 * - l'écriture enregistrée porte le justificatif, dans la même transaction ;
 * - la contrepartie ne se rebâtit que pour un payeur de la liste ;
 * - « Un associé » crée son compte courant avec l'écriture, et refuse sans tiers (G3-16).
 *
 * Les pages sont exécutées pour de vrai (\Page::execute), comme dans `ReopenRoute`.
 *
 * Lancement : dev/test package=proof file=WritingJournal
 */
class WritingJournalTest extends ProofFixtureTest {

	const ACCOUNT_CHARGE = '606';

	public function setUp(): void {

		parent::setUp();

		$this->connectAuthor();

	}

	public function testPayersFollowTheLegalCategory(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$eAccountAssociate = $this->createAssociate();

		$owner = (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS;
		$associates = array_map('strval', \account\AccountLib::getAssociates($eFinancialYear)->getKeys());

		$this->assertTrue(in_array($eAccountAssociate['class'], $associates), 'le compte d\'associé du décor est au plan');

		// À l'engagement, « Pas encore payé » vient en tête (L3-13), éprouvé dans WritingAccrual
		$supplier = $eFinancialYear->isAccrualEnabled() ? [\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS] : [];

		$this->assertEquals(array_merge($supplier, [$owner, WritingLib::EMPLOYEE_CLASS]), $this->getPayerClasses(WithoutProofLib::INDIVIDUAL), 'entreprise individuelle : l\'exploitant puis un salarié (L3-8)');
		$this->assertEquals(array_merge($supplier, $associates, [WritingLib::EMPLOYEE_CLASS]), $this->getPayerClasses(WithoutProofLib::COMPANY), 'société : les associés puis un salarié');
		$this->assertEquals(array_merge($supplier, [$owner], $associates, [WritingLib::EMPLOYEE_CLASS]), $this->getPayerClasses(WithoutProofLib::UNKNOWN), 'forme inconnue : l\'exploitant et les associés ensemble');

	}

	/** « Un associé » se range avec les associés, avant le salarié (planche 16, scène pa). */
	public function testAssociateComesBeforeTheEmployee(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eProof = $this->createReadProof();
		$eFinancialYear = $this->getFinancialYear();

		$proofWriting = WritingLib::prepareJournal($this->getStructureFull(), WritingLib::getProof($eProof['id']), $eFinancialYear);
		$proofWriting['kind'] = WithoutProofLib::COMPANY;
		$proofWriting['withAssociate'] = TRUE;
		$proofWriting['cAccountPayer'] = WritingLib::getPayers(WithoutProofLib::COMPANY, $eFinancialYear);

		$structure = $_GET['structure'] ?? NULL;
		$_GET['structure'] = (string)$this->getStructureFull()['id'];

		$h = new ProofUi()->getWritingPayer(new \util\FormUi(), $proofWriting);

		if($structure === NULL) {
			unset($_GET['structure']);
		} else {
			$_GET['structure'] = $structure;
		}

		preg_match_all('/<input[^>]*name="paidBy"[^>]*>/', $h, $inputs);

		$payers = array_map(fn(string $input) => preg_match('/value="([^"]+)"/', $input, $value) ? $value[1] : '', $inputs[0]);

		$this->assertEquals([WritingLib::ASSOCIATE, WritingLib::EMPLOYEE_CLASS], array_values(array_intersect($payers, [WritingLib::ASSOCIATE, WritingLib::EMPLOYEE_CLASS])), 'un associé, puis un salarié, lu : '.implode(', ', $payers));

	}

	public function testPayerOperationBalancesTheCharges(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAccountAssociate = $this->createAssociate();
		$eProof = WritingLib::getProof($this->createReadProof()['id']);

		$proofWriting = WritingLib::prepareJournal($this->getStructureFull(), $eProof, $this->getFinancialYear());

		$this->assertEquals(1, $proofWriting['cOperationCharge']->count(), 'une écriture de charge par taux lu');
		$this->assertEquals($proofWriting['cOperationCharge']->count() + 1, $proofWriting['cOperation']->count(), 'la contrepartie suit les charges');

		$eOperationEmployee = WritingLib::getPayerOperation($proofWriting, WritingLib::EMPLOYEE_CLASS, $proofWriting['cOperationCharge'], $this->getFinancialYear());

		$this->assertEquals(WritingLib::EMPLOYEE_CLASS, $eOperationEmployee['account']['class'], 'un salarié : le 421');
		$this->assertEquals(\journal\Operation::CREDIT, $eOperationEmployee['type'], 'la contrepartie d\'une dépense est au crédit');
		$this->assertEquals(144.66, $eOperationEmployee['amount'], 'la contrepartie solde le TTC des charges');
		$this->assertEquals(0.0, $eOperationEmployee['vatAmount'], 'la contrepartie ne porte pas de TVA');
		$this->assertTrue($eOperationEmployee['thirdParty']->empty(), 'le salarié se choisit dans la grille (L3-3)');

		$eOperationAssociate = WritingLib::getPayerOperation($proofWriting, $eAccountAssociate['class'], $proofWriting['cOperationCharge'], $this->getFinancialYear());

		$this->assertEquals($eAccountAssociate['thirdParty']['id'], $eOperationAssociate['thirdParty']['id'], 'un associé porte son tiers sur la contrepartie');

	}

	public function testEmployeeNeedsAThirdParty(): void {

		$accountLabel = \account\AccountLabelLib::pad(WritingLib::EMPLOYEE_CLASS);

		$this->assertTrue(WritingLib::hasEmployeeWithoutThirdParty(new \Collection([
			new \journal\Operation(['accountLabel' => $accountLabel, 'thirdParty' => new \thirdParty\ThirdParty()]),
		])), 'un 421 sans tiers est repéré');

		$this->assertFalse(WritingLib::hasEmployeeWithoutThirdParty(new \Collection([
			new \journal\Operation(['accountLabel' => $accountLabel, 'thirdParty' => new \thirdParty\ThirdParty(['id' => 1])]),
			new \journal\Operation(['accountLabel' => \account\AccountLabelLib::pad(self::ACCOUNT_CHARGE), 'thirdParty' => new \thirdParty\ThirdParty()]),
		])), 'un 421 avec son tiers passe, une charge sans tiers aussi');

	}

	public function testSupplierNeedsAThirdParty(): void {

		$accountLabel = \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS);

		$this->assertTrue(WritingLib::hasSupplierWithoutThirdParty(new \Collection([
			new \journal\Operation(['accountLabel' => $accountLabel, 'thirdParty' => new \thirdParty\ThirdParty()]),
		])), 'un 401 sans tiers est repéré (L3-25)');

		$this->assertTrue(WritingLib::hasSupplierWithoutThirdParty(new \Collection([
			new \journal\Operation(['accountLabel' => '401DELOR', 'thirdParty' => new \thirdParty\ThirdParty()]),
		])), 'un compte fournisseur propre sans tiers aussi');

		$this->assertFalse(WritingLib::hasSupplierWithoutThirdParty(new \Collection([
			new \journal\Operation(['accountLabel' => $accountLabel, 'thirdParty' => new \thirdParty\ThirdParty(['id' => 1])]),
			new \journal\Operation(['accountLabel' => \account\AccountLabelLib::pad(self::ACCOUNT_CHARGE), 'thirdParty' => new \thirdParty\ThirdParty()]),
		])), 'un 401 avec son tiers passe, une charge sans tiers aussi');

	}

	public function testCreateAttachesTheProof(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eProof = $this->createReadProof();

		$action = $this->runPage('doCreate', 'POST', $this->getCreateInput($eProof, $this->createThirdPartyByName('Salarié du décor')));

		$this->assertTrue($action instanceof \RedirectAction, 'l\'écriture s\'enregistre');

		$cProofOperation = Operation::model()
			->select(['hash'])
			->whereProof($eProof)
			->getCollection();

		$this->assertEquals(1, $cProofOperation->count(), 'l\'écriture porte le justificatif');
		$this->assertEquals(2, \journal\Operation::model()->whereHash($cProofOperation->first()['hash'])->count(), 'la charge et sa contrepartie, sous le même groupe');

	}

	public function testEmployeeWithoutThirdPartyRollsBack(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$action = $this->createRefused(WritingLib::EMPLOYEE_CLASS);

		$this->assertTrue($action instanceof \FailAction, 'un 421 sans tiers est refusé (S3)');

	}

	/** Même refus, même retour en arrière que le 421 sans tiers. */
	public function testSupplierWithoutThirdPartyRollsBack(): void {

		if(
			$this->requireDecor() === FALSE or
			$this->requireAccount(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) === FALSE
		) {
			return;
		}

		$action = $this->createRefused(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS);

		$this->assertTrue($action instanceof \FailAction, 'un 401 sans tiers est refusé (L3-25)');
		$this->assertEquals(['Operation::paidBy.thirdPartySupplier'], $this->getFails($action), 'pour cette raison seule');

	}

	/**
	 * Enregistre un justificatif payé par `$paidBy` sans tiers, et constate que rien n'est écrit. Le
	 * refus passe par le `rollBack()` de la page, qui annule la transaction entière, celle du test
	 * comprise (`rollBack()`, `framework/core/Module.php`) : le justificatif du décor est défait avec
	 * l'écriture, et la transaction se rouvre pour que `tearDown()` annule encore ce qui suivrait.
	 */
	private function createRefused(string $paidBy): \Action {

		$eProof = $this->createReadProof();
		$operations = \journal\Operation::model()->count();

		$action = $this->runPageRolledBack('doCreate', 'POST', $this->getCreateInput($eProof, new \thirdParty\ThirdParty(), $paidBy));

		$this->assertFalse(\journal\Operation::model()->inTransaction(), 'le refus ne laisse pas de transaction ouverte');
		$this->assertEquals($operations, \journal\Operation::model()->count(), 'le refus n\'écrit aucune écriture');
		$this->assertEquals(0, Operation::model()->whereProof($eProof)->count(), 'le refus n\'écrit pas le lien');

		\journal\Operation::model()->beginTransaction();

		return $action;

	}

	public function testPaidByOutsideTheListIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eProof = $this->createReadProof();

		$action = $this->runPage('selectPaidBy', 'POST', ['proof' => (string)$eProof['id'], 'index' => '0', 'paidBy' => self::ACCOUNT_CHARGE], 'proof/writing');
		$this->assertTrue($action instanceof \NotExpectedAction, 'une charge n\'est pas un payeur (R3)');

		$action = $this->runPage('selectPaidBy', 'POST', ['proof' => (string)$eProof['id'], 'index' => '0', 'paidBy' => WritingLib::EMPLOYEE_CLASS], 'proof/writing');
		$this->assertTrue($action instanceof \ViewAction, 'un salarié est un payeur');

	}

	public function testAssociateIsCreatedWithTheOperation(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eProof = $this->createReadProof();
		$eThirdParty = $this->createThirdPartyByName('Associé sans compte du décor '.uniqid());

		$action = $this->runPage('doCreate', 'POST', $this->getAssociateInput($eProof, (string)$eThirdParty['id']));

		$this->assertTrue($action instanceof \RedirectAction, 'l\'écriture s\'enregistre avec « Un associé »');

		$eAccount = \account\Account::model()
			->select(['class', 'description', 'thirdParty', 'financialYear'])
			->whereThirdParty($eThirdParty)
			->whereFinancialYear($this->getFinancialYear())
			->get();

		$this->assertTrue($eAccount->notEmpty() and str_starts_with($eAccount['class'], \account\AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS), 'son compte courant est créé au plan de l\'exercice');
		$this->assertEquals('Compte courant '.$eThirdParty['name'], $eAccount['description'], 'sous le nom du tiers');

		$hash = Operation::model()->select('hash')->whereProof($eProof)->get()['hash'];

		$eOperationPayer = \journal\Operation::model()
			->select(['accountLabel', 'thirdParty'])
			->whereHash($hash)
			->whereType(\journal\Operation::CREDIT)
			->get();

		$this->assertEquals([\account\AccountLabelLib::pad($eAccount['class']), $eThirdParty['id']], [$eOperationPayer['accountLabel'], $eOperationPayer['thirdParty']['id']], 'la contrepartie va sur ce compte, avec son tiers');

	}

	public function testAssociateWithoutThirdPartyIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eProof = $this->createReadProof();
		$operations = \journal\Operation::model()->count();
		$accounts = \account\Account::model()->count();

		$input = $this->getAssociateInput($eProof, '');
		unset($input['associate']);

		$action = $this->runPage('doCreate', 'POST', $input);

		$this->assertTrue($action instanceof \FailAction, '« Un associé » sans tiers est refusé');
		$this->assertEquals(['Account::thirdParty.associate'], $this->getFails($action), 'pour cette raison seule');
		$this->assertEquals([$operations, $accounts], [\journal\Operation::model()->count(), \account\Account::model()->count()], 'ni écriture ni compte');

	}

	public function testAssociateIsRefusedToAnIndividualCompany(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		// Sans build() : la catégorie est posée telle que la fiche légale l'écrit, le test n'éprouve que sa lecture
		$eStructure = $this->getStructureFull();
		$eStructure['legalCategory'] = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;
		\structure\StructureLib::update($eStructure, ['legalCategory']);

		$eProof = $this->createReadProof();
		$eThirdParty = $this->createThirdPartyByName('Associé d\'une entreprise individuelle '.uniqid());

		$action = $this->runPage('doCreate', 'POST', $this->getAssociateInput($eProof, (string)$eThirdParty['id']));

		$this->assertTrue($action instanceof \NotExpectedAction, 'une entreprise individuelle n\'a pas d\'associé, comme au choix du payeur');
		$this->assertEquals(0, \account\Account::model()->whereThirdParty($eThirdParty)->count(), 'aucun compte courant n\'est créé');

	}

	public function testAssociateIsRefusedToAnIndividualCompanyFromACashflow(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		// Sans build() : la catégorie est posée telle que la fiche légale l'écrit, le test n'éprouve que sa lecture
		$eStructure = $this->getStructureFull();
		$eStructure['legalCategory'] = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;
		\structure\StructureLib::update($eStructure, ['legalCategory']);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -24.0, 'Payé par un associé d\'une entreprise individuelle');
		$this->assertTrue($this->markCashflow($eCashflow, \bank\Cashflow::MISSING)->ok(), 'l\'opération attend son justificatif');

		$eThirdParty = $this->createThirdPartyByName('Associé d\'une entreprise individuelle '.uniqid());

		$action = $this->runPage('doAllocate', 'POST', [
			'id' => (string)$eCashflow['id'],
			'accountNumber' => [0 => ''],
			'missingTreatment' => WithoutProofLib::NOT_CHARGE,
			'missingAccount' => WritingLib::ASSOCIATE,
			'associate' => [0 => (string)$eThirdParty['id']],
		], 'bank/cashflow');

		$this->assertTrue($action instanceof \NotExpectedAction, 'l\'opération bancaire refuse aussi « Un associé » à une entreprise individuelle');
		$this->assertEquals(0, \account\Account::model()->whereThirdParty($eThirdParty)->count(), 'aucun compte courant n\'est créé');

	}

	/**
	 * Depuis une opération bancaire, la ligne de l'associé est souvent la seule de l'écriture, et son
	 * compte, désactivé, n'est pas posté : c'est le compte courant de l'associé qui la remplit.
	 */
	public function testNewAssociateIsWrittenFromACashflow(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		// Sans build() : la catégorie est posée telle que la fiche légale l'écrit, le test n'éprouve que sa lecture
		$eStructure = $this->getStructureFull();
		$eStructure['legalCategory'] = WithoutProofLib::COMPANY_CATEGORY['from'];
		\structure\StructureLib::update($eStructure, ['legalCategory']);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -54.0, 'Payé pour un associé');
		$this->assertTrue($this->markCashflow($eCashflow, \bank\Cashflow::MISSING)->ok(), 'l\'opération attend son justificatif');

		$eThirdParty = $this->createThirdPartyByName('Associé sans compte courant '.uniqid());
		$eMethod = $this->getMethod();

		$action = $this->runPage('doAllocate', 'POST', [
			'id' => (string)$eCashflow['id'],
			'financialYear' => (string)$this->getFinancialYear()['id'],
			'journalCode' => (string)$this->getJournalCode(-54.0)['id'],
			'paymentMethod' => (string)$eMethod['id'],
			'paymentDate' => $eCashflow['date'],
			'missingTreatment' => WithoutProofLib::NOT_CHARGE,
			'missingAccount' => WritingLib::ASSOCIATE,
			'associate' => [0 => (string)$eThirdParty['id']],
			'thirdParty' => [0 => (string)$eThirdParty['id']],
			'accountLabel' => [0 => ''],
			'date' => [0 => $eCashflow['date']],
			'description' => [0 => 'Payé pour un associé'],
			'document' => [0 => ''],
			'type' => [0 => \journal\Operation::DEBIT],
			'amount' => [0 => '54'],
			'vatRate' => [0 => '0'],
			'vatValue' => [0 => '0'],
		], 'bank/cashflow');

		$this->assertTrue($action instanceof \ReloadAction, 'l\'écriture s\'enregistre sans numéro de compte posté, lu : '.get_class($action));

		$eAccount = \account\AccountLib::getAssociate($eThirdParty, $this->getFinancialYear());

		$this->assertTrue($eAccount->notEmpty(), 'le compte courant de l\'associé est créé avec l\'écriture');
		$this->assertEquals(1, \journal\Operation::model()
			->join(\journal\OperationCashflow::model(), 'm1.id = m2.operation')
			->where('m2.cashflow', $eCashflow['id'])
			->where('m1.accountNumber', $eAccount['class'])
			->where('m1.thirdParty', $eThirdParty['id'])
			->count(), 'la ligne de l\'associé porte son compte courant et son tiers');

	}

	/**
	 * Passer de « Un associé » à un autre payeur, puis revenir, rebâtit la ligne du payeur par le serveur. Le champ
	 * Associé garde son tiers, que le retour poste : la ligne reprend ce que son choix y avait posé.
	 */
	public function testAssociateSurvivesAPayerRoundTrip(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		// Sans build() : la catégorie est posée telle que la fiche légale l'écrit, le test n'éprouve que sa lecture
		$eStructure = $this->getStructureFull();
		$eStructure['legalCategory'] = WithoutProofLib::COMPANY_CATEGORY['from'];
		\structure\StructureLib::update($eStructure, ['legalCategory']);

		$eFinancialYear = $this->getFinancialYear();
		$eProof = $this->createReadProof();

		$eThirdPartyWithAccount = $this->createThirdPartyByName('Associé avec compte du retour '.uniqid());
		$eAccount = \account\AccountLib::getOrCreateAssociate($eThirdPartyWithAccount, $eFinancialYear);
		$eThirdPartyWithoutAccount = $this->createThirdPartyByName('Associé sans compte du retour '.uniqid());

		$select = function(string $paidBy, string $associate) use($eProof): \stdClass {

			$action = $this->runPage('selectPaidBy', 'POST', ['proof' => (string)$eProof['id'], 'index' => '0', 'paidBy' => $paidBy, 'associate' => $associate], 'proof/writing');

			$this->assertTrue($action instanceof \ViewAction, 'le payeur '.$paidBy.' rebâtit la ligne, lu : '.get_class($action));

			return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		};

		$data = $select(WritingLib::ASSOCIATE, (string)$eThirdPartyWithAccount['id']);

		if($this->assertDecorPresent($data->isAssociate, 'un justificatif dont « Un associé » paie la ligne du payeur') === FALSE) {
			return;
		}

		$this->assertTrue($data->eOperation['thirdParty']->is($eThirdPartyWithAccount), 'la ligne du payeur reprend l\'associé gardé');
		$this->assertEquals(WritingLib::createAssociate(['financialYear' => $eFinancialYear['id']], [0 => $eThirdPartyWithAccount])['accountLabel'][0], $data->eOperation['accountLabel'], 'et le numéro que l\'enregistrement écrit');
		$this->assertEquals($eAccount['class'].' '.$eAccount['description'], new ProofUi()->getAssociatePlaceholder($data->eThirdParty, $data->eAccount, $data->nextClass), 'et son compte courant');

		$data = $select(WritingLib::ASSOCIATE, (string)$eThirdPartyWithoutAccount['id']);

		$this->assertTrue($data->eOperation['thirdParty']->is($eThirdPartyWithoutAccount), 'un associé sans compte est repris aussi');
		$this->assertEquals(NULL, $data->eOperation['accountLabel'], 'sans numéro avant l\'enregistrement');
		$this->assertEquals(\account\AccountLib::getNextAssociateClass().' à créer', new ProofUi()->getAssociatePlaceholder($data->eThirdParty, $data->eAccount, $data->nextClass), 'et avec le compte qui lui sera créé');

		$data = $select(WritingLib::ASSOCIATE, '');

		$this->assertTrue($data->eOperation['thirdParty']->empty(), 'sans associé choisi, la ligne reste sans tiers');
		$this->assertEquals('Compte courant de l\'associé', new ProofUi()->getAssociatePlaceholder($data->eThirdParty, $data->eAccount, $data->nextClass), 'et annonce le compte courant de l\'associé');

		$data = $select(WritingLib::EMPLOYEE_CLASS, (string)$eThirdPartyWithAccount['id']);

		$this->assertFalse($data->eOperation['thirdParty']->is($eThirdPartyWithAccount), 'un autre payeur ignore l\'associé gardé');
		$this->assertTrue($data->eThirdParty->empty(), 'et n\'annonce aucun associé');

		// La dépense sans justificatif d'une opération bancaire rebâtit sa colonne de la même façon
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -54.0, 'Payé par un associé, aller-retour');
		$this->assertTrue($this->markCashflow($eCashflow, \bank\Cashflow::MISSING)->ok(), 'l\'opération attend son justificatif');

		$action = $this->runPage('selectWithoutProof', 'POST', [
			'id' => (string)$eCashflow['id'],
			'missingTreatment' => WithoutProofLib::NOT_CHARGE,
			'missingAccount' => WritingLib::ASSOCIATE,
			'associate' => (string)$eThirdPartyWithAccount['id'],
			'patternRemove' => '0',
		], 'bank/cashflow');

		$this->assertTrue($action instanceof \ViewAction, 'l\'opération bancaire rebâtit sa colonne, lu : '.get_class($action));

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
		$eOperation = $data->cPatternOperation->first();

		$this->assertTrue($eOperation['thirdParty']->is($eThirdPartyWithAccount), 'la colonne de l\'opération bancaire reprend l\'associé gardé');
		$this->assertEquals(\account\AccountLabelLib::pad($eAccount['class']), $eOperation['accountLabel'], 'et son numéro de compte');
		$this->assertTrue($data->eAccount->is($eAccount), 'et annonce son compte courant');

	}

	public function testAssociateIsAPayerOutsideAnIndividualCompany(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eProof = $this->createReadProof();
		$kind = WithoutProofLib::getKind($this->getStructureFull());

		$action = $this->runPage('selectPaidBy', 'POST', ['proof' => (string)$eProof['id'], 'index' => '0', 'paidBy' => WritingLib::ASSOCIATE], 'proof/writing');

		if($kind === WithoutProofLib::INDIVIDUAL) {
			$this->assertTrue($action instanceof \NotExpectedAction, 'une entreprise individuelle n\'a pas d\'associé');
		} else {
			$this->assertTrue($action instanceof \ViewAction, 'une société choisit « Un associé »');
		}

		$proofWriting = WritingLib::prepareJournal($this->getStructureFull(), WritingLib::getProof($eProof['id']), $this->getFinancialYear());

		foreach([WithoutProofLib::INDIVIDUAL => FALSE, WithoutProofLib::COMPANY => TRUE] as $kindForm => $expected) {

			$proofWriting['kind'] = $kindForm;
			$proofWriting['withAssociate'] = ($kindForm !== WithoutProofLib::INDIVIDUAL);
			$h = new ProofUi()->getWritingPayer(new \util\FormUi(), $proofWriting);

			$this->assertEquals([$expected, $expected], [str_contains($h, 'value="'.WritingLib::ASSOCIATE.'"'), str_contains($h, 'data-autocomplete-field="associate[0]"')], ($expected ? 'une société' : 'une entreprise individuelle').' '.($expected ? 'propose' : 'ne propose pas').' « Un associé » et son tiers');

		}

		$this->assertFalse(str_contains($h, 'href="'.\structure\StructureUi::urlConnected('/account/').'"'), 'le renvoi au paramétrage disparaît');

	}

	/** La contrepartie comme `writing.v.php` la rend : avant le choix de l'associé, son compte n'est pas connu, et le champ est désactivé. */
	public function testAssociateCounterpartShowsTheAccountToCreate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eProof = $this->createReadProof();
		$eFinancialYear = $this->getFinancialYear();

		$proofWriting = WritingLib::prepareJournal($this->getStructureFull(), WritingLib::getProof($eProof['id']), $eFinancialYear);

		$eOperation = WritingLib::getPayerOperation($proofWriting, WritingLib::ASSOCIATE, $proofWriting['cOperationCharge'], $eFinancialYear);
		$eOperation['accountPlaceholder'] = new ProofUi()->getAssociatePlaceholder();

		$structure = $_GET['structure'] ?? NULL;
		$_GET['structure'] = (string)$this->getStructureFull()['id'];

		$render = fn(array $disabled) => \journal\OperationWriteUi::getFieldsCreateGrid(new \util\FormUi(), $eOperation, new \bank\Cashflow(), $eFinancialYear, '[0]', $eOperation->getArrayCopy(), $disabled, new \Collection(), FALSE, FALSE);

		$associate = $render(['accountNumber', 'accountLabel', 'thirdParty']);
		$employee = $render([]);

		if($structure === NULL) {
			unset($_GET['structure']);
		} else {
			$_GET['structure'] = $structure;
		}

		preg_match('/<input[^>]*name="autocomplete-[^"]*-label"[^>]*data-wrapper="accountNumber\[0\]"[^>]*>|<input[^>]*data-wrapper="accountNumber\[0\]"[^>]*name="autocomplete-[^"]*-label"[^>]*>/', $associate, $match);

		$this->assertTrue(isset($match[0]), 'le champ compte de la contrepartie est rendu');
		$this->assertTrue(str_contains($match[0], 'disabled'), 'il ne se choisit pas');

		preg_match('/<input[^>]*data-autocomplete-field="thirdParty\[0\]"[^>]*>/', $associate, $matchThirdParty);

		$this->assertTrue(isset($matchThirdParty[0]), 'le tiers de la contrepartie est rendu');
		$this->assertTrue(str_contains($matchThirdParty[0], 'disabled') and str_contains($matchThirdParty[0], 'data-associate'), 'il suit l\'associé et ne se choisit pas, lu : '.$matchThirdParty[0]);
		$this->assertFalse(str_contains($employee, 'data-associate'), 'un autre payeur garde son tiers');

		// Désactivé, le numéro de compte n'est pas posté : `WritingLib::createAssociate()` l'écrit à l'enregistrement
		preg_match('/<input[^>]*name="accountLabel\[0\]"[^>]*>/', $associate, $matchLabel);

		$this->assertTrue(isset($matchLabel[0]) and str_contains($matchLabel[0], 'disabled'), 'le numéro de compte du payeur ne se saisit pas');

	}

	/** L'associé choisi annonce dans la contrepartie le compte qu'elle recevra : le sien s'il en a un, sinon le 4551 à créer. */
	public function testAssociateChoiceShowsItsAccount(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();

		$eThirdPartyWithAccount = $this->createThirdPartyByName('Associé avec compte du décor '.uniqid());
		$eAccount = \account\AccountLib::getOrCreateAssociate($eThirdPartyWithAccount, $eFinancialYear);

		$eThirdPartyWithoutAccount = $this->createThirdPartyByName('Associé sans compte du décor '.uniqid());

		$select = function(string $thirdParty) use($eFinancialYear): string {

			$action = $this->runPage('selectAssociate', 'POST', ['index' => '0', 'financialYear' => (string)$eFinancialYear['id'], 'thirdParty' => $thirdParty], 'proof/writing');

			$this->assertTrue($action instanceof \ViewAction, 'le choix de l\'associé est lu');

			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

			return new ProofUi()->getAssociatePlaceholder($data->eThirdParty, $data->eAccount, $data->nextClass);

		};

		// Le numéro de compte que la ligne du payeur affiche, désactivé comme le compte
		$label = function(string $thirdParty) use($eFinancialYear): string {

			$action = $this->runPage('selectAssociate', 'POST', ['index' => '0', 'financialYear' => (string)$eFinancialYear['id'], 'thirdParty' => $thirdParty], 'proof/writing');

			return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->accountLabel;

		};

		$this->assertEquals($eAccount['class'].' '.$eAccount['description'], $select((string)$eThirdPartyWithAccount['id']), 'un associé qui a son compte courant l\'annonce');
		$this->assertEquals(WritingLib::createAssociate(['financialYear' => $eFinancialYear['id']], [0 => $eThirdPartyWithAccount])['accountLabel'][0], $label((string)$eThirdPartyWithAccount['id']), 'son numéro de compte est celui que l\'enregistrement écrit');
		$this->assertEquals('', $label((string)$eThirdPartyWithoutAccount['id']), 'un associé sans compte ne montre aucun numéro avant l\'enregistrement');
		$this->assertEquals(\account\AccountLib::getNextAssociateClass().' à créer', $select((string)$eThirdPartyWithoutAccount['id']), 'un associé sans compte annonce le numéro qui lui sera créé');
		$this->assertEquals(\account\AccountLib::getNextAssociateClass(), \account\AccountLib::getOrCreateAssociate($eThirdPartyWithoutAccount, $eFinancialYear)['class'], 'le numéro annoncé est celui que l\'enregistrement crée');
		$this->assertEquals('Compte courant de l\'associé', $select(''), 'la croix revient au compte courant de l\'associé');
		$this->assertEquals('', $label(''), 'et vide le numéro de compte');

		// Un compte courant que la structure a ouvert hors du 4551 s'annonce aussi, au lieu d'un 4551 à créer
		$eThirdPartyOutside = $this->createThirdPartyByName('Associé hors du 4551 du décor '.uniqid());

		if($this->assertDecorPresent(\account\Account::model()->whereFinancialYear($eFinancialYear)->whereClass('4553901')->exists() === FALSE, 'un exercice sans compte 4553901') === FALSE) {
			return;
		}

		$eAccountOutside = new \account\Account();

		$fw = new \FailWatch();

		$eAccountOutside->build(['financialYear', 'class', 'thirdParty', 'description'], [
			'financialYear' => $eFinancialYear['id'],
			'class' => '4553901',
			'thirdParty' => $eThirdPartyOutside['id'],
			'description' => 'Compte courant hors du 4551 du décor',
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('compte du décor refusé : '.json_encode($fw->get())));

		\account\AccountLib::create($eAccountOutside);

		$this->assertEquals('4553901 '.$eAccountOutside['description'], $select((string)$eThirdPartyOutside['id']), 'un associé en 4553 annonce son compte');
		$this->assertEquals('45539010', $label((string)$eThirdPartyOutside['id']), 'et son numéro de compte');

	}

	/**
	 * La saisie fermée d'un justificatif renvoie à sa fiche, avec un message, au lieu de lever : son adresse se
	 * rouvre légitimement après la fermeture (constaté en production le 07/12, l'opération bancaire du
	 * justificatif écrite entre-temps).
	 */
	private function assertClosedWriting(Proof $eProof, string $label): void {

		$action = $this->runPage('create', 'GET', ['proof' => (string)$eProof['id']]);

		$this->assertTrue($action instanceof \RedirectAction, 'la saisie de '.$label.' renvoie ailleurs');

		if($action instanceof \RedirectAction) {
			$this->assertEquals(ProofUi::url($eProof, $this->getStructureFull()).'&error=proof\\Proof::writingClosed', new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action), 'vers la fiche de '.$label.', avec son message');
		}

	}

	/** La grille avec « Un associé » : le compte, le numéro de compte et le tiers du payeur, désactivés, ne sont pas postés ; l'associé l'est. */
	private function getAssociateInput(Proof $eProof, string $associate): array {

		$input = $this->getCreateInput($eProof, new \thirdParty\ThirdParty(), WritingLib::ASSOCIATE);

		unset($input['accountNumber'][0], $input['accountLabel'][0], $input['thirdParty'][0]);
		$input['associate'] = [0 => $associate];

		return $input;

	}

	public function testCreateRefusesAProofNotRead(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eProof = $this->depositOk();

		$this->assertFalse(WritingLib::isWritable($this->getStructureFull(), WritingLib::getProof($eProof['id']), $this->getFinancialYear()), 'un justificatif non lu ne propose pas d\'écriture');

		$this->assertClosedWriting($eProof, 'un justificatif non lu');

	}

	/**
	 * Pas de trame sur la saisie ouverte depuis un justificatif (L3-11) : les charges lues et
	 * « Payé par » font déjà l'écriture, et une trame remplacerait les premières en disputant au
	 * second sa contrepartie. La saisie ordinaire garde la sienne.
	 */
	public function testCreateRefusesASale(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eProof = $this->createReadProof();

		$this->assertTrue(WritingLib::isWritable($this->getStructureFull(), WritingLib::getProof($eProof['id']), $this->getFinancialYear()), 'contrôle du décor : l\'achat propose une écriture');

		$eProof['direction'] = Proof::OUT;
		ProofLib::update($eProof, ['direction']);

		$this->assertFalse(WritingLib::isWritable($this->getStructureFull(), WritingLib::getProof($eProof['id']), $this->getFinancialYear()), 'une vente ne propose pas d\'écriture, la saisie n\'écrit que des charges');

		$this->assertClosedWriting($eProof, 'une vente');

	}

	public function testVatOverAmountIsSaid(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		foreach(['20' => 'égale', '30' => 'dépasse'] as $vat => $case) {

			$eProof = $this->createReadProof();
			$eProof['amount'] = 20.0;
			$eProof['vatByRate'] = [['rate' => 20, 'base' => NULL, 'amount' => (float)$vat]];
			ProofLib::update($eProof, ['amount', 'vatByRate']);

			$proofWriting = WritingLib::prepareJournal($this->getStructureFull(), WritingLib::getProof($eProof['id']), $this->getFinancialYear());

			$this->assertEquals(WritingLib::VAT_MISMATCH, $proofWriting['fill'], 'une TVA qui '.$case.' le TTC est un écart');
			$this->assertTrue($proofWriting['vatOverAmount'], 'sans base lue, l\'écart dit que la TVA '.$case.' le TTC, sans HT vide');

		}

		$eProof = $this->createReadProof();
		$eProof['amount'] = 20.0;
		$eProof['vatByRate'] = [['rate' => 20, 'base' => 16.0, 'amount' => 20.0]];
		ProofLib::update($eProof, ['amount', 'vatByRate']);

		$proofWriting = WritingLib::prepareJournal($this->getStructureFull(), WritingLib::getProof($eProof['id']), $this->getFinancialYear());

		$this->assertEquals([FALSE, 16.0], [$proofWriting['vatOverAmount'], $proofWriting['readBase']], 'avec une base lue, l\'écart cite la base du papier');

	}

	/**
	 * Depuis un justificatif, le champ de trame envoie le justificatif à `selectPattern`, qui en tire le
	 * montant et la date, et ne reporte rien de la première écriture (`data-pattern-carry`).
	 */
	public function testPatternFieldPostsTheProof(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eProof = $this->createReadProof();

		$h = $this->renderCreate(['proof' => (string)$eProof['id']]);

		preg_match('/<input[^>]*id="pattern-choice"[^>]*>/', $h, $input);

		$this->assertEquals(1, count($input), 'depuis un justificatif, la saisie a son champ trame');
		$this->assertTrue(str_contains($input[0], 'proof='.$eProof['id'].'"'), 'le choix d\'une trame envoie le justificatif');
		$this->assertTrue(str_contains($input[0], 'data-pattern-proof'), 'le choix garde le payeur et les colonnes ajoutées');
		$this->assertFalse(str_contains($input[0], 'data-pattern-carry'), 'rien ne se reporte de la première écriture');

		preg_match('/<input[^>]*id="pattern-choice"[^>]*>/', $this->renderCreate([]), $input);

		$this->assertTrue(str_contains($input[0], 'data-pattern-carry'), 'la saisie ordinaire reporte la première écriture');

	}

	/** Le panneau de saisie tel que la vue `create` le rend, depuis les données de la page. */
	private function renderCreate(array $input): string {

		$action = $this->runPage('create', 'GET', $input);

		$this->assertTrue($action instanceof \ViewAction, 'la saisie s\'ouvre');

		$data = \Closure::bind(fn() => $this->data, $action, \ViewAction::class)();

		// Le champ de compte lit la structure dans GET(), que la requête porte encore au moment de la vue
		$getBefore = $_GET;
		$_GET = $input + ['structure' => (string)$this->eStructure['id']];

		try {

			return new \journal\OperationWriteUi()->create(
				$data->eStructure,
				$data->e,
				$data->eStructure['eFinancialYear'],
				$data->cPaymentMethod,
				$data->cJournalCode,
				$data->hasVat,
				$data->nextDocument,
				$data->restrictsIntracomGoods,
				$data->ePatternSelected,
				$data->cPatternOperation,
				$data->proofWriting,
				$data->isCommon,
			)->body;

		} finally {
			$_GET = $getBefore;
		}

	}

	private function requireDecor(): bool {

		return (
			$this->requireAccount(self::ACCOUNT_CHARGE) and
			$this->requireAccount(WritingLib::EMPLOYEE_CLASS) and
			$this->assertFalse($this->getFinancialYear()->isCashReceipts(), 'l\'exercice du décor n\'est pas au livre des recettes') and
			$this->assertTrue(\structure\ConfigurationLib::getHasVatByDate($this->getStructureFull(), $this->getFinancialYear()['startDate']), 'la structure '.static::STRUCTURE.' est assujettie à la TVA à la date du décor')
		);

	}

	/**
	 * Un ticket de 144,66 € TTC à 20 % tel que la lecture le laisse, posé par `ProofLib::update()` comme
	 * `ReadLib::write()` écrit ce qu'elle a relevé : la lecture n'est pas l'objet de ces cas.
	 */
	private function createReadProof(): Proof {

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['date'] = $this->getFinancialYear()['startDate'];
		$eProof['amount'] = 144.66;
		$eProof['vatByRate'] = [['rate' => 20, 'base' => 120.55, 'amount' => 24.11]];
		$eProof['currency'] = 'EUR';

		ProofLib::update($eProof, ['reading', 'date', 'amount', 'vatByRate', 'currency']);

		return $eProof;

	}

	/** Un sous-compte courant d'associé et son tiers : le plan d'une structure n'en porte pas forcément. */
	private function createAssociate(): \account\Account {

		$eThirdParty = $this->createThirdPartyByName('Associé du décor');

		return \journal\HistoryFixtureTest::account($this->getFinancialYear(), '45519', 'Associé du décor', $eThirdParty);

	}

	private function getPayerClasses(string $kind): array {
		return array_map('strval', WritingLib::getPayers($kind, $this->getFinancialYear())->getKeys());
	}

	/** La grille telle que la saisie la poste : la charge, puis la contrepartie au compte du payeur, 421 par défaut. */
	private function getCreateInput(Proof $eProof, \thirdParty\ThirdParty $eThirdPartyPayer, string $paidBy = WritingLib::EMPLOYEE_CLASS): array {

		$date = $this->getFinancialYear()['startDate'];

		return [
			'proof' => (string)$eProof['id'],
			'paidBy' => $paidBy,
			'financialYear' => (string)$this->getFinancialYear()['id'],
			'journalCode' => (string)$this->getJournalCode(-144.66)['id'],
			'date' => [0 => $date, 1 => $date],
			'accountNumber' => [0 => $paidBy, 1 => self::ACCOUNT_CHARGE],
			'accountLabel' => [0 => \account\AccountLabelLib::pad($paidBy), 1 => \account\AccountLabelLib::pad(self::ACCOUNT_CHARGE)],
			'description' => [0 => 'Plein du décor', 1 => 'Plein du décor'],
			'document' => [0 => '', 1 => ''],
			'thirdParty' => [0 => $eThirdPartyPayer->empty() ? '' : (string)$eThirdPartyPayer['id'], 1 => ''],
			'type' => [0 => \journal\Operation::CREDIT, 1 => \journal\Operation::DEBIT],
			'amount' => [0 => '144.66', 1 => '144.66'],
			'vatRate' => [0 => '0', 1 => '0'],
			'vatValue' => [0 => '0', 1 => '0'],
		];

	}

	/** @return string[] */
	private function getFails(\FailAction $action): array {

		$fw = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

		return array_map(fn(array $fail) => $fail[1], $fw->get());

	}

}
