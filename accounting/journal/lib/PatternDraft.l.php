<?php
namespace journal;

/**
 * Reconstitue une trame de saisie à partir d'un groupe d'écritures déjà enregistré.
 *
 * C'est l'inverse de PatternLib::toOperations(), et l'inverse n'est pas symétrique : une trame ne
 * décrit jamais l'écriture d'entrée, seulement ce que la saisie ajoute autour d'elle. L'écran de
 * saisie pose la contrepartie lui-même (page/operation.p.php, où $data->e ouvre la collection avant
 * les écritures de la trame) et la trame ventile son montant TTC sur le reste. Retrouver une trame
 * demande donc, dans l'ordre : replier la TVA sur les lignes qui la portent, désigner la
 * contrepartie, puis calculer les parts qui redonnent les autres lignes.
 *
 * Une trame n'est pas datée et ne porte pas de montant : le résultat est un modèle, pas une copie.
 * Deux écarts sont assumés — les parts sont arrondies au centième de pourcent, et le libellé d'une
 * écriture n'est repris que lorsqu'il distingue les lignes entre elles.
 */
class PatternDraftLib {

	const OPENING = 'opening';
	const ASSET = 'asset';
	const AUTO_LIQUIDATION = 'autoLiquidation';
	const NO_COUNTERPART = 'noCounterpart';
	const SEVERAL_TREASURY = 'severalTreasury';
	const NO_LINE = 'noLine';
	const UNBALANCED = 'unbalanced';
	const VAT_PARTIAL = 'vatPartial';
	const ACCOUNT_UNKNOWN = 'accountUnknown';
	const ACCOUNT_INCONSISTENT = 'accountInconsistent';

	/** Les comptes où atterrit la part privée d'une dépense : exploitant et compte courant d'associé. */
	const PRIVATE_CLASSES = [
		\account\AccountSetting::OWNER_S_ACCOUNT_CLASS,
		\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS,
	];

