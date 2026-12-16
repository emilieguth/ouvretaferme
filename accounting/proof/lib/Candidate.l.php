<?php
namespace proof;

/**
 * Les listes à la main du rattachement (G2-4, planche 15) : par défaut, seulement ce qui reste à
 * traiter, dans le sens qu'attend l'autre côté. Le reste passe dans la liste élargie, qu'un bouton
 * ouvre, et la recherche porte toujours sur tout.
 *
 * « Déjà traité » veut dire justifié : par `CashflowLib::getJustifiedSql()` pour une opération
 * bancaire, par `CashLib::getJustifiedSql()` pour une ligne de caisse,
 * par `OperationLib::getJustifiedSql()` pour un groupe d'écritures, par un rattachement pour un
 * justificatif. La marque « justificatif manquant » ne justifie pas (R-83) : l'opération marquée
 * reste dans la liste par défaut, c'est là qu'un justificatif arrivé en retard doit la trouver.
 *
 * Le sens ne filtre que si le justificatif a ses valeurs (`Proof::hasValues()`, G1-3) et un montant
 * non nul. Il ne filtre pas la liste des groupes d'écritures, qui se rattachent à la main dans les
 * deux sens ; seules leurs propositions le lisent, sur leurs lignes porteuses (R-16d,
 * `OperationLib::getSuggestionCandidates()`).
 *
 * Sans recherche, les trois listes portent sur la fenêtre de dates du justificatif
 * (`SuggestionLib::getWindow()`), que la liste des opérations bancaires étend à celle de son tiers
 * pour une ligne à son montant exact (`SuggestionLib::getCashflowWindow()`,
 * `SuggestionLib::isInCashflowWindow()`), et ne gardent que ce qui lui ressemble : chaque ligne est notée par
 * la règle des propositions (`SuggestionLib::getCriteria()`), au seuil de `CONFIDENCE_MIN`, et doit
 * concorder par le montant ou la référence (`isIdentified()`). Un justificatif qui ne dit
 * ni sa date ni son sens n'a rien à comparer, ses listes sont vides. La recherche n'a ni fenêtre ni
 * seuil (NC-3).
 */
class CandidateLib {

	/**
	 * Sans recherche, la liste ne montre que les lignes notées au moins autant (NC-2), et parmi elles
	 * celles que `isIdentified()` reconnaît.
	 */
	const CONFIDENCE_MIN = 3;

	/**
	 * Le sens de l'opération qu'appelle un justificatif : -1 pour un débit, 1 pour un crédit. Un achat
	 * se paie par un débit et son avoir se rembourse par un crédit, une vente à l'inverse. Un retrait
	 * d'espèces sort de la banque et une remise y entre, quel que soit le sens d'achat ou de vente, qui ne
	 * s'y applique pas (`Proof::isCashMovement()`).
	 */
	public static function getSign(Proof $eProof): ?int {

		$eProof->expects(['reading', 'edited', 'direction', 'nature', 'amount']);

		if(
			$eProof->hasValues() === FALSE or
			$eProof['amount'] === NULL or
			(int)round($eProof['amount'] * 100) === 0
		) {
			return NULL;
		}

		if($eProof->isCashMovement()) {
			return match($eProof['nature']) {
				Proof::CASH_WITHDRAWAL => -1,
				Proof::CASH_DEPOSIT, Proof::CHEQUE_DEPOSIT => 1,
			};
		}

		return (($eProof['direction'] === Proof::IN) === ($eProof['amount'] > 0)) ? -1 : 1;

	}

	public static function getCashflowSign(\bank\Cashflow $eCashflow): ?int {

		$eCashflow->expects(['type']);

		return match($eCashflow['type']) {
			\bank\Cashflow::DEBIT => -1,
			\bank\Cashflow::CREDIT => 1,
			\bank\Cashflow::OTHER => NULL,
		};

	}

	public static function getCashSign(\cash\Cash $eCash): int {

		$eCash->expects(['type']);

		return match($eCash['type']) {
			\cash\Cash::DEBIT => -1,
			\cash\Cash::CREDIT => 1,
		};

	}

