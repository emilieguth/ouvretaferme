<?php
namespace financialYear;

/**
 * Les justificatifs d'achat dans le point des dettes et créances d'un exercice tenu en trésorerie
 * (pièces justificatives, L3-28 à L3-31, L3-44 à L3-46) : un justificatif lu, daté de l'exercice et
 * qu'aucun règlement n'a rattaché au plus tard le dernier jour est une dette que la comptabilité ne
 * porte pas encore. Sa candidate, son compte choisi à l'écran, ses lignes d'écriture, sa relecture
 * depuis le groupe passé et son extourne à l'ouverture.
 *
 * Le décor est celui de `ClosingAccrualCash` : l'exercice du jour, en trésorerie avec TVA. Chaque
 * justificatif est posé tel que la lecture l'a laissé, sans fichier : le dépôt et la lecture
 * s'éprouvent dans proof/test.
 *
 * Lancement : dev/test package=financialYear file=ClosingAccrualProof
 */
class ClosingAccrualProofTest extends \preaccounting\FecFixtureTest {

	/** Un utilisateur fictif, qu'aucune base ne porte : seul le cache des membres le connaît. */
	const USER = 910102;

	/** Une prestation, au plan agricole comme au plan général (`AccountSetting::AUTOLIQUIDATION_SERVICE_CLASSES`). */
	const ACCOUNT_SERVICE = '6226';

	/**
	 * Un justificatif d'un tiers reconnu, dont l'historique désigne le compte de charge : proposé en
	 * dette, décoché, au compte du tiers, sa TVA d'un bien déductible dès la facture.
	 */
	public function testProposedWithThirdParty(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eThirdParty = $this->createThirdPartyWithCharges(\bank\BankSetting::SUGGESTION_THIRD_PARTY_MIN);
		$eProof = $this->createProof(['thirdParty' => $eThirdParty, 'number' => 'FA-PJ-1']);

		$candidate = $this->getCandidate($eProof);

		$this->assertEquals([ClosingAccrualLib::FAMILY_SUPPLIER, $eThirdParty['name'], 'FA-PJ-1', $this->dayAfterEnd(-5)], [$candidate['family'], $candidate['name'], $candidate['document'], $candidate['documentDate']], 'le justificatif en dette, au nom du tiers, sous son numéro lu');
		$this->assertEquals([100.00, 20.00, 120.00], [$candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat']], 'les montants des taux lus');
		$this->assertEquals([\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE) => ['amountExcludingVat' => 100.00, 'vat' => 20.00]], $candidate['accounts'], 'sur le compte que le tiers a d\'habitude');
		$this->assertEquals([$eThirdParty->getSupplierAccountLabel(), [\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE) => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS)]], [$candidate['counterpartLabel'], $candidate['vatLabels']], 'au compte du fournisseur, la TVA d\'un bien');
		$this->assertEquals([FALSE, FALSE, FALSE], [$candidate['isChecked'], $candidate['isAccountMissing'], $candidate['isThirdPartyMissing']], 'décoché, avec son compte, son tiers connu');
		$this->assertEquals(ClosingAccrualLib::GROUP_SUPPLIER, $this->getGroupOf($eProof), 'parmi les achats');

		$lines = ClosingAccrualLib::getEntryLines([$candidate], $this->getAccounts(), $this->getFinancialYear());

