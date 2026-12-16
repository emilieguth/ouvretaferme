<?php
namespace journal;

/**
 * Le lettrage des comptes de tiers, tel que l'import de la précomptabilité le pose à l'engagement.
 *
 * Une lettre (`Operation.lettering`, EcritureLet du FEC) réunit les lignes d'un tiers qui se soldent
 * entre elles : le 411 de la pièce d'une facture et les 411 des pièces de ses règlements. Elle ne se
 * pose que quand ces lignes se soldent à zéro, et se retire dès que le groupe d'écritures d'une d'elles est supprimé ou réécrit,
 * sans quoi la lettre dirait un solde qui n'existe plus. La date du lettrage (`letteredAt`, DateLet) est celle
 * de la dernière ligne lettrée, le jour où le tiers a été soldé. L'import d'un FEC reprend en plus les
 * lettres du cabinet, sur tous les comptes (prepareFromFec()).
 *
 * Derrière `FinancialYear::isAccrualEnabled()`, comme tout l'engagement (bout 9 de l'étude) : en
 * trésorerie une pièce n'a pas de tiers. Le lettrage manuel du bout 22 (`letter()`, `unletter()`) passe par ici aussi.
 *
 * Les lettres se suivent par exercice, de AA à ZZ puis AAA : `getNext()` lit la plus haute posée et
 * l'incrémente, ce qui survit à la suppression d'un lettrage intermédiaire là où un compteur des
 * lettres existantes redonnerait une lettre encore portée.
 *
 * Le lettrage partiel (arbitré le 04/10/2026) :
 * un groupe qui ne se solde pas encore porte sa lettre en minuscules, sans date de lettrage, et la
 * garde en majuscules le jour où il se solde (ac devient AC). La suite des lettres ignore la casse,
 * ac et AC ne coexistent donc jamais dans un exercice. D'où l'invariant que lisent tous les
 * appelants : une ligne est ouverte si et seulement si `letteredAt` est NULL, qu'elle n'ait pas de
 * lettre ou la lettre d'un groupe partiel. La colonne `lettering` est en `ascii_bin` : « ac » et
 * « AC » y sont deux valeurs.
 *
 * Un groupe que ses règlements dépassent n'est pas partiel : le règlement le plus récent qui
 * l'accepte est coupé en deux lignes de tiers dans sa propre pièce, la part qui solde le groupe en
 * prend la lettre, le trop-perçu reste ouvert sans lettre (décidé le 04/10/2026, « la
 * facture ne devrait pas être totalement lettrée ? mais pas l'opération bancaire »). Sans règlement
 * qui l'accepte, le groupe reste partiel, comme un manque.
 */
class LetteringLib {

	const LETTERS = 26;
	const MIN_LENGTH = 2;

	/** Une lettre de groupe partiel s'écrit en minuscules. */
	public static function isPartial(string $lettering): bool {
		return $lettering === strtolower($lettering);
	}

	/**
	 * Lettre les lignes de tiers de ces groupes d'écritures, et rend les lettres posées. Une ligne
	 * déjà lettrée n'est pas relettrée : elle appartient à un solde déjà constaté. Une ligne d'un
	 * groupe partiel, si : le règlement qui suit rejoint le groupe de sa facture, et le groupe entier
	 * est relu pour cela, même ses lignes venues d'autres pièces.
	 *
	 * Un lettrage réunit les lignes d'un même compte et d'un même tiers (D4) : les lignes sont donc
	 * rangées par compte et par tiers, et chaque rang est lettré seul. Sans ce rangement, un client qui
	 * est aussi fournisseur verrait un 411 et un 401 de même montant lettrés ensemble, chacun restant
	 * dû. Un rang qui ne se solde pas ne reçoit une lettre partielle que s'il réunit un document et au
	 * moins un règlement : une facture seule, ou des règlements seuls, n'ont rien à réunir.
	 *
	 * @return string[]
	 */
	public static function letterSettled(\financialYear\FinancialYear $eFinancialYear, array $hashes): array {

		$hashes = array_values(array_unique(array_filter($hashes)));

		if($hashes === [] or $eFinancialYear->isAccrualEnabled() === FALSE) {
			return [];
		}

		$cOperationByGroup = [];

		foreach(self::getThirdPartyLines($eFinancialYear, $hashes) as $eOperation) {

			$thirdPartyId = $eOperation['thirdParty']->empty() ? 0 : $eOperation['thirdParty']['id'];

			$cOperationByGroup[$eOperation['accountLabel'].'-'.$thirdPartyId] ??= new \Collection();
			$cOperationByGroup[$eOperation['accountLabel'].'-'.$thirdPartyId][] = $eOperation;

		}

		$letterings = [];

		foreach($cOperationByGroup as $cOperation) {

			$lettering = self::apply($eFinancialYear, $cOperation, self::hasBothSides($cOperation));

			if($lettering !== NULL) {
				$letterings[] = $lettering;
			}

		}

		if($letterings !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_OPERATION_LETTER_AUTO, ['letterings' => $letterings]);
		}