	/**
	 * Une opération bancaire qui reste à traiter, dans le sens attendu. Celle que ses justificatifs ne
	 * couvrent qu'en partie reste aussi (G3-7), tant que rien d'autre ne la justifie.
	 */
	public static function getCashflowDefaultSql(?int $sign): \Sql {

		$conditions = ['(NOT '.CashflowLib::getJustifiedSql('m1.id', 's').' OR '.self::getCashflowPartlyCoveredSql().')'];

		if($sign !== NULL) {
			$conditions[] = 'm1.type = '.\bank\Cashflow::model()->format($sign < 0 ? \bank\Cashflow::DEBIT : \bank\Cashflow::CREDIT);
		}

		return new \Sql('('.implode(' AND ', $conditions).')', 'bool');

	}

	/** Une ligne de caisse qui reste à traiter, dans le sens attendu, comme une opération bancaire. */
	public static function getCashDefaultSql(?int $sign): \Sql {

		$conditions = ['(NOT '.CashLib::getJustifiedSql('m1.id', 's').' OR '.self::getCashPartlyCoveredSql().')'];

		if($sign !== NULL) {
			$conditions[] = 'm1.type = '.\cash\Cash::model()->format($sign < 0 ? \cash\Cash::DEBIT : \cash\Cash::CREDIT);
		}

		return new \Sql('('.implode(' AND ', $conditions).')', 'bool');

	}

	/**
	 * L'opération bancaire `m1` que ses justificatifs ne couvrent qu'en partie, et que rien d'autre ne
	 * justifie (G3-7).
	 */
	public static function getCashflowPartlyCoveredSql(): string {

		$justifiedOtherwise = [
			'(m1.proofStatus <=> '.\bank\Cashflow::model()->format(\bank\Cashflow::NOT_REQUIRED).')',
			CashflowLib::getReceivedInvoicingSql('m1.id', 's'),
			CashflowLib::getLetteredWithProofSql('m1.id', 's'),
		];

		return '(NOT ('.implode(' OR ', $justifiedOtherwise).') AND '.self::getPartlyCoveredSql(fn() => new CashflowModel(), 'cashflow', 'm1.amount').')';

	}

	/**
	 * La ligne de caisse `m1` que ses justificatifs ne couvrent qu'en partie, et que rien d'autre ne
	 * justifie (G3-7).
	 */
	public static function getCashPartlyCoveredSql(): string {

		$justifiedOtherwise = [
			'(m1.proofStatus <=> '.\cash\Cash::model()->format(\cash\Cash::NOT_REQUIRED).')',
			CashLib::getReceivedInvoicingSql('m1.id', 's'),
		];

		return '(NOT ('.implode(' OR ', $justifiedOtherwise).') AND '.self::getPartlyCoveredSql(fn() => new CashModel(), 'cash', 'm1.amountIncludingVat').')';

	}

	/**
	 * Un paiement que ses justificatifs ne couvrent qu'en partie (G3-7) : tous ont leurs valeurs, et la
	 * somme des montants qu'ils opposent au paiement (`getAmountComparedSql()`, le reste à régler prouvé
	 * plutôt que le TTC, décidé le 2026-11-14) reste sous son montant. `CoverageLib::getCoverage()` en
	 * PHP : changer la règle de l'un demande de changer l'autre. Un justificatif sans valeurs ne dit pas
	 * ce qu'il couvre, et le paiement passe pour traité. `$newLink` rend le module de rattachement,
	 * `$column` nomme sa colonne qui porte le paiement, `$amount` le montant du paiement dans la requête
	 * qui cite. Ses tables prennent le préfixe `v`.
	 */
	private static function getPartlyCoveredSql(\Closure $newLink, string $column, string $amount): string {

		$mLinkWithoutValues = $newLink()
			->join(new ProofModel(), 'v1.proof = v2.id')
			->where('v1.'.$column, new \Sql('m1.id'))
			->where('(NOT '.self::getValuesSql('v2').' OR '.self::getAmountComparedSql('v2').' IS NULL)');

		$mLinkTotal = $newLink()
			->select(['total' => new \Sql('SUM(ABS('.self::getAmountComparedSql('v2').'))', 'float')])
			->join(new ProofModel(), 'v1.proof = v2.id')
			->where('v1.'.$column, new \Sql('m1.id'));

		return '(NOT '.$mLinkWithoutValues->existsSql('v').' AND '.$mLinkTotal->getSql('v').' < ABS('.$amount.'))';

	}

	/**
	 * `Proof::hasValues()` écrit en SQL, sur le justificatif d'alias `$proof` : changer la règle de l'un
	 * demande de changer l'autre.
	 */
	public static function getValuesSql(string $proof): string {
		return '('.$proof.'.reading <=> '.Proof::model()->format(Proof::READ).' OR ('.$proof.'.edited & '.Proof::AMOUNT.') != 0)';
	}

