<?php
namespace proof;

/**
 * « Créer les écritures » sur plusieurs justificatifs à la fois, depuis la liste « À traiter » (décidé le
 * 2026-12-14) : une trame et un payeur pour toute la sélection, une vérification qui range chaque pièce en
 * traitée ou ignorée avec sa raison, sans rien écrire, puis l'écriture, une pièce à la fois. Chaque pièce
 * traitée suit la saisie unitaire ouverte depuis sa fiche : son exercice et sa grille
 * (`WritingLib::prepareJournal()`), la trame (`WritingLib::choosePattern()`, bascule d'autoliquidation
 * comprise), la ligne du payeur (`WritingLib::getPayerOperation()`), puis l'enregistrement du formulaire
 * (`\journal\OperationCreateLib::create()`), sur l'entrée que le formulaire aurait postée. Aucune règle
 * comptable n'est écrite ici : ce Lib ne fait que choisir les pièces et bâtir cette entrée.
 *
 * Le lot n'écrit jamais d'opération bancaire, propre à chaque pièce : une pièce rapprochée est ignorée. La
 * sélection est homogène, ou ses pièces hors du tiers, du sens ou de la nature de la majorité sont ignorées
 * (décidé le 2026-12-14).
 */
class WritingBatchLib {

	/**
	 * Une page de la liste : « Tout sélectionner » ne coche jamais plus, et l'écriture d'une page tient dans une
	 * requête.
	 */
	const LIMIT = ProofSetting::PROOFS_PER_PAGE;

	// Les raisons d'ignorer une pièce, dans l'ordre où elles se jugent
	const WRITTEN = 'written';
	const ATTACHED = 'attached';
	const THIRD_PARTY_MISSING = 'thirdPartyMissing';
	const THIRD_PARTY = 'thirdParty';
	const DIRECTION = 'direction';
	const NATURE = 'nature';
	const CLOSED = 'closed';
	const CASH_RECEIPTS = 'cashReceipts';
	const NOT_PURCHASE = 'notPurchase';
	const READING = 'reading';
	const VAT_BILLED = 'vatBilled';
	const PATTERN = 'pattern';
	const VAT_GAP = 'vatGap';
	const PAYER = 'payer';
	const REFUSED = 'refused';

	// Les refus du lot entier, avant toute pièce
	const BATCH_EMPTY = 'empty';
	const BATCH_LIMIT = 'limit';
	const BATCH_PATTERN = 'pattern';
	const BATCH_PAYER = 'payer';
	const BATCH_PAYER_THIRD_PARTY = 'payer-third-party';

	/**
	 * Les justificatifs de la sélection, dans son ordre, tels que la saisie unitaire les lit. Un identifiant
	 * qui n'en désigne aucun disparaît.
	 */
	public static function getByIds(array $ids): \Collection {

		$cProof = new \Collection();

		foreach(array_slice(array_values(array_unique(array_map(intval(...), $ids))), 0, self::LIMIT + 1) as $id) {

			$eProof = WritingLib::getProof($id);

			if($eProof->notEmpty()) {
				$cProof[$eProof['id']] = $eProof;
			}

		}

		return $cProof;

	}