		return $letterings;

	}

	/**
	 * Le lettrage manuel (bout 22) : réunit sous une lettre les écritures qu'un utilisateur a cochées
	 * dans la vue d'un tiers. `$cOperation` est ce que `ThirdPartyBalanceLib::getOpenOperations()` a
	 * retrouvé des `$ids` postés, c'est-à-dire les écritures ouvertes du tiers : un écart entre les
	 * deux dit qu'une écriture postée est déjà lettrée, d'un autre tiers ou d'un autre exercice.
	 *
	 * Même règle que le lettrage automatique : un seul compte (D4), et la date du lettrage est celle de
	 * la dernière écriture. Un écart laisse le groupe partiel, en minuscules ; un trop-perçu coupe le
	 * dernier règlement (`apply()`). Une écriture d'un groupe partiel se coche avec tout son groupe :
	 * le serveur le revérifie, un groupe amputé laisserait sa lettre sur des lignes qui ne se
	 * rejoignent plus.
	 *
	 * Rend la lettre posée, NULL quand un refus a été levé.
	 */
	public static function letter(\financialYear\FinancialYear $eFinancialYear, \Collection $cOperation, array $ids): ?string {

		if($eFinancialYear->isAccrualEnabled() === FALSE or $eFinancialYear->acceptAccountingWrite() === FALSE) {
			\Fail::log('Operation::FinancialYear.notUpdatable');
			return NULL;
		}

		$ids = array_values(array_unique(array_map(intval(...), $ids)));

		if(count($ids) < 2) {
			Operation::fail('lettering.alone');
			return NULL;
		}

		if(count($ids) !== $cOperation->count()) {
			Operation::fail('lettering.scope');
			return NULL;
		}

		if(count(array_unique($cOperation->getColumn('accountLabel'))) !== 1) {
			Operation::fail('lettering.accounts');
			return NULL;
		}

		$partials = self::getPartials($cOperation);

		if(
			$partials !== [] and
			Operation::model()
				->whereFinancialYear($eFinancialYear)
				->whereLettering('IN', $partials)
				->whereId('NOT IN', $ids)
				->exists()
		) {
			Operation::fail('lettering.scope');
			return NULL;
		}

		$lettering = self::apply($eFinancialYear, $cOperation, TRUE);

		if($lettering === NULL) {
			Operation::fail('lettering.unchanged');
			return NULL;
		}

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_OPERATION_LETTER, [
			'lettering' => $lettering,
			'nOperation' => $cOperation->count(),
		]);

		return $lettering;

	}

	/**
	 * Pose la lettre d'un rang de lignes ouvertes d'un même compte et d'un même tiers, et la rend ;
	 * NULL quand rien n'est posé : moins de deux lignes, un rang qui est déjà exactement un groupe
	 * partiel, ou un écart que `$acceptPartial` refuse.
	 *
	 * Les groupes partiels que le rang contient se fondent sous la lettre du plus ancien. Un rang
	 * soldé prend cette lettre en majuscules, ou la suivante de l'exercice, datée de sa dernière
	 * ligne ; un rang qui ne se solde pas la garde en minuscules, sans date.
	 */
	private static function apply(\financialYear\FinancialYear $eFinancialYear, \Collection $cOperation, bool $acceptPartial): ?string {

		if($cOperation->count() < 2) {
			return NULL;
		}

		$partials = self::getPartials($cOperation);

		$due = self::getDue($cOperation);

		if($due < 0.0) {

			$eOperationExcess = self::getExcessOperation($cOperation, -1 * $due);

			if($eOperationExcess->notEmpty()) {
				$cOperation = self::takeExcess($cOperation, $eOperationExcess, -1 * $due);
				$due = 0.0;
			}

		}

		// Un groupe partiel recoché seul ne change que s'il se solde : par la coupe de son trop-perçu,
		// devenue possible depuis qu'il a été posé.
		if(
			$due !== 0.0 and
			count($partials) === 1 and
			$cOperation->find(fn(Operation $eOperation) => $eOperation['lettering'] !== $partials[0])->empty()
		) {
			return NULL;
		}

		if($due === 0.0) {

			$lettering = ($partials === []) ? self::getNext($eFinancialYear) : strtoupper($partials[0]);
			$letteredAt = max($cOperation->getColumn('date'));

		} else {

			if($acceptPartial === FALSE) {
				return NULL;
			}

			$lettering = ($partials === []) ? strtolower(self::getNext($eFinancialYear)) : $partials[0];
			$letteredAt = NULL;

		}

		// La lettre et sa date s'écrivent ensemble, ici et nulle part ailleurs : c'est ce qui tient
		// la paire, aucune des deux colonnes n'étant construite par build(). En tableau, l'écriture
		// étant de masse : un élément porteur d'un id la réduirait à une ligne.
		Operation::model()
			->whereId('IN', $cOperation->getIds())
			->update([
				'lettering' => $lettering,
				'letteredAt' => $letteredAt,
			]);

		return $lettering;

	}

	/** Les lettres partielles que portent ces lignes, la plus ancienne en tête. */
	private static function getPartials(\Collection $cOperation): array {

		$partials = array_values(array_unique(array_filter($cOperation->getColumn('lettering'))));

		usort($partials, fn(string $a, string $b) => [strlen($a), $a] <=> [strlen($b), $b]);

		return $partials;

	}

	/**
	 * Ce que la ligne apporte à ce qui reste dû sur son compte : positive pour un document (le 411
	 * d'une facture au débit, le 401 ou le 404 d'une facture reçue au crédit), négative pour un
	 * règlement ou un avoir.
	 */
	private static function getContribution(Operation $eOperation): float {

		$amount = match($eOperation['type']) {
			Operation::DEBIT => $eOperation['amount'],
			Operation::CREDIT => -1 * $eOperation['amount'],
		};

		return \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS) ? $amount : -1 * $amount;

	}

	/** Ce qui reste dû sur ces lignes : positif quand le document n'est pas réglé en entier, négatif quand ses règlements le dépassent. */
	private static function getDue(\Collection $cOperation): float {

		$due = 0.0;

		foreach($cOperation as $eOperation) {
			$due += self::getContribution($eOperation);
		}

		return round($due, 2) + 0.0;

	}

	/** Le rang réunit-il un document et au moins un règlement ? */
	private static function hasBothSides(\Collection $cOperation): bool {

		$contributions = array_map(fn(Operation $eOperation) => self::getContribution($eOperation), iterator_to_array($cOperation, FALSE));

		return (
			array_any($contributions, fn(float $contribution) => $contribution > 0) and
			array_any($contributions, fn(float $contribution) => $contribution < 0)
		);

	}

	/**
	 * Le règlement qui porte le trop-perçu, ou l'avoir quand c'est lui qui dépasse le document : le
	 * plus récent dont le montant le couvre, et qui le sort entier ou accepte d'être coupé. Vide quand aucun ne le peut, et le groupe reste alors partiel.
	 */
	private static function getExcessOperation(\Collection $cOperation, float $excess): Operation {

		$cOperationPayment = $cOperation
			->find(fn(Operation $eOperation) => (self::getContribution($eOperation) < 0 and round($eOperation['amount'] - $excess, 2) >= 0.0))
			->sort(['date' => SORT_DESC, 'id' => SORT_DESC]);

		foreach($cOperationPayment as $eOperation) {

			if(round($eOperation['amount'] - $excess, 2) === 0.0) {
				return $eOperation;
			}

			$eOperationFull = Operation::model()
				->select(self::getSplitSelection())
				->whereId($eOperation['id'])
				->get();

			if(self::acceptSplit($eOperationFull)) {
				return $eOperationFull;
			}

		}

		return new Operation();

	}

	/**
	 * Sort le trop-perçu du rang et rend les lignes qui se soldent. Un règlement égal au trop-perçu
	 * sort entier, et perd la lettre partielle qu'il portait peut-être ; un règlement plus grand est
	 * coupé dans sa pièce : sa ligne garde la part qui solde le groupe, une ligne neuve du même compte,
	 * du même tiers et de la même pièce porte le trop-perçu, reliée aux mêmes opérations bancaires.
	 * La ligne de banque ne bouge pas et la pièce reste équilibrée.
	 */
	private static function takeExcess(\Collection $cOperation, Operation $eOperationExcess, float $excess): \Collection {

		if(round($eOperationExcess['amount'] - $excess, 2) === 0.0) {

			if($eOperationExcess['lettering'] !== NULL) {
				$eOperationExcess['lettering'] = NULL;
				OperationLib::update($eOperationExcess, ['lettering']);
			}

			return $cOperation->find(fn(Operation $eOperation) => $eOperation->is($eOperationExcess) === FALSE);

		}

		// Pas de build() : la ligne neuve recopie une ligne déjà validée de la même pièce, seul son
		// montant change, et la somme des deux est celle qu'elle remplace.
		$eOperationNew = new Operation($eOperationExcess->getArrayCopy());

		foreach(['id', 'number', 'createdAt', 'updatedAt', 'createdBy', 'validatedAt'] as $property) {
			unset($eOperationNew[$property]);
		}

		$eOperationNew['amount'] = $excess;
		$eOperationNew['lettering'] = NULL;
		$eOperationNew['letteredAt'] = NULL;

		OperationLib::create($eOperationNew);

		$eOperationExcess['amount'] = round($eOperationExcess['amount'] - $excess, 2);
		$eOperationExcess['updatedAt'] = Operation::model()->now();

		OperationLib::update($eOperationExcess, ['amount', 'updatedAt']);

		$cOperationCashflow = OperationCashflow::model()
			->select(['cashflow', 'hash'])
			->whereOperation($eOperationExcess)
			->getCollection();

		foreach($cOperationCashflow as $eOperationCashflow) {

			$eOperationCashflowNew = new OperationCashflow([
				'operation' => $eOperationNew,
				'cashflow' => $eOperationCashflow['cashflow'],
				'hash' => $eOperationCashflow['hash'],
			]);

			OperationCashflowLib::create($eOperationCashflowNew);

		}

		return $cOperation;

	}

	private static function getSplitSelection(): array {

		$properties = array_diff(Operation::model()->getProperties(), ['financialYear']);
		$properties['financialYear'] = \financialYear\FinancialYear::getSelection();

		return $properties;

	}

	/**
	 * Une ligne de règlement accepte d'être coupée quand sa pièce accepte d'être modifiée
	 * (`acceptUpdate()`, `acceptWrite()` : ni numérotée, ni de clôture, ni partagée entre plusieurs
	 * opérations bancaires, ni reprise, sur un exercice ouvert) et que rien ne la désigne par son
	 * identifiant hors des liens bancaires, que la coupe recopie : une immobilisation ou une charge
	 * constatée d'avance la désignerait pour son montant entier.
	 */
	private static function acceptSplit(Operation $eOperation): bool {

		return (
			$eOperation->acceptUpdate() and
			$eOperation->acceptWrite() and
			OperationAsset::model()->whereOperation($eOperation)->exists() === FALSE and
			Deferral::model()->whereOperation($eOperation)->exists() === FALSE
		);

	}

	/**
	 * Le délettrage manuel : retire la lettre de toutes les écritures de l'exercice qui la portent,
	 * un lettrage ne se défaisant jamais à moitié. `$cOperation` est ce que
	 * `ThirdPartyBalanceLib::getLetteredOperations()` a retrouvé chez le tiers : vide, la lettre
	 * n'est pas la sienne.
	 */
	public static function unletter(\financialYear\FinancialYear $eFinancialYear, \Collection $cOperation, string $lettering): bool {

		if($eFinancialYear->isAccrualEnabled() === FALSE or $eFinancialYear->acceptAccountingWrite() === FALSE) {
			\Fail::log('Operation::FinancialYear.notUpdatable');
			return FALSE;
		}

		if($cOperation->empty()) {
			Operation::fail('lettering.scope');
			return FALSE;
		}

		$nOperation = Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereLettering($lettering)
			->update([
				'lettering' => NULL,
				'letteredAt' => NULL,
			]);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_OPERATION_UNLETTER, [
			'lettering' => $lettering,
			'nOperation' => $nOperation,
		]);

		return TRUE;

	}

	/**
	 * Retire les lettres que portent les lignes de ces groupes d'écritures, sur toutes les lignes qui
	 * les partagent : à appeler avant de supprimer ou de réécrire un groupe, tant que ses lignes
	 * disent encore quelles lettres elles portaient. Un lettrage constate un solde, et rien ne dit
	 * qu'il tient encore quand une de ses lignes change de montant, de compte ou de tiers.
	 */
	public static function unletterByHashes(array $hashes): void {

		if($hashes === []) {
			return;
		}

		$cOperation = Operation::model()
			->select(['id', 'financialYear', 'lettering'])
			->whereHash('IN', $hashes)
			->whereLettering('!=', NULL)
			->getCollection();

		if($cOperation->empty()) {
			return;
		}

		$letteringsByFinancialYear = [];
		$nOperation = 0;

		foreach($cOperation as $eOperation) {
			$letteringsByFinancialYear[$eOperation['financialYear']['id']][] = $eOperation['lettering'];
		}

		foreach($letteringsByFinancialYear as $financialYearId => $letterings) {

			$nOperation += Operation::model()
				->whereFinancialYear($financialYearId)
				->whereLettering('IN', array_unique($letterings))
				->update([
					'lettering' => NULL,
					'letteredAt' => NULL,
				]);

		}

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_OPERATION_UNLETTER_AUTO, [
			'letterings' => array_values(array_unique($cOperation->getColumn('lettering'))),
			'nOperation' => $nOperation,
		]);

	}

	/**
	 * Les lignes de tiers (clients, fournisseurs et fournisseurs d'immobilisations) de ces groupes,
	 * ouvertes, dans l'ordre des dates : les lettres d'un même appel suivent la chronologie. Une ligne
	 * d'un groupe partiel y entre avec tout son groupe, lignes d'autres pièces comprises.
	 *
	 * Un groupe d'un exercice antérieur n'y est pas lettré, la lettre se posant par exercice : ce
	 * sont ses à-nouveaux qui le sont, reportés ligne à ligne à l'ouverture (bout 34) sous le même
	 * compte, le même tiers et la même pièce, et c'est par ces trois-là qu'ils se retrouvent, que la
	 * ligne d'origine ait porté une lettre partielle ou non. Une ligne sans pièce ne se retrouve pas et
	 * reste au lettrage manuel.
	 */
	private static function getThirdPartyLines(\financialYear\FinancialYear $eFinancialYear, array $hashes): \Collection {

		$cOperation = Operation::model()
			->select(self::getThirdPartyLineSelection())
			->whereHash('IN', $hashes)
			->whereLetteredAt(NULL)
			->where(ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES))
			->getCollection();

		$cOperationCurrent = $cOperation->find(fn(Operation $eOperation) => $eOperation['financialYear']->is($eFinancialYear));
		$cOperationPrevious = $cOperation->find(fn(Operation $eOperation) => ($eOperation['financialYear']->is($eFinancialYear) === FALSE and $eOperation['document'] !== NULL));

		if($cOperationPrevious->notEmpty()) {

			$keys = array_map(fn(Operation $eOperation) => self::getOpeningKey($eOperation), iterator_to_array($cOperationPrevious, FALSE));

			$cOperationOpening = Operation::model()
				->select(self::getThirdPartyLineSelection())
				->whereFinancialYear($eFinancialYear)
				->whereIsOpening(TRUE)
				->whereLetteredAt(NULL)
				->whereDocument('IN', array_values(array_unique($cOperationPrevious->getColumn('document'))))
				->where(ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES))
				->getCollection();

			foreach($cOperationOpening as $eOperation) {
				if(in_array(self::getOpeningKey($eOperation), $keys, TRUE)) {
					$cOperationCurrent->append($eOperation);
				}
			}

		}

		$partials = self::getPartials($cOperationCurrent);

		if($partials !== []) {

			$cOperationGroup = Operation::model()
				->select(self::getThirdPartyLineSelection())
				->whereFinancialYear($eFinancialYear)
				->whereLettering('IN', $partials)
				->whereId('NOT IN', $cOperationCurrent->getIds())
				->getCollection();

			foreach($cOperationGroup as $eOperation) {
				$cOperationCurrent->append($eOperation);
			}

		}

		return $cOperationCurrent->sort(['date' => SORT_ASC, 'id' => SORT_ASC]);

	}

	private static function getThirdPartyLineSelection(): array {
		return ['id', 'financialYear', 'accountLabel', 'thirdParty', 'document', 'date', 'amount', 'type', 'lettering'];
	}

	/** Ce par quoi un à-nouveau se retrouve depuis la ligne qu'il reporte. */
	public static function getOpeningKey(Operation $eOperation): string {
		return $eOperation['accountLabel'].'-'.($eOperation['thirdParty']->empty() ? 0 : $eOperation['thirdParty']['id']).'-'.$eOperation['document'];
	}

	/**
	 * Lettre, juste après l'ouverture, les à-nouveaux de tiers avec les lignes de l'exercice ouvert
	 * qui les règlent déjà : un règlement de janvier importé avant la clôture de décembre n'a trouvé
	 * aucun à-nouveau (getThirdPartyLines()), et son import ne repassera pas. Ils se retrouvent par
	 * getOpeningKey(), une pièce par groupe, comme à l'import un règlement rejoint sa seule pièce.
	 *
	 * Une ligne qui porte déjà une lettre, même partielle, reste dans son groupe : elle a été réunie
	 * par l'import ou à la main.
	 *
	 * @return string[]
	 */
	public static function letterOpening(\financialYear\FinancialYear $eFinancialYear): array {

		if($eFinancialYear->isAccrualEnabled() === FALSE) {
			return [];
		}

		$cOperationOpening = Operation::model()
			->select(self::getThirdPartyLineSelection())
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(TRUE)
			->whereLettering(NULL)
			->whereDocument('!=', NULL)
			->where(ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES))
			->getCollection();

		if($cOperationOpening->empty()) {
			return [];
		}

		$cOperationSettlement = Operation::model()
			->select(self::getThirdPartyLineSelection())
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereLettering(NULL)
			->whereDocument('IN', array_values(array_unique($cOperationOpening->getColumn('document'))))
			->where(ThirdPartyBalanceLib::getClassesCondition(\account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES))
			->getCollection();

		$cOperationByKey = [];

		foreach($cOperationOpening as $eOperation) {
			$cOperationByKey[self::getOpeningKey($eOperation)] ??= new \Collection();
			$cOperationByKey[self::getOpeningKey($eOperation)][] = $eOperation;
		}

		$keysSettled = [];

		foreach($cOperationSettlement as $eOperation) {

			$key = self::getOpeningKey($eOperation);

			if(array_key_exists($key, $cOperationByKey)) {
				$cOperationByKey[$key][] = $eOperation;
				$keysSettled[$key] = TRUE;
			}

		}

		$letterings = [];

		foreach(array_keys($keysSettled) as $key) {

			$cOperation = $cOperationByKey[$key]->sort(['date' => SORT_ASC, 'id' => SORT_ASC]);
			$lettering = self::apply($eFinancialYear, $cOperation, self::hasBothSides($cOperation));

			if($lettering !== NULL) {
				$letterings[] = $lettering;
			}

		}

		if($letterings !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_OPERATION_LETTER_AUTO, ['letterings' => $letterings]);
		}

		return $letterings;

	}

	/**
	 * Pose sur les lignes d'un FEC, avant leur écriture, le lettrage que leur donnait le cabinet
	 * (planche « Reprise des lettres de lettrage », arbitrée le 06/10/2026).
	 *
	 * Un groupe réunit les lignes d'une même lettre sur un même compte et un même compte auxiliaire :
	 * un cabinet compte ses lettres par compte, et une lettre partagée par plusieurs tiers d'un
	 * collectif se coupe tiers par tiers. Tous les comptes sont repris, pas seulement ceux de tiers.
	 *
	 * Un groupe qui se solde prend sa lettre en majuscules et la date de lettrage du cabinet, ou à
	 * défaut celle de sa dernière ligne, comme un lettrage posé ici. Un groupe qui ne se solde pas
	 * devient partiel, en minuscules et sans date.
	 *
	 * La lettre du cabinet est gardée tant qu'aucun autre groupe de l'exercice ne la porte, puisqu'ici
	 * une lettre réunit tout ce qui la porte dans l'exercice. Sinon elle prend la suivante de notre
	 * suite, et aussi quand elle n'est pas faite que de lettres : un code sans lettre resterait le même
	 * en majuscules et se lirait partiel (isPartial()). Les lettres gardées passent avant les
	 * remplacées, pour qu'une lettre de notre suite ne prenne pas la place d'une lettre du cabinet.
	 *
	 * @param array $lines Une entrée par ligne du FEC : `eOperation`, `lettering` (EcritureLet),
	 * `letteredAt` (DateLet, ou NULL) et `group` (compte et compte auxiliaire)
	 */
	public static function prepareFromFec(\financialYear\FinancialYear $eFinancialYear, array $lines): void {

		$groups = [];

		foreach($lines as $line) {
			if($line['lettering'] !== '') {
				$groups[$line['lettering'].'|'.$line['group']][] = $line;
			}
		}

		if($groups === []) {
			return;
		}

		$letteringsTaken = array_fill_keys(array_map(strtoupper(...), Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereLettering('!=', NULL)
			->getColumn('lettering')), TRUE);

		$letterings = [];

		foreach($groups as $key => $group) {

			$lettering = strtoupper($group[0]['lettering']);

			if(
				preg_match('/^[A-Z]{1,16}$/', $lettering) === 1 and
				isset($letteringsTaken[$lettering]) === FALSE
			) {
				$letterings[$key] = $lettering;
				$letteringsTaken[$lettering] = TRUE;
			}

		}

		$next = self::getNext($eFinancialYear);

		foreach($groups as $key => $group) {

			if(isset($letterings[$key]) === FALSE) {

				while(isset($letteringsTaken[$next])) {
					$next = self::increment($next);
				}

				$letterings[$key] = $next;
				$letteringsTaken[$next] = TRUE;

			}

			$due = array_sum(array_map(fn(array $line) => $line['eOperation']['type'] === Operation::DEBIT ? $line['eOperation']['amount'] : -1 * $line['eOperation']['amount'], $group));

			if(round($due, 2) === 0.0) {

				$dates = array_filter(array_column($group, 'letteredAt'));

				if($dates === []) {
					$dates = array_map(fn(array $line) => $line['eOperation']['date'], $group);
				}

				$lettering = $letterings[$key];
				$letteredAt = max($dates);

			} else {

				$lettering = strtolower($letterings[$key]);
				$letteredAt = NULL;

			}

			foreach($group as $line) {
				$line['eOperation']['lettering'] = $lettering;
				$line['eOperation']['letteredAt'] = $letteredAt;
			}

		}

	}

	/**
	 * La clé d'un groupe lettré. Une lettre ne vaut que dans son exercice, AA revenant chaque année, et un
	 * lettrage réunit les lignes d'un même compte et d'un même tiers (D4) : la lettre seule réunirait des
	 * groupes qui n'ont rien à voir.
	 */
	public static function getGroupKey(int $financialYear, string $lettering, string $accountLabel, ?int $thirdParty): string {
		return $financialYear.'-'.$lettering.'-'.$accountLabel.'-'.($thirdParty ?? 0);
	}

	/**
	 * Ce que solde un règlement lettré, compte par compte : les lignes des factures de son groupe, hors lignes
	 * de tiers, au prorata de la part de chaque facture que le groupe porte. Les parts d'un groupe s'additionnent
	 * à 1 : multipliées par le montant de la ligne de tiers du règlement, elles la remplacent sans rien changer
	 * à son total.
	 *
	 * Un groupe ne se suit pas, et n'a pas de clé dans le résultat, quand l'une de ses lignes est un à-nouveau
	 * (une facture de l'exercice d'avant, dont les comptes ne sont pas dans celui-ci), quand il n'a aucune
	 * facture, une pièce sans banque ni caisse, ou quand ses factures se soldent à zéro (CL-75).
	 *
	 * @param array $groups [clé de `getGroupKey()` => ['financialYear', 'lettering', 'accountLabel', 'thirdParty']]
	 * @return array [clé => [accountLabel => part]]
	 */
	public static function getSettledCounterparts(\Collection $cFinancialYear, array $groups): array {

		if($groups === []) {
			return [];
		}

		// L'index [financialYear, lettering] porte la lecture, le couple se vérifie ensuite ligne à ligne
		$cOperationGroup = Operation::model()
			->select(['hash', 'financialYear', 'lettering', 'accountLabel', 'thirdParty', 'type', 'amount', 'isOpening'])
			->whereFinancialYear('IN', array_values(array_unique(array_column($groups, 'financialYear'))))
			->whereLettering('IN', array_values(array_unique(array_column($groups, 'lettering'))))
			->getCollection();

		$linesByGroup = [];
		$groupsOpening = [];

		foreach($cOperationGroup as $eOperation) {

			$key = self::getGroupKey($eOperation['financialYear']['id'], $eOperation['lettering'], $eOperation['accountLabel'], $eOperation['thirdParty']->empty() ? NULL : $eOperation['thirdParty']['id']);

			if(array_key_exists($key, $groups) === FALSE) {
				continue;
			}

			if($eOperation['isOpening']) {
				$groupsOpening[$key] = TRUE;
			}

			$linesByGroup[$key][$eOperation['hash']] = ($linesByGroup[$key][$eOperation['hash']] ?? 0.0) + $eOperation->getSignedAmount();

		}

		$linesByGroup = array_diff_key($linesByGroup, $groupsOpening);

		if($linesByGroup === []) {
			return [];
		}

		$hashes = array_values(array_unique(array_merge(...array_map(array_keys(...), array_values($linesByGroup)))));

		$cOperationEntry = Operation::model()
			->select(['hash', 'accountLabel', 'type', 'amount'])
			->whereFinancialYear('IN', $cFinancialYear)
			->whereHash('IN', $hashes)
			->getCollection();

		$entries = [];

		foreach($cOperationEntry as $eOperation) {

			$entries[$eOperation['hash']] ??= ['isTreasury' => FALSE, 'thirdParty' => 0.0, 'lines' => []];

			$accountLabel = $eOperation['accountLabel'];

			if(\account\AccountLabelLib::isFromClasses($accountLabel, \overview\AnalysisLib::TREASURY_ACCOUNTS)) {
				$entries[$eOperation['hash']]['isTreasury'] = TRUE;
			} else if(\account\AccountLabelLib::isFromClasses($accountLabel, \account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES)) {
				$entries[$eOperation['hash']]['thirdParty'] += $eOperation->getSignedAmount();
			} else {
				$entries[$eOperation['hash']]['lines'][$accountLabel] = ($entries[$eOperation['hash']]['lines'][$accountLabel] ?? 0.0) + $eOperation->getSignedAmount();
			}

		}

		$counterparts = [];

		foreach($linesByGroup as $key => $amountsByHash) {

			$amountsByDocument = array_filter($amountsByHash, fn(string $hash) => $entries[$hash]['isTreasury'] === FALSE, ARRAY_FILTER_USE_KEY);

			$total = round(array_sum($amountsByDocument), 2);

			if($total === 0.0) {
				continue;
			}

			$shares = [];

			foreach($amountsByDocument as $hash => $amount) {

				// La part de la facture que le groupe porte, quand d'autres tiers ou d'autres lettres la partagent
				$thirdParty = round($entries[$hash]['thirdParty'], 2);

				if($thirdParty === 0.0) {
					continue 2;
				}

				foreach($entries[$hash]['lines'] as $accountLabel => $line) {
					$shares[$accountLabel] = ($shares[$accountLabel] ?? 0.0) - $line * ($amount / $thirdParty) / $total;
				}

			}

			$counterparts[$key] = $shares;

		}

		return $counterparts;

	}

	/**
	 * La lettre qui suit la plus haute posée sur l'exercice, AA pour la première, en majuscules.
	 * Le tri passe par `UPPER()` : en `ascii_bin`, « ac » se classerait après « ZZ ».
	 */
	public static function getNext(\financialYear\FinancialYear $eFinancialYear): string {

		$eOperationLast = Operation::model()
			->select(['id', 'lettering'])
			->whereFinancialYear($eFinancialYear)
			->whereLettering('!=', NULL)
			->sort(new \Sql('LENGTH(lettering) DESC, UPPER(lettering) DESC'))
			->get();

		return $eOperationLast->empty() ? str_repeat('A', self::MIN_LENGTH) : self::increment(strtoupper($eOperationLast['lettering']));

	}

	/** ZZ devient AAA : la longueur porte le rang, la lettre ne se lit jamais comme un nombre. */
	public static function increment(string $lettering): string {

		$letters = str_split($lettering);

		for($position = count($letters) - 1; $position >= 0; $position--) {

			if($letters[$position] !== 'Z') {
				$letters[$position] = chr(ord($letters[$position]) + 1);
				return implode('', $letters);
			}

			$letters[$position] = 'A';

		}

		return 'A'.implode('', $letters);

	}

}
?>
