<?php
namespace proof;

/**
 * Les écritures qu'un justificatif lu propose (lot 3, L3-1 à L3-4) : une par taux lu quand ce qui a
 * été lu retombe sur l'opération, sinon une seule, qui ne reprend aucun montant lu (R-15).
 */
class WritingLib {

	// Ce qui a été lu retombe sur l'opération : tiers, pièce, compte, taux et montants
	const FULL = 'full';

	// Le TTC lu ne vaut pas celui de l'opération
	const AMOUNT_MISMATCH = 'amount-mismatch';

	// HT et TVA lus ne font pas le TTC lu (CL-18)
	const VAT_MISMATCH = 'vat-mismatch';

	// Le justificatif porte déjà une écriture : la charge y est passée, l'opération ne la reprend pas (L3-17)
	const WRITTEN = 'written';

	// À l'engagement, la charge naît de la facture et l'opération bancaire la règle : rien n'est repris (applyChargeRefusal())
	const INVOICE_FIRST = 'invoice-first';

	// La dette de la structure envers son salarié, que la paie comme un virement à part éteignent (L3-3)
	const EMPLOYEE_CLASS = '421';

	// « Un associé » qui n'a pas encore de compte courant (G3-16) : le compte se crée avec l'écriture.
	const ASSOCIATE = 'associate';

	// « Payé par » l'opération bancaire rattachée : la même saisie écrit la facture et son règlement
	const CASHFLOW = 'cashflow';

	// Pourquoi l'opération rattachée ne se propose pas en payeur (getCashflowPayment())
	const ABSENCE_SEVERAL = 'several';
	const ABSENCE_ALLOCATED = 'allocated';
	const ABSENCE_DIRECTION = 'direction';
	const ABSENCE_AMOUNT = 'amount';
	const ABSENCE_LINES = 'lines';
	const ABSENCE_FINANCIAL_YEAR = 'financial-year';
	const ABSENCE_METHOD = 'method';
	const ABSENCE_OPEN_INVOICE = 'open-invoice';

	// La devise de la comptabilité, celle des écritures
	const CURRENCY = 'EUR';

	// L'écart de TVA entre une trame qui répartit et le justificatif au-delà duquel la trame est refusée ;
	// en deçà, elle s'applique et l'enregistrement attend que l'écart soit corrigé (décidé le 2026-11-12)
	const PATTERN_VAT_GAP = 0.05;

	/**
	 * Ce que l'attribution d'une opération bancaire reprend de ses justificatifs, quand elle s'attribue
	 * seule (planche 9) : un justificatif qui a ses valeurs, ou plusieurs dont les TTC font son montant
	 * (G3-6). `$used` est faux quand la personne a choisi « Ne pas utiliser » : le groupe reste, la
	 * grille repart de zéro.
	 */
	public static function prepareCashflow(\bank\Cashflow $eCashflow, \Collection $cCashflowGroup, float $amount, bool $used, \financialYear\FinancialYear $eFinancialYear): ?array {

		if($cCashflowGroup->count() !== 1) {
			return NULL;
		}

		$cProof = Proof::model()
			->select(self::getProofSelection())
			->whereId('IN', new CashflowModel()->select('proof')->whereCashflow($eCashflow)->getSql())
			->sort(['id' => SORT_ASC])
			->getCollection();

		$type = match($eCashflow['type']) {
			\bank\Cashflow::DEBIT => \journal\Operation::DEBIT,
			\bank\Cashflow::CREDIT => \journal\Operation::CREDIT,
		};

		return self::prepare($cProof, $amount, $type, $used, FALSE, $eFinancialYear);

	}

	public static function prepareCash(\cash\Cash $eCash, bool $used): ?array {

		$eCash->expects(['amountIncludingVat', 'type', 'date']);

		$cProof = Proof::model()
			->select(self::getProofSelection())
			->whereId('IN', new CashModel()->select('proof')->whereCash($eCash)->getSql())
			->getCollection();

		// Un échéancier porte une écriture par échéance déjà écrite, et rien ne dit laquelle : la ligne de caisse
		// se prépare donc comme une échéance qui attend encore. Une ligne qui doublerait une échéance écrite se
		// voit proposer compte et 0 %, sans TVA, et c'est la personne qui l'enregistre ou non
		foreach($cProof as $eProof) {

			if($eProof->isPaymentSchedule()) {
				$eProof['written'] = FALSE;
			}

		}

		$type = match($eCash['type']) {
			\cash\Cash::DEBIT => \journal\Operation::DEBIT,
			\cash\Cash::CREDIT => \journal\Operation::CREDIT,
		};

		return self::prepare($cProof, $eCash['amountIncludingVat'], $type, $used, TRUE, \financialYear\FinancialYearLib::getByDate($eCash['date']));

	}

