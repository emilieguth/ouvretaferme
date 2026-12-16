<?php
namespace financialYear;

/**
 * Le bilan d'entrée du premier exercice au réel d'un entrepreneur individuel qui sort du micro-BA
 * en compta complète : les à-nouveaux de l'ouverture, relus rubrique par rubrique, dont les stocks
 * (article 38 sexdecies O de l'annexe III au CGI) et les créances clients
 * (article 38 sexdecies OB de l'annexe III au CGI, BOI-BA-REG-40-10-10 § 455) se corrigent avant d'ouvrir.
 *
 * Une créance ou une dette du bilan d'entrée n'a aucun effet sur le résultat une fois réglée
 * (BOI-BA-DECLA-30 § 110, article 74 du CGI) : l'ouverture la contre-passe et son règlement entre au
 * produit ou à la charge, ou elle ne la contre-passe pas et son règlement solde le compte de tiers.
 * Une correction ne touche donc jamais le 411, qu'un règlement solde toujours au nominal : l'écart
 * s'écrit en dépréciation au 491, hors taxes, contre le compte de l'exploitant.
 *
 * Les immobilisations se reportent telles que la clôture les laisse : leur valeur d'entrée
 * (article 38 sexdecies K de l'annexe III au CGI) repart de la fiche, dont la reprise n'est pas faite ici.
 *
 * Après un livre des recettes, qui ne tient aucun compte de bilan, le bilan d'entrée se compose à neuf
 * (getBookProposal()) : les fiches d'immobilisation, les stocks saisis, les pièces encore dues, la
 * trésorerie et la TVA de l'année du livre, le compte de l'exploitant prenant l'écart.
 *
 * Un livre des recettes suivi d'un exercice resté au micro-BA en compta complète compose le même bilan
 * d'entrée, sans les règles du passage au réel (isFirstReal()) : un bien repart de sa valeur au linéaire,
 * que l'abattement du micro-BA est réputé avoir pratiqué (article 64 bis du CGI), une créance ne se
 * déprécie pas, et son règlement reste une recette de l'année où il est encaissé
 * (BOI-BA-BASE-15-10 § 80).
 */
class EntryBalanceLib {

	const RULE_STOCK = 'stock';
	const RULE_RECEIVABLE = 'receivable';
	const RULE_DEBT = 'debt';
	const RULE_OTHER = 'other';
	const RULE_ASSET = 'asset';
	const RULE_TREASURY = 'treasury';
	const RULE_VAT = 'vat';
	const RULE_OWNER = 'owner';
	const RULE_RESULT = 'result';

	/**
	 * La clé de la ligne d'ajout d'un stock, qu'aucune ligne de la proposition ne porte : un livre des recettes
	 * ne tient pas d'inventaire.
	 */
	const KEY_STOCK_NEW = 'stock-new';

	/**
	 * L'exercice ouvert est en compta complète après un micro-BA dont il ne reprend pas les comptes : le premier
	 * au réel, ou le premier exercice en compta complète après un livre des recettes, resté au micro-BA. Un micro-BA
	 * déjà tenu en compta complète a ses comptes, qui se reportent sans relecture tant qu'il ne passe pas au réel.
	 * Le micro se lit sur le régime et non par isMicro(), qui compte aussi la micro-entreprise. Le dispositif se borne
	 * à l'entrepreneur individuel à l'impôt sur le revenu dont l'exercice commence un 1er janvier (décidé le
	 * 2026-11-14) : une société hors de l'impôt sur les sociétés, que l'article 72 E bis du CGI vise aussi
	 * (BOI-BA-REG-40-10-10 § 457), et un exercice décalé restent hors du périmètre.
	 */
	public static function isEntryBalance(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear): bool {

		if($eFinancialYearPrevious->empty()) {
			return FALSE;
		}

		return (
			$eFinancialYearPrevious->isClosed() and
			$eFinancialYearPrevious['taxSystem'] === FinancialYear::MICRO_BA and
			($eFinancialYearPrevious->isAccounting() or $eFinancialYearPrevious->isCashReceipts()) and
			(
				in_array($eFinancialYear['taxSystem'], [FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::BA_REEL_NORMAL], TRUE) or
				($eFinancialYearPrevious->isCashReceipts() and $eFinancialYear['taxSystem'] === FinancialYear::MICRO_BA)
			) and
			$eFinancialYear->isAccounting() and
			$eFinancialYear->isCorporateTax() === FALSE and
			$eFinancialYear->isIndividual() and
			str_ends_with($eFinancialYear['startDate'], '-01-01')
		);

	}

	/**
	 * Le bilan d'entrée est celui du passage au réel, le seul où s'appliquent la valeur d'entrée au prorata
	 * des biens (articles 38 sexdecies K et L de l'annexe III au CGI), la dépréciation des créances au 491
	 * (article 38 sexdecies OB de l'annexe III au CGI, BOI-BA-REG-40-10-10 § 455) et leur ajout au bénéfice
	 * (article 72 E bis du CGI).
	 * Les créances s'y ajoutent au bénéfice que le micro-BA ait été tenu en compta complète ou au livre des
	 * recettes.
	 */
	public static function isFirstReal(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear): bool {

		return (
			self::isEntryBalance($eFinancialYearPrevious, $eFinancialYear) and
			in_array($eFinancialYear['taxSystem'], [FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::BA_REEL_NORMAL], TRUE)
		);

	}

	/**
	 * Les à-nouveaux proposés, sans écrire ni hash : une ligne par compte de bilan, et une ligne par écriture
	 * non lettrée sur les comptes de tiers, en trésorerie comme à l'engagement, pour que chaque créance
	 * se relise avec son tiers. Ils ne s'équilibrent qu'avec le résultat (OpeningLib::getResultOperation()).
	 *
	 * Chaque ligne porte sa rubrique (`entryRule`), le montant proposé (`entryProposed`), et une clé de
	 * correction (`entryKey`) quand elle se corrige : un stock au débit, ou une créance au débit dont
	 * l'origine se prouve. `entryReversed` dit qu'une créance est contre-passée à l'ouverture, et
	 * `entryHtRatio` la part hors taxes de sa pièce, que sa dépréciation ne dépasse pas. Une créance
	 * importée porte la facture, la vente ou la facture électronique qui la prouve (`eInvoice`, `eSale`,
	 * `eInvoicing`, vides sinon), vers laquelle l'écran mène depuis son numéro de pièce.
	 */
	public static function getProposal(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear): \Collection {

		if($eFinancialYearPrevious->isCashReceipts()) {
			return self::getBookProposal($eFinancialYearPrevious, $eFinancialYear);
		}

		$cOperation = OpeningLib::applyThirdPartyDetail(
			OpeningLib::getRetainedEarnings($eFinancialYearPrevious, $eFinancialYear, ''),
			$eFinancialYearPrevious,
			$eFinancialYear,
			''
		);

		$proven = self::getProvenReceivables($eFinancialYearPrevious, $eFinancialYear, $cOperation);

		foreach($cOperation as $eOperation) {

			$eOperation['entryRule'] = self::getRule($eOperation['accountLabel']);
			$eOperation['entryProposed'] = round($eOperation['amount'], 2);
			$eOperation['entryKey'] = NULL;
			$eOperation['entryReversed'] = FALSE;
			$eOperation['entryHtRatio'] = 1.0;
			$eOperation['eInvoice'] = new \selling\Invoice();
			$eOperation['eSale'] = new \selling\Sale();
			$eOperation['eInvoicing'] = new \invoicing\Invoicing();

			foreach(self::getBookDefaults() as $property => $value) {
				$eOperation[$property] = $value;
			}

			if($eOperation['type'] !== \journal\Operation::DEBIT) {
				continue;
			}

			if($eOperation['entryRule'] === self::RULE_STOCK) {

				$eOperation['entryKey'] = 'stock-'.$eOperation['accountLabel'];

			} else if(
				$eOperation['entryRule'] === self::RULE_RECEIVABLE and
				array_key_exists($eOperation['eOperationSource']['id'], $proven)
			) {

				$eOperation['entryKey'] = 'receivable-'.$eOperation['eOperationSource']['id'];
				$eOperation['entryReversed'] = $proven[$eOperation['eOperationSource']['id']]['reversed'];
				$eOperation['entryHtRatio'] = $proven[$eOperation['eOperationSource']['id']]['htRatio'];

				foreach($proven[$eOperation['eOperationSource']['id']]['documents'] as $property => $eDocument) {
					$eOperation[$property] = $eDocument;
				}

			}

		}

		return $cOperation;

	}

	private static function getRule(string $accountLabel): string {

		if(\account\AccountLabelLib::isFromClass($accountLabel, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS)) {
			return self::RULE_RECEIVABLE;
		} else if(\account\AccountLabelLib::isFromClasses($accountLabel, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASSES)) {
			return self::RULE_DEBT;
		} else if(\account\AccountLabelLib::isFromClass($accountLabel, (string)\account\AccountSetting::STOCK_GENERAL_CLASS)) {
			return self::RULE_STOCK;
		} else {
			return self::RULE_OTHER;
		}

	}