	/**
	 * Le tiers, le sens et la nature que la sélection partage : pour chacun, la valeur la plus fréquente, et à
	 * égalité celle de la première pièce qui la porte, le sens et la nature parmi les seules pièces du tiers retenu.
	 * Un tiers non reconnu ne compte pas : il ne fait jamais la référence. Le tiers choisi dans le panneau la
	 * remplace, s'il est l'un de ceux de la sélection : les pièces des autres sont ignorées. `thirdParties` rend les
	 * tiers de la sélection, du plus fréquent au moins fréquent, avec leur nombre de pièces ; `homogeneous` dit si
	 * toutes les pièces partagent les trois valeurs.
	 *
	 * @return array{eThirdParty: \thirdParty\ThirdParty, thirdParties: array<int, array{eThirdParty: \thirdParty\ThirdParty, count: int}>, direction: ?string, nature: ?string, homogeneous: bool}
	 */
	public static function getReference(\Collection $cProof, \thirdParty\ThirdParty $eThirdPartyChosen = new \thirdParty\ThirdParty()): array {

		$majority = function(array $values): mixed {

			$counts = [];

			foreach($values as $value) {
				$counts[$value] = ($counts[$value] ?? 0) + 1;
			}

			// arsort() garde l'ordre d'arrivée à égalité
			arsort($counts);

			return ($counts === []) ? NULL : array_key_first($counts);

		};

		$cProofThirdParty = $cProof->find(fn(Proof $eProof) => $eProof['thirdParty']->notEmpty());

		$counts = [];

		foreach($cProofThirdParty as $eProof) {
			$counts[$eProof['thirdParty']['id']] = ($counts[$eProof['thirdParty']['id']] ?? 0) + 1;
		}

		// arsort() garde l'ordre d'arrivée à égalité : la première pièce départage
		arsort($counts);

		$thirdParties = [];

		foreach($counts as $thirdPartyId => $count) {
			$thirdParties[$thirdPartyId] = [
				'eThirdParty' => $cProofThirdParty->find(fn(Proof $eProof) => $eProof['thirdParty']['id'] === $thirdPartyId)->first()['thirdParty'],
				'count' => $count,
			];
		}

		if($eThirdPartyChosen->notEmpty() and isset($thirdParties[$eThirdPartyChosen['id']])) {
			$eThirdParty = $thirdParties[$eThirdPartyChosen['id']]['eThirdParty'];
		} else {
			$eThirdParty = ($thirdParties === []) ? new \thirdParty\ThirdParty() : $thirdParties[array_key_first($thirdParties)]['eThirdParty'];
		}

		// Le sens et le type se lisent sur les seules pièces du tiers retenu : une pièce d'un autre tiers, ou sans tiers,
		// est déjà ignorée pour son tiers, et ne fait jamais ignorer une pièce du tiers retenu (décidé le 2026-12-14)
		$cProofReference = $cProofThirdParty->find(fn(Proof $eProof) => $eProof['thirdParty']->is($eThirdParty));

		$direction = $majority($cProofReference->find(fn(Proof $eProof) => $eProof['direction'] !== NULL)->getColumn('direction'));
		$nature = $majority($cProofReference->find(fn(Proof $eProof) => $eProof['nature'] !== NULL)->getColumn('nature'));

		$homogeneous = $cProof->find(fn(Proof $eProof) => (
			$eProof['thirdParty']->is($eThirdParty) === FALSE or
			$eProof['direction'] !== $direction or
			$eProof['nature'] !== $nature
		))->empty();

		return [
			'eThirdParty' => $eThirdParty,
			'thirdParties' => $thirdParties,
			'direction' => $direction,
			'nature' => $nature,
			'homogeneous' => ($eThirdParty->notEmpty() and $homogeneous),
		];

	}

	/**
	 * Les payeurs que le panneau propose pour toute la sélection : ceux de la saisie unitaire sur l'exercice affiché
	 * (`WritingLib::getPayers()`), et « Un associé » hors de l'entreprise individuelle. Jamais une opération
	 * bancaire, propre à chaque pièce. Chaque pièce rejuge ensuite le sien (`checkProof()`). Le payeur coché d'office
	 * est celui de la saisie unitaire : le premier qui n'est pas le salarié, qui demande un tiers.
	 *
	 * @return array{cAccountPayer: \Collection, withAssociate: bool, hasAssociate: bool, default: ?string}
	 */
	public static function getPayers(\structure\Structure $eStructure): array {

		$eFinancialYear = $eStructure['eFinancialYear'];
		$kind = WithoutProofLib::getKind($eFinancialYear);

		$cAccountPayer = WritingLib::getPayers($kind, $eFinancialYear);
		$eAccountDefault = $cAccountPayer->find(fn(\account\Account $eAccount) => $eAccount['class'] !== WritingLib::EMPLOYEE_CLASS)->first();

		return [
			'cAccountPayer' => $cAccountPayer,
			'withAssociate' => ($kind !== WithoutProofLib::INDIVIDUAL),
			'hasAssociate' => $cAccountPayer->find(fn(\account\Account $eAccount) => \account\AccountLib::isAssociateClass($eAccount['class'], $eFinancialYear))->notEmpty(),
			'default' => ($eAccountDefault === NULL) ? NULL : $eAccountDefault['class'],
		];

	}

