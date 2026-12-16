<?php
namespace journal;

/**
 * Rattacher des écritures existantes à une opération bancaire n'écrit que la contrepartie de banque. En comptabilité,
 * le rattachement est refusé quand il laisse les groupes plus déséquilibrés qu'il ne les a trouvés
 * (`OperationLib::validateAttach()`, décision du 2026-11-10), avec l'écart que le livre journal annonce, comme la
 * saisie (`UnbalancedEntry`). Le cas qui l'a fait naître : un groupe déjà équilibré, rattaché, recevait une seconde
 * ligne de banque. Au livre des recettes, une dépense saisie sans contrepartie se rattache comme avant.
 *
 * Le même fichier éprouve la liste du panneau : la recherche ne choisit que la ligne qui représente un groupe,
 * jamais le solde qui le rend candidat, et l'option « Rattacher des écritures existantes », que la liste des
 * opérations bancaires ne propose en comptabilité que lorsqu'un groupe reste à solder.
 *
 * Décor : F5, exercice ouvert du jour du test, son régime et l'assujettissement posés tour à tour dans la
 * transaction. La recherche passe par l'index plein texte, qui ne voit pas les lignes posées dans la transaction :
 * elle lit le groupe d'à-nouveaux que le décor de F5 porte dans cet exercice.
 *
 * Lancement : dev/test package=journal file=UnbalancedAttach
 */