	/**
	 * La trame que ce groupe d'écritures décrit, ou une trame vide et le motif du refus.
	 *
	 * L'élément rendu n'existe pas en base : il porte cPatternLine et cPatternThirdParty pour que
	 * l'écran d'édition l'affiche comme il afficherait une trame enregistrée.
	 */
	public static function getDraft(\Collection $cOperation, ?string &$refusal = NULL): Pattern {

		$refusal = NULL;

		foreach($cOperation as $eOperation) {

			if($eOperation['isOpening'] or OperationLib::isResultAllocationHash($eOperation['hash'])) {
				return self::refuse(self::OPENING, $refusal);
			}

			if($eOperation['cOperationAsset']->notEmpty()) {
				return self::refuse(self::ASSET, $refusal);
			}

			// L'auto-liquidation ajoute la TVA au montant saisi au lieu de l'en extraire, et l'inscrit
			// deux fois, due et déductible. Replier ces deux écritures sur leur ligne rendrait un TTC
			// qui n'est pas celui que la trame ventilerait.
			if($eOperation['vatRule'] === Operation::VAT_AUTO_LIQUIDATION) {
				return self::refuse(self::AUTO_LIQUIDATION, $refusal);
			}

		}

		[$cOperationLine, $amountsPaid, $vats] = self::foldVat($cOperation);

		// Un règlement partagé entre deux comptes de trésorerie : la trame ventilerait alors la
		// charge sur les comptes de banque, ce que le modèle accepte et que le métier ne veut pas.
		// Le partage se refait à chaque saisie, il ne se met pas en modèle.
		$cOperationTreasury = $cOperationLine->find(fn(Operation $eOperation) => \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], (string)\account\AccountSetting::FINANCIAL_GENERAL_CLASS));

		if($cOperationTreasury->count() > 1) {
			return self::refuse(self::SEVERAL_TREASURY, $refusal);
		}

		$eOperationCounterpart = self::getCounterpart($cOperationLine, $amountsPaid);

		if($eOperationCounterpart->empty()) {
			return self::refuse(self::NO_COUNTERPART, $refusal);
		}

		$total = $amountsPaid[$eOperationCounterpart['id']];

		// Une écriture à zéro ne produirait aucune ligne au rejeu (PatternLib::toOperations l'écarte
		// sur sa base) : elle sortirait de la trame après y avoir faussé les parts.
		$cOperationLine = $cOperationLine->find(fn(Operation $eOperation) => (
			$eOperation->is($eOperationCounterpart) === FALSE
			and round($amountsPaid[$eOperation['id']], 2) !== 0.0
		));

		if($cOperationLine->empty()) {
			return self::refuse(self::NO_LINE, $refusal);
		}

		$allocated = $cOperationLine->sum(fn(Operation $eOperation) => $amountsPaid[$eOperation['id']]);

		if(round($allocated - $total, 2) !== 0.0 or round($total, 2) === 0.0) {
			return self::refuse(self::UNBALANCED, $refusal);
		}

		$eOperationPrivate = self::getPrivateShare($cOperationLine, $vats);
		$privateShare = $eOperationPrivate->notEmpty()
			? round($amountsPaid[$eOperationPrivate['id']] / $total * 100, 2)
			: 0.0;

		// Le schéma borne la part à un centième de pourcent : en deçà, la trame ne saurait pas la
		// porter, et la ligne reste une écriture comme les autres.
		if($privateShare < 0.01) {

			$eOperationPrivate = new Operation();
			$privateShare = 0.0;

		} else {

			$idPrivate = $eOperationPrivate['id'];
			$cOperationLine = $cOperationLine->find(fn(Operation $eOperation) => $eOperation['id'] !== $idPrivate);

		}

		if($cOperationLine->empty()) {
			return self::refuse(self::NO_LINE, $refusal);
		}

		$refusalAccount = self::getAccountRefusal($cOperationLine, $eOperationPrivate);

		if($refusalAccount !== NULL) {
			return self::refuse($refusalAccount, $refusal);
		}

		[$coefficients, $amountsIncludingVat, $vatLeft] = self::getVatShares($cOperationLine, $amountsPaid, $vats);
		$eOperationComplement = self::getVatComplement($cOperationLine, $amountsPaid, $coefficients, $vatLeft);

		// PatternLib::checkVatComplement refuse une déduction partielle que rien ne complète : sans
		// l'écriture qui reçoit le reste, la trame serait construite mais inenregistrable.
		if($vatLeft !== 0.0 and $eOperationComplement->empty()) {
			return self::refuse(self::VAT_PARTIAL, $refusal);
		}

		$cPatternLine = self::prepareLines(
			$cOperationLine, $eOperationComplement,
			$amountsIncludingVat, $coefficients,
			round($total - ($eOperationPrivate->notEmpty() ? $amountsPaid[$eOperationPrivate['id']] : 0.0), 2)
		);

		return self::prepare($cOperation, $cPatternLine, $eOperationPrivate, $privateShare);

	}

	private static function refuse(string $reason, ?string &$refusal): Pattern {

		$refusal = $reason;

		return new Pattern([
			'id' => NULL,
			'cPatternLine' => new \Collection(),
			'cPatternThirdParty' => new \Collection(),
		]);

	}

	/**
	 * Le refus que les comptes du groupe imposent, s'il y en a un.
	 *
	 * La trame recopie le compte et le compte détaillé de chaque écriture, et build() les contrôle
	 * ensuite : PatternLine exige que le compte soit au plan (`accountNumber.notExists`) et que le
	 * détaillé en descende (`accountLabel.inconsistency`), Pattern pose les deux mêmes contrôles sur
	 * la part privée. Une écriture peut n'en respecter aucun, son exercice ayant eu un autre plan.
	 * Sans ce tri, l'écran proposerait une trame que l'enregistrement refuserait ensuite sur un champ
	 * que l'utilisateur n'a pas rempli.
	 */
	private static function getAccountRefusal(\Collection $cOperationLine, Operation $eOperationPrivate): ?string {

		$cOperationChecked = new \Collection($cOperationLine->getArrayCopy());

		if($eOperationPrivate->notEmpty()) {
			$cOperationChecked[] = $eOperationPrivate;
		}

		foreach($cOperationChecked as $eOperation) {

			if(\account\AccountLib::askByClass($eOperation['accountNumber'])->empty()) {
				return self::ACCOUNT_UNKNOWN;
			}

			if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], $eOperation['accountNumber']) === FALSE) {
				return self::ACCOUNT_INCONSISTENT;
			}

		}

		return NULL;

	}

	/**
	 * Les écritures qui portent une ligne, et leur TTC.
	 *
	 * Une écriture de TVA pointe la ligne qu'elle complète par `operation` (OperationLib::createVatOperation),
	 * et rien d'autre dans un groupe ne pointe quoi que ce soit : c'est le critère qui sépare les deux
	 * familles. La TVA est comptée dans le sens de sa ligne, et retranchée dans l'autre — la
	 * régularisation d'acompte (OperationLib::manageDeposit) inscrit une contrepartie de sens inverse
	 * sous la même ligne, et les deux doivent s'annuler.
	 */
	private static function foldVat(\Collection $cOperation): array {

		$cOperationLine = $cOperation->find(fn(Operation $eOperation) => $eOperation['operation']->empty());

		$amountsPaid = [];
		$vats = [];

		foreach($cOperationLine as $id => $eOperation) {
			$amountsPaid[$id] = (float)$eOperation['amount'];
			$vats[$id] = 0.0;
		}

		foreach($cOperation as $eOperationVat) {

			if($eOperationVat['operation']->empty()) {
				continue;
			}

			$id = $eOperationVat['operation']['id'];

			if($cOperationLine->offsetExists($id) === FALSE) {
				continue;
			}

			$amount = ($eOperationVat['type'] === $cOperationLine[$id]['type'])
				? (float)$eOperationVat['amount']
				: -(float)$eOperationVat['amount'];

			$vats[$id] = round($vats[$id] + $amount, 2);
			$amountsPaid[$id] = round($amountsPaid[$id] + $amount, 2);

		}

		return [$cOperationLine, $amountsPaid, $vats];

	}

	/**
	 * L'écriture que l'utilisateur saisirait lui-même avant d'appeler la trame.
	 *
	 * Elle est seule de son sens, puisque la trame ventile son montant sur toutes les autres. Quand
	 * les deux sens n'ont qu'une écriture — une vente au comptant, un règlement de facture — trois
	 * départages successifs : l'opération bancaire rattachée, qui ne ment jamais ; la trésorerie ;
	 * le tiers. Aucun des trois ne tranchant, le groupe reste ambigu et n'est pas repris.
	 */
	private static function getCounterpart(\Collection $cOperationLine, array $amountsIncludingVat): Operation {

		$cOperationCandidate = new \Collection();

		foreach([Operation::DEBIT, Operation::CREDIT] as $type) {

			$cOperationType = $cOperationLine->find(fn(Operation $eOperation) => $eOperation['type'] === $type);

			if($cOperationType->count() === 1) {
				$cOperationCandidate[] = $cOperationType->first();
			}

		}

		if($cOperationCandidate->count() === 1) {
			return $cOperationCandidate->first();
		}

		if($cOperationCandidate->count() !== 2) {
			return new Operation();
		}

		$cOperationAttached = $cOperationCandidate->find(fn(Operation $eOperation) => $eOperation['cOperationCashflow']->notEmpty());

		if($cOperationAttached->count() === 1) {
			return $cOperationAttached->first();
		}

		$classes = [
			\account\AccountSetting::FINANCIAL_GENERAL_CLASS,
			\account\AccountSetting::THIRD_PARTY_GENERAL_CLASS,
		];

		foreach($classes as $class) {

			$cOperationClass = $cOperationCandidate->find(fn(Operation $eOperation) => \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], (string)$class));

			if($cOperationClass->count() === 1) {
				return $cOperationClass->first();
			}

		}

		return new Operation();

	}

	/**
	 * L'écriture qui reçoit la part privée, s'il y en a une.
	 *
	 * Elle se distingue de la contrepartie par son sens — la part privée suit les lignes, la
	 * contrepartie les affronte — et par son compte. Elle ne porte jamais de TVA : la part se
	 * prélève sur le TTC avant tout autre calcul (PatternLib::takePrivateShare).
	 */
	private static function getPrivateShare(\Collection $cOperationLine, array $vats): Operation {

		if($cOperationLine->count() < 2) {
			return new Operation();
		}

		$cOperationPrivate = $cOperationLine->find(fn(Operation $eOperation) => (
			\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], self::PRIVATE_CLASSES)
			and round($vats[$eOperation['id']], 2) === 0.0
		));

		return ($cOperationPrivate->count() === 1) ? $cOperationPrivate->first() : new Operation();

	}

	/**
	 * La règle de TVA à écrire sur la ligne de trame.
	 *
	 * Celle de l'écriture quand elle en porte une. Sinon, celle que le compte de TVA employé désigne :
	 * l'écriture a bel et bien versé sa TVA quelque part, et c'est là que se lit ce que la trame devra
	 * refaire. C'est ce qui permet de rejouer une saisie que le plan seul interdirait — 590 lignes sur
	 * une structure au 2026-09-08, dont 551 au 44573, toutes sans règle propre.
	 *
	 * Rendre la règle explicitement, plutôt que de laisser la ligne hériter du compte, est ce qui
	 * fait tenir le rejeu : sans elle, OperationLib::manageVat() ne saurait pas à quel compte de TVA
	 * verser sur un compte que le plan dit exonéré.
	 */
	private static function getVatRule(Operation $eOperation): ?string {

		if($eOperation['vatRule'] !== NULL) {
			return $eOperation['vatRule'];
		}

		$vatAccountNumber = (string)$eOperation['vatAccountNumber'];

		if(str_starts_with($vatAccountNumber, \account\AccountSetting::VAT_SELL_CLASS_PREFIX)) {
			return Operation::VAT_STD_COLLECTED;
		}

		if(str_starts_with($vatAccountNumber, \account\AccountSetting::VAT_BUY_CLASS_PREFIX)) {
			return Operation::VAT_STD_DEDUCTIBLE;
		}

		return NULL;

	}

	/**
	 * Ce que la TVA dit de chaque ligne : sa part déduite, sa base à ventiler, et le reste à reporter.
	 *
	 * Deux montants cohabitent et il faut les distinguer, sinon une déduction partielle fausse tout.
	 * Ce qu'une ligne a coûté est son hors taxes plus la TVA réellement inscrite, et c'est cette
	 * somme qui équilibre le groupe. Ce que la trame ventile est son hors taxes plus la TVA que le
	 * taux appelle, déduite ou non — PatternLib::toOperations extrait la TVA de la base d'abord, et
	 * n'applique le coefficient qu'ensuite. La TVA appelée se lit sur le hors taxes seul :
	 * V = amount × taux, quel que soit le coefficient.
	 *
	 * Un centime d'écart entre la TVA inscrite et la TVA appelée n'est pas une déduction partielle :
	 * la saisie arrondit à l'extraction, la trame arrondit à la multiplication, et les deux ne
	 * tombent pas toujours ensemble. Sans cette tolérance, une écriture ordinaire réclamerait une
	 * écriture de complément qui n'existe pas.
	 */
	private static function getVatShares(\Collection $cOperationLine, array $amountsPaid, array $vats): array {

		$coefficients = [];
		$amountsIncludingVat = [];
		$vatLeft = 0.0;

		foreach($cOperationLine as $id => $eOperation) {

			$rate = (float)$eOperation['vatRate'];

			// Ce que la ligne a le droit de porter, c'est PatternLine::acceptsVat() qui le dit, et son
			// verdict dépend de la règle autant que du compte : sur un compte que le plan dit exonéré,
			// seule une règle qui nomme son compte de TVA débloque la ligne.
			if(round($vats[$id], 2) === 0.0 or $rate === 0.0 or PatternLine::acceptsVat($eOperation['accountNumber'], self::getVatRule($eOperation)) === FALSE) {

				$coefficients[$id] = NULL;
				$amountsIncludingVat[$id] = $amountsPaid[$id];

				continue;

			}

			$expected = round((float)$eOperation['amount'] * $rate / 100, 2);

			// Un coefficient de déduction est une valeur de politique fiscale — 100 %, 80 % sur le
			// carburant d'un véhicule de tourisme — jamais 99,97 %. Au-delà de ce seuil l'écart vient
			// d'ailleurs : la saisie recopie la TVA de la facture quand la trame l'extrait du TTC, et
			// les deux ne tombent pas au centime. L'écart est alors absorbé et non reporté, sans quoi
			// la trame réclamerait une écriture de complément que le groupe ne porte pas.
			if($expected === 0.0 or $vats[$id] >= round($expected * 0.99, 2)) {

				$coefficients[$id] = 100.0;
				$amountsIncludingVat[$id] = $amountsPaid[$id];

				continue;

			}

			$coefficients[$id] = round($vats[$id] / $expected * 100, 2);
			$amountsIncludingVat[$id] = round((float)$eOperation['amount'] + $expected, 2);
			$vatLeft = round($vatLeft + $expected - $vats[$id], 2);

		}

		return [$coefficients, $amountsIncludingVat, $vatLeft];

	}

	/** L'écriture qui recueille la TVA non déduite : celle, sans TVA propre, dont le montant est ce reste. */
	private static function getVatComplement(\Collection $cOperationLine, array $amountsPaid, array $coefficients, float $vatLeft): Operation {

		if($vatLeft === 0.0) {
			return new Operation();
		}

		$cOperationComplement = $cOperationLine->find(fn(Operation $eOperation) => (
			$coefficients[$eOperation['id']] === NULL
			and round($amountsPaid[$eOperation['id']] - $vatLeft, 2) === 0.0
		));

		return $cOperationComplement->empty() ? new Operation() : $cOperationComplement->first();

	}

	/** La trame elle-même : ce que la saisie répétera d'un groupe à l'autre. */
	private static function prepare(\Collection $cOperation, \Collection $cPatternLine, Operation $eOperationPrivate, float $privateShare): Pattern {

		$ePattern = new Pattern([
			'id' => NULL,
			'name' => self::getName($cPatternLine),
			'document' => self::getDocument($cOperation),
			'privateShare' => $eOperationPrivate->notEmpty() ? $privateShare : NULL,
			'privateAccountNumber' => $eOperationPrivate->notEmpty() ? $eOperationPrivate['accountNumber'] : NULL,
			'privateAccountLabel' => $eOperationPrivate->notEmpty() ? $eOperationPrivate['accountLabel'] : NULL,
			'cPatternLine' => $cPatternLine,
			'cPatternThirdParty' => new \Collection(),
		]);

		$cThirdParty = $cOperation
			->getColumnCollection('thirdParty')
			->find(fn(\thirdParty\ThirdParty $eThirdParty) => $eThirdParty->notEmpty(), preserveKeys: FALSE);

		if($cThirdParty->notEmpty()) {

			$ePattern['cPatternThirdParty'] = new \Collection([
				new PatternThirdParty(['pattern' => $ePattern, 'thirdParty' => $cThirdParty->first()]),
			]);

		}

		return $ePattern;

	}

	/** Les écritures de la trame, dans l'ordre où le groupe les porte. */
	private static function prepareLines(
		\Collection $cOperationLine, Operation $eOperationComplement,
		array $amountsIncludingVat, array $coefficients, float $net
	): \Collection {

		$cPatternLine = new \Collection();

		$descriptions = array_unique($cOperationLine->makeArray(fn(Operation $eOperation) => $eOperation['description']));
		$hasOwnDescriptions = (count($descriptions) > 1);

		$idComplement = $eOperationComplement->notEmpty() ? $eOperationComplement['id'] : NULL;

		// L'écart d'arrondi des parts doit atterrir quelque part, et c'est la plus grosse écriture qui
		// prend ce qui reste. Le prendre sur la dernière venue ne suffit pas : PatternLib::checkCoverage
		// refuse des parts qui totalisent 100, et une écriture d'un centime dans un groupe de 291 € pèse
		// 0,003 %, donc zéro une fois arrondie — les autres totalisaient alors 100 à elles seules.
		$cOperationShared = $cOperationLine->find(fn(Operation $eOperation) => $eOperation['id'] !== $idComplement);

		$idRemaining = NULL;

		foreach($cOperationShared as $id => $eOperation) {

			if($idRemaining === NULL or $amountsIncludingVat[$id] > $amountsIncludingVat[$idRemaining]) {
				$idRemaining = $id;
			}

		}

		$position = 0;

		foreach($cOperationLine as $id => $eOperation) {

			$ePatternLine = new PatternLine([
				'position' => $position,
				'accountNumber' => $eOperation['accountNumber'],
				'accountLabel' => $eOperation['accountLabel'],
				'description' => $hasOwnDescriptions ? $eOperation['description'] : NULL,
				'type' => $eOperation['type'],
				'amountMode' => PatternLine::FULL,
				'amountValue' => NULL,
				'amountFixed' => NULL,
				'vatRate' => ($coefficients[$id] === NULL) ? NULL : (float)$eOperation['vatRate'],
				'vatCoefficient' => $coefficients[$id],
				// Sans TVA repliée il n'y a pas de compte de TVA où lire la règle, mais l'écriture a pu
				// en choisir une malgré tout : « hors champ » se déclare sur une ligne sans TVA, et la
				// laisser vide la ferait résoudre par le compte au rejeu (PatternLib::toOperation), qui
				// rendrait « TVA déductible ». Le montant ne bougerait pas, la colonne qui sert à la
				// déclaration si.
				'vatRule' => ($coefficients[$id] === NULL) ? $eOperation['vatRule'] : self::getVatRule($eOperation),
			]);

			if($id === $idComplement) {

				$ePatternLine['amountMode'] = PatternLine::VAT_COMPLEMENT;
				$ePatternLine['vatRule'] = NULL;

			} else if($cOperationShared->count() > 1) {

				$ePatternLine['amountMode'] = ($id === $idRemaining) ? PatternLine::REMAINING : PatternLine::PERCENTAGE;

				// Le schéma borne une part à un centième de pourcent : sous ce plancher elle ne
				// s'enregistre pas, et la ligne se perdrait au profit de celle qui prend le reste.
				$ePatternLine['amountValue'] = ($id === $idRemaining) ? NULL : max(round($amountsIncludingVat[$id] / $net * 100, 2), 0.01);

			}

			$cPatternLine[] = $ePatternLine;
			$position++;

		}

		return $cPatternLine;

	}

	/**
	 * La pièce comptable, quand elle décrit une nature de justificatif et non un document précis.
	 *
	 * « Ticket de caisse » se répète à chaque saisie, « FA2026-0142 » ne se répète jamais : recopier
	 * le second sur toutes les écritures futures est le seul dégât que cette reprise puisse faire, et
	 * il serait silencieux. Le chiffre est ce qui les sépare.
	 */
	private static function getDocument(\Collection $cOperation): ?string {

		$document = $cOperation->first()['document'];

		if($document === NULL or preg_match('/\d/', $document) === 1) {
			return NULL;
		}

		return $document;

	}

	/** Le nom proposé : le libellé du compte de la première écriture, celle qui donne son sujet à la trame. */
	private static function getName(\Collection $cPatternLine): string {

		$cPatternLineShared = $cPatternLine->find(fn(PatternLine $ePatternLine) => $ePatternLine['amountMode'] !== PatternLine::VAT_COMPLEMENT);

		if($cPatternLineShared->empty()) {
			return '';
		}

		$eAccount = \account\AccountLib::askByClass($cPatternLineShared->first()['accountNumber']);

		return $eAccount->notEmpty() ? $eAccount['description'] : '';

	}

}
?>