		$this->assertEquals([
			\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE).' D 100',
			\account\AccountLabelLib::pad(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS).' D 20',
			$eThirdParty->getSupplierAccountLabel().' C 120',
		], $this->summarizeLines($lines), 'la charge et la TVA contre le fournisseur');
		$this->assertEquals('Dette FA-PJ-1', $lines[0]['description'], 'une dette, sous le numéro lu');
		$this->assertEquals([$eThirdParty['id'], $eThirdParty['id']], [$lines[0]['eThirdParty']['id'], $lines[2]['eThirdParty']['id']], 'le tiers sur la charge et sur la dette');

	}

	/**
	 * Sans tiers reconnu ni historique : proposé sans compte, sa case inactive, au 408 comme une
	 * saisie à la main. Le compte se choisit à l'écran, se retire, et un compte hors du plan est
	 * refusé sur le champ de la ligne. Le libellé cite le vendeur lu et la date (L3-44), et les lignes
	 * ne portent aucun tiers (L3-45).
	 */
	public function testWithoutThirdParty(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eProof = $this->createProof(['thirdPartyName' => 'Quincaillerie du décor']);

		$candidate = $this->getCandidate($eProof);

		$this->assertEquals(['Quincaillerie du décor', $eProof['fileName'], TRUE], [$candidate['name'], $candidate['document'], $candidate['isThirdPartyMissing']], 'au nom du vendeur lu, sous le nom du fichier, hors des tiers');
		$this->assertEquals([TRUE, ['']], [$candidate['isAccountMissing'], $this->getAccountNumbers($candidate)], 'sans compte');
		$this->assertEquals(\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS), $candidate['counterpartLabel'], 'au 408, faute de tiers');

		$eFinancialYear = $this->getFinancialYear();
		$key = $candidate['key'];

		$candidateChosen = ClosingAccrualLib::applyProofAccounts($eFinancialYear, [$candidate], $this->getAccounts(), ['accountNumber' => [$key => self::ACCOUNT_PURCHASE]])[0];

		$this->assertEquals([FALSE, [\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE)], self::ACCOUNT_PURCHASE], [$candidateChosen['isAccountMissing'], $this->getAccountNumbers($candidateChosen), $candidateChosen['eAccount']['class']], 'le compte choisi se pose, avec son compte du plan pour le champ');
		$this->assertEquals([\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE) => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS)], $candidateChosen['vatLabels'], 'et sa TVA le suit, au 44586 pour une fourniture');

		$candidateService = ClosingAccrualLib::applyProofAccounts($eFinancialYear, [$candidate], $this->getAccounts(), ['accountNumber' => [$key => self::ACCOUNT_SERVICE]])[0];

		$this->assertEquals([\account\AccountLabelLib::pad(self::ACCOUNT_SERVICE) => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_BUY_PENDING_CLASS)], $candidateService['vatLabels'], 'au 44589 pour une prestation, dont la TVA attend le paiement');
		$this->assertEquals([
			\account\AccountLabelLib::pad(self::ACCOUNT_SERVICE).' D 100',
			\account\AccountLabelLib::pad(\account\AccountSetting::VAT_BUY_PENDING_CLASS).' D 20',
			\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS).' C 120',
		], $this->summarizeLines(ClosingAccrualLib::getEntryLines([$candidateService], $this->getAccounts(), $eFinancialYear)), 'la prestation et sa TVA en attente contre le 408');

		$this->assertEquals(TRUE, ClosingAccrualLib::applyProofAccounts($eFinancialYear, [$candidateChosen], $this->getAccounts(), ['accountNumber' => [$key => '']])[0]['isAccountMissing'], 'un champ vidé retire le compte');
		$this->assertEquals(FALSE, ClosingAccrualLib::applyProofAccounts($eFinancialYear, [$candidateChosen], $this->getAccounts(), [])[0]['isAccountMissing'], 'un champ absent garde le compte');

		$fw = new \FailWatch();
		$candidateRefused = ClosingAccrualLib::applyProofAccounts($eFinancialYear, [$candidate], $this->getAccounts(), ['accountNumber' => [$key => '99999999']])[0];

		$this->assertEquals([TRUE, TRUE], [$fw->ko(), $candidateRefused['isAccountMissing']], 'un compte hors du plan est refusé, et la ligne reste sans compte');

		foreach([\account\AccountSetting::BANK_ACCOUNT_CLASS, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS] as $class) {

			$fw = new \FailWatch();
			$candidateRefused = ClosingAccrualLib::applyProofAccounts($eFinancialYear, [$candidate], $this->getAccounts(), ['accountNumber' => [$key => $class]])[0];

			$this->assertEquals([TRUE, TRUE], [$fw->has('Reconciliation::proofAccountCharge'), $candidateRefused['isAccountMissing']], $class.' : refusé, un justificatif ne se constate qu\'en charge');

		}

		$fw = new \FailWatch();
		ClosingAccrualLib::applySelection([$candidate], [$key]);

		$this->assertEquals(TRUE, $fw->has('Reconciliation::candidateAccountMissing'), 'sans compte, sa clé postée est refusée');

		$lines = ClosingAccrualLib::getEntryLines([$candidateChosen], $this->getAccounts(), $eFinancialYear);

		$this->assertEquals([
			\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE).' D 100',
			\account\AccountLabelLib::pad(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS).' D 20',
			\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS).' C 120',
		], $this->summarizeLines($lines), 'la charge et la TVA contre le 408');
		$this->assertEquals('FNP Quincaillerie du décor du '.\util\DateUi::numeric($this->dayAfterEnd(-5), \util\DateUi::DATE), $lines[0]['description'], 'le libellé cite le vendeur lu et la date, pas le fichier');
		$this->assertEquals([['', TRUE]], array_values(array_unique(array_map(fn(array $line) => [$line['name'], $line['eThirdParty']->empty()], $lines), SORT_REGULAR)), 'aucune ligne ne porte de tiers');

		$eProofAnonymous = $this->createProof(['thirdPartyName' => NULL]);
		$candidateAnonymous = ClosingAccrualLib::applyProofAccounts($eFinancialYear, [$this->getCandidate($eProofAnonymous)], $this->getAccounts(), ['accountNumber' => [$this->getCandidate($eProofAnonymous)['key'] => self::ACCOUNT_PURCHASE]])[0];

		$this->assertEquals('FNP '.$eProofAnonymous['fileName'], ClosingAccrualLib::getEntryLines([$candidateAnonymous], $this->getAccounts(), $eFinancialYear)[0]['description'], 'sans vendeur, le nom du fichier reste le seul repère');

	}

	/**
	 * Ce qui ne se propose pas : rattaché au plus tard le dernier jour, à une opération bancaire, à une
	 * ligne du cahier ou à une écriture ; porté par une facture électronique, qui se propose déjà ;
	 * une vente ; à la corbeille ; pas encore lu ; hors de l'exercice ; dans une autre devise ;
	 * sans montant.
	 */
	public function testExcluded(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eProofBank = $this->createProof();
		$this->attachCashflow($eProofBank, $this->dayAfterEnd(-1));

		$eProofCash = $this->createProof();
		$this->attachCash($eProofCash, \Clock::date());

		$eProofOperation = $this->createProof();
		$this->attachOperation($eProofOperation, \Clock::date());

		$cases = [
			'rattaché à une opération bancaire avant la clôture' => $eProofBank,
			'rattaché à une ligne du cahier' => $eProofCash,
			'rattaché à une écriture' => $eProofOperation,
			'porté par une facture électronique' => $this->createProof(['invoicing' => $this->createInvoicingIn(120.00, 20.0, ['date' => $this->dayAfterEnd(-5)])]),
			'une vente' => $this->createProof(['direction' => \proof\Proof::OUT]),
			'à la corbeille' => $this->createProof(['status' => \proof\Proof::DELETED, 'deletedAt' => \Clock::datetime()]),
			'en lecture' => $this->createProof(['reading' => \proof\Proof::READING]),
			'illisible' => $this->createProof(['reading' => \proof\Proof::UNREADABLE]),
			'd\'un autre exercice' => $this->createProof(['date' => $this->dayBeforeStart(1)]),
			'dans une autre devise' => $this->createProof(['currency' => 'USD']),
			'sans montant' => $this->createProof(['amount' => 0.0, 'vatByRate' => []]),
			'un autre document' => $this->createProof(['nature' => \proof\Proof::OTHER]),
			'un paiement d\'impôt' => $this->createProof(['nature' => \proof\Proof::TAX_PAYMENT]),
		];

		foreach($cases as $label => $eProof) {
			$this->assertEquals(NULL, $this->getCandidate($eProof), $label.' : pas proposé');
		}

	}

	/**
	 * Rattaché après le dernier jour, il était dû : proposé, et son règlement se lit dans la colonne.
	 * Une opération bancaire prime sur une ligne du cahier, et sans moyen suggéré elle se dit seule.
	 * Une écriture datée après le dernier jour ne l'écarte pas non plus.
	 */
	public function testAttachedAfterTheEnd(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eProof = $this->createProof();
		$eCashflow = $this->attachCashflow($eProof, $this->dayAfterEnd(5));

		$this->assertEquals(['isBank' => TRUE, 'methodName' => NULL, 'date' => $this->dayAfterEnd(5)], $this->getCandidate($eProof)['proofSettlement'], 'proposé, réglé par une opération bancaire sans moyen');

		$eMethod = $this->getMethodTransfer();

		// Sans `build()` : le moyen suggéré n'est pas une propriété qu'un formulaire construit, seul l'import du
		// relevé le pose, d'après le libellé de l'opération, et le cas n'éprouve pas l'import
		\bank\Cashflow::model()->update($eCashflow, ['suggestedMethod' => $eMethod]);

		$this->assertEquals($eMethod['name'], $this->getCandidate($eProof)['proofSettlement']['methodName'], 'avec le moyen que son libellé suggère');

		$eProofOperation = $this->createProof();
		$hash = $this->attachOperation($eProofOperation, \Clock::date());

		// Sans `build()`, qui refuserait une date hors de l'exercice de l'écriture : le cas veut une écriture
		// datée après le dernier jour, comme le journal de l'exercice suivant la porterait, et seule sa date compte.
		// Une écriture de masse sur le groupe, d'où le tableau de valeurs
		\journal\Operation::model()->whereHash($hash)->update(['date' => $this->dayAfterEnd(5)]);

		$candidate = $this->getCandidate($eProofOperation);

		$this->assertEquals([TRUE, NULL], [$candidate !== NULL, $candidate['proofSettlement']], 'proposé, une écriture ne disant rien du règlement');

	}

	/** Un avoir vaut en négatif, et ses lignes s'écrivent du côté opposé. */
	public function testCreditNote(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eThirdParty = $this->createThirdPartyWithCharges(\bank\BankSetting::SUGGESTION_THIRD_PARTY_MIN);
		$eProof = $this->createProof(['thirdParty' => $eThirdParty, 'number' => 'AV-PJ-1', 'amount' => -60.00, 'vatByRate' => [['rate' => 20, 'base' => -50.00, 'amount' => -10.00]]]);

		$candidate = $this->getCandidate($eProof);

		$this->assertEquals([-50.00, -10.00, -60.00], [$candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat']], 'l\'avoir en négatif');
		$this->assertEquals([\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE) => ['amountExcludingVat' => -50.00, 'vat' => -10.00]], $candidate['accounts'], 'jusque sur le compte');

		$this->assertEquals([
			\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE).' C 50',
			\account\AccountLabelLib::pad(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS).' C 10',
			$eThirdParty->getSupplierAccountLabel().' D 60',
		], $this->summarizeLines(ClosingAccrualLib::getEntryLines([$candidate], $this->getAccounts(), $this->getFinancialYear())), 'chaque ligne de l\'autre côté');

	}

	/**
	 * Des taux qui ne retombent pas sur le TTC : un seul taux se recalcule depuis le TTC, plusieurs
	 * passent le TTC en charge. Une structure qui n'est pas assujettie passe toujours le TTC.
	 */
	public function testAmounts(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eProofOne = $this->createProof(['vatByRate' => [['rate' => 20, 'base' => 90.00, 'amount' => 20.00]]]);
		$eProofTwo = $this->createProof(['vatByRate' => [['rate' => 20, 'base' => 50.00, 'amount' => 10.00], ['rate' => 5.5, 'base' => 50.00, 'amount' => 2.75]]]);

		$this->assertEquals([100.00, 20.00], $this->getAmounts($eProofOne), 'un taux seul, recalculé depuis le TTC');
		$this->assertEquals([120.00, 0.0], $this->getAmounts($eProofTwo), 'plusieurs taux qui ne tombent pas juste, le TTC en charge');

		$this->setHasVat(FALSE);

		$this->assertEquals([120.00, 0.0], $this->getAmounts($this->createProof()), 'sans assujettissement, le TTC en charge');

	}

	/**
	 * Le périmètre est celui du point (L3-46) : rien à l'engagement, où l'achat entre par sa pièce,
	 * rien au livre des recettes, qui n'a pas le point, et proposé au micro-BA, dont la recette
	 * déclarée ne bouge pas quand la dette est constatée : le livre des recettes ne lit que des
	 * produits, et écarte le groupe de la clôture.
	 */
	public function testRegimes(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eProof = $this->createProof();

		$this->setAccountingType(FinancialYear::ACCRUAL);
		$this->assertEquals(NULL, $this->getCandidate($eProof), 'à l\'engagement, pas proposé');

		$this->setRegime(FinancialYear::CASH_RECEIPTS);
		$this->assertEquals(NULL, $this->getCandidate($eProof), 'au livre des recettes, pas proposé');

		$this->requireCashAccounting();
		$this->setTaxSystem(FinancialYear::MICRO_BA);

		$candidate = $this->getCandidate($eProof);

		$this->assertEquals(TRUE, $candidate !== NULL, 'au micro-BA en comptabilité complète, proposé');

		$candidate = ClosingAccrualLib::applyProofAccounts($this->getFinancialYear(), [$candidate], $this->getAccounts(), ['accountNumber' => [$candidate['key'] => self::ACCOUNT_PURCHASE]])[0];

		$year = (int)substr($this->getFinancialYear()['endDate'], 0, 4);
		$before = \journal\IncomeBookLib::getBook($year)['sections'];

		$this->writeEntry([$candidate]);

		$this->assertEquals($before, \journal\IncomeBookLib::getBook($year)['sections'], 'la recette déclarée de l\'exercice ne change pas');

	}

	/**
	 * Écrit, le justificatif se relit coché avec le compte qu'on lui a donné, qui ne vit que dans le
	 * groupe. À l'ouverture d'un exercice à l'engagement, seule la ligne au 408 s'extourne : la dette
	 * au compte du tiers devient un à-nouveau que son règlement soldera.
	 */
	public function testWrittenReadBackAndOpening(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		// Un nom de fichier qui porte le séparateur des pièces d'une ligne du groupe
		$eProofWithout = $this->createProof(['thirdPartyName' => 'Quincaillerie du décor', 'fileName' => 'facture, quincaillerie-'.uniqid().'.pdf']);

		$eThirdParty = $this->createThirdPartyWithCharges(\bank\BankSetting::SUGGESTION_THIRD_PARTY_MIN);
		$eProofWith = $this->createProof(['thirdParty' => $eThirdParty, 'number' => 'FA-PJ-2']);

		$candidates = ClosingAccrualLib::applyProofAccounts($this->getFinancialYear(), [$this->getCandidate($eProofWithout), $this->getCandidate($eProofWith)], $this->getAccounts(), ['accountNumber' => [$this->getCandidate($eProofWithout)['key'] => self::ACCOUNT_PURCHASE]]);

		$this->writeEntry($candidates);

		$check = $this->getAccrualCheck();

		foreach([$eProofWithout, $eProofWith] as $eProof) {

			$candidate = $this->findCandidate($check['candidates'], $eProof);

			$this->assertEquals([TRUE, FALSE, [\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE)], self::ACCOUNT_PURCHASE], [$candidate['isChecked'], $candidate['isAccountMissing'], $this->getAccountNumbers($candidate), $candidate['eAccount']['class']], $eProof['fileName'].' : relu coché, sur son compte');

		}

		$this->assertEquals([], $check['manualCandidates'], 'aucune ligne du groupe ne revient en saisie');

		$eFinancialYear = $this->getFinancialYear();

		if(\structure\Structure::getConnected()->acceptAccrual() === FALSE) {
			$this->assertTrue(FALSE, 'la structure '.static::STRUCTURE.' passe la porte de l\'engagement, que l\'ouverture lit');
			return;
		}

		// L'exercice suivant n'a pas à exister : l'extourne ne lit que son type et ses dates
		$eFinancialYearNext = new FinancialYear([
			'id' => 0,
			'startDate' => $this->dayAfterEnd(1),
			'endDate' => date('Y-m-d', strtotime($eFinancialYear['endDate'].' +1 year')),
			'accountingMode' => FinancialYear::ACCOUNTING,
			'accountingType' => FinancialYear::ACCRUAL,
		]);

		[, $ccOperation] = OpeningLib::getReversableData($eFinancialYear, $eFinancialYearNext, \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_RETAINED));

		$reversed = [];

		foreach($ccOperation as $cOperation) {
			foreach($cOperation as $eOperation) {
				$reversed[] = $eOperation['accountLabel'];
			}
		}

		sort($reversed);

		$this->assertEquals([
			\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS),
			\account\AccountLabelLib::pad(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS),
			\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE),
		], $reversed, 'seule l\'écriture au 408 s\'extourne');

	}

	/**
	 * La dette passée depuis un justificatif le rattache au groupe (G4-3), à côté d'une dette saisie à
	 * la main. Réenregistrer efface le groupe et le détache avec lui : chaque écriture le rattache de
	 * nouveau, une seule fois, au groupe neuf. Décoché, il ne l'est plus.
	 */
	public function testWrittenAttachesTheProof(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$cAccount = $this->getAccounts();

		$eThirdParty = $this->createThirdPartyWithCharges(\bank\BankSetting::SUGGESTION_THIRD_PARTY_MIN);
		$eProof = $this->createProof(['thirdParty' => $eThirdParty, 'number' => 'FA-PJ-G43-'.uniqid()]);

		$candidate = $this->getCandidate($eProof);

		$fw = new \FailWatch();

		$manualCandidates = ClosingAccrualLib::getManualCandidates($eFinancialYear, $cAccount, TRUE, [$candidate], [
			'manual' => [0 => '1'],
			'family' => [0 => ClosingAccrualLib::FAMILY_SUPPLIER],
			'thirdParty' => [0 => $eThirdParty['id']],
			'document' => [0 => 'Carburant décembre'],
			'accountNumber' => [0 => self::ACCOUNT_PURCHASE],
			'amount' => [0 => '50'],
			'vat' => [0 => '10'],
		]);

		if($this->assertDecorPresent($fw->ok() and count($manualCandidates) === 1, 'une dette saisie à la main acceptée') === FALSE) {
			return;
		}

		$hashes = [];

		foreach([1, 2, 3] as $write) {

			$this->writeEntry([$this->getCandidate($eProof), $manualCandidates[0]]);

			$hashes[$write] = $this->getEntryHash();

			$this->assertEquals([$hashes[$write]], $this->getAttachedHashes($eProof), 'écriture '.$write.' : rattaché une fois, au groupe écrit');

			$check = $this->getAccrualCheck();
			$candidateWritten = $this->findCandidate($check['candidates'], $eProof);

			$this->assertEquals([TRUE, TRUE], [$candidateWritten !== NULL, $candidateWritten['isChecked'] ?? FALSE], 'écriture '.$write.' : relu en justificatif, coché');
			$this->assertEquals(['Carburant décembre'], array_column($check['manualCandidates'], 'document'), 'écriture '.$write.' : seule la dette à la main revient en saisie');

		}

		$this->assertEquals(3, count(array_unique($hashes)), 'chaque écriture tire un groupe neuf');

		$this->writeEntry([$manualCandidates[0]]);

		$this->assertEquals([], $this->getAttachedHashes($eProof), 'décoché, il n\'est plus rattaché');

	}

	/**
	 * Sans numéro, la dette porte en pièce le nom du fichier (`Proof::getDocument()`), et c'est par lui que
	 * le justificatif se sait cité (`ProofLib::fillDocumented()`) : détaché du groupe, il ne va pas à la
	 * corbeille.
	 */
	public function testWrittenWithoutNumberKeepsTheProof(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eThirdParty = $this->createThirdPartyWithCharges(\bank\BankSetting::SUGGESTION_THIRD_PARTY_MIN);
		$eProof = $this->createProof(['thirdParty' => $eThirdParty]);

		$this->writeEntry([$this->getCandidate($eProof)]);

		$hash = $this->getEntryHash();

		$documents = \journal\Operation::model()
			->select('document')
			->whereHash($hash)
			->getColumn('document');

		$this->assertEquals([$eProof['fileName']], array_values(array_unique($documents)), 'la dette porte en pièce le nom du fichier');

		$eProofOperation = \proof\Operation::model()
			->select(['id', 'proof', 'hash'])
			->whereProof($eProof)
			->whereHash($hash)
			->get();

		\proof\OperationLib::delete($eProofOperation);

		$eProofDetached = \proof\ProofLib::getById($eProof['id'], \proof\Proof::getSelection());
		\proof\ProofLib::fillDocumented(new \Collection([$eProofDetached]));

		$this->assertEquals([FALSE, TRUE], [$eProofDetached['attached'], $eProofDetached['documented']], 'détaché, il reste cité par la dette');

		$fw = new \FailWatch();

		\proof\ProofLib::delete($eProofDetached);

		$this->assertTrue($fw->has('Proof::delete.documented'), 'il ne va pas à la corbeille : '.$fw);
		$this->assertEquals(\proof\Proof::ACTIVE, \proof\ProofLib::getById($eProof['id'], ['status'])['status'], 'et reste actif');

	}

	/**
	 * Deux justificatifs constatés dans le même groupe s'y rattachent tous deux, et chacun se nomme par
	 * sa propre ligne, pas par celle que le groupe montre en premier (G4-3).
	 */
	public function testWrittenProofsKeepTheirOwnDescription(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eThirdParty = $this->createThirdPartyWithCharges(\bank\BankSetting::SUGGESTION_THIRD_PARTY_MIN);

		$eProofFirst = $this->createProof(['thirdParty' => $eThirdParty, 'number' => 'AE-PJ-G43-'.uniqid()]);
		$eProofSecond = $this->createProof(['thirdParty' => $eThirdParty, 'number' => 'EE-PJ-G43-'.uniqid()]);

		$this->writeEntry([$this->getCandidate($eProofFirst), $this->getCandidate($eProofSecond)]);

		$hash = $this->getEntryHash();

		$this->assertEquals([[$hash], [$hash]], [$this->getAttachedHashes($eProofFirst), $this->getAttachedHashes($eProofSecond)], 'les deux justificatifs sont rattachés au même groupe');

		$cProof = new \Collection([$eProofFirst['id'] => $eProofFirst, $eProofSecond['id'] => $eProofSecond]);
		\proof\ProofLib::fillLinks($cProof);

		$this->assertEquals(
			[s("Dette {document}", ['document' => $eProofFirst['number']]), s("Dette {document}", ['document' => $eProofSecond['number']])],
			[$cProof[$eProofFirst['id']]['cProofOperation']->first()['description'], $cProof[$eProofSecond['id']]['cProofOperation']->first()['description']],
			'chacun porte le libellé de sa ligne'
		);

	}

	/**
	 * La contrepartie décide du libellé, plus la source : une saisie relue d'un groupe au 401 est une
	 * dette, au 408 une facture non parvenue.
	 */
	public function testDescriptionFollowsTheCounterpart(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$eThirdParty = $this->createThirdPartyWithCharges(0);

		foreach([
			[\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS), 'Dette SAISIE'],
			[\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS), 'FNP SAISIE'],
		] as [$counterpartLabel, $description]) {

			$cOperationWritten = new \Collection([
				new \journal\Operation(['document' => 'SAISIE', 'accountLabel' => \account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE), 'type' => \journal\Operation::DEBIT, 'amount' => 50.00, 'thirdParty' => $eThirdParty]),
				new \journal\Operation(['document' => 'SAISIE', 'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS), 'type' => \journal\Operation::DEBIT, 'amount' => 10.00, 'thirdParty' => new \thirdParty\ThirdParty()]),
				new \journal\Operation(['document' => 'SAISIE', 'accountLabel' => $counterpartLabel, 'type' => \journal\Operation::CREDIT, 'amount' => 60.00, 'thirdParty' => $eThirdParty]),
			]);

			$manualCandidates = ClosingAccrualLib::getCandidatesFromWritten([], $cOperationWritten, $this->getAccounts());

			$this->assertEquals($description, ClosingAccrualLib::getEntryLines($manualCandidates, $this->getAccounts(), $eFinancialYear)[0]['description'], $counterpartLabel.' : '.$description);

		}

	}

	/** La ligne d'un justificatif à l'écran : son champ de compte, son vendeur hors des tiers, sa fiche. */
	public function testScreen(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eProof = $this->createProof(['thirdPartyName' => 'Quincaillerie du décor']);

		$eFinancialYear = $this->getFinancialYear();
		$check = $this->getScreenCheck();
		$key = $this->getCandidate($eProof)['key'];

		// L'exercice du décor est celui du jour, une simulation où rien ne se choisit : l'écran se rend au
		// lendemain du dernier jour, sur le point calculé avant
		$this->setClock($this->dayAfterEnd(1).' 10:00:00');

		$html = $this->renderAsManager(fn() => new ClosingAccrualUi()->closeCheckDetail($this->getStructureAccounting(), $eFinancialYear, $check));

		$this->assertEquals(TRUE, str_contains($html, 'data-wrapper="accountNumber['.$key.']"'), 'le compte se choisit sur la ligne');
		$this->assertEquals(TRUE, $this->findCandidate($check['candidates'], $eProof)['isAccountMissing'], 'aucun compte proposé au justificatif du décor');
		$this->assertEquals(1, preg_match('/data-wrapper="accountNumber\['.preg_quote($key, '/').'\]".*?<div class="[^"]*" data-account-missing>/s', $html), 'la ligne sans compte dit pourquoi sa case est grisée (G3-11)');
		$this->assertEquals(TRUE, $this->findCandidate($check['candidates'], $eProof)['isThirdPartyMissing'], 'le vendeur lu n\'est pas un tiers');
		$this->assertEquals(TRUE, str_contains($html, \proof\ProofUi::url($eProof)), 'la pièce mène à la fiche du justificatif');

	}

	/** La ligne saisie sans compte dit, sous son compte, ce qui l'empêche d'entrer dans l'écriture (G3-11). */
	public function testManualRowWithoutAccountSaysSo(): void {

		$check = ['hasVat' => TRUE, 'groups' => []];
		$notice = '/data-wrapper="accountNumber\\[0\\]".*?<div class="[^"]*?((?: hide)?)" data-account-missing>/s';

		$eAccount = \account\Account::model()
			->select(\account\Account::getSelection())
			->whereFinancialYear($this->getFinancialYear())
			->whereClass('LIKE', \account\AccountSetting::CHARGE_ACCOUNT_CLASS.'%')
			->get();

		$this->assertTrue($eAccount->notEmpty(), 'le plan du décor porte un compte de charge');

		preg_match($notice, $this->renderAsManager(fn() => new ClosingAccrualUi()->getManualRow($check, 0)), $match);
		$this->assertEquals('', $match[1] ?? NULL, 'une ligne neuve porte la phrase, visible');

		// Le compte posé se rend par son autocomplétion, dont le describer lit la structure dans l'URL de la page
		$getInitial = $_GET;
		$_GET['structure'] = $this->eStructure['id'];

		try {
			preg_match($notice, $this->renderAsManager(fn() => new ClosingAccrualUi()->getManualRow($check, 0, ['eAccount' => $eAccount])), $match);
		} finally {
			$_GET = $getInitial;
		}

		$this->assertEquals(' hide', $match[1] ?? NULL, 'une ligne qui a son compte la porte cachée, pour que le retrait du compte la remontre');

	}

	private function requireCashAccounting(): bool {

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		$this->setAccountingMode(FinancialYear::ACCOUNTING);
		$this->setAccountingType(FinancialYear::CASH);
		$this->setHasVat(TRUE);
		$this->setVatChargeability(\structure\Configuration::DEBIT);

		return TRUE;

	}

	/**
	 * Un justificatif d'achat tel que la lecture l'a laissé : 120 € TTC à 20 %, daté cinq jours avant
	 * la clôture, sans numéro ni tiers.
	 */
	private function createProof(array $properties = []): \proof\Proof {

		$eProof = new \proof\Proof($properties + [
			'fileName' => 'facture-decor-'.uniqid().'.pdf',
			'type' => \proof\Proof::PDF,
			'size' => 1000,
			'files' => 1,
			'status' => \proof\Proof::ACTIVE,
			'retentionDate' => \Clock::date(),
			'expiresAt' => \proof\ProofLib::getExpiresAt(\structure\Structure::getConnected(), \Clock::date()),
			'reading' => \proof\Proof::READ,
			'readAt' => \Clock::datetime(),
			'direction' => \proof\Proof::IN,
			'thirdPartyName' => NULL,
			'number' => NULL,
			'date' => $this->dayAfterEnd(-5),
			'amount' => 120.00,
			'vatByRate' => [['rate' => 20, 'base' => 100.00, 'amount' => 20.00]],
			'currency' => 'EUR',
			'thirdParty' => new \thirdParty\ThirdParty(),
			'invoicing' => new \invoicing\Invoicing(),
			'createdAt' => \Clock::datetime(),
		]);

		// Sans `ProofLib::create()` ni `build()` : le dépôt exige ses fichiers et pousse la lecture dans la file,
		// et `build()` refuserait des taux qui ne retombent pas sur le TTC ou une devise hors du code reconnu,
		// quand le cas veut un justificatif déjà lu avec exactement ces valeurs, celles qu'il écarte comprises
		\proof\Proof::model()->insert($eProof);

		return $eProof;

	}

	/** Un rattachement à une opération bancaire du compte du décor, datée du jour donné. */
	private function attachCashflow(\proof\Proof $eProof, string $date): \bank\Cashflow {

		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Achat du décor', $date);

		$eProofCashflow = new \proof\Cashflow(['proof' => $eProof, 'cashflow' => $eCashflow]);
		\proof\CashflowLib::create($eProofCashflow); // Sans build(), qui vérifierait que le justificatif et l'opération se rattachent et ne le sont pas déjà : les deux sont neufs.

		return $eCashflow;

	}

	private function attachCash(\proof\Proof $eProof, string $date): void {

		$eCash = $this->createCash(\cash\Cash::OTHER, \cash\Cash::DEBIT, 120.00, ['date' => $date, 'amountExcludingVat' => 120.00, 'vat' => 0.0, 'vatRate' => 0.0]);

		$eProofCash = new \proof\Cash(['proof' => $eProof, 'cash' => $eCash]);
		\proof\CashLib::create($eProofCash); // Sans build(), qui vérifierait que le justificatif et la ligne se rattachent et ne le sont pas déjà : les deux sont neufs.

	}

	/** Un rattachement à un groupe d'écritures saisi à la main, daté du jour donné : rend son hash. */
	private function attachOperation(\proof\Proof $eProof, string $date): string {

		$cOperation = $this->createOperations(1, new \thirdParty\ThirdParty(), $date);

		$hash = $cOperation->first()['hash'];

		$eProofOperation = new \proof\Operation(['proof' => $eProof, 'hash' => $hash]);
		\proof\OperationLib::create($eProofOperation); // Sans build(), qui vérifierait que le justificatif et le groupe se rattachent et ne le sont pas déjà : les deux sont neufs.

		return $hash;

	}

	/** Un tiers dont les écritures de charge désignent le compte d'achat du décor (L3-1). */
	private function createThirdPartyWithCharges(int $count): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Fournisseur des justificatifs '.uniqid()]);

		\thirdParty\ThirdPartyLib::create($eThirdParty); // Sans build() : il ne vérifierait que le nom, requis et unique, que uniqid() rend unique.

		$this->createOperations($count, $eThirdParty, \Clock::date());

		return \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);

	}

	/** Des écritures d'achat saisies comme au livre journal, une par groupe. */
	private function createOperations(int $count, \thirdParty\ThirdParty $eThirdParty, string $date): \Collection {

		$_POST['journalCode'] = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_BUY)['id'];

		$cOperationAll = new \Collection();

		for($i = 0; $i < $count; $i++) {

			$cOperation = \journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), [
				'financialYear' => $this->getFinancialYear()['id'],
				'date' => [0 => $date],
				'accountNumber' => [0 => self::ACCOUNT_PURCHASE],
				'accountLabel' => [0 => \account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE)],
				'description' => [0 => 'Achat du décor'],
				'document' => [0 => ''],
				'thirdParty' => [0 => $eThirdParty->empty() ? '' : $eThirdParty['id']],
				'type' => [0 => \journal\Operation::DEBIT],
				'amount' => [0 => 10.0],
				'vatRate' => [0 => 0.0],
				'vatValue' => [0 => 0.0],
			]);

			if($cOperation->empty()) {
				throw new \Exception('la saisie du décor a échoué sur le compte '.self::ACCOUNT_PURCHASE);
			}

			$cOperationAll->appendCollection($cOperation);

		}

		$_POST = [];

		return $cOperationAll;

	}

	private function writeEntry(array $candidates): void {

		$eFinancialYear = $this->getFinancialYear();

		// Le chemin de la page : le groupe, puis la trace de chaque pièce cochée, qu'un justificatif ne laisse pas
		$candidates = array_map(fn(array $candidate) => ['isChecked' => TRUE] + $candidate, $candidates);

		ClosingAccrualLib::writeEntry(
			$eFinancialYear,
			ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_ACCRUAL, ReconciliationLib::CHECK_ACCRUAL),
			$candidates,
			ClosingAccrualLib::getEntryLines($candidates, $this->getAccounts(), $eFinancialYear),
			FinancialYearUi::getReconciliationDescription(ReconciliationLib::CHECK_ACCRUAL, $eFinancialYear)
		);

	}

	private function getEntryHash(): ?string {

		return ReconciliationLib::getEntryHash(ReconciliationLib::getByCheck($this->getFinancialYear(), ReconciliationLib::CHECK_ACCRUAL));

	}

	private function getAttachedHashes(\proof\Proof $eProof): array {

		return \proof\Operation::model()
			->select('hash')
			->whereProof($eProof)
			->getColumn('hash');

	}

	/** Les comptes d'une candidate en chaînes : PHP rend entière une clé de tableau faite de chiffres. */
	private function getAccountNumbers(array $candidate): array {

		return array_map(strval(...), array_keys($candidate['accounts']));

	}

	/**
	 * L'écran tel qu'un membre qui gère la comptabilité le voit, seul à pouvoir choisir un compte. Le membre
	 * est fictif et posé dans le cache de `MemberLib`, propriété de processus que le rollback n'annule pas :
	 * il est retiré, avec l'utilisateur, avant de rendre la main.
	 */
	private function renderAsManager(\Closure $render): string {

		$eUserInitial = \user\ConnectionLib::getOnline();
		$property = new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
		$cMemberOnlineInitial = $property->getValue();

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			'role' => new \structure\Role([
				'admin' => FALSE,
				'accounting' => \structure\Role::FULL,
				'selling' => FALSE,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		\user\ConnectionLib::setOnline(new \user\User(['id' => self::USER]));
		$property->setValue(NULL, [self::USER => new \Collection([$this->eStructure['id'] => $eMember])] + ($cMemberOnlineInitial ?? []));

		try {
			return $render();
		} finally {
			$property->setValue(NULL, $cMemberOnlineInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	private function getAmounts(\proof\Proof $eProof): array {

		$candidate = $this->getCandidate($eProof);

		return [$candidate['amountExcludingVat'], $candidate['vat']];

	}

	private function getScreenCheck(): array {

		$check = $this->getAccrualCheck();

		return ClosingAccrualLib::getScreenData($this->getFinancialYear(), $check) + $check;

	}

	/** Les lignes d'écriture lues compte, sens et montant, dans leur ordre. */
	private function summarizeLines(array $lines): array {

		return array_map(fn(array $line) => $line['accountLabel'].' '.match($line['type']) {
			\journal\Operation::DEBIT => 'D',
			\journal\Operation::CREDIT => 'C',
		}.' '.(float)$line['amount'], $lines);

	}

	private function getAccrualCheck(): array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		$checks = ClosingLib::getChecks($eStructure, $eFinancialYear, ClosingLib::getChecksData($eStructure, $eFinancialYear));

		return array_values(array_filter($checks, fn($check) => $check['key'] === 'accrual'))[0];

	}

	private function getGroupOf(\proof\Proof $eProof): ?string {

		$check = $this->getScreenCheck();

		foreach($check['groups'] as $group) {
			if($this->findCandidate($group['candidates'], $eProof) !== NULL) {
				return $group['key'];
			}
		}

		return NULL;

	}

	/** La candidate du justificatif, ou NULL quand il n'est pas proposé. */
	private function getCandidate(\proof\Proof $eProof): ?array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		return $this->findCandidate(ClosingAccrualLib::getCandidates($eStructure, $eFinancialYear, \account\AccountLib::deferred($eStructure, $eFinancialYear)), $eProof);

	}

	private function findCandidate(array $candidates, \proof\Proof $eProof): ?array {

		foreach($candidates as $candidate) {

			if($candidate['source'] === ClosingAccrualLib::SOURCE_PROOF and $candidate['id'] === $eProof['id']) {
				return $candidate;
			}

		}

		return NULL;

	}

	/** Un jour compté depuis le dernier de l'exercice : 0 est ce dernier jour, 1 le premier de l'exercice suivant. */
	private function dayAfterEnd(int $days): string {

		return date('Y-m-d', strtotime($this->getFinancialYear()['endDate'].' +'.$days.' days'));

	}

	private function dayBeforeStart(int $days): string {

		return date('Y-m-d', strtotime($this->getFinancialYear()['startDate'].' -'.$days.' days'));

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		// Sans `build()` : le décor bascule l'assujettissement sans la date d'effet que le formulaire de
		// configuration exigerait et que le cas n'éprouve pas.
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	/** Le régime fiscal de l'exercice du jour, écrit comme `setAccountingMode()` l'écrit. */
	private function setTaxSystem(string $taxSystem): void {

		// Sans `build()` : le régime se choisit avec l'impôt qui l'accompagne, que le cas n'éprouve pas
		FinancialYear::model()
			->whereStartDate('<=', \Clock::date())
			->whereEndDate('>=', \Clock::date())
			->update(['taxSystem' => $taxSystem]);

		FinancialYearLib::deleteCache($this->eStructure);

	}

}
?>
