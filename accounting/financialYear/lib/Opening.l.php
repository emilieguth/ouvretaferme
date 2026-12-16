<?php
namespace financialYear;

/**
 * Classe qui traitera tout ce qui concerne l'ouverture d'un exercice comptable
 * - à nouveau
 * - résultat
 * - extournes
 */
Class OpeningLib {

	/**
	 * Ce que l'ouverture va écrire, en chiffres.
	 *
	 * Le point à retenir : le report des soldes et le résultat ne s'équilibrent qu'**ensemble**.
	 * Pris seul, le report présente un débit et un crédit qui diffèrent exactement du résultat de
	 * l'exercice, et c'est le rôle du second bloc de combler cet écart. Afficher les totaux du
	 * report sans le dire donne donc à lire un déséquilibre qui n'en est pas un.
	 *
	 * Aucune requête ici : tout arrive par les collections préparées par la page.
	 */
	public static function summarizeOpening(\Collection $cOperation, \Collection $cOperationResult): array {

		$retained = self::sumOperations($cOperation);
		$result = self::sumOperations($cOperationResult);

		$debit = round($retained['debit'] + $result['debit'], 2);
		$credit = round($retained['credit'] + $result['credit'], 2);

		// L'arrondi précède la comparaison : sans lui, une somme de centimes laisse un résidu binaire
		// qui ferait passer pour déséquilibré un bilan dont les deux totaux affichent le même montant.
		$gap = round($debit - $credit, 2);

		return [
			'retained' => $retained,
			'result' => $result,
			'debit' => $debit,
			'credit' => $credit,
			'gap' => $gap,
			'isBalanced' => ($gap === 0.0),
		];

	}

	private static function sumOperations(\Collection $cOperation): array {

		$debit = 0.0;
		$credit = 0.0;
		$accounts = [];

		foreach($cOperation as $eOperation) {

			if($eOperation['type'] === \journal\Operation::DEBIT) {
				$debit += $eOperation['amount'];
			} else {
				$credit += $eOperation['amount'];
			}

			$accounts[$eOperation['accountNumber'].' '.$eOperation['accountLabel']] = TRUE;

		}

		return [
			'debit' => round($debit, 2),
			'credit' => round($credit, 2),
			'count' => $cOperation->count(),
			'accounts' => count($accounts),
		];

	}

	/**
	 * À-nouveaux
	 */
	public static function getRetainedEarnings(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, string $hash): \Collection {

		$cOperation = \journal\OperationLib::getForOpening($eFinancialYearPrevious);
		$date = $eFinancialYear['startDate'];
		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);

		$cOperationNew = new \Collection();

		foreach($cOperation as $eOperation) {

			$eOperationNew = new \journal\Operation([
				'accountNumber' => $eOperation['accountNumber'],
				'accountLabel' => $eOperation['accountLabel'],
				'thirdParty' => new \thirdParty\ThirdParty(),
				'date' => $date,
				'paymentDate' => NULL, // OD : pas de règlement
				'description' => $eOperation['account?']()->fetch(\structure\Structure::getConnected())['description'].' - '.new FinancialYearUi()->getOpeningDescription($eFinancialYearPrevious),
				'amount' => abs($eOperation['total']),
				'document' => new FinancialYearUi()->getOpeningDescription($eFinancialYearPrevious),
				'documentDate' => $date,
				'type' => $eOperation['total'] < 0 ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
				'financialYear' => $eFinancialYear,
				'hash' => $hash,
				'journalCode' => $eJournalCode,
				'isOpening' => TRUE,
			]);
			$cOperationNew->append($eOperationNew);

		}

		return $cOperationNew;
		
	}

	/**
	 * À-nouveaux des comptes de tiers, une ligne par écriture ouverte de l'exercice clos, avec son
	 * tiers, sa pièce et sa date de pièce : c'est ce que le règlement de l'exercice ouvert lettrera.
	 * Une ligne d'un groupe partiel est ouverte et se reporte sans sa lettre, une lettre vivant dans
	 * un exercice. Le total par compte est celui de la ligne groupée qu'elle remplace, une date de
	 * lettrage ne se posant que sur un groupe soldé (LetteringLib) et aucune reprise n'en posant.
	 */
	public static function applyThirdPartyDetail(\Collection $cOperation, FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, string $hash): \Collection {

		$date = $eFinancialYear['startDate'];
		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);

		$cOperationNew = $cOperation->find(fn(\journal\Operation $eOperation) => \account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_DEBT_CLASSES) === FALSE);

		foreach(\journal\OperationLib::getThirdPartyForOpening($eFinancialYearPrevious) as $eOperation) {

			$cOperationNew->append(new \journal\Operation([
				'accountNumber' => $eOperation['accountNumber'],
				'accountLabel' => $eOperation['accountLabel'],
				'thirdParty' => $eOperation['thirdParty'],
				'date' => $date,
				'paymentDate' => NULL,
				'description' => $eOperation['description'],
				'amount' => $eOperation['amount'],
				'document' => $eOperation['document'],
				'documentDate' => $eOperation['documentDate'] ?? $eOperation['date'],
				'type' => $eOperation['type'],
				'financialYear' => $eFinancialYear,
				'hash' => $hash,
				'journalCode' => $eJournalCode,
				'isOpening' => TRUE,
				// L'écriture d'origine, que le bilan d'entrée relit pour savoir si la créance se corrige
				// (EntryBalanceLib::getProposal()). Elle n'est pas une propriété du module et ne s'écrit pas.
				'eOperationSource' => $eOperation,
			]));

		}

		return $cOperationNew->sort(['accountLabel' => SORT_ASC]);

	}

	/**
	 * Les à-nouveaux tels que l'ouverture les écrira : une ligne par compte, puis une ligne par
	 * écriture sur les comptes de tiers quand l'exercice ouvert est à l'engagement. L'écran
	 * d'ouverture et open() lisent la même méthode, pour que l'un annonce exactement ce que l'autre
	 * écrit. La reprise d'un FEC (importFec) reste sur getRetainedEarnings() : le FEC d'un
	 * cabinet ne porte aucune lettre, le détail y reporterait chaque ligne.
	 */
	public static function getRetainedEarningsToWrite(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, string $hash): \Collection {

		// Le premier exercice au réel après le micro-BA reprend le bilan d'entrée, détaillé par écriture
		// sur les comptes de tiers dans les deux types.
		if(EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $eFinancialYear)) {

			$cOperation = EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYear);

			foreach($cOperation as $eOperation) {
				$eOperation['hash'] = $hash;
			}

			return $cOperation;

		}

		$cOperation = self::getRetainedEarnings($eFinancialYearPrevious, $eFinancialYear, $hash);

		if($eFinancialYear->isAccrualEnabled()) {
			$cOperation = self::applyThirdPartyDetail($cOperation, $eFinancialYearPrevious, $eFinancialYear, $hash);
		}

		return $cOperation;

	}

	/**
	 * Extournes
	 *
	 * Le couple (type de l'exercice clos, type du nouvel exercice) décide de la contre-passation.
	 * Trois couples extournent : la trésorerie qui continue en trésorerie contre-passe les créances
	 * et dettes constatées à la clôture (CGI art. 74), l'engagement qui continue en engagement
	 * contre-passe ses régularisations (FNP, FAE, CCA, PCA), et l'engagement qui passe en trésorerie
	 * contre-passe les mêmes régularisations, sans quoi les règlements de l'exercice ouvert les
	 * compteraient une seconde fois. Le seul couple qui n'extourne rien est la trésorerie qui passe
	 * à l'engagement : les créances et dettes constatées à la clôture deviennent les à-nouveaux 411
	 * et 401 que les règlements viendront solder, les extourner perdrait la vente ou l'achat.
	 *
	 * Le nouvel exercice se lit à la porte, pas au type : porte fermée, ses règlements s'importent
	 * comme en trésorerie, au produit et à la charge (FecLib::acceptSettlement()), et une créance
	 * reportée sans extourne y serait comptée une seconde fois.
	 *
	 * Dans ce dernier couple, getReversableData() contre-passe quand même ce qui n'est pas une pièce :
	 * une facture non parvenue ou à établir saisie à la main en 408 ou 4181 n'a aucun règlement pour
	 * la solder, et sa pièce entrera à l'engagement par l'import.
	 */
	public static function isReversing(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear): bool {

		if($eFinancialYearPrevious->empty()) {
			return TRUE;
		}

		return ($eFinancialYearPrevious->isCashAccounting() and $eFinancialYear->isAccrualEnabled()) === FALSE;

	}

	/**
	 * Les écritures des journaux extournables de l'exercice clos, contre-passées au premier jour du
	 * nouveau, par journal.
	 *
	 * Les factures non parvenues et à établir passées par la clôture (lettre de groupe
	 * HASH_LETTER_ACCRUAL) s'extournent dans un groupe à elles, dont le hash garde cette lettre devant
	 * celle des à-nouveaux : le livre des recettes du micro-BA écarte la constatation et son extourne
	 * par elles (IncomeBookLib), aucune des deux n'étant une recette, et la dernière lettre garde
	 * les filtres d'ouverture intacts, comme pour l'affectation du résultat (open()).
	 *
	 * Quand isReversing() est faux, seules s'extournent les écritures de ce groupe saisies à la main,
	 * celles qui portent un 408 ou un 4181, et les acomptes repris au 4191 : les pièces y sont
	 * constatées en 401 et 411, que leur règlement soldera (ClosingAccrualLib::getEntryLines()). Le
	 * report au 487 des souscriptions s'extourne aussi (ClosingDeferralLib::getPasses()).
	 */
	public static function getReversableData(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, string $hash): array {

		// Un livre n'écrit aucune constatation à extourner : ses pièces encore dues entrent au bilan d'entrée,
		// qui les contre-passe lui-même (EntryBalanceLib::getBookReversals()).
		if($eFinancialYearPrevious->isCashReceipts() and EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $eFinancialYear)) {
			return [new \Collection(), new \Collection()];
		}

		$cJournalCode = \journal\JournalCode::model()
			->select(\journal\JournalCode::getSelection())
			->whereIsReversable(TRUE)
			->getCollection();

		$ccOperationPrevious = \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereFinancialYear($eFinancialYearPrevious)
			->whereJournalCode('IN', $cJournalCode)
			->getCollection(NULL, NULL, ['journalCode', 'id']);

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);
		$eUser = \user\ConnectionLib::getOnline();
		$date = $eFinancialYear['startDate'];

		$isReversingAll = self::isReversing($eFinancialYearPrevious, $eFinancialYear);
		// Le report au 487 d'un exercice en trésorerie ne porte aucune pièce que l'import à l'engagement solderait : il
		// s'extourne comme à l'engagement. Il se reconnaît par l'empreinte que son point a écrite, et non par sa dernière
		// lettre, qu'une empreinte ordinaire peut porter aussi
		$hashDeferral = $isReversingAll ? NULL : ReconciliationLib::getEntryHash(ReconciliationLib::getByCheck($eFinancialYearPrevious, ReconciliationLib::CHECK_DEFERRAL));
		$hashAccrual = ($hash === '') ? '' : \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ACCRUAL.\journal\JournalSetting::HASH_LETTER_RETAINED);

		$ccOperation = new \Collection();

		foreach($cJournalCode->getIds() as $journalCodeId) {
			$ccOperation[$journalCodeId] = new \Collection();
		}

		foreach($ccOperationPrevious as $journalCode => $cOperation) {

			$manualIds = $isReversingAll ? [] : self::getAccrualManualIds($cOperation);

			foreach($cOperation as $eOperation) {

				if(
					$isReversingAll === FALSE and
					in_array($eOperation['id'], $manualIds, TRUE) === FALSE and
					($hashDeferral === NULL or $eOperation['hash'] !== $hashDeferral)
				) {
					continue;
				}

				$isAccrual = \journal\OperationLib::isAccrualHash($eOperation['hash']);

				$eOperationNew = clone $eOperation;
				unset($eOperationNew['id']);

				if($eOperationNew['type'] === \journal\Operation::CREDIT) {

					$eOperationNew['type'] = \journal\Operation::DEBIT;

				} else {

					$eOperationNew['type'] = \journal\Operation::CREDIT;

				}

				// Le clone garde tout ce qui rattachait l'écriture à l'exercice clos : l'exercice
				// lui-même, son numéro, sa validation, sa pièce et son lien de TVA. Sans les reposer,
				// l'extourne s'écrivait dans l'exercice précédent, datée du premier jour du suivant
				// (mesuré le 04/09/2026 sur deux structures du parc).
				$eOperationNew['financialYear'] = $eFinancialYear;
				$eOperationNew['number'] = NULL;
				$eOperationNew['validatedAt'] = NULL;
				$eOperationNew['operation'] = new \journal\Operation();
				// L'extourne est écrite par l'ouverture, pas par l'import qui a peut-être écrit la ligne d'origine :
				// retirer cet import ne la retire pas.
				$eOperationNew['import'] = new Import();
				$eOperationNew['hash'] = $isAccrual ? $hashAccrual : $hash;
				$eOperationNew['date'] = $date;
				// L'extourne est une opération du jour de l'ouverture, pas de celui de l'écriture qu'elle contre-passe
				$eOperationNew['occurredAt'] = $date;
				$eOperationNew['paymentDate'] = NULL; // OD : pas de règlement
				$eOperationNew['document'] = new FinancialYearUi()->getOpeningDescription($eFinancialYearPrevious);
				$eOperationNew['documentDate'] = $date;
				$eOperationNew['journalCode'] = $eJournalCode;
				$eOperationNew['createdAt'] = new \Sql('NOW()');
				$eOperationNew['updatedAt'] = new \Sql('NOW()');
				$eOperationNew['createdBy'] = $eUser;
				$eOperationNew['description'] .= ' - '.new FinancialYearUi()->getOpeningDescription($eFinancialYearPrevious);

				$ccOperation[$journalCode]->append($eOperationNew);

			}
		}

		return [$cJournalCode, $ccOperation];

	}

	/**
	 * Ce que la clôture d'un exercice tenu en trésorerie a constaté sur les comptes des tiers et que
	 * l'ouverture d'un exercice à l'engagement n'extourne pas (getReversableData()) : les créances au
	 * 411, les dettes au 401, sommées à part et sans compensation, les règlements de l'exercice ouvert
	 * soldant chaque côté sur son propre compte.
	 */
	public static function getAccrualCarried(FinancialYear $eFinancialYearPrevious): array {

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'type', 'amount'])
			->whereFinancialYear($eFinancialYearPrevious)
			->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_ACCRUAL)
			->getCollection();

		$carried = ['receivable' => 0.0, 'debt' => 0.0];

		foreach($cOperation as $eOperation) {

			$sign = match($eOperation['type']) {
				\journal\Operation::DEBIT => 1,
				\journal\Operation::CREDIT => -1,
			};

			if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS)) {
				$carried['receivable'] += $sign * $eOperation['amount'];
			} else if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS)) {
				$carried['debt'] -= $sign * $eOperation['amount'];
			}

		}

		return array_map(fn(float $amount) => round($amount, 2), $carried);

	}

	/**
	 * Les lignes des écritures saisies à la main dans le groupe des factures non parvenues et à
	 * établir : une écriture y est l'ensemble des lignes d'une même pièce, et elle est saisie quand
	 * l'une d'elles porte le 408 ou le 4181 de la saisie à la main. Le 4191 des acomptes d'une
	 * souscription repris en produit s'extourne de même : aucun règlement ne le solde, c'est la
	 * finale qui reprend l'acompte entier (`ClosingAccrualLib::getUnsettledPasses()`).
	 */
	public static function getAccrualManualIds(\Collection $cOperation): array {

		$idsByDocument = [];
		$documentsManual = [];

		foreach($cOperation as $eOperation) {

			if(\journal\OperationLib::isAccrualHash($eOperation['hash']) === FALSE) {
				continue;
			}

			$document = (string)$eOperation['document'];
			$idsByDocument[$document][] = $eOperation['id'];

			if(\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], [\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS])) {
				$documentsManual[$document] = TRUE;
			}

		}

		$ids = [];

		foreach(array_keys($documentsManual) as $document) {
			array_push($ids, ...$idsByDocument[$document]);
		}

		return $ids;

	}

	/**
	 * Résultat
	 */
	/**
	 * Le résultat de l'exercice clos, puis son affectation.
	 *
	 * Les deux ne portent pas le même hash, et c'est le point de la méthode. L'écriture de résultat
	 * appartient au bilan d'ouverture : elle équilibre les à-nouveaux et suit leur sort. Les deux
	 * jambes de l'affectation, elles, ne font que déplacer ce résultat vers le report à nouveau ou
	 * le compte de l'exploitant, et c'est cette destination que l'assemblée peut décider autrement.
	 * Leur donner leur propre groupe est ce qui permettra de les remplacer sans toucher au bilan.
	 *
	 * Le groupe de l'affectation se termine par la même lettre que les à-nouveaux. Ce n'est pas un
	 * détail : onze endroits du code lisent ce dernier caractère comme « ceci est une écriture
	 * d'ouverture » et l'écartent — dont FinancialYearLib::isBalanced(), qui sans cela compterait
	 * l'affectation dans la balance de l'exercice. Un hash distinct suffit à isoler le groupe ;
	 * changer de lettre casserait les onze filtres.
	 */
	public static function getResultOperation(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, string $hash, string $hashAllocation): \Collection {

		$cOperation = new \Collection();
		$result = \overview\IncomeStatementLib::computeResult($eFinancialYearPrevious);

		if($result === 0.0) {
			return $cOperation;
		}

		if($eFinancialYear['legalCategory'] === \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL) {

			$retainedClass = \account\AccountSetting::OWNER_S_ACCOUNT_CLASS;

		} else {

			if($result >= 0) {
				$retainedClass = \account\AccountSetting::PROFIT_RETAINED_CLASS;
			} else {
				$retainedClass = \account\AccountSetting::LOSS_RETAINED_CLASS;
			}
		}

		if($result >= 0) {

			$class = \account\AccountSetting::PROFIT_RESULT_CLASS;
			$type = \journal\Operation::CREDIT;

		} else {

			$class = \account\AccountSetting::LOSS_RESULT_CLASS;
			$type = \journal\Operation::DEBIT;

		}

		// Résultat
		$date = $eFinancialYear['startDate'];
		$eAccount = \account\AccountLib::askByClass($class);
		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);

		$values = [
			'accountNumber' => $eAccount['class'],
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'date' => $date,
			'paymentDate' => NULL, // OD : pas de règlement
			'description' => new FinancialYearUi()->getOpeningResult($eFinancialYearPrevious),
			'document' => new FinancialYearUi()->getOpeningDescription($eFinancialYearPrevious),
			'documentDate' => $date,
			'amount' => abs($result),
			'type' => $type,
			'financialYear' => $eFinancialYear,
			'hash' => $hash,
			'journalCode' => $eJournalCode,
		];

		$cOperation->append(new \journal\Operation($values));

		// En société, l'ouverture s'arrête là : le résultat reste au 120 ou au 129 jusqu'à ce que
		// l'assemblée générale décide de sa destination, et l'écriture d'affectation se date du
		// procès-verbal. L'écrire ici reviendrait à enregistrer au 1er janvier une décision qui
		// n'existe pas encore — ni Pennylane ni Indy ne le font, Pennylane ne générant même que
		// l'à-nouveau. Elle se saisit ensuite par ResultAllocationLib.
		//
		// L'ouverture reste équilibrée sans elle : les à-nouveaux et l'écriture de résultat
		// s'équilibrent à eux deux, c'est ce que vérifie OpeningSummaryTest.
		//
		// L'entreprise individuelle fait exception, et ce n'est pas une tolérance : il n'y a pas
		// d'assemblée, le résultat revient à l'exploitant, et la date du premier jour est la bonne.
		if($eFinancialYear->isIndividual() === FALSE) {
			return $cOperation;
		}

		// Affectation du résultat : écriture équilibrée qui solde le résultat => Dans OD
		$eJournalCodeOD = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);
		$values = [
			'accountNumber' => $eAccount['class'],
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'date' => $date,
			'paymentDate' => NULL, // OD : pas de règlement
			'description' => new FinancialYearUi()->getOpeningAffectResult($eFinancialYearPrevious),
			'document' => new FinancialYearUi()->getOpeningDescription($eFinancialYearPrevious),
			'documentDate' => $date,
			'amount' => abs($result),
			'type' => $type === \journal\Operation::DEBIT ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
			'financialYear' => $eFinancialYear,
			'hash' => $hashAllocation,
			'journalCode' => $eJournalCodeOD,
		];

		$cOperation->append(new \journal\Operation($values));

		$eAccount = \account\AccountLib::askByClass($retainedClass);

		$values = [
			'accountNumber' => $eAccount['class'],
			'accountLabel' => \account\AccountLabelLib::pad($retainedClass),
			'date' => $date,
			'paymentDate' => NULL, // OD : pas de règlement
			'description' => new FinancialYearUi()->getOpeningAffectResult($eFinancialYearPrevious),
			'document' => new FinancialYearUi()->getOpeningDescription($eFinancialYearPrevious),
			'documentDate' => $date,
			'amount' => abs($result),
			'type' => $type,
			'financialYear' => $eFinancialYear,
			'hash' => $hashAllocation,
			'journalCode' => $eJournalCodeOD,
		];

		$cOperation->append(new \journal\Operation($values));

		return $cOperation;
	}

	public static function open(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, array $journalCodes, array $entryCorrections = []): void {

		if($eFinancialYear->isCashReceipts()) {
			throw new \NotExpectedAction('Unable to open a cash receipts financial year');
		}

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_RETAINED);

		// Même lettre finale, groupe distinct, plus un marqueur en avant-dernière position : le hash
		// de l'affectation se termine par `rn`. La lettre finale garde les onze filtres d'ouverture
		// intacts, et le `r` qui la précède permet de reconnaître le groupe à coup sûr — c'est ce qui
		// autorisera l'écran d'affectation à le remplacer sans ouvrir la porte à la retouche d'un
		// à-nouveau.
		$hashAllocation = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ALLOCATION.\journal\JournalSetting::HASH_LETTER_RETAINED);

		// Reports à nouveau des classes de bilan
		$cOperation = self::getRetainedEarningsToWrite($eFinancialYearPrevious, $eFinancialYear, $hash);

		$isEntryBalance = EntryBalanceLib::isEntryBalance($eFinancialYearPrevious, $eFinancialYear);
		$isBook = ($isEntryBalance and $eFinancialYearPrevious->isCashReceipts());
		$cOperationProposal = $cOperation;

		// Après un livre, le solde d'un compte bancaire et la durée restante d'un bien n'ont aucune valeur
		// à proposer : sans eux, le compte de l'exploitant prendrait un écart que personne n'a saisi.
		if($isBook and EntryBalanceLib::getMissing($cOperationProposal, $entryCorrections) > 0) {

			FinancialYear::model()->rollBack();

			throw new \FailAction('FinancialYear::opening.check');

		}

		if($isEntryBalance) {
			$cOperation = EntryBalanceLib::applyCorrections($cOperation, $eFinancialYearPrevious, $eFinancialYear, $entryCorrections, $hash);
		}

		// Résultat et affectation.
		//
		// Y compris en recettes-dépenses. Le mode y écartait le résultat, ce qui laissait un report
		// déséquilibré du montant exact des classes 6 et 7 : isBalanced() sommant la balance entière,
		// le nouvel exercice naissait déséquilibré et closeFinancialYear() aurait refusé de le
		// clôturer, définitivement. L'écriture est un dispositif d'équilibre, pas un chiffre fiscal :
		// la base imposable du micro-BA se calcule à part, sur les recettes.
		//
		// Sauf après un livre, dont le bilan d'entrée se compose à neuf : ses recettes n'y ont aucune
		// contrepartie, et le compte de l'exploitant l'équilibre déjà.
		if($eFinancialYearPrevious->notEmpty() and $isBook === FALSE) {

			$cOperationResult = \financialYear\OpeningLib::getResultOperation($eFinancialYearPrevious, $eFinancialYear, $hash, $hashAllocation);

			if($cOperationResult->notEmpty()) {
				$cOperation->mergeCollection($cOperationResult);
			}

		}

		// Extournes, entières ou réduites à la saisie à la main selon le couple (getReversableData())
		[$cJournalCode, $ccOperationReversed] = \financialYear\OpeningLib::getReversableData($eFinancialYearPrevious, $eFinancialYear, $hash);

		// Au bilan d'entrée, chaque créance ou dette constatée à la clôture doit être contre-passée ou soldée
		// par son règlement : un journal laissé de côté en garderait une qui ne serait ni l'un ni l'autre.
		foreach($cJournalCode as $eJournalCode) {
			if($isEntryBalance or in_array((string)$eJournalCode['id'], $journalCodes)) {
				$cOperation->mergeCollection($ccOperationReversed->offsetGet($eJournalCode['id']));
			}
		}

		if($isBook) {

			// Resté au micro-BA, le livre des recettes de l'exercice ne doit pas lire la contre-passation, qui
			// annulerait l'encaissement d'une créance (EntryBalanceLib::getBookReversals()).
			$hashReversal = EntryBalanceLib::isFirstReal($eFinancialYearPrevious, $eFinancialYear) ? $hash : \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ACCRUAL.\journal\JournalSetting::HASH_LETTER_RETAINED);

			$cOperation->mergeCollection(EntryBalanceLib::getBookReversals($cOperationProposal, $eFinancialYearPrevious, $eFinancialYear, $hashReversal));

		}

		if($cOperation->empty()) {
			FinancialYearLib::saveHasOpeningBalance($eFinancialYear);
			return;
		}

		// L'ouverture est définitive et n'avait aucun garde, là où la clôture en a six. Une ouverture
		// déséquilibrée rend le nouvel exercice inclôturable pour de bon : le contrôle vient donc
		// avant la première écriture, et défait la transaction ouverte par openFinancialYear().
		//
		// Sauf au livre des recettes, où l'écart n'est pas un accident à rattraper mais la trace des
		// achats et des ventes saisis sans contrepartie, que le mode admet. Le garde y refuserait
		// l'ouverture de tous les exercices concernés — mesuré, 18 sur 85 — sans qu'aucune correction
		// ne soit possible, l'écran de saisie ne permettant pas d'ajouter la contrepartie manquante.
		if(
			$eFinancialYear->isCashReceipts() === FALSE and
			self::summarizeOpening($cOperation, new \Collection())['isBalanced'] === FALSE
		) {

			FinancialYear::model()->rollBack();

			throw new \FailAction('FinancialYear::opening.check');

		}

		if($isBook) {
			EntryBalanceLib::resumeBookAssets($cOperationProposal, $eFinancialYear, $entryCorrections);
		}

		FinancialYearLib::saveHasOpeningBalance($eFinancialYear);

		\journal\OperationLib::createCollection($cOperation);

		\journal\LetteringLib::letterOpening($eFinancialYear);

		DocumentLib::cleanBilanCache($eFinancialYear);

	}
	

}