	/** Le payeur posté, s'il est l'un de ceux que le panneau propose. */
	public static function isPayer(array $payers, ?string $payer): bool {

		return (
			$payer !== NULL and (
				$payers['cAccountPayer']->offsetExists($payer) or
				($payer === WritingLib::ASSOCIATE and $payers['withAssociate'])
			)
		);

	}

	/**
	 * Ce qui refuse le lot entier, avant de juger une pièce : une sélection vide ou trop grande, une trame
	 * qu'aucune pièce ne peut prendre, un payeur qui demande un tiers sans en avoir. `NULL` quand le lot se juge
	 * pièce par pièce.
	 */
	public static function getBatchRefusal(\structure\Structure $eStructure, \Collection $cProof, \journal\Pattern $ePattern, ?string $payer, \thirdParty\ThirdParty $eThirdPartyPayer): ?string {

		if($cProof->empty()) {
			return self::BATCH_EMPTY;
		}

		if($cProof->count() > self::LIMIT) {
			return self::BATCH_LIMIT;
		}

		if(
			$ePattern->empty() or
			$ePattern['status'] !== \journal\Pattern::ACTIVE or
			\journal\PatternLib::getLinesLoaded($ePattern)->empty()
		) {
			return self::BATCH_PATTERN;
		}

		if($payer === NULL or $payer === WritingLib::CASHFLOW) {
			return self::BATCH_PAYER;
		}

		// Comme « Payé par » : un associé n'est proposé que si la forme juridique en a, et il se nomme, comme le salarié
		if($payer === WritingLib::ASSOCIATE and WithoutProofLib::getKind($eStructure['eFinancialYear']) === WithoutProofLib::INDIVIDUAL) {
			return self::BATCH_PAYER;
		}

		if(in_array($payer, [WritingLib::ASSOCIATE, WritingLib::EMPLOYEE_CLASS], TRUE) and $eThirdPartyPayer->empty()) {
			return self::BATCH_PAYER_THIRD_PARTY;
		}

		return NULL;

	}

	/**
	 * La vérification, sans rien écrire : chaque pièce traitée avec l'entrée que sa saisie posterait, chaque pièce
	 * ignorée avec sa raison et, pour une trame ou un enregistrement refusés, les refus de la saisie unitaire.
	 *
	 * `paidAt` donne, pour chaque pièce traitée dont le paiement s'enregistre à part de la facture, la date de ce
	 * paiement : celle que la saisie poste en « Payé le », la date du justificatif (`getInput()`). Seul l'associé qui
	 * paie à l'engagement la facture d'un fournisseur en écrit un (`WritingLib::isAssociateSettlement()`).
	 *
	 * @return array{refusal: ?string, reference: array, treated: array<int, array>, paidAt: array<int, string>, ignored: array<int, array{reason: string, fails: string[]}>}
	 */
	public static function check(\structure\Structure $eStructure, \Collection $cProof, \journal\Pattern $ePattern, ?string $payer, \thirdParty\ThirdParty $eThirdPartyPayer, \thirdParty\ThirdParty $eThirdPartyReference = new \thirdParty\ThirdParty()): array {

		$eStructure->validate('canProof', 'canManageAccounting');

		$checked = [
			'refusal' => self::getBatchRefusal($eStructure, $cProof, $ePattern, $payer, $eThirdPartyPayer),
			'reference' => self::getReference($cProof, $eThirdPartyReference),
			'treated' => [],
			'paidAt' => [],
			'ignored' => [],
		];

		if($checked['refusal'] !== NULL) {
			return $checked;
		}

		foreach($cProof as $eProof) {

			$verdict = self::checkProof($eStructure, $eProof, $ePattern, $payer, $eThirdPartyPayer, $checked['reference']);

			if($verdict['reason'] === NULL) {

				$checked['treated'][$eProof['id']] = $verdict['input'];

				if($verdict['paidAt'] !== NULL) {
					$checked['paidAt'][$eProof['id']] = $verdict['paidAt'];
				}

			} else {
				$checked['ignored'][$eProof['id']] = ['reason' => $verdict['reason'], 'fails' => $verdict['fails']];
			}

		}

		return $checked;

	}