	/**
	 * Les justificatifs des opérations attribuées ensemble, ou d'une ligne de caisse : le groupe
	 * « Justificatif » les montre même quand aucun ne remplit la grille (planche 14, G1-6).
	 */
	public static function getByCashflows(\Collection $cCashflow): \Collection {

		return Proof::model()
			->select(self::getFieldSelection())
			->whereId('IN', new CashflowModel()->select('proof')->whereCashflow('IN', $cCashflow)->getSql())
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	public static function getByCash(\cash\Cash $eCash): \Collection {

		return Proof::model()
			->select(self::getFieldSelection())
			->whereId('IN', new CashModel()->select('proof')->whereCash($eCash)->getSql())
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	private static function getFieldSelection(): array {
		return ['id', ...Proof::getNameSelection(), 'type', 'files'];
	}

	/**
	 * Au rattachement, le numéro du justificatif comble la référence de pièce des écritures qui n'en
	 * portent pas : celles du groupe rattaché, ou issues de l'opération bancaire ou de la ligne de
	 * caisse rattachée (R-19b). Il ne remplace jamais une référence (R-19), et ne touche aucune écriture
	 * que `acceptWrite()` refuse (validée, d'un exercice clos, écrite par la clôture, d'à nouveau), ni
	 * une écriture reprise d'un FEC, que `acceptWrite()` laisse modifier en exercice ouvert : sa pièce est
	 * celle du fichier du cabinet, que le justificatif accompagne sans la réécrire.
	 */
	public static function updateMissingDocument(Proof $eProof, array $hashes): void {

		if($hashes === []) {
			return;
		}

		$document = Proof::model()
			->select('number')
			->whereId($eProof)
			->get()
			->getNumberDocument();

		if($document === NULL) {
			return;
		}

		$cOperation = \journal\Operation::model()
			->select(['id', 'hash', 'number', 'vatDeclaration', 'isOpening', 'financialYear' => ['status']])
			->whereHash('IN', $hashes)
			->whereDocument(NULL)
			->getCollection()
			->find(fn(\journal\Operation $eOperation) => ($eOperation->acceptWrite() and $eOperation->isFecImported() === FALSE));

		\journal\OperationLib::updateMissingDocument($cOperation, $document);

	}


	/**
	 * Au détachement, le numéro que le justificatif avait recopié (`updateMissingDocument()`) quitte les
	 * écritures : laissé, il justifierait le groupe à la place du justificatif retiré (décidé le
	 * 2026-11-13). Une pièce qui porte un autre numéro reste, qu'elle ait été saisie ou corrigée.
	 * Les justificatifs qui restent rattachés (`$cProof`) comblent ensuite la pièce vidée, comme à leur
	 * propre rattachement : celui qui porte le même numéro le remet.
	 */
	public static function deleteCopiedDocument(Proof $eProof, array $hashes, \Collection $cProof): void {

		$cOperation = self::getCopiedDocuments($eProof, $hashes);

		if($cOperation->empty()) {
			return;
		}

		\journal\OperationLib::deleteCopiedDocument($cOperation, $cOperation->first()['document']);

		foreach($cProof as $eProofRemaining) {
			self::updateMissingDocument($eProofRemaining, $hashes);
		}

	}

	/**
	 * Les écritures dont `deleteCopiedDocument()` effacera la pièce : celles qui portent le numéro du
	 * justificatif, sous la même règle que le rattachement qui l'a écrit. Une pièce reprise d'un FEC qui
	 * égale le numéro reste donc au détachement, et justifie encore son groupe (`OperationLib::remainsJustified()`).
	 */
	public static function getCopiedDocuments(Proof $eProof, array $hashes): \Collection {

		if($hashes === []) {
			return new \Collection();
		}

		$document = Proof::model()
			->select('number')
			->whereId($eProof)
			->get()
			->getNumberDocument();

		if($document === NULL) {
			return new \Collection();
		}

		return \journal\Operation::model()
			->select(['id', 'hash', 'number', 'document', 'vatDeclaration', 'isOpening', 'financialYear' => ['status']])
			->whereHash('IN', $hashes)
			->whereDocument($document)
			->getCollection()
			->find(fn(\journal\Operation $eOperation) => ($eOperation->acceptWrite() and $eOperation->isFecImported() === FALSE));

	}

	/**
	 * Au rattachement, le tiers des écritures comble celui du justificatif qui n'en porte pas (R-61), quand
	 * elles n'en nomment qu'un : c'est le fournisseur que la saisie a exigé. Il ne remplace jamais un tiers,
	 * ni l'absence que l'utilisateur a choisie en retirant le tiers de la fiche, et s'écrit sans `edited`,
	 * comme celui de la lecture, puisqu'il n'a pas été choisi sur la fiche. Un tiers que le SIREN ou le
	 * numéro de TVA de la pièce contredit ne s'écrit pas (`MatchLib::isThirdPartyContradicted()`) : la
	 * fiche signale le désaccord (`getThirdPartiesByCashflow()`).
	 */
	public static function updateMissingThirdParty(Proof $eProof, array $hashes): void {

		$cThirdParty = self::getThirdPartiesByHashes($hashes);

		if($cThirdParty->count() !== 1) {
			return;
		}

		$eThirdParty = $cThirdParty->first();

		$eProof = Proof::model()
			->select(Proof::getSelection())
			->whereId($eProof)
			->get();

		ProofLib::fillLinks(new \Collection([$eProof]));

		// Ce que la fiche refuse de corriger, un exercice clos par exemple, ne se corrige pas d'office
		if(
			$eProof['thirdParty']->notEmpty() or
			$eProof['edited']->value(Proof::THIRD_PARTY) or
			$eProof->acceptCorrectProperty('thirdParty') === FALSE or
			MatchLib::isThirdPartyContradicted($eProof, $eThirdParty, \structure\Structure::getConnected())
		) {
			return;
		}

		$eProof['thirdParty'] = $eThirdParty;

		ProofLib::update($eProof, ['thirdParty']);

	}

	/**
	 * Les tiers des écritures des opérations bancaires rattachées au justificatif qui le règlent à coup
	 * quasi sûr (`SuggestionLib::isQuasiSure()`), lues par leurs groupes comme au rattachement
	 * (`CashflowLib::create()`). Une proposition n'en fait pas partie : elle se recalcule.
	 */
	public static function getThirdPartiesByCashflow(Proof $eProof): \Collection {

		$cCashflow = \bank\Cashflow::model()
			->select(['id', 'amount', 'date', 'memo', 'name'])
			->whereId('IN', new CashflowModel()->select('cashflow')->whereProof($eProof)->getSql())
			->getCollection();

		$hashes = [];

		foreach($cCashflow as $eCashflow) {

			if(SuggestionLib::isQuasiSure($eProof, $eCashflow)) {
				$hashes = array_merge($hashes, OperationLib::getGroupsByCashflow($eCashflow)->getKeys());
			}

		}

		return self::getThirdPartiesByHashes(array_values(array_unique($hashes)));

	}

	/**
	 * Les tiers distincts que des groupes d'écritures nomment, avec ce qui les identifie, triés par nom.
	 */
	private static function getThirdPartiesByHashes(array $hashes): \Collection {

		if($hashes === []) {
			return new \Collection();
		}

		return \thirdParty\ThirdParty::model()
			->select(['id', 'name', 'siren', 'siret', 'vatNumber'])
			->whereId('IN', new \journal\OperationModel()->select('thirdParty')->whereHash('IN', $hashes)->whereThirdParty('!=', NULL)->getSql())
			->sort(['name' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Un numéro saisi ou lu après le rattachement comble aussi la référence de pièce vide des écritures
	 * déjà justifiées (G2-2) : par le groupe rattaché, par l'opération bancaire ou par la ligne de
	 * caisse. Sans quoi compléter un justificatif rattaché laisserait ses écritures sans pièce à la
	 * clôture.
	 */
	public static function updateMissingDocumentByProof(Proof $eProof): void {

		$hashes = array_merge(
			Operation::model()
				->whereProof($eProof)
				->getColumn('hash'),
			new \journal\OperationModel()
				->whereHash('!=', NULL)
				->whereId('IN', new \journal\OperationCashflowModel()
					->select('operation')
					->whereCashflow('IN', new CashflowModel()->select('cashflow')->whereProof($eProof)->getSql('t'))
					->getSql())
				->getColumn('hash'),
			\cash\Cash::model()
				->whereAccountingHash('!=', NULL)
				->whereId('IN', new CashModel()->select('cash')->whereProof($eProof)->getSql())
				->getColumn('accountingHash')
		);

		self::updateMissingDocument($eProof, array_values(array_unique($hashes)));

	}

	public static function getProof(int $id): Proof {

		return Proof::model()
			->select(self::getProofSelection() + [
				'attached' => ProofLib::getAttachedSql(),
			])
			->whereId($id)
			->get();

	}

	/**
	 * Ce que la fiche lit pour proposer « Créer les écritures comptables » (`isWritable`, `eOperationDocumented`),
	 * posé sur chaque justificatif d'une liste pour le glissé de son rang. La liste ne le décide que pour un
	 * justificatif qui n'est pas rattaché : un justificatif rattaché ne se saisit que par l'opération bancaire qui
	 * attend (`isAttachedBeforeInvoice()`), une dizaine de requêtes par rang, et sa saisie se propose sur la fiche et
	 * dans le glissé de cette opération. Un échéancier non rattaché n'a pas d'échéance prélevée à écrire
	 * (`isInstallmentWritable()`) : la liste l'écarte sans les lectures que la réponse coûterait. L'écriture déjà
	 * passée se cherche en une requête pour toute la liste, et seulement pour les justificatifs qui se saisissent
	 * (`getOperationByNumber()`).
	 */
	public static function fillWritable(\Collection $cProof): void {

		$eStructure = \structure\Structure::getConnected();

		$cProofWritable = new \Collection();

		// Un justificatif en devise se convertit avant de se décider (`convert()`) : les taux des justificatifs que la page
		// décide se lisent ensemble
		$decided = [];
		$dates = [];

		foreach($cProof as $eProof) {

			$decided[$eProof['id']] = (
				$eStructure->canManageAccounting() and
				$eProof['attached'] === FALSE and
				$eProof->assertAttach() and
				$eProof->isPaymentSchedule() === FALSE
			);

			if($decided[$eProof['id']] and $eProof['currency'] !== NULL and $eProof['currency'] !== self::CURRENCY and $eProof['date'] !== NULL) {
				$dates[$eProof['currency']][] = $eProof['date'];
			}

		}

		$exchangeRates = \company\ExchangeRateLib::getByDates($dates);

		foreach($cProof as $eProof) {

			$eProof['isWritable'] = (
				$decided[$eProof['id']] and
				self::isWritable($eStructure, $eProof, self::getFinancialYearForJournal($eProof, $eStructure['eFinancialYear']), exchangeRates: $exchangeRates)
			);

			$eProof['eOperationDocumented'] = new \journal\Operation();

			if($eProof['isWritable'] and $eProof->getNumberDocument() !== NULL and $eProof['thirdParty']->notEmpty()) {
				$cProofWritable[$eProof['id']] = $eProof;
			}

		}

		if($cProofWritable->empty()) {
			return;
		}

		$cOperation = \journal\Operation::model()
			->select(['id', 'document', 'thirdParty'])
			->whereDocument('IN', array_unique($cProofWritable->makeArray(fn(Proof $eProof) => $eProof->getNumberDocument())))
			->whereThirdParty('IN', array_unique($cProofWritable->makeArray(fn(Proof $eProof) => $eProof['thirdParty']['id'])))
			->sort(['id' => SORT_ASC])
			->getCollection();

		// La première écriture de chaque pièce et de chaque tiers, comme `getOperationByNumber()`, la pièce comparée
		// comme la base la compare (`utf8mb4_general_ci`) : sans casse, sans accent, sans espace finale
		$key = fn(string $document, int $thirdParty) => mb_strtoupper(preg_replace('/\p{Mn}/u', '', \Normalizer::normalize(rtrim($document, ' '), \Normalizer::FORM_D))).'|'.$thirdParty;

		$operations = [];

		foreach($cOperation as $eOperation) {
			$operations[$key($eOperation['document'], $eOperation['thirdParty']['id'])] ??= $eOperation;
		}

		foreach($cProofWritable as $eProof) {
			$eProof['eOperationDocumented'] = $operations[$key($eProof->getNumberDocument(), $eProof['thirdParty']['id'])] ?? new \journal\Operation();
		}

	}

	/**
	 * L'écriture déjà passée pour un justificatif, qui remplace « Créer les écritures comptables » par « Voir
	 * l'écriture » sur sa fiche (R-53) : la première dont la pièce est son numéro et le tiers le sien. Le
	 * tiers s'ajoute ici au numéro, que la conservation regarde sans lui (`ProofLib::fillDocumented()`) : deux
	 * fournisseurs peuvent émettre le même numéro de facture, et proposer de créer une écriture qui manque
	 * se répare d'une saisie, alors qu'un justificatif détruit sous une écriture qui le cite ne se rattrape
	 * pas. Sans numéro ou sans tiers, aucune : le nom du fichier que le point des dettes écrit en pièce ne
	 * désigne pas une facture, et un numéro court comme « 1 » se retrouve sur des centaines d'écritures sans
	 * tiers, dont aucune n'est plus la sienne qu'une autre.
	 */
	public static function getOperationByNumber(Proof $eProof): \journal\Operation {

		$eProof->expects(['number', 'thirdParty']);

		$document = $eProof->getNumberDocument();

		if($document === NULL or $eProof['thirdParty']->empty()) {
			return new \journal\Operation();
		}

		return \journal\Operation::model()
			->select('id')
			->whereDocument($document)
			->whereThirdParty($eProof['thirdParty'])
			->sort(['id' => SORT_ASC])
			->get();

	}

	/**
	 * L'exercice où s'écrit un justificatif : celui de sa date lue quand il est ouvert, même s'il n'est
	 * pas l'exercice affiché (L3-20). Une date lue dans un exercice clos ne s'y écrit pas : l'achat se
	 * constate dans l'exercice du jour quand il est ouvert, plutôt que dans un exercice futur ouvert
	 * d'avance, et dans l'exercice affiché à défaut (L3-24) ; la dette relève de la clôture (L3d). Un
	 * échéancier s'écrit dans l'exercice du prélèvement de l'échéance que la saisie écrit
	 * (getInstallmentCashflow()), jamais dans celui de la date de la pièce.
	 */
	public static function getFinancialYearForJournal(Proof $eProof, \financialYear\FinancialYear $eFinancialYearCurrent): \financialYear\FinancialYear {

		return self::getFinancialYearForInstallment($eProof, $eFinancialYearCurrent, self::getInstallmentCashflow($eProof));

	}

	// L'exercice de getFinancialYearForJournal(), sur l'échéance à écrire déjà lue, vide quand aucune ne l'est
	private static function getFinancialYearForInstallment(Proof $eProof, \financialYear\FinancialYear $eFinancialYearCurrent, \bank\Cashflow $eCashflowInstallment): \financialYear\FinancialYear {

		$dates = $eCashflowInstallment->empty() ? [$eProof['date'], \Clock::date()] : [$eCashflowInstallment['date']];

		foreach($dates as $date) {

			$eFinancialYear = ProofLib::getFinancialYear($date);

			if($eFinancialYear->notEmpty() and $eFinancialYear['status'] === \financialYear\FinancialYear::OPEN) {
				return $eFinancialYear;
			}

		}

		return $eFinancialYearCurrent;

	}

	/**
	 * Une écriture se crée depuis un justificatif d'achat à rattacher qui a ses valeurs, quand le livre
	 * journal de l'exercice accepte une saisie : jamais au livre des recettes, qui ne tient pas la
	 * contrepartie d'une dépense (L3-9). Une vente n'en propose pas : la saisie n'écrit que des charges. Un
	 * mouvement d'espèces non plus, son écriture étant celle de l'opération bancaire (`Proof::isCashMovement()`),
	 * ni un appel de cotisations dont les échéances se confirment, dont le total n'est la charge d'aucune
	 * opération (`Proof::getInstallments()`), ni un paiement d'impôt, qui solde une dette fiscale sans rien
	 * acheter (`Proof::isTaxPayment()`), ni une relance, dont l'achat est celui de la facture qu'elle réclame
	 * (`Proof::isReminder()`), ni un bulletin de paie, dont la charge brute ne se porte pas au net payé
	 * (`Proof::isPayslip()`), ni un relevé bancaire, dont les mouvements partent dans les imports de la banque
	 * (`Proof::isBankStatement()`). Un échéancier se saisit à l'engagement seulement, une échéance prélevée à la
	 * fois (isInstallmentWritable()).
	 * À l'engagement, une facture rattachée à l'opération bancaire qui la règle se saisit encore, tant
	 * que l'opération attend (isAttachedBeforeInvoice()). `$lock` relit sous verrou ce qui le décide, dans
	 * la transaction qui écrit et avant sa première écriture. `$exchangeRates` passe à `convert()` les taux
	 * qu'une liste a lus pour toute sa page.
	 */
	public static function isWritable(\structure\Structure $eStructure, Proof $eProof, \financialYear\FinancialYear $eFinancialYear, bool $lock = FALSE, array $exchangeRates = []): bool {

		if($eProof->isBankStatement()) {
			return FALSE;
		}

		$isOpen = self::isJournalOpen($eStructure, $eProof, $eFinancialYear);

		if($eProof->isPaymentSchedule()) {
			return ($isOpen and self::isInstallmentWritable($eProof, $eFinancialYear, $lock));
		}

		$eProofConverted = self::convert($eProof, $exchangeRates);

		return (
			$isOpen and
			$eProof->isCashMovement() === FALSE and
			$eProof->isTaxPayment() === FALSE and
			$eProof->isReminder() === FALSE and
			$eProof->isPayslip() === FALSE and
			$eProof->getInstallments() === NULL and
			self::getFill($eProofConverted, abs($eProofConverted['amount']), self::getType($eProofConverted)) !== NULL and
			(
				($eProof['attached'] === FALSE and $eProof->assertAttach()) or
				self::isAttachedBeforeInvoice($eProof, $eFinancialYear, $lock)
			)
		);

	}

	// Ce que toute saisie depuis un justificatif demande, quelle que soit sa nature (isWritable())
	private static function isJournalOpen(\structure\Structure $eStructure, Proof $eProof, \financialYear\FinancialYear $eFinancialYear): bool {

		$eProof->expects(['attached', 'direction', 'nature', 'amount', 'installments']);

		return (
			$eStructure->canManageAccounting() and
			$eFinancialYear->notEmpty() and
			$eFinancialYear['status'] === \financialYear\FinancialYear::OPEN and
			$eFinancialYear->isCashReceipts() === FALSE and
			$eProof['direction'] === Proof::IN and
			$eProof['amount'] !== NULL
		);

	}

	/**
	 * Une facture rattachée à l'opération bancaire qui la règle se saisit encore tant qu'aucune écriture
	 * ne porte le justificatif. À l'engagement, elle s'inscrit au 401 avant que l'opération ne la règle :
	 * il faut un fournisseur nommé, un 401 au plan, une opération qui attend, aucune facture électronique
	 * appariée et aucune facture de sa pièce qui attende déjà son règlement (`getOpenInvoice()`). En
	 * trésorerie, il n'y a pas de 401 : la charge ne s'écrit que contre l'opération elle-même, et seulement
	 * quand elle se propose en payeur. Une ligne de caisse ou une opération déjà écrite ferment la saisie :
	 * elle doublerait une charge.
	 */
	private static function isAttachedBeforeInvoice(Proof $eProof, \financialYear\FinancialYear $eFinancialYear, bool $lock): bool {

		$eProof->expects(['nature', 'thirdParty', 'invoicing']);

		if(\preaccounting\BankLib::isInvoiceProof($eProof) === FALSE) {
			return FALSE;
		}

		$isAccrual = $eFinancialYear->isAccrualEnabled();

		// Apparié à une facture électronique, le justificatif s'écrit par l'import de celle-ci, qui en est la source
		if(
			$isAccrual and (
				$eProof['thirdParty']->empty() or
				$eProof['invoicing']->notEmpty() or
				\account\AccountLib::askByClass(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, $eFinancialYear)->empty()
			)
		) {
			return FALSE;
		}

		$mOperation = Operation::model()->whereProof($eProof);
		$mCash = Cash::model()->whereProof($eProof);

		if($lock) {
			self::lockProof($eProof, $isAccrual);
			$mOperation->option('for-update');
			$mCash->option('for-update');
		}

		if($mOperation->exists() or $mCash->exists()) {
			return FALSE;
		}

		if($isAccrual === FALSE) {
			return self::getCashflowPayment($eProof, $eFinancialYear, $lock)['eCashflow']->notEmpty();
		}

		$cCashflow = self::getAttachedCashflows($eProof, $lock);

		if(
			$cCashflow->empty() or
			$cCashflow->find(fn(\bank\Cashflow $eCashflow) => (
				$eCashflow['status'] !== \bank\Cashflow::WAITING or
				$eCashflow['reconciliationStatus'] !== NULL
			))->notEmpty()
		) {
			return FALSE;
		}

		$eOperationOpen = self::getOpenInvoice($eProof, $lock);

		return ($eOperationOpen->empty() or $eOperationOpen['isDocument'] === FALSE);

	}

	/**
	 * Les verrous d'une saisie depuis le justificatif, avant ceux de ses écritures et de ses opérations
	 * bancaires. La ligne du justificatif d'abord : elle sérialise deux saisies, ou une saisie et un
	 * détachement (CashflowLib::lockDeleteWritten()), avant les verrous d'intervalle que posent les lectures
	 * suivantes. Puis, à l'engagement, celle du fournisseur : deux factures du même tiers écrivent leur 401
	 * dans le même intervalle que verrouille `getOpenInvoice()`, et l'attribution prend le tiers avant
	 * l'opération bancaire (`CashflowLib::lockSupplierDebt()`), dans l'ordre suivi ici.
	 */
	private static function lockProof(Proof $eProof, bool $withSupplier): void {

		Proof::model()
			->select('id')
			->whereId($eProof['id'])
			->option('for-update')
			->get();

		if($withSupplier) {

			\thirdParty\ThirdParty::model()
				->select('id')
				->whereId($eProof['thirdParty']['id'])
				->option('for-update')
				->get();

		}

	}

	/**
	 * Un échéancier se saisit à l'engagement, une échéance prélevée à la fois : la charge au 401 de son
	 * fournisseur, puis son règlement par l'opération qui la prélève (PCG, art. 1214-40 ; choix du produit
	 * décidé le 2026-11-23). Il faut des échéances qui font encore le total, un fournisseur nommé, un 401 au
	 * plan, aucune facture électronique appariée, aucune ligne de caisse rattachée, qui doublerait la charge,
	 * et une échéance à écrire (getInstallmentCashflow()). En trésorerie, sans 401, l'échéance reste une
	 * charge directe de l'opération. Les verrous suivent l'ordre d'isAttachedBeforeInvoice() : justificatif,
	 * fournisseur, puis opérations : l'échéance se lit donc après les deux premiers.
	 */
	private static function isInstallmentWritable(Proof $eProof, \financialYear\FinancialYear $eFinancialYear, bool $lock): bool {

		return (
			self::isInstallmentOpen($eProof, $eFinancialYear, $lock) and
			self::isInstallmentFilled($eProof, self::getInstallmentCashflow($eProof, $lock))
		);

	}

	// Ce qu'isInstallmentWritable() demande à l'échéancier lui-même, avant de lire l'échéance à écrire
	private static function isInstallmentOpen(Proof $eProof, \financialYear\FinancialYear $eFinancialYear, bool $lock): bool {

		$eProof->expects(['thirdParty', 'invoicing']);

		// Le plan comptable se lit avec l'exercice de chaque compte (`Account::getSelection()`), celui que la
		// sélection des opérations a déjà lu : une lecture de plus, une seule fois par exercice (`AccountLib::deferred()`)
		if(
			$eFinancialYear->isAccrualEnabled() === FALSE or
			$eProof->getInstallments() === NULL or
			$eProof['thirdParty']->empty() or
			$eProof['invoicing']->notEmpty() or
			\account\AccountLib::askByClass(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, $eFinancialYear)->empty()
		) {
			return FALSE;
		}

		$mCash = Cash::model()->whereProof($eProof);

		if($lock) {
			self::lockProof($eProof, TRUE);
			$mCash->option('for-update');
		}

		return ($mCash->exists() === FALSE);

	}

	// Une échéance est à écrire (`$eCashflow`, vide sinon), et ses écritures se remplissent (getFill())
	private static function isInstallmentFilled(Proof $eProof, \bank\Cashflow $eCashflow): bool {

		if($eCashflow->empty()) {
			return FALSE;
		}

		$eProofInstallment = self::convertInstallment($eProof, $eCashflow);

		return (self::getFill($eProofInstallment, abs($eProofInstallment['amount']), self::getType($eProofInstallment)) !== NULL);

	}

	/**
	 * L'opération bancaire qui prélève l'échéance qu'une saisie de l'échéancier écrit, vide quand aucune
	 * n'est à écrire : parmi les opérations rattachées qui règlent une échéance
	 * (`SuggestionLib::getInstallmentIndex()`), par date puis par identifiant, la première qui attend encore,
	 * datée dans un exercice ouvert à l'engagement. Une opération déjà attribuée a réglé son échéance, écrite
	 * ici ou en charge directe, et une seconde opération sur la même échéance n'en règle aucune autre. Une
	 * opération d'un exercice clos est passée : elle ne s'y écrirait plus, et bloquerait les suivantes pour
	 * toujours. Celle qui attend sans pouvoir régler son échéance (getCashflowPayment()) bloque les
	 * suivantes, que l'écran ne propose qu'après elle (décidé le 2026-11-27). Elle se déduit des seuls liens
	 * en base, jamais d'un identifiant posté, et `$lock` en relit les lignes sous verrou.
	 */
	public static function getInstallmentCashflow(Proof $eProof, bool $lock = FALSE): \bank\Cashflow {

		if($eProof->isPaymentSchedule() === FALSE or $eProof->getInstallments() === NULL) {
			return new \bank\Cashflow();
		}

		$cCashflow = self::getAttachedCashflows($eProof, $lock);
		$cCashflow->sort(['date' => SORT_ASC, 'id' => SORT_ASC]);

		$indexes = [];

		foreach($cCashflow as $eCashflow) {

			$index = SuggestionLib::getInstallmentIndex($eProof, $eCashflow['date'], $eCashflow['amount']);

			if($index === NULL or in_array($index, $indexes, TRUE)) {
				continue;
			}

			$indexes[] = $index;

			$eFinancialYear = ProofLib::getFinancialYear($eCashflow['date']);

			if(
				$eCashflow['status'] === \bank\Cashflow::WAITING and
				$eFinancialYear->notEmpty() and
				$eFinancialYear['status'] === \financialYear\FinancialYear::OPEN and
				$eFinancialYear->isAccrualEnabled()
			) {
				return $eCashflow;
			}

		}

		return new \bank\Cashflow();

	}

	/**
	 * La copie d'un échéancier que la saisie écrit pour l'échéance prélevée par `$eCashflow` : son montant, en
	 * euros, et sa date, celle du prélèvement, que la charge, le 401 et le règlement reprennent dans un seul
	 * exercice (décidé le 2026-11-27). Jamais le total de l'échéancier. Elle ne porte plus d'échéances, et
	 * aucune écriture passée : le justificatif en porte une par échéance déjà écrite, et celle-ci attend
	 * encore. La nature reste, et avec elle l'absence de TVA déductible écrite sur la foi du seul échéancier
	 * (CGI, art. 271, II ; `getRates()`).
	 */
	public static function convertInstallment(Proof $eProof, \bank\Cashflow $eCashflow): Proof {

		$eCashflow->expects(['amount', 'date']);

		$eProofInstallment = clone $eProof;
		$eProofInstallment['amount'] = round(abs($eCashflow['amount']), 2);
		$eProofInstallment['date'] = $eCashflow['date'];
		$eProofInstallment['currency'] = self::CURRENCY;
		$eProofInstallment['installments'] = NULL;
		$eProofInstallment['written'] = FALSE;

		return $eProofInstallment;

	}

	/**
	 * La facture du fournisseur qui attend déjà son règlement au montant du justificatif
	 * (`BankLib::getOpenInvoice()`) : par sa pièce, c'est la même, et la fiche ne la saisit pas une seconde
	 * fois ; par son seul montant, c'est un doute, que la fiche nomme sans laisser l'opération la régler.
	 */
	private static function getOpenInvoice(Proof $eProof, bool $lock): \journal\Operation {

		$eProof->expects(['number', 'thirdParty']);

		$eProofConverted = self::convert($eProof);
		$eThirdParty = \thirdParty\ThirdPartyLib::getById($eProof['thirdParty']['id'], ['id', 'supplierAccountNumber']);

		return \preaccounting\BankLib::getOpenInvoice($eThirdParty, $eProofConverted['amount'], self::getSupplierType($eProofConverted), $eProof->getNumberDocument(), $lock);

	}

	/**
	 * Les opérations bancaires du justificatif, lues à part de ses liens pour que `$lock` verrouille leurs
	 * lignes : c'est leur statut que la saisie et l'attribution se disputent. Lues entières, l'opération qui
	 * paie passant ensuite à prepareOperations(), qui en écrit la banque.
	 */
	private static function getAttachedCashflows(Proof $eProof, bool $lock): \Collection {

		$m = \bank\Cashflow::model()
			->select(\bank\Cashflow::getSelection())
			->whereId('IN', new CashflowModel()->select('cashflow')->whereProof($eProof)->getSql());

		if($lock) {
			$m->option('for-update');
		}

		return $m->getCollection();

	}

	/**
	 * L'opération bancaire rattachée qui peut payer la facture dans la même saisie (`eCashflow`), et
	 * sinon pourquoi elle ne le peut pas (`absence`, NULL quand aucune opération n'est rattachée), avec
	 * l'opération lue (`eCashflowAttached`), dont l'écran dit l'écart. Elle se déduit du seul
	 * lien en base, jamais d'un identifiant posté. Elle paie quand rien ne reste à arbitrer : seule à
	 * porter ce seul justificatif, encore à attribuer, dans le sens du paiement, du même montant au centime
	 * (Q4, un écart se règle depuis l'opération), avec des montants lus qui tombent juste, un mode de
	 * règlement connu, que l'écriture de banque exige, et une date dans l'exercice ouvert où s'écrit la
	 * facture. `$lock` relit tout cela sous verrou, dans la transaction qui écrit. Pour un échéancier, seule
	 * compte l'opération qui prélève l'échéance à écrire (getInstallmentCashflow()), jugée sur cette échéance.
	 */
	public static function getCashflowPayment(Proof $eProof, \financialYear\FinancialYear $eFinancialYear, bool $lock = FALSE): array {

		$eProof->expects(['amount', 'date']);

		if($eProof->isPaymentSchedule()) {
			return self::getInstallmentPayment($eProof, $eFinancialYear, $lock, self::getInstallmentCashflow($eProof, $lock));
		}

		return self::getPayment($eProof, $eFinancialYear, $lock, self::getAttachedCashflows($eProof, $lock));

	}

	// Le règlement de getCashflowPayment() pour l'échéance d'un échéancier déjà lue, vide quand aucune n'est à écrire
	private static function getInstallmentPayment(Proof $eProof, \financialYear\FinancialYear $eFinancialYear, bool $lock, \bank\Cashflow $eCashflowInstallment): array {

		if($eCashflowInstallment->empty()) {
			return self::getPayment($eProof, $eFinancialYear, $lock, new \Collection());
		}

		return self::getPayment(self::convertInstallment($eProof, $eCashflowInstallment), $eFinancialYear, $lock, new \Collection([$eCashflowInstallment]));

	}

	// Le règlement de getCashflowPayment(), jugé sur les opérations `$cCashflow` déjà lues
	private static function getPayment(Proof $eProof, \financialYear\FinancialYear $eFinancialYear, bool $lock, \Collection $cCashflow): array {

		if($cCashflow->empty()) {
			return ['eCashflow' => new \bank\Cashflow(), 'eCashflowAttached' => new \bank\Cashflow(), 'absence' => NULL, 'eOperationOpen' => new \journal\Operation()];
		}

		$eCashflow = $cCashflow->first();
		$eOperationOpen = $eFinancialYear->isAccrualEnabled() ? self::getOpenInvoice($eProof, $lock) : new \journal\Operation();
		$eProofConverted = self::convert($eProof);
		$amount = abs($eProofConverted['amount']);

		if(
			$cCashflow->count() > 1 or
			Cashflow::model()->whereCashflow($eCashflow)->whereProof('!=', $eProof)->exists()
		) {
			$absence = self::ABSENCE_SEVERAL;
		} else if($eCashflow['status'] !== \bank\Cashflow::WAITING or $eCashflow['reconciliationStatus'] !== NULL) {
			$absence = self::ABSENCE_ALLOCATED;
		} else if($eCashflow['type'] !== self::getCashflowType($eProofConverted)) {
			$absence = self::ABSENCE_DIRECTION;
		} else if(round(abs($eCashflow['amount']) * 100) !== round($amount * 100)) {
			$absence = self::ABSENCE_AMOUNT;
		} else if(self::getFill($eProofConverted, $amount, self::getType($eProofConverted)) !== self::FULL) {
			$absence = self::ABSENCE_LINES;
		} else if($eCashflow['suggestedMethod']->empty()) {
			$absence = self::ABSENCE_METHOD;
		} else if(ProofLib::getFinancialYear($eCashflow['date'])->is($eFinancialYear) === FALSE or $eFinancialYear['status'] !== \financialYear\FinancialYear::OPEN) {
			$absence = self::ABSENCE_FINANCIAL_YEAR;
		} else if($eOperationOpen->notEmpty()) {
			$absence = self::ABSENCE_OPEN_INVOICE;
		} else {
			return ['eCashflow' => $eCashflow, 'eCashflowAttached' => $eCashflow, 'absence' => NULL, 'eOperationOpen' => $eOperationOpen];
		}

		return ['eCashflow' => new \bank\Cashflow(), 'eCashflowAttached' => $eCashflow, 'absence' => $absence, 'eOperationOpen' => $eOperationOpen];

	}

	// Le sens de l'opération bancaire qui paie : un débit pour une facture, un crédit pour un avoir remboursé
	private static function getCashflowType(Proof $eProof): string {

		return match(self::getType($eProof)) {
			\journal\Operation::DEBIT => \bank\Cashflow::DEBIT,
			\journal\Operation::CREDIT => \bank\Cashflow::CREDIT,
		};

	}

	/**
	 * La saisie d'un justificatif payé de sa poche : la contrepartie au compte de celui qui a payé, choisi
	 * dans « Payé par », puis les écritures de charge. La date ne se reprend que dans l'exercice
	 * de la saisie, dont le formulaire refuserait une autre.
	 */
	public static function prepareJournal(Proof $eProof, \financialYear\FinancialYear $eFinancialYear): array {

		$payment = $eProof['attached']
			? self::getCashflowPayment($eProof, $eFinancialYear)
			: ['eCashflow' => new \bank\Cashflow(), 'eCashflowAttached' => new \bank\Cashflow(), 'absence' => NULL, 'eOperationOpen' => new \journal\Operation()];

		$eCashflowPayment = $payment['eCashflow'];

		$isInstallment = $eProof->isPaymentSchedule();
		$eCashflowInstallment = $isInstallment ? self::getInstallmentCashflow($eProof) : new \bank\Cashflow();

		if($eCashflowInstallment->notEmpty()) {
			$eProof = self::convertInstallment($eProof, $eCashflowInstallment);
		}

		$eProof = self::convert($eProof);

		$type = self::getType($eProof);
		$amount = abs($eProof['amount']);

		$proofWriting = self::prepare(new \Collection([$eProof]), $amount, $type, TRUE, FALSE, $eFinancialYear);

		$accrual = $eFinancialYear->isAccrualEnabled();

		// En trésorerie, la charge payée par l'opération s'écrit à la date de l'opération, avec sa banque
		if($eCashflowPayment->notEmpty() and $accrual === FALSE) {
			$date = $eCashflowPayment['date'];
		} else {
			$date = ($eProof['date'] !== NULL and $eProof['date'] >= $eFinancialYear['startDate'] and $eProof['date'] <= $eFinancialYear['endDate']) ? $eProof['date'] : NULL;
		}

		$description = self::getDescription($eProof);

		$proofWriting['dateClosed'] = ($eProof['date'] !== NULL and $date === NULL and ProofLib::isClosedDate($eProof['date']));
		$proofWriting['kind'] = WithoutProofLib::getKind($eFinancialYear);
		$proofWriting['credit'] = ($type === \journal\Operation::CREDIT);
		$proofWriting['accrual'] = $accrual;
		$proofWriting['cAccountPayer'] = self::getPayers($proofWriting['kind'], $eFinancialYear);
		$proofWriting['withAssociate'] = ($proofWriting['kind'] !== WithoutProofLib::INDIVIDUAL);
		$proofWriting['eCashflowPayment'] = $eCashflowPayment;
		$proofWriting['eCashflowAttached'] = $payment['eCashflowAttached'];
		$proofWriting['cashflowAbsence'] = $payment['absence'];
		$proofWriting['eOperationOpen'] = $payment['eOperationOpen'];

		// Rattachée à l'opération bancaire, la facture se règle par elle : un autre payeur doublerait la
		// charge que l'opération passera. À l'engagement, elle reste due au fournisseur tant que l'opération
		// ne la règle pas (Q1), et en trésorerie, sans 401, l'opération seule la paie (Q3).
		if($eProof['attached']) {
			$proofWriting['cAccountPayer'] = $accrual
				? $proofWriting['cAccountPayer']->find(fn(\account\Account $eAccount) => $eAccount['class'] === \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS)
				: new \Collection();
			$proofWriting['withAssociate'] = FALSE;
		}

		$proofWriting['hasAssociate'] = $proofWriting['cAccountPayer']->find(fn($eAccount) => \account\AccountLib::isAssociateClass($eAccount['class'], $eFinancialYear))->notEmpty();
		$proofWriting['associatePayers'] = self::getAssociatePayers($proofWriting);
		$proofWriting['associateSettlement'] = self::isAssociateSettlement($eFinancialYear, $eProof, self::ASSOCIATE);
		$proofWriting['isInstallment'] = $isInstallment;

		// L'échéance ne s'écrit qu'avec son règlement : au 401 seul, l'opération qui attend la proposerait de
		// nouveau à la saisie suivante, et la charge compterait deux fois (checkJournal())
		if($eCashflowPayment->notEmpty()) {
			$proofWriting['payer'] = self::CASHFLOW;
		} else if($isInstallment) {
			$proofWriting['payer'] = NULL;
		} else {
			$proofWriting['payer'] = self::getPayerDefault($proofWriting['cAccountPayer']);
		}

		$proofWriting['cOperationCharge'] = self::getOperations($eProof, $proofWriting['fill'], $amount, $type, $description, $date, $eFinancialYear);

		$cOperation = new \Collection();

		// Le payeur ouvre la grille : on y lit d'abord le total dû, que les écritures suivantes ventilent.
		// En trésorerie, l'opération porte elle-même la banque, et la grille n'a pas de payeur.
		if($proofWriting['payer'] !== self::CASHFLOW or $accrual) {
			$cOperation[] = self::getPayerOperation($proofWriting, $proofWriting['payer'], $proofWriting['cOperationCharge'], $eFinancialYear);
		}

		foreach($proofWriting['cOperationCharge'] as $eOperation) {
			$cOperation[] = $eOperation;
		}

		$proofWriting['cOperation'] = $cOperation;

		return $proofWriting;

	}

	/**
	 * Ce que la saisie ouverte depuis le justificatif peut écrire, jugé dans la transaction et avant sa
	 * première écriture : le justificatif doit toujours se saisir, et l'opération qui le paie toujours le
	 * payer, relus sous verrou, faute de quoi une saisie concurrente ou un rapprochement survenu depuis
	 * l'ouverture doublerait la charge. C'est l'entrée postée qui se juge, pas le choix « Payé par » de
	 * l'écran. Rattaché à une opération bancaire, le justificatif ne s'écrit ni sur la banque, que
	 * l'opération pose elle-même, ni sur un autre payeur. À l'engagement, la facture va au compte de son
	 * fournisseur, dans le sens de la dette, et du montant de l'opération quand celle-ci la règle dans la
	 * même saisie. En trésorerie, l'opération seule la paie, sans autre contrepartie.
	 *
	 * Payé par un associé, la saisie se juge aussi sur « Payé le » (checkAssociatePayer()).
	 *
	 * @return array{eProof: Proof, eFinancialYear: \financialYear\FinancialYear, eCashflow: \bank\Cashflow, paidAt: ?string, eFinancialYearPaid: \financialYear\FinancialYear, isAssociateSettlement: bool}
	 */
	public static function checkJournal(\structure\Structure $eStructure, int $proofId, ?string $paidBy, array $input): array {

		$eProof = self::getProof($proofId);

		if($eProof->empty()) {
			throw new \NotExpectedAction('Proof not writable');
		}

		$eFinancialYear = self::getFinancialYearForJournal($eProof, $eStructure['eFinancialYear']);
		$checked = [
			'eProof' => $eProof,
			'eFinancialYear' => $eFinancialYear,
			'eCashflow' => new \bank\Cashflow(),
			'paidAt' => NULL,
			'eFinancialYearPaid' => new \financialYear\FinancialYear(),
			'isAssociateSettlement' => FALSE,
		];

		if(self::isWritable($eStructure, $eProof, $eFinancialYear, lock: TRUE) === FALSE) {
			\journal\Operation::fail('proof.notWritable');
			return $checked;
		}

		$isCashflowPayer = ($paidBy === self::CASHFLOW);
		$isInstallment = $eProof->isPaymentSchedule();

		if($isInstallment and $isCashflowPayer === FALSE) {
			\journal\Operation::fail('paidBy.installment');
			return $checked;
		}

		if($isCashflowPayer) {

			$checked['eCashflow'] = self::getCashflowPayment($eProof, $eFinancialYear, lock: TRUE)['eCashflow'];

			if($checked['eCashflow']->empty()) {
				\journal\Operation::fail('paidBy.cashflowGone');
				return $checked;
			}

		}

		if(self::isAssociatePayer($paidBy)) {
			return self::checkAssociatePayer($checked, $paidBy, $input);
		}

		if($eProof['attached'] === FALSE) {
			return $checked;
		}

		$accrual = $eFinancialYear->isAccrualEnabled();

		if($accrual === FALSE and $isCashflowPayer === FALSE) {
			\journal\Operation::fail('paidBy.cashflowAttached');
			return $checked;
		}

		['hasRefused' => $hasRefused, 'supplierCents' => $supplierCents] = self::readSupplierLines($eProof, self::getClassesRefused($eFinancialYear), $input);

		if($accrual) {

			if($hasRefused or $supplierCents === NULL) {
				\journal\Operation::fail('paidBy.supplierAttached');
			} else if($isInstallment and self::isInstallmentChanged($checked['eCashflow'], $supplierCents, $input)) {
				\journal\Operation::fail('paidBy.installmentChanged');
			} else if($isCashflowPayer and $supplierCents !== (int)round(abs($checked['eCashflow']['amount']) * 100)) {
				\journal\Operation::fail('paidBy.cashflowAmount');
			}

		} else if($hasRefused) {
			\journal\Operation::fail('paidBy.cashflowAttached');
		}

		return $checked;

	}

	/**
	 * L'échéance que la grille postée écrit n'est plus celle que la saisie déduit sous verrou : une autre
	 * saisie l'a écrite depuis l'ouverture de l'écran, et la suivante, souvent du même montant, ne se
	 * reconnaît qu'à sa date. Chaque ligne porte la date du prélèvement, et le 401 son montant.
	 */
	private static function isInstallmentChanged(\bank\Cashflow $eCashflow, int $supplierCents, array $input): bool {

		if($supplierCents !== (int)round(abs($eCashflow['amount']) * 100)) {
			return TRUE;
		}

		foreach(var_filter($input['date'] ?? [], 'array') as $date) {

			if($date !== $eCashflow['date']) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * « Payé par » un associé. Un justificatif rattaché se règle par son opération bancaire, que l'associé
	 * paierait une seconde fois. « Payé le » tombe dans un exercice ouvert du même type de comptabilité,
	 * qui reçoit le règlement à l'engagement et l'écriture entière en trésorerie ; il peut précéder la
	 * pièce, quand l'associé a avancé la somme. À l'engagement, la facture va au 401 de son fournisseur,
	 * dans le sens de la dette, sans autre payeur dans la grille ; sans fournisseur ou sans 401 au plan,
	 * aucun compte ne porte la dette jusqu'au règlement, qui ne peut donc pas venir un autre jour que la
	 * pièce. En trésorerie, « Payé le » date l'écriture, et une grille datée d'un autre jour est refusée
	 * plutôt que redatée sans le dire.
	 */
	private static function checkAssociatePayer(array $checked, ?string $paidBy, array $input): array {

		$eProof = $checked['eProof'];
		$eFinancialYear = $checked['eFinancialYear'];
		$accrual = $eFinancialYear->isAccrualEnabled();
		$credit = (self::getType(self::convert($eProof)) === \journal\Operation::CREDIT);

		// Le POST est contournable : un compte courant n'est accepté que parmi ceux que « Payé par » propose dans
		// l'exercice de la pièce (getPayers()), où getAssociateAccount() le retrouve
		if(
			$paidBy !== self::ASSOCIATE and
			self::getPayers(WithoutProofLib::getKind($eFinancialYear), $eFinancialYear)->offsetExists($paidBy) === FALSE
		) {
			throw new \NotExpectedAction('Payer');
		}

		if($eProof['attached']) {
			\journal\Operation::fail($accrual ? 'paidBy.supplierAttached' : 'paidBy.cashflowAttached');
			return $checked;
		}

		// Laissé vide, « Payé le » reprend la date de la pièce, sa valeur par défaut
		$paidAt = var_filter($input['paidAt'] ?? NULL, '?string') ?: $eProof['date'];

		if($paidAt === NULL or \util\DateLib::isValid($paidAt) === FALSE) {
			\journal\Operation::fail('paidAt.check', [$credit]);
			return $checked;
		}

		$eFinancialYearPaid = \financialYear\FinancialYearLib::getOpenFinancialYearByDate($paidAt);

		if($eFinancialYearPaid->empty()) {
			\journal\Operation::fail('paidAt.financialYear', [$credit]);
			return $checked;
		}

		if($eFinancialYearPaid->isCashReceipts() or $eFinancialYearPaid->isAccrualEnabled() !== $accrual) {
			\journal\Operation::fail('paidAt.regime', [$credit]);
			return $checked;
		}

		// Le compte courant de l'associé s'écrit dans l'exercice de « Payé le » (getAssociateAccount()), et c'est la
		// forme de cet exercice qui l'admet : une entreprise individuelle n'a pas d'associé (PCG, art. 1214-45). « Un
		// associé » qu'aucun des deux exercices ne propose est un POST contourné.
		if(WithoutProofLib::getKind($eFinancialYearPaid) === WithoutProofLib::INDIVIDUAL) {

			if($paidBy === self::ASSOCIATE and WithoutProofLib::getKind($eFinancialYear) === WithoutProofLib::INDIVIDUAL) {
				throw new \NotExpectedAction('Payer');
			}

			\journal\Operation::fail('paidAt.legalCategory', [$credit]);
			return $checked;

		}

		$checked['paidAt'] = $paidAt;
		$checked['eFinancialYearPaid'] = $eFinancialYearPaid;
		$checked['isAssociateSettlement'] = self::isAssociateSettlement($eFinancialYear, $eProof, $paidBy);

		if($accrual === FALSE) {

			foreach(var_filter($input['date'] ?? [], 'array') as $date) {

				if($date !== $paidAt) {
					\journal\Operation::fail('paidAt.date', [$credit]);
					break;
				}

			}

			return $checked;

		}

		if($checked['isAssociateSettlement'] === FALSE) {

			if($paidAt !== $eProof['date']) {
				\journal\Operation::fail($eProof['thirdParty']->empty() ? 'paidAt.thirdParty' : 'paidAt.supplierAccount', [$credit]);
			}

			return $checked;

		}

		$classesRefused = self::getClassesRefused($eFinancialYear);
		$classesRefused[] = \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS;

		['hasRefused' => $hasRefused, 'supplierCents' => $supplierCents] = self::readSupplierLines($eProof, $classesRefused, $input);

		if($hasRefused or $supplierCents === NULL) {
			\journal\Operation::fail('paidAt.supplier', [$credit]);
		}

		return $checked;

	}

	/**
	 * Les comptes qu'une saisie réglée ailleurs que dans la grille n'y écrit pas : les autres payeurs et la
	 * banque. À l'engagement, le 401 du fournisseur reste, la facture lui étant due ; en trésorerie, aucun
	 * compte fournisseur ne porte de dette.
	 */
	private static function getClassesRefused(\financialYear\FinancialYear $eFinancialYear): array {

		$classesRefused = self::getPayers(WithoutProofLib::getKind($eFinancialYear), $eFinancialYear)->getColumn('class');
		$classesRefused[] = \account\AccountSetting::BANK_ACCOUNT_CLASS;

		if($eFinancialYear->isAccrualEnabled()) {
			return array_values(array_diff($classesRefused, [\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS]));
		}

		return array_merge($classesRefused, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASSES);

	}

	/**
	 * Ce que l'entrée postée écrit au fournisseur du justificatif, dans le sens de la dette, en centimes, ou
	 * NULL sans aucune ligne à lui, et si elle écrit un compte refusé.
	 *
	 * @return array{hasRefused: bool, supplierCents: ?int}
	 */
	private static function readSupplierLines(Proof $eProof, array $classesRefused, array $input): array {

		$typeSupplier = self::getSupplierType(self::convert($eProof));

		$accountLabels = var_filter($input['accountLabel'] ?? [], 'array');
		$accountNumbers = var_filter($input['accountNumber'] ?? [], 'array');
		$thirdParties = var_filter($input['thirdParty'] ?? [], 'array');
		$types = var_filter($input['type'] ?? [], 'array');
		$amounts = var_filter($input['amount'] ?? [], 'array');

		$hasRefused = FALSE;
		$supplierCents = NULL;

		foreach(array_keys($amounts) as $index) {

			// Le libellé porte le sous-compte quand la grille en a choisi un, le numéro sinon
			$account = (string)($accountLabels[$index] ?? '') ?: (string)($accountNumbers[$index] ?? '');

			if(\account\AccountLabelLib::isFromClasses($account, $classesRefused)) {
				$hasRefused = TRUE;
			} else if(
				\account\AccountLabelLib::isFromClasses($account, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASSES) and
				(int)($thirdParties[$index] ?? 0) === $eProof['thirdParty']['id'] and
				($types[$index] ?? NULL) === $typeSupplier
			) {
				$supplierCents = ($supplierCents ?? 0) + (int)round((float)$amounts[$index] * 100);
			}

		}

		return ['hasRefused' => $hasRefused, 'supplierCents' => $supplierCents];

	}

	/**
	 * La trame choisie dans la saisie ouverte depuis le justificatif, sans rien écrire. La pièce garde son
	 * TTC, sa TVA par taux, son tiers, sa date et son payeur ; la trame ne donne que les comptes, les
	 * libellés et le coefficient de TVA non déductible, appliqué à la TVA lue (décidé le 2026-11-12). Un
	 * refus passe par la chaîne d'erreur, sur le champ de la trame, et laisse les écritures de la pièce.
	 *
	 * @return array{cOperationCharge: \Collection, vatGap: ?array}
	 */
	public static function applyPattern(array $proofWriting, \journal\Pattern $ePattern, \financialYear\FinancialYear $eFinancialYear): array {

		$computed = self::computePattern($proofWriting, $ePattern, $eFinancialYear);

		if($computed['refusal'] !== NULL) {

			[$refusal, $arguments] = $computed['refusal'];
			\journal\Pattern::fail($refusal, $arguments, wrapper: 'patternChoice');

			return ['cOperationCharge' => $proofWriting['cOperationCharge'], 'vatGap' => NULL];

		}

		return ['cOperationCharge' => $computed['cOperationCharge'], 'vatGap' => $computed['vatGap']];

	}

	/**
	 * La trame choisie depuis le justificatif, comme `applyPattern()`, à ceci près qu'une trame d'une ligne qui
	 * autoliquide vaut l'interrupteur « TVA autoliquidée » de la fiche (décidé le 2026-12-14) : un achat qui ne
	 * porte aucune TVA et n'est pas autoliquidé le devient, enregistré sur la pièce, et les écritures suivent.
	 * Une trame refusée ne bascule rien, et la grille revient à la pièce telle qu'elle est en base. Une trame qui
	 * répartit ne bascule pas la pièce : elle dit l'autoliquidation ligne par ligne, et refuse une pièce autoliquidée.
	 * `proofWriting` est la saisie de la pièce telle que ce choix la laisse.
	 *
	 * @return array{cOperationCharge: \Collection, vatGap: ?array, proofWriting: array}
	 */
	public static function choosePattern(\structure\Structure $eStructure, Proof $eProof, \journal\Pattern $ePattern, \financialYear\FinancialYear $eFinancialYear): array {

		$chosen = self::computeChosenPattern($eStructure, $eProof, $ePattern, $eFinancialYear);

		if($chosen['refusal'] !== NULL) {

			[$refusal, $arguments] = $chosen['refusal'];
			\journal\Pattern::fail($refusal, $arguments, wrapper: 'patternChoice');

			return ['cOperationCharge' => $chosen['cOperationCharge'], 'vatGap' => NULL, 'proofWriting' => $chosen['proofWriting']];

		}

		if($chosen['eProofAutoLiquidated']->notEmpty()) {

			// `edited` part avec la mention, comme de la fiche : une relecture de la pièce ne la réécrit plus
			ProofLib::update($chosen['eProofAutoLiquidated'], $chosen['properties']);

			// Une correction de ce que le document porte, comme l'interrupteur de la fiche
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_CORRECT, ['proof' => $chosen['eProofAutoLiquidated'], 'eOld' => $eProof, 'properties' => ['vatAutoLiquidation']]);

		}

		return ['cOperationCharge' => $chosen['cOperationCharge'], 'vatGap' => $chosen['vatGap'], 'proofWriting' => $chosen['proofWriting']];

	}

	/**
	 * Ce que `choosePattern()` décide, sans rien écrire ni rien dire : le refus de la trame, les écritures de
	 * charge, l'écart de TVA, et la pièce passée autoliquidée avec les propriétés construites pour l'enregistrer
	 * (vide quand la trame ne la bascule pas ou se refuse). `proofWriting` est la saisie de la pièce telle que
	 * la trame la lit. La vérification d'une écriture de plusieurs pièces s'en sert avant que rien ne s'écrive.
	 *
	 * @return array{refusal: ?array, cOperationCharge: \Collection, vatGap: ?array, eProofAutoLiquidated: Proof, properties: array, proofWriting: array}
	 */
	public static function computeChosenPattern(\structure\Structure $eStructure, Proof $eProof, \journal\Pattern $ePattern, \financialYear\FinancialYear $eFinancialYear): array {

		$properties = new \PropertyList('update');
		$eProofAutoLiquidated = self::buildPatternAutoLiquidation($eProof, $ePattern, $properties);

		$proofWriting = self::prepareJournal($eProofAutoLiquidated->empty() ? $eProof : $eProofAutoLiquidated, $eFinancialYear);
		$computed = self::computePattern($proofWriting, $ePattern, $eFinancialYear);

		// Une trame refusée ne bascule rien, et la grille revient à la pièce telle qu'elle est en base
		if($computed['refusal'] !== NULL) {

			if($eProofAutoLiquidated->notEmpty()) {
				$proofWriting = self::prepareJournal($eProof, $eFinancialYear);
			}

			return [
				'refusal' => $computed['refusal'],
				'cOperationCharge' => $proofWriting['cOperationCharge'],
				'vatGap' => NULL,
				'eProofAutoLiquidated' => new Proof(),
				'properties' => [],
				'proofWriting' => $proofWriting,
			];

		}

		return [
			'refusal' => NULL,
			'cOperationCharge' => $computed['cOperationCharge'],
			'vatGap' => $computed['vatGap'],
			'eProofAutoLiquidated' => $eProofAutoLiquidated,
			'properties' => $properties->getBuilt(),
			'proofWriting' => $proofWriting,
		];

	}

	/**
	 * Une copie de l'achat passé autoliquidé par la trame, ou un élément vide quand la trame ne le bascule pas.
	 * Une vente, ou une pièce qui porte une TVA facturée, ne bascule pas : elle ne devient pas autoliquidée
	 * (`Proof::isAutoLiquidated()`). Seule la mention se construit : la TVA de la pièce est déjà nulle ou non
	 * lue, et une facture payée avant d'être reçue, rattachée, ne laisse plus corriger sa TVA lue
	 * (`Proof::acceptCorrectProperty()`), quand la mention ne change rien de ce que le paiement couvre.
	 */
	private static function buildPatternAutoLiquidation(Proof $eProof, \journal\Pattern $ePattern, \PropertyList $properties): Proof {

		if(
			$ePattern->empty() or
			$ePattern['status'] !== \journal\Pattern::ACTIVE or
			\journal\PatternLib::getLinesLoaded($ePattern)->empty() or
			\journal\PatternLib::isSplit($ePattern) or
			$eProof['vatAutoLiquidation']
		) {
			return new Proof();
		}

		$ePatternLine = \journal\PatternLib::getLinesLoaded($ePattern)->find(fn(\journal\PatternLine $e) => $e['amountMode'] === \journal\PatternLine::FULL)->first();

		if($ePatternLine['vatRule'] !== \journal\PatternLine::VAT_AUTO_LIQUIDATION) {
			return new Proof();
		}

		$eProofAutoLiquidated = clone $eProof;
		$eProofAutoLiquidated->build(['vatAutoLiquidation'], ['vatAutoLiquidation' => '1'], $properties);

		return $eProofAutoLiquidated->isAutoLiquidated() ? $eProofAutoLiquidated : new Proof();

	}

	/**
	 * À l'enregistrement, une trame appliquée avec un écart de TVA bloque tant que la TVA de la grille ne
	 * vaut pas celle que le justificatif donne à cette trame. La trame se rejoue ici, le client ne disant
	 * rien de l'écart. Une trame qui se refuserait aujourd'hui ne bloque rien : la grille postée se juge
	 * alors comme une saisie sans trame, que `checkJournal()` et `prepareOperations()` contrôlent déjà.
	 */
	public static function checkPatternVat(\structure\Structure $eStructure, Proof $eProof, \journal\Pattern $ePattern, \financialYear\FinancialYear $eFinancialYear, array $input): void {

		if($ePattern->empty()) {
			return;
		}

		$computed = self::computePattern(self::prepareJournal($eProof, $eFinancialYear), $ePattern, $eFinancialYear);

		if($computed['refusal'] !== NULL or $computed['vatGap'] === NULL) {
			return;
		}

		$posted = array_sum(array_map(fn($vat) => (int)round((float)$vat * 100), var_filter($input['vatValue'] ?? [], 'array')));

		if($posted !== (int)round($computed['vatTarget'] * 100)) {
			\journal\Pattern::fail('patternVatGapUnsolved', [
				'vat' => round($posted / 100, 2),
				'expected' => $computed['vatTarget'],
			], wrapper: 'patternChoice');
		}

	}

	/**
	 * Le calcul de `applyPattern()`, avec le refus rendu plutôt que levé : le contrôle de l'enregistrement
	 * le rejoue sans vouloir ses refus. `vatTarget` est la TVA déductible que la grille doit porter une fois
	 * l'écart corrigé.
	 *
	 * @return array{refusal: ?array, cOperationCharge: \Collection, vatGap: ?array, vatTarget: ?float}
	 */
	private static function computePattern(array $proofWriting, \journal\Pattern $ePattern, \financialYear\FinancialYear $eFinancialYear): array {

		$computed = ['refusal' => NULL, 'cOperationCharge' => $proofWriting['cOperationCharge'], 'vatGap' => NULL, 'vatTarget' => NULL];

		if($ePattern->empty()) {
			return $computed;
		}

		$eProof = $proofWriting['eProof'];

		// Une trame désactivée sort de la liste mais reste postable, comme dans `PatternLib::apply()`
		if($ePattern['status'] !== \journal\Pattern::ACTIVE) {
			$computed['refusal'] = ['patternInactive', []];
		} else if(\journal\PatternLib::getLinesLoaded($ePattern)->empty()) {
			$computed['refusal'] = ['patternEmpty', []];
		} else if(\journal\PatternLib::hasMissingAccount($ePattern, $eFinancialYear)) {
			$computed['refusal'] = ['patternMissingAccount', []];
		} else if($proofWriting['fill'] === self::WRITTEN) {
			$computed['refusal'] = ['patternProofWritten', []];
		} else if($proofWriting['fill'] !== self::FULL) {
			$computed['refusal'] = ['patternProofUnreliable', []];
		} else if(\journal\PatternLib::isSplit($ePattern)) {
			$computed = self::computePatternSplit($proofWriting, $ePattern, $eFinancialYear) + $computed;
		} else {
			$computed = self::computePatternSimple($proofWriting, $ePattern, $eFinancialYear) + $computed;
		}

		return $computed;

	}

	/**
	 * Une trame qui porte tout le montant sur un compte s'applique à chaque taux lu : les écritures de la
	 * pièce se rebâtissent au compte de sa ligne, autoliquidation comprise, et la TVA lue de chaque taux se
	 * déduit au coefficient de la ligne, la part non déduite allant au complément de TVA. Le taux et la
	 * règle de TVA de la ligne ne comptent pas, la pièce les donnant. Une ligne sans TVA du tout se refuse
	 * sur une pièce qui en porte, et, pour une structure assujettie, une ligne à TVA en partie non
	 * déductible sur une pièce autoliquidée (décidé le 2026-11-12) : l'autoliquidation s'y écrit due et
	 * déduite sur la même ligne et au même montant, la grille ne sait pas y écrire une TVA due plus grande
	 * que la TVA déduite. En franchise, la TVA autoliquidée est due sans être déduite, et le coefficient
	 * n'y change rien.
	 */
	private static function computePatternSimple(array $proofWriting, \journal\Pattern $ePattern, \financialYear\FinancialYear $eFinancialYear): array {

		$eProof = $proofWriting['eProof'];
		$eOperationFirst = $proofWriting['cOperationCharge']->first();

		$cPatternLine = \journal\PatternLib::getLinesLoaded($ePattern);
		$ePatternLine = $cPatternLine->find(fn(\journal\PatternLine $e) => $e['amountMode'] === \journal\PatternLine::FULL)->first();
		$ePatternLineComplement = $cPatternLine->find(fn(\journal\PatternLine $e) => $e['amountMode'] === \journal\PatternLine::VAT_COMPLEMENT)->first() ?? $ePatternLine;

		$type = self::getType($eProof);

		$cOperation = self::getOperations($eProof, self::FULL, abs($eProof['amount']), $type, self::getDescription($eProof), $eOperationFirst['date'], $eFinancialYear, $ePatternLine['accountLabel']);

		$cOperationTaxed = $cOperation->find(fn(\journal\Operation $e) => $e['vatAmount'] > 0.0);

		if($ePatternLine['vatCoefficient'] === NULL and $cOperationTaxed->notEmpty()) {
			return ['refusal' => ['patternWithoutVat', []]];
		}

		$hasVat = \structure\ConfigurationLib::getHasVatByDate(\structure\Structure::getConnected(), $eOperationFirst['date'] ?? $eFinancialYear['endDate']);

		if($hasVat and $eProof->isAutoLiquidated() and $ePatternLine['vatCoefficient'] !== NULL and $ePatternLine['vatCoefficient'] < 100) {
			return ['refusal' => ['patternAutoLiquidationCoefficient', []]];
		}

		$complement = 0.0;

		foreach($cOperation as $eOperation) {

			// La TVA due d'une autoliquidation en franchise a son propre compte, que la trame ne remplace pas
			if(\account\AccountLabelLib::isFromClass((string)$eOperation['accountLabel'], \account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS)) {
				continue;
			}

			$eOperation['description'] = $ePatternLine['description'] ?? $eOperation['description'];

			// Une ligne autoliquidée garde un TTC égal à son HT, que le calcul du coefficient récrirait
			if(
				$ePatternLine['vatCoefficient'] === NULL or
				$eOperation['vatAmount'] <= 0.0 or
				($eOperation['vatRule'] ?? NULL) === \journal\Operation::VAT_AUTO_LIQUIDATION
			) {
				continue;
			}

			$vat = round($eOperation['vatAmount'] * $ePatternLine['vatCoefficient'] / 100, 2);

			$complement = round($complement + $eOperation['vatAmount'] - $vat, 2);

			$eOperation['vatAmount'] = $vat;
			$eOperation['amountIncludingVAT'] = round($eOperation['amount'] + $vat, 2);

		}

		if($complement > 0.0) {

			$eOperationComplement = self::getOperation($eProof, $ePatternLineComplement['accountLabel'], $type, $complement, NULL, NULL, $ePatternLineComplement['description'] ?? self::getDescription($eProof), $eOperationFirst['date'], $eFinancialYear);
			$eOperationComplement['vatAmount'] = 0.0;

			$cOperation[] = $eOperationComplement;

		}

		return ['cOperationCharge' => $cOperation];

	}

	/**
	 * Une trame qui répartit ne s'applique qu'à une pièce à un seul taux, ou sans TVA, et ni autoliquidée
	 * (décidé le 2026-11-12) : rien sur la pièce ne dit comment répartir chaque taux. Ses lignes taxées
	 * prennent le taux lu, et la TVA qu'elle en tire se compare à la TVA lue, qui vaut 0 quand aucun taux
	 * n'est lu. Au-delà de `PATTERN_VAT_GAP`, elle est refusée ; en deçà, elle s'applique et l'écart se
	 * corrige à la main (`checkPatternVat()`). Une trame dont aucune ligne ne porte de TVA se refuse sur une
	 * pièce qui en porte, comme une trame d'une ligne : l'écart n'en dirait que le montant.
	 */
	private static function computePatternSplit(array $proofWriting, \journal\Pattern $ePattern, \financialYear\FinancialYear $eFinancialYear): array {

		$eProof = $proofWriting['eProof'];
		$eOperationFirst = $proofWriting['cOperationCharge']->first();

		if($eProof->isAutoLiquidated()) {
			return ['refusal' => ['patternAutoLiquidation', []]];
		}

		$date = $eOperationFirst['date'];
		$dateComputed = $date ?? $eFinancialYear['endDate'];
		$hasVat = \structure\ConfigurationLib::getHasVatByDate(\structure\Structure::getConnected(), $dateComputed);

		$rates = $hasVat ? self::getRates($eProof) : [];
		$ratesRead = array_values(array_unique(array_column($rates, 'rate')));

		if(count($ratesRead) > 1) {
			return ['refusal' => ['patternSeveralRates', []]];
		}

		// Un échéancier se lit à 0 % (`getRateKeptDefault()`) : ses lignes taxées le prennent au lieu du taux de la
		// trame, et le gardent au choix d'un autre compte
		if($ratesRead !== []) {
			$rateRead = $ratesRead[0];
		} else if($hasVat and $eProof->isPaymentSchedule()) {
			$rateRead = 0.0;
		} else {
			$rateRead = NULL;
		}
		$vatRead = round(array_sum(array_column($rates, 'amount')), 2);
		$amount = abs($eProof['amount']);

		$cPatternLineTaxed = \journal\PatternLib::getLinesLoaded($ePattern)->find(fn(\journal\PatternLine $e) => $e['vatCoefficient'] !== NULL and $e['amountMode'] !== \journal\PatternLine::VAT_COMPLEMENT);

		if($vatRead > 0.0 and $cPatternLineTaxed->empty()) {
			return ['refusal' => ['patternWithoutVat', []]];
		}

		// Les lignes se recopient au taux lu sur une copie de la trame, que `PatternLib` lit telle quelle
		$cPatternLineRead = new \Collection();

		foreach(\journal\PatternLib::getLinesLoaded($ePattern) as $id => $ePatternLine) {

			$ePatternLineRead = clone $ePatternLine;

			if($rateRead !== NULL and $ePatternLine['vatCoefficient'] !== NULL and $ePatternLine['amountMode'] !== \journal\PatternLine::VAT_COMPLEMENT) {
				$ePatternLineRead['vatRate'] = $rateRead;
			}

			$cPatternLineRead[$id] = $ePatternLineRead;

		}

		$ePatternRead = clone $ePattern;
		$ePatternRead['cPatternLine'] = $cPatternLineRead;

		$fixedTotal = \journal\PatternLib::getFixedTotal($ePatternRead, $hasVat);

		if($fixedTotal > 0 and $fixedTotal >= $amount) {
			return ['refusal' => ['patternOverflow', ['fixed' => $fixedTotal, 'amount' => $amount]]];
		}

		$vatPattern = \journal\PatternLib::getVatTotal($ePatternRead, $amount, $hasVat);
		$gap = round($vatPattern - $vatRead, 2);

		if(abs($gap) > self::PATTERN_VAT_GAP) {
			return ['refusal' => ['patternVatGap', ['vat' => $vatPattern, 'read' => $vatRead]]];
		}

		$description = self::getDescription($eProof);
		$type = self::getType($eProof);

		$cOperation = \journal\PatternLib::toOperations($ePatternRead, $amount, $description, $dateComputed, $eFinancialYear, $hasVat);

		foreach($cOperation as $eOperation) {

			$eOperation['fromPattern'] = TRUE;
			$eOperation['thirdParty'] = $eProof['thirdParty'];
			$eOperation['document'] = $eProof->getNumberDocument();
			$eOperation['date'] = $date;

			// Une trame d'achat se lit au débit : sur un avoir, toutes ses lignes changent de sens
			if($type === \journal\Operation::CREDIT) {
				$eOperation['type'] = match($eOperation['type']) {
					\journal\Operation::DEBIT => \journal\Operation::CREDIT,
					\journal\Operation::CREDIT => \journal\Operation::DEBIT,
				};
			}

			// Le taux gardé est celui de la pièce, qui ne vaut que pour une écriture taxée, ni la part privée ni le complément de TVA
			if($rateRead !== NULL and $eOperation->offsetExists('vatRate')) {
				$eOperation['vatKept'] = \journal\Operation::VAT_KEPT_RATE;
			}

		}

		$computed = ['cOperationCharge' => $cOperation];

		if($gap !== 0.0) {

			$computed['vatGap'] = ['vat' => $vatPattern, 'read' => $vatRead];
			$computed['vatTarget'] = round(\journal\PatternLib::toOperations($ePatternRead, $amount, $description, $dateComputed, $eFinancialYear, $hasVat, $vatRead)->sum(fn(\journal\Operation $e) => $e['vatAmount'] ?? 0.0), 2);

		}

		return $computed;

	}

	/**
	 * Le panneau d'attribution, à l'engagement, quand la charge directe ne se passe pas sur l'opération
	 * (`\preaccounting\BankLib::getChargeRefusal()`) : rien n'est repris du justificatif, et l'écran dit
	 * pourquoi. Une pièce déjà écrite garde son constat, qui dit déjà que rien n'est repris. Quand seule
	 * la facture arrête la charge, l'écran mène à sa fiche, si elle s'y saisit. Un échéancier porte une
	 * écriture par échéance déjà écrite, et son constat ne dit rien de l'échéance que règle `$eCashflow` :
	 * l'écran mène à sa fiche quand cette échéance est celle que la saisie écrit (getInstallmentCashflow()), et
	 * dit qu'une autre opération l'a déjà prélevée quand c'est le cas (`isInstallmentTaken`, lu sur
	 * `$eCashflow['installmentTaken']`, que `\preaccounting\BankLib::getChargeRefusal()` vient de poser), et si
	 * les rejets de ces prélèvements sont déjà tous écrits (`isInstallmentRejected`, lu sur `$eCashflow['installmentRejected']`).
	 */
	public static function applyChargeRefusal(\structure\Structure $eStructure, ?array $proofWriting, ?string $refusal, \bank\Cashflow $eCashflow): ?array {

		if($proofWriting === NULL or $refusal === NULL) {
			return $proofWriting;
		}

		$isSchedule = ($refusal === \preaccounting\BankLib::REASON_PROOF_SCHEDULE);

		if($isSchedule === FALSE and $proofWriting['fill'] === self::WRITTEN) {
			return $proofWriting;
		}

		$isWritable = FALSE;
		$isCashflowPayer = FALSE;

		if(
			$refusal === \preaccounting\BankLib::REASON_PROOF_INVOICE or
			($isSchedule and $proofWriting['cProof']->count() === 1)
		) {

			$eProof = self::getProof($proofWriting['eProof']['id']);

			// L'échéance à écrire se lit une fois pour le panneau : l'exercice, la saisie et le règlement la jugent tous trois.
			// Hors verrou : le panneau n'écrit rien, et la saisie la relit sous verrou (checkJournal())
			$eCashflowInstallment = self::getInstallmentCashflow($eProof);
			$eFinancialYear = self::getFinancialYearForInstallment($eProof, $eStructure['eFinancialYear'], $eCashflowInstallment);

			if($eProof->isPaymentSchedule()) {

				$isWritable = (
					($isSchedule === FALSE or $eCashflowInstallment->is($eCashflow)) and
					self::isJournalOpen($eStructure, $eProof, $eFinancialYear) and
					self::isInstallmentOpen($eProof, $eFinancialYear, FALSE) and
					self::isInstallmentFilled($eProof, $eCashflowInstallment)
				);
				$isCashflowPayer = ($isWritable and self::getInstallmentPayment($eProof, $eFinancialYear, FALSE, $eCashflowInstallment)['eCashflow']->notEmpty());

			} else {

				$isWritable = (
					($isSchedule === FALSE or $eCashflowInstallment->is($eCashflow)) and
					self::isWritable($eStructure, $eProof, $eFinancialYear)
				);
				$isCashflowPayer = ($isWritable and self::getCashflowPayment($eProof, $eFinancialYear)['eCashflow']->notEmpty());

			}

		}

		$proofWriting['fill'] = self::INVOICE_FIRST;
		$proofWriting['refusal'] = $refusal;
		$proofWriting['isWritable'] = $isWritable;
		$proofWriting['isCashflowPayer'] = $isCashflowPayer;
		$proofWriting['hasAccount'] = FALSE;
		$proofWriting['rateKept'] = NULL;
		$proofWriting['isInstallmentTaken'] = ($isSchedule and $eCashflow['installmentTaken'] !== NULL);
		$proofWriting['isInstallmentRejected'] = ($proofWriting['isInstallmentTaken'] and $eCashflow['installmentRejected']);

		return $proofWriting;

	}

	/**
	 * Le libellé de l'écriture : le tiers, et pour un justificatif converti son montant d'origine et le
	 * cours de la BCE qui l'a converti, écrit comme elle le publie, que l'écriture garde à la place des
	 * colonnes de devise qu'elle n'a pas.
	 */
	public static function getDescription(Proof $eProof): string {

		$description = $eProof->getThirdPartyName() ?? '';

		$eExchangeRate = $eProof['eExchangeRate'];

		if($eExchangeRate->empty()) {
			return $description;
		}

		return ltrim($description.' '.number_format(abs($eProof['amountCurrency']), 2, ',', '').' '.$eExchangeRate['currency'].' à '.number_format($eExchangeRate['rate'], $eExchangeRate->getDecimals(), ',', ''));

	}

	/**
	 * Ceux qui peuvent avoir payé : l'exploitant ou les associés selon la forme juridique, comme le
	 * traitement d'une dépense sans justificatif (R-64), puis un salarié. Le 421 retiré du plan de
	 * l'exercice retire le salarié des choix, faute de compte où porter sa dette. À l'engagement, le
	 * fournisseur payé plus tard vient en tête, et c'est donc lui que la saisie coche (L3-13, L3-14).
	 */
	public static function getPayers(string $kind, \financialYear\FinancialYear $eFinancialYear): \Collection {

		$cAccount = new \Collection();

		if($eFinancialYear->isAccrualEnabled()) {

			$eAccountSupplier = \account\AccountLib::askByClass(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, $eFinancialYear);

			if($eAccountSupplier->notEmpty()) {
				$cAccount[$eAccountSupplier['class']] = $eAccountSupplier;
			}

		}

		foreach(WithoutProofLib::getAccounts($kind, $eFinancialYear)->find(fn($eAccount) => $eAccount->notEmpty()) as $eAccount) {
			$cAccount[$eAccount['class']] = $eAccount;
		}

		$eAccountEmployee = \account\AccountLib::askByClass(self::EMPLOYEE_CLASS, $eFinancialYear);

		if($eAccountEmployee->notEmpty()) {
			$cAccount[$eAccountEmployee['class']] = $eAccountEmployee;
		}

		return $cAccount;

	}

	/**
	 * Le salarié n'est jamais coché d'office : il demande un tiers que rien ne permet de deviner.
	 */
	private static function getPayerDefault(\Collection $cAccountPayer): ?string {

		$eAccount = $cAccountPayer->find(fn($eAccount) => $eAccount['class'] !== self::EMPLOYEE_CLASS)->first();

		return ($eAccount === NULL) ? NULL : $eAccount['class'];

	}

	/**
	 * La contrepartie, du TTC de toutes les écritures de charge, sans TVA. Le tiers est celui du compte
	 * courant de l'associé ; celui du salarié se choisit dans la grille (L3-3). Le fournisseur est le
	 * tiers lu (R-22b), à son compte propre s'il en porte un, comme une facture à l'engagement.
	 */
	public static function getPayerOperation(array $proofWriting, ?string $payer, \Collection $cOperation, \financialYear\FinancialYear $eFinancialYear): \journal\Operation {

		$eOperationFirst = $cOperation->first();

		// Payée par l'opération, la facture s'inscrit d'abord au fournisseur, que le règlement solde ensuite
		if($payer === self::CASHFLOW) {
			$payer = \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS;
		}

		$eAccount = ($payer === NULL or $payer === self::ASSOCIATE) ? new \account\Account() : $proofWriting['cAccountPayer'][$payer];
		// Une ligne de sens contraire se retranche : la TVA due d'une pièce autoliquidée en franchise.
		$amount = round($cOperation->sum(fn(\journal\Operation $eOperation) => ($eOperation['type'] === $eOperationFirst['type']) ? $eOperation['amountIncludingVAT'] : -$eOperation['amountIncludingVAT']), 2);

		if($payer === \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS) {
			$eThirdParty = $proofWriting['eProof']['thirdParty'];
			$accountLabel = $eThirdParty->getSupplierAccountLabel();
		} else {
			$eThirdParty = $eAccount->empty() ? new \thirdParty\ThirdParty() : $eAccount['thirdParty'];
			$accountLabel = $eAccount->empty() ? NULL : \account\AccountLabelLib::pad($eAccount['class']);
		}

		return new \journal\Operation([
			'account' => $eAccount,
			'accountNumber' => $eAccount->empty() ? NULL : $eAccount['class'],
			'accountLabel' => $accountLabel,
			'description' => $eOperationFirst['description'],
			'document' => $eOperationFirst['document'],
			'type' => match($eOperationFirst['type']) {
				\journal\Operation::DEBIT => \journal\Operation::CREDIT,
				\journal\Operation::CREDIT => \journal\Operation::DEBIT,
			},
			'amount' => $amount,
			'amountIncludingVAT' => $amount,
			'date' => $eOperationFirst['date'],
			'financialYear' => $eFinancialYear,
			'thirdParty' => $eThirdParty,
			'vatRate' => 0.0,
			'vatAmount' => 0.0,
		]);

	}

	/**
	 * Les associés choisis, par index de la ligne du payeur (`associate[<index>]`). L'autocomplétion ne
	 * poste rien tant qu'aucun tiers n'est choisi, d'où le refus sur l'absence. La lecture se fait avant
	 * la transaction de l'écriture, pour que ce refus n'ait rien à annuler.
	 *
	 * @return \thirdParty\ThirdParty[]
	 */
	public static function getAssociates(array $input): array {

		$associates = [];

		foreach(array_filter(var_filter($input['associate'] ?? [], 'array')) as $index => $thirdParty) {

			$eThirdParty = \thirdParty\ThirdPartyLib::getById(var_filter($thirdParty, '?int'));

			if($eThirdParty->empty()) {
				\account\Account::fail('thirdParty.associate', wrapper: 'associate');
				return [];
			}

			$associates[$index] = $eThirdParty;

		}

		if($associates === []) {
			\account\Account::fail('thirdParty.associate', wrapper: 'associate');
		}

		return $associates;

	}

	/**
	 * Ce que la ligne du payeur montre de l'associé choisi avant l'enregistrement : son compte courant dans
	 * l'exercice s'il en a un, et son numéro, celui que `createAssociate()` écrira ; sans compte, la classe que
	 * `AccountLib::getOrCreateAssociate()` lui créera, et aucun numéro. Sans associé, ni l'un ni l'autre.
	 *
	 * @return array{eAccount: \account\Account, nextClass: ?string, accountLabel: ?string}
	 */
	public static function getAssociateLine(\thirdParty\ThirdParty $eThirdParty, \financialYear\FinancialYear $eFinancialYear): array {

		$eAccount = $eThirdParty->empty() ? new \account\Account() : \account\AccountLib::getAssociate($eThirdParty, $eFinancialYear);

		return [
			'eAccount' => $eAccount,
			'nextClass' => ($eThirdParty->notEmpty() and $eAccount->empty()) ? \account\AccountLib::getNextAssociateClass() : NULL,
			'accountLabel' => $eAccount->empty() ? NULL : \account\AccountLabelLib::pad($eAccount['class']),
		];

	}

	/**
	 * Le compte courant de chaque associé, le sien s'il en a déjà un dans l'exercice, se crée sinon dans
	 * la transaction de l'écriture, puis la ligne du
	 * payeur le reçoit dans une copie du POST, que `prepareOperations()` construit comme une saisie
	 * ordinaire : aucune valeur hors du plan n'entre dans `accountNumber`, et le POST n'est pas réécrit.
	 *
	 * @param \thirdParty\ThirdParty[] $associates
	 */
	public static function createAssociate(array $input, array $associates): array {

		$eFinancialYear = \financialYear\FinancialYearLib::getById($input['financialYear'] ?? NULL);

		foreach($associates as $index => $eThirdParty) {

			$eAccount = \account\AccountLib::getOrCreateAssociate($eThirdParty, $eFinancialYear);

			$input['accountNumber'][$index] = $eAccount['class'];
			$input['accountLabel'][$index] = \account\AccountLabelLib::pad($eAccount['class']);
			$input['thirdParty'][$index] = $eThirdParty['id'];

		}

		return $input;

	}

	/**
	 * Un associé paie : « Un associé », dont le compte courant se crée avec l'écriture, ou le compte
	 * courant d'un associé que « Payé par » propose.
	 */
	public static function isAssociatePayer(?string $payer): bool {

		return (
			$payer === self::ASSOCIATE or
			($payer !== NULL and \account\AccountLabelLib::isFromClass($payer, \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS))
		);

	}

	/**
	 * Les choix de « Payé par » qui demandent « Payé le ».
	 *
	 * @return string[]
	 */
	private static function getAssociatePayers(array $proofWriting): array {

		$payers = array_values(array_filter($proofWriting['cAccountPayer']->getColumn('class'), fn(string $class) => self::isAssociatePayer($class)));

		if($proofWriting['withAssociate']) {
			$payers[] = self::ASSOCIATE;
		}

		return $payers;

	}

	/**
	 * À l'engagement, la facture qu'un associé paie à un fournisseur nommé reste due à celui-ci jusqu'au
	 * paiement, comme celle que l'opération bancaire règle : la facture s'écrit au 401, et le règlement solde
	 * ce 401 au compte courant de l'associé, à la date où il a payé (PCG art. 1214-40 et 1214-45, Code de
	 * commerce art. R.123-174). Sans fournisseur ou sans 401 au plan, aucun compte ne porte cette dette, et
	 * la grille écrit le compte courant de l'associé, comme en trésorerie.
	 */
	public static function isAssociateSettlement(\financialYear\FinancialYear $eFinancialYear, Proof $eProof, ?string $payer): bool {

		return (
			self::isAssociatePayer($payer) and
			$eFinancialYear->isAccrualEnabled() and
			$eProof['thirdParty']->notEmpty() and
			\account\AccountLib::askByClass(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, $eFinancialYear)->notEmpty()
		);

	}

	/**
	 * Le compte que la ligne du payeur écrit : celui du payeur, sauf pour l'associé qui règle à l'engagement
	 * la facture d'un fournisseur, dont la facture s'écrit au 401 (isAssociateSettlement()).
	 */
	public static function getPayerColumn(array $proofWriting, ?string $payer, \financialYear\FinancialYear $eFinancialYear): ?string {

		if(self::isAssociateSettlement($eFinancialYear, $proofWriting['eProof'], $payer)) {
			return \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS;
		}

		return $payer;

	}

	/**
	 * En trésorerie, la charge que paie un associé s'écrit à la date où il a payé (CGI art. 74, a), que
	 * checkAssociatePayer() exige de chaque ligne, dans l'exercice de cette date : la copie de l'entrée le
	 * reçoit, comme `createAssociate()` y pose le compte. À l'engagement, la grille garde l'exercice de la
	 * pièce, et le règlement prend celui du paiement (createAssociateSettlement()).
	 */
	public static function applyPaidAt(array $input, array $checked): array {

		if($checked['paidAt'] === NULL or $checked['eFinancialYear']->isAccrualEnabled()) {
			return $input;
		}

		$input['financialYear'] = $checked['eFinancialYearPaid']['id'];

		return $input;

	}

	/**
	 * Le compte courant que le règlement crédite, dans l'exercice de « Payé le » : celui de l'associé choisi,
	 * créé s'il n'en a pas, ou celui que « Payé par » proposait, retrouvé par son associé quand l'exercice du
	 * paiement n'est pas celui de la pièce.
	 *
	 * @param \thirdParty\ThirdParty[] $associates
	 */
	public static function getAssociateAccount(?string $paidBy, array $associates, array $checked): \account\Account {

		$eFinancialYearPaid = $checked['eFinancialYearPaid'];

		if($paidBy === self::ASSOCIATE) {
			return \account\AccountLib::getOrCreateAssociate(first($associates), $eFinancialYearPaid);
		}

		$eAccount = \account\AccountLib::askByClass($paidBy, $checked['eFinancialYear']);

		if($eAccount->notEmpty() and $eAccount['thirdParty']->notEmpty()) {
			return \account\AccountLib::getOrCreateAssociate($eAccount['thirdParty'], $eFinancialYearPaid);
		}

		return \account\AccountLib::askByClass($paidBy, $eFinancialYearPaid);

	}

	/**
	 * Le paiement par l'associé de la facture que la saisie vient d'écrire au 401, au journal des opérations
	 * diverses et à la date de « Payé le » : le 401 du fournisseur, avec le compte, le tiers et la pièce de la
	 * ligne de la facture et dans le sens contraire, contre le compte courant de l'associé, puis le lettrage
	 * des deux groupes. Une facture d'un autre exercice se lettre à l'ouverture de celui du paiement
	 * (`LetteringLib::letterOpening()`), et seulement si la pièce porte un numéro. La TVA qui attendait le
	 * paiement (moveVatToPending()) devient déductible à cette date : chaque ligne passe du 44589 au 44566
	 * dans le même groupe, sans écriture liée, avec le taux de sa charge, ce que lit
	 * `\vat\VatLib::getPendingFlipOperations()`. Un avoir rectifie une facture dont la TVA est déduite : il
	 * réduit la déduction le mois où il est connu (CGI art. 271, II, 3), à sa date, quel que soit le jour du
	 * remboursement, et sa TVA n'attend donc pas.
	 */
	public static function createAssociateSettlement(\structure\Structure $eStructure, \Collection $cOperation, Proof $eProof, \account\Account $eAccountAssociate, array $checked): \Collection {

		$eOperationInvoice = self::getSupplierOperation($cOperation, $eProof);

		$credit = (self::getType(self::convert($eProof)) === \journal\Operation::CREDIT);

		if($eAccountAssociate->empty()) {
			\journal\Operation::fail('paidAt.associateAccount', [$credit]);
			return new \Collection();
		}

		if($eOperationInvoice->empty()) {
			\journal\Operation::fail('paidAt.supplier', [$credit]);
			return new \Collection();
		}

		$cOperationVat = $credit ? new \Collection() : self::moveVatToPending($eOperationInvoice['hash'], $checked['eFinancialYear'], $checked['paidAt']);

		$lines = [
			[
				'accountNumber' => $eOperationInvoice['accountNumber'],
				'accountLabel' => $eOperationInvoice['accountLabel'],
				'thirdParty' => $eOperationInvoice['thirdParty']['id'],
				'type' => self::getOppositeType($eOperationInvoice['type']),
				'amount' => $eOperationInvoice['amount'],
				'vatRate' => 0,
				'vatRule' => NULL,
			],
			[
				'accountNumber' => $eAccountAssociate['class'],
				'accountLabel' => \account\AccountLabelLib::pad($eAccountAssociate['class']),
				'thirdParty' => $eAccountAssociate['thirdParty']->empty() ? '' : $eAccountAssociate['thirdParty']['id'],
				'type' => $eOperationInvoice['type'],
				'amount' => $eOperationInvoice['amount'],
				'vatRate' => 0,
				'vatRule' => NULL,
			],
		];

		foreach($cOperationVat as $eOperationVat) {

			$lines[] = [
				'accountNumber' => \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT,
				'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT),
				'thirdParty' => '',
				'type' => $eOperationVat['type'],
				'amount' => $eOperationVat['amount'],
				'vatRate' => $eOperationVat['operation']['vatRate'],
				'vatRule' => \journal\Operation::VAT_STD_DEDUCTIBLE,
			];

			$lines[] = [
				'accountNumber' => \account\AccountSetting::VAT_BUY_PENDING_CLASS,
				'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_BUY_PENDING_CLASS),
				'thirdParty' => '',
				'type' => self::getOppositeType($eOperationVat['type']),
				'amount' => $eOperationVat['amount'],
				'vatRate' => 0,
				'vatRule' => NULL,
			];

		}

		$input = [
			'financialYear' => $checked['eFinancialYearPaid']['id'],
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'date' => array_fill(0, count($lines), $checked['paidAt']),
			'description' => array_fill(0, count($lines), $eOperationInvoice['description']),
			'document' => array_fill(0, count($lines), $eOperationInvoice['document']),
			'vatValue' => array_fill(0, count($lines), 0),
		];

		foreach(['accountNumber', 'accountLabel', 'thirdParty', 'type', 'amount', 'vatRate', 'vatRule'] as $property) {
			$input[$property] = array_column($lines, $property);
		}

		$cOperationSettlement = \journal\OperationLib::prepareOperations($eStructure, $input);

		if($cOperationSettlement->notEmpty()) {
			\journal\LetteringLib::letterSettled($checked['eFinancialYearPaid'], [$eOperationInvoice['hash'], $cOperationSettlement->first()['hash']]);
		}

		return $cOperationSettlement;

	}

	/**
	 * La taxe d'une prestation de services est exigible chez le fournisseur quand il encaisse le prix, sauf
	 * s'il a opté pour les débits (CGI art. 269, 2, c), et le droit à déduction naît à ce moment (CGI art.
	 * 271, I, 2). La saisie ne connaît pas cette option et retient l'encaissement : payée par l'associé un
	 * autre jour que la facture, la TVA attend au 44589 dans le groupe de la facture, et la ligne de charge le
	 * désigne comme son compte de TVA. Avec l'option, la déduction vient plus tard que le droit, jamais plus
	 * tôt. Celle d'un bien se déduit à la facture. Un plan sans 44589 (association) laisse la TVA au 44566,
	 * comme les autres saisies depuis un justificatif. Rend les lignes de TVA passées au 44589, avec le taux
	 * de leur charge.
	 */
	private static function moveVatToPending(string $hash, \financialYear\FinancialYear $eFinancialYear, string $paidAt): \Collection {

		$cOperationVat = \journal\Operation::model()
			->select([
				'id', 'date', 'type', 'amount', 'accountNumber', 'accountLabel',
				'operation' => ['accountLabel', 'vatRate', 'vatAccountNumber'],
			])
			->whereHash($hash)
			->whereAccountNumber(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT)
			->whereOperation('!=', NULL)
			->getCollection();

		$eOperationFirst = $cOperationVat->first();

		if(
			$eOperationFirst === NULL or
			$eOperationFirst['date'] === $paidAt or
			\account\AccountLib::askByClass(\account\AccountSetting::VAT_BUY_PENDING_CLASS, $eFinancialYear)->empty()
		) {
			return new \Collection();
		}

		$plan = \vat\VatLib::getAccountingPlan($eFinancialYear);

		$cOperationVatPending = $cOperationVat->find(fn(\journal\Operation $eOperationVat) => \preaccounting\FecLib::isVatPendingOnAccount(\account\AccountSetting::VAT_BUY_PENDING_CLASS, $plan, $eOperationVat['operation']['accountLabel']));

		foreach($cOperationVatPending as $eOperationVat) {

			$eOperationVat['accountNumber'] = \account\AccountSetting::VAT_BUY_PENDING_CLASS;
			$eOperationVat['accountLabel'] = \account\AccountLabelLib::pad(\account\AccountSetting::VAT_BUY_PENDING_CLASS);
			\journal\OperationLib::update($eOperationVat, ['accountNumber', 'accountLabel']);

			$eOperationVat['operation']['vatAccountNumber'] = \account\AccountSetting::VAT_BUY_PENDING_CLASS;
			\journal\OperationLib::update($eOperationVat['operation'], ['vatAccountNumber']);

		}

		return $cOperationVatPending;

	}

	private static function getOppositeType(string $type): string {

		return match($type) {
			\journal\Operation::DEBIT => \journal\Operation::CREDIT,
			\journal\Operation::CREDIT => \journal\Operation::DEBIT,
		};

	}

	/**
	 * La ligne de la facture qu'une saisie vient d'écrire au fournisseur du justificatif, que son
	 * règlement solde : checkJournal() en a exigé une, dans le sens de la dette.
	 */
	public static function getSupplierOperation(\Collection $cOperation, Proof $eProof): \journal\Operation {

		$typeSupplier = self::getSupplierType(self::convert($eProof));

		return $cOperation->find(fn(\journal\Operation $eOperation) => (
			\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASSES) and
			$eOperation['thirdParty']->is($eProof['thirdParty']) and
			$eOperation['type'] === $typeSupplier
		))->first() ?? new \journal\Operation();

	}

	/**
	 * Une écriture au 421 sans tiers ne dit pas envers qui la structure est en dette (L3-3). Seule la
	 * saisie ouverte depuis un justificatif l'exige : la règle du livre journal ne change pas.
	 */
	public static function hasEmployeeWithoutThirdParty(\Collection $cOperation): bool {
		return self::hasClassWithoutThirdParty($cOperation, self::EMPLOYEE_CLASS);
	}

	/**
	 * Une dette fournisseur sans tiers ne se lettre pas depuis la vue du tiers (L3-17) : son paiement ne
	 * serait jamais justifié par lettrage. Même règle que le 421, et pour la même saisie (L3-25).
	 */
	public static function hasSupplierWithoutThirdParty(\Collection $cOperation): bool {
		return self::hasClassWithoutThirdParty($cOperation, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS);
	}

	private static function hasClassWithoutThirdParty(\Collection $cOperation, string $class): bool {

		return $cOperation->find(fn($eOperation) => (
			str_starts_with($eOperation['accountLabel'], $class) and
			$eOperation['thirdParty']->empty()
		))->notEmpty();

	}

	/**
	 * Un avoir payé de sa poche se rembourse : l'écriture de charge passe au crédit.
	 */
	public static function getType(Proof $eProof): string {
		return ($eProof['amount'] > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT;
	}

	// Le sens de la ligne fournisseur, contraire à celui de la charge : au crédit pour une facture, au débit pour un avoir
	private static function getSupplierType(Proof $eProof): string {
		return self::getOppositeType(self::getType($eProof));
	}

	/**
	 * Pose sur un brouillon de caisse le compte et le taux repris, sans rien écrire : le formulaire de
	 * la ligne les montre comme si la personne les avait saisis, et le TTC saisi reste (L3-2). HT et
	 * TVA suivent le taux, comme le calcul du formulaire.
	 */
	public static function fillCash(\cash\Cash $eCash, array $proofWriting): void {

		$eCash->expects(['date', 'amountIncludingVat', 'vatRequired', 'accountNumber']);

		if($proofWriting['used'] === FALSE) {
			return;
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getByDate($eCash['date']);

		$accountLabel = self::getAccountLabel($proofWriting['eProof'], $proofWriting['fill'], $eFinancialYear);

		if($accountLabel !== NULL) {

			$eAccount = \account\AccountLib::getLongestPrefix($accountLabel, $eFinancialYear);

			// Le champ du compte est un autocomplete, qui affiche l'élément et non le numéro
			if($eAccount->notEmpty()) {
				$eCash['accountNumber'] = $eAccount['class'];
				$eCash['eAccount'] = $eAccount;
				$eCash['vatRequired'] = $eCash->requireVat();
			}

		}

		if($proofWriting['rateKept'] !== NULL and $eCash['vatRequired']) {

			$eCash['vatRate'] = $proofWriting['rateKept'];
			$eCash['vat'] = round($eCash['amountIncludingVat'] - $eCash['amountIncludingVat'] / (1 + $proofWriting['rateKept'] / 100), 2);
			$eCash['amountExcludingVat'] = round($eCash['amountIncludingVat'] - $eCash['vat'], 2);

		}

	}

	/**
	 * Une ligne de caisse garde son TTC saisi : le taux lu s'y reprend dès qu'il est seul, quelle que
	 * soit l'issue (L3-2). Une TVA qui égale ou dépasse le TTC se dit telle quand aucune base n'est lue ;
	 * une base lue reste citée, c'est celle du papier. Une relance ne se reprend pas : son total mêle la
	 * facture qu'elle réclame et ses frais, et l'achat reste celui de la facture d'origine
	 * (`Proof::isReminder()`). Rattachée au même paiement, cette facture est alors seule à être regardée. Un
	 * bulletin de paie ne se reprend pas non plus : le débit qu'il justifie est le net payé, et la charge qu'il
	 * porte est le brut, que la saisie du débit compenserait avec les retenues (`Proof::isPayslip()`).
	 */
	private static function prepare(\Collection $cProof, float $amount, string $type, bool $used, bool $isCash, \financialYear\FinancialYear $eFinancialYear): ?array {

		$cProof = $cProof->find(fn(Proof $eProof) => ($eProof->isReminder() === FALSE and $eProof->isPayslip() === FALSE));

		$cProofConverted = new \Collection();

		foreach($cProof as $key => $eProof) {
			$cProofConverted[$key] = self::convert($eProof);
		}

		$cProof = $cProofConverted;

		if($cProof->count() > 1 and $isCash === FALSE) {
			return self::prepareSeveral($cProof, $amount, $type, $used, $eFinancialYear);
		}

		if($cProof->count() !== 1) {
			return NULL;
		}

		$eProof = $cProof->first();

		$fill = self::getFill($eProof, $amount, $type);

		if($fill === NULL) {
			return NULL;
		}

		if($eProof['written']) {
			$fill = self::WRITTEN;
		}

		$rates = self::getRates($eProof);
		$hasReadBase = (array_filter(array_column($eProof['vatByRate'] ?? [], 'base'), fn($base) => $base !== NULL) !== []);

		// Une ligne de caisse reprend le seul taux lu (L3-2), et le 0 % d'un échéancier, qui n'en porte aucun, comme
		// la grille des écritures (`getRateKeptDefault()`)
		if($isCash and $fill !== self::WRITTEN) {
			$rateKept = (count($rates) === 1) ? $rates[0]['rate'] : self::getRateKeptDefault($eProof, $fill);
		} else {
			$rateKept = self::getRateKept($eProof, $fill);
		}

		return [
			'eProof' => $eProof,
			'cProof' => $cProof,
			'fill' => $fill,
			'used' => $used,
			'rates' => count($rates),
			'rateKept' => $rateKept,
			'hasAccount' => (self::getAccountLabel($eProof, $fill, $eFinancialYear) !== NULL),
			'readBase' => round(array_sum(array_column($rates, 'base')), 2),
			'readVat' => round(array_sum(array_column($rates, 'amount')), 2),
			'vatOverAmount' => ($hasReadBase === FALSE and self::isVatOverAmount($eProof, $rates)),
		];

	}

	/**
	 * Plusieurs justificatifs se reprennent ensemble quand chacun se reprend en entier et qu'aucun n'est
	 * déjà écrit, et que leurs TTC font le montant de l'opération : une écriture par taux et par
	 * justificatif, chacune avec son tiers et sa pièce (G3-6). Sinon, rien n'est repris.
	 */
	private static function prepareSeveral(\Collection $cProof, float $amount, string $type, bool $used, \financialYear\FinancialYear $eFinancialYear): ?array {

		$total = 0.0;

		foreach($cProof as $eProof) {

			if(
				$eProof['written'] or
				$eProof['amount'] === NULL or
				self::getFill($eProof, abs($eProof['amount']), $type) !== self::FULL
			) {
				return NULL;
			}

			$total += abs($eProof['amount']);

		}

		if(round($total, 2) !== round($amount, 2)) {
			return NULL;
		}

		$hasAccount = FALSE;

		foreach($cProof as $eProof) {
			$hasAccount = ($hasAccount or self::getAccountLabel($eProof, self::FULL, $eFinancialYear) !== NULL);
		}

		return [
			'eProof' => $cProof->first(),
			'cProof' => $cProof,
			'fill' => self::FULL,
			'used' => $used,
			'rates' => 0,
			'rateKept' => NULL,
			'hasAccount' => $hasAccount,
			'readBase' => 0.0,
			'readVat' => 0.0,
			'vatOverAmount' => FALSE,
		];

	}

	/**
	 * Les écritures de charge que reprend l'attribution, justificatif après justificatif. Un seul prend
	 * le TTC de l'opération, que son montant diffère ou non ; plusieurs ne se reprennent que s'ils le
	 * font ensemble, chacun pour son TTC.
	 */
	public static function getOperationsWriting(array $proofWriting, float $amount, string $type, string $description, ?string $date, \financialYear\FinancialYear $eFinancialYear): \Collection {

		$cProof = $proofWriting['cProof'];

		$cOperation = new \Collection();

		if($proofWriting['fill'] === self::INVOICE_FIRST) {
			return $cOperation;
		}

		foreach($cProof as $eProof) {

			$amountProof = ($cProof->count() === 1) ? $amount : abs($eProof['amount']);

			foreach(self::getOperations($eProof, $proofWriting['fill'], $amountProof, $type, $description, $date, $eFinancialYear) as $eOperation) {
				$cOperation[] = $eOperation;
			}

		}

		return $cOperation;

	}

	/**
	 * Une TVA qui atteint le TTC ne laisse aucune base : l'écart se signale même quand une base nulle
	 * boucle la somme, sans quoi la saisie partirait à 0 € HT.
	 */
	private static function isVatOverAmount(Proof $eProof, array $rates): bool {
		return ($eProof['amount'] !== NULL and round(array_sum(array_column($rates, 'amount')), 2) >= round(abs($eProof['amount']), 2));
	}

	private static function getProofSelection(): array {

		return ProofElement::getSelection() + [
			'thirdParty' => \thirdParty\ThirdParty::getSelection(),
			'written' => new \Sql(new OperationModel()->whereProof(new \Sql('m1.id'))->existsSql(), 'bool'),
		];

	}

	/**
	 * Le justificatif en devise, converti en euros au taux de référence de la BCE de sa date, que
	 * l'écriture reprend : la dette en devise se convertit au « dernier cours du change » (PCG,
	 * art. 420-5), et la TVA au dernier taux publié par la BCE au jour de l'exigibilité
	 * (BOI-TVA-DECLA-30-20-20-10 § 390), qui pour un achat est la date de la facture. Le montant
	 * d'origine reste sur le justificatif : seule la copie rendue est convertie.
	 *
	 * TTC, bases et TVA se divisent par le taux, au centime. Quand la ventilation lue fait le TTC,
	 * l'écart d'arrondi va sur la plus grosse base, comme `computeBases()`, pour que la copie le fasse
	 * encore ; quand elle ne le fait pas, l'écart reste, et `getFill()` le signale comme en euros.
	 *
	 * Un justificatif en euros ou sans devise se rend tel quel. En devise, sans date ou sans taux publié
	 * dans les `EXCHANGE_RATE_DELAY` jours, aussi : `getFill()` n'en propose alors rien. `$exchangeRates`
	 * porte les taux qu'une liste a lus pour toute sa page (`ExchangeRateLib::getByDates()`), par devise puis
	 * par date : le taux s'y prend, et ne se lit en base que pour une date qu'ils n'ont pas.
	 */
	public static function convert(Proof $eProof, array $exchangeRates = []): Proof {

		$eProof->expects(['currency', 'date', 'amount', 'vatByRate']);

		// L'écran et le libellé lisent le cours, vide hors conversion. Une copie déjà convertie garde le
		// sien : `prepareJournal()` convertit, puis `prepare()` rejoue la conversion sur sa copie.
		$eProof['eExchangeRate'] ??= new \company\ExchangeRate();

		if($eProof['currency'] === NULL or $eProof['currency'] === self::CURRENCY or $eProof['date'] === NULL) {
			return $eProof;
		}

		$eExchangeRate = $exchangeRates[$eProof['currency']][$eProof['date']] ?? \company\ExchangeRateLib::getByDate($eProof['currency'], $eProof['date']);

		if($eExchangeRate->empty()) {
			return $eProof;
		}

		$rate = $eExchangeRate['rate'];

		$amount = ($eProof['amount'] === NULL) ? NULL : round($eProof['amount'] / $rate, 2);
		$vatByRate = NULL;

		if($eProof['vatByRate'] !== NULL) {

			$vatByRate = array_map(fn(array $vat) => [
				'rate' => $vat['rate'],
				'base' => ($vat['base'] === NULL) ? NULL : round((float)$vat['base'] / $rate, 2),
				'amount' => round((float)$vat['amount'] / $rate, 2),
			], $eProof['vatByRate']);

			$bases = array_column($eProof['vatByRate'], 'base');

			if(
				$amount !== NULL and
				$vatByRate !== [] and
				in_array(NULL, $bases, TRUE) === FALSE and
				round(array_sum(array_map(fn(array $vat) => (float)$vat['base'] + (float)$vat['amount'], $eProof['vatByRate'])), 2) === round($eProof['amount'], 2)
			) {

				$largest = array_key_first($vatByRate);

				foreach($vatByRate as $key => $vat) {
					if(abs($vat['base']) > abs($vatByRate[$largest]['base'])) {
						$largest = $key;
					}
				}

				$gap = round($amount - array_sum(array_map(fn(array $vat) => $vat['base'] + $vat['amount'], $vatByRate)), 2);
				$vatByRate[$largest]['base'] = round($vatByRate[$largest]['base'] + $gap, 2);

			}

		}

		$eProofConverted = clone $eProof;
		$eProofConverted['currency'] = self::CURRENCY;
		$eProofConverted['amount'] = $amount;
		$eProofConverted['vatByRate'] = $vatByRate;
		$eProofConverted['amountCurrency'] = $eProof['amount'];
		$eProofConverted['eExchangeRate'] = $eExchangeRate;

		return $eProofConverted;

	}

	/**
	 * L'issue de la reprise, ou NULL quand le justificatif ne propose rien : ni lu ni complété à la
	 * main, sans TTC, en devise faute de taux pour le convertir (`convert()`), ou d'un sens contraire à
	 * l'opération (un avoir ne remplit pas une dépense).
	 *
	 * `$type` est un sens d'écriture, `\journal\Operation::DEBIT` ou `CREDIT`.
	 */
	public static function getFill(Proof $eProof, float $amount, string $type): ?string {

		$eProof->expects(['amount', 'vatByRate', 'currency']);

		if(
			$eProof->hasValues() === FALSE or
			$eProof['amount'] === NULL or
			round($eProof['amount'], 2) === 0.0 or
			($eProof['currency'] !== NULL and $eProof['currency'] !== self::CURRENCY)
		) {
			return NULL;
		}

		if($type !== self::getType($eProof)) {
			return NULL;
		}

		if(round(abs($eProof['amount']), 2) !== round($amount, 2)) {
			return self::AMOUNT_MISMATCH;
		}

		$rates = self::getRates($eProof);

		if($rates !== [] and (
			self::isVatOverAmount($eProof, $rates) or
			round(array_sum(array_map(fn($rate) => $rate['base'] + $rate['amount'], $rates)), 2) !== round(abs($eProof['amount']), 2)
		)) {
			return self::VAT_MISMATCH;
		}

		return self::FULL;

	}

	/**
	 * Le taux se reprend sans montant quand un seul a été lu : le formulaire calcule alors HT et TVA
	 * depuis le TTC de l'opération (L3-4). Avec plusieurs taux, aucun ne l'emporte.
	 */
	public static function getRateKept(Proof $eProof, string $fill): ?float {

		$rates = self::getRates($eProof);

		if($fill === self::FULL or $fill === self::WRITTEN or count($rates) !== 1) {
			return NULL;
		}

		return $rates[0]['rate'];

	}

	/**
	 * Le taux que les écritures proposées gardent quand le compte change. Un échéancier ne porte aucun taux
	 * (`getRates()`), et le taux par défaut du compte de charge n'en est pas un de la pièce : aucune TVA ne se
	 * déduit sur la foi du seul échéancier (CGI, art. 271, II, 1, a et 2, a). Son 0 % se garde donc comme un
	 * taux lu, et seule une saisie le change.
	 */
	private static function getRateKeptDefault(Proof $eProof, string $fill): ?float {

		if($eProof->isPaymentSchedule()) {
			return 0.0;
		}

		return self::getRateKept($eProof, $fill);

	}

	/**
	 * Les écritures de charge proposées, marquées comme celles d'une trame pour que la grille les
	 * reprenne telles quelles. `$amount` est le TTC de l'opération, positif.
	 */
	public static function getOperations(Proof $eProof, string $fill, float $amount, string $type, string $description, ?string $date, \financialYear\FinancialYear $eFinancialYear, ?string $accountLabelPattern = NULL): \Collection {

		$eProof->expects(['number', 'thirdParty']);

		$eStructure = \structure\Structure::getConnected();

		$hasVat = \structure\ConfigurationLib::getHasVatByDate($eStructure, $date ?? $eFinancialYear['endDate']);

		$accountLabel = $accountLabelPattern ?? self::getAccountLabel($eProof, $fill, $eFinancialYear);

		if($eProof->isAutoLiquidated() and $fill !== self::WRITTEN) {
			return self::getOperationsAutoLiquidation($eProof, $accountLabel, $hasVat, $amount, $type, $description, $date, $eFinancialYear);
		}

		$cOperation = new \Collection();

		if($fill === self::FULL and $hasVat and self::getRates($eProof) !== []) {

			foreach(self::getRates($eProof) as $rate) {
				$cOperation[] = self::getOperation($eProof, $accountLabel, $type, $rate['base'], $rate['amount'], $rate['rate'], $description, $date, $eFinancialYear);
			}

			return $cOperation;

		}

		$rateKept = $hasVat ? self::getRateKeptDefault($eProof, $fill) : NULL;

		if($rateKept === NULL) {
			$cOperation[] = self::getOperation($eProof, $accountLabel, $type, $amount, NULL, NULL, $description, $date, $eFinancialYear);
		} else {
			$vat = round($amount - $amount / (1 + $rateKept / 100), 2);
			$cOperation[] = self::getOperation($eProof, $accountLabel, $type, round($amount - $vat, 2), $vat, $rateKept, $description, $date, $eFinancialYear);
		}

		return $cOperation;

	}

	/**
	 * La TVA due d'une pièce autoliquidée telle que la fiche l'annonce, au taux normal : le taux du compte
	 * de charge, que l'écriture lui préfère (`getOperationsAutoLiquidation()`), ne se connaît qu'une fois
	 * le compte choisi. `NULL` pour une pièce qui n'est pas autoliquidée, ou dans une zone sans taux normal
	 * ou exonérée. Le montant est dans la devise de la pièce, comme celui que la fiche affiche au-dessus :
	 * l'écriture le convertit en euros avec le reste de la pièce.
	 */
	public static function getAutoLiquidationDue(Proof $eProof): ?array {

		$eProof->expects(['amount']);

		$rate = self::getStandardRate(\structure\Structure::getConnected());

		if($eProof->isAutoLiquidated() === FALSE or $eProof['amount'] === NULL or $rate === NULL or $rate === 0.0) {
			return NULL;
		}

		return [
			'rate' => $rate,
			'amount' => round($eProof['amount'] * $rate / 100, 2),
		];

	}

	/**
	 * Le taux normal de la zone, que la structure soit redevable ou non : `ProductSetting::getStandardVatRate()`
	 * rend 0 % à une structure en franchise, qui doit pourtant la TVA d'une pièce autoliquidée.
	 */
	private static function getStandardRate(\structure\Structure $eStructure): ?float {
		return \product\ProductSetting::getVatRates($eStructure)[\product\ProductSetting::getStandardVat($eStructure)];
	}

	/**
	 * Une pièce autoliquidée (CGI, art. 283, 2 et 2 bis) ne facture pas de TVA : le montant payé est le HT,
	 * et la TVA due par la structure se calcule dessus, au taux du compte de charge, ou au taux normal quand
	 * le compte n'en donne pas ou donne 0 % : un service autoliquidé est taxé, même acheté sur un compte qui
	 * ne l'est pas d'ordinaire. Ce taux n'est qu'une proposition, la loi fixant le taux d'après le bien ou
	 * le service : la grille le corrige comme toute autre ligne. Une zone sans taux normal ne calcule
	 * aucune TVA, et la ligne part à 0 €, à compléter dans la grille.
	 *
	 * Une pièce qui facture une TVA ne passe pas ici, même avec la mention, ni une vente
	 * (`Proof::isAutoLiquidated()`). Une pièce qu'une structure en franchise n'autoliquide pas d'office,
	 * acquisition intracommunautaire ou fournisseur établi en France, n'y passe que si elle a mis la
	 * mention elle-même : la lecture ne la lui pose pas (`ReadLib::isAutoLiquidation()`).
	 *
	 * Assujettie, la structure la déclare et la déduit : une ligne en `VAT_AUTO_LIQUIDATION`, dont
	 * l'enregistrement tire la TVA due (4452) et la TVA déductible (445662). En franchise
	 * (CGI, art. 293 E, I), elle la doit sans pouvoir la déduire : la TVA s'ajoute à la charge, et une ligne
	 * de 4452 de sens contraire la porte, parce que l'enregistrement d'une structure en franchise ne
	 * tire aucune ligne de TVA. Les lignes font ensemble le montant payé dans les deux cas.
	 */
	private static function getOperationsAutoLiquidation(Proof $eProof, ?string $accountLabel, bool $hasVat, float $amount, string $type, string $description, ?string $date, \financialYear\FinancialYear $eFinancialYear): \Collection {

		$eStructure = \structure\Structure::getConnected();

		$eAccount = ($accountLabel === NULL) ? new \account\Account() : \account\AccountLib::getLongestPrefix($accountLabel, $eFinancialYear);
		$rate = $eAccount->empty() ? NULL : \journal\PatternLine::getAccountVatRate($eAccount['class']);

		if($rate === NULL or $rate === 0.0) {
			$rate = self::getStandardRate($eStructure);
		}

		$vat = ($rate === NULL) ? 0.0 : round($amount * $rate / 100, 2);

		$cOperation = new \Collection();

		if($hasVat) {

			$eOperation = self::getOperation($eProof, $accountLabel, $type, $amount, $vat, $rate, $description, $date, $eFinancialYear);
			$eOperation['vatRule'] = \journal\Operation::VAT_AUTO_LIQUIDATION;
			$eOperation['amountIncludingVAT'] = $amount;

			$cOperation[] = $eOperation;

			return $cOperation;

		}

		$cOperation[] = self::getOperation($eProof, $accountLabel, $type, round($amount + $vat, 2), NULL, NULL, $description, $date, $eFinancialYear);

		if($vat !== 0.0) {

			$typeVat = match($type) {
				\journal\Operation::DEBIT => \journal\Operation::CREDIT,
				\journal\Operation::CREDIT => \journal\Operation::DEBIT,
			};

			$cOperation[] = self::getOperation($eProof, \account\AccountLabelLib::pad(\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS), $typeVat, $vat, NULL, NULL, $description, $date, $eFinancialYear);

		}

		return $cOperation;

	}

	/**
	 * Le compte habituel du tiers, avec la même règle qu'une opération bancaire (L3-1). Deux taux lus
	 * sans TTC qui retombe ne proposent pas de compte : la saisie repart vide (planche 9, d3). Un
	 * justificatif déjà écrit n'en propose pas non plus, sa charge étant passée (L3-17). `$eFinancialYear` est
	 * l'exercice où la charge s'écrit, vide pour une ligne de caisse qu'aucun exercice ne couvre.
	 */
	public static function getAccountLabel(Proof $eProof, string $fill, \financialYear\FinancialYear $eFinancialYear): ?string {

		if(
			$fill === self::WRITTEN or
			($fill === self::AMOUNT_MISMATCH and count(self::getRates($eProof)) > 1)
		) {
			return NULL;
		}

		if($eProof->isSocialContribution()) {
			return self::getSocialContributionAccountLabel($eProof, $eFinancialYear);
		}

		return \bank\CashflowLib::suggestChargeAccountByThirdParty($eProof['thirdParty']);

	}

	/**
	 * Le compte d'un appel de cotisations sociales, proposé seulement quand il est certain (décidé le
	 * 2026-11-13) :
	 * - l'associé reconnu par la lecture se porte à son sous-compte, qui se relit ici et doit être encore
	 *   unique ; s'il ne l'est plus, rien ne se propose, le compte habituel de l'organisme pouvant être
	 *   celui d'un autre associé ;
	 * - sinon le compte habituel de l'organisme, sauf s'il est le sous-compte ouvert à quelqu'un d'autre
	 *   que l'organisme, dont la lecture n'a pas reconnu le nom ;
	 * - sinon le 646 pour un entrepreneur individuel, seul à cotiser ; une société, ou une structure dont
	 *   la forme ne se lit pas, choisit le compte de l'associé. La forme est celle de l'exercice où la charge
	 *   s'écrit : après un changement de forme, une cotisation d'un exercice tenu en entreprise individuelle
	 *   garde le 646. Sans exercice, la forme de la structure.
	 */
	private static function getSocialContributionAccountLabel(Proof $eProof, \financialYear\FinancialYear $eFinancialYear): ?string {

		$eProof->expects(['associate', 'thirdParty']);

		if($eProof['associate']->notEmpty()) {

			$classes = \account\AccountLib::getSocialChargeClassesByThirdParty([$eProof['associate']['id']])[$eProof['associate']['id']] ?? [];

			return (count($classes) === 1) ? \account\AccountLabelLib::pad($classes[0]) : NULL;

		}

		$accountLabel = \bank\CashflowLib::suggestChargeAccountByThirdParty($eProof['thirdParty']);

		if($accountLabel !== NULL) {

			foreach(\account\AccountLib::getSocialChargeClassesByThirdParty() as $thirdParty => $classes) {

				$isOwnedByOther = (
					$thirdParty !== $eProof['thirdParty']['id'] and
					in_array($accountLabel, array_map(\account\AccountLabelLib::pad(...), $classes), TRUE)
				);

				if($isOwnedByOther) {
					return NULL;
				}

			}

			return $accountLabel;

		}

		if(WithoutProofLib::getKind($eFinancialYear->empty() ? \structure\Structure::getConnected() : $eFinancialYear) === WithoutProofLib::INDIVIDUAL) {
			return \account\AccountLabelLib::pad(\account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS);
		}

		return NULL;

	}

	/**
	 * Le contrôle de cohérence se fait en valeur absolue, comme le TTC : un avoir porte des bases et
	 * des TVA négatives.
	 *
	 * La lecture peut rendre une TVA sans sa base, et une TVA saisie n'en porte pas : les bases
	 * absentes se calculent, quand le TTC est connu (G1-3, G3-13). La base se calcule ici, à chaque
	 * lecture, et ne s'écrit jamais : une base lue n'est donc jamais réécrite, l'écart avec le TTC
	 * restant le signal au-delà de l'arrondi d'un ticket (`absorbRounding()`), et la base calculée suit
	 * toute correction du TTC ou de la TVA, par la fiche comme par une relecture. Une base qui ne se
	 * calcule pas vaut 0, et `getFill()` signale l'écart.
	 */
	public static function getRates(Proof $eProof): array {

		$eProof->expects(['nature', 'amount', 'vatByRate']);

		// Une nature sans TVA garde en base celle lue sous une autre nature, pour la rendre si la nature est
		// rendue (`Proof::getPropertiesOutsideNature()`) : elle ne s'écrit pas
		if($eProof->hasNatureProperty('vatByRate') === FALSE) {
			return [];
		}

		$rates = [];

		foreach($eProof['vatByRate'] ?? [] as $rate) {

			$rates[] = [
				'rate' => (float)$rate['rate'],
				'base' => ($rate['base'] === NULL) ? NULL : round(abs((float)$rate['base']), 2),
				'amount' => round(abs((float)$rate['amount']), 2),
			];

		}

		return array_map(fn(array $rate) => ['base' => $rate['base'] ?? 0.0] + $rate, self::absorbRounding($eProof['amount'], self::computeBases($eProof['amount'], $rates)));

	}

	/**
	 * Un ticket arrondit chaque ligne au centime et imprime des totaux qui ne retombent pas toujours sur le
	 * TTC : 68,40 € HT et 13,68 € de TVA pour 82,07 €. Un écart d'un centime au plus par taux lu n'est que
	 * cet arrondi : le TTC et la TVA lus se gardent, et la base du taux le plus fort prend l'écart, pour
	 * que le HT soit le TTC moins la TVA. Le taux le plus fort et non la plus grosse base, comme
	 * `computeBases()` : la règle a été arrêtée ainsi le 2026-12-12, et sur un seul taux, le cas des tickets,
	 * les deux se confondent. Au-delà, ou quand une base manque encore, rien ne bouge, et `getFill()`
	 * signale l'écart (CL-18).
	 */
	private static function absorbRounding(?float $amount, array $rates): array {

		if(
			$amount === NULL or
			$rates === [] or
			in_array(NULL, array_column($rates, 'base'), TRUE)
		) {
			return $rates;
		}

		$gap = (int)round((abs($amount) - array_sum(array_map(fn(array $rate) => $rate['base'] + $rate['amount'], $rates))) * 100);

		if($gap === 0 or abs($gap) > count($rates)) {
			return $rates;
		}

		$strongest = array_key_first($rates);

		foreach($rates as $key => $rate) {

			if(
				$rate['rate'] > $rates[$strongest]['rate'] or
				($rate['rate'] === $rates[$strongest]['rate'] and $rate['base'] > $rates[$strongest]['base'])
			) {
				$strongest = $key;
			}

		}

		$base = round($rates[$strongest]['base'] + $gap / 100, 2);

		if($base < 0.0) {
			return $rates;
		}

		$rates[$strongest]['base'] = $base;

		return $rates;

	}

	/**
	 * Le HT est le TTC moins la TVA de tous les taux. La base absente d'un taux non nul vaut sa TVA
	 * divisée par son taux, au centime, et l'écart d'arrondi avec le HT va sur la plus grosse d'entre
	 * elles, pour que le HT et la TVA fassent le TTC. Un taux à 0 % sans base reçoit le HT restant :
	 * à deux, rien ne dit comment le partager, et rien ne se calcule. Un HT nul ou une base négative
	 * disent que la TVA ne tient pas dans le TTC, et rien ne se calcule non plus.
	 */
	private static function computeBases(?float $amount, array $rates): array {

		$missing = array_keys(array_filter($rates, fn(array $rate) => $rate['base'] === NULL));

		if($amount === NULL or $missing === []) {
			return $rates;
		}

		$zero = array_values(array_filter($missing, fn(int $key) => $rates[$key]['rate'] === 0.0));

		if(count($zero) > 1) {
			return $rates;
		}

		$total = round(abs($amount) - array_sum(array_column($rates, 'amount')), 2);

		if($total <= 0.0) {
			return $rates;
		}

		$computed = $rates;
		$largest = NULL;

		foreach($missing as $key) {

			if($rates[$key]['rate'] === 0.0) {
				continue;
			}

			$computed[$key]['base'] = round($rates[$key]['amount'] * 100 / $rates[$key]['rate'], 2);

			if($largest === NULL or $computed[$key]['base'] > $computed[$largest]['base']) {
				$largest = $key;
			}

		}

		$remaining = round($total - array_sum(array_map(fn(array $rate) => $rate['base'] ?? 0.0, $computed)), 2);

		if($zero !== []) {
			$computed[$zero[0]]['base'] = $remaining;
		} else if($largest !== NULL) {
			$computed[$largest]['base'] = round($computed[$largest]['base'] + $remaining, 2);
		}

		foreach($missing as $key) {

			if($computed[$key]['base'] < 0.0) {
				return $rates;
			}

		}

		return $computed;

	}

	private static function getOperation(Proof $eProof, ?string $accountLabel, string $type, float $base, ?float $vat, ?float $rate, string $description, ?string $date, \financialYear\FinancialYear $eFinancialYear): \journal\Operation {

		$eAccount = ($accountLabel === NULL) ? new \account\Account() : \account\AccountLib::getLongestPrefix($accountLabel, $eFinancialYear);

		$eOperation = new \journal\Operation([
			'fromPattern' => TRUE,
			'account' => $eAccount,
			'accountNumber' => $eAccount->empty() ? NULL : $eAccount['class'],
			'accountLabel' => $eAccount->empty() ? NULL : $accountLabel,
			'description' => $description,
			'document' => $eProof->getNumberDocument(),
			'type' => $type,
			'amount' => $base,
			'amountIncludingVAT' => round($base + ($vat ?? 0.0), 2),
			'date' => $date,
			'financialYear' => $eFinancialYear,
			'thirdParty' => $eProof['thirdParty'],
			'vatRate' => $rate ?? 0.0,
			'vatAmount' => $vat ?? 0.0,
			'vatKept' => ($rate === NULL) ? NULL : \journal\Operation::VAT_KEPT_RATE,
		]);

		if($eAccount->notEmpty()) {
			$eOperation['vatRule'] = \account\AccountLib::getVatRule(\structure\Structure::getConnected(), $eAccount, $eFinancialYear, $date ?? $eFinancialYear['endDate']);
		}

		return $eOperation;

	}

}
?>