	/**
	 * `Proof::getAmountCompared()` écrit en SQL, sur le justificatif d'alias `$proof` : changer la règle
	 * de l'un demande de changer l'autre.
	 */
	public static function getAmountComparedSql(string $proof): string {

		$mProof = Proof::model();

		$naturesWithoutAmountDue = array_filter(
			$mProof->getPropertyEnum('nature'),
			fn(string $nature) => in_array('amountDueForPayment', Proof::getPropertiesOutsideNature($nature), TRUE)
		);

		return 'IF('.$proof.'.nature IN ('.implode(', ', array_map($mProof->format(...), $naturesWithoutAmountDue)).'), '.$proof.'.amount, IFNULL(NULLIF('.$proof.'.amountDueForPayment, 0), '.$proof.'.amount))';

	}

	public static function getOperationDefaultSql(): \Sql {

		return new \Sql('(NOT '.OperationLib::getJustifiedSql().')', 'bool');

	}

	/**
	 * Un justificatif qui reste à rattacher, dans le sens de la ligne. Sans valeurs, sans montant ou à
	 * montant nul, rien ne dit son sens : il reste.
	 *
	 * Le sens est celui de `getSign()` : changer la règle de l'un demande de changer l'autre.
	 */
	public static function getProofDefaultSql(?int $sign): \Sql {

		$conditions = [ProofLib::getTodoSql()];

		if($sign !== NULL) {

			$values = self::getValuesSql('m1');
			$in = '(m1.direction = '.Proof::model()->format(Proof::IN).')';

			// Un mouvement de fonds à la banque se cherche dans le sens du mouvement, quel que soit son sens d'achat ou de vente
			$debit = 'IF(m1.nature = '.Proof::model()->format(Proof::CASH_WITHDRAWAL).', TRUE, IF(m1.nature IN ('.Proof::model()->format(Proof::CASH_DEPOSIT).', '.Proof::model()->format(Proof::CHEQUE_DEPOSIT).'), FALSE, '.$in.' = (m1.amount > 0)))';

			$conditions[] = '(NOT '.$values.' OR m1.amount IS NULL OR m1.amount = 0 OR '.($sign < 0 ? '' : 'NOT ').$debit.')';

		}

		return new \Sql('('.implode(' AND ', $conditions).')', 'bool');

	}

	/**
	 * L'ordre des listes de sélection à la main (G3-5) : le montant attendu d'abord, puis la date la plus
	 * proche de celle du justificatif. Sans montant ni date, les plus récentes en tête. `$amountProof` est le
	 * montant que la ligne candidate doit porter, que l'appelant choisit : un paiement se compare au reste à
	 * régler, ou au TTC d'une pièce soldée par son acompte (`Proof::getAmountCompared()`), un groupe d'écritures
	 * porte le TTC. `$amount`, `$date` et `$tie` sont les
	 * expressions de la ligne candidate.
	 */
	public static function getSortSql(Proof $eProof, ?float $amountProof, string $amount, string $date, string $tie): \Sql {

		$eProof->expects(['date']);

		$sorts = [];

		if($amountProof !== NULL) {
			$sorts[] = '(ABS('.$amount.') = '.Proof::model()->format(abs($amountProof)).') DESC';
		}

		$sorts[] = ($eProof['date'] === NULL) ? $date.' DESC' : 'ABS(DATEDIFF('.$date.', '.Proof::model()->format($eProof['date']).')) ASC';
		$sorts[] = $tie.' DESC';

		return new \Sql(implode(', ', $sorts));

	}

	/**
	 * Le même ordre vu depuis un paiement (G3-5, des deux côtés) : les justificatifs dont le montant comparé
	 * (`Proof::getAmountCompared()`) vaut son montant d'abord, puis ceux dont la date est la plus proche de la sienne, la date de dépôt
	 * tenant lieu de date au justificatif qui n'en a pas (`Proof::getDate()`).
	 */
	public static function getProofSortSql(float $amount, string $date): \Sql {

		$mProof = Proof::model();

		return new \Sql(implode(', ', [
			'(ABS('.self::getAmountComparedSql('m1').') <=> '.$mProof->format(abs($amount)).') DESC',
			'ABS(DATEDIFF(COALESCE(m1.date, DATE(m1.createdAt)), '.$mProof->format($date).')) ASC',
		]));

	}

