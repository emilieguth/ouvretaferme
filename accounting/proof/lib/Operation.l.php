<?php
namespace proof;

/**
 * Un justificatif se rattache à un groupe d'écritures par son `hash`, jamais à une écriture : une
 * écriture corrigée est supprimée puis recréée sous un autre identifiant, et seul le groupe suit,
 * par `OperationLib::replaceAccountingHash()`.
 */
class OperationLib extends OperationCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['proof', 'hash'];
	}

	/**
	 * Les autres justificatifs du groupe d'écritures d'un rattachement : sans eux, le détacher le laisse de
	 * nouveau à justifier.
	 */
	public static function countOtherProofs(Operation $eProofOperation): int {

		return Operation::model()
			->whereHash($eProofOperation['hash'])
			->whereId('!=', $eProofOperation)
			->count();

	}

	/**
	 * Le groupe d'écritures d'un rattachement reste justifié après le détachement : par un autre justificatif, ou par
	 * un numéro de pièce que le détachement n'efface pas (`WritingLib::deleteCopiedDocument()`).
	 */
	public static function remainsJustified(Operation $eProofOperation): bool {

		$hashes = [$eProofOperation['hash']];

		return (
			self::countOtherProofs($eProofOperation) > 0 or
			self::isNumbered($hashes, WritingLib::getCopiedDocuments($eProofOperation['proof'], $hashes))
		);

	}

	public static function exists(Proof $eProof, string $hash): bool {

		return Operation::model()
			->whereProof($eProof)
			->whereHash($hash)
			->exists();

	}

	/**
	 * Les écritures dont le groupe peut recevoir un justificatif : celles d'un groupe saisi à la main.
	 * Un groupe issu d'une opération bancaire ou d'une ligne de caisse se justifie sur elle, qui seule
	 * apparaît dans les candidats. Un groupe qui porte un à-nouveau reporte un bilan et n'a pas de
	 * pièce à justifier, que l'à-nouveau soit repris, écrit par l'ouverture ou saisi à la main. Il se
	 * reconnaît à sa marque `isOpening` et non à la lettre `n`, que portent aussi l'affectation du
	 * résultat, qui reçoit son procès-verbal (`\financialYear\ResultAllocationLib`), et les extournes de
	 * l'ouverture. Dite une fois, pour la liste des candidats et pour `build()`.
	 *
	 * L'opération bancaire se retrouve par `OperationCashflow.operation`, indexé, et non par son
	 * `hash`, qui ne l'est pas. Un `NOT IN` écarte toutes les lignes dès que sa liste porte un NULL,
	 * d'où le `hash` non nul exigé de chaque liste citée. L'à-nouveau se cherche dans le groupe même,
	 * par un `NOT EXISTS` corrélé qui suit l'index de `hash`.
	 */
	public static function applyAttachable(\journal\OperationModel $mOperation): \journal\OperationModel {

		$mOperationCashflow = new \journal\OperationCashflowModel()
			->select('operation');

		$mOperationFromCashflow = new \journal\OperationModel()
			->select('hash')
			->whereHash('!=', NULL)
			->whereId('IN', $mOperationCashflow->getSql('t'));

		$mCash = new \cash\CashModel()
			->select('accountingHash')
			->whereAccountingHash('!=', NULL);

		$mOperationOpening = new \journal\OperationModel()
			->whereHash(new \Sql('m1.hash'))
			->whereIsOpening(TRUE);

		return $mOperation
			->whereHash('!=', NULL)
			->whereHash('NOT IN', $mOperationFromCashflow->getSql())
			->whereHash('NOT IN', $mCash->getSql())
			->where('NOT '.$mOperationOpening->existsSql());

	}

	/**
	 * Le geste « Rapprocher un justificatif » d'une écriture : son groupe est saisi à la main ou repris d'un
	 * FEC, et ne porte aucun à-nouveau (`$hasOpening`). La lettre se lit ici et pas dans
	 * `applyAttachable()`, que `CashflowLib::attachDissociated()` emprunte pour des groupes nés d'une
	 * opération bancaire puis dissociés : le justificatif les suit, l'écriture ne les offre pas.
	 */
	public static function isAttachableByGroup(string $hash, bool $hasOpening): bool {

		return (
			$hasOpening === FALSE and
			(
				OperationMissingLib::isWritten($hash) or
				\journal\OperationLib::isFecImportHash($hash)
			)
		);

	}

	public static function isAttachable(?string $hash): bool {

		return self::applyAttachable(new \journal\OperationModel())
			->whereHash($hash)
			->exists();

	}

	public static function getByHash(string $hash): \Collection {

		return Operation::model()
			->select(Operation::getSelection())
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Le rattachement que la saisie d'une écriture peut retirer ou remplacer, vide sinon : le seul
	 * justificatif du groupe, dont rien d'autre ne dépend, puisqu'il part à la corbeille
	 * (`ProofLib::deleteByOperation()`). `$eOperationBearer` est la ligne porteuse remplie par
	 * `fillOperations()`. Ce qui retient le justificatif est relu sous verrou à l'enregistrement, par
	 * `ProofLib::delete()` : ce n'est ici que ce que l'écran propose.
	 */
	public static function getRemovable(\journal\Operation $eOperationBearer): Operation {

		if(
			$eOperationBearer['cProofCashflow']->notEmpty() or
			$eOperationBearer['cProofCash']->notEmpty() or
			$eOperationBearer['cProofOperation']->count() !== 1
		) {
			return new Operation();
		}

		$eProofOperation = $eOperationBearer['cProofOperation']->first();

		if(
			$eProofOperation->canDelete() === FALSE or
			$eProofOperation->acceptDelete() === FALSE
		) {
			return new Operation();
		}

		$eProof = ProofLib::getById($eProofOperation['proof']['id'], Proof::getSelection() + [
			'declared' => ProofLib::getDeclaredSql(),
		]);

		$cProof = new \Collection([$eProof['id'] => $eProof]);

		ProofLib::fillLinks($cProof);
		ProofLib::fillDocumented($cProof);

		if(
			$eProof->canDelete() === FALSE or
			$eProof->acceptWrite() === FALSE or
			$eProof['linked'] !== 1 or
			$eProof['documented'] or
			$eProof['declared']
		) {
			return new Operation();
		}

		$eProofOperation['proof'] = $eProof;

		return $eProofOperation;

	}

	/**
	 * Les justificatifs proposés au rattachement de ce groupe d'écritures, depuis lui (R-120). Sans
	 * recherche, aucun (PA-1).
	 */
	public static function getProofs(string $hash, \Search $search, bool $expanded = FALSE): \Collection {

		if($search->get('text') === '') {
			return new \Collection();
		}

		$default = $expanded ? NULL : CandidateLib::getProofDefaultSql(NULL);

		$cProof = ProofLib::getAttachable(self::getLinkedSql($hash), $search, default: $default);

		CandidateLib::fillProofs($cProof, NULL);

		return $cProof;

	}

	public static function getLinkedSql(string $hash): \Sql {

		return new OperationModel()
			->whereHash($hash)
			->whereProof(new \Sql('m1.id'))
			->existsSql();

	}

	/**
	 * Les écritures dont le groupe n'est pas justifié (R-18) : aucun justificatif sur le groupe, ni sur
	 * l'opération bancaire ou la ligne de caisse dont il est issu, aucune d'elles marquée « Sans
	 * justificatif requis » ou « Justificatif perdu », le groupe lui-même n'est pas marqué perdu, et il
	 * n'est pas issu d'une facture électronique reçue, ni d'une opération bancaire ou d'une ligne de caisse
	 * qui règle une telle facture (R-106), et aucune de ses lignes ne porte de numéro de pièce. Une marque d'attente, pas reçu
	 * ou autre motif, ne justifie rien (R-83, R-51).
	 * Se lit avec `fillOperations()`, qui pose `isJustified` sur les mêmes critères : changer la règle de
	 * l'un demande de changer l'autre.
	 *
	 * Les chemins vers l'opération bancaire et la ligne de caisse sont ceux d'`applyAttachable()`,
	 * augmentés du rapprochement d'une ligne de caisse importée en compta (`Reconciliation`).
	 *
	 * `$hashesUncovered` y ajoute des groupes qu'un justificatif ne couvre qu'en partie, que seul le
	 * livre journal liste : la balance n'en additionne que la part non couverte (`CoverageLib`), et les
	 * compterait deux fois.
	 */
	public static function applyWithoutProof(\journal\OperationModel $mOperation, array $hashesUncovered = []): \journal\OperationModel {

		$conditions = ['m1.hash IS NULL', 'NOT '.self::getJustifiedSql()];

		if($hashesUncovered !== []) {
			$conditions[] = 'm1.hash IN ('.implode(', ', array_map(fn(string $hash) => $mOperation->format($hash), $hashesUncovered)).')';
		}

		return $mOperation->where('('.implode(' OR ', $conditions).')');

	}

	public static function getJustifiedSql(): \Sql {
		return new \Sql('('.self::getGroupSql(CashflowLib::getJustifiedSql(...), CashLib::getJustifiedSql(...)).' OR '.self::getLostSql().' OR '.self::getNumberedSql().')', 'bool');
	}

	/**
	 * Une ligne du groupe porte un numéro de pièce comptable : la pièce existe, papier ou fichier, puisque
	 * rien n'oblige à saisir ce numéro (décidé le 2026-11-13). Le numéro justifie sans valoir pièce pour
	 * l'expert-comptable, qui demande la pièce elle-même (`getProofSql()`, R-117). Une pièce vide ou faite
	 * d'espaces ne nomme rien : la saisie la refuse, l'import d'un FEC en écrit. Se lit sur une requête
	 * des écritures (`m1.hash`), et aussi sans le module des justificatifs
	 * (`journal\OperationLib::getMissingDocumentSql()`).
	 */
	public static function getNumberedSql(): \Sql {

		return new \journal\OperationModel()
			->whereHash(new \Sql('m1.hash'))
			->where(self::getDocumentSql('s1.document'))
			->existsSql();

	}

	/**
	 * Les groupes numérotés au sens de `getNumberedSql()`, pour une requête qui ne porte pas les
	 * écritures : l'opération bancaire et la ligne de caisse se jugent sur leurs groupes. La liste ne
	 * cite pas la requête qui la lit, donc son alias `n` ne croise aucun autre.
	 */
	public static function getNumberedHashesSql(): \Sql {

		return new \journal\OperationModel()
			->select('hash')
			->where(self::getDocumentSql('n1.document'))
			->getSql('n');

	}

	private static function getDocumentSql(string $document): \Sql {

		$field = \journal\Operation::model()->field($document);

		return new \Sql('('.$field.' IS NOT NULL AND TRIM('.$field.') != \'\')', 'bool');

	}

	/**
	 * La règle de `getNumberedSql()`, sur des groupes que nulle requête ne cite. `$cOperationExcluded`
	 * retire les lignes dont un détachement effacera le numéro (`WritingLib::getCopiedDocuments()`) :
	 * le panneau dit alors ce que le groupe sera après le geste.
	 */
	public static function isNumbered(array $hashes, \Collection $cOperationExcluded = new \Collection()): bool {

		if($hashes === []) {
			return FALSE;
		}

		return \journal\Operation::model()
			->whereHash('IN', $hashes)
			->whereId('NOT IN', $cOperationExcluded->getIds(), if: $cOperationExcluded->notEmpty())
			->where(self::getDocumentSql('m1.document'))
			->exists();

	}

	/**
	 * Le groupe de l'écriture porte une pièce, sur l'une de ses opérations bancaires ou lignes de caisse.
	 * Les marques « Sans justificatif requis » et « Justificatif perdu » n'en sont pas, mais elles
	 * suffisent à la clôture et à la validation, qui lisent `getJustifiedSql()` (R-123, R-51) : une
	 * écriture marquée perdu reste sans pièce (R-117).
	 */
	public static function getProofSql(): \Sql {
		return self::getGroupSql(CashflowLib::getProofSql(...), CashLib::getProofSql(...));
	}

	/**
	 * Le groupe de l'écriture est justifié sans justificatif : par une marque « Sans justificatif
	 * requis » ou « Justificatif perdu », une facture électronique reçue, un lettrage ou un numéro de
	 * pièce. Un tel groupe ne se juge pas sur la couverture de ses justificatifs (`CoverageLib`) : marqué
	 * perdu, il n'en recevra pas d'autre, et numéroté, sa pièce le couvre en entier (G4-1).
	 */
	public static function getJustifiedOtherwiseSql(): \Sql {
		return new \Sql('('.self::getGroupSql(CashflowLib::getJustifiedOtherwiseSql(...), CashLib::getJustifiedOtherwiseSql(...), FALSE).' OR '.self::getLostSql().' OR '.self::getNumberedSql().')', 'bool');
	}

	/**
	 * Le groupe saisi à la main est marqué « Justificatif perdu ». La marque justifie sans valoir pièce,
	 * d'où sa place hors de `getGroupSql()`, que `getProofSql()` emprunte aussi (R-51, R-117).
	 */
	private static function getLostSql(): \Sql {
		return new OperationMissingModel()->whereHash(new \Sql('m1.hash'))->whereReason(OperationMissing::LOST)->existsSql();
	}

	/**
	 * `$cashflow` et `$cash` disent ce qui justifie une opération bancaire et une ligne de caisse,
	 * `$withProof` si un justificatif rattaché au groupe lui-même compte.
	 */
	private static function getGroupSql(\Closure $cashflow, \Closure $cash, bool $withProof = TRUE): \Sql {

		$mOperationFromCashflow = new \journal\OperationModel()
			->whereHash(new \Sql('m1.hash'))
			->where(new \journal\OperationCashflowModel()
				->whereOperation(new \Sql('s1.id'))
				->where($cashflow('t1.cashflow', 'u'))
				->existsSql('t'));

		$mReconciliation = new \bank\ReconciliationModel()
			->whereSource(\bank\Reconciliation::CASH)
			->whereAccountingHash(new \Sql('m1.hash'))
			->where($cashflow('s1.cashflow', 't'));

		$mCash = new \cash\CashModel()
			->whereAccountingHash(new \Sql('m1.hash'))
			->where($cash('s1.id', 't'));

		$justified = [
			$withProof ? new OperationModel()->whereHash(new \Sql('m1.hash'))->existsSql() : 'FALSE',
			new \invoicing\InvoicingModel()->whereAccountingHash(new \Sql('m1.hash'))->existsSql(),
			$mOperationFromCashflow->existsSql(),
			$mReconciliation->existsSql(),
			$mCash->existsSql(),
		];

		return new \Sql('('.implode(' OR ', $justified).')', 'bool');

	}

	/**
	 * Parmi ces groupes d'écritures, ceux qui portent une pièce : un justificatif rattaché au groupe, à
	 * l'opération bancaire ou à la ligne de caisse dont il est issu, ou la facture électronique reçue que
	 * l'un de ces chemins règle, qui est la pièce elle-même (R-106), par les chemins d'`applyWithoutProof()`. Une marque n'y compte
	 * pas : c'est la pièce qui répond à une demande (R-116, R-117).
	 * Le lettrage avec un achat justifié n'y compte pas non plus, alors que `getJustifiedSql()`, que
	 * lisent la clôture et la validation, le compte (R-131) : une demande porte sur l'écriture elle-même, et la
	 * facture de l'achat lettré n'y répond pas.
	 */
	public static function getHashesWithProof(array $hashes): array {

		if($hashes === []) {
			return [];
		}

		$hasProof = fn(string $cashflow) => new \Sql('('.new CashflowModel()->whereCashflow(new \Sql($cashflow))->existsSql().' OR '.CashflowLib::getReceivedInvoicingSql($cashflow, 's').')', 'bool');

		$hashesFromOperation = Operation::model()
			->whereHash('IN', $hashes)
			->getColumn('hash');

		$hashesFromInvoicing = \invoicing\Invoicing::model()
			->whereAccountingHash('IN', $hashes)
			->getColumn('accountingHash');

		// Par `OperationCashflow.operation`, indexé, comme dans `applyAttachable()`
		$hashesFromCashflow = \journal\OperationCashflow::model()
			->select(['operation' => ['hash']])
			->whereOperation('IN', new \journal\OperationModel()->select('id')->whereHash('IN', $hashes)->getSql())
			->where($hasProof('m1.cashflow'))
			->getCollection()
			->makeArray(fn(\journal\OperationCashflow $eOperationCashflow) => $eOperationCashflow['operation']['hash']);

		$hashesFromReconciliation = \bank\Reconciliation::model()
			->whereSource(\bank\Reconciliation::CASH)
			->whereAccountingHash('IN', $hashes)
			->where($hasProof('m1.cashflow'))
			->getColumn('accountingHash');

		$hashesFromCash = \cash\Cash::model()
			->whereAccountingHash('IN', $hashes)
			->where(CashLib::getProofSql('m1.id', 's'))
			->getColumn('accountingHash');

		return array_values(array_unique(array_merge($hashesFromOperation, $hashesFromInvoicing, $hashesFromCashflow, $hashesFromReconciliation, $hashesFromCash)));

	}

	/**
	 * Les écritures sans justificatif des comptes que l'on contrôle, au livre journal comme dans la
	 * balance. Les conditions de compte passent devant celles d'`applyWithoutProof()` : MySQL les
	 * évalue dans l'ordre, et ses sous-requêtes ne se jouent plus alors que sur les débits de charge
	 * (27 ms au lieu de 63 à 96 sur la structure 7, 67 au lieu de 132 à 157 sur une autre structure).
	 */
	public static function applyControlledWithoutProof(\journal\OperationModel $mOperation, array $hashesUncovered = []): \journal\OperationModel {

		return self::applyWithoutProof(self::applyChargeDebit($mOperation), $hashesUncovered);

	}

	/**
	 * Les débits des comptes dont on contrôle les justificatifs (R-76) : la part non justifiée d'un compte
	 * se calcule sur ses débits (R-80).
	 */
	public static function applyChargeDebit(\journal\OperationModel $mOperation): \journal\OperationModel {

		return $mOperation
			->whereType(\journal\Operation::DEBIT)
			->where(new \Sql('SUBSTRING(m1.accountLabel, 1, 2)'), 'IN', ProofSetting::CONTROLLED_CLASSES)
			->whereAccountLabel('NOT LIKE', ProofSetting::UNCONTROLLED_CLASS.'%');

	}

	public static function isControlledAccount(string $accountLabel): bool {

		return (
			\account\AccountLabelLib::isFromClasses($accountLabel, ProofSetting::CONTROLLED_CLASSES) and
			\account\AccountLabelLib::isFromClass($accountLabel, ProofSetting::UNCONTROLLED_CLASS) === FALSE
		);

	}

	/**
	 * La part non justifiée d'un compte, en pourcentage de ses débits et arrondie comme elle s'affiche :
	 * le seuil se juge sur la part que l'on lit.
	 */
	public static function getShare(float $nonJustified, float $debit): float {

		if($debit <= 0.0) {
			return 0.0;
		}

		return round($nonJustified / $debit * 100, 1);

	}

	/**
	 * Un compte est signalé quand sa part non justifiée dépasse les deux seuils de la structure à la fois
	 * (R-68). Un seuil à 0 ne signale rien (`ProofSetting::ACCOUNT_SHARE`).
	 */
	public static function isAboveThreshold(\account\Configuration $eConfiguration, float $nonJustified, float $share): bool {

		return (
			$eConfiguration['proofAccountShare'] > 0 and
			$eConfiguration['proofAccountAmount'] > 0 and
			$share > $eConfiguration['proofAccountShare'] and
			$nonJustified > $eConfiguration['proofAccountAmount']
		);

	}

	/**
	 * Un groupe d'écritures se résume en une ligne : sa date, son libellé et son montant
	 * (`getGroupAmountSql()`).
	 */
	private static function getGroupSelection(): array {

		return [
			'hash',
			'date' => new \Sql('MIN(m1.date)'),
			'description' => new \Sql('MIN(m1.description)'),
			'amount' => new \Sql(self::getGroupAmountSql(), 'float'),
		];

	}

	/**
	 * Le montant d'un groupe est celui de ses débits, soit le TTC d'une pièce équilibrée dont chaque
	 * écriture est hors taxe, moins ses lignes de TVA due autoliquidée (4452), d'un sens ou de l'autre :
	 * la TVA qu'elles portent n'a pas été payée au fournisseur, et le groupe vaut alors le montant de la
	 * pièce, que la structure soit assujettie (445662 et 4452 se compensent) ou en franchise (la 4452
	 * compense la TVA ajoutée à la charge).
	 */
	public static function getGroupAmountSql(): string {

		$mOperation = \journal\Operation::model();

		return 'SUM(IF(m1.type = '.$mOperation->format(\journal\Operation::DEBIT).', m1.amount, 0)) - SUM(IF(m1.accountLabel LIKE '.$mOperation->format(\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS.'%').', m1.amount, 0))';

	}

	/**
	 * Les groupes d'écritures proposés au rattachement du justificatif, sans ceux qui le portent déjà,
	 * chacun noté, comme les opérations bancaires (`CashflowLib::getCandidates()`). La fenêtre de dates
	 * se pose sur la première date du groupe, après le regroupement : une borne sur les lignes en
	 * couperait certaines et fausserait son montant. Sans recherche, les groupes se lisent exercice par
	 * exercice (`SuggestionLib::getFinancialYearIdsByWindow()`). La recherche porte sur toutes les
	 * écritures du groupe, d'où la condition posée après le regroupement.
	 */
	public static function getCandidates(Proof $eProof, \Search $search, array $excluded = [], array $kept = []): \Collection {

		// Les lignes cochées que la fiche reprend au retour d'un élément ouvert d'ici (`ProofAttach.restore()`) : en tête,
		// avec ou sans recherche, si elles sont encore proposées
		if($kept !== []) {
			return self::getKept($eProof, $excluded, $kept)->appendCollection(self::getCandidates($eProof, $search, $excluded));
		}

		$amount = self::getGroupAmountSql();

		if($search->get('text') === '') {

			if(CandidateLib::isRatable($eProof) === FALSE) {
				return new \Collection();
			}

			[$start, $end] = SuggestionLib::getWindow($eProof);

			$cOperation = new \Collection();

			foreach(SuggestionLib::getFinancialYearIdsByWindow([$eProof]) as $financialYearId) {

				$mOperation = self::applyCandidate(new \journal\OperationModel(), $eProof, $excluded);

				$cOperation->appendCollection($mOperation
					->select(self::getSuggestionSelection() + ['untreated' => CandidateLib::getOperationDefaultSql()])
					->whereFinancialYear($financialYearId)
					->group(new \Sql('m1.hash'))
					->having('MIN(m1.date) BETWEEN '.$mOperation->format($start).' AND '.$mOperation->format($end))
					->sort(CandidateLib::getSortSql($eProof, $eProof['amount'], $amount, 'MIN(m1.date)', 'm1.hash'))
					->getCollection(index: 'hash'));

			}

			CandidateLib::fillOperations($cOperation);
			CandidateLib::fillConfidence($eProof, $cOperation, Suggestion::OPERATION);

			return CandidateLib::filterConfidence($cOperation);

		}

		$mOperation = self::applyCandidate(new \journal\OperationModel(), $eProof, $excluded)
			->select(self::getSuggestionSelection())
			->group(new \Sql('m1.hash'));

		$having = [
			'MAX(m1.description LIKE '.$mOperation->format('%'.$search->get('text').'%').') = 1',
		];

		$amountSearched = ProofLib::getAmountSearchSql($amount, $search);

		if($amountSearched !== NULL) {
			$having[] = $amountSearched;
		}

		if($search->get('date') !== NULL) {
			$having[] = 'MAX(m1.date LIKE '.$mOperation->format($search->get('date')).') = 1';
		}

		$cOperation = $mOperation
			->having(implode(' OR ', $having))
			->sort(CandidateLib::getSortSql($eProof, $eProof['amount'], $amount, 'MIN(m1.date)', 'm1.hash'))
			->getCollection(0, ProofSetting::CANDIDATES, index: 'hash');

		CandidateLib::fillOperations($cOperation);
		CandidateLib::fillConfidence($eProof, $cOperation, Suggestion::OPERATION);

		return $cOperation;

	}

	/**
	 * Les groupes d'écritures saisis à la main qu'une proposition peut viser (R-16d) : attachables, donc
	 * issus ni d'une opération bancaire ni d'une ligne de caisse, qui s'y justifient (G4-9), non
	 * justifiés (CL-07), et dont le montant est l'un de ceux-là. Un groupe tient dans un seul exercice,
	 * la borne par exercice n'en coupe donc aucune ligne.
	 *
	 * Une requête par exercice : sous un `IN` de plusieurs exercices, MySQL lit la table entière, toute
	 * l'histoire de la structure, là où chaque exercice seul passe par l'index.
	 */
	public static function getSuggestionCandidates(array $amounts, array $financialYearIds): \Collection {

		$cOperation = new \Collection();

		if($amounts === []) {
			return $cOperation;
		}

		foreach($financialYearIds as $financialYearId) {

			$mOperation = self::applyAttachable(new \journal\OperationModel());

			$amount = self::getGroupAmountSql();

			$cOperation->appendCollection($mOperation
				->select(self::getSuggestionSelection())
				->whereFinancialYear($financialYearId)
				->where(CandidateLib::getOperationDefaultSql())
				->group(new \Sql('m1.hash'))
				->having($amount.' IN ('.implode(', ', array_map(fn(float $value) => $mOperation->format($value), array_unique($amounts))).')')
				->getCollection(index: 'hash'));

		}

		return $cOperation;

	}

	/**
	 * Le résumé de ces groupes d'écritures proposés, avec leur sens, indexé par `hash`.
	 */
	public static function getSuggestedGroupsByHash(array $hashes): \Collection {

		if($hashes === []) {
			return new \Collection();
		}

		return \journal\Operation::model()
			->select(self::getSuggestionSelection())
			->whereHash('IN', $hashes)
			->group(new \Sql('m1.hash'))
			->getCollection(index: 'hash');

	}

	/**
	 * Le résumé d'un groupe, son sens et son tiers. Le sens est celui des lignes porteuses, hors comptes
	 * de tiers et de trésorerie, la charge ou le produit que le justificatif documente (comme dans
	 * `fillOperations()`) : -1 quand elles sont toutes au débit, un achat ou un avoir de vente, 1 quand
	 * elles sont toutes au crédit, une vente ou un avoir d'achat, NULL quand elles se mêlent, et le
	 * groupe n'est alors jamais proposé. Le tiers est celui que portent ses écritures quand elles n'en
	 * nomment qu'un, les lignes de trésorerie et de TVA n'en portant pas.
	 */
	private static function getSuggestionSelection(): array {

		$mOperation = \journal\Operation::model();

		$bearer = 'SUBSTRING(m1.accountLabel, 1, 1) NOT IN ('.$mOperation->format((string)\account\AccountSetting::THIRD_PARTY_GENERAL_CLASS).', '.$mOperation->format((string)\account\AccountSetting::FINANCIAL_GENERAL_CLASS).')';
		$debits = 'SUM('.$bearer.' AND m1.type = '.$mOperation->format(\journal\Operation::DEBIT).')';
		$credits = 'SUM('.$bearer.' AND m1.type = '.$mOperation->format(\journal\Operation::CREDIT).')';

		return self::getGroupSelection() + [
			'sign' => new \Sql('IF('.$debits.' > 0 AND '.$credits.' = 0, -1, IF('.$credits.' > 0 AND '.$debits.' = 0, 1, NULL))', 'int'),
			'thirdPartyId' => new \Sql('IF(COUNT(DISTINCT m1.thirdParty) = 1, MAX(m1.thirdParty), NULL)', 'int'),
			// L'exercice du groupe, dont le livre-journal porte l'adresse (`ProofUi::urlOperationGroup()`) : un groupe
			// s'écrit dans un seul exercice
			'financialYearId' => new \Sql('MIN(m1.financialYear)', 'int'),
		];

	}

	/**
	 * Parmi `$kept`, les groupes d'écritures encore proposés au justificatif, lus comme ceux d'une recherche. Ils
	 * restent dans la liste par défaut, qui ne cache pas une ligne cochée.
	 */
	private static function getKept(Proof $eProof, array $excluded, array $kept): \Collection {

		$cOperation = self::applyCandidate(new \journal\OperationModel(), $eProof, $excluded)
			->select(self::getSuggestionSelection())
			->whereHash('IN', $kept)
			->group(new \Sql('m1.hash'))
			->getCollection(index: 'hash');

		CandidateLib::fillOperations($cOperation);
		CandidateLib::fillConfidence($eProof, $cOperation, Suggestion::OPERATION);

		foreach($cOperation as $eOperation) {
			$eOperation['untreated'] = TRUE;
		}

		return $cOperation;

	}

	public static function applyCandidate(\journal\OperationModel $mOperation, Proof $eProof, array $excluded): \journal\OperationModel {

		return self::applyAttachable($mOperation)
			->where('NOT '.new OperationModel()->whereProof($eProof)->whereHash(new \Sql('m1.hash'))->existsSql())
			->whereHash('NOT IN', $excluded, if: ($excluded !== []));

	}

	/**
	 * Le résumé de chacun de ces groupes d'écritures, indexé par `hash`. Avec `$accounts`, chaque groupe
	 * porte aussi ses comptes, dans l'ordre de ses lignes, et leur nombre, que seule la fiche du justificatif
	 * affiche.
	 */
	public static function getGroupsByHash(array $hashes, bool $accounts = FALSE): \Collection {

		if($hashes === []) {
			return new \Collection();
		}

		$select = self::getGroupSelection();

		if($accounts) {
			$select['accounts'] = new \Sql('GROUP_CONCAT(DISTINCT m1.accountLabel ORDER BY m1.id SEPARATOR \',\')');
			$select['number'] = new \Sql('COUNT(*)', 'int');
		}

		$cOperation = \journal\Operation::model()
			->select($select)
			->whereHash('IN', $hashes)
			->group(new \Sql('m1.hash'))
			->getCollection(index: 'hash');

		if($accounts) {
			foreach($cOperation as $eOperation) {
				$eOperation['accounts'] = explode(',', $eOperation['accounts']);
			}
		}

		return $cOperation;

	}

	/**
	 * Le libellé de chaque pièce d'un groupe, par groupe puis par pièce. Un groupe de clôture constate
	 * plusieurs justificatifs, une ligne chacun, et chacun se rattache au groupe entier : c'est sa ligne
	 * qui le nomme, pas le groupe (G4-3).
	 */
	public static function getDescriptionsByDocument(array $hashes): array {

		if($hashes === []) {
			return [];
		}

		$cOperation = \journal\Operation::model()
			->select([
				'hash', 'document',
				'description' => new \Sql('MIN(m1.description)')
			])
			->whereHash('IN', $hashes)
			->whereDocument('!=', NULL)
			->group(['hash', 'document'])
			->getCollection();

		$descriptions = [];

		foreach($cOperation as $eOperation) {
			$descriptions[$eOperation['hash']][$eOperation['document']] = $eOperation['description'];
		}

		return $descriptions;

	}

	/**
	 * Les groupes d'écritures issus d'une opération bancaire, que détacher un de ses justificatifs
	 * prive aussi de leur étiquette (R-18).
	 */
	public static function getGroupsByCashflow(\bank\Cashflow $eCashflow): \Collection {

		$hashes = new \journal\OperationModel()
			->select('hash')
			->whereHash('!=', NULL)
			->whereId('IN', new \journal\OperationCashflowModel()->select('operation')->whereCashflow($eCashflow)->getSql())
			->getColumn('hash');

		return self::getGroupsByHash(array_values(array_unique($hashes)));

	}

	/**
	 * Le groupe d'écritures issu d'une ligne de caisse, au même titre.
	 */
	public static function getGroupsByCash(\cash\Cash $eCash): \Collection {

		$hash = \cash\CashLib::getById($eCash, ['accountingHash'])['accountingHash'];

		return self::getGroupsByHash($hash === NULL ? [] : [$hash]);

	}

	/**
	 * Pose sur les écritures d'une liste les justificatifs de leur groupe (R-18) : ceux du groupe
	 * lui-même, de ses opérations bancaires et de sa ligne de caisse, un justificatif atteint par
	 * plusieurs chemins n'y figurant qu'une fois. Seule la ligne qui porte l'étiquette les reçoit, les
	 * autres reçoivent des listes vides : parmi les lignes affichées du groupe, la première hors des
	 * classes 4 et 5, la charge ou le produit que le justificatif documente, à défaut la première. Une
	 * recherche ou une page qui coupe le groupe laisse ainsi l'étiquette sur une ligne visible.
	 * `$onEveryLine` les pose sur chaque ligne : l'onglet Dépenses d'une immobilisation montre chaque
	 * écriture pour elle-même, et deux lignes d'un même groupe y ont le même justificatif.
	 * Chaque ligne porteuse reçoit aussi les factures électroniques reçues de son groupe (`cInvoicing`),
	 * par la règle de `CashflowLib::getReceivedInvoicingSql()` et de `CashLib::getReceivedInvoicingSql()`,
	 * réécrite ici pour lire la facture que ces `EXISTS` ne rendent pas.
	 *
	 * Les groupes se relisent entiers : le livre des recettes en retire la ligne de banque, celle que
	 * `OperationCashflow` rattache à l'opération bancaire. Une ligne de caisse importée en compta puis
	 * rapprochée (`SuggestionLib::associateExisting()`) a passé ses justificatifs à l'opération
	 * bancaire, à laquelle son groupe n'est plus relié que par le rapprochement
	 * (`Reconciliation.accountingHash`).
	 *
	 * `cCashflowSource` et `cCashSource` portent les opérations bancaires et les lignes de caisse dont le
	 * groupe est issu, où il se justifie (G4-9). Une ligne de caisse rapprochée en est absente : ses
	 * justificatifs vivent sur l'opération bancaire. Douze requêtes pour toute la liste, chaque rattachement
	 * portant l'exercice de sa cible (`eFinancialYear`), qui dit pourquoi il ne se détache plus (R-23).
	 *
	 * `isBearer` désigne la ligne porteuse, celle qu'une page lit pour les gestes du groupe entier.
	 *
	 * `isJustified` se pose sur chaque écriture selon la règle d'`applyWithoutProof()` : changer l'un
	 * demande de changer l'autre. Un groupe qu'un justificatif ne couvre qu'en partie reste justifié,
	 * sa ligne porteuse dit ce qui est couvert (`coverage`, `CoverageLib::getCoverage()`).
	 */
	public static function fillOperations(\Collection $cOperation, bool $onEveryLine = FALSE): void {

		$hashes = [];
		$displayed = [];

		foreach($cOperation as $eOperation) {

			$displayed[$eOperation['id']] = TRUE;

			$eOperation['cProofOperation'] = new \Collection();
			$eOperation['cProofCashflow'] = new \Collection();
			$eOperation['cProofCash'] = new \Collection();
			$eOperation['eOperationMissing'] = new OperationMissing();
			$eOperation['eCashflowMissing'] = new \bank\Cashflow();
			$eOperation['eCashMissing'] = new \cash\Cash();
			$eOperation['eCashflowNotRequired'] = new \bank\Cashflow();
			$eOperation['eCashNotRequired'] = new \cash\Cash();
			$eOperation['cInvoicing'] = new \Collection();
			$eOperation['isMissingMarkable'] = FALSE;
			$eOperation['isJustified'] = FALSE;
			$eOperation['coverage'] = NULL;
			$eOperation['cCashflowSource'] = new \Collection();
			$eOperation['cCashSource'] = new \Collection();
			$eOperation['isAttachable'] = FALSE;
			$eOperation['isBearer'] = FALSE;

			if($eOperation['hash'] !== NULL) {
				$hashes[$eOperation['hash']] = $eOperation['hash'];
			}

		}

		if($hashes === []) {
			return;
		}

		$hashes = array_values($hashes);

		$cOperationGroup = \journal\Operation::model()
			->select(['id', 'hash', 'accountLabel', 'date', 'type', 'amount', 'isOpening', 'isNumbered' => self::getDocumentSql('m1.document')])
			->whereHash('IN', $hashes)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$operationIds = $cOperationGroup->getIds();

		$first = [];
		$bearers = [];
		$dates = [];
		$totals = [];
		// La règle de `getNumberedSql()`, lue sur le groupe entier et non sur les seules lignes affichées, puis
		// celle de `CashflowLib::getNumberedSql()`
		$hashesNumbered = [];
		$hashesOpening = [];

		foreach($cOperationGroup as $eOperationGroup) {

			$hash = $eOperationGroup['hash'];

			$dates[$hash] = min($dates[$hash] ?? $eOperationGroup['date'], $eOperationGroup['date']);

			if($eOperationGroup['isOpening']) {
				$hashesOpening[$hash] = TRUE;
			}

			$totals[$hash] ??= 0.0;

			// La règle de `getGroupAmountSql()`
			if($eOperationGroup['type'] === \journal\Operation::DEBIT) {
				$totals[$hash] += $eOperationGroup['amount'];
			}

			if(\account\AccountLabelLib::isFromClass($eOperationGroup['accountLabel'], \account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS)) {
				$totals[$hash] -= $eOperationGroup['amount'];
			}

			if($eOperationGroup['isNumbered']) {
				$hashesNumbered[$hash] = TRUE;
			}

			if(isset($displayed[$eOperationGroup['id']]) === FALSE) {
				continue;
			}

			$first[$hash] ??= $eOperationGroup['id'];

			if(\account\AccountLabelLib::isFromClasses($eOperationGroup['accountLabel'], [\account\AccountSetting::THIRD_PARTY_GENERAL_CLASS, \account\AccountSetting::FINANCIAL_GENERAL_CLASS]) === FALSE) {
				$bearers[$hash] ??= $eOperationGroup['id'];
			}

		}

		$bearers += $first;

		$cOperationCashflow = \journal\OperationCashflow::model()
			->select(['cashflow', 'operation' => ['hash']])
			->whereOperation('IN', $operationIds)
			->getCollection();

		$hashesByCashflow = [];

		// Les groupes issus d'une opération bancaire ou d'une ligne de caisse, sur les deux critères de `applyAttachable()`
		$hashesSourced = [];

		foreach($cOperationCashflow as $eOperationCashflow) {
			$hash = $eOperationCashflow['operation']['hash'];
			$hashesByCashflow[$eOperationCashflow['cashflow']['id']][$hash] = $hash;
			$hashesSourced[$hash] = TRUE;
		}

		$cReconciliation = \bank\Reconciliation::model()
			->select(['cashflow', 'accountingHash'])
			->whereSource(\bank\Reconciliation::CASH)
			->whereAccountingHash('IN', $hashes)
			->getCollection();

		$hashesReconciled = [];

		foreach($cReconciliation as $eReconciliation) {
			$hashesByCashflow[$eReconciliation['cashflow']['id']][$eReconciliation['accountingHash']] = $eReconciliation['accountingHash'];
			$hashesReconciled[$eReconciliation['accountingHash']] = TRUE;
		}

		$cCash = \cash\Cash::model()
			->select(['id', 'accountingHash', 'date', 'status', 'source', 'proofStatus', 'proofReason', 'proofReasonText', 'invoicing' => ['number', 'profile', 'direction', 'type']])
			->whereAccountingHash('IN', $hashes)
			->getCollection();

		$hashesByCash = [];
		$cashesSource = [];
		$missings = [];
		$notRequireds = [];
		// Les groupes qu'une marque « Justificatif perdu » justifie, sans valoir pièce (R-51)
		$hashesLost = [];

		foreach($cCash as $eCash) {

			$hashesByCash[$eCash['id']] = $eCash['accountingHash'];
			$hashesSourced[$eCash['accountingHash']] = TRUE;

			// Rapprochée, la ligne a passé ses justificatifs à l'opération bancaire (`CashLib::moveToCashflow()`)
			if(isset($hashesReconciled[$eCash['accountingHash']]) === FALSE) {
				$cashesSource[$eCash['accountingHash']][$eCash['id']] = $eCash;
			}

			if($eCash['proofStatus'] === \cash\Cash::MISSING) {
				$missings[$eCash['accountingHash']] = $eCash;
				if($eCash['proofReason'] === \cash\Cash::LOST) {
					$hashesLost[$eCash['accountingHash']] = TRUE;
				}
			} else if($eCash['proofStatus'] === \cash\Cash::NOT_REQUIRED) {
				$notRequireds[$eCash['accountingHash']] = $eCash;
			}

		}

		$cCashflowSource = $hashesByCashflow === [] ? new \Collection() : \bank\Cashflow::model()
			->select(['id', 'date', 'status', 'proofStatus', 'proofReason', 'proofReasonText'])
			->whereId('IN', array_keys($hashesByCashflow))
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$cashflowsSource = [];

		foreach($cCashflowSource as $eCashflow) {
			foreach($hashesByCashflow[$eCashflow['id']] as $hash) {

				$cashflowsSource[$hash][$eCashflow['id']] = $eCashflow;

				if($eCashflow['proofStatus'] === \bank\Cashflow::MISSING) {
					$missings[$hash] = $eCashflow;
					if($eCashflow['proofReason'] === \bank\Cashflow::LOST) {
						$hashesLost[$hash] = TRUE;
					}
				} else if($eCashflow['proofStatus'] === \bank\Cashflow::NOT_REQUIRED) {
					$notRequireds[$hash] = $eCashflow;
				}

			}
		}

		$cOperationMissing = OperationMissing::model()
			->select(OperationMissing::getSelection())
			->whereHash('IN', $hashes)
			->getCollection(index: 'hash');

		foreach($cOperationMissing as $eOperationMissing) {
			if($eOperationMissing['reason'] === OperationMissing::LOST) {
				$hashesLost[$eOperationMissing['hash']] = TRUE;
			}
		}

		$cInvoicing = \invoicing\Invoicing::model()
			->select(['id', 'number', 'profile', 'direction', 'type', 'accountingHash'])
			->whereAccountingHash('IN', $hashes)
			->getCollection();

		$hashesInvoicing = [];
		$invoicings = [];

		foreach($cInvoicing as $eInvoicing) {
			$hashesInvoicing[] = $eInvoicing['accountingHash'];
			$invoicings[$eInvoicing['accountingHash']][$eInvoicing['id']] = $eInvoicing;
		}

		foreach($cCash as $eCash) {

			if(
				$eCash['source'] === \cash\Cash::INVOICING and
				$eCash['invoicing']->notEmpty() and
				$eCash['invoicing']['direction'] === \invoicing\Invoicing::IN
			) {
				$hashesInvoicing[] = $eCash['accountingHash'];
				$invoicings[$eCash['accountingHash']][$eCash['invoicing']['id']] = $eCash['invoicing'];
			}

		}

		$cReconciliationInvoicing = $hashesByCashflow === [] ? new \Collection() : \bank\Reconciliation::model()
			->select(['cashflow', 'invoicing' => ['number', 'profile', 'direction', 'type']])
			->whereCashflow('IN', array_keys($hashesByCashflow))
			->whereSource(\bank\Reconciliation::INVOICING)
			->where(new \invoicing\InvoicingModel()
				->whereId(new \Sql('m1.invoicing'))
				->whereDirection(\invoicing\Invoicing::IN)
				->existsSql())
			->getCollection();

		foreach($cReconciliationInvoicing as $eReconciliation) {
			foreach($hashesByCashflow[$eReconciliation['cashflow']['id']] as $hash) {
				$hashesInvoicing[] = $hash;
				$invoicings[$hash][$eReconciliation['invoicing']['id']] = $eReconciliation['invoicing'];
			}
		}

		$cashflowsLettered = $hashesByCashflow === [] ? [] : \bank\Cashflow::model()
			->whereId('IN', array_keys($hashesByCashflow))
			->where(CashflowLib::getLetteredWithProofSql('m1.id', 's'))
			->getColumn('id');

		$hashesLettered = [];

		foreach($cashflowsLettered as $cashflowId) {
			array_push($hashesLettered, ...array_values($hashesByCashflow[$cashflowId]));
		}

		// La règle de `CashflowLib::getNumberedSql()` : l'opération bancaire dont un groupe est numéroté justifie tous les siens
		$cashflowsNumbered = $hashesByCashflow === [] ? [] : \bank\Cashflow::model()
			->whereId('IN', array_keys($hashesByCashflow))
			->where(CashflowLib::getNumberedSql('m1.id', 's'))
			->getColumn('id');

		foreach($cashflowsNumbered as $cashflowId) {
			foreach($hashesByCashflow[$cashflowId] as $hash) {
				$hashesNumbered[$hash] = TRUE;
			}
		}

		$cProofCashflow = $hashesByCashflow === [] ? new \Collection() : Cashflow::model()
			->select(Cashflow::getSelection())
			->whereCashflow('IN', array_keys($hashesByCashflow))
			->sort(['id' => SORT_ASC])
			->getCollection();

		$cProofCash = $hashesByCash === [] ? new \Collection() : Cash::model()
			->select(Cash::getSelection())
			->whereCash('IN', array_keys($hashesByCash))
			->sort(['id' => SORT_ASC])
			->getCollection();

		$cProofOperation = Operation::model()
			->select(Operation::getSelection())
			->whereHash('IN', $hashes)
			->sort(['id' => SORT_ASC])
			->getCollection();

		// Par groupe, chaque justificatif sous une seule clé : l'opération bancaire passe avant la ligne
		// de caisse et le groupe, dans l'ordre où la liste de la banque les montre.
		$links = [];

		foreach($cProofCashflow as $eProofCashflow) {

			$eProofCashflow['eFinancialYear'] = ProofLib::getFinancialYear($eProofCashflow['cashflow']['date']);

			foreach($hashesByCashflow[$eProofCashflow['cashflow']['id']] as $hash) {
				$links[$hash][$eProofCashflow['proof']['id']] ??= $eProofCashflow;
			}

		}

		foreach($cProofCash as $eProofCash) {

			$eProofCash['eFinancialYear'] = ProofLib::getFinancialYear($eProofCash['cash']['date']);

			$links[$hashesByCash[$eProofCash['cash']['id']]][$eProofCash['proof']['id']] ??= $eProofCash;

		}

		foreach($cProofOperation as $eProofOperation) {

			$eProofOperation['eFinancialYear'] = ProofLib::getFinancialYear($eProofOperation['date']);

			$links[$eProofOperation['hash']][$eProofOperation['proof']['id']] ??= $eProofOperation;

		}

		foreach($cOperation as $eOperation) {

			$hash = $eOperation['hash'];

			if($hash === NULL) {
				continue;
			}

			$eOperation['isJustified'] = (
				isset($links[$hash]) or
				isset($notRequireds[$hash]) or
				isset($hashesLost[$hash]) or
				isset($hashesNumbered[$hash]) or
				in_array($hash, $hashesInvoicing, TRUE) or
				in_array($hash, $hashesLettered, TRUE)
			);

			// Le geste s'offre sur chaque ligne du groupe, la marque se lit sur sa ligne porteuse
			$eOperation['isMissingMarkable'] = (
				OperationMissingLib::isWritten($hash) and
				isset($hashesSourced[$hash]) === FALSE and
				in_array($hash, $hashesInvoicing, TRUE) === FALSE and
				in_array($hash, $hashesLettered, TRUE) === FALSE and
				isset($hashesNumbered[$hash]) === FALSE and
				isset($links[$hash]) === FALSE and
				$cOperationMissing->offsetExists($hash) === FALSE and
				ProofLib::isClosedDate($dates[$hash]) === FALSE
			);

			$eOperation['cCashflowSource'] = new \Collection($cashflowsSource[$hash] ?? []);
			$eOperation['cCashSource'] = new \Collection($cashesSource[$hash] ?? []);
			$eOperation['isAttachable'] = (
				self::isAttachableByGroup($hash, isset($hashesOpening[$hash])) and
				isset($hashesSourced[$hash]) === FALSE
			);

			$eOperation['isBearer'] = ($bearers[$hash] === $eOperation['id']);

			if($onEveryLine === FALSE and $eOperation['isBearer'] === FALSE) {
				continue;
			}

			if($cOperationMissing->offsetExists($hash)) {
				$eOperation['eOperationMissing'] = $cOperationMissing[$hash];
			}

			if(isset($missings[$hash])) {
				$eOperation[($missings[$hash] instanceof \bank\Cashflow) ? 'eCashflowMissing' : 'eCashMissing'] = $missings[$hash];
			}

			if(isset($invoicings[$hash])) {
				$eOperation['cInvoicing'] = new \Collection($invoicings[$hash]);
			}

			if(isset($notRequireds[$hash])) {
				$eOperation[($notRequireds[$hash] instanceof \bank\Cashflow) ? 'eCashflowNotRequired' : 'eCashNotRequired'] = $notRequireds[$hash];
			}

			if(isset($links[$hash]) === FALSE) {
				continue;
			}

			// Un groupe justifié autrement que par ses justificatifs ne se juge pas sur leur couverture (G4-1)
			if(
				isset($notRequireds[$hash]) === FALSE and
				isset($hashesLost[$hash]) === FALSE and
				isset($hashesNumbered[$hash]) === FALSE and
				in_array($hash, $hashesInvoicing, TRUE) === FALSE and
				in_array($hash, $hashesLettered, TRUE) === FALSE
			) {
				$eOperation['coverage'] = CoverageLib::getCoverage(array_map(fn(Cashflow|Cash|Operation $eLink) => $eLink['proof'], array_values($links[$hash])), $totals[$hash]);
			}

			foreach($links[$eOperation['hash']] as $eLink) {

				$property = match($eLink::class) {
					Operation::class => 'cProofOperation',
					Cashflow::class => 'cProofCashflow',
					Cash::class => 'cProofCash',
				};

				$eOperation[$property]->append($eLink);

			}

		}

	}

	/**
	 * La date du groupe d'écritures d'un lien, lue avec le lien : l'exercice qui la porte dit si le lien
	 * se détache encore (R-23), sans une requête par lien à l'affichage. `MIN()` est la date que montre
	 * le résumé du groupe (`getGroupSelection()`), la règle juge donc la date affichée.
	 */
	public static function getDateSql(): \Sql {

		return new \journal\OperationModel()
			->select(['date' => new \Sql('MIN(s1.date)')])
			->whereHash(new \Sql('m1.hash'))
			->getSql();

	}

	public static function create(Operation $e): void {

		$e->expects(['proof', 'hash']);

		Operation::model()->beginTransaction();

			// Lu avant la trace de ce rattachement : un bulletin de paie ne se range qu'au premier (`ProofLib::filePayslip()`)
			$isFirstAttach = (\securing\LogLib::existsByProof($e['proof'], \securing\LogSetting::EVENT_PROOF_ATTACH) === FALSE);

			parent::create($e);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_ATTACH, $e);

			SuggestionLib::acceptLink(new Suggestion([
				'proof' => $e['proof'],
				'source' => Suggestion::OPERATION,
				'cashflow' => new \bank\Cashflow(),
				'cash' => new \cash\Cash(),
				'hash' => $e['hash'],
			]));

			SuggestionLib::deleteProposedByProof($e['proof']);
			SuggestionLib::deleteByHash($e['hash'], Suggestion::PROPOSED);

			OperationMissingLib::deleteByHash($e['hash']);

			WritingLib::updateMissingDocument($e['proof'], [$e['hash']]);
			WritingLib::updateMissingThirdParty($e['proof'], [$e['hash']]);

			if($isFirstAttach) {
				ProofLib::filePayslip($e['proof']);
			}

			MatchLib::push(\structure\Structure::getConnected());

		Operation::model()->commit();

	}

	/**
	 * `$deleteCopiedDocument` à FALSE quand le groupe part avec ses rattachements (`replaceHash()`) : ses
	 * écritures n'ont plus de pièce à rendre.
	 */
	public static function delete(Operation $e, bool $deleteCopiedDocument = TRUE): void {

		$e->expects(['id', 'proof', 'hash']);

		Operation::model()->beginTransaction();

			parent::delete($e);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_DETACH, $e);

			if($deleteCopiedDocument) {
				WritingLib::deleteCopiedDocument($e['proof'], [$e['hash']], Operation::model()->select('proof')->whereHash($e['hash'])->getColumn('proof'));
			}

			SuggestionLib::rejectLink(new Suggestion([
				'proof' => $e['proof'],
				'source' => Suggestion::OPERATION,
				'cashflow' => new \bank\Cashflow(),
				'cash' => new \cash\Cash(),
				'hash' => $e['hash'],
			]));

			SuggestionLib::matchProof($e['proof']);

		Operation::model()->commit();

	}

	/**
	 * Suit un groupe d'écritures recréé sous un autre hash. Un groupe supprimé (`$hashNew` à NULL)
	 * emporte ses rattachements, et le justificatif redevient libre.
	 */
	public static function replaceHash(string $hash, ?string $hashNew): void {

		if($hashNew === NULL) {

			$cProofOperation = Operation::model()
				->select(['id', 'proof' => Proof::getNameSelection(), 'hash'])
				->whereHash($hash)
				->getCollection();

			foreach($cProofOperation as $eProofOperation) {
				self::delete($eProofOperation, deleteCopiedDocument: FALSE);
			}

			return;

		}

		Operation::model()
			->whereHash($hash)
			->update(['hash' => $hashNew]);

	}

}
?>
