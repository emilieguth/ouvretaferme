<?php
namespace proof;

class SuggestionLib extends SuggestionCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['proof', 'source', 'cashflow', 'cash', 'hash'];
	}

	public static function getByProof(Proof $eProof): \Collection {

		return Suggestion::model()
			->select(['id', 'source', 'cashflow', 'cash', 'hash', 'status'])
			->whereProof($eProof)
			->getCollection();

	}

	public static function getByProofWithTargets(Proof $eProof): \Collection {

		$cSuggestion = Suggestion::model()
			->select(['id', 'source', 'hash', 'status', 'createdAt'] + self::getTargetSelection())
			->whereProof($eProof)
			->sort(['id' => SORT_ASC])
			->getCollection();

		self::fillOperations($cSuggestion);

		return $cSuggestion;

	}

	public static function getProposedById(Proof $eProof, int $id): Suggestion {

		return Suggestion::model()
			->select(['id', 'proof', 'source', 'cashflow', 'cash', 'hash', 'status'])
			->whereId($id)
			->whereProof($eProof)
			->whereStatus(Suggestion::PROPOSED)
			->get();

	}

	/**
	 * Les propositions encore ouvertes parmi `$ids`, cochées dans la barre de sélection de la page des
	 * rapprochements. Celles qui se sont fermées depuis l'affichage n'y sont plus, et ne se rapprochent
	 * ni ne s'écartent deux fois.
	 */
	public static function getProposedByIds(array $ids): \Collection {

		if($ids === []) {
			return new \Collection();
		}

		return Suggestion::model()
			->select(['id', 'proof' => ['status'], 'source', 'cashflow', 'cash', 'hash', 'status'])
			->whereId('IN', $ids)
			->whereStatus(Suggestion::PROPOSED)
			->getCollection(index: 'id');

	}

	public static function getProposedByCashflow(\bank\Cashflow $eCashflow): \Collection {

		return Suggestion::model()
			->select(['id', 'proof' => Proof::getLinkSelection()])
			->whereSource(Suggestion::CASHFLOW)
			->whereCashflow($eCashflow)
			->whereStatus(Suggestion::PROPOSED)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	public static function getProposedByCash(\cash\Cash $eCash): \Collection {

		return Suggestion::model()
			->select(['id', 'proof' => Proof::getLinkSelection()])
			->whereSource(Suggestion::CASH)
			->whereCash($eCash)
			->whereStatus(Suggestion::PROPOSED)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Les justificatifs qui restent à rattacher, ou dont une échéance reste à régler, et ont une proposition de l'une de ces sources, avec ce
	 * que lit `getCriteria()` : leurs propositions se posent ensuite par `fillProofs()`, comme sur la
	 * fiche. Un justificatif rangé ou document d'une immobilisation garde ses propositions, qui servent à sa fiche,
	 * mais n'attend plus rien : sa ligne ne porte pas de marque, et la page des rapprochements l'écarte de
	 * même (`ProofLib::fillListAfterLinks()`).
	 */
	public static function getProposedBySource(array $sources): \Collection {

		// La sous-requête balaie la table, sans index qui la serve : ni la source ni l'état ne sont
		// sélectifs, et un rattachement efface les propositions en attente de son justificatif
		// (`deleteProposedByProof()`) : seuls les justificatifs à traiter en gardent, avec ceux dont une
		// échéance se règle encore (`isCandidate()`)
		// `attached` pour « Corriger » de la page des rapprochements (`Proof::acceptCorrect()`) : la requête
		// part de la table des justificatifs, où il cite `m1.id` sans risque
		return Proof::model()
			->select(Proof::getLinkSelection() + ['attached' => ProofLib::getAttachedSql()])
			->whereStatus(Proof::ACTIVE)
			->or(
				fn() => $this->where(ProofLib::getTodoSql()),
				fn() => $this->where(ProofLib::getInstallmentsSql()),
			)
			->whereId('IN', new SuggestionModel()
				->select('proof')
				->whereSource('IN', $sources)
				->whereStatus(Suggestion::PROPOSED)
				->getSql())
			->getCollection(index: 'id');

	}

	/**
	 * Parmi les propositions d'un justificatif, celles de la page des rapprochements : une opération
	 * bancaire ou une ligne de caisse, que la page prend pour pivot, et au moins l'indice sous lequel la
	 * préaccounting ne propose rien (`CONFIDENCE_MIN`), pour que les deux sources y aient le même plancher.
	 * Un groupe d'écritures n'a pas d'opération sous laquelle se ranger : il se rapproche depuis la fiche.
	 */
	public static function filterReconciliate(\Collection $cSuggestion): \Collection {

		return $cSuggestion->find(fn(Suggestion $eSuggestion) => (
			in_array($eSuggestion['source'], [Suggestion::CASHFLOW, Suggestion::CASH], TRUE) and
			$eSuggestion['confidence'] >= \preaccounting\SuggestionLib::CONFIDENCE_MIN
		));

	}

	public static function fillProofs(\Collection $cProof): void {

		if($cProof->empty()) {
			return;
		}

		$ccSuggestion = Suggestion::model()
			->select(['id', 'proof', 'source', 'hash'] + self::getTargetSelection())
			->whereProof('IN', $cProof->getIds())
			->whereStatus(Suggestion::PROPOSED)
			->sort(['id' => SORT_ASC])
			->getCollection(index: ['proof', 'id']);

		self::fillOperations($ccSuggestion);

		CandidateLib::fillSuggestionsCovered($ccSuggestion->find(depth: 2, clone: FALSE));

		foreach($cProof as $eProof) {

			$eProof['cSuggestion'] = $ccSuggestion->offsetExists($eProof['id']) ? $ccSuggestion[$eProof['id']] : new \Collection();

			self::fillConfidence($eProof);

		}

		SuggestionLib::fillAttachable($cProof);

	}

	/**
	 * Pose l'indice de chaque proposition du justificatif, puis les range comme le rapprochement
	 * bancaire, la plus sûre en tête. L'indice se calcule sur les cibles chargées, donc le tri ne peut
	 * pas se poser dans la requête.
	 */
	public static function fillConfidence(Proof $eProof): void {

		foreach($eProof['cSuggestion'] as $eSuggestion) {
			self::fillCriteria($eProof, $eSuggestion);
		}

		$eProof['cSuggestion']->sort(['confidence' => SORT_DESC, 'days' => SORT_ASC, 'id' => SORT_ASC]);

	}

	/**
	 * Pose sur une proposition ses critères et son indice, qu'elle soit écrite ou qu'elle note une ligne
	 * de la liste à la main (`CandidateLib::fillConfidence()`) : les deux écrans lisent la même règle.
	 */
	public static function fillCriteria(Proof $eProof, Suggestion $eSuggestion): void {

		$criteria = self::getCriteria($eProof, $eSuggestion);

		$eSuggestion['reason'] = $criteria['reason'];
		$eSuggestion['dateClose'] = $criteria['dateClose'];
		$eSuggestion['days'] = $criteria['days'];
		$eSuggestion['datePurchase'] = $criteria['datePurchase'];
		$eSuggestion['installment'] = $criteria['installment'];
		$eSuggestion['confidence'] = self::computeConfidence($criteria);

	}

	/**
	 * Pose sur chaque proposition d'un groupe d'écritures le résumé du groupe, sous `eOperation`. Un
	 * groupe se désigne par son `hash`, que rien en base ne délègue : il se lit à part, en une requête
	 * pour toute la collection, à plat ou indexée par justificatif.
	 */
	public static function fillOperations(\Collection $cSuggestion): void {

		$cSuggestionOperation = $cSuggestion->find(fn(Suggestion $eSuggestion) => $eSuggestion['source'] === Suggestion::OPERATION, depth: $cSuggestion->getDepth(), clone: FALSE);

		$cOperation = OperationLib::getSuggestedGroupsByHash(array_values(array_unique($cSuggestionOperation->getColumn('hash'))));

		// Un groupe corrigé après sa proposition peut mêler débits et crédits sur ses lignes porteuses et
		// n'avoir plus de sens : son montant signé est alors nul.
		foreach($cOperation as $eOperation) {
			$eOperation['signedAmount'] = ($eOperation['sign'] === NULL) ? 0.0 : $eOperation['sign'] * $eOperation['amount'];
		}

		foreach($cSuggestionOperation as $eSuggestion) {
			$eSuggestion['eOperation'] = $cOperation->offsetExists($eSuggestion['hash']) ? $cOperation[$eSuggestion['hash']] : new \journal\Operation();
		}

	}

	public static function getChecked(\Collection $cSuggestion): \Collection {

		return ($cSuggestion->count() === 1) ? $cSuggestion : new \Collection();

	}

	/** Les identifiants des cibles de cette source, ou leurs `hash` pour les groupes d'écritures. */
	public static function getTargetIds(\Collection $cSuggestion, string $source): array {

		$cSuggestionSource = $cSuggestion->find(fn(Suggestion $eSuggestion) => $eSuggestion['source'] === $source);

		return match($source) {
			Suggestion::CASHFLOW => $cSuggestionSource->getColumnCollection('cashflow')->getIds(),
			Suggestion::CASH => $cSuggestionSource->getColumnCollection('cash')->getIds(),
			Suggestion::OPERATION => array_values($cSuggestionSource->getColumn('hash')),
		};

	}


	private static function getTargetSelection(): array {

		return [
			'cashflow' => ['date', 'amount', 'memo', 'name', 'type', 'status', 'proofStatus', 'proofReason', 'suggestedThirdParty', 'suggestedMethod' => ['fqn']],
			'cash' => ['register' => ['color', 'paymentMethod' => ['fqn']], 'position', 'date', 'amountIncludingVat', 'description', 'source', 'type', 'status', 'proofStatus', 'proofReason'],
		];

	}

	public static function reject(Suggestion $e): void {

		$e['status'] = Suggestion::REJECTED;

		self::update($e, ['status']);

		// La cible rejetée peut revenir à un autre justificatif, qui l'avait perdue au profit de celui-ci
		MatchLib::push(\structure\Structure::getConnected());

	}

	/**
	 * Les rattachements que des propositions demandent, construits par `build()` comme ceux d'un geste,
	 * dans la collection de leur source et dans l'ordre où `ProofLib::attach()` les attend.
	 */
	public static function buildLinks(\Collection $cSuggestion): array {

		$cProofCashflow = new \Collection();
		$cProofCash = new \Collection();
		$cProofOperation = new \Collection();

		foreach($cSuggestion as $eSuggestion) {

			[$cLink, $eLink, $target, $value] = match($eSuggestion['source']) {
				Suggestion::CASHFLOW => [$cProofCashflow, new Cashflow(), 'cashflow', $eSuggestion['cashflow']['id']],
				Suggestion::CASH => [$cProofCash, new Cash(), 'cash', $eSuggestion['cash']['id']],
				Suggestion::OPERATION => [$cProofOperation, new Operation(), 'hash', $eSuggestion['hash']],
			};

			$eLink->build(['proof', $target], ['proof' => $eSuggestion['proof']['id'], $target => $value], new \PropertyList('create'));

			$cLink[] = $eLink;

		}

		return [$cProofCashflow, $cProofCash, $cProofOperation];

	}

	/**
	 * Le rattachement que la recherche avait proposé garde sa proposition, marquée acceptée, quel que soit
	 * le geste qui l'a fait : le registre distingue ainsi un rapprochement automatique conservé d'un
	 * rapprochement à la main. À appeler à la création du lien, avant d'effacer les propositions encore
	 * ouvertes du justificatif.
	 */
	public static function acceptLink(Suggestion $e): void {

		$eSuggestionProposed = Suggestion::model()
			->select(['id'])
			->whereProof($e['proof'])
			->whereSource($e['source'])
			->whereCashflow($e['cashflow'], if: $e['source'] === Suggestion::CASHFLOW)
			->whereCash($e['cash'], if: $e['source'] === Suggestion::CASH)
			->whereHash($e['hash'], if: $e['source'] === Suggestion::OPERATION)
			->whereStatus(Suggestion::PROPOSED)
			->get();

		if($eSuggestionProposed->notEmpty()) {
			$eSuggestionProposed['status'] = Suggestion::ACCEPTED;
			self::update($eSuggestionProposed, ['status']);
		}

	}

	/** Écarte des propositions d'un seul geste, puis relance la recherche une fois pour toutes, comme `reject()`. */
	public static function rejectCollection(\Collection $cSuggestion): void {

		if($cSuggestion->empty()) {
			return;
		}

		Suggestion::model()->beginTransaction();

			foreach($cSuggestion as $eSuggestion) {
				$eSuggestion['status'] = Suggestion::REJECTED;
				self::update($eSuggestion, ['status']);
			}

		Suggestion::model()->commit();

		MatchLib::push(\structure\Structure::getConnected());

	}

	public static function rejectLink(Suggestion $e): void {

		$eSuggestionExisting = Suggestion::model()
			->select(['id', 'status'])
			->whereProof($e['proof'])
			->whereSource($e['source'])
			->whereCashflow($e['cashflow'], if: $e['source'] === Suggestion::CASHFLOW)
			->whereCash($e['cash'], if: $e['source'] === Suggestion::CASH)
			->whereHash($e['hash'], if: $e['source'] === Suggestion::OPERATION)
			->get();

		if($eSuggestionExisting->empty()) {

			$e['status'] = Suggestion::REJECTED;
			self::create($e);

		} else if(in_array($eSuggestionExisting['status'], [Suggestion::PROPOSED, Suggestion::ACCEPTED], TRUE)) {
			self::reject($eSuggestionExisting);
		}

	}

	public static function deleteByProof(Proof $eProof): void {

		self::deleteCollection(
			Suggestion::model()
				->select('id')
				->whereProof($eProof)
				->getCollection()
		);

	}

	public static function deleteProposedByProof(Proof $eProof): void {

		self::deleteCollection(
			Suggestion::model()
				->select('id')
				->whereProof($eProof)
				->whereStatus(Suggestion::PROPOSED)
				->getCollection()
		);

	}

	public static function deleteByCashflow(\Collection $cCashflow, ?string $status = NULL): void {

		if($cCashflow->empty()) {
			return;
		}

		self::deleteCollection(
			Suggestion::model()
				->select('id')
				->whereSource(Suggestion::CASHFLOW)
				->whereCashflow('IN', $cCashflow->getIds())
				->whereStatus($status, if: $status !== NULL)
				->getCollection()
		);

	}

	public static function deleteByCash(\cash\Cash $eCash, ?string $status = NULL): void {

		self::deleteCollection(
			Suggestion::model()
				->select('id')
				->whereSource(Suggestion::CASH)
				->whereCash($eCash)
				->whereStatus($status, if: $status !== NULL)
				->getCollection()
		);

	}

	public static function deleteByHash(string $hash, ?string $status = NULL): void {

		self::deleteCollection(
			Suggestion::model()
				->select('id')
				->whereSource(Suggestion::OPERATION)
				->whereHash($hash)
				->whereStatus($status, if: $status !== NULL)
				->getCollection()
		);

	}

	/**
	 * Suit un groupe d'écritures recréé sous un autre hash, propositions et rejets compris. Un groupe
	 * supprimé (`$hashNew` à NULL) n'est plus une cible : ses propositions et ses rejets partent avec lui.
	 */
	public static function replaceHash(string $hash, ?string $hashNew): void {

		if($hashNew === NULL) {
			self::deleteByHash($hash);
			return;
		}

		$cSuggestion = Suggestion::model()
			->select('id')
			->whereSource(Suggestion::OPERATION)
			->whereHash($hash)
			->getCollection();

		foreach($cSuggestion as $eSuggestion) {

			$eSuggestion['hash'] = $hashNew;

			self::update($eSuggestion, ['hash']);

		}

	}

	private static function deleteCollection(\Collection $cSuggestion): void {

		foreach($cSuggestion as $eSuggestion) {
			self::delete($eSuggestion);
		}

	}

	/*
	 * Les opérations bancaires, les lignes de caisse et les groupes d'écritures saisis à la main proposés
	 * pour un justificatif lu (lot 2, L2c, R-13 à R-16d). Une proposition ne rattache rien : elle se rattache d'un geste, ou se rejette par
	 * « Ignorer », sur la fiche du justificatif comme dans le panneau de l'opération, et un rejet tient à
	 * toutes les recomparaisons.
	 *
	 * Deux entrées calculent les propositions :
	 * - `matchProof()`, synchrone, à chaque écriture d'une propriété dont elles dépendent
	 *   (`ProofLib::update()`, lecture comprise) et à chaque détachement ;
	 * - `matchStructure()`, par la tâche `proof.match`, quand une opération, une ligne de caisse ou une
	 *   écriture arrive ou change : une seule requête par source pour tous les justificatifs de la structure.
	 *
	 * Pas d'index sur `amount` ni sur `date` (décidé le 06/10) : la requête par `amount IN (…)` lit la
	 * table, une fois par tâche.
	 */

	/** Les propriétés du justificatif dont dépendent ses propositions : en écrire une les recalcule. */
	const PROPERTIES = ['status', 'reading', 'edited', 'direction', 'nature', 'amount', 'amountDueForPayment', 'installments', 'date', 'dueDate', 'currency', 'thirdParty', 'thirdPartyName', 'number', 'paymentMethod'];

	/**
	 * La fenêtre de dates d'une opération autour de la date du justificatif (R-13a, R-13b). Un ticket se
	 * paie au passage en caisse, sa fenêtre est celle d'un débit de carte (`DAYS_PURCHASE`) ; une facture
	 * se règle plus tard, jusqu'à son échéance quand elle en porte une.
	 */
	const DAYS_BEFORE = 7;
	const DAYS_AFTER = 30;
	const DAYS_AFTER_RECEIPT = self::DAYS_PURCHASE;
	const DAYS_AFTER_DUE = 7;
	/** Une échéance lue au-delà est tenue pour mal lue (une année fausse) et ne compte pas (R-13f). */
	const DAYS_DUE_MAX = 90;
	/**
	 * Jusqu'où, après la date du justificatif, une opération bancaire de son montant exact dont le libellé
	 * porte son numéro se propose encore (`isInNumberWindow()`), quelle que soit sa nature : une pièce réglée
	 * tard, sans échéance lue, se reconnaît alors à son numéro (décidé le 2026-11-13).
	 */
	const DAYS_AFTER_NUMBER = 90;
	/**
	 * La fenêtre, autour de la date du justificatif, d'une opération bancaire qui porte son montant exact et
	 * son tiers, suggéré ou nommé dans son libellé (`isInThirdPartyWindow()`), avant comme après : une
	 * facture payée à la commande se règle avant d'être émise. Les deux critères sont exigés, chacun seul confondant les factures voisines d'un
	 * même tiers ou les paiements d'un même montant (décidé le 2026-11-15).
	 */
	const DAYS_THIRD_PARTY = 30;
	/**
	 * L'écart en centimes qu'une opération bancaire peut avoir avec le justificatif quand aucune ne porte son
	 * montant exact (`isCentApart()`) : un arrondi de la banque ou du fournisseur, admis seulement sur
	 * l'opération du tiers du justificatif et dans sa fenêtre. Au-delà d'un centime, des factures ou des
	 * mois voisins d'un même tiers se confondent (décidé le 2026-11-14).
	 */
	const CENTS_GAP = 1;

	/**
	 * L'écart de dates qui compte encore un point à l'indice (R-V2a-7) : jusqu'à `DAYS_DATE` jours avant
	 * la pièce ou autour de l'échéance, et jusqu'à `DAYS_DATE_AFTER` jours après la pièce, une facture se
	 * payant après sa date bien plus souvent qu'avant.
	 */
	const DAYS_DATE = 7;
	const DAYS_DATE_AFTER = 15;

	/** Combien de jours avant l'opération bancaire peut tomber la date d'achat écrite dans son libellé (R-V2a-8). */
	const DAYS_PURCHASE = 10;

	/**
	 * Un solde initial ou sa correction, un ajustement de solde ou un mouvement privé ne règle aucune facture : ils
	 * ne sont jamais proposés.
	 */
	const CASH_SOURCES_EXCLUDED = [...\cash\CashSetting::SOURCES_OUTSIDE_ACCOUNTING, \cash\Cash::BALANCE, \cash\Cash::PRIVATE];

	private static function getCandidateSelection(): array {

		return array_merge(['id', 'fileName', 'thirdPartyNameDoubtful', 'folder', 'createdAt', 'attached' => ProofLib::getAttachedSql()], self::PROPERTIES);

	}

	/**
	 * Un justificatif se propose s'il est actif, lu ou complété à la main (planche 14), sans
	 * rattachement, en euros, daté, et d'un montant non nul (CL-17, CL-21). Une pièce soldée par son
	 * acompte, au reste de 0 €, se propose sur son TTC (`Proof::getAmountCompared()`), le paiement à
	 * retrouver étant celui de l'acompte (décidé le 2026-12-13). Un autre document ne se
	 * propose pas (`Proof::isOther()`), ni un relevé bancaire (`Proof::isBankStatement()`). Une devise que la lecture
	 * n'a pas trouvée vaut euro, comme dans le reste du produit : CL-17 ne joue que sur une devise lue
	 * autre (R-16b).
	 *
	 * Une date lue à plus d'un an de son dépôt ne l'écarte pas : seules les cibles qui confirment son
	 * année lui restent (`isDateRetained()`).
	 *
	 * Un justificatif qui porte ses échéances (`Proof::getInstallments()`) se règle échéance par échéance :
	 * rattaché à la première, il reste candidat pour les suivantes, sauf rangé dans un dossier, où la
	 * structure le tient pour traité. Un échéancier sans échéances confirmées ne se propose pas : son total
	 * ne règle aucun paiement.
	 */
	public static function isCandidate(Proof $eProof): bool {

		$eProof->expects(['createdAt', 'attached', 'folder', ...self::PROPERTIES]);

		$installments = $eProof->getInstallments();

		if(
			$eProof['status'] !== Proof::ACTIVE or
			$eProof->hasValues() === FALSE or
			$eProof->isOther() or
			$eProof->isBankStatement() or
			($eProof->isPaymentSchedule() and $installments === NULL) or
			($eProof['attached'] and ($installments === NULL or $eProof['folder'] !== NULL)) or
			($eProof['currency'] !== NULL and $eProof['currency'] !== 'EUR') or
			$eProof['date'] === NULL or
			$eProof['amount'] === NULL or
			self::getCents($eProof->getAmountCompared()) === 0
		) {
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Une date lue à plus d'un an de son dépôt n'est pas retenue (CL-22), l'année étant sans doute mal
	 * lue : seule une cible qui la confirme se propose (`isYearConfirmed()`). Une date saisie à la main
	 * l'est toujours : c'est celle d'une structure qui rattrape un exercice passé (G3-5).
	 */
	private static function isDateRetained(Proof $eProof): bool {

		if($eProof['edited']->value(Proof::DATE)) {
			return TRUE;
		}

		$deposit = substr($eProof['createdAt'], 0, 10);

		return (
			$eProof['date'] >= date('Y-m-d', strtotime($deposit.' - 1 year')) and
			$eProof['date'] <= date('Y-m-d', strtotime($deposit.' + 1 year'))
		);

	}

	/**
	 * La cible confirme-t-elle l'année lue sur le justificatif ? Elle règle au centime son montant dû
	 * (`Proof::getAmountCompared()`), par son reste quand elle est couverte en partie, et tombe dans sa fenêtre
	 * (`getWindow()`) : un montant exact à la date lue ne se rencontre pas par hasard une autre année
	 * (décidé le 2026-12-12). La fenêtre du numéro ou du tiers et l'écart d'un centime, plus lâches, ne la
	 * confirment pas, ni une échéance, sauf celle qui égale le montant dû. Le sens se juge avant, par l'appelant. Une dépense de caisse n'est
	 * proposée qu'à ces deux conditions (`filterCashes()`), et confirme donc toujours.
	 */
	private static function isYearConfirmed(Proof $eProof, float $amount, string $date): bool {

		return (
			self::getCents(abs($amount)) === self::getCents(abs($eProof->getAmountCompared())) and
			self::isInWindow($eProof, $date)
		);

	}

	/**
	 * Recalcule les propositions d'un justificatif, dans la transaction de l'écriture qui l'appelle : il
	 * garde ses meilleures (R-V2a-6), sans regarder ce que les autres justificatifs se voient proposer.
	 * Seule la tâche répartit une opération entre plusieurs justificatifs (R-V2a-9) : faite ici, la
	 * répartition lirait et verrouillerait tous les justificatifs de la structure dans la transaction de
	 * l'appelant, à chaque lecture. Jusqu'à son passage, une opération peut donc rester proposée à deux
	 * justificatifs, et `filterAttachable()` refuse alors de la rattacher d'un geste.
	 *
	 * Un justificatif qui ne se propose plus perd ses propositions, et garde ses rejets pour une
	 * restauration : la tâche rend ses opérations aux autres.
	 */
	public static function matchProof(Proof $eProof): void {

		$eProof = Proof::model()
			->select(self::getCandidateSelection())
			->whereId($eProof)
			->get();

		if(self::isCandidate($eProof) === FALSE) {

			SuggestionLib::deleteProposedByProof($eProof);

		} else {

			$retained = self::getRetained(new \Collection([$eProof['id'] => $eProof]));

			self::synchronize($eProof, $retained[$eProof['id']] ?? []);

		}

		// Une opération proposée ou rattachée peut confirmer le nom lu resté douteux
		if($eProof['thirdPartyNameDoubtful'] !== NULL) {
			ReadLib::confirmThirdPartyName($eProof);
		}

		MatchLib::push(\structure\Structure::getConnected());

	}

	/**
	 * Recompare tous les justificatifs de la structure à ses opérations et lignes de caisse (R-14), puis
	 * répartit les opérations entre eux (`assign()`). Chaque écriture relit le justificatif sous verrou :
	 * une correction passée entre-temps a déjà fait son propre calcul, et le nôtre, fait sur ses valeurs
	 * d'avant, est abandonné.
	 *
	 * Rend faux quand la répartition a vieilli pendant le calcul et doit se refaire : une écriture
	 * abandonnée, un rejet tombé sur une proposition retenue (`synchronize()`), ou une proposition créée
	 * par un `matchProof()` passé pendant la tâche, qui se voit au-dessus de `$lastSuggestion`, le plus
	 * grand identifiant lu avant elle (`getLastSuggestion()`). La file absorbe une poussée qui arrive
	 * pendant que la tâche tourne : sans ce témoin, l'opération resterait proposée à deux justificatifs
	 * jusqu'à une poussée sans rapport. Deux `matchProof()` concurrents qui valident leurs identifiants
	 * dans le désordre peuvent lui échapper : la fenêtre est celle, acceptée, d'une écriture entre la
	 * lecture du justificatif et la fin de la tâche, que la poussée suivante corrige.
	 */
	public static function matchStructure(int $lastSuggestion): bool {

		$cProof = self::getCandidates();

		if($cProof->empty()) {
			return TRUE;
		}

		$retained = self::getRetained($cProof);

		$stable = TRUE;
		$suggestions = [];

		foreach($cProof as $eProof) {

			$created = self::write($eProof, $retained[$eProof['id']] ?? []);

			if($created === NULL) {
				$stable = FALSE;
			} else {
				$suggestions = array_merge($suggestions, $created);
			}

		}

		if(
			Suggestion::model()
				->whereId('>', $lastSuggestion)
				->whereId('NOT IN', $suggestions, if: $suggestions !== [])
				->exists()
		) {
			$stable = FALSE;
		}

		return $stable;

	}

	/** Les justificatifs que la tâche recompare : à traiter, ou portant des échéances, et qui se proposent (`isCandidate()`). */
	private static function getCandidates(): \Collection {

		return Proof::model()
			->select(self::getCandidateSelection())
			->whereStatus(Proof::ACTIVE)
			->or(
				fn() => $this->where(ProofLib::getTodoSql()),
				fn() => $this->where(ProofLib::getInstallmentsSql()),
			)
			->getCollection(index: 'id')
			->find(fn(Proof $eProof) => self::isCandidate($eProof));

	}

	/** La répartition des cibles entre ces justificatifs, sans l'écrire (`assign()`). */
	private static function getRetained(\Collection $cProof): array {

		return self::assign(self::getPairs($cProof, self::getCashflows($cProof), self::getCashes($cProof), self::getOperations($cProof)));

	}

	/**
	 * Le nombre de justificatifs que `matchStructure()` réécrirait dans la structure connectée : ceux dont
	 * la répartition, refaite sur les règles du moment, ne retient pas exactement les propositions en
	 * attente qu'ils portent. La reprise d'une règle d'indice s'en sert pour ne recomparer que les
	 * structures qui en portent, et sa vérification pour dire ce qui reste, l'indice ne se stockant pas.
	 * Une proposition rejetée ne compte pas, la répartition l'écartant comme la tâche.
	 */
	public static function countProposedToReassign(): int {

		$cProof = self::getCandidates();

		if($cProof->empty()) {
			return 0;
		}

		$retained = self::getRetained($cProof);

		$cSuggestion = Suggestion::model()
			->select(['proof', 'source', 'cashflow', 'cash', 'hash'])
			->whereProof('IN', $cProof->getIds())
			->whereStatus(Suggestion::PROPOSED)
			->getCollection();

		$proposed = [];

		foreach($cSuggestion as $eSuggestion) {
			$proposed[$eSuggestion['proof']['id']][] = self::getTargetKey($eSuggestion);
		}

		$count = 0;

		foreach($cProof as $eProof) {

			$targetsRetained = array_column($retained[$eProof['id']] ?? [], 'target');
			$targetsProposed = $proposed[$eProof['id']] ?? [];

			sort($targetsRetained);
			sort($targetsProposed);

			if($targetsRetained !== $targetsProposed) {
				$count++;
			}

		}

		return $count;

	}

	/**
	 * Le nombre de propositions en attente des justificatifs à traiter de la structure connectée que leur
	 * fenêtre n'admet plus (R-13d) : la reprise d'une fenêtre resserrée s'en sert pour ne recomparer que les
	 * structures qui en portent, et sa vérification pour dire ce qui reste. Un groupe d'écritures
	 * supprimé depuis sa proposition n'a plus de date et n'est pas compté, la recomparaison le retire
	 * de toute façon.
	 */
	public static function countProposedOutOfWindow(): int {

		// Les justificatifs que recalcule `matchStructure()`, et eux seuls : un justificatif rangé ou
		// document d'une immobilisation garde ses propositions, la reprise n'a pas à les compter. Deux
		// requêtes, `getTodoSql()` nommant ses alias et ne se citant donc pas par `getSql()`.
		$proofs = Proof::model()
			->whereStatus(Proof::ACTIVE)
			->where(ProofLib::getTodoSql())
			->getColumn('id');

		if($proofs === []) {
			return 0;
		}

		$cSuggestion = Suggestion::model()
			->select([
				'source', 'hash',
				'proof' => ['date', 'nature', 'dueDate', 'edited', 'amount', 'installments', 'number', 'thirdParty', 'thirdPartyName'],
				'cashflow' => ['date', 'memo', 'name', 'suggestedThirdParty'],
				'cash' => ['date'],
			])
			->whereStatus(Suggestion::PROPOSED)
			->whereProof('IN', $proofs)
			->getCollection();

		self::fillOperations($cSuggestion);

		return $cSuggestion
			->find(function(Suggestion $eSuggestion) {

				$date = match($eSuggestion['source']) {
					Suggestion::CASHFLOW => $eSuggestion['cashflow']['date'],
					Suggestion::CASH => $eSuggestion['cash']['date'],
					Suggestion::OPERATION => $eSuggestion['eOperation']->empty() ? NULL : $eSuggestion['eOperation']['date'],
				};

				return (
					$date !== NULL and
					self::isInWindow($eSuggestion['proof'], $date) === FALSE and
					(
						$eSuggestion['source'] !== Suggestion::CASHFLOW or (
							self::isInNumberWindow($eSuggestion['proof'], $eSuggestion['cashflow']) === FALSE and
							self::isInThirdPartyWindow($eSuggestion['proof'], $eSuggestion['cashflow']) === FALSE
						)
					)
				);

			})
			->count();

	}

	/**
	 * Les paires d'un justificatif et d'une cible qui le règle, chacune avec son indice et son écart de
	 * dates, sans celles que l'utilisateur a rejetées : un rejet rend l'opération aux autres justificatifs.
	 * L'indice se calcule comme à la lecture (`fillConfidence()`), pour que l'écran montre celui qui a
	 * décidé.
	 *
	 * @return array<array{eProof: Proof, eSuggestion: Suggestion, target: string, confidence: int, days: int, centApart: bool}>
	 */
	private static function getPairs(\Collection $cProof, \Collection $cCashflow, \Collection $cCash, \Collection $cOperation): array {

		$rejected = [];

		$cSuggestionRejected = Suggestion::model()
			->select(['proof', 'source', 'cashflow', 'cash', 'hash'])
			->whereProof('IN', $cProof->getIds())
			->whereStatus(Suggestion::REJECTED)
			->getCollection();

		foreach($cSuggestionRejected as $eSuggestionRejected) {
			$rejected[$eSuggestionRejected['proof']['id']][] = self::getTargetKey($eSuggestionRejected);
		}

		$settled = self::getInstallmentsSettled($cProof);

		$pairs = [];

		foreach($cProof as $eProof) {

			$cSuggestion = new \Collection();

			foreach(self::filterCashflows($eProof, $cCashflow, $settled[$eProof['id']] ?? []) as $eCashflow) {
				$cSuggestion[] = new Suggestion(['source' => Suggestion::CASHFLOW, 'cashflow' => $eCashflow, 'cash' => new \cash\Cash(), 'hash' => NULL]);
			}

			foreach(self::filterCashes($eProof, $cCash) as $eCash) {
				$cSuggestion[] = new Suggestion(['source' => Suggestion::CASH, 'cashflow' => new \bank\Cashflow(), 'cash' => $eCash, 'hash' => NULL]);
			}

			foreach(self::filterOperations($eProof, $cOperation) as $hash => $eOperation) {
				$cSuggestion[] = new Suggestion(['source' => Suggestion::OPERATION, 'cashflow' => new \bank\Cashflow(), 'cash' => new \cash\Cash(), 'hash' => $hash, 'eOperation' => $eOperation]);
			}

			foreach($cSuggestion as $eSuggestion) {

				$target = self::getTargetKey($eSuggestion);

				if(in_array($target, $rejected[$eProof['id']] ?? [], TRUE)) {
					continue;
				}

				$criteria = self::getCriteria($eProof, $eSuggestion);

				$pairs[] = [
					'eProof' => $eProof,
					'eSuggestion' => $eSuggestion,
					'target' => $target,
					'confidence' => self::computeConfidence($criteria),
					'days' => $criteria['days'],
					'centApart' => ($eSuggestion['source'] === Suggestion::CASHFLOW and self::isCentApart($eProof, $eSuggestion['cashflow'])),
				];

			}

		}

		return $pairs;

	}

	/**
	 * Répartit les cibles entre les justificatifs, la paire la plus sûre d'abord, puis la plus proche en
	 * date (R-V2a-6, R-V2a-9) : une cible ne va qu'à un justificatif, et un justificatif ne garde que les
	 * paires de son meilleur indice. Un justificatif dont la meilleure cible est prise par un autre garde
	 * sa meilleure restante, même plus basse.
	 *
	 * Des ex aequo restent ensemble tant que leur cible est libre, puisque rien ne permet de les
	 * départager (décidé le 2026-10-27). Ils ne se prennent qu'au second tour, une fois que chaque
	 * justificatif a pris sa première cible : sans quoi deux justificatifs identiques devant deux
	 * opérations identiques les verraient aller toutes deux au premier, et aucune au second. Pour la même
	 * raison, à indice et écart égaux, la cible que le moins de justificatifs se disputent se prend
	 * d'abord : celle qu'un autre a rejetée lui reste ainsi disponible.
	 *
	 * Une paire admise à un centime (`isCentApart()`) ne prend jamais une cible qu'un justificatif règle au
	 * montant exact, quels que soient les indices et les dates : l'exacte l'emporte toujours
	 * (décidé le 2026-11-14), et l'opération attend ainsi la pièce qu'elle règle vraiment.
	 *
	 * @return array<int, array> les paires retenues, par justificatif
	 */
	private static function assign(array $pairs): array {

		$demand = array_count_values(array_column($pairs, 'target'));

		$targetsExact = [];

		foreach($pairs as $pair) {
			if($pair['centApart'] === FALSE) {
				$targetsExact[$pair['target']] = TRUE;
			}
		}

		usort($pairs, fn(array $pair1, array $pair2) => (
			[$pair2['confidence'], $pair1['days'], $demand[$pair1['target']], $pair1['eProof']['id'], $pair1['target']] <=>
			[$pair1['confidence'], $pair2['days'], $demand[$pair2['target']], $pair2['eProof']['id'], $pair2['target']]
		));

		$taken = [];
		$best = [];
		$retained = [];

		foreach([TRUE, FALSE] as $isFirst) {

			foreach($pairs as $pair) {

				$proofId = $pair['eProof']['id'];

				if(
					isset($taken[$pair['target']]) or
					($pair['centApart'] and isset($targetsExact[$pair['target']]))
				) {
					continue;
				}

				if($isFirst) {

					if(isset($best[$proofId])) {
						continue;
					}

				} else if(($best[$proofId] ?? NULL) !== $pair['confidence']) {
					continue;
				}

				$taken[$pair['target']] = TRUE;
				$best[$proofId] = $pair['confidence'];
				$retained[$proofId][] = $pair;

			}

		}

		return $retained;

	}

	/**
	 * Écrit les paires retenues d'un justificatif, s'il n'a pas changé depuis sa lecture. Rend les
	 * propositions créées, ou NULL quand la répartition est à refaire.
	 */
	private static function write(Proof $eProof, array $pairs): ?array {

		Proof::model()->beginTransaction();

			$eProofLocked = Proof::model()
				->select(self::getCandidateSelection())
				->whereId($eProof)
				->getForUpdate();

			if(
				$eProofLocked->notEmpty() and
				$eProofLocked['attached'] === $eProof['attached'] and
				$eProofLocked['status'] === $eProof['status'] and
				$eProofLocked['reading'] === $eProof['reading'] and
				$eProofLocked['edited']->get() === $eProof['edited']->get() and
				$eProofLocked['direction'] === $eProof['direction'] and
				$eProofLocked['nature'] === $eProof['nature'] and
				$eProofLocked['amount'] === $eProof['amount'] and
				$eProofLocked['amountDueForPayment'] === $eProof['amountDueForPayment'] and
				$eProofLocked['installments'] === $eProof['installments'] and
				$eProofLocked['folder'] === $eProof['folder'] and
				$eProofLocked['date'] === $eProof['date'] and
				$eProofLocked['dueDate'] === $eProof['dueDate'] and
				$eProofLocked['currency'] === $eProof['currency'] and
				$eProofLocked['number'] === $eProof['number'] and
				$eProofLocked['thirdPartyName'] === $eProof['thirdPartyName'] and
				$eProofLocked['thirdParty']->is($eProof['thirdParty'])
			) {
				$created = self::synchronize($eProofLocked, $pairs);

				// Comme dans `matchProof()` : une opération proposée peut confirmer le nom lu resté douteux
				if($created !== NULL and $eProofLocked['thirdPartyNameDoubtful'] !== NULL) {
					ReadLib::confirmThirdPartyName($eProofLocked);
				}

			} else {
				$created = NULL;
			}

		Proof::model()->commit();

		return $created;

	}

	/**
	 * Crée les propositions qui manquent et supprime celles qui ne tiennent plus. Un rejet ne se touche
	 * jamais : la cible rejetée ne revient pas, et ne se recrée pas non plus. Rend les propositions
	 * créées, ou NULL quand une cible retenue se trouve rejetée : le rejet est tombé pendant le calcul, et
	 * la cible revient à un autre justificatif au passage suivant.
	 */
	private static function synchronize(Proof $eProof, array $pairs): ?array {

		$targets = array_column($pairs, 'target');

		$existing = [];
		$rejected = FALSE;

		foreach(SuggestionLib::getByProof($eProof) as $eSuggestion) {

			$target = self::getTargetKey($eSuggestion);

			$existing[] = $target;

			if(in_array($target, $targets, TRUE)) {

				if($eSuggestion['status'] === Suggestion::REJECTED) {
					$rejected = TRUE;
				}

			} else if($eSuggestion['status'] === Suggestion::PROPOSED) {
				SuggestionLib::delete($eSuggestion);
			}

		}

		$created = [];

		foreach($pairs as $pair) {

			if(in_array($pair['target'], $existing, TRUE)) {
				continue;
			}

			$eSuggestion = new Suggestion([
				'proof' => $eProof,
				'source' => $pair['eSuggestion']['source'],
				'cashflow' => $pair['eSuggestion']['cashflow'],
				'cash' => $pair['eSuggestion']['cash'],
				'hash' => $pair['eSuggestion']['hash'],
			]);

			SuggestionLib::create($eSuggestion);

			$created[] = $eSuggestion['id'];

		}

		return $rejected ? NULL : $created;

	}

	/** La cible d'une proposition, unique entre les trois sources. */
	private static function getTargetKey(Suggestion $eSuggestion): string {

		return $eSuggestion['source'].'-'.self::getTarget($eSuggestion);

	}

	private static function getTarget(Suggestion $eSuggestion): int|string {

		return match($eSuggestion['source']) {
			Suggestion::CASHFLOW => $eSuggestion['cashflow']['id'],
			Suggestion::CASH => $eSuggestion['cash']['id'],
			Suggestion::OPERATION => $eSuggestion['hash'],
		};

	}

	/**
	 * Les opérations bancaires attachables et non justifiées (CL-07) dont le montant règle l'un de ces
	 * justificatifs, dans le sens que donne `CandidateLib::getSign()` : un achat cherche un débit,
	 * une vente un crédit, et un avoir l'inverse (CL-12, G3-5). Une opération
	 * marquée « sans justificatif requis » est justifiée (R-17), donc jamais proposée (R-16b), de même
	 * que celle dont l'écriture est lettrée avec un achat justifié (L3-15), et que celle rapprochée d'une
	 * facture électronique reçue (R-106). Le montant d'un justificatif qui
	 * porte un tiers se lit aussi à `CENTS_GAP` centimes près, que `filterCashflows()` départage.
	 *
	 * Une opération que ses justificatifs ne couvrent qu'en partie se propose aussi, pour son reste
	 * (G4-7) : il ne se connaît qu'une fois ses rattachements lus, donc elle vient sans filtre de
	 * montant, et `uncovered` porte ce reste.
	 *
	 * @param iterable<Proof> $cProof
	 */
	private static function getCashflows(iterable $cProof): \Collection {

		$amounts = [];

		foreach($cProof as $eProof) {

			$amount = self::getCashflowAmount($eProof);

			$amounts[] = $amount;

			if($eProof['thirdParty']->notEmpty() and $eProof->getInstallments() === NULL) {
				$amounts[] = round($amount - self::CENTS_GAP / 100, 2);
				$amounts[] = round($amount + self::CENTS_GAP / 100, 2);
			}

			foreach($eProof->getInstallments() ?? [] as $installment) {
				$amounts[] = CandidateLib::getSign($eProof) * abs($installment['amount']);
			}

		}

		$cCashflow = CashflowLib::applyAttachable(\bank\Cashflow::model())
			->select(['id', 'date', 'amount', 'memo', 'name', 'proofStatus', 'suggestedThirdParty', 'suggestedMethod' => ['fqn']])
			->whereDate('!=', NULL)
			->or(
				fn() => $this
					->whereAmount('IN', array_unique($amounts))
					->or(
						fn() => $this->whereProofStatus(NULL),
						fn() => $this->whereProofStatus(\bank\Cashflow::MISSING),
					)
					->where('NOT '.new CashflowModel()->whereCashflow(new \Sql('m1.id'))->existsSql())
					->where('NOT '.CashflowLib::getReceivedInvoicingSql('m1.id', 's'))
					->where('NOT '.CashflowLib::getLetteredWithProofSql('m1.id', 's')),
				fn() => $this->where(CandidateLib::getCashflowPartlyCoveredSql()),
			)
			->getCollection(index: 'id');

		CandidateLib::fillCashflows($cCashflow, NULL);

		return $cCashflow;

	}

	/**
	 * Les dépenses de caisse attachables et non justifiées dont le montant est celui de l'une de ces
	 * factures d'achat (`isCashExpense()`), et celles que leurs justificatifs ne couvrent qu'en partie,
	 * pour leur reste, comme les opérations bancaires. Celle qui règle une facture électronique reçue est
	 * justifiée par elle (R-106), donc jamais proposée.
	 *
	 * @param iterable<Proof> $cProof
	 */
	private static function getCashes(iterable $cProof): \Collection {

		$amounts = [];

		foreach($cProof as $eProof) {

			if(self::isCashExpense($eProof)) {
				$amounts[] = $eProof->getAmountCompared();
			}

		}

		if($amounts === []) {
			return new \Collection();
		}

		$cCash = CashLib::applyAttachable(\cash\Cash::model())
			->select(['id', 'register' => ['paymentMethod' => ['fqn']], 'date', 'amountIncludingVat', 'description', 'proofStatus'])
			->whereType(\cash\Cash::DEBIT)
			->whereSource('NOT IN', self::CASH_SOURCES_EXCLUDED)
			->or(
				fn() => $this
					->whereAmountIncludingVat('IN', array_unique($amounts))
					->or(
						fn() => $this->whereProofStatus(NULL),
						fn() => $this->whereProofStatus(\cash\Cash::MISSING),
					)
					->where('NOT '.CashLib::getProofSql('m1.id', 's')),
				fn() => $this->where(CandidateLib::getCashPartlyCoveredSql()),
			)
			->getCollection(index: 'id');

		CandidateLib::fillCashes($cCash, NULL);

		return $cCash;

	}

	/**
	 * Les groupes d'écritures saisis à la main dont le montant est celui de l'un de ces justificatifs
	 * (R-16d), lus dans les seuls exercices qui touchent la fenêtre de dates de l'un d'eux. Un groupe qui
	 * porte déjà un justificatif est justifié, et n'est donc pas proposé pour son reste comme une
	 * opération bancaire (G4-7) : il se corrige à la main (décision du 17/10).
	 *
	 * @param iterable<Proof> $cProof
	 */
	private static function getOperations(iterable $cProof): \Collection {

		$amounts = [];

		foreach($cProof as $eProof) {
			$amounts[] = abs($eProof['amount']);
		}

		return OperationLib::getSuggestionCandidates($amounts, self::getFinancialYearIdsByWindow($cProof));

	}

	/**
	 * Les exercices qui touchent la fenêtre de dates de l'un de ces justificatifs. Les écritures se lisent
	 * exercice par exercice, parce que sous un `IN` de plusieurs exercices MySQL parcourt
	 * `journalOperation` en entier.
	 *
	 * @param iterable<Proof> $cProof
	 * @return int[]
	 */
	public static function getFinancialYearIdsByWindow(iterable $cProof): array {

		$financialYearIds = [];

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();

		foreach($cProof as $eProof) {

			[$start, $end] = self::getWindow($eProof);

			foreach($cFinancialYear as $eFinancialYear) {

				if(
					$eFinancialYear['startDate'] <= $end and
					$eFinancialYear['endDate'] >= $start
				) {
					$financialYearIds[$eFinancialYear['id']] = $eFinancialYear['id'];
				}

			}

		}

		return array_values($financialYearIds);

	}

	/**
	 * Les opérations du justificatif, au centime de leur reste quand elles sont couvertes en partie, de
	 * leur montant sinon, et dans la fenêtre de dates. Faute d'aucune au montant exact, celles du tiers du
	 * justificatif à un centime près (`isCentApart()`) : une exacte l'emporte toujours. Quand certaines ont pour
	 * tiers suggéré celui du justificatif, elles seules restent (R-13) ; sinon toutes restent, et le choix revient à
	 * l'utilisateur. Un justificatif dont la date lue n'est pas retenue (`isDateRetained()`) ne garde, avant ce
	 * départage, que celles qui confirment son année (`isYearConfirmed()`).
	 *
	 * Un justificatif qui porte ses échéances ne cherche que ses échéances encore ouvertes, chacune par son
	 * montant et sa propre fenêtre (`getInstallmentIndex()`), jamais son total.
	 *
	 * @param int[] $settled les échéances déjà réglées (`getInstallmentsSettled()`)
	 */
	private static function filterCashflows(Proof $eProof, \Collection $cCashflow, array $settled): \Collection {

		if($eProof->getInstallments() !== NULL) {

			$cCashflowMatching = $cCashflow->find(function(\bank\Cashflow $eCashflow) use($eProof, $settled) {

				$index = self::getInstallmentIndex($eProof, $eCashflow['date'], self::getCashflowRest($eCashflow));

				return ($index !== NULL and in_array($index, $settled, TRUE) === FALSE);

			});

		} else {

			$cents = self::getCents(self::getCashflowAmount($eProof));

			$cCashflowMatching = $cCashflow->find(fn(\bank\Cashflow $eCashflow) => (
				self::getCents(self::getCashflowRest($eCashflow)) === $cents and
				(
					self::isInWindow($eProof, $eCashflow['date']) or
					self::isInNumberWindow($eProof, $eCashflow) or
					self::isInThirdPartyWindow($eProof, $eCashflow)
				)
			));

			if($cCashflowMatching->empty()) {
				$cCashflowMatching = $cCashflow->find(fn(\bank\Cashflow $eCashflow) => self::isCentApart($eProof, $eCashflow));
			}

		}

		// Avant le tiers : une opération du tiers qui ne confirme pas l'année ne cache pas celle qui la confirme
		if(self::isDateRetained($eProof) === FALSE) {
			$cCashflowMatching = $cCashflowMatching->find(fn(\bank\Cashflow $eCashflow) => self::isYearConfirmed($eProof, self::getCashflowRest($eCashflow), $eCashflow['date']));
		}

		if($eProof['thirdParty']->empty()) {
			return $cCashflowMatching;
		}

		$cCashflowThirdParty = $cCashflowMatching->find(fn(\bank\Cashflow $eCashflow) => $eCashflow['suggestedThirdParty']->is($eProof['thirdParty']));

		return $cCashflowThirdParty->empty() ? $cCashflowMatching : $cCashflowThirdParty;

	}

	/** Les dépenses de caisse d'une facture d'achat, au centime de leur reste ou de leur montant, et dans la fenêtre de dates. */
	private static function filterCashes(Proof $eProof, \Collection $cCash): \Collection {

		// Une échéance se prélève, elle ne se paie pas au comptoir
		if(self::isCashExpense($eProof) === FALSE or $eProof->isPaymentSchedule() or $eProof->getInstallments() !== NULL) {
			return new \Collection();
		}

		$cents = self::getCents($eProof->getAmountCompared());

		return $cCash->find(fn(\cash\Cash $eCash) => (
			self::getCents(($eCash['uncovered'] === NULL) ? $eCash['amountIncludingVat'] : $eCash['uncovered']) === $cents and
			self::isInWindow($eProof, $eCash['date'])
		));

	}

	/**
	 * Les groupes d'écritures du justificatif, au centime de son montant, dans son sens et dans la fenêtre
	 * de dates. Le tiers départage comme pour les opérations bancaires (R-13).
	 */
	private static function filterOperations(Proof $eProof, \Collection $cOperation): \Collection {

		// Un groupe d'écritures qui vaudrait le total d'un échéancier ne règle aucune de ses échéances
		if($eProof->isPaymentSchedule() or $eProof->getInstallments() !== NULL) {
			return new \Collection();
		}

		$cents = self::getCents(abs($eProof['amount']));
		$sign = CandidateLib::getSign($eProof);

		$cOperationMatching = $cOperation->find(fn(\journal\Operation $eOperation) => (
			$eOperation['sign'] === $sign and
			self::getCents($eOperation['amount']) === $cents and
			self::isInWindow($eProof, $eOperation['date'])
		));

		// Comme pour les opérations bancaires, avant le tiers (`filterCashflows()`)
		if(self::isDateRetained($eProof) === FALSE) {
			$cOperationMatching = $cOperationMatching->find(fn(\journal\Operation $eOperation) => self::isYearConfirmed($eProof, $eOperation['amount'], $eOperation['date']));
		}

		if($eProof['thirdParty']->empty()) {
			return $cOperationMatching;
		}

		$cOperationThirdParty = $cOperationMatching->find(fn(\journal\Operation $eOperation) => $eOperation['thirdPartyId'] === $eProof['thirdParty']['id']);

		return $cOperationThirdParty->empty() ? $cOperationMatching : $cOperationThirdParty;

	}

	/**
	 * Les critères d'une proposition, lus comme ceux du rapprochement bancaire : `reason` porte les bits de
	 * `preaccounting\Suggestion`, et `amount` et `compared` les deux montants que
	 * `preaccounting\SuggestionLib::computeConfidence()` confronte, pour que les deux écrans montrent la même
	 * échelle. Le montant se compare comme dans `filterCashflows()`, au reste de la cible, et du côté du
	 * justificatif à `Proof::getAmountCompared()`, comme dans la liste à la main : une pièce soldée par son
	 * acompte s'y note sur son TTC. La cible porte
	 * `uncovered`, posé par `CandidateLib::fillSuggestionsCovered()` pour une proposition écrite et par
	 * `CandidateLib::fillCashflows()` ou `fillCashes()` pour une ligne de la liste, et un groupe
	 * d'écritures se lit sous `eOperation`, posé par `fillOperations()` ou par la liste des écritures.
	 *
	 * Le tiers compte quand la cible porte celui du justificatif (le tiers suggéré d'une opération, celui
	 * des écritures d'un groupe), ou quand le nom lu sur le justificatif s'écrit dans son libellé
	 * (`isNamedInLabels()`) : une ligne de caisse, qui ne porte pas de tiers, le compte ainsi par sa
	 * description. La banque reconnaît elle aussi le nom dans le libellé, de façon floue
	 * (`ThirdPartyLib::scoreNameMatch()`) ; la règle est plus stricte ici, puisque le point s'ajoute à
	 * l'indice sans écarter aucun candidat.
	 *
	 * `days` porte l'écart de dates, sans signe, et double sous `dateClose`, à un jour près. Le critère de
	 * date le lit avec son signe : il compte de `DAYS_DATE` jours avant la pièce à `DAYS_DATE_AFTER` jours
	 * après, ou à `DAYS_DATE` jours de l'échéance (R-V2a-7). Pour une opération bancaire, la date d'achat
	 * que son libellé écrit remplace la sienne, et se rend sous `datePurchase` (R-V2a-8). Une opération
	 * bancaire au montant exact, dans la fenêtre du tiers du justificatif (`isInThirdPartyWindow()`), compte
	 * aussi le critère de date, sans le point de date proche ni le coup quasi sûr : c'est la fenêtre où ce
	 * tiers se paie, à la commande comme à réception (décidé le 2026-11-15).
	 *
	 * `referenceDistinct` dit que la référence trouvée est un numéro qu'un libellé ne porte pas par hasard
	 * (`isDistinctNumber()`), condition du plancher de `computeConfidence()`. Le point de référence, lui,
	 * reste celui du rapprochement bancaire.
	 */
	public static function getCriteria(Proof $eProof, Suggestion $eSuggestion): array {

		// Un groupe d'écritures supprimé depuis sa proposition n'a plus rien à comparer
		if($eSuggestion['source'] === Suggestion::OPERATION and $eSuggestion['eOperation']->empty()) {
			return ['reason' => new \Set(), 'amount' => 0.0, 'compared' => 0.0, 'dateClose' => FALSE, 'days' => NULL, 'datePurchase' => NULL, 'referenceDistinct' => FALSE, 'installment' => NULL];
		}

		$isCashMovement = $eProof->isCashMovement();

		[$date, $label, $labels, $amount, $compared, $thirdParty] = match($eSuggestion['source']) {
			Suggestion::CASHFLOW => [
				$eSuggestion['cashflow']['date'],
				$eSuggestion['cashflow']->getMemo(),
				[$eSuggestion['cashflow']['memo'], $eSuggestion['cashflow']['name']],
				self::getCashflowRest($eSuggestion['cashflow']),
				CandidateLib::getSign($eProof) * abs($eProof->getAmountCompared()),
				$isCashMovement ?
					self::isCashMovementCashflow($eProof, $eSuggestion['cashflow']) :
					($eSuggestion['cashflow']['suggestedThirdParty']->notEmpty() and $eSuggestion['cashflow']['suggestedThirdParty']->is($eProof['thirdParty'])),
			],
			Suggestion::CASH => [
				$eSuggestion['cash']['date'],
				$eSuggestion['cash']['description'] ?? '',
				[$eSuggestion['cash']['description']],
				$eSuggestion['cash']['uncovered'] ?? $eSuggestion['cash']['amountIncludingVat'],
				$eProof->getAmountCompared(),
				FALSE,
			],
			Suggestion::OPERATION => [
				$eSuggestion['eOperation']['date'],
				$eSuggestion['eOperation']['description'],
				[$eSuggestion['eOperation']['description']],
				$eSuggestion['eOperation']['amount'],
				abs($eProof['amount']),
				($isCashMovement === FALSE and $eProof['thirdParty']->notEmpty() and $eSuggestion['eOperation']['thirdPartyId'] === $eProof['thirdParty']['id']),
			],
		};

		// Le moyen d'une opération est celui du rapprochement bancaire, celui d'une ligne de caisse est celui
		// de son cahier ; un groupe d'écritures n'en a pas
		$methodFqn = ($eProof['paymentMethod'] === NULL) ? NULL : match($eSuggestion['source']) {
			Suggestion::CASHFLOW => \preaccounting\SuggestionLib::getMethodFqnByCashflow($eSuggestion['cashflow']),
			Suggestion::CASH => $eSuggestion['cash']['register']['paymentMethod']['fqn'],
			Suggestion::OPERATION => NULL,
		};

		$datePurchase = ($eSuggestion['source'] === Suggestion::CASHFLOW) ? self::getPurchaseDate([$eSuggestion['cashflow']['memo'], $eSuggestion['cashflow']['name']], $date) : NULL;
		$dateCompared = $datePurchase ?? $date;

		// Une opération qui règle une échéance se compare à elle seule, montant et date : le total et la date
		// de la pièce sont ceux de l'année entière
		$installmentIndex = ($eSuggestion['source'] === Suggestion::CASHFLOW and $eProof->getInstallments() !== NULL) ? self::getInstallmentIndex($eProof, $date, $amount) : NULL;

		$installment = NULL;

		if($installmentIndex !== NULL) {

			$installment = $eProof->getInstallments()[$installmentIndex];

			$compared = CandidateLib::getSign($eProof) * abs($installment['amount']);
			$days = self::getDays($installment['date'], $dateCompared);
			$isDateClose = ($days <= self::DAYS_DATE);

		} else {

			$dueDate = self::getDueDate($eProof);

			// Une facture se paie le jour de sa pièce ou à son échéance : la plus proche des deux compte (R-13e)
			$days = ($dueDate === NULL) ?
				self::getDays($eProof['date'], $dateCompared) :
				min(self::getDays($eProof['date'], $dateCompared), self::getDays($dueDate, $dateCompared));

			$daysAfter = self::getDaysAfter($eProof['date'], $dateCompared);

			$isDateClose = (
				($daysAfter >= -self::DAYS_DATE and $daysAfter <= self::DAYS_DATE_AFTER) or
				($dueDate !== NULL and self::getDays($dueDate, $dateCompared) <= self::DAYS_DATE)
			);

		}

		$reason = new \Set();

		if(self::getCents($amount) === self::getCents($compared)) {
			$reason->value(\preaccounting\Suggestion::AMOUNT, TRUE);
		}

		if($thirdParty or ($isCashMovement === FALSE and self::isNamedInLabels($eProof, $labels))) {
			$reason->value(\preaccounting\Suggestion::THIRD_PARTY, TRUE);
		}

		if(\preaccounting\SuggestionLib::matchesReference($eProof['number'] ?? '', $label)) {
			$reason->value(\preaccounting\Suggestion::REFERENCE, TRUE);
		}

		if(
			$methodFqn !== NULL and
			in_array($methodFqn, ProofSetting::PAYMENT_METHOD_FQNS[$eProof['paymentMethod']], TRUE)
		) {
			$reason->value(\preaccounting\Suggestion::PAYMENT_METHOD, TRUE);
		}

		if(
			$isDateClose or (
				$eSuggestion['source'] === Suggestion::CASHFLOW and
				$reason->value(\preaccounting\Suggestion::AMOUNT) and
				self::isInThirdPartyWindow($eProof, $eSuggestion['cashflow'])
			)
		) {
			$reason->value(\preaccounting\Suggestion::DATE, TRUE);
		}

		return [
			'reason' => $reason,
			'amount' => round($amount, 2),
			'compared' => round($compared, 2),
			'dateClose' => ($days <= 1),
			'days' => $days,
			'datePurchase' => $datePurchase,
			'referenceDistinct' => ($reason->value(\preaccounting\Suggestion::REFERENCE) and self::isDistinctNumber($eProof['number'], $label)),
			'installment' => $installment,
		];

	}

	/**
	 * L'opération bancaire règle-t-elle ce justificatif à coup quasi sûr ? Son montant entier est celui de
	 * la pièce au centime, sa date ou la date d'achat que son libellé écrit tombe à `DAYS_DATE` jours au
	 * plus de la pièce ou de son échéance, avant comme après, et son libellé porte le numéro de la pièce
	 * sous une forme qu'il ne porte pas par hasard (`isDistinctNumber()`). Le montant entier et non le
	 * reste à justifier : rattachée, l'opération est déjà couverte par la pièce qu'on lui compare.
	 */
	public static function isQuasiSure(Proof $eProof, \bank\Cashflow $eCashflow): bool {

		$eProof->expects(['reading', 'edited', 'direction', 'nature', 'amount', 'amountDueForPayment', 'date', 'dueDate', 'number']);
		$eCashflow->expects(['amount', 'date', 'memo', 'name']);

		// Un échéancier ne vaut aucun prélèvement à coup sûr : chacun règle une échéance, que rien dans le libellé ne nomme
		if(
			$eProof->isPaymentSchedule() or
			$eProof['amount'] === NULL or
			$eProof['date'] === NULL or
			$eCashflow['date'] === NULL or
			CandidateLib::getSign($eProof) === NULL or
			self::getCents($eCashflow['amount']) !== self::getCents(self::getCashflowAmount($eProof)) or
			self::isDistinctNumber($eProof['number'], $eCashflow->getMemo()) === FALSE
		) {
			return FALSE;
		}

		$dateCompared = self::getPurchaseDate([$eCashflow['memo'], $eCashflow['name']], $eCashflow['date']) ?? $eCashflow['date'];
		$dueDate = self::getDueDate($eProof);

		return (
			self::getDays($eProof['date'], $dateCompared) <= self::DAYS_DATE or
			($dueDate !== NULL and self::getDays($dueDate, $dateCompared) <= self::DAYS_DATE)
		);

	}

	/**
	 * Un mouvement de fonds à la banque n'a pas de tiers : l'opération bancaire qui se dit elle-même retrait,
	 * remise d'espèces ou remise de chèques, dans le sens du mouvement, tient sa place dans la confiance (`getCriteria()`). Le
	 * libellé se lit comme `bank\MemoLib` le découpe.
	 */
	private static function isCashMovementCashflow(Proof $eProof, \bank\Cashflow $eCashflow): bool {

		$eCashflow->expects(['amount', 'memo', 'name']);

		return match($eProof['nature']) {
			Proof::CASH_WITHDRAWAL => ($eCashflow['amount'] < 0 and \bank\MemoLib::getNatureByLabel($eCashflow->getMemo()) === 'withdrawal'),
			Proof::CASH_DEPOSIT => ($eCashflow['amount'] > 0 and \bank\MemoLib::getNatureByLabel($eCashflow->getMemo()) === 'cashDeposit'),
			Proof::CHEQUE_DEPOSIT => ($eCashflow['amount'] > 0 and \bank\MemoLib::getNatureByLabel($eCashflow->getMemo()) === 'checkDeposit'),
		};

	}

	/**
	 * Le nom lu sur le justificatif s'écrit-il dans ces libellés (`ThirdPartyLib::matchesNameWords()`) ?
	 * Les mots du nom de la structure n'en font pas partie : la lecture prend parfois l'acheteur pour le
	 * vendeur, et le nom de la structure s'écrit dans les libellés de ses propres virements. Un nom fait
	 * des seuls mots de la structure ne compte donc pas.
	 *
	 * @param array<?string> $labels
	 */
	private static function isNamedInLabels(Proof $eProof, array $labels): bool {

		if($eProof['thirdPartyName'] === NULL) {
			return FALSE;
		}

		$words = array_diff(\thirdParty\ThirdPartyLib::getNameWords($eProof['thirdPartyName']), self::getStructureWords());

		if(\thirdParty\ThirdPartyLib::matchesNameWords(array_values($words), $labels)) {
			return TRUE;
		}

		return ($eProof['nature'] === Proof::PAYSLIP and self::isPayeeInLabels($eProof['thirdPartyName'], $labels));

	}

	/**
	 * Le virement d'un salaire écrit souvent le salarié par son nom collé à l'initiale de son prénom,
	 * « VELUTL » ou « LVELUT », que les mots du nom ne retrouvent pas. Chaque mot du nom lu, collé devant ou
	 * derrière l'initiale d'un autre de ses mots, se cherche tel quel parmi les mots des libellés. Un nom lu
	 * d'un seul mot, prénom et nom collés (« MmeLUCIEBERTRAND »), n'a pas de mots à coller : le nom du
	 * libellé s'y cherche en fin, l'initiale à l'ouverture (`isPayeeInGluedName()`). Un nom collé dans l'ordre
	 * nom puis prénom ne se retrouve que par l'initiale écrite devant le nom (« cmorel »), pas derrière
	 * (« morelc »), la consigne de lecture demandant le prénom d'abord. Réservé
	 * au bulletin de paie, seul justificatif dont le tiers est une personne payée par virement (décidé le
	 * 2026-12-12).
	 *
	 * @param array<?string> $labels
	 */
	public static function isPayeeInLabels(string $name, array $labels): bool {

		$words = array_values(array_diff(\thirdParty\ThirdPartyLib::normalizeName($name), ReadLib::CIVILITIES));

		if(count($words) === 1) {
			return self::isPayeeInGluedName($words[0], $labels);
		}

		$forms = [];

		foreach($words as $index => $word) {
			foreach($words as $indexOther => $wordOther) {
				if($index !== $indexOther) {
					$forms[] = $word.$wordOther[0];
					$forms[] = $wordOther[0].$word;
				}
			}
		}

		$labelWords = [];

		foreach($labels as $label) {
			if($label !== NULL) {
				$labelWords = array_merge($labelWords, \thirdParty\ThirdPartyLib::normalizeName($label));
			}
		}

		return (array_intersect($forms, $labelWords) !== []);

	}

	/**
	 * Un mot du libellé, nom suivi ou précédé d'une initiale (« bertrandl », « lbertrand »), dont le nom fait la
	 * fin du nom collé et dont l'initiale l'ouvre, ou, précédé de l'initiale seulement, le début du nom collé
	 * et l'initiale ce qui le suit. Une civilité collée en tête de trois lettres ou plus se retire, et le nom
	 * se lit alors sans elle seulement : son « m » tiendrait lieu d'initiale (« morelm » pour un autre
	 * salarié). Une civilité plus courte reste, comme pour reconnaître le tiers (`MatchLib::isPersonName()`) :
	 * « m » et « mr » mangeraient l'initiale d'un nom ; derrière elles, le « m » reste l'initiale lue, et le
	 * nom suivi d'un « m » confirme le nom collé. Ne vaut pas un mot qui fait déjà la fin du nom collé, le nom
	 * seul sans initiale.
	 *
	 * @param array<?string> $labels
	 */
	private static function isPayeeInGluedName(string $glued, array $labels): bool {

		$name = $glued;

		foreach(ReadLib::CIVILITIES as $civility) {
			if(strlen($civility) >= 3 and str_starts_with($glued, $civility) and strlen($glued) > strlen($civility)) {
				$name = substr($glued, strlen($civility));
				break;
			}
		}

		foreach($labels as $label) {

			if($label === NULL) {
				continue;
			}

			foreach(\thirdParty\ThirdPartyLib::normalizeName($label) as $labelWord) {

				if(
					strlen($labelWord) < 4 or
					str_ends_with($name, $labelWord)
				) {
					continue;
				}

				// Le nom suivi de l'initiale, collé au début du nom lu, en serait un simple début de mot
				// (« camille » dans « camillemorel ») : il ne vaut qu'en fin du nom lu
				$pairs = [
					[substr($labelWord, 0, -1), substr($labelWord, -1), FALSE],
					[substr($labelWord, 1), $labelWord[0], TRUE],
				];

				foreach($pairs as [$word, $initial, $atStart]) {

					if(strlen($name) <= strlen($word)) {
						continue;
					}

					if(
						(str_ends_with($name, $word) and str_starts_with($name, $initial)) or
						($atStart and str_starts_with($name, $word) and $name[strlen($word)] === $initial)
					) {
						return TRUE;
					}

				}

			}

		}

		return FALSE;

	}

	/** @var array<int, string[]> */
	private static array $wordsByStructure = [];

	/**
	 * Les mots du nom et de la raison sociale de la structure connectée, lus une fois par structure : la
	 * connexion peut porter une structure chargée en partie (la tâche, les passes sur le parc), et
	 * l'indice se calcule paire par paire. La mémoire est indexée par structure, une même requête ou une
	 * même tâche pouvant en traverser plusieurs.
	 *
	 * @return string[]
	 */
	private static function getStructureWords(): array {

		$id = \structure\Structure::getConnected()['id'];

		if(array_key_exists($id, self::$wordsByStructure) === FALSE) {

			$eStructure = \structure\Structure::model()
				->select(['name', 'legalName'])
				->whereId($id)
				->get();

			self::$wordsByStructure[$id] = \thirdParty\ThirdPartyLib::getNameWords($eStructure['name'].' '.($eStructure['legalName'] ?? ''));

		}

		return self::$wordsByStructure[$id];

	}

	/**
	 * Un numéro de quatre caractères au moins, dont un chiffre, que le libellé écrit sans autre chiffre
	 * collé devant ni derrière : `matchesReference()` le cherche tel quel dans le libellé, où un numéro
	 * plus court (« 12 », « 001 ») ou un mot se trouvent par hasard, et un numéro de quatre chiffres
	 * à l'intérieur d'un nombre plus long (« 2603 » dans « 12603271 »).
	 */
	private static function isDistinctNumber(?string $number, string $label): bool {

		return (
			$number !== NULL and
			mb_strlen($number) >= 4 and
			preg_match('/\d/', $number) === 1 and
			preg_match('/(?<!\d)'.preg_quote($number, '/').'(?!\d)/iu', $label) === 1
		);

	}

	/**
	 * L'indice du rapprochement bancaire (`preaccounting\SuggestionLib::computeConfidence()`), plus un
	 * point pour une date à un jour près : une pièce et son paiement tombent souvent le même jour, ou le
	 * lendemain pour un prélèvement.
	 *
	 * Le montant exact et la référence valent au moins 4, quand le rapprochement bancaire demande en plus
	 * le tiers : le numéro se lit sur la pièce même, alors que le tiers d'une opération est deviné à
	 * l'import et se trompe. Le plancher ne joue que pour un numéro distinctif (`referenceDistinct`).
	 *
	 * L'échelle est celle du rapprochement, de 0 à 5, que les deux écrans partagent avec leurs couleurs
	 * (`preaccounting\ReconciliateUi::confidenceClass()`). Le point de date proche s'ajoute aux cinq critères
	 * du rapprochement, d'où la borne : une paire qui les a tous ne monte pas plus haut avec lui, et un 5
	 * sans date proche vaut un 5 avec.
	 */
	public static function computeConfidence(array $criteria): int {

		$confidence = \preaccounting\SuggestionLib::computeConfidence($criteria['reason'], $criteria['amount'], $criteria['compared']);

		if($criteria['dateClose']) {
			$confidence++;
		}

		if(
			$criteria['referenceDistinct'] and
			$criteria['reason']->value(\preaccounting\Suggestion::AMOUNT)
		) {
			$confidence = max($confidence, 4);
		}

		return min($confidence, 5);

	}

	private static function getDays(string $date, string $dateCompared): int {

		return abs(self::getDaysAfter($date, $dateCompared));

	}

	/**
	 * Les jours de `$dateCompared` après `$date`, négatifs avant. Arrondi plutôt que tronqué : un
	 * changement d'heure ôte ou ajoute une heure à un écart de jours.
	 */
	private static function getDaysAfter(string $date, string $dateCompared): int {

		return (int)round(\util\DateLib::interval($dateCompared, $date) / 60 / 60 / 24);

	}

	/**
	 * La date d'achat que le memo ou le nom d'une opération bancaire écrit en `jj/mm` (« CB SUPER U
	 * 28/09 »), quand elle tombe dans les `DAYS_PURCHASE` jours qui précèdent l'opération : une carte se
	 * débite quelques jours après l'achat, et c'est l'achat que date la facture. Seuls le jour et le mois
	 * comptent, l'année d'un `jj/mm/aa` étant celle de l'opération ou la précédente. Quand plusieurs
	 * `jj/mm` forment une telle date, la plus proche de l'opération est retenue.
	 *
	 * @param array<?string> $labels le memo et le nom, chacun pouvant manquer
	 */
	public static function getPurchaseDate(array $labels, string $date): ?string {

		$matches = [];

		foreach($labels as $label) {

			if($label !== NULL and preg_match_all('/(?<![\d\/])(\d{1,2})\/(\d{1,2})(?!\d)/', $label, $matchesLabel, PREG_SET_ORDER) > 0) {
				$matches = array_merge($matches, $matchesLabel);
			}

		}

		[$year, $month] = array_map(intval(...), explode('-', $date));
		$dateMin = date('Y-m-d', strtotime($date.' - '.self::DAYS_PURCHASE.' days'));

		$datePurchaseClosest = NULL;

		foreach($matches as [, $dayPurchase, $monthPurchase]) {

			$yearPurchase = ((int)$monthPurchase > $month) ? $year - 1 : $year;

			if(checkdate((int)$monthPurchase, (int)$dayPurchase, $yearPurchase) === FALSE) {
				continue;
			}

			$datePurchase = sprintf('%04d-%02d-%02d', $yearPurchase, $monthPurchase, $dayPurchase);

			if($datePurchase >= $dateMin and $datePurchase <= $date) {
				$datePurchaseClosest = max($datePurchaseClosest ?? $datePurchase, $datePurchase);
			}

		}

		return $datePurchaseClosest;

	}

	/** Ce que l'opération bancaire laisse à justifier, signé comme elle. */
	private static function getCashflowRest(\bank\Cashflow $eCashflow): float {

		if($eCashflow['uncovered'] === NULL) {
			return $eCashflow['amount'];
		}

		return ($eCashflow['amount'] < 0) ? -$eCashflow['uncovered'] : $eCashflow['uncovered'];

	}

	/** Le montant signé de l'opération bancaire qui règle le justificatif (`Proof::getAmountCompared()`). */
	private static function getCashflowAmount(Proof $eProof): float {

		return CandidateLib::getSign($eProof) * abs($eProof->getAmountCompared());

	}

	/**
	 * Seule une facture d'achat cherche en caisse. Une vente ou un avoir au même montant n'a pas de tiers
	 * pour départager, et trouverait toutes les ventes du comptoir (R-16b).
	 */
	private static function isCashExpense(Proof $eProof): bool {

		return ($eProof['direction'] === Proof::IN and $eProof['amount'] > 0);

	}

	private static function isInWindow(Proof $eProof, string $date): bool {

		[$start, $end] = self::getWindow($eProof);

		return ($date >= $start and $date <= $end);

	}

	/**
	 * L'opération bancaire tombe-t-elle dans la fenêtre que le numéro du justificatif ouvre ? De la date
	 * à laquelle sa fenêtre commence (`getWindow()`) jusqu'à `DAYS_AFTER_NUMBER` jours après sa date, quand
	 * le libellé porte le numéro sous une forme qu'il ne porte pas par hasard (`isDistinctNumber()`, celle
	 * qui fait le plancher de l'indice). Le montant exact se juge à part, par l'appelant. Un justificatif qui
	 * porte ses échéances garde la fenêtre de chacune : un numéro ne dit pas laquelle l'opération règle.
	 */
	private static function isInNumberWindow(Proof $eProof, \bank\Cashflow $eCashflow): bool {

		if($eProof->getInstallments() !== NULL) {
			return FALSE;
		}

		$start = self::getWindow($eProof)[0];
		$end = date('Y-m-d', strtotime($eProof['date'].' + '.self::DAYS_AFTER_NUMBER.' days'));

		return (
			$eCashflow['date'] >= $start and
			$eCashflow['date'] <= $end and
			self::isDistinctNumber($eProof['number'], $eCashflow->getMemo())
		);

	}

	/**
	 * L'opération bancaire tombe-t-elle dans la fenêtre que le tiers du justificatif ouvre ? De
	 * `DAYS_THIRD_PARTY` jours avant sa date à autant après, quand son tiers suggéré est celui du
	 * justificatif, qui doit en porter un (`is()` tiendrait deux tiers vides pour égaux), ou quand son libellé
	 * nomme le tiers lu sur le justificatif (`isNamedInLabels()`, la lecture du critère de tiers de
	 * `getCriteria()`). Le tiers suggéré se pose à l'import, d'après les mots que la banque a appris sur les
	 * libellés d'avant : un mot que deux tiers partagent, une ville, le donne à l'autre, et le nom écrit dans
	 * le libellé dit alors seul le tiers (décidé le 2026-11-16). Le montant exact se juge à part, par
	 * l'appelant, comme pour `isInNumberWindow()`. Un justificatif qui porte ses échéances garde la fenêtre
	 * de chacune, et un mouvement de fonds n'a pas de tiers. Un ticket garde la sienne : un même commerçant
	 * encaisse chaque semaine le même montant, et trente jours y prendraient le paiement du ticket voisin.
	 */
	private static function isInThirdPartyWindow(Proof $eProof, \bank\Cashflow $eCashflow): bool {

		if(self::hasThirdPartyWindow($eProof) === FALSE) {
			return FALSE;
		}

		[$start, $end] = self::getThirdPartyWindow($eProof);

		return (
			$eCashflow['date'] >= $start and
			$eCashflow['date'] <= $end and
			(
				$eCashflow['suggestedThirdParty']->is($eProof['thirdParty']) or
				self::isNamedInLabels($eProof, [$eCashflow['memo'], $eCashflow['name']])
			)
		);

	}

	private static function hasThirdPartyWindow(Proof $eProof): bool {

		return (
			$eProof['nature'] !== Proof::RECEIPT and
			$eProof->getInstallments() === NULL and
			$eProof->isCashMovement() === FALSE and
			$eProof['thirdParty']->notEmpty()
		);

	}

	private static function getThirdPartyWindow(Proof $eProof): array {

		return [
			date('Y-m-d', strtotime($eProof['date'].' - '.self::DAYS_THIRD_PARTY.' days')),
			date('Y-m-d', strtotime($eProof['date'].' + '.self::DAYS_THIRD_PARTY.' days')),
		];

	}

	/**
	 * Les bornes entre lesquelles la liste à la main lit les opérations bancaires du justificatif
	 * (`CashflowLib::getCandidates()`) : sa fenêtre, étendue à celle de son tiers quand il en porte un. La
	 * fenêtre du tiers ne vaut qu'au montant exact du reste de la ligne, que seuls ses rattachements disent
	 * (`CandidateLib::fillCashflows()`), après la requête : `isInCashflowWindow()` trie ensuite.
	 */
	public static function getCashflowWindow(Proof $eProof): array {

		[$start, $end] = self::getWindow($eProof);

		if(self::hasThirdPartyWindow($eProof) === FALSE) {
			return [$start, $end];
		}

		[$startThirdParty, $endThirdParty] = self::getThirdPartyWindow($eProof);

		return [min($start, $startThirdParty), max($end, $endThirdParty)];

	}

	/**
	 * L'opération bancaire tombe-t-elle dans la fenêtre de la liste à la main ? La fenêtre ordinaire, ou
	 * celle du tiers au montant exact de son reste, comme pour les propositions (`filterCashflows()`) : une
	 * ligne proposée par la fenêtre du tiers et rejetée y revient. La fenêtre du numéro
	 * (`isInNumberWindow()`) n'y entre pas, et le seuil de la liste (`CandidateLib::filterConfidence()`)
	 * décide ensuite. Elle porte `uncovered` (`CandidateLib::fillCashflows()`).
	 */
	public static function isInCashflowWindow(Proof $eProof, \bank\Cashflow $eCashflow): bool {

		return (
			self::isInWindow($eProof, $eCashflow['date']) or (
				self::getCents(self::getCashflowRest($eCashflow)) === self::getCents(self::getCashflowAmount($eProof)) and
				self::isInThirdPartyWindow($eProof, $eCashflow)
			)
		);

	}

	/**
	 * L'opération bancaire est-elle à `CENTS_GAP` centimes au plus du justificatif, sans l'égaler, et
	 * proposable à ce titre ? Seulement quand son tiers suggéré est celui du justificatif, qui doit en porter
	 * un (`is()` tiendrait deux tiers vides pour égaux), et que sa date tombe dans la fenêtre ordinaire
	 * (`isInWindow()`) : l'écart se pardonne quand le reste concorde, jamais seul. Le nom lu dans le libellé
	 * (`isNamedInLabels()`) n'y suffit pas : c'est une lecture approchée, et deux critères approchés, le
	 * montant et le nom, ne s'additionnent pas en une concordance. Un justificatif qui porte
	 * ses échéances n'y passe pas, chaque échéance gardant son montant : `getPairs()` interroge aussi
	 * ceux-là, pour savoir quelle paire est admise à un centime.
	 */
	private static function isCentApart(Proof $eProof, \bank\Cashflow $eCashflow): bool {

		$gap = abs(self::getCents(self::getCashflowRest($eCashflow)) - self::getCents(self::getCashflowAmount($eProof)));

		return (
			$gap >= 1 and
			$gap <= self::CENTS_GAP and
			$eProof->getInstallments() === NULL and
			$eProof['thirdParty']->notEmpty() and
			$eCashflow['suggestedThirdParty']->is($eProof['thirdParty']) and
			self::isInWindow($eProof, $eCashflow['date'])
		);

	}

	/**
	 * Les bornes de la fenêtre de dates du justificatif (R-13a, R-13b). Celle d'un justificatif qui porte
	 * ses échéances va de la fenêtre de la première à celle de la dernière (`getInstallmentWindow()`).
	 */
	public static function getWindow(Proof $eProof): array {

		$installments = $eProof->getInstallments();

		if($installments !== NULL) {
			return [self::getInstallmentWindow($installments[0]['date'])[0], self::getInstallmentWindow($installments[array_key_last($installments)]['date'])[1]];
		}

		$start = date('Y-m-d', strtotime($eProof['date'].' - '.self::DAYS_BEFORE.' days'));

		// Un ticket se paie au passage en caisse, un mouvement de fonds à la banque (`Proof::isCashMovement()`) se fait au guichet
		if($eProof['nature'] === Proof::RECEIPT or $eProof->isCashMovement()) {
			return [$start, date('Y-m-d', strtotime($eProof['date'].' + '.self::DAYS_AFTER_RECEIPT.' days'))];
		}

		$end = date('Y-m-d', strtotime($eProof['date'].' + '.self::DAYS_AFTER.' days'));
		$dueDate = self::getDueDate($eProof);

		if($dueDate !== NULL) {
			$end = max($end, date('Y-m-d', strtotime($dueDate.' + '.self::DAYS_AFTER_DUE.' days')));
		}

		return [$start, $end];

	}

	/**
	 * La fenêtre d'une échéance : celle d'une facture autour de son échéance, de `DAYS_BEFORE` jours avant à
	 * `DAYS_AFTER_DUE` jours après. Quinze jours, que deux échéances mensuelles ne partagent jamais.
	 */
	private static function getInstallmentWindow(string $date): array {

		return [
			date('Y-m-d', strtotime($date.' - '.self::DAYS_BEFORE.' days')),
			date('Y-m-d', strtotime($date.' + '.self::DAYS_AFTER_DUE.' days')),
		];

	}

	/**
	 * L'échéance que règle un paiement de ce montant, signé, à cette date : la seule de ce montant au centime
	 * dont la fenêtre contient la date. NULL quand aucune ne l'est, ou quand plusieurs le sont, puisque rien
	 * ne dirait alors laquelle il règle.
	 */
	public static function getInstallmentIndex(Proof $eProof, string $date, float $amount): ?int {

		$indexes = [];

		foreach($eProof->getInstallments() ?? [] as $index => $installment) {

			[$start, $end] = self::getInstallmentWindow($installment['date']);

			if(
				self::getCents(CandidateLib::getSign($eProof) * abs($installment['amount'])) === self::getCents($amount) and
				$date >= $start and
				$date <= $end
			) {
				$indexes[] = $index;
			}

		}

		return (count($indexes) === 1) ? $indexes[0] : NULL;

	}

	/**
	 * Les rejets d'un échéancier d'achat, lus sur ses seules opérations rattachées : une opération au crédit
	 * rejette le prélèvement rattaché qui règle une échéance (`getInstallmentIndex()`), de montant opposé au
	 * centime, daté du jour du rejet ou avant. Un prélèvement n'est rejeté qu'une fois, et parmi ceux qui
	 * conviennent, le dernier avant le rejet l'est : ils ont le même fournisseur et le même montant, et
	 * l'écriture du rejet n'en lit rien d'autre. Aucune fenêtre ne borne le rejet, que le rattachement
	 * désigne déjà.
	 *
	 * @param \Collection $cCashflowLinked les liens de l'échéancier, avec `cashflow` => `date`, `amount`, `type`
	 * @return array<int, int> l'id du prélèvement rejeté, par id du rejet
	 */
	public static function getInstallmentRejections(Proof $eProof, \Collection $cCashflowLinked): array {

		// Un échéancier de vente n'a ni prélèvement ni 401 à rouvrir
		if($eProof['direction'] !== Proof::IN) {
			return [];
		}

		$debits = [];
		$credits = [];

		foreach($cCashflowLinked as $eCashflowLinked) {

			$eCashflow = $eCashflowLinked['cashflow'];

			if($eCashflow['type'] === \bank\Cashflow::CREDIT) {
				$credits[] = $eCashflow;
			} else if(self::getInstallmentIndex($eProof, $eCashflow['date'], $eCashflow['amount']) !== NULL) {
				$debits[] = $eCashflow;
			}

		}

		$order = fn(\bank\Cashflow $eCashflow1, \bank\Cashflow $eCashflow2) => [$eCashflow1['date'], $eCashflow1['id']] <=> [$eCashflow2['date'], $eCashflow2['id']];

		usort($debits, $order);
		usort($credits, $order);

		$rejections = [];

		foreach($credits as $eCashflowCredit) {

			$debitId = NULL;

			foreach($debits as $eCashflowDebit) {

				if(
					$eCashflowDebit['date'] <= $eCashflowCredit['date'] and
					self::getCents($eCashflowDebit['amount']) === -1 * self::getCents($eCashflowCredit['amount']) and
					in_array($eCashflowDebit['id'], $rejections, TRUE) === FALSE
				) {
					$debitId = $eCashflowDebit['id'];
				}

			}

			if($debitId !== NULL) {
				$rejections[$eCashflowCredit['id']] = $debitId;
			}

		}

		return $rejections;

	}

	/**
	 * Les échéances déjà réglées de chaque justificatif rattaché qui en porte : celles qu'une opération
	 * bancaire rattachée règle (`getInstallmentIndex()`), une opération par échéance. Une échéance réglée par
	 * une ligne de caisse ou un groupe d'écritures n'est pas reconnue, et reste ouverte.
	 *
	 * @return array<int, int[]> les index des échéances réglées, par justificatif
	 */
	private static function getInstallmentsSettled(\Collection $cProof): array {

		$cProofInstallments = $cProof->find(fn(Proof $eProof) => ($eProof['attached'] and $eProof->getInstallments() !== NULL));

		if($cProofInstallments->empty()) {
			return [];
		}

		$ccCashflowLinked = Cashflow::model()
			->select(['id', 'proof', 'cashflow' => ['date', 'amount']])
			->whereProof('IN', $cProofInstallments->getIds())
			->getCollection(index: ['proof', 'id']);

		$settled = [];

		foreach($cProofInstallments as $eProof) {
			if($ccCashflowLinked->offsetExists($eProof['id'])) {
				$settled[$eProof['id']] = self::getInstallmentsSettledByLinks($eProof, $ccCashflowLinked[$eProof['id']]);
			}
		}

		return $settled;

	}

	/**
	 * Les échéances de la fiche, chacune avec `settled` qui dit si une opération rattachée la règle, comme
	 * pour les propositions (`getInstallmentsSettled()`). Attend `ProofLib::fillLinks()`. NULL sans échéances.
	 */
	public static function getInstallmentsWithSettled(Proof $eProof): ?array {

		$eProof->expects(['cProofCashflow']);

		$installments = $eProof->getInstallments();

		if($installments === NULL) {
			return NULL;
		}

		$settled = self::getInstallmentsSettledByLinks($eProof, $eProof['cProofCashflow']);

		foreach($installments as $index => $installment) {
			$installments[$index]['settled'] = in_array($index, $settled, TRUE);
		}

		return $installments;

	}

	/**
	 * @return int[]
	 */
	private static function getInstallmentsSettledByLinks(Proof $eProof, \Collection $cCashflowLinked): array {

		$settled = [];

		foreach($cCashflowLinked as $eCashflowLinked) {

			$index = self::getInstallmentIndex($eProof, $eCashflowLinked['cashflow']['date'], $eCashflowLinked['cashflow']['amount']);

			if($index !== NULL) {
				$settled[] = $index;
			}

		}

		return array_values(array_unique($settled));

	}

	/**
	 * L'échéance qui compte pour la fenêtre et l'écart de dates (R-13e, R-13f) : jamais celle d'un
	 * ticket, payé au passage en caisse, ni d'un mouvement d'espèces, ni une échéance qui précède la date. Une échéance lue au-delà
	 * de `DAYS_DUE_MAX` jours est tenue pour mal lue ; corrigée à la main, elle est voulue et compte,
	 * comme une date saisie échappe à sa propre borne (`isDateRetained()`).
	 */
	private static function getDueDate(Proof $eProof): ?string {

		$eProof->expects(['nature', 'dueDate', 'edited']);

		if(
			$eProof['nature'] === Proof::RECEIPT or
			$eProof->isCashMovement() or
			$eProof['dueDate'] === NULL or
			$eProof['dueDate'] < $eProof['date']
		) {
			return NULL;
		}

		if(
			$eProof['edited']->value(Proof::DUE_DATE) === FALSE and
			$eProof['dueDate'] > date('Y-m-d', strtotime($eProof['date'].' + '.self::DAYS_DUE_MAX.' days'))
		) {
			return NULL;
		}

		return $eProof['dueDate'];

	}

	// Les montants arrivent en flottants : deux décimaux égaux au centime peuvent différer d'un ulp.
	private static function getCents(float $amount): int {

		return (int)round($amount * 100);

	}

	/**
	 * Pose `attachable` sur chaque justificatif : vrai quand sa proposition se rattache d'un geste, par la
	 * sélection de la liste. `cSuggestion` doit être posée (`SuggestionLib::fillProofs()`).
	 */
	public static function fillAttachable(\Collection $cProof): void {

		$cSuggestion = new \Collection();

		foreach($cProof as $eProof) {
			if($eProof['cSuggestion']->count() === 1) {
				$eSuggestion = $eProof['cSuggestion']->first();
				$cSuggestion[$eSuggestion['id']] = $eSuggestion;
			}
		}

		$suggestions = self::filterAttachable($cSuggestion)->getIds();

		foreach($cProof as $eProof) {
			$eProof['attachable'] = (
				$eProof['cSuggestion']->count() === 1 and
				in_array($eProof['cSuggestion']->first()['id'], $suggestions, TRUE)
			);
		}

	}

	/**
	 * Parmi des propositions seules pour leur justificatif, celles qui se rattachent d'un geste (R-16) : sur
	 * une cible proposée à lui seul. Un justificatif signalé en doublon ou porté par une facture reçue
	 * attend qu'on tranche d'abord (D1). Un justificatif déjà rattaché est écarté aussi : un rattachement
	 * commité pendant que la tâche comparait laisse ses propositions jusqu'à la passe suivante, et les
	 * rattacher lui donnerait une seconde cible.
	 *
	 * Une cible qui porte déjà un justificatif est écartée : elle n'est proposée que pour son reste
	 * (G4-7), et un second justificatif sur un paiement se décide à la main.
	 *
	 * Une opération bancaire proposée à un centime près (`isCentApart()`) est écartée aussi : seul un
	 * montant exact se rattache sans être regardé, une proposition à un centime se rattache une à une
	 * (décidé le 2026-11-14).
	 */
	private static function filterAttachable(\Collection $cSuggestion): \Collection {

		if($cSuggestion->empty()) {
			return $cSuggestion;
		}

		$cashflows = $cSuggestion->getColumnCollection('cashflow')->getIds();
		$cashes = $cSuggestion->getColumnCollection('cash')->getIds();
		$hashes = array_values(array_filter($cSuggestion->getColumn('hash')));

		$cSuggestionTarget = Suggestion::model()
			->select(['source', 'cashflow', 'cash', 'hash'])
			->whereStatus(Suggestion::PROPOSED)
			->or(
				fn() => $this->whereCashflow('IN', $cashflows),
				fn() => $this->whereCash('IN', $cashes),
				fn() => $this->whereHash('IN', $hashes),
			)
			->getCollection();

		$byTarget = [];

		foreach($cSuggestionTarget as $eSuggestionTarget) {
			$target = self::getTargetKey($eSuggestionTarget);
			$byTarget[$target] = ($byTarget[$target] ?? 0) + 1;
		}

		$cProofExcluded = Proof::model()
			->select('id')
			->whereId('IN', $cSuggestion->getColumnCollection('proof')->getIds())
			->or(
				fn() => $this->whereDuplicateOf('!=', NULL),
				fn() => $this->whereInvoicing('!=', NULL),
				fn() => $this->where(ProofLib::getAttachedSql()),
			)
			->getCollection(index: 'id');

		$cashflowsLinked = Cashflow::model()
			->whereCashflow('IN', $cashflows)
			->getColumn('cashflow')
			->getIds();

		$cashesLinked = Cash::model()
			->whereCash('IN', $cashes)
			->getColumn('cash')
			->getIds();

		$hashesLinked = ($hashes === []) ? [] : Operation::model()
			->whereHash('IN', $hashes)
			->getColumn('hash');

		$cCashflowAmount = ($cashflows === []) ? new \Collection() : \bank\Cashflow::model()
			->select(['id', 'amount'])
			->whereId('IN', $cashflows)
			->getCollection(index: 'id');

		$cProofAmount = ($cashflows === []) ? new \Collection() : Proof::model()
			->select(['id', ...self::PROPERTIES])
			->whereId('IN', $cSuggestion->find(fn(Suggestion $eSuggestion) => $eSuggestion['source'] === Suggestion::CASHFLOW)->getColumnCollection('proof')->getIds())
			->getCollection(index: 'id');

		return $cSuggestion->find(fn(Suggestion $eSuggestion) => (
			$byTarget[self::getTargetKey($eSuggestion)] === 1 and
			$cProofExcluded->offsetExists($eSuggestion['proof']['id']) === FALSE and
			match($eSuggestion['source']) {
				Suggestion::CASHFLOW => (
					in_array($eSuggestion['cashflow']['id'], $cashflowsLinked) === FALSE and
					self::isAmountExact($cProofAmount[$eSuggestion['proof']['id']], $cCashflowAmount[$eSuggestion['cashflow']['id']])
				),
				Suggestion::CASH => in_array($eSuggestion['cash']['id'], $cashesLinked) === FALSE,
				Suggestion::OPERATION => in_array($eSuggestion['hash'], $hashesLinked, TRUE) === FALSE,
			}
		));

	}

	/**
	 * L'opération bancaire règle-t-elle le justificatif au centime ? Elle est lue sans ses rattachements :
	 * `filterAttachable()` a déjà écarté une opération qui en porte, donc son reste est son montant. Un
	 * justificatif qui porte ses échéances se règle échéance par échéance, et ne se propose qu'au montant
	 * exact de l'une d'elles (`filterCashflows()`).
	 */
	private static function isAmountExact(Proof $eProof, \bank\Cashflow $eCashflow): bool {

		return (
			$eProof->getInstallments() !== NULL or
			self::getCents($eCashflow['amount']) === self::getCents(self::getCashflowAmount($eProof))
		);

	}

	/**
	 * Rattache ces justificatifs à leur proposition, chacun dans sa transaction. Seuls partent ceux dont la
	 * proposition se rattache d'un geste (`filterAttachable()`) : la sélection de la liste a pu vieillir, et
	 * le POST se contourne. Chaque lien passe par `build()` comme depuis l'écran : un justificatif qui
	 * n'accepte plus de rattachement, une cible qui n'est plus attachable ou un lien déjà là écarte ce seul
	 * justificatif, et les autres se rattachent.
	 *
	 * À appeler hors de tout FailWatch ouvert : `Fail::log()` incrémente chaque FailWatch vivant
	 * (`framework/core/Fail.php`), donc un seul lien refusé rendrait KO celui de l'appelant, dont le
	 * `validate()` ferait échouer le geste alors que les autres justificatifs sont déjà rattachés.
	 *
	 * @return array{attached: int[], refused: int} les justificatifs rattachés, et le nombre d'écartés
	 */
	public static function attachBatch(array $proofs): array {

		$cSuggestion = Suggestion::model()
			->select(['id', 'proof', 'source', 'cashflow', 'cash', 'hash'])
			->whereProof('IN', $proofs)
			->whereStatus(Suggestion::PROPOSED)
			->getCollection();

		$byProof = [];

		foreach($cSuggestion as $eSuggestion) {
			$byProof[$eSuggestion['proof']['id']] = ($byProof[$eSuggestion['proof']['id']] ?? 0) + 1;
		}

		$cSuggestionAttachable = self::filterAttachable($cSuggestion->find(fn(Suggestion $eSuggestion) => $byProof[$eSuggestion['proof']['id']] === 1));

		$attached = [];

		foreach($cSuggestionAttachable as $eSuggestion) {

			$fw = new \FailWatch();

			$target = match($eSuggestion['source']) {
				Suggestion::CASHFLOW => 'cashflow',
				Suggestion::CASH => 'cash',
				Suggestion::OPERATION => 'hash',
			};

			$eLink = match($eSuggestion['source']) {
				Suggestion::CASHFLOW => new Cashflow(),
				Suggestion::CASH => new Cash(),
				Suggestion::OPERATION => new Operation(),
			};

			$eLink->build(['proof', $target], [
				'proof' => $eSuggestion['proof']['id'],
				$target => self::getTarget($eSuggestion),
			], new \PropertyList('create'));

			if($fw->ok() === FALSE) {
				continue;
			}

			ProofLib::attach(
				($eLink instanceof Cashflow) ? new \Collection([$eLink]) : new \Collection(),
				($eLink instanceof Cash) ? new \Collection([$eLink]) : new \Collection(),
				($eLink instanceof Operation) ? new \Collection([$eLink]) : new \Collection()
			);

			if($fw->ok() === FALSE) {
				continue;
			}

			$attached[] = $eSuggestion['proof']['id'];

		}

		return [
			'attached' => $attached,
			'refused' => count($proofs) - count($attached),
		];

	}

	/** Les témoins de la tâche : une opération, une ligne de caisse ou une écriture arrivée pendant qu'elle tourne la fait repartir. */
	/** Le témoin des propositions écrites pendant la tâche (`matchStructure()`). */
	public static function getLastSuggestion(): int {

		return Suggestion::model()->getValue(new \Sql('COALESCE(MAX(id), 0)', 'int'));

	}

	public static function getLastTargets(): array {

		return [
			\bank\Cashflow::model()->getValue(new \Sql('MAX(id)', 'int')),
			\cash\Cash::model()->getValue(new \Sql('MAX(id)', 'int')),
			\journal\Operation::model()->getValue(new \Sql('MAX(id)', 'int')),
		];

	}

}
?>