	/**
	 * Un justificatif se note s'il a une date et un sens : sans eux, `SuggestionLib::getCriteria()` n'a
	 * rien à comparer, et sa liste par défaut reste vide. Un autre document ne se note pas
	 * (`Proof::isOther()`), la recherche le rattachant toujours, ni un relevé bancaire, qui part dans les imports
	 * (`Proof::isBankStatement()`).
	 */
	public static function isRatable(Proof $eProof): bool {
		return ($eProof['date'] !== NULL and $eProof->isOther() === FALSE and $eProof->isBankStatement() === FALSE and self::getSign($eProof) !== NULL);
	}

	/**
	 * Pose sur chaque ligne de la liste à la main la proposition qui la note, sous `eSuggestion`, sans
	 * l'écrire : la règle est celle des propositions (`SuggestionLib::fillCriteria()`). Elle reste vide
	 * quand le justificatif ne se note pas. Attend `fillCashflows()` ou `fillCashes()`, qui posent ce que
	 * la ligne laisse à couvrir, et pour un groupe d'écritures le sens et le tiers de
	 * `OperationLib::getSuggestionSelection()`.
	 */
	public static function fillConfidence(Proof $eProof, \Collection $cTarget, string $source): void {

		$ratable = self::isRatable($eProof);

		foreach($cTarget as $eTarget) {

			if($ratable === FALSE) {
				$eTarget['eSuggestion'] = new Suggestion();
				continue;
			}

			$eSuggestion = match($source) {
				Suggestion::CASHFLOW => new Suggestion(['source' => $source, 'cashflow' => $eTarget]),
				Suggestion::CASH => new Suggestion(['source' => $source, 'cash' => $eTarget]),
				Suggestion::OPERATION => new Suggestion(['source' => $source, 'eOperation' => $eTarget]),
			};

			SuggestionLib::fillCriteria($eProof, $eSuggestion);

			$eTarget['eSuggestion'] = $eSuggestion;

		}

	}

	/**
	 * Les lignes notées au moins `CONFIDENCE_MIN` et reconnues (`isIdentified()`), la plus sûre en tête,
	 * puis la plus proche en date (NC-2). À note et écart égaux, l'ordre de la requête tient, le tri
	 * gardant l'ordre des égaux.
	 */
	public static function filterConfidence(\Collection $cTarget): \Collection {

		return $cTarget
			->find(fn(\Element $eTarget) => (
				$eTarget['eSuggestion']->notEmpty() and
				$eTarget['eSuggestion']['confidence'] >= self::CONFIDENCE_MIN and
				self::isIdentified($eTarget['eSuggestion'])
			))
			->sort(fn(\Element $eTarget1, \Element $eTarget2) => (
				[$eTarget2['eSuggestion']['confidence'], $eTarget1['eSuggestion']['days']] <=>
				[$eTarget1['eSuggestion']['confidence'], $eTarget2['eSuggestion']['days']]
			));

	}

	/**
	 * La ligne concorde avec le justificatif par le montant, au centime près, comparé comme dans
	 * `SuggestionLib::getCriteria()`, ou par la référence. Le tiers, la date et le moyen de paiement
	 * la notent sans la désigner : plusieurs achats par carte tombent le même jour, et un même
	 * fournisseur se paie plusieurs fois dans la fenêtre. Une ligne qui n'a que ces trois-là se trouve
	 * par la recherche, sur son libellé, son montant ou sa date.
	 */
	private static function isIdentified(Suggestion $eSuggestion): bool {

		return (
			$eSuggestion['reason']->value(\preaccounting\Suggestion::AMOUNT) or
			$eSuggestion['reason']->value(\preaccounting\Suggestion::REFERENCE)
		);

	}

	/**
	 * Une ligne déjà traitée, ou dans l'autre sens, passe le seuil : le bouton qui élargit la liste a
	 * quelque chose à montrer. Lit `untreated`, que posent les listes sans recherche.
	 */
	public static function hasHidden(\Collection $cTarget): bool {
		return $cTarget->find(fn(\Element $eTarget) => $eTarget['untreated'] === FALSE)->notEmpty();
	}