	/**
	 * L'écriture, une pièce à la fois et une transaction par pièce : chaque pièce se rejuge d'abord comme à la
	 * vérification, relue en base, puis la trame se choisit et la saisie s'enregistre dans la même transaction.
	 * Une pièce qui change entre la vérification et l'écriture est ignorée et comptée, sans défaire les autres.
	 * La sélection se relit ici, et la référence avec elle : rien de la vérification ne vient du client.
	 *
	 * `write()` s'appelle hors de toute transaction : le `rollBack()` d'une pièce refusée vide la pile entière
	 * (`Module::rollBack()`, sans savepoint), donc une transaction ouverte autour perdrait les pièces déjà écrites.
	 * Les refus d'une pièce passent aussi par la chaîne d'erreur (`Fail::log()` de la saisie) : l'appelant ne les
	 * conclut par aucun `$fw->validate()`, il lit `ignored`. `hashes` rend les groupes d'écritures créés, factures et
	 * règlements, que le lien vers le livre journal désigne.
	 *
	 * @return array{refusal: ?string, written: int[], hashes: string[], ignored: array<int, array{reason: string, fails: string[]}>}
	 */
	public static function write(\structure\Structure $eStructure, array $ids, \journal\Pattern $ePattern, ?string $payer, \thirdParty\ThirdParty $eThirdPartyPayer, \thirdParty\ThirdParty $eThirdPartyReference = new \thirdParty\ThirdParty()): array {

		$eStructure->validate('canProof', 'canManageAccounting');

		$cProof = self::getByIds($ids);

		$written = [
			'refusal' => self::getBatchRefusal($eStructure, $cProof, $ePattern, $payer, $eThirdPartyPayer),
			'written' => [],
			'hashes' => [],
			'ignored' => [],
		];

		if($written['refusal'] !== NULL) {
			return $written;
		}

		$reference = self::getReference($cProof, $eThirdPartyReference);

		foreach($cProof->getIds() as $id) {

			$verdict = self::writeProof($eStructure, $id, $ePattern, $payer, $eThirdPartyPayer, $reference);

			if($verdict['reason'] === NULL) {
				$written['written'][] = $id;
				$written['hashes'] = [...$written['hashes'], ...$verdict['hashes']];
			} else {
				$written['ignored'][$id] = ['reason' => $verdict['reason'], 'fails' => $verdict['fails']];
			}

		}

		return $written;

	}

	/**
	 * Une pièce, dans sa transaction. Un refus lève le `FailAction` de la saisie unitaire, qui a déjà annulé la
	 * transaction quand il venait de l'intérieur : `rollBack()` ne la rouvre pas, et rend la main proprement
	 * quand le refus venait d'avant.
	 *
	 * @return array{reason: ?string, fails: string[], hashes: string[]}
	 */
	private static function writeProof(\structure\Structure $eStructure, int $id, \journal\Pattern $ePattern, ?string $payer, \thirdParty\ThirdParty $eThirdPartyPayer, array $reference): array {

		$fw = new \FailWatch();

		\journal\Operation::model()->beginTransaction();

		try {

			$eProof = WritingLib::getProof($id);

			$verdict = $eProof->empty() ?
				['reason' => self::REFUSED, 'fails' => [], 'input' => NULL] :
				self::checkProof($eStructure, $eProof, $ePattern, $payer, $eThirdPartyPayer, $reference);

			// Rien n'est écrit avant le jugement de la pièce : la transaction se referme sans rien défaire
			if($verdict['reason'] !== NULL) {
				\journal\Operation::model()->commit();
				return ['reason' => $verdict['reason'], 'fails' => $verdict['fails'], 'hashes' => []];
			}

			$eFinancialYear = WritingLib::getFinancialYearForJournal($eProof, $eStructure['eFinancialYear']);

			// La trame comme `operation:selectPattern` la choisit, bascule d'autoliquidation comprise, puis l'entrée
			// rebâtie sur la pièce telle que ce choix l'a laissée
			['cOperationCharge' => $cOperationCharge, 'proofWriting' => $proofWriting] = WritingLib::choosePattern($eStructure, $eProof, $ePattern, $eFinancialYear);

			$fw->validate();

			$input = self::getInput($eStructure, $proofWriting, $cOperationCharge, $ePattern, $payer, $eThirdPartyPayer, $eFinancialYear);

			$hashes = \journal\OperationCreateLib::create($eStructure, $input)['hashes'];

			\journal\Operation::model()->commit();

			return ['reason' => NULL, 'fails' => [], 'hashes' => $hashes];

		} catch(\FailAction) {

			\journal\Operation::model()->rollBack();

			return ['reason' => self::REFUSED, 'fails' => array_column($fw->get(), 1), 'hashes' => []];

		} catch(\NotExpectedAction) {

			\journal\Operation::model()->rollBack();

			return ['reason' => self::REFUSED, 'fails' => [], 'hashes' => []];

		}

	}