	/**
	 * Les créances de l'exercice clos dont l'origine se prouve par leur hash, indexées par l'id de l'écriture
	 * source, avec le chemin que suit leur règlement (`reversed` : faux quand le règlement solde le 411, vrai
	 * quand l'ouverture la contre-passe et que le règlement entre au produit), la part hors taxes de leur
	 * pièce (`htRatio`, getHtRatio()) et, pour une pièce importée, l'élément qui la porte (`documents`).
	 *
	 * Une facture, une vente ou une facture électronique importée à l'engagement porte le hash de sa pièce
	 * (`\preaccounting\FecLib::isAccrualImported()`), et son règlement solde le 411. Une constatation de
	 * clôture porte la lettre des factures à établir, au journal extournable que l'ouverture contre-passe
	 * (OpeningLib::isReversing()). Toute autre écriture, saisie à la main ou à-nouveau d'un exercice plus
	 * ancien dont l'ouverture a remplacé le hash, ne prouve rien et ne se corrige pas.
	 *
	 * Les factures et les ventes vivent dans la base commune : leurs hash se lisent en deux requêtes,
	 * bornées par la structure, jamais par une jointure.
	 *
	 * La pièce d'une facture importée est son hash, que son règlement ne partage pas
	 * (`\preaccounting\FecLib::isAccrualImported()`). Une clôture écrit au contraire toutes ses
	 * constatations sous un seul hash, et leur pièce n'est pas une clé : deux clients d'une même journée
	 * de caisse portent la même, et la TVA d'une constatation ne porte pas de tiers. Une constatation de
	 * client s'écrit sa contrepartie en tête, puis ses produits et sa TVA (ClosingAccrualLib::getEntryLines()),
	 * dans l'ordre des ids : sa pièce va d'une ligne au 411 ou au 4181 à la suivante, au crédit comme au
	 * débit, pour que la TVA d'un avoir ne retombe pas sur la constatation d'avant. Les lignes d'un
	 * fournisseur n'y portent ni créance ni TVA collectée. Seul un groupe qui s'annule TTC, dont la
	 * contrepartie nulle n'est pas écrite, laisse sa TVA à la constatation qui le précède.
	 */
	private static function getProvenReceivables(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, \Collection $cOperation): array {

		// Les lignes du 411 sont toutes celles du détail par écriture (OpeningLib::applyThirdPartyDetail()),
		// qui gardent leur écriture source.
		$ids = [];

		foreach($cOperation as $eOperation) {
			if(
				$eOperation['type'] === \journal\Operation::DEBIT and
				self::getRule($eOperation['accountLabel']) === self::RULE_RECEIVABLE
			) {
				$ids[] = $eOperation['eOperationSource']['id'];
			}
		}

		if($ids === []) {
			return [];
		}

		$cOperationSource = \journal\Operation::model()
			->select(['id', 'hash', 'journalCode'])
			->whereId('IN', $ids)
			->whereFinancialYear($eFinancialYearPrevious)
			->getCollection();

		$hashes = array_values(array_unique(array_filter($cOperationSource->getColumn('hash'))));

		if($hashes === []) {
			return [];
		}

		$eStructure = \structure\Structure::getConnected();

		// La pièce d'origine, par son hash, pour que l'écran mène de la créance à sa facture, sa vente ou sa
		// facture électronique. Une vente et sa facture peuvent partager le hash, comme au solde des tiers
		// (\journal\ThirdPartyBalanceLib::getDocuments()) : la ligne garde les deux.
		$documentsByHash = [];

		foreach([
			'eInvoice' => \selling\Invoice::model()->select(['id', 'accountingHash'])->whereStructure($eStructure)->whereAccountingHash('IN', $hashes)->getCollection(),
			'eSale' => \selling\Sale::model()->select(['id', 'accountingHash'])->whereStructure($eStructure)->whereAccountingHash('IN', $hashes)->getCollection(),
			'eInvoicing' => \invoicing\Invoicing::model()->select(['id', 'accountingHash'])->whereAccountingHash('IN', $hashes)->getCollection(),
		] as $property => $cDocument) {
			foreach($cDocument as $eDocument) {

				$documentsByHash[$eDocument['accountingHash']] ??= [
					'eInvoice' => new \selling\Invoice(),
					'eSale' => new \selling\Sale(),
					'eInvoicing' => new \invoicing\Invoicing(),
				];

				$documentsByHash[$eDocument['accountingHash']][$property] = $eDocument;

			}
		}

		$documentHashes = array_keys($documentsByHash);

		$htRatiosByHash = [];

		if($documentHashes !== []) {

			$operationsByHash = [];

			foreach(\journal\Operation::model()
				->select(['hash', 'accountLabel', 'type', 'amount'])
				->whereFinancialYear($eFinancialYearPrevious)
				->whereHash('IN', $documentHashes)
				->getCollection() as $eOperation) {
				$operationsByHash[$eOperation['hash']][] = $eOperation;
			}

			$htRatiosByHash = array_map(self::getHtRatio(...), $operationsByHash);

		}

		$journalCodesReversable = \journal\JournalCode::model()
			->whereIsReversable(TRUE)
			->getColumn('id');

		$isReversing = OpeningLib::isReversing($eFinancialYearPrevious, $eFinancialYear);

		// Une constatation saisie à la main (une pièce qui porte un 408, un 4181 ou un 4191) est contre-passée quel
		// que soit le couple d'exercices (OpeningLib::getReversableData()) : elle ne prouve aucune pièce et
		// ne se corrige pas. Les pièces se lisent par journal, comme à l'extourne.
		$manualIds = [];
		$htRatiosById = [];

		$hashesAccrual = array_values(array_filter($hashes, fn($hash) => \journal\OperationLib::isAccrualHash($hash)));

		if($hashesAccrual !== [] and $journalCodesReversable !== []) {

			$ccOperationAccrual = \journal\Operation::model()
				->select(['id', 'hash', 'document', 'accountLabel', 'journalCode', 'type', 'amount'])
				->whereFinancialYear($eFinancialYearPrevious)
				->whereJournalCode('IN', $journalCodesReversable)
				->whereHash('IN', $hashesAccrual)
				->sort(['id' => SORT_ASC])
				->getCollection(NULL, NULL, ['journalCode', 'id']);

			foreach($ccOperationAccrual as $cOperationAccrual) {
				array_push($manualIds, ...OpeningLib::getAccrualManualIds($cOperationAccrual));
				$htRatiosById += self::getHtRatiosByPiece($cOperationAccrual);
			}

		}

		$proven = [];

		foreach($cOperationSource as $eOperationSource) {

			if(array_key_exists($eOperationSource['hash'], $documentsByHash)) {

				$proven[$eOperationSource['id']] = [
					'reversed' => FALSE,
					'htRatio' => $htRatiosByHash[$eOperationSource['hash']],
					'documents' => $documentsByHash[$eOperationSource['hash']],
				];

			} else if(
				\journal\OperationLib::isAccrualHash($eOperationSource['hash']) and
				$eOperationSource['journalCode']->notEmpty() and
				in_array($eOperationSource['journalCode']['id'], $journalCodesReversable) and
				in_array($eOperationSource['id'], $manualIds, TRUE) === FALSE
			) {

				$proven[$eOperationSource['id']] = [
					'reversed' => $isReversing,
					'htRatio' => $htRatiosById[$eOperationSource['id']],
					'documents' => [],
				];

			}

		}

		return $proven;

	}

	/**
	 * La part hors taxes de chaque constatation d'un journal, indexée par l'id de la ligne au 411, au 4181 ou
	 * au 4191 qui l'ouvre, les lignes rangées par id. Chaque constatation se lit dans le sens de la ligne qui
	 * l'ouvre : un avoir constaté au crédit du 411 a sa TVA au débit. Les acomptes d'une souscription repris
	 * en produit par la clôture ouvrent une pièce à eux (`ClosingAccrualLib::SOURCE_PASS_DEPOSIT`) : mêlés à la
	 * créance qui les précède, leur 4191 ferait écarter la TVA de celle-ci (`getHtRatio()`).
	 */
	public static function getHtRatiosByPiece(\Collection $cOperation): array {

		$pieces = [];
		$idOpening = NULL;
		$hash = NULL;

		foreach($cOperation as $eOperation) {

			if(
				$eOperation['hash'] !== $hash or
				\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], [\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS])
			) {
				$idOpening = $eOperation['id'];
				$hash = $eOperation['hash'];
			}