	/**
	 * La liste par défaut ne garde que ce qui reste à traiter, l'élargie garde tout. La coupe vient après
	 * le filtre, sans quoi la liste resterait courte alors que d'autres lignes à traiter passent le seuil.
	 */
	public static function filterUntreated(\Collection $cTarget, bool $expanded): \Collection {

		if($expanded === FALSE) {
			$cTarget = $cTarget->find(fn(\Element $eTarget) => $eTarget['untreated']);
		}

		return $cTarget->slice(0, min($cTarget->count(), ProofSetting::CANDIDATES), preserveKeys: TRUE);

	}

	public static function hasHiddenProofs(\Sql $linked, \Search $search, array $excluded, ?int $sign): bool {

		return ProofLib::applyAttachable(ProofLib::applySearch(new ProofModel(), $search), $linked, $excluded)
			->where('NOT '.self::getProofDefaultSql($sign))
			->exists();

	}

	/**
	 * Pose sur chaque opération proposée ses justificatifs (`cProofCashflow`) et, si elle va dans
	 * l'autre sens que le justificatif, `opposite` : la liste élargie les mentionne.
	 */
	public static function fillCashflows(\Collection $cCashflow, ?int $sign): void {

		$ccProofCashflow = $cCashflow->empty() ? new \Collection() : Cashflow::model()
			->select(['id', 'cashflow', 'proof' => [...Proof::getNameSelection(), 'amount', 'amountDueForPayment']])
			->whereCashflow('IN', $cCashflow->getIds())
			->sort(['id' => SORT_ASC])
			->getCollection(index: ['cashflow', 'id']);

		foreach($cCashflow as $eCashflow) {
			$eCashflow['cProofCashflow'] = $ccProofCashflow->offsetExists($eCashflow['id']) ? $ccProofCashflow[$eCashflow['id']] : new \Collection();
			$eCashflow['opposite'] = ($sign !== NULL and self::getCashflowSign($eCashflow) === -$sign);
			$eCashflow['uncovered'] = ($eCashflow['proofStatus'] === \bank\Cashflow::NOT_REQUIRED) ? NULL : self::getUncovered($eCashflow['cProofCashflow'], $eCashflow['amount']);
		}

	}

	public static function fillCashes(\Collection $cCash, ?int $sign): void {

		$ccProofCash = $cCash->empty() ? new \Collection() : Cash::model()
			->select(['id', 'cash', 'proof' => [...Proof::getNameSelection(), 'amount', 'amountDueForPayment']])
			->whereCash('IN', $cCash->getIds())
			->sort(['id' => SORT_ASC])
			->getCollection(index: ['cash', 'id']);

		foreach($cCash as $eCash) {
			$eCash['cProofCash'] = $ccProofCash->offsetExists($eCash['id']) ? $ccProofCash[$eCash['id']] : new \Collection();
			$eCash['opposite'] = ($sign !== NULL and self::getCashSign($eCash) === -$sign);
			$eCash['uncovered'] = ($eCash['proofStatus'] === \cash\Cash::NOT_REQUIRED) ? NULL : self::getUncovered($eCash['cProofCash'], $eCash['amountIncludingVat']);
		}

	}

	/**
	 * Ce que les justificatifs rattachés laissent du paiement de montant `$amount` (G3-7), par la règle
	 * de `CoverageLib::getCoverage()`. NULL quand elle ne dit rien.
	 */
	private static function getUncovered(\Collection $cLink, float $amount): ?float {

		$coverage = CoverageLib::getCoverage(array_values($cLink->getColumn('proof')), $amount);

		return ($coverage === NULL) ? NULL : round($coverage['total'] - $coverage['covered'], 2);

	}

	/**
	 * Pose sur la cible de chaque proposition ses justificatifs et ce qu'ils laissent à couvrir, comme
	 * sur les autres lignes du rattachement.
	 */
	public static function fillSuggestionsCovered(\Collection $cSuggestion): void {

		self::fillCashflows($cSuggestion->find(fn(Suggestion $eSuggestion) => $eSuggestion['source'] === Suggestion::CASHFLOW)->getColumnCollection('cashflow'), NULL);
		self::fillCashes($cSuggestion->find(fn(Suggestion $eSuggestion) => $eSuggestion['source'] === Suggestion::CASH)->getColumnCollection('cash'), NULL);

	}