	/**
	 * Le jugement d'une pièce, sans rien écrire. Les raisons se prennent dans l'ordre des constantes, la
	 * première qui tient est rendue.
	 *
	 * @return array{reason: ?string, fails: string[], input: ?array, paidAt: ?string}
	 */
	private static function checkProof(\structure\Structure $eStructure, Proof $eProof, \journal\Pattern $ePattern, ?string $payer, \thirdParty\ThirdParty $eThirdPartyPayer, array $reference): array {

		$ignored = fn(string $reason, array $fails = []) => ['reason' => $reason, 'fails' => $fails, 'input' => NULL, 'paidAt' => NULL];

		// Une écriture qui porte la pièce, ou son numéro et son tiers : la fiche propose alors « Voir l'écriture »
		if($eProof['written'] or WritingLib::getOperationByNumber($eProof)->notEmpty()) {
			return $ignored(self::WRITTEN);
		}

		if($eProof['attached']) {
			return $ignored(self::ATTACHED);
		}

		// Sans tiers, la pièce n'en a pas d'autre : c'est sa reconnaissance qui manque, que la fiche corrige
		if($eProof['thirdParty']->empty()) {
			return $ignored(self::THIRD_PARTY_MISSING);
		}

		if($eProof['thirdParty']->is($reference['eThirdParty']) === FALSE) {
			return $ignored(self::THIRD_PARTY);
		}

		if($eProof['direction'] !== $reference['direction']) {
			return $ignored(self::DIRECTION);
		}

		if($eProof['nature'] !== $reference['nature']) {
			return $ignored(self::NATURE);
		}

		$eFinancialYear = WritingLib::getFinancialYearForJournal($eProof, $eStructure['eFinancialYear']);

		if($eFinancialYear->empty() or $eFinancialYear['status'] !== \financialYear\FinancialYear::OPEN) {
			return $ignored(self::CLOSED);
		}

		if($eFinancialYear->isCashReceipts()) {
			return $ignored(self::CASH_RECEIPTS);
		}

		// Un échéancier ne s'écrit qu'avec le règlement de son échéance, par l'opération bancaire qui la prélève
		if(
			$eProof['direction'] !== Proof::IN or
			$eProof->isCashMovement() or
			$eProof->isTaxPayment() or
			$eProof->isReminder() or
			$eProof->isPayslip() or
			$eProof->isBankStatement() or
			$eProof->isPaymentSchedule() or
			$eProof->getInstallments() !== NULL
		) {
			return $ignored(self::NOT_PURCHASE);
		}

		$eProofConverted = WritingLib::convert($eProof);

		if($eProof['amount'] === NULL or WritingLib::getFill($eProofConverted, abs($eProofConverted['amount']), WritingLib::getType($eProofConverted)) === NULL) {
			return $ignored(self::READING);
		}

		// Ce qui reste de `isWritable()` : le droit d'écrire la pièce, et qu'elle soit active
		if(WritingLib::isWritable($eStructure, $eProof, $eFinancialYear) === FALSE) {
			return $ignored(self::REFUSED);
		}

		$chosen = WritingLib::computeChosenPattern($eStructure, $eProof, $ePattern, $eFinancialYear);

		// La saisie unitaire laisserait la TVA facturée sur la ligne de la trame, sans autoliquidation : à revoir pièce par pièce
		if(
			self::isAutoLiquidationPattern($ePattern) and
			$eProof->isAutoLiquidated() === FALSE and
			array_filter($eProof['vatByRate'] ?? [], fn(array $rate) => round((float)$rate['amount'], 2) !== 0.0) !== []
		) {
			return $ignored(self::VAT_BILLED);
		}

		if($chosen['refusal'] !== NULL) {

			return match($chosen['refusal'][0]) {
				'patternProofWritten' => $ignored(self::WRITTEN),
				'patternProofUnreliable' => $ignored(self::READING),
				default => $ignored(self::PATTERN, ['Pattern::'.$chosen['refusal'][0]]),
			};

		}

		// L'écart que la saisie unitaire bloque jusqu'à ce que la TVA de la grille soit corrigée à la main
		if($chosen['vatGap'] !== NULL) {
			return $ignored(self::VAT_GAP);
		}

		// La date de la pièce tombe hors de l'exercice où elle s'écrit : la saisie unitaire la demande
		if($chosen['cOperationCharge']->first()['date'] === NULL) {
			return $ignored(($eProof['date'] === NULL) ? self::READING : self::CLOSED);
		}

		$proofWriting = $chosen['proofWriting'];

		$isProposed = ($payer === WritingLib::ASSOCIATE) ? $proofWriting['withAssociate'] : $proofWriting['cAccountPayer']->offsetExists($payer);

		if($isProposed === FALSE) {
			return $ignored(self::PAYER);
		}

		$input = self::getInput($eStructure, $proofWriting, $chosen['cOperationCharge'], $ePattern, $payer, $eThirdPartyPayer, $eFinancialYear);

		// Ce que l'enregistrement juge avant d'écrire quoi que ce soit : les comptes, puis la pièce et son payeur
		$fw = new \FailWatch();
		$journal = ['isAssociateSettlement' => FALSE, 'paidAt' => NULL];

		try {

			\journal\OperationLib::checkAccountNumbers($input, ($payer === WritingLib::ASSOCIATE) ? [0] : []);

			if($fw->ok()) {
				$journal = WritingLib::checkJournal($eStructure, $eProof['id'], $payer, $input);
			}

		} catch(\NotExpectedAction) {
			return $ignored(self::PAYER);
		}

		if($fw->ok() === FALSE) {

			$fails = array_column($fw->get(), 1);
			$isPayer = array_filter($fails, fn(string $fail) => str_contains($fail, '::paidBy.') or str_contains($fail, '::paidAt.')) !== [];

			return $ignored($isPayer ? self::PAYER : self::REFUSED, $fails);

		}

		return ['reason' => NULL, 'fails' => [], 'input' => $input, 'paidAt' => $journal['isAssociateSettlement'] ? $journal['paidAt'] : NULL];

	}