class UnbalancedAttachTest extends \bank\BankFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	private const ACCOUNT_CHARGE = '6063';
	private const ACCOUNT_SUPPLIER = '401';
	private const ACCOUNT_CAPITAL = '101';

	/** Un mot de la ligne de capital des à-nouveaux de F5, indexé : le décor l'a écrit hors de toute transaction. */
	private const SEARCH_RETAINED = 'Capital';

	private function requireAttachDecor(): bool {

		return (
			$this->requireAccount(\account\AccountSetting::BANK_ACCOUNT_CLASS) and
			$this->requireAccount(self::ACCOUNT_CHARGE) and
			$this->requireAccount(self::ACCOUNT_SUPPLIER) and
			$this->requireAccount(self::ACCOUNT_CAPITAL) and
			$this->assertDecorPresent($this->getJournalCode(-1.0)->notEmpty(), 'le journal des achats de F5')
		);

	}

	public function testTheAttachRefusesWhatTheJournalAnnounces(): void {

		if($this->requireAttachDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYear) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			// Le cas d'origine : un groupe équilibré qui porte déjà sa banque reçoit une seconde ligne de banque
			$cOperationBalanced = $this->createGroup(JournalSetting::HASH_LETTER_WRITE, [
				[self::ACCOUNT_CHARGE, Operation::DEBIT, 21.37],
				[self::ACCOUNT_SUPPLIER, Operation::CREDIT, 21.37],
			]);

			if($isCashReceipts) {
				$this->assertAttached($label.', groupe équilibré au livre des recettes', [-21.37], $cOperationBalanced);
			} else {
				$this->assertRefused($label.', groupe équilibré', 'attach.unbalanced', [-21.37], $cOperationBalanced);
			}

			$this->assertAttached($label.', charge rattachée à son montant', [-100.0], $this->createCharge(100.0));
			$this->assertAttached($label.', charge rattachée à un premier prélèvement, l\'écart se réduit', [-60.0], $this->createCharge(100.0));
			$this->assertAttached($label.', charge rattachée à deux prélèvements d\'un geste', [-120.0, -80.0], $this->createCharge(200.0));

			if($isCashReceipts) {
				$this->assertAttached($label.', prélèvement plus gros que la dépense au livre des recettes', [-250.0], $this->createCharge(100.0));
			} else {
				$this->assertRefused($label.', prélèvement plus gros que la charge', 'attach.unbalancedIncreased', [-250.0], $this->createCharge(100.0));
			}

			// Plusieurs groupes choisis : l'écart avant est la somme des écarts de chacun
			$this->assertAttached($label.', deux charges soldées par un prélèvement', [-100.0], $this->createCharge(70.0), $this->createCharge(30.0));

			if($isCashReceipts === FALSE) {
				$this->assertRefused($label.', deux charges et un prélèvement trop gros', 'attach.unbalancedIncreased', [-250.0], $this->createCharge(70.0), $this->createCharge(30.0));
			}

			// Un groupe d'à-nouveaux n'est pas annoncé, mais il quitte sa lettre au rattachement : jugé après comme les autres
			$cOperationRetained = $this->createGroup(JournalSetting::HASH_LETTER_RETAINED, [
				[self::ACCOUNT_CAPITAL, Operation::CREDIT, 500.0],
			]);

			if($isCashReceipts) {
				$this->assertAttached($label.', à-nouveaux au livre des recettes', [400.0], $cOperationRetained);
			} else {
				$this->assertRefused($label.', à-nouveaux rattachés à un montant qui ne les solde pas', 'attach.unbalanced', [400.0], $cOperationRetained);
			}

		});

	}

	/**
	 * Le panneau propose une ligne qui correspond au texte, dans un groupe vraiment déséquilibré : le groupe
	 * d'à-nouveaux de F5 est équilibré, et sa ligne de capital répond à la recherche. Avant la correction, la
	 * recherche sommait ses seules lignes trouvées, et le groupe était proposé.
	 */
	public function testTheSearchDoesNotRebalanceTheGroups(): void {

		if($this->requireAttachDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$this->setRegime($eFinancialYear, \financialYear\FinancialYear::ACCOUNTING, TRUE);

		$eOperationCapital = Operation::model()
			->select(['id', 'hash', 'amount'])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel(\account\AccountLabelLib::pad(self::ACCOUNT_CAPITAL))
			->whereHash('LIKE', '%'.JournalSetting::HASH_LETTER_RETAINED)
			->whereDescription('LIKE', self::SEARCH_RETAINED.'%')
			->get();

		if($this->assertDecorPresent($eOperationCapital->notEmpty() and OperationLib::getAmountLeftToAttach(OperationLib::getByHash($eOperationCapital['hash'])) === 0.0, 'le groupe d\'à-nouveaux équilibré de F5 et sa ligne de capital') === FALSE) {
			return;
		}

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -10.0, 'Recherche du rattachement');

		$this->assertFalse($this->search($eCashflow, self::SEARCH_RETAINED)->offsetExists($eOperationCapital['hash']), 'un groupe équilibré n\'est pas proposé, même quand une de ses lignes répond à la recherche');

		// Sans build() : le cas déséquilibre une ligne du décor dans la transaction, sans toucher à son libellé indexé
		Operation::model()
			->whereId($eOperationCapital['id'])
			->update(['amount' => $eOperationCapital['amount'] - 1000.0]);

		$this->assertTrue($this->search($eCashflow, self::SEARCH_RETAINED)->offsetExists($eOperationCapital['hash']), 'le même groupe déséquilibré est proposé, la recherche le trouve par sa ligne');
		$this->assertFalse($this->search($eCashflow, 'zzzzintrouvable')->offsetExists($eOperationCapital['hash']), 'et une recherche qui ne le trouve pas l\'écarte');

	}

	/** « Rattacher des écritures existantes » ne se propose en comptabilité que lorsqu'un groupe reste à solder. */
	public function testTheOptionNeedsAGroupToSettle(): void {

		if($this->requireAttachDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYear) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertTrue($this->hasOperationForAttach($eFinancialYear), $label.' : le livre des recettes propose toujours le rattachement');
				return;
			}

			if(OperationLib::countUnbalanced($eFinancialYear) === 0) {
				$this->assertFalse($this->hasOperationForAttach($eFinancialYear), $label.' : sans groupe à solder, le rattachement ne se propose pas');
			}

			$this->createCharge(100.0);

			$this->assertTrue($this->hasOperationForAttach($eFinancialYear), $label.' : une charge sans contrepartie le fait proposer');

		});

	}

	/**
	 * Le livre journal ne propose « Rattacher à une opération bancaire » en comptabilité que sur un groupe à
	 * solder : sur un groupe soldé, la contrepartie de banque le déséquilibrerait et le rattachement serait refusé.
	 * Le groupe tenu dans un journal de bilan n'y fait pas exception, comme au panneau de la banque
	 * (`getForAttachHashes()`), bien que validateAttach() l'accepte. Le livre des recettes propose le geste sur
	 * toute écriture sans lien bancaire.
	 */
	public function testTheJournalOffersTheAttachOnAGroupToSettle(): void {

		$eJournalCodeBilan = JournalCodeLib::getForBilan()->first();

		if(
			$this->requireAttachDecor() === FALSE or
			$this->assertDecorPresent($eJournalCodeBilan !== NULL, 'un journal de bilan dans F5') === FALSE
		) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYear, $eJournalCodeBilan) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$this->assertTrue($this->acceptAttachCashflow($this->createCharge(100.0)), $label.' : une charge sans contrepartie est proposée');

			$cOperationBalanced = $this->createGroup(JournalSetting::HASH_LETTER_WRITE, [
				[self::ACCOUNT_CHARGE, Operation::DEBIT, 21.37],
				[self::ACCOUNT_SUPPLIER, Operation::CREDIT, 21.37],
			]);

			$cOperationWithBank = $this->createGroup(JournalSetting::HASH_LETTER_WRITE, [
				[self::ACCOUNT_CHARGE, Operation::DEBIT, 40.0],
				[\account\AccountSetting::BANK_ACCOUNT_CLASS, Operation::CREDIT, 40.0],
			]);

			$cOperationBilan = $this->createGroup(JournalSetting::HASH_LETTER_WRITE, [
				[self::ACCOUNT_CAPITAL, Operation::DEBIT, 50.0],
				[self::ACCOUNT_SUPPLIER, Operation::CREDIT, 50.0],
			], $eJournalCodeBilan);

			$this->assertEquals($isCashReceipts, $this->acceptAttachCashflow($cOperationBalanced), $label.' : un groupe équilibré sans lien bancaire '.($isCashReceipts ? 'est' : 'n\'est pas').' proposé');
			$this->assertEquals($isCashReceipts, $this->acceptAttachCashflow($cOperationWithBank), $label.' : un groupe qui porte son 512 non lié '.($isCashReceipts ? 'est' : 'n\'est pas').' proposé');
			$this->assertEquals($isCashReceipts, $this->acceptAttachCashflow($cOperationBilan), $label.' : un groupe équilibré d\'un journal de bilan '.($isCashReceipts ? 'est' : 'n\'est pas').' proposé');

			if($isCashReceipts === FALSE) {
				$this->assertRefused($label.', groupe qui porte son 512 non lié', 'attach.unbalanced', [-40.0], $cOperationWithBank);
			}

		});

	}

	/**
	 * Au livre des recettes, le cahier de caisse écrit une vente sans contrepartie : le groupe est déséquilibré,
	 * mais c'est le cahier qui le solde. Rattaché, il sortait du cahier pour le groupe de la banque, qui
	 * comptait une seconde fois ce que le cahier porte déjà (vente n°767 d'une structure, le 2026-11-17). Ni la
	 * liste du panneau, ni la roue de l'écriture, ni la validation ne le prennent, dans aucun régime.
	 */
	public function testTheAttachLeavesTheRegisterSales(): void {

		if($this->requireAttachDecor() === FALSE or $this->requireAccount((string)\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS) === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$eRegister = $this->createRegisterOpen();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYear, $eRegister) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$cOperationSale = $this->createGroup(JournalSetting::HASH_LETTER_WRITE, [
				[(string)\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS, Operation::CREDIT, 43.82],
			]);

			$hash = $cOperationSale->first()['hash'];

			// Sans build() : la ligne du cahier porte le groupe que son import a écrit, ce que seul l'import pose
			$eCash = new \cash\Cash([
				'register' => $eRegister,
				'date' => \Clock::date(),
				'type' => \cash\Cash::CREDIT,
				'source' => \cash\Cash::SELL_SALE,
				'amountIncludingVat' => 43.82,
				'accountingHash' => $hash,
				'status' => \cash\Cash::VALID,
				'createdAt' => \Clock::datetime(),
			]);

			\cash\Cash::model()->insert($eCash);

			$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, 43.82, 'Virement du versement');

			$this->assertFalse(in_array($hash, $this->search($eCashflow, '')->getColumn('hash')), $label.' : la liste du panneau ne propose pas la vente du cahier');
			$this->assertFalse($this->acceptAttachCashflow($cOperationSale), $label.' : la roue de l\'écriture ne propose pas le rattachement');
			$this->assertRefused($label.', vente du cahier', 'attach.cash', [43.82], $cOperationSale);

		});

	}

	/** Ce que la roue d'une écriture demande, sur l'écriture relue par getByHash(), dans la sélection que chargent aussi les listes. */
	private function acceptAttachCashflow(\Collection $cOperationGroup): bool {

		return OperationLib::getByHash($cOperationGroup->first()['hash'])->first()->acceptAttachCashflow();

	}

	private function hasOperationForAttach(\financialYear\FinancialYear $eFinancialYear): bool {

		$cFinancialYear = new \Collection([$eFinancialYear]);
		OperationLib::fillForAttach($cFinancialYear);

		return $cFinancialYear->first()['hasOperationForAttach'];

	}

	private function search(\bank\Cashflow $eCashflow, string $query): \Collection {

		return OperationLib::getForAttachQuery($eCashflow, new \Search([
			'query' => $query,
			'thirdParty' => new \thirdParty\ThirdParty(),
			'excludedOperationIds' => [],
			'excludedPrefix' => [],
		]));

	}

	/**
	 * Un rattachement accepté, que le panneau qui le calcule promettait, laisse en comptabilité le livre
	 * journal annoncer au plus autant de groupes qu'avant. Le livre des recettes n'en promet rien : il rattache comme avant la décision.
	 *
	 * @param float[] $amounts une opération bancaire par montant, négatif pour une sortie
	 */
	private function assertAttached(string $label, array $amounts, \Collection ...$cOperationGroups): void {

		[$fw, $cCashflow, $cOperationGroup] = $this->validate($amounts, $cOperationGroups);

		$this->assertTrue($fw->ok(), $label.' : le rattachement est accepté');
		$this->assertTrue(OperationLib::acceptAttach($cCashflow, $this->readLikePanel($cOperationGroup)), $label.' : et le panneau promet qu\'il passera');

		$countBefore = OperationLib::countUnbalanced($this->getFinancialYear());

		\bank\CashflowLib::attachOperations($cCashflow, OperationLib::getOperationsForAttach($cOperationGroup->getIds())->getIds(), $this->getAttachThirdParty());

		if($this->getFinancialYear()->isCashReceipts() === FALSE) {
			$this->assertTrue(OperationLib::countUnbalanced($this->getFinancialYear()) <= $countBefore, $label.' : et le livre journal n\'annonce aucun groupe de plus');
		}

	}

	/** Un rattachement refusé, que le panneau qui le calcule n'a pas promis : l'opération bancaire reste en attente. */
	private function assertRefused(string $label, string $fail, array $amounts, \Collection ...$cOperationGroups): void {

		[$fw, $cCashflow, $cOperationGroup] = $this->validate($amounts, $cOperationGroups);

		$this->assertTrue($fw->has('Operation::'.$fail), $label.' : le rattachement est refusé par '.$fail);
		$this->assertFalse(OperationLib::acceptAttach($cCashflow, $this->readLikePanel($cOperationGroup)), $label.' : et le panneau ne promet pas qu\'il passera');

	}

	/** Les groupes comme le panneau les lit (`calculateAttach`), groupe par groupe et sans index par id. */
	private function readLikePanel(\Collection $cOperationGroup): \Collection {

		$cOperationAll = new \Collection();

		foreach(array_unique($cOperationGroup->getColumn('hash')) as $hash) {
			$cOperationAll->mergeCollection(OperationLib::getByHash($hash));
		}

		return $cOperationAll;

	}

	private function validate(array $amounts, array $cOperationGroups): array {

		$cCashflow = new \Collection();

		foreach($amounts as $amount) {
			$eCashflow = $this->createBankCashflow($amount < 0 ? \bank\Cashflow::DEBIT : \bank\Cashflow::CREDIT, $amount, 'Rattachement du test');
			$cCashflow[$eCashflow['id']] = $eCashflow;
		}

		$ids = [];

		foreach($cOperationGroups as $cOperationGroup) {
			$ids = array_merge($ids, $cOperationGroup->getIds());
		}

		$cOperationGroup = OperationLib::getGroupsForAttach($ids);

		$fw = new \FailWatch();

		OperationLib::validateAttach($cCashflow, $cOperationGroup);

		return [$fw, $cCashflow, $cOperationGroup];

	}

	private function createCharge(float $amount): \Collection {

		return $this->createGroup(JournalSetting::HASH_LETTER_WRITE, [[self::ACCOUNT_CHARGE, Operation::DEBIT, $amount]]);

	}

	/**
	 * Un groupe posé comme le produit pose ses écritures calculées (`createFromValues()`), sous la lettre de hash
	 * voulue : la saisie au livre journal refuserait désormais les groupes déséquilibrés que le parc garde.
	 */
	private function createGroup(string $hashLetter, array $lines, JournalCode $eJournalCode = new JournalCode()): \Collection {

		$hash = OperationLib::generateHash($hashLetter);

		foreach($lines as [$class, $type, $amount]) {

			OperationLib::createFromValues([
				'financialYear' => $this->getFinancialYear()['id'],
				'date' => \Clock::date(),
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'journalCode' => ($eJournalCode->notEmpty() ? $eJournalCode : $this->getJournalCode(-1.0))['id'],
				'hash' => $hash,
				'description' => 'Groupe posé avant le rattachement (test)',
				'type' => $type,
				'amount' => $amount,
			]);

		}

		return OperationLib::getByHash($hash);

	}

	private function getAttachThirdParty(): \thirdParty\ThirdParty {

		return $this->once('attachThirdParty', function() {

			$eThirdParty = new \thirdParty\ThirdParty([
				'name' => 'Tiers du rattachement '.uniqid(),
			]);

			\thirdParty\ThirdPartyLib::create($eThirdParty);

			return \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);

		});

	}

	private function setRegime(\financialYear\FinancialYear $eFinancialYear, string $accountingMode, bool $hasVat): void {

		// Sans build() : le cas pose l'assujettissement, que le formulaire de la configuration n'a pas à valider ici
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		// Sans build() : le cas pose le régime d'un exercice qui a déjà des écritures, ce que l'écran refuserait
		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update([
				'accountingMode' => $accountingMode,
				'accountingType' => \financialYear\FinancialYear::CASH,
			]);

		$eFinancialYear['accountingMode'] = $accountingMode;
		$eFinancialYear['accountingType'] = \financialYear\FinancialYear::CASH;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);
		\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);

	}

}
?>