	/**
	 * Ce que le justificatif couvre du seul paiement qui le porte, quand il n'en couvre qu'une partie
	 * (G3-7) : le montant qu'il oppose au paiement (`amount`) et celui du paiement (`total`), tous deux
	 * sans signe, ou NULL. Le montant opposé est celui que le paiement règle (`Proof::getAmountCompared()`),
	 * donc le reste à régler quand la lecture l'a prouvé, et non le TTC, comme pour l'écart de montant
	 * (`Proof::getAmountGap()`, décidé le 2026-11-14). Seul un justificatif rattaché à un seul paiement, une
	 * opération bancaire ou une ligne de caisse, compare son montant à un autre. Attend
	 * `ProofLib::fillLinks()`.
	 */
	public static function getCoverage(Proof $eProof): ?array {

		$eProof->expects(['reading', 'edited', 'cProofCashflow', 'cProofCash', 'cProofOperation']);

		if(
			$eProof->hasValues() === FALSE or
			$eProof['cProofOperation']->notEmpty() or
			$eProof['cProofCashflow']->count() + $eProof['cProofCash']->count() !== 1
		) {
			return NULL;
		}

		$amountCompared = $eProof->getAmountCompared();

		if($amountCompared === NULL) {
			return NULL;
		}

		$amount = $eProof['cProofCashflow']->notEmpty() ? $eProof['cProofCashflow']->first()['cashflow']['amount'] : $eProof['cProofCash']->first()['cash']['amountIncludingVat'];

		if((int)round(abs($amount) * 100) - (int)round(abs($amountCompared) * 100) <= 0) {
			return NULL;
		}

		return [
			'amount' => round(abs($amountCompared), 2),
			'total' => abs($amount),
		];

	}

	/**
	 * Pose sur chaque justificatif proposé ses rattachements (`ProofLib::fillLinks()`) et, s'il va dans
	 * l'autre sens que la ligne, `opposite` : la liste élargie les mentionne, comme côté opérations.
	 */
	public static function fillProofs(\Collection $cProof, ?int $sign): void {

		ProofLib::fillLinks($cProof);

		foreach($cProof as $eProof) {
			$eProof['opposite'] = ($sign !== NULL and self::getSign($eProof) === -$sign);
		}

	}

	public static function fillOperations(\Collection $cOperation): void {

		$ccProofOperation = $cOperation->empty() ? new \Collection() : Operation::model()
			->select(['id', 'hash', 'proof' => [...Proof::getNameSelection(), 'amount']])
			->whereHash('IN', $cOperation->getKeys())
			->sort(['id' => SORT_ASC])
			->getCollection(index: ['hash', 'id']);

		foreach($cOperation as $hash => $eOperation) {
			$eOperation['cProofOperation'] = $ccProofOperation->offsetExists($hash) ? $ccProofOperation[$hash] : new \Collection();
		}

	}

	/**
	 * Le rapprochement manuel tel qu'on l'a laissé en ouvrant un de ses éléments (le 2026-12-13) : l'onglet, la recherche
	 * de chaque onglet et les lignes cochées. L'adresse de l'élément les reçoit au clic (`ProofAttach.follow()`), la
	 * flèche de sa page les rend à la fiche (`ProofUi::urlOrigin()`), qui les reprend à l'ouverture
	 * (`ProofAttach.restore()`). Un onglet inconnu retombe sur Banque, et une ligne cochée qui n'est plus proposée
	 * n'a pas de case à cocher.
	 */
	public static function getAttachState(): array {

		$targets = ['cashflow', 'cash', 'operation'];

		return [
			'proofTab' => GET('proofTab', $targets, 'cashflow'),
			'proofSearch' => array_filter(array_intersect_key(GET('proofSearch', 'string[]'), array_flip($targets)), fn(string $search) => $search !== ''),
			'proofCashflow' => array_values(array_filter(GET('proofCashflow', 'int[]'), fn(int $id) => $id > 0)),
			'proofCash' => array_values(array_filter(GET('proofCash', 'int[]'), fn(int $id) => $id > 0)),
			'proofHash' => array_values(GET('proofHash', 'string[]')),
		];

	}

	/**
	 * Le justificatif dont la fiche a ouvert la page d'une opération bancaire, d'un cahier de caisse ou du livre journal
	 * (`ProofUi::getOriginQuery()`), avec son rapprochement manuel tel qu'on l'a laissé : la flèche de la page y ramène.
	 * Vide hors de ce cas. Rien ne se lit en base : la fiche valide elle-même l'accès.
	 */
	public static function getProofOrigin(): Proof {

		$id = GET('proofOrigin', 'int', 0);

		if($id <= 0) {
			return new Proof();
		}

		return new Proof([
			'id' => $id,
			'attachState' => self::getAttachState()
		]);

	}

}
?>