	/**
	 * La trame autoliquide : une ligne qui porte tout le montant, en autoliquidation, comme celles qui
	 * basculent la pièce (`WritingLib::choosePattern()`).
	 */
	private static function isAutoLiquidationPattern(\journal\Pattern $ePattern): bool {

		if(\journal\PatternLib::isSplit($ePattern)) {
			return FALSE;
		}

		$ePatternLine = \journal\PatternLib::getLinesLoaded($ePattern)->find(fn(\journal\PatternLine $e) => $e['amountMode'] === \journal\PatternLine::FULL)->first();

		return ($ePatternLine !== NULL and $ePatternLine['vatRule'] === \journal\PatternLine::VAT_AUTO_LIQUIDATION);

	}

	/**
	 * L'entrée que le formulaire de la saisie poste pour cette pièce, une fois la trame et le payeur choisis :
	 * la ligne du payeur d'abord, comme `writing:selectPaidBy` la rend, puis les écritures de charge de la trame,
	 * chacune avec les champs que la grille affiche (`OperationWriteUi::getFieldsCreateGrid()`). Les champs de
	 * TVA n'existent que chez une structure assujettie, et le règlement reste vide, comme le formulaire l'ouvre.
	 */
	public static function getInput(\structure\Structure $eStructure, array $proofWriting, \Collection $cOperationCharge, \journal\Pattern $ePattern, string $payer, \thirdParty\ThirdParty $eThirdPartyPayer, \financialYear\FinancialYear $eFinancialYear): array {

		$eProof = $proofWriting['eProof'];

		$column = WritingLib::getPayerColumn($proofWriting, $payer, $eFinancialYear);
		$eOperationPayer = WritingLib::getPayerOperation($proofWriting, $column, $cOperationCharge, $eFinancialYear);

		// Revenue à « Un associé », la ligne du payeur reprend l'associé choisi ; le salarié se choisit dans la grille
		if($payer === WritingLib::ASSOCIATE and $column === $payer) {

			$eOperationPayer['thirdParty'] = $eThirdPartyPayer;
			$eOperationPayer['accountLabel'] = WritingLib::getAssociateLine($eThirdPartyPayer, $eFinancialYear)['accountLabel'];

		} else if($payer === WritingLib::EMPLOYEE_CLASS) {
			$eOperationPayer['thirdParty'] = $eThirdPartyPayer;
		}

		// La grille de la saisie rend la ligne du payeur sans règle de TVA, et le formulaire la poste vide : « Aucune
		// règle », que l'enregistrement laisse à NULL au lieu de reprendre celle du compte
		$eOperationPayer['vatRule'] = NULL;

		$cOperation = new \Collection([$eOperationPayer]);

		foreach($cOperationCharge as $eOperation) {
			$cOperation[] = $eOperation;
		}

		// La saisie ouverte depuis une pièce d'achat la range au journal des achats (`operation:create`)
		$isPurchase = in_array($eProof['nature'], [Proof::INVOICE, Proof::CREDIT_NOTE, Proof::RECEIPT, Proof::PAYMENT_SCHEDULE], TRUE);
		$eJournalCode = $isPurchase ? \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_BUY) : new \journal\JournalCode();

