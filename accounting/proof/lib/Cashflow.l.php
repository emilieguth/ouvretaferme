<?php
namespace proof;

class CashflowLib extends CashflowCrud {

	/** Les propriétés d'un justificatif sur lesquelles se lit la commission qu'il porte (`readCommission()`). */
	const COMMISSION_PROPERTIES = ['thirdParty', 'amount', 'nature', 'invoicing'];

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['proof', 'cashflow'];
	}

	/**
	 * Les autres justificatifs de l'opération bancaire d'un rattachement : sans eux, le détacher la laisse de
	 * nouveau à justifier.
	 */
	public static function countOtherProofs(Cashflow $eProofCashflow): int {

		return Cashflow::model()
			->whereCashflow($eProofCashflow['cashflow'])
			->whereId('!=', $eProofCashflow)
			->count();

	}

	/**
	 * L'opération bancaire d'un rattachement reste justifiée après le détachement, au sens de `getJustifiedSql()` lu
	 * sans ce que le détachement retire : un autre justificatif, ce qui vaut pièce sans justificatif rattaché
	 * (`getProofOtherwiseSql()`), une marque, ou un numéro de pièce que le détachement n'efface pas
	 * (`WritingLib::deleteCopiedDocument()`).
	 */
	public static function remainsJustified(Cashflow $eProofCashflow): bool {

		$hashes = OperationLib::getGroupsByCashflow($eProofCashflow['cashflow'])->getKeys();

		$justified = new \Sql('('.self::getProofOtherwiseSql('m1.id', 's').' OR '.self::getMarkSql('m1.id', 's').')', 'bool');

		return (
			self::countOtherProofs($eProofCashflow) > 0 or
			\bank\Cashflow::model()->whereId($eProofCashflow['cashflow'])->where($justified)->exists() or
			OperationLib::isNumbered($hashes, WritingLib::getCopiedDocuments($eProofCashflow['proof'], $hashes))
		);

	}

	/**
	 * Les écritures qui garderont le numéro du justificatif après le détachement : celles qui le portent et que
	 * `WritingLib::getCopiedDocuments()` écarte, n'étant plus modifiables. Le détachement passe quand même (décidé
	 * le 2026-11-19), et le panneau les nomme avant le geste.
	 */
	public static function getDocumentKept(Cashflow $eProofCashflow, array $hashes): \Collection {

		if($hashes === []) {
			return new \Collection();
		}

		$document = Proof::model()
			->select('number')
			->whereId($eProofCashflow['proof'])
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
			->find(fn(\journal\Operation $eOperation) => $eOperation->acceptWrite() === FALSE);

	}

	public static function exists(Proof $eProof, \bank\Cashflow $eCashflow): bool {

		return Cashflow::model()
			->whereProof($eProof)
			->whereCashflow($eCashflow)
			->exists();

	}

	/**
	 * Les opérations bancaires auxquelles un justificatif peut se rattacher : toutes, sauf celles
	 * supprimées. Dite en SQL pour la liste des candidats et pour `build()`, qui refuse alors une
	 * opération que la liste n'a pas pu proposer, et en PHP par `Cashflow::acceptProof()`, qui
	 * éteint l'entrée de la roue sans requête. Les deux formes rendent le même verdict, éprouvé par
	 * `ProofTest::testAttachableTwins()`.
	 */
	public static function applyAttachable(\bank\CashflowModel $mCashflow): \bank\CashflowModel {

		return $mCashflow->whereStatus('!=', \bank\Cashflow::DELETED);

	}

	public static function isAttachable(\bank\Cashflow $eCashflow): bool {

		return self::applyAttachable(new \bank\CashflowModel())
			->whereId($eCashflow)
			->exists();

	}

	/**
	 * Une opération bancaire justifiée : elle porte un justificatif, elle est marquée « sans justificatif
	 * requis » ou « justificatif perdu » (R-51), elle est rapprochée d'une facture électronique reçue
	 * (R-106), son écriture est lettrée avec un achat justifié (L3-15), ou l'une de ses écritures porte
	 * un numéro de pièce (`getNumberedSql()`). Les marques d'attente, pas reçu ou autre motif, ne
	 * justifient pas (R-83). `$cashflow` nomme la colonne qui porte l'opération dans la requête qui
	 * cite, `$alias` le préfixe libre à ce niveau.
	 */
	public static function getJustifiedSql(string $cashflow, string $alias): \Sql {
		return new \Sql('('.self::getProofSql($cashflow, $alias).' OR '.self::getMarkSql($cashflow, $alias).' OR '.self::getNumberedSql($cashflow, $alias).')', 'bool');
	}

	/**
	 * Vrai quand l'un des groupes d'écritures de l'opération bancaire porte un numéro de pièce : elle se
	 * juge comme ses écritures, dans la liste à justifier comme dans la balance (décidé le 2026-11-13).
	 * Le numéro ne vaut pas pièce pour l'expert-comptable, d'où son absence de `getProofSql()`.
	 *
	 * La liste se cite sans corrélation, et MySQL la lit une fois pour toute la requête. Corrélée, elle
	 * relit par `hash` le groupe entier de chaque lien de l'opération bancaire, et
	 * `OperationLib::getGroupSql()` la rejoue pour chaque lien de chaque ligne du groupe jugé : un groupe
	 * de 73 lignes et 1 045 liens vers 19 opérations bancaires coûtait 4,2 millions de relectures et
	 * de 164 à 192 s au point de clôture, contre 0,4 s ainsi.
	 *
	 * L'indice `SUBQUERY(MATERIALIZATION)` est ce qui la garde non corrélée : sans lui, MySQL choisit au
	 * coût entre la lire une fois et la réécrire en `EXISTS` corrélé, et ce choix suit des statistiques
	 * qui changent avec les tables. MySQL ne lit un indice qu'aussitôt après `SELECT`, d'où sa place en
	 * tête de la sélection, que l'ORM écrit à cet endroit.
	 */
	public static function getNumberedSql(string $cashflow, string $alias): \Sql {

		$mOperationCashflow = new \journal\OperationCashflowModel()
			->select(['cashflow' => new \Sql('/*+ SUBQUERY(MATERIALIZATION) */ cashflow')])
			->whereHash('IN', OperationLib::getNumberedHashesSql());

		return new \Sql('('.$mOperationCashflow->field($cashflow).' IN '.$mOperationCashflow->getSql($alias).')', 'bool');

	}

	/**
	 * Vrai quand l'opération bancaire porte un justificatif, une facture électronique reçue, ou solde
	 * par lettrage un achat justifié. Ce qui en sort vaut pièce, la marque de `getMarkSql()` non.
	 */
	public static function getProofSql(string $cashflow, string $alias): \Sql {
		return new \Sql('('.new CashflowModel()->whereCashflow(new \Sql($cashflow))->existsSql($alias).' OR '.self::getProofOtherwiseSql($cashflow, $alias).')', 'bool');
	}

	/**
	 * Ce qui vaut pièce pour l'opération bancaire sans justificatif rattaché : une facture électronique reçue, ou le
	 * lettrage avec un achat justifié. Une liste unique pour `getProofSql()`, `getJustifiedOtherwiseSql()` et
	 * `remainsJustified()`, qui ne peuvent pas diverger sur ce qui justifie.
	 */
	public static function getProofOtherwiseSql(string $cashflow, string $alias): \Sql {
		return new \Sql('('.self::getReceivedInvoicingSql($cashflow, $alias).' OR '.self::getLetteredWithProofSql($cashflow, $alias).')', 'bool');
	}

	/**
	 * Vrai quand l'opération bancaire est justifiée sans justificatif : marquée (`getMarkSql()`), rapprochée d'une facture électronique reçue, lettrée avec un achat justifié, ou numérotée.
	 */
	public static function getJustifiedOtherwiseSql(string $cashflow, string $alias): \Sql {
		return new \Sql('('.self::getMarkSql($cashflow, $alias).' OR '.self::getProofOtherwiseSql($cashflow, $alias).' OR '.self::getNumberedSql($cashflow, $alias).')', 'bool');
	}

	/**
	 * Vrai quand l'opération bancaire est marquée « Sans justificatif requis » ou « Justificatif perdu ».
	 * Elle ne demande plus rien, ni à la liste à justifier ni à la clôture (R-123, R-51), sans valoir
	 * pièce. Les marques d'attente, pas reçu ou autre motif, ne valent pas justificatif : l'écriture reste comptée parmi celles que la clôture signale.
	 */
	public static function getMarkSql(string $cashflow, string $alias): \Sql {

		$mCashflowNotRequired = new \bank\CashflowModel()
			->whereId(new \Sql($cashflow))
			->whereProofStatus(\bank\Cashflow::NOT_REQUIRED);

		$mCashflowLost = new \bank\CashflowModel()
			->whereId(new \Sql($cashflow))
			->whereProofStatus(\bank\Cashflow::MISSING)
			->whereProofReason(\bank\Cashflow::LOST);

		return new \Sql('('.$mCashflowNotRequired->existsSql($alias).' OR '.$mCashflowLost->existsSql($alias).')', 'bool');

	}

	/**
	 * Une opération bancaire dont l'écriture solde par un lettrage complet une écriture qui porte son
	 * justificatif (L3-15) : le paiement d'un achat passé à l'engagement a pour pièce la facture de
	 * l'achat. La lettre n'est unique que dans son exercice, d'où la corrélation sur les deux colonnes
	 * de l'index `(financialYear, lettering)`, et une lettre partielle ne solde rien (`letteredAt`).
	 *
	 * Seul un exercice tenu à l'engagement compte, la porte se lisant ici par exercice et non sur
	 * l'exercice connecté : l'import d'un FEC pose aussi des lettres en trésorerie, et la requête
	 * couvre tous les exercices ouverts. Les préfixes `$alias` suivi de `g`, `l`, `f`, `c` et `p` sont
	 * libres puisque `$alias` l'est.
	 *
	 * La liste des opérations lettrées se cite sans corrélation, pour la raison d'`applyJustifiable()` :
	 * aucun index ne porte `OperationCashflow.cashflow` seul.
	 */
	public static function getLetteredWithProofSql(string $cashflow, string $alias): \Sql {

		if(\structure\Structure::getConnected()->acceptAccrual() === FALSE) {
			return new \Sql('FALSE', 'bool');
		}

		$mOperationProof = new OperationModel()
			->whereHash(new \Sql($alias.'c1.hash'));

		$mOperationCounterpart = new \journal\OperationModel()
			->whereFinancialYear(new \Sql($alias.'l1.financialYear'))
			->whereLettering(new \Sql($alias.'l1.lettering'))
			->whereLetteredAt('!=', NULL)
			->whereId('!=', new \Sql($alias.'l1.id'))
			->where($mOperationProof->existsSql($alias.'p'));

		$mFinancialYearAccrual = new \financialYear\FinancialYearModel()
			->whereId(new \Sql($alias.'l1.financialYear'))
			->whereAccountingType(\financialYear\FinancialYear::ACCRUAL);

		$mOperationLettered = new \journal\OperationModel()
			->whereHash(new \Sql($alias.'g1.hash'))
			->whereLettering('!=', NULL)
			->whereLetteredAt('!=', NULL)
			->where($mFinancialYearAccrual->existsSql($alias.'f'))
			->where($mOperationCounterpart->existsSql($alias.'c'));

		$mOperationGroup = new \journal\OperationModel()
			->whereId(new \Sql($alias.'1.operation'))
			->where($mOperationLettered->existsSql($alias.'l'));

		$mOperationCashflow = new \journal\OperationCashflowModel()
			->select('cashflow')
			->where($mOperationGroup->existsSql($alias.'g'));

		return new \Sql('('.$cashflow.' IN '.$mOperationCashflow->getSql($alias).')', 'bool');

	}

	/**
	 * Une opération bancaire rapprochée d'une facture électronique reçue, qui la justifie quel que soit le
	 * chemin qui relie la facture aux écritures (R-106). Le second niveau prend le préfixe `$alias` suivi
	 * de `i`, libre puisque `$alias` l'est.
	 */
	public static function getReceivedInvoicingSql(string $cashflow, string $alias): \Sql {

		return new \bank\ReconciliationModel()
			->whereCashflow(new \Sql($cashflow))
			->whereSource(\bank\Reconciliation::INVOICING)
			->where(new \invoicing\InvoicingModel()
				->whereId(new \Sql($alias.'1.invoicing'))
				->whereDirection(\invoicing\Invoicing::IN)
				->existsSql($alias.'i'))
			->existsSql($alias);

	}

	/**
	 * Les opérations à justifier (R-67) : celles de `applyJustifiable()` qui ne sont pas justifiées au
	 * sens de `getJustifiedSql()`. Une marque d'attente, pas reçu ou autre motif, laisse l'opération à
	 * justifier (R-83, R-60), « Justificatif perdu » l'en sort comme à la clôture (R-51).
	 */
	public static function applyToJustify(\bank\CashflowModel $mCashflow): \bank\CashflowModel {

		return self::applyJustifiable($mCashflow)
			->where('NOT '.self::getJustifiedSql('m1.id', 's'));

	}

	/**
	 * Les opérations justifiées, complément exact d'`applyToJustify()` sur la même population (R-60).
	 */
	public static function applyJustified(\bank\CashflowModel $mCashflow): \bank\CashflowModel {

		return self::applyJustifiable($mCashflow)
			->where(self::getJustifiedSql('m1.id', 's'));

	}

	/**
	 * Les opérations qui appellent un justificatif : les débits non supprimés, datés dans un exercice
	 * ouvert (R-83). Une pièce manquante d'un exercice clos ne se rattache plus à rien qui se corrige,
	 * et une opération hors de tout exercice n'a pas d'écriture à justifier. Une opération dont
	 * l'écriture ne touche, ligne de banque mise à part, que le 401, le 404, le 455, le 108 ou le 58
	 * n'appelle pas de pièce (R-86) : le paiement d'une dette a pour pièce la facture passée à
	 * l'engagement, que la balance contrôle sur sa charge, et pour le 404 sur un compte 2 qu'elle ne
	 * contrôle pas. Une opération sans écriture en appelle une.
	 *
	 * `OperationCashflow` se lit ici par `cashflow`, qu'aucun index ne porte seul : ses deux listes sont
	 * citées sans corrélation, que MySQL lit une fois pour toute la requête. Un `EXISTS` corrélé la
	 * parcourrait entière pour chaque opération (600 ms sur la structure 7 contre 10).
	 *
	 * `bankCashflow`, elle, se lit en entier, pour les deux recherches qui en partent : la population ne
	 * se borne que par un sens de mouvement, une colonne à deux valeurs, et par des dates, qui
	 * ne portent pas d'index.
	 */
	private static function applyJustifiable(\bank\CashflowModel $mCashflow): \bank\CashflowModel {

		$classesWithoutProof = [
			\account\AccountSetting::BANK_ACCOUNT_CLASS,
			...\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASSES,
			\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS,
			(string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS,
			(string)\account\AccountSetting::FINANCIAL_INTERNAL_TRANSFER_CLASS,
		];

		$mOperationProof = new \journal\OperationModel()
			->whereId(new \Sql('s1.operation'));

		foreach($classesWithoutProof as $class) {
			$mOperationProof->whereAccountLabel('NOT LIKE', $class.'%');
		}

		$mOperationCashflow = new \journal\OperationCashflowModel()
			->select('cashflow');

		$mOperationCashflowProof = new \journal\OperationCashflowModel()
			->select('cashflow')
			->where($mOperationProof->existsSql('t'));

		$mFinancialYearOpen = new \financialYear\FinancialYearModel()
			->whereStatus(\financialYear\FinancialYear::OPEN)
			->where('m1.date BETWEEN f1.startDate AND f1.endDate');

		return $mCashflow
			->whereStatus('!=', \bank\Cashflow::DELETED)
			->where($mFinancialYearOpen->existsSql('f'))
			->whereType(\bank\Cashflow::DEBIT)
			->where('m1.id NOT IN '.$mOperationCashflow->getSql().' OR m1.id IN '.$mOperationCashflowProof->getSql());

	}

	/**
	 * Les opérations bancaires proposées au rattachement du justificatif, sans celles qui le portent
	 * déjà, chacune notée. Sans recherche, celles de sa fenêtre de dates qui passent le seuil, la plus
	 * sûre en tête et sans coupe, `untreated` disant celles qui restent à traiter
	 * (`CandidateLib::filterUntreated()`). La recherche porte sur tout, sans seuil.
	 */
	public static function getCandidates(Proof $eProof, \Search $search, array $excluded = [], array $kept = []): \Collection {

		// Les lignes cochées que la fiche reprend au retour d'un élément ouvert d'ici (`ProofAttach.restore()`) : en tête,
		// avec ou sans recherche, si elles sont encore proposées
		if($kept !== []) {
			return self::getKept($eProof, $excluded, $kept)->appendCollection(self::getCandidates($eProof, $search, $excluded));
		}

		$sign = CandidateLib::getSign($eProof);

		$mCashflow = self::applyCandidate(new \bank\CashflowModel(), $eProof, $excluded)
			->select(['id', 'date', 'amount', 'memo', 'name', 'type', 'status', 'proofStatus', 'proofReason', 'suggestedThirdParty', 'suggestedMethod' => ['fqn']]);

		if($search->get('text') === '') {

			if(CandidateLib::isRatable($eProof) === FALSE) {
				return new \Collection();
			}

			[$start, $end] = SuggestionLib::getCashflowWindow($eProof);

			// La fenêtre ne filtre que la date, qu'aucun index ne porte seule : la table se lit en entier,
			// et c'est celle d'une seule structure
			$cCashflow = $mCashflow
				->select(['untreated' => CandidateLib::getCashflowDefaultSql($sign)])
				->whereDate('BETWEEN', new \Sql($mCashflow->format($start).' AND '.$mCashflow->format($end)))
				->sort(CandidateLib::getSortSql($eProof, $eProof->getAmountCompared(), 'm1.amount', 'm1.date', 'm1.id'))
				->getCollection(index: 'id');

			CandidateLib::fillCashflows($cCashflow, $sign);

			// La fenêtre du tiers ne vaut que pour une ligne à son montant exact, que seul le reste dit
			$cCashflow = $cCashflow->find(fn(\bank\Cashflow $eCashflow) => SuggestionLib::isInCashflowWindow($eProof, $eCashflow));
			CandidateLib::fillConfidence($eProof, $cCashflow, Suggestion::CASHFLOW);

			return CandidateLib::filterConfidence($cCashflow);

		}

		$wheres = [
			fn() => $this->whereMemo('LIKE', '%'.$search->get('text').'%'),
			fn() => $this->whereName('LIKE', '%'.$search->get('text').'%'),
		];

		$amount = ProofLib::getAmountSearchSql('m1.amount', $search);

		if($amount !== NULL) {
			$wheres[] = fn() => $this->where($amount);
		}

		if($search->get('date') !== NULL) {
			$wheres[] = fn() => $this->whereDate('LIKE', $search->get('date'));
		}

		$mCashflow->or(...$wheres);

		$cCashflow = $mCashflow
			->sort(CandidateLib::getSortSql($eProof, $eProof->getAmountCompared(), 'm1.amount', 'm1.date', 'm1.id'))
			->getCollection(0, ProofSetting::CANDIDATES, index: 'id');

		CandidateLib::fillCashflows($cCashflow, $sign);
		CandidateLib::fillConfidence($eProof, $cCashflow, Suggestion::CASHFLOW);

		return $cCashflow;

	}

	/**
	 * Parmi `$kept`, les opérations bancaires encore proposées au justificatif, lues comme celles d'une recherche. Elles
	 * restent dans la liste par défaut, qui ne cache pas une ligne cochée.
	 */
	private static function getKept(Proof $eProof, array $excluded, array $kept): \Collection {

		$cCashflow = self::applyCandidate(new \bank\CashflowModel(), $eProof, $excluded)
			->select(['id', 'date', 'amount', 'memo', 'name', 'type', 'status', 'proofStatus', 'proofReason', 'suggestedThirdParty', 'suggestedMethod' => ['fqn']])
			->whereId('IN', $kept)
			->getCollection(index: 'id');

		CandidateLib::fillCashflows($cCashflow, CandidateLib::getSign($eProof));
		CandidateLib::fillConfidence($eProof, $cCashflow, Suggestion::CASHFLOW);

		foreach($cCashflow as $eCashflow) {
			$eCashflow['untreated'] = TRUE;
		}

		return $cCashflow;

	}

	public static function applyCandidate(\bank\CashflowModel $mCashflow, Proof $eProof, array $excluded): \bank\CashflowModel {

		return self::applyAttachable($mCashflow)
			->where('NOT '.new CashflowModel()->whereProof($eProof)->whereCashflow(new \Sql('m1.id'))->existsSql())
			->whereId('NOT IN', $excluded, if: ($excluded !== []));

	}

	/**
	 * Les rattachements de cette opération bancaire, montrés cochés en tête du panneau ouvert depuis elle :
	 * décocher l'un d'eux le détache (décidé le 2026-10-05).
	 */
	public static function getByCashflow(\bank\Cashflow $eCashflow): \Collection {

		return Cashflow::model()
			->select(Cashflow::getSelection())
			->whereCashflow($eCashflow)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Pose sur chaque opération bancaire d'une liste ses rattachements (`cProofCashflow`), en une
	 * requête pour toute la liste : ses étiquettes se lisent sans requête par ligne. Chaque
	 * rattachement porte l'exercice de l'opération (`eFinancialYear`), qui dit pourquoi il ne se
	 * détache plus (R-23).
	 */
	public static function fillCashflows(\Collection $cCashflow): void {

		if($cCashflow->empty()) {
			return;
		}

		$ccProofCashflow = Cashflow::model()
			->select(Cashflow::getSelection())
			->whereCashflow('IN', $cCashflow->getIds())
			->sort(['id' => SORT_ASC])
			->getCollection(index: ['cashflow', 'id']);

		foreach($ccProofCashflow as $cProofCashflow) {
			foreach($cProofCashflow as $eProofCashflow) {
				$eProofCashflow['eFinancialYear'] = ProofLib::getFinancialYear($eProofCashflow['cashflow']['date']);
			}
		}

		$cOperationCashflow = \journal\OperationCashflow::model()
			->select(['cashflow', 'hash'])
			->whereCashflow('IN', $cCashflow->getIds())
			->whereHash('!=', NULL)
			->getCollection();

		$hashesByCashflow = array_fill_keys($cCashflow->getIds(), []);

		foreach($cOperationCashflow as $eOperationCashflow) {
			$hashesByCashflow[$eOperationCashflow['cashflow']['id']][] = $eOperationCashflow['hash'];
		}

		$hashes = array_values(array_unique(array_merge(...array_values($hashesByCashflow))));

		$cProofOperationLettered = self::getLetteredWithProof($hashesByCashflow, $hashes);

		foreach($cCashflow as $eCashflow) {

			$eCashflow['cProofCashflow'] = $ccProofCashflow->offsetExists($eCashflow['id']) ? $ccProofCashflow[$eCashflow['id']] : new \Collection();
			$eCashflow['cProofOperationLettered'] = $cProofOperationLettered[$eCashflow['id']] ?? new \Collection();

		}

	}

	/**
	 * Par opération bancaire, les rattachements des achats que son écriture solde par un lettrage
	 * complet (L3-15) : ce sont eux qui la justifient, et la liste les montre à sa place (planche 10, f3).
	 *
	 * @param array<int, string[]> $hashesByCashflow
	 * @return array<int, \Collection>
	 */
	private static function getLetteredWithProof(array $hashesByCashflow, array $hashes): array {

		$ccProofOperation = self::getLetteredWithProofByHash($hashes);

		$links = [];

		foreach($hashesByCashflow as $cashflowId => $hashesCashflow) {

			$cProofOperation = new \Collection();

			foreach($hashesCashflow as $hash) {
				foreach($ccProofOperation[$hash] ?? [] as $eProofOperation) {
					if($cProofOperation->offsetExists($eProofOperation['proof']['id']) === FALSE) {
						$cProofOperation[$eProofOperation['proof']['id']] = $eProofOperation;
					}
				}
			}

			if($cProofOperation->notEmpty()) {
				$links[$cashflowId] = $cProofOperation;
			}

		}

		return $links;

	}

	/**
	 * Par groupe d'écritures, les rattachements des achats qu'il solde par un lettrage complet, sur la
	 * règle de `getLetteredWithProofSql()` (L3-15). Trois requêtes pour tous les groupes, la lettre se
	 * suivant par la paire `(financialYear, lettering)`, seule unique.
	 *
	 * @return array<string, \Collection>
	 */
	public static function getLetteredWithProofByHash(array $hashes): array {

		if($hashes === [] or \structure\Structure::getConnected()->acceptAccrual() === FALSE) {
			return [];
		}

		$cOperationLettered = self::applyLetteredAccrual(new \journal\OperationModel(), $hashes, 'm')
			->select(['hash', 'financialYear', 'lettering'])
			->getCollection();

		if($cOperationLettered->empty()) {
			return [];
		}

		$cOperationCounterpart = \journal\Operation::model()
			->select(['hash', 'financialYear', 'lettering'])
			->where(new \Sql('(m1.financialYear, m1.lettering)'), 'IN', self::applyLetteredAccrual(new \journal\OperationModel(), $hashes, 's')->select(['financialYear', 'lettering'])->getSql())
			->whereLetteredAt('!=', NULL)
			->whereHash('NOT IN', $hashes)
			->getCollection();

		$hashesByLettering = [];

		foreach($cOperationCounterpart as $eOperation) {
			$hashesByLettering[$eOperation['financialYear']['id'].'-'.$eOperation['lettering']][$eOperation['hash']] = TRUE;
		}

		$ccProofOperation = $hashesByLettering === [] ? new \Collection() : Operation::model()
			->select(Operation::getSelection())
			->whereHash('IN', $cOperationCounterpart->getColumn('hash'))
			->sort(['id' => SORT_ASC])
			->getCollection(index: ['hash', 'id']);

		$links = [];

		foreach($cOperationLettered as $eOperation) {

			$lettering = $eOperation['financialYear']['id'].'-'.$eOperation['lettering'];

			foreach(array_keys($hashesByLettering[$lettering] ?? []) as $hashCounterpart) {

				if($ccProofOperation->offsetExists($hashCounterpart) === FALSE) {
					continue;
				}

				$links[$eOperation['hash']] ??= new \Collection();

				foreach($ccProofOperation[$hashCounterpart] as $eProofOperation) {
					$links[$eOperation['hash']][$eProofOperation['id']] = $eProofOperation;
				}

			}

		}

		return $links;

	}

	/** Les écritures de ces groupes lettrées en entier dans un exercice à l'engagement, `$alias` étant le préfixe de la requête. */
	private static function applyLetteredAccrual(\journal\OperationModel $mOperation, array $hashes, string $alias): \journal\OperationModel {

		return $mOperation
			->whereHash('IN', $hashes)
			->whereLettering('!=', NULL)
			->whereLetteredAt('!=', NULL)
			->where(new \financialYear\FinancialYearModel()
				->whereId(new \Sql($alias.'1.financialYear'))
				->whereAccountingType(\financialYear\FinancialYear::ACCRUAL)
				->existsSql($alias.'f'));

	}

	/**
	 * Les justificatifs proposés au rattachement de cette ligne, depuis elle (CL-16). Sans recherche,
	 * seules les suggestions de la lecture se proposent d'office (PA-1), et, sur un virement rapproché
	 * d'une vente, les justificatifs d'achat du client qui peuvent porter sa commission.
	 */
	public static function getProofs(\bank\Cashflow $eCashflow, \Search $search, array $excluded = [], bool $expanded = FALSE): \Collection {

		if($search->get('text') === '') {
			return self::getCommissionCandidates($eCashflow)->find(fn(Proof $eProof) => in_array($eProof['id'], $excluded) === FALSE);
		}

		$sign = CandidateLib::getCashflowSign($eCashflow);
		$default = $expanded ? NULL : CandidateLib::getProofDefaultSql($sign);

		$cProof = ProofLib::getAttachable(self::getLinkedSql($eCashflow), $search, $excluded, $default, CandidateLib::getProofSortSql($eCashflow['amount'], $eCashflow['date']));

		CandidateLib::fillProofs($cProof, $sign);

		return $cProof;

	}

	public static function getLinkedSql(\bank\Cashflow $eCashflow): \Sql {

		return new CashflowModel()
			->whereCashflow($eCashflow)
			->whereProof(new \Sql('m1.id'))
			->existsSql();

	}

	/**
	 * Un partenaire qui vend pour la structure peut lui virer le prix de la vente moins sa commission,
	 * et lui remettre la facture de cette commission. Rattachée à l'opération créditrice rapprochée de
	 * la vente, cette facture dit pourquoi le virement est plus petit que la vente : le règlement solde
	 * la vente, et la commission s'écrit en charge contre la banque (`FecLib::appendCommissionLines()`).
	 *
	 * Pose sur chaque opération `eProofCommission`, le justificatif qui porte la commission, ou un
	 * justificatif vide. Rapprochée d'une seule vente ou facture, l'opération le reçoit s'il est du tiers
	 * de son client et si le règlement la compte déjà : son montant fait le rapproché plus la commission,
	 * au seuil de la structure près. Un justificatif changé par une autre voie que le rattachement laisse
	 * ainsi l'écart réel se voir, au lieu d'une banque fausse à l'export. Sans rapprochement, elle reçoit le justificatif retenu sans comparaison de tiers :
	 * le document ne se connaît qu'au rapprochement, qui compare (`Reconciliation::others`, étape
	 * `commissionThirdParty`). Plusieurs rapprochements, ou un autre document : aucun.
	 */
	public static function fillCommission(\Collection $cCashflow): void {

		$commissions = self::readCommission($cCashflow);

		foreach($cCashflow as $eCashflow) {

			$commission = $commissions[$eCashflow['id']] ?? NULL;

			$eCashflow['eProofCommission'] = ($commission !== NULL and ($commission['eReconciliation']->empty() or ($commission['isThirdParty'] and $commission['isCoherent']))) ?
				$commission['eProof'] :
				new Proof();

		}

	}

	/**
	 * Les justificatifs d'achat d'un tiers que l'opération créditrice, rapprochée d'une seule vente ou
	 * facture, se voit proposer sans recherche : ce sont ceux qui peuvent porter la commission de ce
	 * tiers, le seul justificatif d'achat rattaché étant celui que lit `fillCommission()`. Ils sont datés
	 * dans la fenêtre où le rapprochement cherche les ventes, six mois de part et d'autre de l'opération.
	 */
	public static function getCommissionCandidates(\bank\Cashflow $eCashflow): \Collection {

		$eCashflow->expects(['date', 'amount', 'cReconciliation']);

		if(
			$eCashflow['amount'] <= 0.0 or
			$eCashflow['cReconciliation']->count() !== 1 or
			self::readCommission(new \Collection([$eCashflow])) !== []
		) {
			return new \Collection();
		}

		$eReconciliation = $eCashflow['cReconciliation']->first();

		if(in_array($eReconciliation['source'], [\bank\Reconciliation::SALE, \bank\Reconciliation::INVOICE], TRUE) === FALSE) {
			return new \Collection();
		}

		$eThirdParty = self::getCustomerThirdParty(self::getAccountingCustomer($eReconciliation[$eReconciliation['source']]));

		if($eThirdParty->empty()) {
			return new \Collection();
		}

		[$from, $to] = \bank\ReconciliationLib::getWindow($eCashflow['date']);

		$cProof = Proof::model()
			->select(Proof::getLinkSelection())
			->whereThirdParty($eThirdParty)
			->whereDirection(Proof::IN)
			->whereStatus(Proof::ACTIVE)
			->whereNature('IN', [Proof::INVOICE, Proof::RECEIPT])
			->whereAmount('>', 0)
			->whereInvoicing(NULL)
			// La fenêtre des ventes que le rapprochement propose
			->whereDate('BETWEEN', new \Sql(Proof::model()->format($from).' AND '.Proof::model()->format($to)))
			->where('NOT '.self::getLinkedSql($eCashflow))
			->where('NOT '.new OperationModel()->whereProof(new \Sql('m1.id'))->existsSql())
			->sort(['date' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection(NULL, NULL, 'id');

		CandidateLib::fillProofs($cProof, CandidateLib::getCashflowSign($eCashflow));

		return $cProof;

	}

	/**
	 * Pose sur chaque justificatif `commissionChange`, ce que son rattachement à l'opération ferait du
	 * règlement de sa vente ou de sa facture (`getCommissionChange()`), ou un tableau vide. La commission ne
	 * se retient que sur une opération créditrice rapprochée d'une seule vente ou facture, et par un
	 * justificatif d'achat : seuls ceux-là coûtent une lecture, et l'opération ne se lit qu'une fois.
	 */
	public static function fillCommissionChange(\bank\Cashflow $eCashflow, \Collection $cProof): void {

		$eCashflow->expects(['id', 'amount', 'cReconciliation']);

		foreach($cProof as $eProof) {
			$eProof['commissionChange'] = [];
		}

		$eReconciliation = $eCashflow['cReconciliation']->first();

		if(
			$eCashflow['amount'] <= 0.0 or
			$eCashflow['cReconciliation']->count() !== 1 or
			in_array($eReconciliation['source'], [\bank\Reconciliation::SALE, \bank\Reconciliation::INVOICE], TRUE) === FALSE
		) {
			return;
		}

		if($cProof->find(fn(Proof $eProof) => $eProof['direction'] === Proof::IN)->empty()) {
			return;
		}

		$cCashflow = new \Collection([$eCashflow['id'] => $eCashflow]);
		$commissionsBefore = self::readCommission($cCashflow);

		$proofsLinked = Cashflow::model()
			->whereCashflow($eCashflow)
			->getColumn('proof')
			->getIds();

		foreach($cProof as $eProof) {

			if(
				$eProof['direction'] !== Proof::IN or
				in_array($eProof['id'], $proofsLinked, TRUE)
			) {
				continue;
			}

			$commissionChange = self::getCommissionChange($eCashflow, $commissionsBefore, array_merge($proofsLinked, [$eProof['id']]));

			// Seule l'arrivée d'une commission a sa phrase au rattachement
			if($commissionChange !== [] and $commissionChange['eProofCommission']->notEmpty()) {
				$eProof['commissionChange'] = $commissionChange;
			}

		}

	}

	/** Ce que le détachement de ce rattachement ferait du règlement de la vente ou de la facture (`getCommissionChange()`). */
	public static function getCommissionDetach(Cashflow $e): array {

		$e->expects(['id', 'cashflow' => ['amount']]);

		$proofsAfter = Cashflow::model()
			->whereCashflow($e['cashflow'])
			->whereId('!=', $e['id'])
			->getColumn('proof')
			->getIds();

		$commissionChange = self::getCommissionChange($e['cashflow'], self::readCommission(new \Collection([$e['cashflow']])), $proofsAfter);

		// Seul le départ d'une commission a sa phrase au détachement
		return ($commissionChange !== [] and $commissionChange['eProofCommission']->empty()) ? $commissionChange : [];

	}

	/**
	 * Ce que le rattachement ou le détachement d'un justificatif ferait du règlement de la vente ou de la
	 * facture rapprochée de l'opération, d'après la décision qui l'écrira (`getCommissionUpdates()`) :
	 * le document, le montant du règlement avant (`before`) et après (`after`), le justificatif qui porte
	 * la commission après, vide quand elle part (`eProofCommission`), et `isFitting` à vrai. Une
	 * commission qui ne solderait pas le document (refus `proof.commission`) rend à la place ses montants
	 * (`getCommissionGap()`) avec `isFitting` à faux, pour que l'écran dise le refus avant le geste. Un
	 * tableau vide quand le règlement ne change pas, ou quand le geste serait refusé pour une autre
	 * raison, le refus gardant son message à l'envoi.
	 * Rien n'est lu sous verrou : la lecture ne garde aucune écriture.
	 *
	 * `$commissionsBefore` est la lecture de l'opération telle qu'elle est (`readCommission()`), et
	 * `$proofsAfter` les justificatifs qu'elle porterait.
	 *
	 * @param int[] $proofsAfter
	 */
	public static function getCommissionChange(\bank\Cashflow $eCashflow, array $commissionsBefore, array $proofsAfter): array {

		$cCashflow = new \Collection([$eCashflow['id'] => $eCashflow]);
		$commissionsAfter = self::readCommission($cCashflow, [$eCashflow['id'] => $proofsAfter]);

		$update = self::getCommissionUpdates($cCashflow, $commissionsBefore, $commissionsAfter)[$eCashflow['id']] ?? NULL;

		// La commission qui ne solde pas le document se dit avant le geste, avec ses montants, comme son refus
		if($update === 'proof.commission') {
			return self::getCommissionGap($commissionsAfter[$eCashflow['id']]) + [
				'eProofCommission' => $commissionsAfter[$eCashflow['id']]['eProof'],
				'isFitting' => FALSE,
			];
		}

		if($update === NULL or is_string($update)) {
			return [];
		}

		[$ePayment, $amount, , $eProof] = $update;

		$eDocument = $ePayment->getElement();
		$before = round(abs($ePayment['amountIncludingVat']), 2);

		// Une commission qui part ne se dit que si elle laisse le document partiellement payé : c'est la
		// seule issue du détachement dont la phrase a été retenue. Celle qui arrive solde le document
		if(
			$eProof->empty() and
			round(\bank\Reconciliation::getAmountLeft($eDocument) + $before - $amount, 2) <= 0.0
		) {
			return [];
		}

		return [
			'document' => $eDocument,
			'before' => $before,
			'after' => $amount,
			'eProofCommission' => $eProof,
			'isFitting' => TRUE,
		];

	}

	/**
	 * Pourquoi la commission d'un justificatif ne solde pas le document rapproché de l'opération
	 * (`proof.commission`) : le document, ce qui reste à y payer avant le virement (`due`), le virement
	 * (`transfer`), la commission (`commission`) et leur somme (`total`), qui s'écarte de `due` au-delà du seuil.
	 *
	 * @param array $commission une opération lue par `readCommission()`, rapprochée
	 */
	private static function getCommissionGap(array $commission): array {

		$ePayment = $commission['ePayment'];
		$eDocument = $ePayment->getElement();

		return [
			'document' => $eDocument,
			'due' => round(\bank\Reconciliation::getAmountLeft($eDocument) + abs($ePayment['amountIncludingVat']), 2),
			'transfer' => round(abs($commission['eReconciliation']['amount']), 2),
			'commission' => round($commission['eProof']['amount'], 2),
			'total' => round(abs($commission['eReconciliation']['amount']) + $commission['eProof']['amount'], 2),
		];

	}

	/**
	 * Ce que lit `fillCommission()`, par opération : le justificatif retenu (`eProof`), le rapprochement
	 * seul de l'opération ou un rapprochement vide (`eReconciliation`), son règlement (`ePayment`), le
	 * client du document (`eCustomer`), si le justificatif est du tiers de ce client (`isThirdParty`) et
	 * si le règlement compte déjà la commission (`isCoherent`).
	 * Le tiers du client est le sien, ou à défaut celui qui porte son nom ; l'import le cherche aussi par
	 * SIREN et le rattache (`ThirdPartyLib::getOrCreateByCustomer()`).
	 *
	 * Le justificatif retenu est le seul justificatif d'achat rattaché, facture ou ticket en euros, d'un
	 * montant positif, au tiers reconnu, sans facture électronique, et qu'aucune écriture n'a pris
	 * ailleurs que le règlement rapproché : le lien que l'import pose sur les écritures du règlement
	 * (`ImportLib::importPayment()`) laisse la lecture intacte une fois le règlement écrit.
	 *
	 * `$proofsByCashflow` remplace, pour les opérations qu'il nomme, les justificatifs rattachés par
	 * ceux qu'elles porteront après un rattachement en cours (`synchronizeCommission()`).
	 *
	 * `$forUpdate` lit tout sous verrou, liens, justificatifs, rapprochements, écritures et règlements,
	 * pour l'appelant qui écrit ensuite le règlement dans la même transaction.
	 *
	 * @param array<int, int[]> $proofsByCashflow
	 */
	public static function readCommission(\Collection $cCashflow, array $proofsByCashflow = [], bool $forUpdate = FALSE): array {

		$cashflows = [];

		foreach($cCashflow as $eCashflow) {

			$eCashflow->expects(['id', 'amount']);

			if($eCashflow['amount'] > 0.0) {
				$cashflows[] = $eCashflow['id'];
			}

		}

		if($cashflows === []) {
			return [];
		}

		// Sous verrou, chaque lecture rend la dernière version validée, et non la vue que la transaction a
		// ouverte à sa première lecture. Une sous-sélection se lit par une requête à part, sans le verrou :
		// le document du règlement, dont le reste fait le montant accordé, se relit donc lui-même
		$lock = fn(\ModuleModel $mModule): \ModuleModel => $forUpdate ? $mModule->option('for-update') : $mModule;

		$cProofCashflow = $lock(new CashflowModel())
			->select(['cashflow', 'proof'])
			->whereCashflow('IN', array_diff($cashflows, array_keys($proofsByCashflow)))
			->getCollection();

		$proofsAttached = array_intersect_key($proofsByCashflow, array_flip($cashflows));

		foreach($cProofCashflow as $eProofCashflow) {
			$proofsAttached[$eProofCashflow['cashflow']['id']][] = $eProofCashflow['proof']['id'];
		}

		if($proofsAttached === []) {
			return [];
		}

		$cProof = $lock(new ProofModel())
			->select(Proof::getLinkSelection())
			->whereId('IN', array_values(array_unique(array_merge(...array_values($proofsAttached)))))
			->getCollection(NULL, NULL, 'id');

		$candidates = [];

		foreach($proofsAttached as $cashflow => $proofs) {

			$cProofIn = $cProof->find(fn(Proof $eProof) => (
				in_array($eProof['id'], $proofs, TRUE) and
				$eProof['direction'] === Proof::IN
			));

			if($cProofIn->count() !== 1) {
				continue;
			}

			$eProof = $cProofIn->first();

			if(
				$eProof['status'] === Proof::ACTIVE and
				in_array($eProof['nature'], [Proof::INVOICE, Proof::RECEIPT], TRUE) and
				$eProof['amount'] !== NULL and
				$eProof['amount'] > 0.0 and
				$eProof['thirdParty']->notEmpty() and
				$eProof['invoicing']->empty() and
				in_array($eProof['currency'], [NULL, 'EUR'], TRUE)
			) {
				$candidates[$cashflow] = $eProof;
			}

		}

		if($candidates === []) {
			return [];
		}

		$cReconciliation = $lock(new \bank\ReconciliationModel())
			->select(['id', 'cashflow', 'source', 'sale', 'invoice', 'invoicing', 'payment', 'isPaymentCreated', 'amount'])
			->whereCashflow('IN', array_keys($candidates))
			->getCollection();

		$reconciliations = [];

		foreach($cReconciliation as $eReconciliation) {
			$reconciliations[$eReconciliation['cashflow']['id']][] = $eReconciliation;
		}

		$hashesByProof = [];

		$cProofOperation = $lock(new OperationModel())
			->select(['proof', 'hash'])
			->whereProof('IN', array_map(fn(Proof $eProof) => $eProof['id'], $candidates))
			->getCollection();

		foreach($cProofOperation as $eProofOperation) {
			$hashesByProof[$eProofOperation['proof']['id']][] = $eProofOperation['hash'];
		}

		$commissions = [];
		$gapMax = \structure\Structure::getConnected()->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax'];

		foreach($candidates as $cashflow => $eProof) {

			$hashes = array_values(array_unique($hashesByProof[$eProof['id']] ?? []));
			$reconciliationsOfCashflow = $reconciliations[$cashflow] ?? [];

			if($reconciliationsOfCashflow === []) {

				if($hashes === []) {
					$commissions[$cashflow] = [
						'eProof' => $eProof,
						'eReconciliation' => new \bank\Reconciliation(),
						'ePayment' => new \payment\Payment(),
						'eCustomer' => new \selling\Customer(),
						'isThirdParty' => FALSE,
						'isCoherent' => TRUE,
					];
				}

				continue;

			}

			if(count($reconciliationsOfCashflow) !== 1) {
				continue;
			}

			$eReconciliation = $reconciliationsOfCashflow[0];

			if(
				in_array($eReconciliation['source'], [\bank\Reconciliation::SALE, \bank\Reconciliation::INVOICE], TRUE) === FALSE or
				$eReconciliation['payment']->empty()
			) {
				continue;
			}

			$ePayment = $lock(new \payment\PaymentModel())
				->select(self::getCommissionPaymentSelection())
				->whereId($eReconciliation['payment'])
				->get();

			if($forUpdate and $ePayment->notEmpty()) {

				if($ePayment['sale']->notEmpty()) {
					$ePayment['sale'] = $lock(new \selling\SaleModel())
						->select(\selling\Sale::getSelection())
						->whereId($ePayment['sale'])
						->get();
				}

				if($ePayment['invoice']->notEmpty()) {
					$ePayment['invoice'] = $lock(new \selling\InvoiceModel())
						->select(\selling\Invoice::getSelection())
						->whereId($ePayment['invoice'])
						->get();
				}

			}

			if(
				$ePayment->empty() or
				array_diff($hashes, [$ePayment['accountingHash']]) !== []
			) {
				continue;
			}

			$eCustomer = self::getAccountingCustomer($eReconciliation[$eReconciliation['source']]);
			$eThirdPartyCustomer = self::getCustomerThirdParty($eCustomer);

			$commissions[$cashflow] = [
				'eProof' => $eProof,
				'eReconciliation' => $eReconciliation,
				'ePayment' => $ePayment,
				'eCustomer' => $eCustomer,
				'isThirdParty' => ($eThirdPartyCustomer->notEmpty() and $eThirdPartyCustomer->is($eProof['thirdParty'])),
				'isCoherent' => (abs(round(abs($ePayment['amountIncludingVat']) - abs($eReconciliation['amount']) - $eProof['amount'], 2)) <= $gapMax),
			];

		}

		return $commissions;

	}

	private static function getCommissionPaymentSelection(): array {

		// Le document entier : `PaymentLib::update()` le fait recalculer
		return \payment\Payment::getSelection() + [
			'sale' => \selling\Sale::getSelection(),
			'invoice' => \selling\Invoice::getSelection(),
		];

	}

	/** Le client que l'import écrit au tiers du règlement : celui de la vente, ou du marché pour une vente de caisse. */
	public static function getAccountingCustomer(\selling\Sale|\selling\Invoice $eDocument): \selling\Customer {

		$customerSelection = ['name', 'thirdParty', 'structure', 'siret'];

		if($eDocument instanceof \selling\Sale) {

			return \selling\Sale::model()
				->select([
					'profile',
					'customer' => $customerSelection,
					'marketParent' => ['customer' => $customerSelection],
				])
				->whereId($eDocument['id'])
				->get()
				->getAccountingCustomer();

		}

		return \selling\Invoice::model()
			->select(['customer' => $customerSelection])
			->whereId($eDocument['id'])
			->get()['customer'];

	}

	public static function getCustomerThirdParty(\selling\Customer $eCustomer): \thirdParty\ThirdParty {

		if($eCustomer->empty()) {
			return new \thirdParty\ThirdParty();
		}

		$eCustomer->expects(['name', 'thirdParty']);

		if($eCustomer['thirdParty']->notEmpty()) {
			return $eCustomer['thirdParty'];
		}

		return \thirdParty\ThirdPartyLib::getByName($eCustomer->getName());

	}

	/**
	 * Avant un rattachement ou un détachement d'opérations bancaires, accorde le règlement de chaque
	 * opération touchée à la commission qu'elle portera ensuite (`accordCommission()`).
	 *
	 * Refuse tout le geste, sans rien écrire, quand le règlement ne peut plus changer (saisi par la
	 * structure, déjà écrit, clos, verrouillé, transmis à la plateforme agréée, ou lié à une facture
	 * électronique), quand l'écart avec le document dépasse le seuil de la structure, ou quand le
	 * justificatif n'est pas du tiers du client.
	 */
	public static function synchronizeCommission(\Collection $cProofCashflowCreate, \Collection $cProofCashflowDelete): bool {

		$cashflows = array_values(array_unique(array_merge(
			$cProofCashflowCreate->getColumnCollection('cashflow')->getIds(),
			$cProofCashflowDelete->getColumnCollection('cashflow')->getIds()
		)));

		$cCashflow = self::getCashflowsForCommission($cashflows);

		if($cCashflow->empty()) {
			return TRUE;
		}

		$proofsAfter = [];

		foreach($cCashflow as $eCashflow) {
			$proofsAfter[$eCashflow['id']] = [];
		}

		$cProofCashflowAttached = Cashflow::model()
			->select(['id', 'cashflow', 'proof'])
			->whereCashflow('IN', $cCashflow->getIds())
			->option('for-update')
			->getCollection();

		foreach($cProofCashflowAttached as $eProofCashflow) {

			$isDeleted = $cProofCashflowDelete->find(fn(Cashflow $eProofCashflowDelete) => $eProofCashflowDelete->is($eProofCashflow))->notEmpty();

			if($isDeleted === FALSE) {
				$proofsAfter[$eProofCashflow['cashflow']['id']][] = $eProofCashflow['proof']['id'];
			}

		}

		foreach($cProofCashflowCreate as $eProofCashflow) {

			if($cCashflow->offsetExists($eProofCashflow['cashflow']['id'])) {
				$proofsAfter[$eProofCashflow['cashflow']['id']][] = $eProofCashflow['proof']['id'];
			}

		}

		return self::accordCommission($cCashflow, self::readCommission($cCashflow, forUpdate: TRUE), self::readCommission($cCashflow, $proofsAfter, TRUE), TRUE);

	}

	/**
	 * Les opérations créditrices auxquelles un justificatif est rattaché, avec la commission qu'elles
	 * portent avant qu'il ne change (`ProofLib::update()`, puis `synchronizeCommissionByProof()`).
	 *
	 * @return array{\Collection, array}
	 */
	public static function readCommissionByProof(Proof $eProof): array {

		$cashflows = Cashflow::model()
			->whereProof($eProof)
			->getColumn('cashflow')
			->getIds();

		$cCashflow = self::getCashflowsForCommission($cashflows);

		return [$cCashflow, self::readCommission($cCashflow, forUpdate: TRUE)];

	}

	/**
	 * Après qu'un justificatif rattaché a changé de tiers, de montant, de nature ou de facture
	 * électronique, accorde le règlement de ses opérations à la commission qu'il porte désormais.
	 * Ne refuse rien : un règlement qui ne peut pas suivre reste tel quel, et la commission cesse de se
	 * lire (`fillCommission()`), ce qui laisse l'écart réel visible sur l'opération.
	 */
	public static function synchronizeCommissionByProof(\Collection $cCashflow, array $commissionsBefore): void {

		if($cCashflow->empty()) {
			return;
		}

		self::accordCommission($cCashflow, $commissionsBefore, self::readCommission($cCashflow, forUpdate: TRUE), FALSE);

	}

	private static function getCashflowsForCommission(array $cashflows): \Collection {

		if($cashflows === []) {
			return new \Collection();
		}

		// Les opérations se lisent sous verrou : la commission qu'elles portent garde l'écriture du
		// règlement qui suit, dans la transaction de l'appelant
		return \bank\Cashflow::model()
			->select(['id', 'amount'])
			->whereId('IN', $cashflows)
			->whereAmount('>', 0)
			->option('for-update')
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Le montant que prend le règlement de chaque opération dont la commission change, de celle qu'elle
	 * porte avant (`$commissionsBefore`) à celle qu'elle porte après (`$commissionsAfter`) : tout le reste
	 * du document quand une commission arrive, le montant rapproché quand elle part, s'il est né du
	 * rapprochement. Une opération dont la commission ne change pas n'y figure pas. Avant, seule compte
	 * une commission que le règlement compte déjà (`isCoherent`). N'écrit rien.
	 *
	 * @return array<int, array|string> par opération, `[ePayment, amount, eCustomer, eProof]`, ou le nom du
	 * refus quand le règlement ne peut pas suivre
	 */
	private static function getCommissionUpdates(\Collection $cCashflow, array $commissionsBefore, array $commissionsAfter): array {

		$updates = [];
		$gapMax = \structure\Structure::getConnected()->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax'];

		foreach($cCashflow as $eCashflow) {

			$before = $commissionsBefore[$eCashflow['id']] ?? NULL;
			$after = $commissionsAfter[$eCashflow['id']] ?? NULL;

			$eProofBefore = ($before !== NULL and $before['eReconciliation']->notEmpty() and $before['isThirdParty'] and $before['isCoherent']) ? $before['eProof'] : new Proof();
			$eProofAfter = ($after !== NULL and $after['eReconciliation']->notEmpty()) ? $after['eProof'] : new Proof();

			if($eProofBefore->empty() and $eProofAfter->empty()) {
				continue;
			}

			if($eProofBefore->notEmpty() and $eProofAfter->notEmpty() and $eProofBefore->is($eProofAfter)) {
				continue;
			}

			$current = $after ?? $before;

			$eReconciliation = $current['eReconciliation'];
			$ePayment = $current['ePayment'];
			$eCustomer = $current['eCustomer'];

			$fail = NULL;

			if($eProofAfter->notEmpty()) {

				$eThirdPartyCustomer = self::getCustomerThirdParty($eCustomer);
				$amount = round(\bank\Reconciliation::getAmountLeft($ePayment->getElement()) + abs($ePayment['amountIncludingVat']), 2);

				if($eThirdPartyCustomer->notEmpty() and $eThirdPartyCustomer->is($eProofAfter['thirdParty']) === FALSE) {
					$fail = 'proof.commissionThirdParty';
				} else if(abs(round($amount - abs($eReconciliation['amount']) - $eProofAfter['amount'], 2)) > $gapMax) {
					$fail = 'proof.commission';
				}

			} else {

				// Un règlement que le rapprochement a trouvé portait déjà son montant avant la commission :
				// il le garde, sauf écrit, ses écritures portant alors la commission
				if($eReconciliation['isPaymentCreated'] === FALSE and $ePayment['accountingHash'] === NULL) {
					continue;
				}

				$amount = round(abs($eReconciliation['amount']), 2);

			}

			if($fail === NULL) {

				if(round(abs($ePayment['amountIncludingVat']), 2) === $amount) {
					continue;
				}

				// Un règlement que la structure a saisi ne change jamais de montant
				if($eReconciliation['isPaymentCreated'] === FALSE) {
					$fail = 'proof.commissionPaymentEntered';
				} else if(\bank\ReconciliationLib::acceptCommissionPayment($eReconciliation, $ePayment) === FALSE) {
					$fail = 'proof.commissionPayment';
				} else if(\payment\PaymentTransactionLib::acceptPaidAmount($ePayment, $amount) === FALSE) {
					$fail = 'proof.commissionPass';
				}

			}

			$updates[$eCashflow['id']] = $fail ?? [$ePayment, $amount, $eCustomer, $eProofAfter];

		}

		return $updates;

	}

	/**
	 * Accorde le règlement de chaque opération à la commission qu'elle porte après (`$commissionsAfter`)
	 * plutôt qu'avant (`$commissionsBefore`), par la décision de `getCommissionUpdates()`.
	 *
	 * `$isRefused` : un règlement qui ne peut pas suivre refuse tout, sans rien écrire, et rend FALSE ;
	 * sinon il est passé et les autres suivent.
	 */
	private static function accordCommission(\Collection $cCashflow, array $commissionsBefore, array $commissionsAfter, bool $isRefused): bool {

		$updates = [];

		foreach(self::getCommissionUpdates($cCashflow, $commissionsBefore, $commissionsAfter) as $cashflow => $update) {

			if(is_string($update)) {

				if($isRefused) {
					Cashflow::fail($update, ($update === 'proof.commission') ? self::getCommissionGap($commissionsAfter[$cashflow]) : []);
					return FALSE;
				}

				continue;

			}

			$updates[] = $update;

		}

		foreach($updates as [$ePayment, $amount, $eCustomer, $eProof]) {

			if($eProof->notEmpty() and $eCustomer['thirdParty']->empty()) {
				\selling\CustomerLib::associateThirdParty($eCustomer, $eProof['thirdParty']);
			}

			$ePayment['amountIncludingVat'] = ($ePayment['amountIncludingVat'] < 0 ? -1 : 1) * $amount;

			\payment\PaymentLib::update($ePayment, ['amountIncludingVat']);

		}

		return TRUE;

	}

	/**
	 * Une opération justifiée ne porte plus de marque (R-25) : « sans justificatif requis » ou
	 * « justificatif manquant » tombe avec le premier justificatif, et ne revient pas au dernier
	 * détaché.
	 */
	public static function create(Cashflow $e): void {

		$e->expects(['proof', 'cashflow']);

		Cashflow::model()->beginTransaction();

			// Lu avant la trace de ce rattachement : un bulletin de paie ne se range qu'au premier (`ProofLib::filePayslip()`)
			$isFirstAttach = (\securing\LogLib::existsByProof($e['proof'], \securing\LogSetting::EVENT_PROOF_ATTACH) === FALSE);

			parent::create($e);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_ATTACH, $e);

			\bank\CashflowLib::update(new \bank\Cashflow([
				'id' => $e['cashflow']['id'],
				'proofStatus' => NULL,
			]), ['proofStatus']);

			SuggestionLib::acceptLink(new Suggestion([
				'proof' => $e['proof'],
				'source' => Suggestion::CASHFLOW,
				'cashflow' => $e['cashflow'],
				'cash' => new \cash\Cash(),
				'hash' => NULL,
			]));

			// Les propositions des autres échéances restent : l'opération rattachée n'en règle qu'une, et la
			// tâche écarte celle-ci (`SuggestionLib::filterCashflows()`)
			if(ProofLib::getById($e['proof']['id'], ['nature', 'amount', 'installments'])->getInstallments() === NULL) {
				SuggestionLib::deleteProposedByProof($e['proof']);
			}

			SuggestionLib::deleteByCashflow(new \Collection([$e['cashflow']]), Suggestion::PROPOSED);

			// Le libellé de l'opération rattachée peut confirmer le nom lu resté douteux
			ReadLib::confirmThirdPartyName($e['proof']);

			$hashes = OperationLib::getGroupsByCashflow($e['cashflow'])->getKeys();

			WritingLib::updateMissingDocument($e['proof'], $hashes);

			// Les écritures d'une opération qui règle la pièce à coup quasi sûr en nomment le tiers (R-61)
			if(SuggestionLib::isQuasiSure(
				ProofLib::getById($e['proof']['id'], ['reading', 'edited', 'direction', 'nature', 'amount', 'amountDueForPayment', 'date', 'dueDate', 'number']),
				\bank\CashflowLib::getById($e['cashflow']['id'], ['amount', 'date', 'memo', 'name'])
			)) {
				WritingLib::updateMissingThirdParty($e['proof'], $hashes);
			}

			if($isFirstAttach) {
				ProofLib::filePayslip($e['proof']);
			}

			MatchLib::push(\structure\Structure::getConnected());

		Cashflow::model()->commit();

	}

	/**
	 * Hors de l'engagement, les écritures d'une opération bancaire se justifient par elle (`OperationLib::applyAttachable()`).
	 * Dissociées, elles restent sans la banque : le justificatif seul de l'opération passe alors sur leurs groupes,
	 * redevenus des saisies ordinaires, sans quoi il se croirait encore à écrire et une seconde charge suivrait.
	 * À l'engagement, la facture porte le justificatif, et `journal\OperationLib::unlinkCashflow()`, seul appelant,
	 * refuse d'y dissocier un règlement (`acceptCashflowLinkEdit()`) : la porte se lit là, une fois.
	 */
	public static function attachDissociated(\bank\Cashflow $eCashflow, array $hashes): void {

		if($hashes === []) {
			return;
		}

		$cProofCashflow = Cashflow::model()
			->select('proof')
			->whereCashflow($eCashflow)
			->getCollection();

		if($cProofCashflow->count() !== 1) {
			return;
		}

		$eProof = $cProofCashflow->first()['proof'];

		if(Operation::model()->whereProof($eProof)->exists()) {
			return;
		}

		foreach($hashes as $hash) {

			// Une écriture de caisse reste justifiée par sa ligne, comme avant la dissociation
			if(OperationLib::isAttachable($hash) === FALSE) {
				continue;
			}

			$eProofOperation = new Operation();
			$eProofOperation->build(OperationLib::getPropertiesCreate(), ['proof' => $eProof['id'], 'hash' => $hash]);

			OperationLib::create($eProofOperation);

		}

	}

	/**
	 * La règle d'acceptDeleteWritten(), relue sous verrou dans la transaction qui détache : la page l'a
	 * jugée avant elle, et une saisie depuis la fiche ou une attribution validée depuis écrirait sous un
	 * rapprochement défait. Les verrous se prennent dans l'ordre de la saisie depuis la fiche, justificatif,
	 * écritures du justificatif, liens, puis opérations, pour que les deux gestes s'attendent sans s'interbloquer.
	 * Le justificatif passe en premier : sa ligne sérialise les deux gestes avant que la lecture des écritures
	 * ne pose un verrou d'intervalle, qui bloquerait l'insertion de l'autre.
	 */
	public static function lockDeleteWritten(\Collection $cProofCashflow): bool {

		if($cProofCashflow->empty()) {
			return TRUE;
		}

		Proof::model()
			->select('id')
			->whereId('IN', $cProofCashflow->getColumnCollection('proof')->getIds())
			->option('for-update')
			->getCollection();

		$cOperation = Operation::model()
			->select(['proof', 'hash'])
			->whereProof('IN', $cProofCashflow->getColumnCollection('proof')->getIds())
			->option('for-update')
			->getCollection();

		$cProofCashflowLocked = Cashflow::model()
			->select(['id', 'createdAt'])
			->whereId('IN', $cProofCashflow)
			->option('for-update')
			->getCollection(index: 'id');

		$cCashflow = \bank\Cashflow::model()
			->select(['id', 'date', 'status'])
			->whereId('IN', $cProofCashflow->getColumnCollection('cashflow')->getIds())
			->option('for-update')
			->getCollection(index: 'id');

		$cOperationCashflow = $cOperation->empty() ? new \Collection() : \journal\OperationCashflow::model()
			->select(['hash', 'cashflow'])
			->whereHash('IN', array_unique($cOperation->getColumn('hash')))
			->whereCashflow('IN', $cCashflow)
			->option('for-update')
			->getCollection();

		// Les écritures de l'opération, groupe entier, comme `Cashflow::getWrittenSelection()`
		$cOperationCashflowAll = \journal\OperationCashflow::model()
			->select(['operation', 'hash', 'cashflow'])
			->whereCashflow('IN', $cCashflow)
			->option('for-update')
			->getCollection();

		$cOperationJournal = $cOperationCashflowAll->empty() ? new \Collection() : \journal\Operation::model()
			->select(['id', 'hash', 'number', 'vatDeclaration', 'createdAt'])
			->or(
				fn() => $this->whereId('IN', $cOperationCashflowAll->getColumnCollection('operation')->getIds()),
				fn() => $this->whereHash('IN', array_values(array_unique(array_filter($cOperationCashflowAll->getColumn('hash')))))
			)
			->option('for-update')
			->getCollection();

		foreach($cProofCashflow as $eProofCashflow) {

			$eCashflow = $cCashflow[$eProofCashflow['cashflow']['id']];
			$createdAt = $cProofCashflowLocked[$eProofCashflow['id']]['createdAt'];

			$cOperationCashflowOf = $cOperationCashflowAll->find(fn(\journal\OperationCashflow $eOperationCashflow) => $eOperationCashflow['cashflow']->is($eCashflow));
			$operationIds = $cOperationCashflowOf->getColumnCollection('operation')->getIds();
			$hashes = array_values(array_filter($cOperationCashflowOf->getColumn('hash')));

			$cOperationProof = $cOperation->find(fn(Operation $eOperation) => $eOperation['proof']->is($eProofCashflow['proof']));
			$hashesProof = $cOperationProof->getColumn('hash');

			$written = $cOperationProof->notEmpty();
			$writtenCashflow = $cOperationCashflow->find(fn(\journal\OperationCashflow $eOperationCashflow) => (
				$eOperationCashflow['cashflow']->is($eCashflow) and
				in_array($eOperationCashflow['hash'], $hashesProof, TRUE)
			))->notEmpty();

			if(Cashflow::isWritten($eCashflow['date'], $written, $writtenCashflow)) {
				Cashflow::fail('delete.written');
				return FALSE;
			}

			$cOperationOf = $cOperationJournal->find(fn(\journal\Operation $eOperation) => (in_array($eOperation['id'], $operationIds, TRUE) or in_array($eOperation['hash'], $hashes, TRUE)));
			$cOperationAfter = $cOperationOf->find(fn(\journal\Operation $eOperation) => $eOperation['createdAt'] >= $createdAt);

			if(Cashflow::isAllocatedSince($eCashflow['status'], $cOperationOf->notEmpty() and $cOperationAfter->empty())) {
				Cashflow::fail($cOperationAfter->find(fn(\journal\Operation $eOperation) => $eOperation->isLocked())->notEmpty() ? 'delete.writtenLocked' : 'delete.written');
				return FALSE;
			}

		}

		return TRUE;

	}

	/**
	 * `$synchronizeCommission` à FALSE pour l'appelant qui a déjà accordé le règlement à tout son geste
	 * (`ProofLib::attach()`), ou dont l'opération part avec ses rapprochements (`deleteByCashflow()`).
	 * `$refuseWritten` à FALSE pour un lien qui suit son opération bancaire quand elle disparaît
	 * (deleteByCashflow()) : rien n'est alors défait sous une écriture qui le cite. `$deleteCopiedDocument` à
	 * FALSE pour ce même lien, qui n'est pas un détachement.
	 */
	public static function delete(Cashflow $e, bool $synchronizeCommission = TRUE, bool $refuseWritten = TRUE, bool $deleteCopiedDocument = TRUE): void {

		$e->expects(['id', 'proof', 'cashflow']);

		Cashflow::model()->beginTransaction();

			if($refuseWritten and self::lockDeleteWritten(new \Collection([$e])) === FALSE) {
				Cashflow::model()->commit();
				return;
			}

			if($synchronizeCommission and self::synchronizeCommission(new \Collection(), new \Collection([$e])) === FALSE) {
				Cashflow::model()->commit();
				return;
			}

			parent::delete($e);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_DETACH, $e);

			if($deleteCopiedDocument) {
				WritingLib::deleteCopiedDocument($e['proof'], OperationLib::getGroupsByCashflow($e['cashflow'])->getKeys(), Cashflow::model()->select('proof')->whereCashflow($e['cashflow'])->getColumn('proof'));
			}

			SuggestionLib::rejectLink(new Suggestion([
				'proof' => $e['proof'],
				'source' => Suggestion::CASHFLOW,
				'cashflow' => $e['cashflow'],
				'cash' => new \cash\Cash(),
				'hash' => NULL,
			]));

			SuggestionLib::matchProof($e['proof']);
			MatchLib::push(\structure\Structure::getConnected());

		Cashflow::model()->commit();

	}

	public static function deleteByCashflow(\Collection $cCashflow): void {

		if($cCashflow->empty()) {
			return;
		}

		$cProofCashflow = Cashflow::model()
			->select([
				'id',
				'proof' => Proof::getNameSelection(),
				'cashflow' => ['memo', 'name', 'date', 'amount'],
			])
			->whereCashflow('IN', $cCashflow->getIds())
			->getCollection();

		foreach($cProofCashflow as $eProofCashflow) {
			self::delete($eProofCashflow, synchronizeCommission: FALSE, refuseWritten: FALSE, deleteCopiedDocument: FALSE);
		}

		SuggestionLib::deleteByCashflow($cCashflow);

	}

}
?>
