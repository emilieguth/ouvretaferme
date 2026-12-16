<?php
namespace proof;

class CashLib extends CashCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['proof', 'cash'];
	}

	/**
	 * Les autres justificatifs de la ligne de caisse d'un rattachement : sans eux, le détacher la laisse de
	 * nouveau à justifier.
	 */
	public static function countOtherProofs(Cash $eProofCash): int {

		return Cash::model()
			->whereCash($eProofCash['cash'])
			->whereId('!=', $eProofCash)
			->count();

	}

	/**
	 * La ligne de caisse d'un rattachement reste justifiée après le détachement : par un autre justificatif, par la
	 * facture électronique reçue qu'elle règle, ou par un numéro de pièce que le détachement n'efface pas
	 * (`WritingLib::deleteCopiedDocument()`).
	 */
	public static function remainsJustified(Cash $eProofCash): bool {

		$hashes = OperationLib::getGroupsByCash($eProofCash['cash'])->getKeys();

		return (
			self::countOtherProofs($eProofCash) > 0 or
			\cash\Cash::model()->whereId($eProofCash['cash'])->where(self::getReceivedInvoicingSql('m1.id', 's'))->exists() or
			OperationLib::isNumbered($hashes, WritingLib::getCopiedDocuments($eProofCash['proof'], $hashes))
		);

	}

	public static function exists(Proof $eProof, \cash\Cash $eCash): bool {

		return Cash::model()
			->whereProof($eProof)
			->whereCash($eCash)
			->exists();

	}

	/**
	 * Les lignes de caisse auxquelles un justificatif peut se rattacher : ni supprimées, ni reflet
	 * d'une opération bancaire, qui se justifie sur l'opération elle-même, ni solde initial d'un
	 * cahier, qui n'est pas une pièce à justifier (G2-4). Dite en SQL pour la liste
	 * des candidats et pour `build()`, et en PHP par `Cash::acceptProof()`, qui éteint l'entrée de la
	 * roue sans requête. Les deux formes rendent le même verdict, éprouvé par
	 * `ProofTest::testAttachableTwins()`.
	 */
	public static function applyAttachable(\cash\CashModel $mCash): \cash\CashModel {

		return $mCash
			->whereStatus('!=', \cash\Cash::DELETED)
			->whereSource('NOT IN', [\cash\Cash::BANK_CASHFLOW, ...\cash\CashSetting::SOURCES_OUTSIDE_ACCOUNTING]);

	}

	public static function isAttachable(\cash\Cash $eCash): bool {

		return self::applyAttachable(new \cash\CashModel())
			->whereId($eCash)
			->exists();

	}

	public static function getJustifiedSql(string $cash, string $alias): \Sql {
		return new \Sql('('.self::getProofSql($cash, $alias).' OR '.self::getMarkSql($cash, $alias).' OR '.self::getNumberedSql($cash, $alias).')', 'bool');
	}

	/**
	 * Vrai quand le groupe d'écritures de la ligne de caisse porte un numéro de pièce, sur la règle de
	 * `CashflowLib::getNumberedSql()` (décidé le 2026-11-13).
	 */
	public static function getNumberedSql(string $cash, string $alias): \Sql {

		return new \cash\CashModel()
			->whereId(new \Sql($cash))
			->whereAccountingHash('IN', OperationLib::getNumberedHashesSql())
			->existsSql($alias);

	}

	/**
	 * Vrai quand la ligne de caisse porte un justificatif ou règle une facture électronique reçue. Ce qui en
	 * sort vaut pièce, la marque de `getMarkSql()` non.
	 */
	public static function getProofSql(string $cash, string $alias): \Sql {
		return new \Sql('('.new CashModel()->whereCash(new \Sql($cash))->existsSql($alias).' OR '.self::getReceivedInvoicingSql($cash, $alias).')', 'bool');
	}

	/**
	 * Vrai quand la ligne de caisse est justifiée sans justificatif : marquée (`getMarkSql()`) ou règlement
	 * d'une facture électronique reçue. Son numéro de pièce se lit sur son groupe
	 * (`OperationLib::getJustifiedOtherwiseSql()`).
	 */
	public static function getJustifiedOtherwiseSql(string $cash, string $alias): \Sql {
		return new \Sql('('.self::getMarkSql($cash, $alias).' OR '.self::getReceivedInvoicingSql($cash, $alias).')', 'bool');
	}

	/**
	 * Une ligne de caisse qui règle une facture électronique reçue, qui la justifie (R-106), comme
	 * `CashflowLib::getReceivedInvoicingSql()` pour une opération bancaire. La source ne suffit pas : elle
	 * vaut aussi pour une facture émise.
	 */
	public static function getReceivedInvoicingSql(string $cash, string $alias): \Sql {

		return new \cash\CashModel()
			->whereId(new \Sql($cash))
			->whereSource(\cash\Cash::INVOICING)
			->whereInvoicing('IN', new \invoicing\InvoicingModel()
				->select('id')
				->whereDirection(\invoicing\Invoicing::IN)
				->getSql())
			->existsSql($alias);

	}

	/**
	 * Vrai quand la ligne de caisse est marquée « Sans justificatif requis » ou « Justificatif perdu ».
	 * Elle ne demande plus rien, ni à la liste à justifier ni à la clôture (R-123, R-51), sans valoir
	 * pièce. Les marques d'attente, pas reçu ou autre motif, ne valent pas justificatif : l'écriture reste comptée parmi celles que la clôture signale.
	 */
	public static function getMarkSql(string $cash, string $alias): \Sql {

		$mCashNotRequired = new \cash\CashModel()
			->whereId(new \Sql($cash))
			->whereProofStatus(\cash\Cash::NOT_REQUIRED);

		$mCashLost = new \cash\CashModel()
			->whereId(new \Sql($cash))
			->whereProofStatus(\cash\Cash::MISSING)
			->whereProofReason(\cash\Cash::LOST);

		return new \Sql('('.$mCashNotRequired->existsSql($alias).' OR '.$mCashLost->existsSql($alias).')', 'bool');

	}

	/**
	 * Les lignes de caisse proposées au rattachement du justificatif, sans celles qui le portent déjà,
	 * chacune notée, comme les opérations bancaires (`CashflowLib::getCandidates()`).
	 */
	public static function getCandidates(Proof $eProof, \Search $search, array $excluded = [], array $kept = []): \Collection {

		// Les lignes cochées que la fiche reprend au retour d'un élément ouvert d'ici (`ProofAttach.restore()`) : en tête,
		// avec ou sans recherche, si elles sont encore proposées
		if($kept !== []) {
			return self::getKept($eProof, $excluded, $kept)->appendCollection(self::getCandidates($eProof, $search, $excluded));
		}

		$sign = CandidateLib::getSign($eProof);

		$mCash = self::applyCandidate(new \cash\CashModel(), $eProof, $excluded)
			->select([
				'id', 'register' => ['color', 'paymentMethod' => ['fqn']], 'position', 'date', 'amountIncludingVat', 'description', 'source', 'type', 'status', 'proofStatus', 'proofReason'
			]);

		if($search->get('text') === '') {

			if(CandidateLib::isRatable($eProof) === FALSE) {
				return new \Collection();
			}

			[$start, $end] = SuggestionLib::getWindow($eProof);

			// La fenêtre ne filtre que la date, qu'aucun index ne porte seule : la table se lit en entier,
			// et c'est celle d'une seule structure
			$cCash = $mCash
				->select(['untreated' => CandidateLib::getCashDefaultSql($sign)])
				->whereDate('BETWEEN', new \Sql($mCash->format($start).' AND '.$mCash->format($end)))
				->sort(CandidateLib::getSortSql($eProof, $eProof->getAmountCompared(), 'm1.amountIncludingVat', 'm1.date', 'm1.position DESC, m1.id'))
				->getCollection(index: 'id');

			CandidateLib::fillCashes($cCash, $sign);
			CandidateLib::fillConfidence($eProof, $cCash, Suggestion::CASH);

			return CandidateLib::filterConfidence($cCash);

		}

		$wheres = [
			fn() => $this->whereDescription('LIKE', '%'.$search->get('text').'%'),
		];

		$amount = ProofLib::getAmountSearchSql('m1.amountIncludingVat', $search);

		if($amount !== NULL) {
			$wheres[] = fn() => $this->where($amount);
		}

		if($search->get('date') !== NULL) {
			$wheres[] = fn() => $this->whereDate('LIKE', $search->get('date'));
		}

		$mCash->or(...$wheres);

		$cCash = $mCash
			->sort(CandidateLib::getSortSql($eProof, $eProof->getAmountCompared(), 'm1.amountIncludingVat', 'm1.date', 'm1.position DESC, m1.id'))
			->getCollection(0, ProofSetting::CANDIDATES, index: 'id');

		CandidateLib::fillCashes($cCash, $sign);
		CandidateLib::fillConfidence($eProof, $cCash, Suggestion::CASH);

		return $cCash;

	}

	/**
	 * Parmi `$kept`, les lignes de caisse encore proposées au justificatif, lues comme celles d'une recherche. Elles
	 * restent dans la liste par défaut, qui ne cache pas une ligne cochée.
	 */
	private static function getKept(Proof $eProof, array $excluded, array $kept): \Collection {

		$cCash = self::applyCandidate(new \cash\CashModel(), $eProof, $excluded)
			->select([
				'id', 'register' => ['color', 'paymentMethod' => ['fqn']], 'position', 'date', 'amountIncludingVat', 'description', 'source', 'type', 'status', 'proofStatus', 'proofReason'
			])
			->whereId('IN', $kept)
			->getCollection(index: 'id');

		CandidateLib::fillCashes($cCash, CandidateLib::getSign($eProof));
		CandidateLib::fillConfidence($eProof, $cCash, Suggestion::CASH);

		foreach($cCash as $eCash) {
			$eCash['untreated'] = TRUE;
		}

		return $cCash;

	}

	public static function applyCandidate(\cash\CashModel $mCash, Proof $eProof, array $excluded): \cash\CashModel {

		return self::applyAttachable($mCash)
			->where('NOT '.new CashModel()->whereProof($eProof)->whereCash(new \Sql('m1.id'))->existsSql())
			->whereId('NOT IN', $excluded, if: ($excluded !== []));

	}

	/**
	 * Les rattachements de cette ligne de caisse, montrés cochés en tête du panneau ouvert depuis elle :
	 * décocher l'un d'eux le détache (décidé le 2026-10-05).
	 */
	public static function getByCash(\cash\Cash $eCash): \Collection {

		return Cash::model()
			->select(Cash::getSelection())
			->whereCash($eCash)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Pose sur chaque ligne d'un cahier ce que ses étiquettes affichent, en trois requêtes pour toute
	 * la liste. Une ligne qui se justifie reçoit ses rattachements (`cProofCash`). Une ligne reflet
	 * montre l'état de son opération bancaire (R-18) : celle-ci reçoit ses rattachements et sa marque.
	 */
	public static function fillCashes(\Collection $cCash): void {

		$cCashOwn = $cCash->find(fn($eCash) => $eCash->acceptProof(), clone: FALSE);
		$cCashMirror = $cCash->find(fn($eCash) => $eCash->isCashflowMirror(), clone: FALSE);

		$ccProofCash = $cCashOwn->empty() ? new \Collection() : Cash::model()
			->select(Cash::getSelection())
			->whereCash('IN', $cCashOwn->getIds())
			->sort(['id' => SORT_ASC])
			->getCollection(index: ['cash', 'id']);

		foreach($ccProofCash as $cProofCash) {
			foreach($cProofCash as $eProofCash) {
				$eProofCash['eFinancialYear'] = ProofLib::getFinancialYear($eProofCash['cash']['date']);
			}
		}

		foreach($cCashOwn as $eCash) {
			$eCash['cProofCash'] = $ccProofCash->offsetExists($eCash['id']) ? $ccProofCash[$eCash['id']] : new \Collection();
		}

		if($cCashMirror->empty()) {
			return;
		}

		$cashflowIds = [];

		foreach($cCashMirror as $eCash) {
			$cashflowIds[] = $eCash['cashflow']['id'];
		}

		$cCashflow = \bank\CashflowLib::getByIds($cashflowIds, ['id', 'proofStatus', 'proofReason', 'proofReasonText'], index: 'id');
		CashflowLib::fillCashflows($cCashflow);

		foreach($cCashMirror as $eCash) {
			$eCash['cashflow'] = $cCashflow[$eCash['cashflow']['id']];
		}

	}

	/**
	 * Les justificatifs proposés au rattachement de cette ligne, depuis elle (CL-16). Sans recherche,
	 * aucun : seules les suggestions de la lecture se proposent d'office (PA-1).
	 */
	public static function getProofs(\cash\Cash $eCash, \Search $search, array $excluded = [], bool $expanded = FALSE): \Collection {

		if($search->get('text') === '') {
			return new \Collection();
		}

		$sign = CandidateLib::getCashSign($eCash);
		$default = $expanded ? NULL : CandidateLib::getProofDefaultSql($sign);

		$cProof = ProofLib::getAttachable(self::getLinkedSql($eCash), $search, $excluded, $default, CandidateLib::getProofSortSql($eCash['amountIncludingVat'], $eCash['date']));

		CandidateLib::fillProofs($cProof, $sign);

		return $cProof;

	}

	public static function getLinkedSql(\cash\Cash $eCash): \Sql {

		return new CashModel()
			->whereCash($eCash)
			->whereProof(new \Sql('m1.id'))
			->existsSql();

	}

	/**
	 * Une ligne justifiée ne porte plus de marque (R-25), comme une opération bancaire
	 * (`CashflowLib::create()`).
	 */
	public static function create(Cash $e): void {

		$e->expects(['proof', 'cash']);

		Cash::model()->beginTransaction();

			// Lu avant la trace de ce rattachement : un bulletin de paie ne se range qu'au premier (`ProofLib::filePayslip()`)
			$isFirstAttach = (\securing\LogLib::existsByProof($e['proof'], \securing\LogSetting::EVENT_PROOF_ATTACH) === FALSE);

			parent::create($e);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_ATTACH, $e);

			\cash\CashLib::updateProofStatus(new \cash\Cash([
				'id' => $e['cash']['id'],
				'proofStatus' => NULL,
			]));

			\cash\CashLib::unmarkWithoutProof(new \cash\Cash([
				'id' => $e['cash']['id'],
			]));

			SuggestionLib::acceptLink(new Suggestion([
				'proof' => $e['proof'],
				'source' => Suggestion::CASH,
				'cashflow' => new \bank\Cashflow(),
				'cash' => $e['cash'],
				'hash' => NULL,
			]));

			SuggestionLib::deleteProposedByProof($e['proof']);
			SuggestionLib::deleteByCash($e['cash'], Suggestion::PROPOSED);

			// Le libellé de la ligne rattachée peut confirmer le nom lu resté douteux
			ReadLib::confirmThirdPartyName($e['proof']);

			WritingLib::updateMissingDocument($e['proof'], OperationLib::getGroupsByCash($e['cash'])->getKeys());

			if($isFirstAttach) {
				ProofLib::filePayslip($e['proof']);
			}

			MatchLib::push(\structure\Structure::getConnected());

		Cash::model()->commit();

	}

	/**
	 * `$deleteCopiedDocument` à FALSE quand le justificatif suit sa ligne vers une opération bancaire
	 * (`moveToCashflow()`), où il justifie encore, ou quand la ligne part avec ses rattachements
	 * (`deleteByCash()`) : ce n'est pas un détachement.
	 */
	public static function delete(Cash $e, bool $deleteCopiedDocument = TRUE): void {

		$e->expects(['id', 'proof', 'cash']);

		Cash::model()->beginTransaction();

			parent::delete($e);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_DETACH, $e);

			if($deleteCopiedDocument) {
				WritingLib::deleteCopiedDocument($e['proof'], OperationLib::getGroupsByCash($e['cash'])->getKeys(), Cash::model()->select('proof')->whereCash($e['cash'])->getColumn('proof'));
			}

			SuggestionLib::rejectLink(new Suggestion([
				'proof' => $e['proof'],
				'source' => Suggestion::CASH,
				'cash' => $e['cash'],
				'cashflow' => new \bank\Cashflow(),
				'hash' => NULL,
			]));

			SuggestionLib::matchProof($e['proof']);
			MatchLib::push(\structure\Structure::getConnected());

		Cash::model()->commit();

	}

	/**
	 * Une ligne de caisse que le rapprochement fait reflet d'une opération bancaire
	 * (`SuggestionLib::associateExisting()`) ne se justifie plus elle-même (R-18) : ses justificatifs
	 * passent à l'opération, qui garde les siens, sans doublon. Sa marque passe à l'opération si
	 * celle-ci n'a ni marque ni justificatif, et tombe sinon. Appelée dans la transaction du
	 * rapprochement.
	 */
	public static function moveToCashflow(\cash\Cash $eCash, \bank\Cashflow $eCashflow): void {

		$eCash = \cash\CashLib::getById($eCash, ['id', 'proofStatus', 'proofReason', 'proofReasonText']);
		$eCashflow = \bank\CashflowLib::getById($eCashflow, ['id', 'proofStatus']);

		$cProofCash = self::getByCash($eCash);
		$cProofCashflow = CashflowLib::getByCashflow($eCashflow);

		$keepStatus = (
			$eCash['proofStatus'] !== NULL and
			$eCashflow['proofStatus'] === NULL and
			$cProofCashflow->empty() and
			$cProofCash->empty()
		);

		$proofIds = $cProofCashflow->getColumnCollection('proof')->getIds();

		Cash::model()->beginTransaction();

			foreach($cProofCash as $eProofCash) {

				if(in_array($eProofCash['proof']['id'], $proofIds) === FALSE) {

					CashflowLib::create(new Cashflow([
						'proof' => $eProofCash['proof'],
						'cashflow' => $eCashflow,
					]));

				}

				self::delete($eProofCash, deleteCopiedDocument: FALSE);

			}

			if($keepStatus) {
				$eCashflow['proofStatus'] = $eCash['proofStatus'];
				$eCashflow['proofReason'] = $eCash['proofReason'];
				$eCashflow['proofReasonText'] = $eCash['proofReasonText'];
				\bank\CashflowLib::update($eCashflow, ['proofStatus']);
			}

			if($eCash['proofStatus'] !== NULL) {
				$eCash['proofStatus'] = NULL;
				\cash\CashLib::updateProofStatus($eCash);
			}

			SuggestionLib::deleteByCash($eCash);

		Cash::model()->commit();

	}

	public static function deleteByCash(\cash\Cash $eCash): void {

		$cProofCash = Cash::model()
			->select([
				'id',
				'proof' => Proof::getNameSelection(),
				'cash' => [
					'description', 'date', 'amountIncludingVat', 'type',
					'register' => ['color', 'paymentMethod' => ['name']],
				],
			])
			->whereCash($eCash)
			->getCollection();

		foreach($cProofCash as $eProofCash) {
			self::delete($eProofCash, deleteCopiedDocument: FALSE);
		}

		SuggestionLib::deleteByCash($eCash);

	}

}
?>