		$hasVat = \financialYear\FinancialYearLib::getHasVatByFinancialYear($eStructure, $eFinancialYear);

		$input = [
			'proof' => (string)$eProof['id'],
			'paidBy' => $payer,
			'paidAt' => (string)$eProof['date'],
			'pattern' => (string)$ePattern['id'],
			'financialYear' => (string)$eFinancialYear['id'],
			'journalCode' => $eJournalCode->empty() ? '' : (string)$eJournalCode['id'],
		];

		if($payer === WritingLib::ASSOCIATE) {
			$input['associate'] = [0 => (string)$eThirdPartyPayer['id']];
		}

		$index = 0;

		foreach($cOperation as $eOperation) {

			$input['date'][$index] = (string)$eOperation['date'];
			$input['document'][$index] = (string)$eOperation['document'];
			$input['thirdParty'][$index] = $eOperation['thirdParty']->empty() ? '' : (string)$eOperation['thirdParty']['id'];
			$input['accountNumber'][$index] = (string)$eOperation['accountNumber'];
			$input['accountLabel'][$index] = (string)$eOperation['accountLabel'];
			$input['description'][$index] = (string)$eOperation['description'];
			$input['type'][$index] = $eOperation['type'];
			$input['paymentDate'][$index] = '';
			$input['paymentMethod'][$index] = '';
			$input['amount'][$index] = (string)$eOperation['amount'];

			if($hasVat) {
				$input['vatValue'][$index] = (string)$eOperation['vatAmount'];
				$input['vatRate'][$index] = (string)$eOperation['vatRate'];
				$input['amountIncludingVAT'][$index] = (string)$eOperation['amountIncludingVAT'];
				$input['vatRule'][$index] = (string)$eOperation['vatRule'];
			}

			$index++;

		}

		return $input;

	}

}
?>
