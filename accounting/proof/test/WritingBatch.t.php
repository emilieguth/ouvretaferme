<?php
namespace proof;

/**
 * « Créer les écritures » sur plusieurs justificatifs à la fois (chantier pieces-justificatives, lot
 * ecritures-par-lot), dans les quatre régimes :
 * - la vérification range chaque pièce en traitée ou ignorée, avec sa raison, sans rien écrire ;
 * - une pièce écrite par lot porte les mêmes écritures qu'une pièce jumelle saisie depuis sa fiche, par la
 *   page de la saisie (`operation:doCreate`) et la grille que son formulaire poste ;
 * - la trame qui autoliquide bascule la pièce comme depuis la fiche ;
 * - le lot entier se refuse au-delà du plafond, sans trame active ou sans le tiers que le payeur demande.
 *
 * Au livre des recettes, aucune pièce ne s'écrit : toutes sont ignorées. Les mises à la corbeille et les
 * corrections en masse ont leur fichier (`BatchCorrect`).
 *
 * Lancement : dev/test package=proof file=WritingBatch
 */
class WritingBatchTest extends ProofFixtureTest {

	const ACCOUNT_CHARGE = '606';

	public function setUp(): void {

		parent::setUp();

		$this->connectAuthor();

	}

	public function testCheckSortsEachProof(): void {

		$this->eachBatchRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear, \thirdParty\ThirdParty $eThirdPartySupplier, \thirdParty\ThirdParty $eThirdPartyEmployee) {

			$eProofTreated = $this->createProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], $eThirdPartySupplier);
			$eProofOtherThirdParty = $this->createProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], $this->createThirdPartyByName('Autre fournisseur du décor '.uniqid()));
			$eProofReceipt = $this->createProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], $eThirdPartySupplier, Proof::RECEIPT);
			$eProofUnread = $this->createProof(NULL, [], $eThirdPartySupplier);
			$eProofWithoutThirdParty = $this->createProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], new \thirdParty\ThirdParty());

			$cProof = WritingBatchLib::getByIds([$eProofTreated['id'], $eProofOtherThirdParty['id'], $eProofReceipt['id'], $eProofUnread['id'], $eProofWithoutThirdParty['id']]);

			$checked = WritingBatchLib::check($this->getStructureBatch(), $cProof, $this->createPattern([$this->getLineFull(100)]), WritingLib::EMPLOYEE_CLASS, $eThirdPartyEmployee);

			$this->assertEquals(NULL, $checked['refusal'], $regime.' : le lot se juge pièce par pièce');
			$this->assertTrue($checked['reference']['eThirdParty']->is($eThirdPartySupplier), $regime.' : le tiers de la majorité fait la référence');
			$this->assertFalse($checked['reference']['homogeneous'], $regime.' : la sélection n\'est pas homogène');

			$this->assertEquals([
				$eProofOtherThirdParty['id'] => WritingBatchLib::THIRD_PARTY,
				$eProofReceipt['id'] => WritingBatchLib::NATURE,
				$eProofUnread['id'] => WritingBatchLib::READING,
				$eProofWithoutThirdParty['id'] => WritingBatchLib::THIRD_PARTY_MISSING,
			], array_map(fn(array $ignored) => $ignored['reason'], $checked['ignored']), $regime.' : chaque pièce ignorée avec sa raison');

			$this->assertEquals([$eProofTreated['id']], array_keys($checked['treated']), $regime.' : la pièce qui tient est traitée');
			$this->assertFalse(WritingLib::getProof($eProofTreated['id'])['written'], $regime.' : la vérification n\'écrit rien');

			// Une trame qui autoliquide ne s'applique pas à une TVA facturée
			$checked = WritingBatchLib::check($this->getStructureBatch(), WritingBatchLib::getByIds([$eProofTreated['id']]), $this->createPattern([$this->getLineAutoLiquidation()]), WritingLib::EMPLOYEE_CLASS, $eThirdPartyEmployee);

			$this->assertEquals([$eProofTreated['id'] => WritingBatchLib::VAT_BILLED], array_map(fn(array $ignored) => $ignored['reason'], $checked['ignored']), $regime.' : TVA facturée sur une trame qui autoliquide');

			// Une trame sans TVA se refuse sur une pièce qui en porte, chez qui lit la TVA
			$checked = WritingBatchLib::check($this->getStructureBatch(), WritingBatchLib::getByIds([$eProofTreated['id']]), $this->createPattern([$this->getLineFull(NULL)]), WritingLib::EMPLOYEE_CLASS, $eThirdPartyEmployee);

			if($hasVat) {
				$this->assertEquals([$eProofTreated['id'] => ['reason' => WritingBatchLib::PATTERN, 'fails' => ['Pattern::patternWithoutVat']]], $checked['ignored'], $regime.' : la trame refusée, avec le refus de la saisie unitaire');
			} else {
				$this->assertEquals([], $checked['ignored'], $regime.' : sans TVA lue, la trame s\'applique');
			}

		});

	}

	/**
	 * Plusieurs tiers dans la sélection : le panneau les liste du plus nombreux au moins nombreux, le premier venu
	 * d'abord à égalité, et le tiers choisi y remplace la majorité ; les pièces des autres sont ignorées. Un tiers
	 * étranger à la sélection ne change rien.
	 */
	public function testChosenThirdPartyLeadsTheBatch(): void {

		$this->eachBatchRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear, \thirdParty\ThirdParty $eThirdPartySupplier, \thirdParty\ThirdParty $eThirdPartyEmployee) {

			$eThirdPartyOther = $this->createThirdPartyByName('Autre fournisseur du décor '.uniqid());

			$eProofOther = $this->createProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], $eThirdPartyOther);
			$eProofFirst = $this->createProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], $eThirdPartySupplier);
			$eProofSecond = $this->createProof(60.0, [['rate' => 20, 'base' => 50.0, 'amount' => 10.0]], $eThirdPartySupplier);

			$cProof = WritingBatchLib::getByIds([$eProofOther['id'], $eProofFirst['id'], $eProofSecond['id']]);
			$ePattern = $this->createPattern([$this->getLineFull(100)]);

			$reference = WritingBatchLib::getReference($cProof);

			$this->assertEquals([$eThirdPartySupplier['id'] => 2, $eThirdPartyOther['id'] => 1], array_map(fn(array $thirdParty) => $thirdParty['count'], $reference['thirdParties']), $regime.' : les tiers de la sélection, du plus nombreux au moins nombreux');
			$this->assertTrue($reference['eThirdParty']->is($eThirdPartySupplier), $regime.' : le plus nombreux est choisi d\'office');

			$checked = WritingBatchLib::check($this->getStructureBatch(), $cProof, $ePattern, WritingLib::EMPLOYEE_CLASS, $eThirdPartyEmployee, $eThirdPartyOther);

			$this->assertEquals([$eProofOther['id']], array_keys($checked['treated']), $regime.' : le tiers choisi fait la référence');
			$this->assertEquals([$eProofFirst['id'] => WritingBatchLib::THIRD_PARTY, $eProofSecond['id'] => WritingBatchLib::THIRD_PARTY], array_map(fn(array $ignored) => $ignored['reason'], $checked['ignored']), $regime.' : les pièces des autres tiers sont ignorées');

			$reference = WritingBatchLib::getReference($cProof, $eThirdPartyEmployee);

			$this->assertTrue($reference['eThirdParty']->is($eThirdPartySupplier), $regime.' : un tiers étranger à la sélection laisse la majorité');

			// À égalité, le premier venu
			$reference = WritingBatchLib::getReference(WritingBatchLib::getByIds([$eProofOther['id'], $eProofFirst['id']]));

			$this->assertTrue($reference['eThirdParty']->is($eThirdPartyOther), $regime.' : à égalité, le tiers de la première pièce');

			$written = WritingBatchLib::write($this->getStructureBatch(), [$eProofOther['id'], $eProofFirst['id'], $eProofSecond['id']], $ePattern, WritingLib::EMPLOYEE_CLASS, $eThirdPartyEmployee, $eThirdPartyOther);

			$this->assertEquals([$eProofOther['id']], $written['written'], $regime.' : l\'écriture suit le tiers choisi');

		});

	}

	/**
	 * Une pièce sans tiers ne pèse ni sur le sens ni sur le type de référence (décidé le 2026-12-14) : seules les pièces
	 * du tiers retenu les donnent. Elle reste ignorée pour son tiers absent, et la facture du tiers retenu est traitée,
	 * que la pièce sans tiers vienne avant elle ou après.
	 */
	public function testProofWithoutThirdPartyDoesNotLeadTheType(): void {

		$this->eachBatchRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear, \thirdParty\ThirdParty $eThirdPartySupplier, \thirdParty\ThirdParty $eThirdPartyEmployee) {

			$eProofWithout = $this->createProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], new \thirdParty\ThirdParty(), Proof::OTHER);
			$eProofInvoice = $this->createProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], $eThirdPartySupplier);

			$ePattern = $this->createPattern([$this->getLineFull(100)]);

			foreach([[$eProofWithout['id'], $eProofInvoice['id']], [$eProofInvoice['id'], $eProofWithout['id']]] as $ids) {

				$cProof = WritingBatchLib::getByIds($ids);
				$reference = WritingBatchLib::getReference($cProof);

				$this->assertEquals(Proof::INVOICE, $reference['nature'], $regime.' : le type de référence est celui des pièces du tiers retenu');

				$checked = WritingBatchLib::check($this->getStructureBatch(), $cProof, $ePattern, WritingLib::EMPLOYEE_CLASS, $eThirdPartyEmployee);

				$this->assertEquals([$eProofInvoice['id']], array_keys($checked['treated']), $regime.' : la facture du tiers retenu est traitée');
				$this->assertEquals([$eProofWithout['id'] => WritingBatchLib::THIRD_PARTY_MISSING], array_map(fn(array $ignored) => $ignored['reason'], $checked['ignored']), $regime.' : la pièce sans tiers est ignorée pour son tiers absent, et non pour un autre tiers');

			}

		});

	}

	/** Une pièce écrite par lot porte les écritures de sa jumelle saisie depuis la page de la saisie. */
	public function testWriteEqualsTheUnitSave(): void {

		$this->eachBatchRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear, \thirdParty\ThirdParty $eThirdPartySupplier, \thirdParty\ThirdParty $eThirdPartyEmployee) {

			$ePattern = $this->createPattern([$this->getLineFull(100)]);

			$eProofUnit = $this->createProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], $eThirdPartySupplier);
			$eProofBatch = $this->createProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], $eThirdPartySupplier);

			$action = $this->runPage('doCreate', 'POST', $this->getUnitInput($eProofUnit, $ePattern, $eThirdPartyEmployee, $hasVat));

			$this->assertTrue($action instanceof \RedirectAction, $regime.' : la saisie unitaire s\'enregistre');

			$written = WritingBatchLib::write($this->getStructureBatch(), [$eProofBatch['id']], $ePattern, WritingLib::EMPLOYEE_CLASS, $eThirdPartyEmployee);

			$this->assertEquals(['refusal' => NULL, 'written' => [$eProofBatch['id']], 'ignored' => []], array_diff_key($written, ['hashes' => TRUE]), $regime.' : la pièce s\'écrit par lot');
			$this->assertEquals($this->getHashes($eProofBatch), $this->sorted($written['hashes']), $regime.' : le lot rend le groupe qu\'il a écrit, pour le lien vers le livre journal');

			$this->assertEquals($this->getWritten($eProofUnit), $this->getWritten($eProofBatch), $regime.' : les mêmes écritures que la saisie unitaire');
			$this->assertEquals(2 + ($hasVat ? 1 : 0), count($this->getWritten($eProofBatch)), $regime.' : le salarié, la charge'.($hasVat ? ' et sa TVA' : ''));

			// Écrite, la pièce sort du lot suivant
			$checked = WritingBatchLib::check($this->getStructureBatch(), WritingBatchLib::getByIds([$eProofBatch['id']]), $ePattern, WritingLib::EMPLOYEE_CLASS, $eThirdPartyEmployee);

			$this->assertEquals([$eProofBatch['id'] => WritingBatchLib::WRITTEN], array_map(fn(array $ignored) => $ignored['reason'], $checked['ignored']), $regime.' : une pièce écrite est ignorée');

			// Écrite entre la vérification et l'écriture, elle est ignorée et comptée, sans rien écrire de plus
			$written = WritingBatchLib::write($this->getStructureBatch(), [$eProofBatch['id'], $eProofUnit['id']], $ePattern, WritingLib::EMPLOYEE_CLASS, $eThirdPartyEmployee);

			$this->assertEquals([], $written['written'], $regime.' : rien ne s\'écrit deux fois');
			$this->assertEquals([$eProofBatch['id'], $eProofUnit['id']], array_keys($written['ignored']), $regime.' : les deux pièces sont comptées');
			$this->assertEquals(2 + ($hasVat ? 1 : 0), count($this->getWritten($eProofBatch)), $regime.' : les écritures de la pièce restent les siennes');

		});

	}

	/**
	 * « Un associé » : la pièce écrite par lot porte les écritures de sa jumelle saisie depuis la page, son règlement
	 * au compte courant de l'associé compris.
	 */
	public function testWriteWithTheAssociatePayerEqualsTheUnitSave(): void {

		if($this->assertDecorPresent(WithoutProofLib::getKind($this->getFinancialYear()) !== WithoutProofLib::INDIVIDUAL, 'l\'exercice de la structure '.static::STRUCTURE.' a des associés') === FALSE) {
			return;
		}

		$this->eachBatchRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear, \thirdParty\ThirdParty $eThirdPartySupplier, \thirdParty\ThirdParty $eThirdPartyEmployee) {

			if($this->requireAccount(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) === FALSE) {
				return;
			}

			$eThirdPartyAssociate = $this->createThirdPartyByName('Associé du décor '.uniqid());
			\account\AccountLib::getOrCreateAssociate($eThirdPartyAssociate, $eFinancialYear);

			$ePattern = $this->createPattern([$this->getLineFull(100)]);

			$eProofUnit = $this->createProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], $eThirdPartySupplier);
			$eProofBatch = $this->createProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], $eThirdPartySupplier);

			// « Payé le » du panneau : un paiement à part de la facture à l'engagement seulement, à la date du justificatif
			$checked = WritingBatchLib::check($this->getStructureBatch(), WritingBatchLib::getByIds([$eProofBatch['id']]), $ePattern, WritingLib::ASSOCIATE, $eThirdPartyAssociate);
			$this->assertEquals(
				$eFinancialYear->isAccrualEnabled() ? [$eProofBatch['id'] => $eProofBatch['date']] : [],
				$checked['paidAt'],
				$regime.' : la date du paiement à part que le panneau montre'
			);

			$checked = WritingBatchLib::check($this->getStructureBatch(), WritingBatchLib::getByIds([$eProofBatch['id']]), $ePattern, WritingLib::EMPLOYEE_CLASS, $eThirdPartyEmployee);
			$this->assertEquals([], $checked['paidAt'], $regime.' : un salarié n\'enregistre aucun paiement à part');

			// En trésorerie, la charge prend la date du paiement : rien ne s'enregistre à part
			$accountingType = $eFinancialYear['accountingType'];
			$this->setAccountingType(\financialYear\FinancialYear::CASH);
			$this->eFinancialYearBatch = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

			$checked = WritingBatchLib::check($this->getStructureBatch(), WritingBatchLib::getByIds([$eProofBatch['id']]), $ePattern, WritingLib::ASSOCIATE, $eThirdPartyAssociate);
			$this->assertEquals([$eProofBatch['id']], array_keys($checked['treated']), $regime.', trésorerie : la pièce reste traitée');
			$this->assertEquals([], $checked['paidAt'], $regime.', trésorerie : aucun paiement à part');

			$this->setAccountingType($accountingType);
			$this->eFinancialYearBatch = $eFinancialYear;

			$action = $this->runPage('doCreate', 'POST', $this->getUnitInputAssociate($eProofUnit, $ePattern, $eThirdPartyAssociate, $eFinancialYear, $hasVat));

			$this->assertTrue($action instanceof \RedirectAction, $regime.' : la saisie unitaire s\'enregistre');

			$written = WritingBatchLib::write($this->getStructureBatch(), [$eProofBatch['id']], $ePattern, WritingLib::ASSOCIATE, $eThirdPartyAssociate);

			$this->assertEquals(['refusal' => NULL, 'written' => [$eProofBatch['id']], 'ignored' => []], array_diff_key($written, ['hashes' => TRUE]), $regime.' : la pièce s\'écrit par lot');
			$this->assertEquals($this->getHashes($eProofBatch), $this->sorted($written['hashes']), $regime.' : le lot rend la facture et son règlement, pour le lien vers le livre journal');
			$this->assertEquals($this->getWritten($eProofUnit), $this->getWritten($eProofBatch), $regime.' : les mêmes écritures que la saisie unitaire');
			$this->assertEquals($this->getSettlement($eProofUnit), $this->getSettlement($eProofBatch), $regime.' : le même règlement par l\'associé');
			$this->assertTrue($this->getSettlement($eProofBatch) !== [], $regime.' : un règlement au compte courant de l\'associé');

		});

	}

	/**
	 * La grille que poste la saisie sous « Un associé », écrite à la main comme `AssociatePayer::getInput()` : à
	 * l'engagement, la ligne du payeur au fournisseur et l'associé qui le règle ; en trésorerie, la grille sans ligne du
	 * payeur, que l'enregistrement crée au compte courant.
	 */
	private function getUnitInputAssociate(Proof $eProof, \journal\Pattern $ePattern, \thirdParty\ThirdParty $eThirdPartyAssociate, \financialYear\FinancialYear $eFinancialYear, bool $hasVat): array {

		$eProofRead = WritingLib::getProof($eProof['id']);
		$isSettlement = WritingLib::isAssociateSettlement($eFinancialYear, $eProofRead, WritingLib::ASSOCIATE);
		$supplier = \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS;

		$input = $this->getUnitInput($eProof, $ePattern, $eThirdPartyAssociate, $hasVat);
		$input['paidBy'] = WritingLib::ASSOCIATE;
		$input['paidAt'] = (string)$eProofRead['date'];
		$input['associate'] = [0 => (string)$eThirdPartyAssociate['id']];

		if($isSettlement) {
			$input['accountNumber'][0] = $supplier;
			$input['accountLabel'][0] = $eProofRead['thirdParty']->getSupplierAccountLabel();
			$input['thirdParty'][0] = (string)$eProofRead['thirdParty']['id'];
		} else {
			$input['accountNumber'][0] = \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS;
			$input['accountLabel'][0] = WritingLib::getAssociateLine($eThirdPartyAssociate, $eFinancialYear)['accountLabel'];
		}

		return $input;

	}

	/** Les écritures au compte courant de l'associé qui portent le numéro de la pièce, quel que soit leur groupe. */
	/** Les groupes que porte le numéro de la pièce : la facture, et le règlement par l'associé quand il y en a un. */
	private function getHashes(Proof $eProof): array {

		return $this->sorted(\journal\Operation::model()
			->select(['hash'])
			->whereDocument($eProof['number'])
			->getCollection()
			->getColumn('hash'));

	}

	private function sorted(array $hashes): array {

		$hashes = array_values(array_unique($hashes));
		sort($hashes);

		return $hashes;

	}

	private function getSettlement(Proof $eProof): array {

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'type', 'amount', 'date', 'description'])
			->whereDocument($eProof['number'])
			->whereAccountLabel('LIKE', \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS.'%')
			->sort(['id' => SORT_ASC])
			->getCollection();

		return array_values($cOperation->makeArray(fn(\journal\Operation $eOperation) => [
			'accountLabel' => $eOperation['accountLabel'],
			'type' => $eOperation['type'],
			'amount' => (float)$eOperation['amount'],
			'date' => $eOperation['date'],
			'description' => $eOperation['description'],
		]));

	}

	/** La trame qui autoliquide bascule la pièce par lot comme depuis la fiche. */
	public function testWriteSwitchesTheAutoLiquidation(): void {

		$this->eachBatchRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear, \thirdParty\ThirdParty $eThirdPartySupplier, \thirdParty\ThirdParty $eThirdPartyEmployee) {

			$eProof = $this->createProof(100.0, [['rate' => 0, 'base' => 100.0, 'amount' => 0.0]], $eThirdPartySupplier);

			$written = WritingBatchLib::write($this->getStructureBatch(), [$eProof['id']], $this->createPattern([$this->getLineAutoLiquidation()]), WritingLib::EMPLOYEE_CLASS, $eThirdPartyEmployee);

			$this->assertEquals([$eProof['id']], $written['written'], $regime.' : la pièce s\'écrit');
			$this->assertTrue(WritingLib::getProof($eProof['id'])->isAutoLiquidated(), $regime.' : la pièce est autoliquidée en base');
			$this->assertTrue(WritingLib::getProof($eProof['id'])['edited']->value(Proof::VAT), $regime.' : comme une correction de la fiche');

			$rules = array_column($this->getWritten($eProof), 'vatRule');

			if($hasVat) {
				$this->assertTrue(in_array(\journal\Operation::VAT_AUTO_LIQUIDATION, $rules, TRUE), $regime.' : la charge en autoliquidation');
			} else {
				$this->assertTrue(in_array(\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS, array_map(fn(array $line) => mb_substr($line['accountLabel'], 0, 4), $this->getWritten($eProof)), TRUE), $regime.' : la TVA due en franchise');
			}

		});

	}

	/** « Pas encore payé » : la facture reste due au fournisseur, sur son compte. */
	public function testWriteWithTheSupplierPayer(): void {

		$this->eachBatchRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear, \thirdParty\ThirdParty $eThirdPartySupplier, \thirdParty\ThirdParty $eThirdPartyEmployee) {

			if($this->requireAccount(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) === FALSE) {
				return;
			}

			$eProof = $this->createProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], $eThirdPartySupplier);

			$written = WritingBatchLib::write($this->getStructureBatch(), [$eProof['id']], $this->createPattern([$this->getLineFull(100)]), \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, new \thirdParty\ThirdParty());

			$this->assertEquals([$eProof['id']], $written['written'], $regime.' : la pièce s\'écrit');

			$cOperationSupplier = \journal\Operation::model()
				->select(['thirdParty', 'type', 'amount'])
				->whereHash(Operation::model()->select(['hash'])->whereProof($eProof)->get()['hash'])
				->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS.'%')
				->getCollection();

			$this->assertEquals(1, $cOperationSupplier->count(), $regime.' : une ligne au fournisseur');
			$this->assertTrue($cOperationSupplier->first()['thirdParty']->is($eThirdPartySupplier), $regime.' : à son nom');
			$this->assertEquals([\journal\Operation::CREDIT, 120.0], [$cOperationSupplier->first()['type'], (float)$cOperationSupplier->first()['amount']], $regime.' : au crédit, du TTC');

		});

	}

	public function testBatchRefusals(): void {

		$this->eachBatchRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear, \thirdParty\ThirdParty $eThirdPartySupplier, \thirdParty\ThirdParty $eThirdPartyEmployee) {

			$cProof = WritingBatchLib::getByIds([$this->createProof(120.0, [], $eThirdPartySupplier)['id']]);
			$ePattern = $this->createPattern([$this->getLineFull(100)]);
			$eStructure = $this->getStructureBatch();

			$cProofOver = new \Collection();

			for($id = 1; $id <= WritingBatchLib::LIMIT + 1; $id++) {
				$cProofOver[$id] = new Proof(['id' => $id]);
			}

			$this->assertEquals(WritingBatchLib::BATCH_LIMIT, WritingBatchLib::getBatchRefusal($eStructure, $cProofOver, $ePattern, WritingLib::EMPLOYEE_CLASS, $eThirdPartyEmployee), $regime.' : au-delà du plafond');
			$this->assertEquals(WritingBatchLib::BATCH_EMPTY, WritingBatchLib::getBatchRefusal($eStructure, new \Collection(), $ePattern, WritingLib::EMPLOYEE_CLASS, $eThirdPartyEmployee), $regime.' : sans pièce');
			$this->assertEquals(WritingBatchLib::BATCH_PATTERN, WritingBatchLib::getBatchRefusal($eStructure, $cProof, new \journal\Pattern(), WritingLib::EMPLOYEE_CLASS, $eThirdPartyEmployee), $regime.' : sans trame');
			$this->assertEquals(WritingBatchLib::BATCH_PAYER_THIRD_PARTY, WritingBatchLib::getBatchRefusal($eStructure, $cProof, $ePattern, WritingLib::EMPLOYEE_CLASS, new \thirdParty\ThirdParty()), $regime.' : un salarié sans son tiers');
			$this->assertEquals(WritingBatchLib::BATCH_PAYER, WritingBatchLib::getBatchRefusal($eStructure, $cProof, $ePattern, WritingLib::CASHFLOW, new \thirdParty\ThirdParty()), $regime.' : jamais une opération bancaire');
			$this->assertEquals(NULL, WritingBatchLib::getBatchRefusal($eStructure, $cProof, $ePattern, WritingLib::EMPLOYEE_CLASS, $eThirdPartyEmployee), $regime.' : le lot se juge pièce par pièce');

		});

	}

	/** Les droits de la saisie unitaire : qui ne fait que voir la comptabilité est refusé avant tout calcul. */
	public function testRightsAreThoseOfTheUnitSave(): void {

		$this->eachBatchRegime(function(string $regime, bool $hasVat, \financialYear\FinancialYear $eFinancialYear, \thirdParty\ThirdParty $eThirdPartySupplier, \thirdParty\ThirdParty $eThirdPartyEmployee) {

			$eProof = $this->createProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], $eThirdPartySupplier);
			$ePattern = $this->createPattern([$this->getLineFull(100)]);

			$this->connectAs(\structure\Role::LIMITED);

			$eStructure = \structure\StructureLib::getById($this->eStructure['id']);
			$eStructure['eFinancialYear'] = $eFinancialYear;

			try {
				WritingBatchLib::write($eStructure, [$eProof['id']], $ePattern, WritingLib::EMPLOYEE_CLASS, $eThirdPartyEmployee);
				$refused = FALSE;
			} catch(\NotAllowedAction) {
				$refused = TRUE;
			}

			$this->connectAuthor();

			$this->assertTrue($refused, $regime.' : un rôle qui ne fait que voir la comptabilité est refusé');
			$this->assertFalse(WritingLib::getProof($eProof['id'])['written'], $regime.' : sans rien écrire');

		});

	}

	/**
	 * Une structure sans exercice ouvert : la barre ne propose pas « Créer les écritures », comme la fiche ne propose
	 * pas la saisie unitaire, et le panneau comme son écriture refusent avant de lire les payeurs. Sans aucun exercice,
	 * ceux-ci se lisaient dans le plan générique et levaient sur leur type. Le cas ne dépend d'aucun régime : sans
	 * exercice ouvert, il n'y en a aucun où écrire.
	 */
	public function testWithoutOpenFinancialYearTheBatchIsRefused(): void {

		if($this->assertDecorPresent($this->getFinancialYear()->notEmpty(), 'la structure '.static::STRUCTURE.' porte un exercice ouvert') === FALSE) {
			return;
		}

		$eProof = $this->createProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], $this->createThirdPartyByName('Fournisseur du décor '.uniqid()));
		$ePattern = $this->createPattern([$this->getLineFull(100)]);

		$input = ['ids' => [$eProof['id']], 'pattern' => (string)$ePattern['id']];

		$this->assertTrue(Proof::acceptBatchWriting($this->getStructureLoaded()), 'avec un exercice ouvert, la barre propose « Créer les écritures »');

		// Sans ClosingLib::closeFinancialYear() : le cas veut seulement qu'aucun exercice ne soit ouvert, et la clôture écrirait les à-nouveaux
		\financialYear\FinancialYear::model()
			->whereStatus(\financialYear\FinancialYear::OPEN)
			->update(['status' => \financialYear\FinancialYear::CLOSE]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->assertFalse(Proof::acceptBatchWriting($this->getStructureLoaded()), 'exercices clos, la barre ne propose pas « Créer les écritures »');
		$this->assertTrue($this->runPage('writing', 'GET', $input, 'proof/batch') instanceof \NotExpectedAction, 'exercices clos, le panneau refuse');

		// Sans FinancialYearLib::delete(), qui ne retire qu'un exercice sans écriture : le cas pose la structure qui n'en a
		// encore ouvert aucun, comme au premier jour de sa comptabilité
		\financialYear\FinancialYear::model()
			->whereId('>', 0)
			->delete();

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->assertTrue($this->getStructureLoaded()['eFinancialYear']->empty(), 'la structure n\'a plus aucun exercice');
		$this->assertFalse(Proof::acceptBatchWriting($this->getStructureLoaded()), 'sans exercice, la barre ne propose pas « Créer les écritures »');
		$this->assertTrue($this->runPage('writing', 'GET', $input, 'proof/batch') instanceof \NotExpectedAction, 'sans exercice, le panneau refuse avant de lire les payeurs');
		$this->assertTrue($this->runPage('doWriting', 'POST', $input + ['paidBy' => WritingLib::EMPLOYEE_CLASS], 'proof/batch') instanceof \NotExpectedAction, 'sans exercice, l\'écriture refuse');

		$this->assertFalse(WritingLib::getProof($eProof['id'])['written'], 'rien n\'est écrit');
		$this->assertEquals(0, Operation::model()->whereProof($eProof)->count(), 'aucune écriture ne porte la pièce');

	}

	/** La structure telle qu'une page la charge, ses exercices relus (`StructureLib::loadAccounting()`). */
	private function getStructureLoaded(): \structure\Structure {

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		\structure\StructureLib::loadAccounting($eStructure);

		return $eStructure;

	}

	/**
	 * Chaque cas dans les quatre régimes : au livre des recettes, la vérification ignore toute pièce, et le cas
	 * s'arrête là.
	 */
	private function eachBatchRegime(\Closure $scenario): void {

		if(
			$this->requireAccount(self::ACCOUNT_CHARGE) === FALSE or
			$this->requireAccount(WritingLib::EMPLOYEE_CLASS) === FALSE
		) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear, $scenario) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$eFinancialYearRegime = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);
			$this->eFinancialYearBatch = $eFinancialYearRegime;

			$eThirdPartySupplier = $this->createThirdPartyByName('Fournisseur du décor '.uniqid());
			$eThirdPartyEmployee = $this->createThirdPartyByName('Salarié du décor '.uniqid());

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {

				$eProof = $this->createProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], $eThirdPartySupplier);

				$checked = WritingBatchLib::check($this->getStructureBatch(), WritingBatchLib::getByIds([$eProof['id']]), $this->createPattern([$this->getLineFull(100)]), WritingLib::EMPLOYEE_CLASS, $eThirdPartyEmployee);

				$this->assertEquals([$eProof['id'] => WritingBatchLib::CASH_RECEIPTS], array_map(fn(array $ignored) => $ignored['reason'], $checked['ignored']), $regime.' : le livre des recettes ne saisit pas de pièce');

				return;

			}

			$scenario($regime, $hasVat, $eFinancialYearRegime, $eThirdPartySupplier, $eThirdPartyEmployee);

		});

	}

	private \financialYear\FinancialYear $eFinancialYearBatch;

	/** La structure telle que la page la charge, avec l'exercice affiché (`StructureLib::load()`). */
	private function getStructureBatch(): \structure\Structure {

		$eStructure = $this->getStructureFull();
		$eStructure['eFinancialYear'] = $this->eFinancialYearBatch;

		return $eStructure;

	}

	/**
	 * Une facture d'achat telle que la lecture la laisse, posée par `ProofLib::update()` comme `ReadLib::write()`
	 * écrit ce qu'elle a relevé, avec un numéro propre : deux pièces du même numéro et du même tiers se disent écrites
	 * l'une par l'autre (`WritingLib::getOperationByNumber()`).
	 */
	private function createProof(?float $amount, array $vatByRate, \thirdParty\ThirdParty $eThirdParty, string $nature = Proof::INVOICE): Proof {

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['nature'] = $nature;
		$eProof['direction'] = Proof::IN;
		$eProof['number'] = 'F-'.uniqid();
		$eProof['thirdParty'] = $eThirdParty;
		$eProof['date'] = $this->getFinancialYear()['startDate'];
		$eProof['amount'] = $amount;
		$eProof['vatByRate'] = $vatByRate;
		$eProof['currency'] = 'EUR';

		ProofLib::update($eProof, ['reading', 'nature', 'direction', 'number', 'thirdParty', 'date', 'amount', 'vatByRate', 'currency']);

		return $eProof;

	}

	private function getLineFull(?int $vatCoefficient): array {

		return [
			'accountNumber' => self::ACCOUNT_CHARGE,
			'amountMode' => \journal\PatternLine::FULL,
			'vatRate' => ($vatCoefficient === NULL) ? NULL : '20',
			'vatCoefficient' => ($vatCoefficient === NULL) ? NULL : (string)$vatCoefficient,
			'vatRule' => ($vatCoefficient === NULL) ? NULL : \journal\PatternLine::VAT_STD,
		];

	}

	private function getLineAutoLiquidation(): array {
		return ['vatRule' => \journal\PatternLine::VAT_AUTO_LIQUIDATION] + $this->getLineFull(100);
	}

	/** Une trame d'achat comme l'écran la crée, chaque ligne au débit. */
	private function createPattern(array $lines): \journal\Pattern {

		$input = [
			'name' => 'Trame du décor '.uniqid(),
			'privateShare' => NULL,
			'privateAccountNumber' => NULL,
			'privateAccountLabel' => NULL,
		];

		foreach($lines as $index => $line) {

			$line += [
				'accountLabel' => \account\AccountLabelLib::pad($line['accountNumber']),
				'type' => \journal\Operation::DEBIT,
			];

			foreach(['accountNumber', 'accountLabel', 'description', 'type', 'amountMode', 'amountValue', 'amountFixed', 'vatRate', 'vatCoefficient', 'vatRule'] as $property) {
				$input[$property][$index] = $line[$property] ?? NULL;
			}

			$input['lineId'][$index] = '';

		}

		$fw = new \FailWatch();

		$ePattern = new \journal\Pattern();
		$ePattern->build(\journal\PatternLib::getPropertiesCreate('fromOperations'), $input);

		$this->assertEquals([], array_column($fw->get(), 1), 'la trame du décor est acceptée');

		\journal\PatternLib::create($ePattern);

		return \journal\PatternLib::getById($ePattern['id']);

	}

	/**
	 * La grille que le formulaire de la saisie poste pour une facture de 120 € à 20 %, payée par un salarié, une
	 * fois la trame choisie : la contrepartie au 421 du salarié, puis la charge au compte de la trame, avec sa
	 * TVA chez une structure assujettie. Écrite ici à la main, champ par champ, comme les autres cas de la saisie, sur
	 * ce que la grille rendue montre avant tout geste
	 * (`WritingPattern::getCreateInput()`), et non par `WritingBatchLib::getInput()` qu'elle doit égaler.
	 */
	private function getUnitInput(Proof $eProof, \journal\Pattern $ePattern, \thirdParty\ThirdParty $eThirdPartyEmployee, bool $hasVat): array {

		$date = $this->getFinancialYear()['startDate'];
		$description = WritingLib::getDescription(WritingLib::convert(WritingLib::getProof($eProof['id'])));

		$input = [
			'proof' => (string)$eProof['id'],
			'paidBy' => WritingLib::EMPLOYEE_CLASS,
			'pattern' => (string)$ePattern['id'],
			'financialYear' => (string)$this->getFinancialYear()['id'],
			'journalCode' => (string)$this->getJournalCode(-120.0)['id'],
		];

		$rows = [
			[WritingLib::EMPLOYEE_CLASS, \journal\Operation::CREDIT, 120.0, '0', '0', (string)$eThirdPartyEmployee['id']],
			$hasVat ?
				[self::ACCOUNT_CHARGE, \journal\Operation::DEBIT, 100.0, '20', '20', (string)$eProof['thirdParty']['id']] :
				[self::ACCOUNT_CHARGE, \journal\Operation::DEBIT, 120.0, '0', '0', (string)$eProof['thirdParty']['id']],
		];

		foreach($rows as $index => [$account, $type, $amount, $vatRate, $vatValue, $thirdParty]) {

			$input['date'][$index] = $date;
			$input['accountNumber'][$index] = $account;
			$input['accountLabel'][$index] = \account\AccountLabelLib::pad($account);
			$input['description'][$index] = $description;
			$input['document'][$index] = $eProof['number'];
			$input['thirdParty'][$index] = $thirdParty;
			$input['type'][$index] = $type;
			$input['amount'][$index] = (string)$amount;

			// La règle s'affiche au rendu de la grille, sans que le JS la change : aucune sur la ligne du payeur, que le
			// formulaire poste vide, celle du compte de la trame sur la charge
			if($hasVat) {
				$input['vatRate'][$index] = $vatRate;
				$input['vatValue'][$index] = $vatValue;
				$input['vatRule'][$index] = ($index === 0) ? '' : \journal\Operation::VAT_STD_DEDUCTIBLE;
			}

		}

		return $input;

	}

	/**
	 * Les écritures que la pièce a fait naître, sans ce qui les distingue d'une jumelle : le groupe, la pièce et
	 * les tiers de la pièce comme du payeur, posés par le décor de chaque cas.
	 *
	 * @return array<array{accountLabel: string, type: string, amount: float, vatRate: float, vatRule: ?string, date: string, journalCode: ?int}>
	 */
	private function getWritten(Proof $eProof): array {

		$cProofOperation = Operation::model()
			->select(['hash'])
			->whereProof($eProof)
			->getCollection();

		if($cProofOperation->empty()) {
			return [];
		}

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'type', 'amount', 'vatRate', 'vatRule', 'date', 'journalCode', 'description'])
			->whereHash('IN', $cProofOperation->getColumn('hash'))
			->sort(['id' => SORT_ASC])
			->getCollection();

		return array_values($cOperation->makeArray(fn(\journal\Operation $eOperation) => [
			'accountLabel' => $eOperation['accountLabel'],
			'type' => $eOperation['type'],
			'amount' => (float)$eOperation['amount'],
			'vatRate' => (float)$eOperation['vatRate'],
			'vatRule' => $eOperation['vatRule'],
			'date' => $eOperation['date'],
			'journalCode' => $eOperation['journalCode']['id'] ?? NULL,
			'description' => $eOperation['description'],
		]));

	}

	private function setRegime(\financialYear\FinancialYear $eFinancialYear, string $accountingMode, bool $hasVat): void {

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) ? \financialYear\FinancialYear::CASH : \financialYear\FinancialYear::ACCRUAL,
		]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		\structure\ConfigurationHistory::model()
			->whereStructure($this->eStructure)
			->whereField('hasVat')
			->delete();
		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', $hasVat, $eFinancialYear['startDate']);

	}

}
?>