			$pieces[$idOpening][] = $eOperation;

		}

		return array_map(fn(array $operations) => self::getHtRatio($operations, $operations[0]['type']), $pieces);

	}

	/**
	 * La part hors taxes d'une pièce : son TTC au 411 et au 4181 dans le sens demandé, le débit d'une
	 * créance ou le crédit d'un avoir, moins sa TVA de sens contraire, rapportés au TTC. Une pièce à
	 * plusieurs taux suit son rapport global, une pièce sans TVA vaut 1, et une pièce sans TTC dans ce
	 * sens vaut 1 aussi : un avoir lu au débit ne se déprécie pas.
	 *
	 * La TVA se lit au 4457, au 44588 et au 44587. Ce dernier porte, sous une même forme, la TVA de la
	 * facture à établir d'une constatation de clôture, celle d'une constatation qui passe au collecté avec
	 * la facture qui l'établit (\preaccounting\FecInvoiceLib::generateAccruedVatLines()), dont la créance
	 * ne porte que le reste, et la TVA à régulariser d'un acompte, au débit dans la facture d'acompte et au
	 * crédit dans la finale qui la reprend. Celle-là n'est pas la TVA de la créance : la TVA collectée de
	 * la pièce est déjà la sienne. Elle se reconnaît au 4191 de sens contraire que porte la même pièce,
	 * qu'une clôture n'écrit qu'en pièce à elle (`getHtRatiosByPiece()`). Une constatation du même sens que la
	 * ligne d'acompte resterait mêlée à elle : une facture d'acompte qui établirait une constatation, une finale qui établirait un avoir.
	 */
	public static function getHtRatio(array $operations, string $type = \journal\Operation::DEBIT): float {

		$depositTypes = [];

		foreach($operations as $eOperation) {
			if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS)) {
				$depositTypes[] = $eOperation['type'];
			}
		}

		$amountIncludingVat = 0.0;
		$vat = 0.0;

		foreach($operations as $eOperation) {

			if(
				$eOperation['type'] === $type and
				\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], [\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS])
			) {
				$amountIncludingVat += $eOperation['amount'];
				continue;
			}

			$isVat = (
				\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], [\account\AccountSetting::VAT_SELL_CLASS_PREFIX, \account\AccountSetting::VAT_SELL_PENDING_CLASS]) or
				(
					\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS) and
					array_diff($depositTypes, [$eOperation['type']]) === []
				)
			);

			if($isVat) {
				$vat += ($eOperation['type'] === $type) ? -$eOperation['amount'] : $eOperation['amount'];
			}

		}

		if(round($amountIncludingVat, 2) === 0.0) {
			return 1.0;
		}

		return ($amountIncludingVat - $vat) / $amountIncludingVat;

	}

	/**
	 * Les rubriques de l'écran, dans leur ordre, chacune avec ses lignes et leurs totaux. Le résultat de
	 * l'exercice clos ferme la liste, comme il ferme l'ouverture.
	 */
	public static function getGroups(\Collection $cOperation, \Collection $cOperationResult): array {

		$groups = [];

		// Une rubrique courte s'ouvre, comme un groupe du point des créances et dettes de la clôture ; une
		// rubrique qui porte un champ aussi, la saisie ne se cachant pas.
		foreach([self::RULE_STOCK, self::RULE_RECEIVABLE, self::RULE_DEBT, self::RULE_OTHER] as $rule) {

			$cOperationRule = $cOperation->find(fn($eOperation) => $eOperation['entryRule'] === $rule);

			$groups[$rule] = self::getGroup($cOperationRule);
			$groups[$rule]['isOpen'] = (
				$cOperationRule->count() < \cash\CashSetting::SUMMARY_OPEN_LIMIT or
				$cOperationRule->find(fn($eOperation) => $eOperation['entryKey'] !== NULL)->notEmpty()
			);

		}

		// Le résultat ne vient pas de la proposition : ses lignes reçoivent ici ce que l'écran lit sur chacune.
		foreach($cOperationResult as $eOperationResult) {

			$eOperationResult['entryRule'] = self::RULE_RESULT;
			$eOperationResult['entryKey'] = NULL;
			$eOperationResult['entryProposed'] = round($eOperationResult['amount'], 2);

			foreach(self::getBookDefaults() as $property => $value) {
				$eOperationResult[$property] = $value;
			}

		}

		$groups[self::RULE_RESULT] = self::getGroup($cOperationResult);
		$groups[self::RULE_RESULT]['isOpen'] = ($cOperationResult->count() < \cash\CashSetting::SUMMARY_OPEN_LIMIT);

		return $groups;

	}

	private static function getGroup(\Collection $cOperation): array {

		$debit = 0.0;
		$credit = 0.0;

		foreach($cOperation as $eOperation) {

			if($eOperation['type'] === \journal\Operation::DEBIT) {
				$debit += $eOperation['amount'];
			} else {
				$credit += $eOperation['amount'];
			}

		}

		return [
			'cOperation' => $cOperation,
			'debit' => round($debit, 2),
			'credit' => round($credit, 2),
		];

	}

	/**
	 * Les valeurs retenues postées avec l'ouverture, en `amount[<entryKey>]`, par clé. Validées hors
	 * transaction, avant openFinancialYear(). Une clé que la proposition ne rend pas corrigeable ne vient
	 * que d'un POST forgé.
	 */
	public static function buildCorrections(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, array $input): array {

		if($eFinancialYearPrevious->isCashReceipts()) {
			return self::buildBookCorrections($eFinancialYearPrevious, $eFinancialYear, $input);
		}

		$posted = $input['amount'] ?? [];

		if(is_array($posted) === FALSE) {
			throw new \NotExpectedAction('Entry balance amounts must be an array');
		}

		$operationsByKey = [];

		foreach(self::getProposal($eFinancialYearPrevious, $eFinancialYear) as $eOperation) {
			if($eOperation['entryKey'] !== NULL) {
				$operationsByKey[$eOperation['entryKey']] = $eOperation;
			}
		}

		foreach(array_keys($posted) as $key) {
			if(array_key_exists($key, $operationsByKey) === FALSE) {
				throw new \NotExpectedAction('Entry balance key '.$key.' is not correctable');
			}
		}

		$fw = new \FailWatch();

		$corrections = [];

		foreach(array_keys($posted) as $key) {

			$l = new \PropertyList();

			$eOperationRetained = new \journal\Operation();
			$eOperationRetained->buildIndex(['amount'], $input, $key, $l);

			if($l->isBuilt('amount') === FALSE) {
				continue;
			}

			$amount = round($eOperationRetained['amount'], 2);

			// Une créance ne vaut jamais plus que ce que le client doit : la dépréciation ne monte pas.
			if(
				$operationsByKey[$key]['entryRule'] === self::RULE_RECEIVABLE and
				$amount > $operationsByKey[$key]['entryProposed']
			) {
				\Fail::log('financialYear\\EntryBalance::amount.receivableAbove', wrapper: 'amount['.$key.']');
				continue;
			}

			if($amount !== $operationsByKey[$key]['entryProposed']) {
				$corrections[$key] = $amount;
			}

		}

		$fw->validate();

		return $corrections;

	}

	/**
	 * Les corrections posées sur les à-nouveaux que l'ouverture écrit. Un stock prend sa valeur retenue ;
	 * une créance garde son nominal au 411 et l'écart s'écrit au 491, une ligne par créance avec son tiers.
	 * L'écart total va au compte de l'exploitant, si bien que l'équilibre ne bouge pas.
	 *
	 * La valeur retenue se saisit TTC, comme le 411, mais la dépréciation ne prend que la part hors taxes de
	 * l'écart, la TVA d'une créance irrécouvrable se récupérant : « La provision constituée pour faire face
	 * au risque de non-recouvrement de ladite créance doit donc être limitée au montant hors TVA de cette
	 * créance » (BOI-BIC-PROV-40-20 § 230). Une créance de 120 dont 20 de TVA, retenue à 60, se déprécie de 50.
	 *
	 * Une créance que l'ouverture contre-passe a déjà son 411 soldé par l'extourne, et son règlement entrera
	 * au produit : sa dépréciation se reprend au même jour, au 781, sans quoi le 491 resterait face à un
	 * 411 vide et le résultat perdrait l'écart. La dépréciation s'écrit quand même en à-nouveau, et sa
	 * reprise hors à-nouveau : le bilan d'ouverture ne lit que les à-nouveaux, qui s'équilibrent seuls.
	 */
	public static function applyCorrections(\Collection $cOperation, FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, array $corrections, string $hash): \Collection {

		// Après un livre, toutes les lignes se recomposent, corrigées ou non : le compte de l'exploitant n'est
		// connu qu'une fois la trésorerie et les immobilisations saisies.
		if($eFinancialYearPrevious->isCashReceipts()) {
			return self::applyBookCorrections($cOperation, $eFinancialYearPrevious, $eFinancialYear, $corrections, $hash);
		}

		if($corrections === []) {
			return $cOperation;
		}

		$cOperationNew = new \Collection();
		$owner = 0.0;

		foreach($cOperation as $eOperation) {

			$key = $eOperation['entryKey'];

			if($key === NULL or array_key_exists($key, $corrections) === FALSE) {
				$cOperationNew->append($eOperation);
				continue;
			}

			$gap = round($eOperation['entryProposed'] - $corrections[$key], 2);

			if($eOperation['entryRule'] === self::RULE_STOCK) {

				$eOperation['amount'] = $corrections[$key];

				if($eOperation['amount'] > 0.0) {
					$cOperationNew->append($eOperation);
				}

				$owner += $gap;

			} else {

				$cOperationNew->append($eOperation);

				$depreciation = round($gap * $eOperation['entryHtRatio'], 2);

				// Une ligne à zéro n'entre pas au journal.
				if($depreciation !== 0.0) {

					$cOperationNew->append(self::getCorrectionOperation(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEPRECIATION_CLASS, \journal\Operation::CREDIT, $depreciation, $eOperation['thirdParty'], $eFinancialYearPrevious, $eFinancialYear, $hash, isOpening: TRUE));

					if($eOperation['entryReversed']) {
						$cOperationNew->append(self::getCorrectionOperation(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEPRECIATION_CLASS, \journal\Operation::DEBIT, $depreciation, $eOperation['thirdParty'], $eFinancialYearPrevious, $eFinancialYear, $hash, isOpening: FALSE));
						$cOperationNew->append(self::getCorrectionOperation((string)\account\AccountSetting::PRODUCT_AMORTIZATION_OPERATING_ACCOUNT_CLASS, \journal\Operation::CREDIT, $depreciation, $eOperation['thirdParty'], $eFinancialYearPrevious, $eFinancialYear, $hash, isOpening: FALSE));
					}

				}

				$owner += $depreciation;

			}

		}

		$owner = round($owner, 2);

		if($owner !== 0.0) {

			$cOperationNew->append(self::getCorrectionOperation(
				(string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS,
				$owner > 0 ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
				abs($owner),
				new \thirdParty\ThirdParty(),
				$eFinancialYearPrevious,
				$eFinancialYear,
				$hash,
				isOpening: TRUE
			));

		}

		return $cOperationNew;

	}

	/**
	 * Les propriétés que seule la proposition qui suit un livre remplit, posées aussi sur les lignes de L2 pour
	 * que l'écran les lise sans garde : ce qui nomme la ligne, ce qu'elle reprend, et ce qui en manque
	 * (`entryRequired`, une valeur sans laquelle l'ouverture ne part pas). `entryType` est le sens que
	 * l'écran coche d'un compte bancaire ou de la TVA, NULL quand rien ne le dit : le sens est alors à choisir.
	 */
	private static function getBookDefaults(): array {

		return [
			'entryRequired' => FALSE,
			'entryType' => NULL,
			'entryName' => NULL,
			'entryElapsed' => NULL,
			'entryDuration' => NULL,
			'entryDurationFromAsset' => FALSE,
			'entryCandidate' => NULL,
			'entryWritten' => NULL,
			'eAsset' => new \asset\Asset(),
			'eBankAccount' => new \bank\BankAccount(),
			'eRegister' => new \cash\Register(),
		];

	}

	/**
	 * Les comptes bancaires dont le bilan d'entrée demande le solde. Un compte ne date ni son ouverture ni sa
	 * fermeture : un compte actif est proposé, un compte désactivé seulement s'il a bougé dans la dernière année
	 * du livre, pour qu'un compte fermé depuis longtemps ne revienne pas à chaque ouverture.
	 */
	public static function getBookBankAccounts(FinancialYear $eFinancialYearPrevious): \Collection {

		return \bank\BankAccount::model()
			->select(\bank\BankAccount::getSelection())
			->or(
				fn() => $this->whereStatus(\bank\BankAccount::ACTIVE),
				fn() => $this
					->whereStatus(\bank\BankAccount::INACTIVE)
					->where(new \bank\CashflowModel()
						->where('s1.account', new \Sql('m1.id'))
						->where('s1.status', '!=', \bank\Cashflow::DELETED)
						->where('s1.date BETWEEN '.\bank\Cashflow::model()->format($eFinancialYearPrevious['startDate']).' AND '.\bank\Cashflow::model()->format($eFinancialYearPrevious['endDate']))
						->existsSql())
			)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Le bilan d'entrée qui suit un livre des recettes, qui ne tient aucun compte de bilan : il se compose à neuf,
	 * sans résultat ni affectation (décidé le 2026-11-11).
	 *
	 * - Les biens à l'actif au dernier jour, à leur valeur d'origine. Un bien amortissable dont la fiche n'a encore
	 *   aucune dotation repart à une valeur amortie, l'écart allant au 28x : au passage au réel, au prorata de la
	 *   durée restante que l'exploitant saisit (getAssetValue()), et qu'il peut retenir en dessous ; resté au
	 *   micro-BA, à la valeur que le linéaire réputé laisse sur la durée d'usage (getAssetReputedValue()), qu'aucune
	 *   saisie ne change (buildBookAsset()). Une fiche déjà dotée garde la valeur nette que ses dotations lui laissent.
	 * - Les pièces encore dues au dernier jour, de toutes les années de la suite de livres (décidé le 2026-11-12), au
	 *   411 ou au 401 TTC, une ligne par pièce, et leur TVA au 44588 ou au 44589 : elle n'est exigible qu'à
	 *   l'encaissement (article 298 bis du CGI), qui la passera au 44571. Leur règlement entrera au produit ou à la
	 *   charge, d'où leur contre-passation au premier jour (getBookReversals()). Une pièce dont une part n'a pas de
	 *   compte ne se contre-passerait pas : elle reste hors du bilan d'entrée. Une créance ne se déprécie qu'au
	 *   passage au réel (isFirstReal()).
	 * - Un 512 par compte bancaire que propose getBookBankAccounts(), à saisir avec son sens, le livre ne connaissant
	 *   aucun solde, et un compte par cahier de caisse, à son solde du dernier jour.
	 * - La TVA de l'année du livre, préremplie depuis sa déclaration annuelle déposée et pas payée (décidé le
	 *   2026-11-12) : la dette au 44551, le crédit reporté au 44567.
	 * - Le compte de l'exploitant, qui prend l'écart.
	 */
	private static function getBookProposal(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear): \Collection {

		$eStructure = \structure\Structure::getConnected();

		$cOperation = new \Collection();

		foreach(\asset\AssetLib::getForEntryBalance($eFinancialYearPrevious) as $eAsset) {

			$eOperation = self::getAssetOperation($eAsset, $eFinancialYearPrevious, $eFinancialYear, NULL);
			$cOperation->append($eOperation);

			// Un bien repris n'a son amortissement qu'une fois sa durée connue (buildBookAsset()).
			if($eOperation['entryKey'] === NULL) {

				$amortization = round($eOperation['amount'] - $eOperation['entryProposed'], 2);

				if($amortization > 0.0) {
					$cOperation->append(self::getAmortizationOperation($eAsset, $amortization, $eFinancialYearPrevious, $eFinancialYear, ''));
				}

			}

		}

		$vat = [
			ClosingAccrualLib::FAMILY_CUSTOMER => 0.0,
			ClosingAccrualLib::FAMILY_SUPPLIER => 0.0,
		];

		$isFirstReal = self::isFirstReal($eFinancialYearPrevious, $eFinancialYear);

		$candidates = ClosingAccrualLib::getUnsettled($eStructure, $eFinancialYearPrevious, \account\AccountLib::deferred($eStructure, $eFinancialYearPrevious), self::getFirstBookStartDate($eFinancialYearPrevious));

		foreach($candidates as $candidate) {

			$amount = round($candidate['amountIncludingVat'], 2);

			if($amount === 0.0 or array_key_exists('', $candidate['accounts'])) {
				continue;
			}

			$isCustomer = ($candidate['family'] === ClosingAccrualLib::FAMILY_CUSTOMER);

			// Une créance au débit, une dette au crédit, et un avoir dans l'autre sens.
			$type = ($amount > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT;

			if($isCustomer === FALSE) {
				$type = self::getOppositeType($type);
			}

			$cOperation->append(self::getBookOperation($isCustomer ? self::RULE_RECEIVABLE : self::RULE_DEBT, $candidate['counterpartLabel'], $type, abs($amount), $eFinancialYearPrevious, $eFinancialYear, [
				'thirdParty' => self::getCandidateThirdParty($candidate),
				'document' => $candidate['document'],
				'documentDate' => $candidate['documentDate'],
				'entryName' => $candidate['name'],
				'entryKey' => ($isFirstReal and $isCustomer and $type === \journal\Operation::DEBIT) ? self::RULE_RECEIVABLE.'-'.ClosingAccrualLib::getKey($candidate) : NULL,
				'entryReversed' => TRUE,
				'entryHtRatio' => $candidate['amountExcludingVat'] / $candidate['amountIncludingVat'],
				'entryCandidate' => $candidate,
				'eInvoice' => $candidate['eInvoice'],
				'eSale' => $candidate['eSale'],
				'eInvoicing' => $candidate['eInvoicing'],
			]));

			$vat[$candidate['family']] += $candidate['vat'];

		}

		foreach([
			[\account\AccountSetting::VAT_SELL_PENDING_CLASS, \journal\Operation::CREDIT, round($vat[ClosingAccrualLib::FAMILY_CUSTOMER], 2)],
			[\account\AccountSetting::VAT_BUY_PENDING_CLASS, \journal\Operation::DEBIT, round($vat[ClosingAccrualLib::FAMILY_SUPPLIER], 2)],
		] as [$class, $type, $amount]) {

			if($amount !== 0.0) {
				$cOperation->append(self::getBookOperation(self::RULE_OTHER, $class, ($amount > 0) ? $type : self::getOppositeType($type), abs($amount), $eFinancialYearPrevious, $eFinancialYear));
			}

		}

		$cBankAccount = self::getBookBankAccounts($eFinancialYearPrevious);

		foreach($cBankAccount as $eBankAccount) {

			$cOperation->append(self::getBookOperation(self::RULE_TREASURY, $eBankAccount['accountNumber'] ?? \account\AccountSetting::DEFAULT_BANK_ACCOUNT_LABEL, \journal\Operation::DEBIT, 0.0, $eFinancialYearPrevious, $eFinancialYear, [
				'eBankAccount' => $eBankAccount,
				'entryKey' => self::RULE_TREASURY.'-bank-'.$eBankAccount['id'],
				'entryProposed' => NULL,
				'entryType' => \journal\Operation::DEBIT,
				'entryRequired' => TRUE,
			]));

		}

		$cRegister = \cash\RegisterLib::getNotClosedUntil($eFinancialYearPrevious['endDate']);
		$balances = ClosingLib::getCashClosingBalances($cRegister, $eFinancialYearPrevious['endDate']);

		foreach($cRegister as $eRegister) {

			$balance = $balances[$eRegister['id']];

			$cOperation->append(self::getBookOperation(self::RULE_TREASURY, $eRegister['accountNumber'] ?? \cash\RegisterLib::getAccountClass($eRegister['paymentMethod']), ($balance < 0) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT, abs($balance), $eFinancialYearPrevious, $eFinancialYear, [
				'eRegister' => $eRegister,
				'entryKey' => self::RULE_TREASURY.'-cash-'.$eRegister['id'],
			]));

		}

		if(FinancialYearLib::getHasVatByFinancialYear($eStructure, $eFinancialYearPrevious)) {

			[$type, $amount] = self::getBookVat($eFinancialYearPrevious);

			// Sans déclaration à reprendre, aucun sens n'est coché (décidé le 2026-11-27), et la ligne attend le sien
			// dans les dettes : un montant saisi sans sens est refusé (buildBookAmount()), une ligne vide ne s'écrit pas.
			$cOperation->append(self::getBookOperation(self::RULE_VAT, self::getVatClass($type ?? \journal\Operation::CREDIT), $type ?? \journal\Operation::CREDIT, $amount ?? 0.0, $eFinancialYearPrevious, $eFinancialYear, [
				'entryKey' => self::RULE_VAT,
				'entryProposed' => $amount,
				'entryType' => $type,
			]));

		}

		$cOperation->append(self::getOwnerOperation($cOperation, $eFinancialYearPrevious, $eFinancialYear, ''));

		return $cOperation;

	}

	/**
	 * Le premier jour de la suite de livres qui finit avec l'exercice clos : les exercices au livre qui le
	 * précèdent sans interruption.
	 */
	private static function getFirstBookStartDate(FinancialYear $eFinancialYearPrevious): string {

		$cFinancialYearBefore = FinancialYearLib::getPreviousContiguous($eFinancialYearPrevious, fn(FinancialYear $e) => $e->isCashReceipts());

		return $cFinancialYearBefore->empty() ? $eFinancialYearPrevious['startDate'] : $cFinancialYearBefore->last()['startDate'];

	}

	/**
	 * Le tiers de la pièce : l'acheteur ou le vendeur d'une facture électronique selon le côté de la structure, le
	 * client d'une facture ou d'une vente, le fournisseur d'un justificatif.
	 */
	private static function getCandidateThirdParty(array $candidate): \thirdParty\ThirdParty {

		return match($candidate['source']) {
			ClosingAccrualLib::SOURCE_INVOICING => $candidate['eInvoicing']->isSeller() ? $candidate['eInvoicing']['buyer'] : $candidate['eInvoicing']['seller'],
			ClosingAccrualLib::SOURCE_INVOICE => $candidate['eInvoice']['customer']['thirdParty'],
			ClosingAccrualLib::SOURCE_SALE, ClosingAccrualLib::SOURCE_PASS => $candidate['eSale']['customer']['thirdParty'],
			ClosingAccrualLib::SOURCE_PROOF => $candidate['eProof']['thirdParty'],
		};

	}

	/**
	 * La TVA de l'année du livre au premier jour, et son sens, depuis ses CA12 et CA12A déposées et pas payées. Chaque
	 * déclaration annuelle liquide sa propre taxe, versée à son dépôt (CGI 1693 bis I et III) : le total à payer de
	 * chaque CA12A déposée et pas payée (getDue(), sa ligne 41) s'additionne, au crédit du 44551.
	 * `CerfaLib::TOTAL_DUE_FIELD` est vide pour la CA12, donc getDue() y rend zéro : une CA12 déposée et pas payée qui
	 * porte un total à payer (sa ligne 56, clé 9992) ne propose rien, ni montant ni sens, même à côté du dû d'une
	 * CA12A, qui proposerait moins que ce qui est dû, et même quand elle porte aussi un crédit à reporter, son total
	 * comptant les taxes assimilées. Sans dû, le crédit à reporter (clé 8003, ligne 38 de la CA12A, 51 de la CA12) de
	 * la dernière déclaration seule, celle qui finit le plus tard, va au débit du 44567 : chaque déclaration reporte
	 * celui de la précédente, qu'une somme compterait deux fois, donc une dernière payée ou en brouillon ne propose
	 * rien, même quand une précédente porte un crédit. Un dû et un crédit à reporter ou un remboursement demandé (clé
	 * 8002, ligne 37 de la CA12A, 50 de la CA12) sur deux déclarations ne se compensent pas d'office : rien n'est
	 * proposé. Sans déclaration à reprendre, le montant et le sens sont à saisir.
	 */
	private static function getBookVat(FinancialYear $eFinancialYearPrevious): array {

		$cDeclaration = \vat\Declaration::model()
			->select(\vat\Declaration::getSelection())
			->whereFinancialYear($eFinancialYearPrevious)
			->whereCerfa('IN', [\vat\Declaration::CA12, \vat\Declaration::CA12A])
			->sort(['to' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection();

		$cDeclarationOpen = $cDeclaration->find(fn(\vat\Declaration $eDeclaration) => ($eDeclaration->isDeclared() and $eDeclaration->isPaid() === FALSE));

		$due = 0;
		$hasCreditOrRefund = FALSE;

		foreach($cDeclarationOpen as $eDeclaration) {

			if($eDeclaration['cerfa'] === \vat\Declaration::CA12 and (float)$eDeclaration['data']['9992'] !== 0.0) {
				return [NULL, NULL];
			}

			$due += $eDeclaration->getDue();

			if(($eDeclaration['data']['8003'] ?? 0) > 0 or ($eDeclaration['data']['8002'] ?? 0) > 0) {
				$hasCreditOrRefund = TRUE;
			}

		}

		if($due > 0) {
			return $hasCreditOrRefund ? [NULL, NULL] : [\journal\Operation::CREDIT, (float)$due];
		}

		$eDeclarationLast = $cDeclaration->first() ?? new \vat\Declaration();

		if($eDeclarationLast->isDeclared() and $eDeclarationLast->isPaid() === FALSE) {

			$credit = round((float)($eDeclarationLast['data']['8003'] ?? 0), 2);

			if($credit > 0.0) {
				return [\journal\Operation::DEBIT, $credit];
			}

		}

		return [NULL, NULL];

	}

	/**
	 * Le compte de la TVA de l'année du livre suit son sens : une dette au 44551, un crédit au 44567.
	 */
	private static function getVatClass(string $type): string {

		return match($type) {
			\journal\Operation::CREDIT => \account\AccountSetting::VAT_DEBIT_CLASS,
			\journal\Operation::DEBIT => \account\AccountSetting::VAT_CREDIT_CLASS,
		};

	}

	/**
	 * La ligne d'un bien. Celle d'un bien que l'ouverture reprend (isAssetResumed()) attend sa durée
	 * (`entryDuration`), sans laquelle sa valeur proposée n'existe pas : au passage au réel la durée restante, que
	 * l'exploitant saisit, à laquelle s'ajoute la durée écoulée (`entryElapsed`) ; resté au micro-BA la durée
	 * d'usage, que la fiche porte (`entryDurationFromAsset`, une saisie n'y change rien, et rien n'y manque) ou que
	 * l'exploitant saisit quand elle n'en porte pas (getAssetUsage()).
	 */
	public static function getAssetOperation(\asset\Asset $eAsset, FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, ?int $duration): \journal\Operation {

		$isResumed = self::isAssetResumed($eAsset);
		$isFirstReal = self::isFirstReal($eFinancialYearPrevious, $eFinancialYear);
		$usage = ($isResumed and $isFirstReal === FALSE) ? self::getAssetUsage($eAsset) : NULL;

		if($usage !== NULL) {
			$duration = $usage;
		}

		if($isResumed) {
			$proposed = ($duration === NULL) ? NULL : self::getAssetProposed($eAsset, $eFinancialYear, $duration, $isFirstReal);
		} else if(self::isAssetAmortizable($eAsset)) {
			$proposed = round(\asset\RevisionLib::getAmortizableBaseAt($eAsset, $eFinancialYear) + $eAsset['residualValue'], 2);
		} else {
			$proposed = $eAsset['value'];
		}

		return self::getBookOperation(self::RULE_ASSET, $eAsset['accountLabel'], \journal\Operation::DEBIT, $eAsset['value'], $eFinancialYearPrevious, $eFinancialYear, [
			'documentDate' => $eAsset['acquisitionDate'] ?? $eAsset['startDate'],
			'eAsset' => $eAsset,
			'entryKey' => $isResumed ? self::RULE_ASSET.'-'.$eAsset['id'] : NULL,
			'entryProposed' => $proposed,
			'entryRequired' => ($isResumed and $usage === NULL),
			'entryElapsed' => ($isResumed and $isFirstReal) ? self::getAssetElapsed($eAsset, $eFinancialYear) : NULL,
			'entryDuration' => $isResumed ? $duration : NULL,
			'entryDurationFromAsset' => ($usage !== NULL),
		]);

	}

	/**
	 * Un bien amortissable dont la fiche n'a encore aucune dotation repart au bilan d'entrée
	 * (\asset\AssetLib::updateEntryBalance()) ; une fiche déjà dotée ne se réécrit pas.
	 */
	public static function isAssetResumed(\asset\Asset $eAsset): bool {

		return (self::isAssetAmortizable($eAsset) and $eAsset->acceptUpdateAll());

	}

	/**
	 * Le bien dont le panneau de durée s'ouvre : un bien que l'ouverture qui suit un livre reprend,
	 * jamais un autre, l'identifiant venant de l'adresse.
	 */
	public static function getResumedAsset(FinancialYear $eFinancialYear, int $assetId): \asset\Asset {

		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		if(
			self::isEntryBalance($eFinancialYearPrevious, $eFinancialYear) === FALSE or
			$eFinancialYearPrevious->isCashReceipts() === FALSE
		) {
			throw new \NotExpectedAction('No entry balance after a cash receipts book');
		}

		$cAsset = \asset\AssetLib::getForEntryBalance($eFinancialYearPrevious);

		if($cAsset->offsetExists($assetId) === FALSE or self::isAssetResumed($cAsset[$assetId]) === FALSE) {
			throw new \NotExpectedAction('Asset '.$assetId.' is not resumed by the entry balance');
		}

		return $cAsset[$assetId];

	}

	private static function isAssetAmortizable(\asset\Asset $eAsset): bool {

		return (
			\asset\AmortizationLib::isAmortizableAccount($eAsset['accountLabel']) and
			\account\AccountLabelLib::getAmortizationClassFromClass($eAsset['accountLabel']) !== NULL
		);

	}

	/**
	 * La durée écoulée, en mois, de la mise en service au premier jour : un bien mis en service le mois qui précède
	 * n'a encore rien consommé. Elle ne sert qu'au passage au réel, où la durée restante est saisie en mois entiers ;
	 * le micro-BA compte l'écoulé au jour près, comme le cadre E (getAssetReputedValue()).
	 */
	private static function getAssetElapsed(\asset\Asset $eAsset, FinancialYear $eFinancialYear): int {

		$startDate = $eAsset['startDate'] ?? $eAsset['acquisitionDate'];

		if($startDate >= $eFinancialYear['startDate']) {
			return 0;
		}

		return \asset\AmortizationLib::getMonthsBetweenTwoDates($startDate, $eFinancialYear['startDate']);

	}

	/**
	 * La durée d'usage que porte la fiche d'un bien, en mois, ou NULL pour une fiche sans plan fiscal, que la
	 * liasse tient aussi pour sans durée (\taxReturn\FixedAssetLib::getReputed(), `isDurationMissing`).
	 */
	private static function getAssetUsage(\asset\Asset $eAsset): ?int {

		if($eAsset['fiscalDuration'] === NULL or $eAsset['fiscalDuration'] === 0) {
			return NULL;
		}

		return $eAsset['fiscalDuration'];

	}

	/**
	 * La valeur proposée d'un bien repris, d'après sa durée : la durée restante au passage au réel
	 * (getAssetValue()), la durée d'usage au micro-BA (getAssetReputedValue()).
	 */
	private static function getAssetProposed(\asset\Asset $eAsset, FinancialYear $eFinancialYear, int $duration, bool $isFirstReal): float {

		if($isFirstReal) {
			return self::getAssetValue($eAsset, $eFinancialYear, $duration);
		} else {
			return self::getAssetReputedValue($eAsset, $eFinancialYear, $duration);
		}

	}

	/**
	 * La valeur d'entrée d'un bien au passage au réel : sa valeur d'origine au prorata de la durée restant à courir
	 * sur sa durée totale (article 38 sexdecies L de l'annexe III au CGI), la valeur résiduelle de la fiche n'y
	 * entrant pas (décidé le 2026-11-14).
	 */
	private static function getAssetValue(\asset\Asset $eAsset, FinancialYear $eFinancialYear, int $remaining): float {

		$elapsed = self::getAssetElapsed($eAsset, $eFinancialYear);

		return round($eAsset['value'] * $remaining / ($elapsed + $remaining), 2);

	}

	/**
	 * La valeur d'un bien resté au micro-BA : le prix de revient moins l'amortissement linéaire que l'abattement est
	 * réputé avoir pratiqué (article 64 bis du CGI, BOI-BA-BASE-15-20 § 50), sur la durée d'usage (§ 60, et
	 * BOI-BIC-AMT-20-10 § 120 pour le linéaire au prorata du temps), sans valeur résiduelle, le fisc amortissant
	 * tout le prix de revient (décidé le 2026-11-14). Un bien dont la durée d'usage est échue vaut zéro, une durée
	 * plus courte que l'écoulé comprise, sans refus : le taux n'est donné qu'à titre indicatif
	 * (BOI-BIC-AMT-10-40-30 § 1). Le plan s'arrête à sa période de solde, qui ne dépasse pas le prix de revient.
	 *
	 * Le linéaire est celui du cadre E (\asset\AmortizationLib::computeReputedTable(), arrêté au premier jour de
	 * l'exercice, passé en date de sortie), compté au jour près depuis la mise en service : la valeur d'entrée et
	 * le réputé que la liasse déclarera ensuite pour les mêmes années ne divergent pas d'un centime.
	 */
	private static function getAssetReputedValue(\asset\Asset $eAsset, FinancialYear $eFinancialYear, int $usage): float {

		$eAssetUsage = clone $eAsset;
		$eAssetUsage['fiscalDuration'] = $usage;

		$reputed = 0.0;

		foreach(\asset\AmortizationLib::computeReputedTable($eAssetUsage, $eFinancialYear['startDate']) as $period) {
			$reputed += $period['amortizationValue'];
		}

		return round($eAsset['value'] - $reputed, 2);

	}

	private static function getAmortizationOperation(\asset\Asset $eAsset, float $amount, FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, string $hash): \journal\Operation {

		return self::getBookOperation(self::RULE_ASSET, \account\AccountLabelLib::getAmortizationClassFromClass($eAsset['accountLabel']), \journal\Operation::CREDIT, $amount, $eFinancialYearPrevious, $eFinancialYear, [
			'hash' => $hash,
		]);

	}

	/**
	 * Le compte de l'exploitant, qui équilibre les à-nouveaux : les reprises de dépréciation et les
	 * contre-passations, qui ne sont pas des à-nouveaux, s'équilibrent seules.
	 */
	private static function getOwnerOperation(\Collection $cOperation, FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, string $hash): \journal\Operation {

		$balance = 0.0;

		foreach($cOperation as $eOperation) {

			if($eOperation['isOpening'] === FALSE) {
				continue;
			}

			$balance += match($eOperation['type']) {
				\journal\Operation::DEBIT => $eOperation['amount'],
				\journal\Operation::CREDIT => -$eOperation['amount'],
			};

		}

		$balance = round($balance, 2);

		return self::getBookOperation(self::RULE_OWNER, (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS, ($balance > 0) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT, abs($balance), $eFinancialYearPrevious, $eFinancialYear, [
			'hash' => $hash,
		]);

	}

	/**
	 * Une ligne au premier jour, dans le groupe de l'ouverture, avec les propriétés de l'écran à leur défaut.
	 */
	private static function getBookOperation(string $rule, string $accountLabel, string $type, float $amount, FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, array $properties = []): \journal\Operation {

		$eAccount = \account\AccountLib::findByAccountNumber(\account\AccountLib::deferred(\structure\Structure::getConnected(), $eFinancialYear), $accountLabel);
		$description = new FinancialYearUi()->getOpeningDescription($eFinancialYearPrevious);

		$eOperation = new \journal\Operation([
			'accountNumber' => $eAccount->empty() ? NULL : $eAccount['class'],
			'accountLabel' => \account\AccountLabelLib::pad($accountLabel),
			'thirdParty' => new \thirdParty\ThirdParty(),
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => $eAccount->empty() ? $description : $eAccount['description'].' - '.$description,
			'amount' => round($amount, 2),
			'document' => $description,
			'documentDate' => $eFinancialYear['startDate'],
			'type' => $type,
			'vatRate' => 0.0,
			'vatRule' => NULL,
			'vatAccountNumber' => NULL,
			'financialYear' => $eFinancialYear,
			'hash' => '',
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN),
			'isOpening' => TRUE,
			'entryRule' => $rule,
			'entryProposed' => round($amount, 2),
			'entryKey' => NULL,
			'entryReversed' => FALSE,
			'entryHtRatio' => 1.0,
			'eInvoice' => new \selling\Invoice(),
			'eSale' => new \selling\Sale(),
			'eInvoicing' => new \invoicing\Invoicing(),
		] + self::getBookDefaults());

		foreach($properties as $property => $value) {
			$eOperation[$property] = $value;
		}

		return $eOperation;

	}

	private static function getOppositeType(string $type): string {

		return match($type) {
			\journal\Operation::DEBIT => \journal\Operation::CREDIT,
			\journal\Operation::CREDIT => \journal\Operation::DEBIT,
		};

	}

	/**
	 * Les clés des durées et des montants déjà saisis sur l'écran, que le panneau de la durée d'un bien
	 * fait voyager avec la sienne (EntryBalanceUi::getDurationPanel()). Seule leur présence compte : leurs valeurs
	 * se valident à l'ouverture (buildCorrections()).
	 */
	public static function getTypedKeys(array $input): array {

		$keys = [];

		foreach(['duration', 'amount'] as $property) {

			$values = $input[$property] ?? [];

			if(is_array($values) === FALSE) {
				throw new \NotExpectedAction('Entry balance '.$property.' must be an array');
			}

			foreach($values as $key => $value) {
				if(is_string($value) and $value !== '') {
					$keys[(string)$key] = TRUE;
				}
			}

		}

		return $keys;

	}

	/**
	 * Ce que l'écran d'un bilan d'entrée qui suit un livre montre des valeurs postées (getBookScreen()).
	 */
	public static function getBookPreview(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, array $input): array {

		if(
			self::isEntryBalance($eFinancialYearPrevious, $eFinancialYear) === FALSE or
			$eFinancialYearPrevious->isCashReceipts() === FALSE
		) {
			throw new \NotExpectedAction('No entry balance after a cash receipts book');
		}

		$cOperation = OpeningLib::getRetainedEarningsToWrite($eFinancialYearPrevious, $eFinancialYear, '');

		return self::getBookScreen($cOperation, $eFinancialYearPrevious, $eFinancialYear, $input);

	}

	/**
	 * Les valeurs que l'écran porte à son premier rendu, telles que son formulaire les posterait : celles qu'il
	 * propose, et le sens qu'il coche d'un compte bancaire et de la TVA. Le rendu complet et le recompte se lisent ainsi par la
	 * même règle (getBookScreen()).
	 */
	public static function getBookInput(\Collection $cOperation): array {

		$input = ['amount' => [], 'type' => [], 'duration' => []];

		foreach($cOperation as $eOperation) {

			$key = $eOperation['entryKey'];

			if($key === NULL) {
				continue;
			}

			if($eOperation['entryProposed'] !== NULL) {
				$input['amount'][$key] = (string)$eOperation['entryProposed'];
			}

			if($eOperation['entryType'] !== NULL) {
				$input['type'][$key] = $eOperation['entryType'];
			}

			if($eOperation['entryDuration'] !== NULL and $eOperation['entryDurationFromAsset'] === FALSE) {
				$input['duration'][$key] = (string)$eOperation['entryDuration'];
			}

		}

		return $input;

	}

	/**
	 * L'écran d'un bilan d'entrée qui suit un livre, recomposé avec ses valeurs : le nombre de valeurs qui manquent
	 * et leurs rubriques, et ses rubriques, dont chaque ligne porte au débit et au crédit ce que l'ouverture en
	 * écrirait (`entryWritten`, à NULL tant que sa valeur manque ou serait refusée). La tête d'une rubrique et les
	 * totaux sont la somme de ces cases, et les totaux ne se connaissent qu'avec le compte de l'exploitant, une
	 * fois toutes les valeurs saisies et admises. Rien n'y est refusé : les refus sont rendus (`fw`) pour se lire
	 * sous leur champ, et ne se jugent qu'une fois que plus rien ne manque (`isJudged`), un champ encore vide
	 * n'étant pas refusé mais à saisir.
	 */
	public static function getBookScreen(\Collection $cOperation, FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, array $input): array {

		$typed = self::getTypedKeys($input);
		$missing = self::getMissing($cOperation, $typed);

		$cOperationOpening = new \Collection();

		// La TVA prend son sens avant que `$fw` ne veille : readBookCorrections() relit ce sens, et chacun de ses refus
		// se compterait deux fois.
		self::applyBookVat($cOperation, $input);

		// Tant qu'une valeur manque, les refus ne sont rendus à personne : la lecture précède la veille.
		if($missing > 0) {
			$corrections = self::readBookCorrections($eFinancialYearPrevious, $eFinancialYear, $input);
			$fw = new \FailWatch();
		} else {

			$fw = new \FailWatch();
			$corrections = self::readBookCorrections($eFinancialYearPrevious, $eFinancialYear, $input);

			// Pas de refus levé : l'écran se recompte même sur une saisie refusée, et c'est la vue qui en montre les
			// refus.
			try {
				$fw->validate();
				$cOperationOpening = self::applyBookCorrections($cOperation, $eFinancialYearPrevious, $eFinancialYear, $corrections, '')
					->find(fn(\journal\Operation $eOperation) => $eOperation['isOpening']);
			} catch(\FailAction) {
				// Les refus restent dans `$fw`, et le compte de l'exploitant reste inconnu.
			}

		}

		$isOwnerKnown = $cOperationOpening->notEmpty();

		$cOperationRow = $cOperation->find(fn(\journal\Operation $eOperation) => $eOperation['entryRule'] !== self::RULE_OWNER);

		foreach($cOperationRow as $eOperation) {
			$eOperation['entryWritten'] = self::getBookWritten($eOperation, $input, $corrections, $eFinancialYearPrevious, $eFinancialYear);
		}

		if($isOwnerKnown) {

			foreach($cOperationOpening->find(fn(\journal\Operation $eOperation) => $eOperation['entryRule'] === self::RULE_OWNER) as $eOperation) {
				$eOperation['entryWritten'] = self::getWritten([$eOperation]);
				$cOperationRow->append($eOperation);
			}

		} else {

			foreach($cOperation->find(fn(\journal\Operation $eOperation) => $eOperation['entryRule'] === self::RULE_OWNER) as $eOperation) {
				$eOperation['entryWritten'] = NULL;
				$cOperationRow->append($eOperation);
			}

		}

		$stockNew = array_key_exists(self::KEY_STOCK_NEW, $corrections) ? $corrections[self::KEY_STOCK_NEW]['amount'] : NULL;

		$groups = self::getBookGroups($cOperationRow, $stockNew);

		return [
			'missing' => $missing,
			'isJudged' => ($missing === 0),
			'fw' => $fw,
			'rules' => self::getMissingRules($cOperation, $typed),
			'isOwnerKnown' => $isOwnerKnown,
			'groups' => $groups,
			'totals' => $isOwnerKnown ? self::getBookTotals($groups) : NULL,
			'summary' => $isOwnerKnown ? OpeningLib::summarizeOpening($cOperationOpening, new \Collection()) : NULL,
			'overdrafts' => self::getBookOverdrafts($cOperation, $corrections),
		];

	}

	/**
	 * Les comptes bancaires saisis à découvert, avec leur montant admis : l'écran le signale avant l'ouverture, sans
	 * la refuser, un découvert au premier jour existant.
	 */
	private static function getBookOverdrafts(\Collection $cOperation, array $corrections): array {

		$overdrafts = [];

		foreach($cOperation as $eOperation) {

			if($eOperation['eBankAccount']->empty()) {
				continue;
			}

			// Un solde refusé ou pas encore saisi n'a pas de correction.
			$correction = $corrections[$eOperation['entryKey']] ?? NULL;

			if(
				$correction !== NULL and
				$correction['type'] === \journal\Operation::CREDIT and
				$correction['amount'] > 0.0
			) {
				$overdrafts[] = [
					'eBankAccount' => $eOperation['eBankAccount'],
					'amount' => $correction['amount'],
				];
			}

		}

		return $overdrafts;

	}

	/**
	 * Ce que l'ouverture écrirait d'une ligne en à-nouveaux, au débit et au crédit : un bien repris et son 28x, une
	 * créance et sa dépréciation, la trésorerie et la TVA au montant et au sens retenus. NULL quand la valeur de la
	 * ligne manque ou serait refusée : une valeur saisie sans correction a été refusée, et une ligne qui attend sa
	 * saisie, un bien repris ou la TVA n'ont rien à écrire sans elle.
	 */
	private static function getBookWritten(\journal\Operation $eOperation, array $input, array $corrections, FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear): ?array {

		$key = $eOperation['entryKey'];
		$correction = ($key === NULL) ? NULL : ($corrections[$key] ?? NULL);

		$isUnknown = (
			$key !== NULL and
			$correction === NULL and
			(
				self::isPosted($input, $key) or
				$eOperation['entryRequired'] or
				in_array($eOperation['entryRule'], [self::RULE_ASSET, self::RULE_VAT], TRUE)
			)
		);

		if($isUnknown) {
			return NULL;
		}

		$operations = array_filter(
			self::applyBookRow($eOperation, $correction, $eFinancialYearPrevious, $eFinancialYear, ''),
			fn(\journal\Operation $eOperationNew) => $eOperationNew['isOpening']
		);

		return self::getWritten($operations);

	}

	private static function getWritten(array $operations): array {

		$written = ['debit' => 0.0, 'credit' => 0.0];

		foreach($operations as $eOperation) {

			$type = match($eOperation['type']) {
				\journal\Operation::DEBIT => 'debit',
				\journal\Operation::CREDIT => 'credit',
			};

			$written[$type] += $eOperation['amount'];

		}

		return [
			'debit' => round($written['debit'], 2),
			'credit' => round($written['credit'], 2),
		];

	}

	/**
	 * Les totaux de l'écran, somme des têtes de ses rubriques et donc de chacune de ses cases.
	 */
	private static function getBookTotals(array $groups): array {

		$debit = 0.0;
		$credit = 0.0;

		foreach($groups as $group) {
			$debit += $group['debit'];
			$credit += $group['credit'];
		}

		return [
			'debit' => round($debit, 2),
			'credit' => round($credit, 2),
		];

	}

	/**
	 * La TVA de l'année du livre dans le sens choisi, son compte suivant ce sens (getVatClass()) : elle se range
	 * avec les créances au débit, avec les dettes au crédit (getBookGroups()). Le sens coché devient celui de
	 * l'écran (`entryType`).
	 */
	private static function applyBookVat(\Collection $cOperation, array $input): void {

		// find() rendrait des copies : la ligne se change sur place.
		foreach($cOperation as $eOperation) {

			if($eOperation['entryRule'] !== self::RULE_VAT or $eOperation['entryKey'] === NULL) {
				continue;
			}

			// Sans sens coché, la ligne n'a rien à prendre, et le refus d'un montant saisi sans sens se lit sous la veille
			// (buildBookAmount()) : construit ici, il se consignerait à chaque rendu.
			if(($input['type'][$eOperation['entryKey']] ?? NULL) === NULL) {
				continue;
			}

			// Le sens se construit seul : la ligne se range dans le sens coché, même quand son montant est refusé.
			$eOperationRetained = self::buildRetained($input, $eOperation['entryKey'], ['type'], hasSense: TRUE);

			if($eOperationRetained->notEmpty()) {
				$eOperation['type'] = $eOperationRetained['type'];
				$eOperation['entryType'] = $eOperationRetained['type'];
				$eOperation['accountLabel'] = \account\AccountLabelLib::pad(self::getVatClass($eOperationRetained['type']));
			}

		}

	}

	/**
	 * Les valeurs qu'une ligne attend encore avant d'ouvrir : le solde d'un compte bancaire, la durée d'un bien
	 * repris. L'écran les compte à son rendu, sans les saisies qu'il n'a pas encore reçues.
	 */
	public static function getMissing(\Collection $cOperation, array $corrections): int {

		return $cOperation
			->find(fn(\journal\Operation $eOperation) => ($eOperation['entryRequired'] and array_key_exists($eOperation['entryKey'], $corrections) === FALSE))
			->count();

	}

	/**
	 * Les rubriques des valeurs qui manquent encore, pour que l'écran dise lesquelles saisir.
	 */
	public static function getMissingRules(\Collection $cOperation, array $corrections = []): array {

		$rules = [];

		foreach($cOperation as $eOperation) {
			if($eOperation['entryRequired'] and array_key_exists($eOperation['entryKey'], $corrections) === FALSE) {
				$rules[$eOperation['entryRule']] = TRUE;
			}
		}

		return array_keys($rules);

	}

	/**
	 * Les rubriques de l'écran qui suit un livre, dans l'ordre du bilan, chacune avec la somme de ce que ses lignes
	 * écrivent (getBookScreen()). La TVA de l'année du livre se range dans son sens, avec les créances au débit et
	 * avec les dettes au crédit, et les stocks portent la ligne d'ajout, même vides.
	 */
	public static function getBookGroups(\Collection $cOperation, ?float $stockNew): array {

		$groups = [];

		foreach([self::RULE_ASSET, self::RULE_STOCK, self::RULE_RECEIVABLE, self::RULE_DEBT, self::RULE_TREASURY, self::RULE_OTHER, self::RULE_OWNER] as $group) {

			$cOperationGroup = $cOperation->find(fn(\journal\Operation $eOperation) => self::getBookGroup($eOperation) === $group);

			$debit = 0.0;
			$credit = 0.0;

			foreach($cOperationGroup as $eOperation) {
				if($eOperation['entryWritten'] !== NULL) {
					$debit += $eOperation['entryWritten']['debit'];
					$credit += $eOperation['entryWritten']['credit'];
				}
			}

			if($group === self::RULE_STOCK and $stockNew !== NULL) {
				$debit += $stockNew;
			}

			$groups[$group] = [
				'cOperation' => $cOperationGroup,
				'debit' => round($debit, 2),
				'credit' => round($credit, 2),
				'isOpen' => TRUE,
			];

		}

		$groups[self::RULE_STOCK]['stockNew'] = $stockNew;

		return $groups;

	}

	private static function getBookGroup(\journal\Operation $eOperation): string {

		if($eOperation['entryRule'] === self::RULE_VAT) {
			return match($eOperation['type']) {
				\journal\Operation::DEBIT => self::RULE_RECEIVABLE,
				\journal\Operation::CREDIT => self::RULE_DEBT,
			};
		}

		return $eOperation['entryRule'];

	}

	/**
	 * Les valeurs postées avec l'ouverture qui suit un livre, par clé de ligne : `amount`, `type` (le sens d'un
	 * compte bancaire et de la TVA), `duration` (la durée d'un bien, getAssetOperation()) et `account` (le compte du stock
	 * ajouté). Une ligne requise reçoit toujours sa correction, même égale à la proposition, pour que l'ouverture
	 * sache qu'elle a été saisie (getMissing()).
	 */
	private static function buildBookCorrections(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, array $input): array {

		$fw = new \FailWatch();

		$corrections = self::readBookCorrections($eFinancialYearPrevious, $eFinancialYear, $input);

		$fw->validate();

		return $corrections;

	}

	/**
	 * Les corrections admises, sans juger les refus : une valeur refusée n'en a pas, et son refus est consigné
	 * pour qui veille (buildBookCorrections(), getBookScreen()).
	 */
	private static function readBookCorrections(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, array $input): array {

		$posted = [];

		foreach(['amount', 'type', 'duration', 'account'] as $field) {

			$posted[$field] = $input[$field] ?? [];

			if(is_array($posted[$field]) === FALSE) {
				throw new \NotExpectedAction('Entry balance '.$field.' must be an array');
			}

		}

		$operationsByKey = [];

		foreach(self::getProposal($eFinancialYearPrevious, $eFinancialYear) as $eOperation) {
			if($eOperation['entryKey'] !== NULL) {
				$operationsByKey[$eOperation['entryKey']] = $eOperation;
			}
		}

		$keys = array_merge(array_keys($operationsByKey), [self::KEY_STOCK_NEW]);

		foreach($posted as $values) {
			foreach(array_keys($values) as $key) {
				if(in_array((string)$key, $keys, TRUE) === FALSE) {
					throw new \NotExpectedAction('Entry balance key '.$key.' is not correctable');
				}
			}
		}

		$corrections = [];
		$isFirstReal = self::isFirstReal($eFinancialYearPrevious, $eFinancialYear);

		foreach($operationsByKey as $key => $eOperation) {

			$correction = match($eOperation['entryRule']) {
				self::RULE_ASSET => self::buildBookAsset($eOperation, $eFinancialYear, $input, $isFirstReal),
				self::RULE_RECEIVABLE => self::buildBookReceivable($eOperation, $input),
				self::RULE_TREASURY, self::RULE_VAT => self::buildBookAmount($eOperation, $input),
			};

			if($correction !== NULL) {
				$corrections[$key] = $correction;
			}

		}

		$correction = self::buildBookStock($eFinancialYear, $input, $posted);

		if($correction !== NULL) {
			$corrections[self::KEY_STOCK_NEW] = $correction;
		}

		return $corrections;

	}

	/**
	 * La durée saisie d'un bien, en mois entiers : la durée restante au passage au réel, la durée d'usage au
	 * micro-BA (getAssetOperation()). Au moins un mois, et pas plus que la durée totale qu'une fiche admet
	 * (\asset\AssetSetting::AMORTIZATION_DURATION_MAX), écoulée comprise au réel : c'est la durée que la reprise
	 * écrit sur la fiche (resumeBookAssets()). Aucune autre borne au micro-BA, où une durée d'usage plus courte que
	 * l'écoulé donne une valeur nulle (getAssetReputedValue()). Aucune propriété ne porte la durée restante, ni
	 * l'écriture ni la fiche, dont la durée est la durée totale : la valeur se lit donc ici, à côté du `build()`
	 * des montants.
	 */
	public static function buildDuration(\journal\Operation $eOperation, array $input, bool $isFirstReal): ?int {

		$wrapper = 'duration['.$eOperation['entryKey'].']';
		$duration = filter_var($input['duration'][$eOperation['entryKey']] ?? '', FILTER_VALIDATE_INT);

		if($duration === FALSE or $duration < 1) {
			\Fail::log('financialYear\\EntryBalance::duration.missing', wrapper: $wrapper);
			return NULL;
		}

		if(self::getAssetMonths($eOperation, $duration, $isFirstReal) > \asset\AssetSetting::AMORTIZATION_DURATION_MAX) {
			\Fail::log('financialYear\\EntryBalance::duration.tooLong', wrapper: $wrapper);
			return NULL;
		}

		return $duration;

	}

	/**
	 * La durée totale que la reprise écrit sur la fiche : l'écoulé plus le restant au passage au réel, la durée
	 * d'usage au micro-BA.
	 */
	private static function getAssetMonths(\journal\Operation $eOperation, int $duration, bool $isFirstReal): int {

		if($isFirstReal) {
			return $eOperation['entryElapsed'] + $duration;
		} else {
			return $duration;
		}

	}

	/**
	 * Un bien repris : sa durée (getAssetOperation()), et sa valeur retenue, la proposée quand rien n'est saisi. Au passage au
	 * réel, une valeur sous la proposée est la valeur de réalisation, que le texte retient quand elle est plus basse
	 * (article 38 sexdecies L de l'annexe III au CGI) ; au-dessus, elle ne se retient pas. Resté au micro-BA, le bien
	 * garde la valeur que l'amortissement linéaire lui laisse (article 64 bis du CGI), qu'aucune saisie ne change
	 * (décidé le 2026-11-14). Le cumul repris (valeur d'origine moins valeur retenue) ne dépasse pas la base
	 * amortissable de la fiche, que son contrôle refuserait dans la transaction de l'ouverture : au réel, une valeur
	 * sous la résiduelle se refuse sur son champ ; au micro-BA, qui n'a pas de champ, la reprise ramène la
	 * résiduelle à la valeur retenue (\asset\AssetLib::updateEntryBalance()).
	 */
	private static function buildBookAsset(\journal\Operation $eOperation, FinancialYear $eFinancialYear, array $input, bool $isFirstReal): ?array {

		if($eOperation['entryDurationFromAsset']) {
			$duration = $eOperation['entryDuration'];
		} else {
			$duration = self::buildDuration($eOperation, $input, $isFirstReal);
		}

		if($duration === NULL) {
			return NULL;
		}

		$key = $eOperation['entryKey'];
		$proposed = self::getAssetProposed($eOperation['eAsset'], $eFinancialYear, $duration, $isFirstReal);
		$retained = $proposed;

		if(self::isPosted($input, $key)) {

			$eOperationRetained = self::buildRetained($input, $key, ['amount'], hasSense: FALSE);

			if($eOperationRetained->empty()) {
				return NULL;
			}

			$retained = round($eOperationRetained['amount'], 2);

			if($isFirstReal === FALSE and $retained !== $proposed) {
				\Fail::log('financialYear\\EntryBalance::amount.assetLinear', wrapper: 'amount['.$key.']');
				return NULL;
			}

			if($retained > $proposed) {
				\Fail::log('financialYear\\EntryBalance::amount.assetAbove', wrapper: 'amount['.$key.']');
				return NULL;
			}

		}

		if($isFirstReal and $retained < $eOperation['eAsset']['residualValue']) {
			\Fail::log('financialYear\\EntryBalance::amount.belowResidual', wrapper: 'amount['.$key.']');
			return NULL;
		}

		return [
			'amount' => $retained,
			'type' => \journal\Operation::DEBIT,
			'account' => NULL,
			'duration' => $duration,
			'months' => self::getAssetMonths($eOperation, $duration, $isFirstReal),
			'proposed' => $proposed,
		];

	}

	/**
	 * Une créance ne vaut jamais plus que ce que le client doit : la dépréciation ne monte pas.
	 */
	private static function buildBookReceivable(\journal\Operation $eOperation, array $input): ?array {

		$key = $eOperation['entryKey'];

		if(self::isPosted($input, $key) === FALSE) {
			return NULL;
		}

		$eOperationRetained = self::buildRetained($input, $key, ['amount'], hasSense: FALSE);

		if($eOperationRetained->empty()) {
			return NULL;
		}

		$amount = round($eOperationRetained['amount'], 2);

		if($amount > $eOperation['entryProposed']) {
			\Fail::log('financialYear\\EntryBalance::amount.receivableAbove', wrapper: 'amount['.$key.']');
			return NULL;
		}

		return [
			'amount' => $amount,
			'type' => $eOperation['type'],
			'account' => NULL,
			'duration' => NULL,
		];

	}

	/**
	 * Un compte bancaire, un cahier de caisse ou la TVA de l'année du livre. Le compte bancaire et la TVA portent
	 * leur sens, un découvert ou un crédit s'écrivant sans montant négatif. Un compte bancaire se saisit toujours ;
	 * un cahier non saisi garde son solde ; une TVA vidée ne s'écrit pas.
	 */
	private static function buildBookAmount(\journal\Operation $eOperation, array $input): ?array {

		$key = $eOperation['entryKey'];
		$isTypePosted = $eOperation['eRegister']->empty();

		if(self::isPosted($input, $key) === FALSE) {

			if($eOperation['entryRequired']) {
				\Fail::log('financialYear\\EntryBalance::amount.bankMissing', wrapper: 'amount['.$key.']');
				return NULL;
			}

			if($eOperation['entryRule'] === self::RULE_VAT) {
				return [
					'amount' => 0.0,
					'type' => $eOperation['type'],
					'account' => NULL,
					'duration' => NULL,
				];
			}

			return NULL;

		}

		// Seule la TVA s'envoie sans sens coché (getBookProposal()). Son montant saisi sans sens se refuse sous le choix,
		// comme un solde bancaire non saisi : le schéma de l'écriture le refuserait sans message. Un zéro n'écrit rien
		// et n'appelle pas de sens, comme une ligne laissée vide ; un montant que l'écriture refuse l'est par son message.
		if($eOperation['entryRule'] === self::RULE_VAT and ($input['type'][$key] ?? NULL) === NULL) {

			$eOperationRetained = self::buildRetained($input, $key, ['amount'], hasSense: TRUE);

			if($eOperationRetained->empty()) {
				return NULL;
			}

			if(round($eOperationRetained['amount'], 2) === 0.0) {
				return [
					'amount' => 0.0,
					'type' => $eOperation['type'],
					'account' => NULL,
					'duration' => NULL,
				];
			}

			\Fail::log('financialYear\\EntryBalance::type.empty', wrapper: 'type['.$key.']');
			return NULL;

		}

		$eOperationRetained = self::buildRetained($input, $key, $isTypePosted ? ['amount', 'type'] : ['amount'], hasSense: TRUE);

		if($eOperationRetained->empty()) {
			return NULL;
		}

		return [
			'amount' => round($eOperationRetained['amount'], 2),
			'type' => $isTypePosted ? $eOperationRetained['type'] : $eOperation['type'],
			'account' => NULL,
			'duration' => NULL,
		];

	}

	/**
	 * Le stock de la ligne d'ajout : un compte de la classe 3 du plan de l'exercice, hors dépréciations, et sa
	 * valeur. Le compte se lit dans le plan, jamais depuis la chaîne postée.
	 */
	private static function buildBookStock(FinancialYear $eFinancialYear, array $input, array $posted): ?array {

		$class = $posted['account'][self::KEY_STOCK_NEW] ?? '';
		$isAmountPosted = self::isPosted($input, self::KEY_STOCK_NEW);

		if($class === '' and $isAmountPosted === FALSE) {
			return NULL;
		}

		$cAccount = \account\AccountLib::deferred(\structure\Structure::getConnected(), $eFinancialYear);

		if(
			is_string($class) === FALSE or
			$cAccount->offsetExists($class) === FALSE or
			\account\AccountLabelLib::isFromClass($class, (string)\account\AccountSetting::STOCK_GENERAL_CLASS) === FALSE or
			\account\AccountLabelLib::isFromClass($class, (string)\account\AccountSetting::STOCK_DEPRECIATION_CLASS)
		) {
			\Fail::log('financialYear\\EntryBalance::account.stock', wrapper: 'account['.self::KEY_STOCK_NEW.']');
			return NULL;
		}

		if($isAmountPosted === FALSE) {
			return NULL;
		}

		$eOperationRetained = self::buildRetained($input, self::KEY_STOCK_NEW, ['amount'], hasSense: FALSE);

		if($eOperationRetained->empty()) {
			return NULL;
		}

		return [
			'amount' => round($eOperationRetained['amount'], 2),
			'type' => \journal\Operation::DEBIT,
			'account' => $cAccount[$class]['class'],
			'duration' => NULL,
		];

	}

	/**
	 * Un champ vide n'est pas une valeur : il se lit avant `build()`, qui refuserait la chaîne vide.
	 */
	private static function isPosted(array $input, string $key): bool {

		return (($input['amount'][$key] ?? '') !== '');

	}

	/**
	 * Le montant, et le sens quand il est posté, construits comme une écriture : vide quand `build()` refuse. Une
	 * ligne sans choix de sens (`$hasSense` à FALSE) refuse un montant négatif par son propre message : celui de
	 * l'écriture renvoie au choix du débit ou du crédit, qu'elle n'a pas.
	 */
	private static function buildRetained(array $input, string $key, array $properties, bool $hasSense): \journal\Operation {

		$l = new \PropertyList();

		// Cette déclaration remplace toute celle de l'écriture (PropertyList::adoptDeclared()) : son étape `empty`
		// se redit donc ici, seule `negative` change de message.
		if($hasSense === FALSE) {

			$l->property('amount')
				->addAfterCheck('empty', fn(?float $amount): bool => $amount !== NULL)
				->addAfterCheck('negative', function(float $amount, \PropertyList $l, string $wrapper): bool {

					if($amount < 0.0) {
						throw new \FailException('financialYear\\EntryBalance::amount.negative', wrapper: $wrapper);
					}

					return TRUE;

				});

		}

		$eOperationRetained = new \journal\Operation();
		$eOperationRetained->buildIndex($properties, $input, $key, $l);

		foreach($properties as $property) {
			if($l->isBuilt($property) === FALSE) {
				return new \journal\Operation();
			}
		}

		return $eOperationRetained;

	}

	/**
	 * Les à-nouveaux qui suivent un livre, recomposés avec les valeurs saisies : un bien repris et son 28x, une
	 * créance et sa dépréciation, la trésorerie et la TVA au montant et au sens retenus, le stock ajouté. Le compte
	 * de l'exploitant se recalcule sur ce qui en sort, si bien qu'il prend l'écart de chaque saisie dans son sens.
	 */
	private static function applyBookCorrections(\Collection $cOperation, FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, array $corrections, string $hash): \Collection {

		$cOperationNew = new \Collection();

		foreach($cOperation as $eOperation) {

			$correction = ($eOperation['entryKey'] === NULL) ? NULL : ($corrections[$eOperation['entryKey']] ?? NULL);

			foreach(self::applyBookRow($eOperation, $correction, $eFinancialYearPrevious, $eFinancialYear, $hash) as $eOperationNew) {
				// Une ligne à zéro n'entre pas au journal.
				if($eOperationNew['amount'] > 0.0) {
					$cOperationNew->append($eOperationNew);
				}
			}

		}

		if(array_key_exists(self::KEY_STOCK_NEW, $corrections)) {
			$cOperationNew->append(self::getBookOperation(self::RULE_STOCK, $corrections[self::KEY_STOCK_NEW]['account'], \journal\Operation::DEBIT, $corrections[self::KEY_STOCK_NEW]['amount'], $eFinancialYearPrevious, $eFinancialYear, [
				'hash' => $hash,
			]));
		}

		$eOperationOwner = self::getOwnerOperation($cOperationNew, $eFinancialYearPrevious, $eFinancialYear, $hash);

		if($eOperationOwner['amount'] > 0.0) {
			$cOperationNew->append($eOperationOwner);
		}

		return $cOperationNew;

	}

	/**
	 * Ce qu'une ligne de la proposition devient avec sa correction, le compte de l'exploitant excepté, qui se
	 * recalcule sur l'ensemble (getOwnerOperation()).
	 */
	private static function applyBookRow(\journal\Operation $eOperation, ?array $correction, FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, string $hash): array {

		return match($eOperation['entryRule']) {
			self::RULE_ASSET => self::applyBookAsset($eOperation, $correction, $eFinancialYearPrevious, $eFinancialYear, $hash),
			self::RULE_RECEIVABLE => self::applyBookReceivable($eOperation, $correction, $eFinancialYearPrevious, $eFinancialYear, $hash),
			self::RULE_TREASURY, self::RULE_VAT => self::applyBookAmount($eOperation, $correction, $eFinancialYearPrevious, $eFinancialYear, $hash),
			self::RULE_STOCK, self::RULE_DEBT, self::RULE_OTHER => [$eOperation],
			self::RULE_OWNER => [],
		};

	}

	/**
	 * Un bien repris garde sa valeur d'origine au 2x, l'écart avec la valeur retenue allant au 28x.
	 */
	private static function applyBookAsset(\journal\Operation $eOperation, ?array $correction, FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, string $hash): array {

		if($eOperation['entryKey'] === NULL) {
			return [$eOperation];
		}

		$amortization = round($eOperation['amount'] - $correction['amount'], 2);

		return [
			$eOperation,
			self::getAmortizationOperation($eOperation['eAsset'], $amortization, $eFinancialYearPrevious, $eFinancialYear, $hash),
		];

	}

	/**
	 * Comme après une compta complète (applyCorrections()) : le 411 au nominal, l'écart hors taxes au 491, repris
	 * au 781 le même jour, la créance étant contre-passée.
	 */
	private static function applyBookReceivable(\journal\Operation $eOperation, ?array $correction, FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, string $hash): array {

		if($correction === NULL) {
			return [$eOperation];
		}

		$depreciation = round(($eOperation['entryProposed'] - $correction['amount']) * $eOperation['entryHtRatio'], 2);

		if($depreciation === 0.0) {
			return [$eOperation];
		}

		$operations = [
			self::getCorrectionOperation(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEPRECIATION_CLASS, \journal\Operation::CREDIT, $depreciation, $eOperation['thirdParty'], $eFinancialYearPrevious, $eFinancialYear, $hash, isOpening: TRUE),
			self::getCorrectionOperation(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEPRECIATION_CLASS, \journal\Operation::DEBIT, $depreciation, $eOperation['thirdParty'], $eFinancialYearPrevious, $eFinancialYear, $hash, isOpening: FALSE),
			self::getCorrectionOperation((string)\account\AccountSetting::PRODUCT_AMORTIZATION_OPERATING_ACCOUNT_CLASS, \journal\Operation::CREDIT, $depreciation, $eOperation['thirdParty'], $eFinancialYearPrevious, $eFinancialYear, $hash, isOpening: FALSE),
		];

		// La dépréciation suit sa créance, à l'écran comme dans le compte de l'exploitant (getBookScreen()).
		foreach($operations as $eOperationCorrection) {
			$eOperationCorrection['entryRule'] = self::RULE_RECEIVABLE;
		}

		return [$eOperation, ...$operations];

	}

	private static function applyBookAmount(\journal\Operation $eOperation, ?array $correction, FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, string $hash): array {

		if($correction === NULL) {
			return [$eOperation];
		}

		$accountLabel = ($eOperation['entryRule'] === self::RULE_VAT) ? self::getVatClass($correction['type']) : $eOperation['accountLabel'];

		return [
			self::getBookOperation($eOperation['entryRule'], $accountLabel, $correction['type'], $correction['amount'], $eFinancialYearPrevious, $eFinancialYear, [
				'hash' => $hash,
			]),
		];

	}

	/**
	 * La contre-passation au premier jour des pièces du bilan d'entrée qui suit un livre, hors à-nouveaux : leur
	 * règlement entrera au produit ou à la charge, la TVA au 44571 ou au 4456x, comme celui d'une pièce dont le
	 * livre n'a rien écrit. Le produit et la charge s'y écrivent comme une pièce dont la TVA attend son règlement
	 * (règle standard, TVA au 44588 ou au 44589) : la déclaration n'en retire pas la base
	 * (\vat\VatLib::getTurnoverOperations()), que le règlement y fera entrer. Sans TVA, aucune déclaration ne
	 * les lit.
	 *
	 * Le hash est celui des à-nouveaux au passage au réel, où la créance s'ajoute au bénéfice (article 72 E bis du
	 * CGI). Resté au micro-BA, la contre-passation prend celui d'une extourne, que le livre des recettes ne lit pas
	 * (\journal\IncomeBookLib::getSections()) : il ne compte que l'encaissement, recette de son année
	 * (BOI-BA-BASE-15-10 § 80), qu'elle annulerait sinon.
	 */
	public static function getBookReversals(\Collection $cOperation, FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, string $hash): \Collection {

		$cOperationReversal = new \Collection();
		$hasVat = FinancialYearLib::getHasVatByFinancialYear(\structure\Structure::getConnected(), $eFinancialYearPrevious);

		foreach($cOperation as $eOperation) {

			$candidate = $eOperation['entryCandidate'];

			if($candidate === NULL) {
				continue;
			}

			[$vatClass, $goodsType] = match($candidate['family']) {
				ClosingAccrualLib::FAMILY_CUSTOMER => [\account\AccountSetting::VAT_SELL_PENDING_CLASS, \journal\Operation::DEBIT],
				ClosingAccrualLib::FAMILY_SUPPLIER => [\account\AccountSetting::VAT_BUY_PENDING_CLASS, \journal\Operation::CREDIT],
			};

			$properties = [
				'thirdParty' => $eOperation['thirdParty'],
				'document' => $eOperation['document'],
				'documentDate' => $eOperation['documentDate'],
				'hash' => $hash,
				'isOpening' => FALSE,
			];

			$lines = [];

			foreach($candidate['accounts'] as $accountLabel => $amounts) {

				$amountExcludingVat = round($amounts['amountExcludingVat'], 2);

				$lines[] = self::getBookOperation(self::RULE_OTHER, (string)$accountLabel, ($amountExcludingVat < 0) ? self::getOppositeType($goodsType) : $goodsType, abs($amountExcludingVat), $eFinancialYearPrevious, $eFinancialYear, $properties + ($hasVat ? [
					'vatRule' => \journal\Operation::VAT_STD,
					'vatAccountNumber' => $vatClass,
					'vatRate' => ($amountExcludingVat === 0.0) ? 0.0 : round(abs($amounts['vat'] / $amountExcludingVat) * 100, 2),
				] : []));

			}

			$vat = round($candidate['vat'], 2);

			$lines[] = self::getBookOperation(self::RULE_OTHER, $vatClass, ($vat < 0) ? self::getOppositeType($goodsType) : $goodsType, abs($vat), $eFinancialYearPrevious, $eFinancialYear, ['thirdParty' => new \thirdParty\ThirdParty()] + $properties);

			$lines[] = self::getBookOperation(self::RULE_OTHER, $eOperation['accountLabel'], self::getOppositeType($eOperation['type']), $eOperation['amount'], $eFinancialYearPrevious, $eFinancialYear, $properties);

			foreach($lines as $eOperationReversal) {
				if($eOperationReversal['amount'] > 0.0) {
					$cOperationReversal->append($eOperationReversal);
				}
			}

		}

		return $cOperationReversal;

	}

	/**
	 * La reprise des biens au bilan d'entrée qui suit un livre, dans la transaction de l'ouverture : une fiche par
	 * bien repris, sur sa durée totale (getAssetMonths()), au cumul qui laisse la valeur retenue.
	 */
	public static function resumeBookAssets(\Collection $cOperation, FinancialYear $eFinancialYear, array $corrections): void {

		foreach($cOperation as $eOperation) {

			if($eOperation['entryRule'] !== self::RULE_ASSET or $eOperation['entryKey'] === NULL) {
				continue;
			}

			$correction = $corrections[$eOperation['entryKey']];

			\asset\AssetLib::updateEntryBalance($eOperation['eAsset'], $eFinancialYear, $correction['months'], $correction['amount'], $correction['amount'] < $correction['proposed']);

		}

	}

	/**
	 * Une ligne de correction, au premier jour, dans le groupe de l'ouverture. La reprise de la dépréciation
	 * n'est pas un à-nouveau : c'est un produit de l'exercice ouvert, comme les extournes qu'elle accompagne.
	 */
	private static function getCorrectionOperation(string $class, string $type, float $amount, \thirdParty\ThirdParty $eThirdParty, FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear, string $hash, bool $isOpening): \journal\Operation {

		$eAccount = \account\AccountLib::askByClass($class);
		$description = new FinancialYearUi()->getOpeningDescription($eFinancialYearPrevious);

		return new \journal\Operation([
			'accountNumber' => $eAccount['class'],
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'thirdParty' => $eThirdParty,
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => $eAccount['description'].' - '.$description,
			'amount' => $amount,
			'document' => $description,
			'documentDate' => $eFinancialYear['startDate'],
			'type' => $type,
			'financialYear' => $eFinancialYear,
			'hash' => $hash,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN),
			'isOpening' => $isOpening,
		]);

	}

}
?>
