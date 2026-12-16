<?php
namespace taxReturn;

/**
 * Ce que le passage du micro-BA au réel ajoute au résultat fiscal, ou en retire, sans qu'aucune écriture le porte.
 *
 * Les créances du bilan d'ouverture du premier exercice au réel s'ajoutent à son bénéfice « pour leur montant
 * hors taxes sous déduction d'un abattement de 87 % » (article 72 E bis du CGI) : elles n'ont pas été encaissées
 * sous le micro-BA (BOI-BA-REG-40-10-10 § 457), et leur règlement n'entre pas au résultat comptable (article 74
 * du CGI, \financialYear\EntryBalanceLib). La ligne va en FP. Le dispositif suit le passage au réel : un
 * entrepreneur individuel à l'impôt sur le revenu dont l'exercice commence un 1er janvier
 * (\financialYear\EntryBalanceLib::isFirstReal()).
 *
 * Les subventions d'équipement attribuées sous le micro-BA ne sont pas retenues pour le bénéfice réel
 * (BOI-BA-REG-40-10-10 § 460) : leurs reprises de l'exercice, comptées au 777 ou au 747, se déduisent en FR,
 * sur chaque exercice au réel tant qu'elles se reprennent. L'attribution est la date de la décision
 * (BOI-BIC-PDSTK-10-30-10-20 § 90), que la fiche de la subvention porte dans `acquisitionDate`.
 *
 * Dans l'autre sens, les créances du bilan du dernier exercice au réel se retirent des recettes de la première année au
 * micro-BA (article 64 bis du CGI, getFirstMicroReceivables()), ce qu'aucune déclaration ne porte en case à part.
 *
 * Le calcul est pur (computeReceivables(), computeFirstMicroReceivables()), la lecture des écritures est à part
 * (getReceivables(), getGrants(), getFirstMicroReceivables()).
 */
class TaxSystemChangeLib {

	/**
	 * La part des créances qui reste au bénéfice, après l'abattement de 87 % (article 72 E bis du CGI).
	 */
	const RECEIVABLES_RATE = 13;

	// La nature d'une créance à retirer de la première année au micro-BA (getFirstMicroReceivables())
	const RECEIVABLE_CLIENT = 'client';
	const RECEIVABLE_DOUBTFUL = 'doubtful';
	const RECEIVABLE_GRANT = 'grant';
	const RECEIVABLE_OTHER = 'other';

	/**
	 * Les créances du bilan d'ouverture de l'exercice, NULL hors du premier exercice au réel après le micro-BA.
	 *
	 * Chaque créance compte pour son montant hors taxes, au rapport de la pièce qui l'a fait naître dans l'exercice
	 * clos (\financialYear\EntryBalanceLib::getHtRatio()), et leurs dépréciations d'ouverture s'en retranchent
	 * telles quelles : un 491 est déjà hors taxes (BOI-BIC-PROV-40-20 § 230), que le bilan d'entrée l'écrive
	 * (\financialYear\EntryBalanceLib::applyCorrections()) ou que la clôture du micro-BA l'ait reporté.
	 *
	 * Une créance dont la pièce ne se relit pas compte TTC, ce qui ne sous-déclare jamais, et le signale
	 * (`isUnknown`) quand l'exercice clos était assujetti à la TVA : un à-nouveau d'un exercice plus ancien, dont
	 * l'ouverture a remplacé le hash, le 416, et un 4181 que les constatations de clôture ne composent pas en entier.
	 * Le signal vaut aussi quand les à-nouveaux du 411 écrits dans l'exercice ne valent plus ceux de la proposition
	 * rejouée sur l'exercice clos, qu'un délettrage aurait changée.
	 *
	 * Le 411 compte par client, pour son seul solde (groupReceivablesByClient()).
	 */
	public static function getReceivables(\financialYear\FinancialYear $eFinancialYear): ?array {

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		if(\financialYear\EntryBalanceLib::isFirstReal($eFinancialYearPrevious, $eFinancialYear) === FALSE) {
			return NULL;
		}

		$hasVat = \financialYear\FinancialYearLib::getHasVatByFinancialYear(\structure\Structure::getConnected(), $eFinancialYearPrevious);

		if($eFinancialYearPrevious->isCashReceipts()) {
			return self::getBookReceivables($eFinancialYear, $hasVat);
		}

		$cOperation = \financialYear\EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYear);

		$receivables = self::groupReceivablesByClient(self::readReceivables($eFinancialYearPrevious, $cOperation, $hasVat));
		$isUnknown = in_array(TRUE, array_column($receivables, 'isUnknown'), TRUE);

		$cOperationReceivable = $cOperation->find(fn(\journal\Operation $eOperation) => \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS));

		$opening = self::getOpening($eFinancialYear);

		// Le 411 rejoué sur l'exercice clos doit être celui que l'ouverture a écrit
		if(round(self::getSignedTotal($cOperationReceivable) - $opening['receivable'], 2) !== 0.0) {
			$isUnknown = TRUE;
		}

		return self::computeReceivables($receivables, $opening['depreciations'], $isUnknown);

	}

	/**
	 * Les créances que portent des à-nouveaux proposés sur l'exercice clos (\financialYear\EntryBalanceLib::getProposal()),
	 * chacune hors taxes : le 411 écriture par écriture, le 4181 et le 416 en un solde par compte. Le bilan d'entrée
	 * du réel (getReceivables()) et la première année au micro-BA (getFirstMicroReceivables()) les lisent ainsi.
	 */
	private static function readReceivables(\financialYear\FinancialYear $eFinancialYearPrevious, \Collection $cOperation, bool $hasVat): array {

		$cOperationReceivable = $cOperation->find(fn(\journal\Operation $eOperation) => \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS));
		$cOperationToGet = $cOperation->find(fn(\journal\Operation $eOperation) => \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS));
		$cOperationDoubtful = $cOperation->find(fn(\journal\Operation $eOperation) => \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DOUBTFUL_CLASS));

		$ratios = self::getRatios($eFinancialYearPrevious, $cOperationReceivable);

		$receivables = [];

		// Les créances au débit d'abord : un règlement partiel au crédit, dont la pièce ne porte aucune TVA, prend
		// le rapport des créances de son tiers
		$debits = ['ht' => [], 'amount' => []];

		foreach($cOperationReceivable as $eOperation) {

			if($eOperation['type'] !== \journal\Operation::DEBIT) {
				continue;
			}

			$ratio = $ratios['byId'][$eOperation['eOperationSource']['id']] ?? NULL;

			$receivable = self::getReceivable($eOperation, $ratio ?? 1.0, ($ratio === NULL and $hasVat));
			$receivables[] = $receivable;

			$thirdPartyId = $eOperation['thirdParty']->empty() ? 0 : $eOperation['thirdParty']['id'];

			$debits['ht'][$thirdPartyId] = ($debits['ht'][$thirdPartyId] ?? 0.0) + $receivable['ht'];
			$debits['amount'][$thirdPartyId] = ($debits['amount'][$thirdPartyId] ?? 0.0) + $receivable['amount'];

		}

		foreach($cOperationReceivable as $eOperation) {

			if($eOperation['type'] !== \journal\Operation::CREDIT) {
				continue;
			}

			$ratio = $ratios['byId'][$eOperation['eOperationSource']['id']] ?? NULL;
			$isReceivableUnknown = ($ratio === NULL and $hasVat);

			if($ratio === NULL or $ratio === 1.0) {

				$thirdPartyId = $eOperation['thirdParty']->empty() ? 0 : $eOperation['thirdParty']['id'];

				$ratio = self::getAverageRatio(
					($debits['amount'][$thirdPartyId] ?? 0.0) > 0 ? $debits['ht'][$thirdPartyId] : array_sum($debits['ht']),
					($debits['amount'][$thirdPartyId] ?? 0.0) > 0 ? $debits['amount'][$thirdPartyId] : array_sum($debits['amount'])
				);

			}

			$receivables[] = self::getReceivable($eOperation, $ratio, $isReceivableUnknown);

		}

		// Le 4181 se reporte en un solde par compte (\financialYear\OpeningLib::applyThirdPartyDetail()) : ses
		// constatations se relisent dans les journaux extournables de l'exercice clos, et ne comptent hors taxes
		// que si elles composent le solde entier
		$toGet = self::getSignedTotal($cOperationToGet);

		if(round($toGet, 2) !== 0.0) {

			$isToGetKnown = (round($ratios['toGet']['amount'] - $toGet, 2) === 0.0);

			$receivables[] = [
				'accountLabel' => \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS,
				'thirdParty' => NULL,
				'thirdPartyId' => NULL,
				'document' => NULL,
				'date' => NULL,
				'amount' => round($toGet, 2),
				'ht' => round($isToGetKnown ? $ratios['toGet']['ht'] : $toGet, 2),
				'isUnknown' => ($isToGetKnown === FALSE and $hasVat),
			];

		}

		// Un client douteux n'a plus sa pièce : son solde passe au 416 par une écriture qui ne porte pas de TVA
		$doubtful = self::getSignedTotal($cOperationDoubtful);

		if(round($doubtful, 2) !== 0.0) {

			$receivables[] = [
				'accountLabel' => \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DOUBTFUL_CLASS,
				'thirdParty' => NULL,
				'thirdPartyId' => NULL,
				'document' => NULL,
				'date' => NULL,
				'amount' => round($doubtful, 2),
				'ht' => round($doubtful, 2),
				'isUnknown' => $hasVat,
			];

		}

		return $receivables;

	}

	/**
	 * Le 411 en une ligne par client, pour son seul solde : un client débiteur entre, un client créditeur n'entre pas et
	 * ne réduit pas les autres, l'actif et le passif ne se compensant pas (PCG, art. 112-2, applicable au bénéfice réel
	 * agricole par l'article 72 du CGI et l'article 38 quater de l'annexe III au CGI). Le 411 sans client compte comme un seul
	 * compte, faute de tiers pour le découper (lecture déduite). Les articles 72 E bis et 64 bis, I, al. 4 du CGI visent
	 * tous deux les créances figurant au bilan, que la même règle lit ; le bilan d'ouverture du réel est le bilan de
	 * clôture qui le précède (PCG, art. 112-2).
	 *
	 * Les autres créances, 4181 et 416, passent telles quelles, devant les clients. Une ligne de client cumule les
	 * pièces et le signal (`isUnknown`) de ses écritures : celui d'un client écarté ne compte pas.
	 */
	private static function groupReceivablesByClient(array $receivables): array {

		$others = [];
		$clients = [];

		foreach($receivables as $receivable) {

			if(\account\AccountLabelLib::isFromClass($receivable['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS) === FALSE) {
				$others[] = $receivable;
				continue;
			}

			$key = $receivable['thirdPartyId'] ?? 0;

			$clients[$key] ??= [
				'accountLabel' => $receivable['accountLabel'],
				'thirdParty' => $receivable['thirdParty'],
				'thirdPartyId' => $receivable['thirdPartyId'],
				'documents' => [],
				'date' => NULL,
				'amount' => 0.0,
				'ht' => 0.0,
				'isUnknown' => FALSE,
			];

			$clients[$key]['amount'] += $receivable['amount'];
			$clients[$key]['ht'] += $receivable['ht'];
			$clients[$key]['isUnknown'] = ($clients[$key]['isUnknown'] or $receivable['isUnknown']);

			if($receivable['document'] !== NULL and $receivable['amount'] > 0) {
				$clients[$key]['documents'][] = $receivable['document'];
			}

		}

		foreach($clients as $client) {

			$amount = round($client['amount'], 2);

			if($amount <= 0.0) {
				continue;
			}

			$others[] = [
				'accountLabel' => $client['accountLabel'],
				'thirdParty' => $client['thirdParty'],
				'thirdPartyId' => $client['thirdPartyId'],
				'document' => implode(', ', array_unique($client['documents'])),
				'date' => NULL,
				'amount' => $amount,
				'ht' => round($client['ht'], 2),
				'isUnknown' => $client['isUnknown'],
			];

		}

		return $others;

	}

	/**
	 * Les créances du bilan d'entrée qui suit un livre, relues dans les écritures de l'ouverture : la proposition
	 * ne se rejoue pas, les pièces encore dues au dernier jour du livre se lisant à la date de la lecture.
	 * Chaque 411 d'ouverture compte pour la part hors taxes de sa pièce, que sa contre-passation porte au 7x
	 * sous la même lettre, avec le même tiers et le même numéro de pièce
	 * (\financialYear\EntryBalanceLib::getBookReversals()). La reprise d'une dépréciation au 781 n'en est pas.
	 * Le 411 compte ensuite par client (groupReceivablesByClient()).
	 */
	private static function getBookReceivables(\financialYear\FinancialYear $eFinancialYear, bool $hasVat): array {

		$cOperationReceivable = \journal\Operation::model()
			->select(['accountLabel', 'thirdParty' => ['name'], 'document', 'documentDate', 'type', 'amount', 'hash'])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(TRUE)
			->where(\journal\ThirdPartyBalanceLib::getClassesCondition([\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS]))
			->sort(['id' => SORT_ASC])
			->getCollection();

		$getKey = fn(\journal\Operation $eOperation) => ($eOperation['thirdParty']->empty() ? 0 : $eOperation['thirdParty']['id']).'-'.$eOperation['document'];
		$getSigned = fn(\journal\Operation $eOperation) => match($eOperation['type']) {
			\journal\Operation::DEBIT => $eOperation['amount'],
			\journal\Operation::CREDIT => -$eOperation['amount'],
		};

		$amounts = [];

		foreach($cOperationReceivable as $eOperation) {
			$amounts[$getKey($eOperation)] = ($amounts[$getKey($eOperation)] ?? 0.0) + $getSigned($eOperation);
		}

		$ht = [];
		$hashes = array_values(array_unique($cOperationReceivable->getColumn('hash')));

		if($hashes !== []) {

			$cOperationProduct = \journal\Operation::model()
				->select(['thirdParty', 'document', 'type', 'amount'])
				->whereFinancialYear($eFinancialYear)
				->whereIsOpening(FALSE)
				->whereHash('IN', $hashes)
				->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_ACCOUNT_CLASS.'%')
				->whereAccountLabel('NOT LIKE', \account\AccountSetting::PRODUCT_AMORTIZATION_OPERATING_ACCOUNT_CLASS.'%')
				->getCollection();

			foreach($cOperationProduct as $eOperation) {
				$ht[$getKey($eOperation)] = ($ht[$getKey($eOperation)] ?? 0.0) + $getSigned($eOperation);
			}

		}

		$receivables = [];

		foreach($cOperationReceivable as $eOperation) {

			$key = $getKey($eOperation);
			$isReceivableUnknown = (array_key_exists($key, $ht) === FALSE and $hasVat);

			$ratio = array_key_exists($key, $ht) ? self::getAverageRatio($ht[$key], $amounts[$key]) : 1.0;

			$receivables[] = self::getReceivable($eOperation, $ratio, $isReceivableUnknown);

		}

		$receivables = self::groupReceivablesByClient($receivables);

		return self::computeReceivables($receivables, self::getOpening($eFinancialYear)['depreciations'], in_array(TRUE, array_column($receivables, 'isUnknown'), TRUE));

	}

	/**
	 * La base et le montant de la ligne.
	 *
	 * @param array $receivables Les créances, chacune `amount` (TTC) et `ht`, en positif au débit
	 * @param array $depreciations Les dépréciations d'ouverture, chacune `amount`, en positif au crédit du 491
	 * @param bool $isUnknown Une créance au moins compte TTC faute de pièce lisible
	 *
	 * La base ne descend pas sous zéro : des dépréciations qui dépassent les créances ne font pas une déduction.
	 * Elle s'arrondit au centime avant l'abattement, et le montant à l'euro.
	 */
	public static function computeReceivables(array $receivables, array $depreciations, bool $isUnknown): array {

		$ht = round(array_sum(array_column($receivables, 'ht')), 2);
		$depreciation = round(array_sum(array_column($depreciations, 'amount')), 2);
		$base = round(max(0.0, $ht - $depreciation), 2);

		return [
			'receivables' => $receivables,
			'depreciations' => $depreciations,
			'ht' => $ht,
			'depreciation' => $depreciation,
			'base' => $base,
			'amount' => (int)round($base * self::RECEIVABLES_RATE / 100),
			'isUnknown' => $isUnknown,
		];

	}

	/**
	 * Le montant d'une ligne, NULL quand il n'y a rien à reporter : la case reste alors vide au lieu de valoir 0.
	 * Une ligne signalée reste même à 0, c'est elle qui dit qu'une part du calcul manque et qu'on peut le corriger.
	 */
	public static function getLineAmount(?array $calculation): ?int {

		if(
			$calculation === NULL or
			($calculation['amount'] === 0 and $calculation['isUnknown'] === FALSE)
		) {
			return NULL;
		}

		return $calculation['amount'];

	}

	/**
	 * Ce que l'origine d'une ligne dit du calcul, le calcul entier ne servant qu'à son détail : le résultat part dans
	 * la photo du dépôt (\taxReturn\DepositLib), qui ne garde ni le détail ni les tiers.
	 */
	public static function getOrigin(?array $calculation): array {

		// Une ligne saisie à la main reste à la liasse sans calcul (ResultLib::getLines()), par exemple quand la
		// structure a changé de catégorie depuis : elle n'a alors aucun détail où mener
		if($calculation === NULL) {
			return [
				'hasDetail' => FALSE,
				'isUnknown' => FALSE,
			];
		}

		return [
			'hasDetail' => TRUE,
			'isUnknown' => $calculation['isUnknown'],
		];

	}

	private static function getReceivable(\journal\Operation $eOperation, float $ratio, bool $isUnknown): array {

		$sign = match($eOperation['type']) {
			\journal\Operation::DEBIT => 1,
			\journal\Operation::CREDIT => -1,
		};

		return [
			'accountLabel' => $eOperation['accountLabel'],
			'thirdParty' => $eOperation['thirdParty']->empty() ? NULL : $eOperation['thirdParty']['name'],
			'thirdPartyId' => $eOperation['thirdParty']->empty() ? NULL : $eOperation['thirdParty']['id'],
			'document' => $eOperation['document'],
			'date' => $eOperation['documentDate'],
			'amount' => round($sign * $eOperation['amount'], 2),
			'ht' => round($sign * $eOperation['amount'] * $ratio, 2),
			'isUnknown' => $isUnknown,
		];

	}

	private static function getAverageRatio(float $ht, float $amount): float {

		if(round($amount, 2) === 0.0) {
			return 1.0;
		}

		return $ht / $amount;

	}

	private static function getSignedTotal(\Collection $cOperation): float {

		$total = 0.0;

		foreach($cOperation as $eOperation) {
			$total += match($eOperation['type']) {
				\journal\Operation::DEBIT => $eOperation['amount'],
				\journal\Operation::CREDIT => -$eOperation['amount'],
			};
		}

		return $total;

	}

	/**
	 * La part hors taxes de la pièce de chaque ligne du 411, par l'id de son écriture source dans l'exercice clos,
	 * et le 4181 de ses constatations de clôture, TTC et hors taxes.
	 *
	 * Une facture importée a sa pièce à elle, son hash, lue dans le sens de la ligne : le débit d'une créance, le
	 * crédit d'un avoir. Une constatation de clôture partage son hash avec toutes les autres, et sa pièce se découpe
	 * dans son journal extournable comme au bilan d'entrée (\financialYear\EntryBalanceLib::getHtRatiosByPiece()).
	 * Un à-nouveau d'un exercice plus ancien a pris le hash de l'ouverture, une écriture sans hash n'en a aucun :
	 * leur pièce ne se relit pas, et elles n'ont pas de rapport.
	 */
	private static function getRatios(\financialYear\FinancialYear $eFinancialYearPrevious, \Collection $cOperationReceivable): array {

		$types = [];

		foreach($cOperationReceivable as $eOperation) {
			$types[$eOperation['eOperationSource']['id']] = $eOperation['type'];
		}

		$journalCodesReversable = \journal\JournalCode::model()
			->whereIsReversable(TRUE)
			->getColumn('id');

		$cOperationSource = ($types === []) ? new \Collection() : \journal\Operation::model()
			->select(['id', 'hash', 'journalCode', 'isOpening'])
			->whereId('IN', array_keys($types))
			->whereFinancialYear($eFinancialYearPrevious)
			->getCollection();

		$hashesDocument = [];
		$hashesPiece = [];

		foreach($cOperationSource as $eOperationSource) {

			if(
				$eOperationSource['hash'] === NULL or
				$eOperationSource['hash'] === '' or
				$eOperationSource['isOpening']
			) {
				continue;
			}

			if(
				$eOperationSource['journalCode']->notEmpty() and
				in_array($eOperationSource['journalCode']['id'], $journalCodesReversable)
			) {
				$hashesPiece[] = $eOperationSource['hash'];
			} else {
				$hashesDocument[] = $eOperationSource['hash'];
			}

		}

		// Les constatations du 4181, que l'ouverture reporte sans leur écriture source
		if($journalCodesReversable !== []) {

			array_push($hashesPiece, ...\journal\Operation::model()
				->whereFinancialYear($eFinancialYearPrevious)
				->whereJournalCode('IN', $journalCodesReversable)
				->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS.'%')
				->getColumn('hash'));

		}

		$hashesPiece = array_values(array_unique(array_filter($hashesPiece)));
		$hashesDocument = array_values(array_unique($hashesDocument));

		$operationsByHash = [];

		if($hashesDocument !== []) {
			foreach(\journal\Operation::model()
				->select(['hash', 'accountLabel', 'type', 'amount'])
				->whereFinancialYear($eFinancialYearPrevious)
				->whereHash('IN', $hashesDocument)
				->getCollection() as $eOperation) {
				$operationsByHash[$eOperation['hash']][] = $eOperation;
			}
		}

		$ratiosByPiece = [];
		$toGet = ['amount' => 0.0, 'ht' => 0.0];

		if($hashesPiece !== [] and $journalCodesReversable !== []) {

			$ccOperationPiece = \journal\Operation::model()
				->select(['id', 'hash', 'accountLabel', 'journalCode', 'type', 'amount'])
				->whereFinancialYear($eFinancialYearPrevious)
				->whereJournalCode('IN', $journalCodesReversable)
				->whereHash('IN', $hashesPiece)
				->sort(['id' => SORT_ASC])
				->getCollection(NULL, NULL, ['journalCode', 'id']);

			$operationsToGet = [];

			foreach($ccOperationPiece as $cOperationPiece) {

				$ratiosByPiece += \financialYear\EntryBalanceLib::getHtRatiosByPiece($cOperationPiece);

				foreach($cOperationPiece as $eOperation) {
					if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS)) {
						$operationsToGet[] = $eOperation;
					}
				}

			}

			foreach($operationsToGet as $eOperation) {

				$sign = match($eOperation['type']) {
					\journal\Operation::DEBIT => 1,
					\journal\Operation::CREDIT => -1,
				};

				$toGet['amount'] += $sign * $eOperation['amount'];
				$toGet['ht'] += $sign * $eOperation['amount'] * $ratiosByPiece[$eOperation['id']];

			}

		}

		$byId = [];

		foreach($cOperationSource as $eOperationSource) {

			if(array_key_exists($eOperationSource['id'], $ratiosByPiece)) {
				$byId[$eOperationSource['id']] = $ratiosByPiece[$eOperationSource['id']];
			} else if(
				$eOperationSource['isOpening'] === FALSE and
				array_key_exists((string)$eOperationSource['hash'], $operationsByHash)
			) {
				$byId[$eOperationSource['id']] = \financialYear\EntryBalanceLib::getHtRatio($operationsByHash[$eOperationSource['hash']], $types[$eOperationSource['id']]);
			}

		}

		return [
			'byId' => $byId,
			'toGet' => $toGet,
		];

	}

	/**
	 * Ce que l'ouverture a écrit dans l'exercice : le 411 net, et les dépréciations du 491, une par ligne, en positif
	 * au crédit. La reprise d'une dépréciation corrigée au bilan d'entrée n'est pas un à-nouveau, et n'en est pas.
	 */
	private static function getOpening(\financialYear\FinancialYear $eFinancialYear): array {

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'thirdParty' => ['name'], 'document', 'type', 'amount'])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(TRUE)
			->where(\journal\ThirdPartyBalanceLib::getClassesCondition([\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEPRECIATION_CLASS]))
			->sort(['accountLabel' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$receivable = 0.0;
		$depreciations = [];

		foreach($cOperation as $eOperation) {

			if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS)) {
				$receivable += match($eOperation['type']) {
					\journal\Operation::DEBIT => $eOperation['amount'],
					\journal\Operation::CREDIT => -$eOperation['amount'],
				};
				continue;
			}

			$depreciations[] = [
				'accountLabel' => $eOperation['accountLabel'],
				'thirdParty' => $eOperation['thirdParty']->empty() ? NULL : $eOperation['thirdParty']['name'],
				'document' => $eOperation['document'],
				'amount' => round(match($eOperation['type']) {
					\journal\Operation::CREDIT => $eOperation['amount'],
					\journal\Operation::DEBIT => -$eOperation['amount'],
				}, 2),
			];

		}

		return [
			'receivable' => $receivable,
			'depreciations' => $depreciations,
		];

	}

	/**
	 * Les reprises de l'exercice des subventions d'équipement attribuées sous le micro-BA (BOI-BA-REG-40-10-10
	 * § 460), NULL hors d'un exercice au réel d'un entrepreneur individuel à l'impôt sur le revenu. Une subvention
	 * attribuée avant le premier exercice tenu dans Ouvretaferme l'a été au micro-BA quand ce premier exercice y est.
	 *
	 * Les reprises comptent celles du plan (\asset\AmortizationLib) et celles de la cession du bien financé
	 * (\asset\AllocationLib), toutes enregistrées en `Amortization` de l'exercice par la clôture.
	 */
	public static function getGrants(\financialYear\FinancialYear $eFinancialYear): ?array {

		if(
			in_array($eFinancialYear['taxSystem'], [\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::BA_REEL_NORMAL], TRUE) === FALSE or
			$eFinancialYear->isAccounting() === FALSE or
			$eFinancialYear->isCorporateTax() or
			$eFinancialYear->isIndividual() === FALSE
		) {
			return NULL;
		}

		if(\financialYear\FinancialYearLib::getAll()->find(fn(\financialYear\FinancialYear $e) => $e['taxSystem'] === \financialYear\FinancialYear::MICRO_BA)->empty()) {
			return self::computeGrants([]);
		}

		$cAmortization = \asset\Amortization::model()
			->select([
				'asset' => ['description', 'accountLabel', 'acquisitionDate', 'isGrant'],
				'amount',
			])
			->whereFinancialYear($eFinancialYear)
			->whereType(\asset\Amortization::ECONOMIC)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$grants = [];

		foreach($cAmortization as $eAmortization) {

			$eAsset = $eAmortization['asset'];

			if(
				$eAsset['isGrant'] === FALSE or
				$eAsset['acquisitionDate'] === NULL
			) {
				continue;
			}

			if(self::isMicroGrant($eAsset['acquisitionDate']) === FALSE) {
				continue;
			}

			$grants[$eAsset['id']] ??= [
				'asset' => $eAsset['id'],
				'accountLabel' => $eAsset['accountLabel'],
				'description' => $eAsset['description'],
				'date' => $eAsset['acquisitionDate'],
				'amount' => 0.0,
			];

			$grants[$eAsset['id']]['amount'] = round($grants[$eAsset['id']]['amount'] + $eAmortization['amount'], 2);

		}

		return self::computeGrants(array_values($grants));

	}

	/**
	 * @param array $grants Les subventions, chacune `amount`, la reprise de l'exercice
	 */
	public static function computeGrants(array $grants): array {

		$total = round(array_sum(array_column($grants, 'amount')), 2);

		return [
			'grants' => $grants,
			'total' => $total,
			'amount' => (int)round(max(0.0, $total)),
			'isUnknown' => FALSE,
		];

	}

	/**
	 * Une subvention attribuée sous le micro-BA, à la date de sa décision : dans un exercice au micro-BA, ou avant le
	 * premier exercice tenu dans Ouvretaferme quand ce premier exercice y est.
	 */
	private static function isMicroGrant(string $acquisitionDate): bool {

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();
		$eFinancialYearFirst = $cFinancialYear->last();

		return (
			($eFinancialYearFirst['taxSystem'] === \financialYear\FinancialYear::MICRO_BA and $acquisitionDate < $eFinancialYearFirst['startDate']) or
			$cFinancialYear->find(fn(\financialYear\FinancialYear $e) => (
				$e['taxSystem'] === \financialYear\FinancialYear::MICRO_BA and
				$e['startDate'] <= $acquisitionDate and
				$e['endDate'] >= $acquisitionDate
			))->notEmpty()
		);

	}

	/**
	 * Le dernier exercice au réel avant le micro-BA (CGI ann. III, art. 38 sexdecies OD) : un exercice au réel, en
	 * comptabilité complète, à l'impôt sur le revenu, d'un entrepreneur individuel, d'un GAEC ou d'une EARL, clos au
	 * 31 décembre, dont l'exercice suivant est au micro-BA. L'exercice décalé n'en est pas (décidé le 2026-11-13).
	 */
	public static function isLastReal(\financialYear\FinancialYear $eFinancialYear): bool {

		if(
			in_array($eFinancialYear['taxSystem'], [\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::BA_REEL_NORMAL], TRUE) === FALSE or
			$eFinancialYear->isAccounting() === FALSE or
			$eFinancialYear->isCorporateTax() or
			($eFinancialYear->isIndividual() or $eFinancialYear->isGaec() or $eFinancialYear->isEarl()) === FALSE or
			$eFinancialYear->isCivilYear() === FALSE
		) {
			return FALSE;
		}

		$eFinancialYearNext = \financialYear\FinancialYearLib::getNextFinancialYear($eFinancialYear);

		return (
			$eFinancialYearNext->notEmpty() and
			$eFinancialYearNext['taxSystem'] === \financialYear\FinancialYear::MICRO_BA
		);

	}

	/**
	 * La fraction des subventions d'équipement non encore rapportée aux bases de l'impôt, comprise dans les résultats
	 * du dernier exercice au réel (CGI ann. III, art. 38 sexdecies OD), NULL hors de cet exercice (isLastReal()). Rien
	 * ne l'écrit : la reprise comptable au 747 continue au micro-BA, la ligne de FP seule la fait entrer au résultat.
	 *
	 * Le texte ne vise que les subventions « soumises au régime de l'article 42 septies », que l'entreprise choisit sur
	 * option (CGI, art. 42 septies). Toute fiche de subvention du registre en compte 13 est présumée sous cette option,
	 * puisque la structure la reprend en comptabilité au rythme du bien (décidé le 2026-11-13) ; la ligne reste
	 * corrigeable, et son détail liste chaque fiche. Chaque fiche dit s'il reste à la rattacher à un bien (`toAllocate`) :
	 * l'option ne vise que les subventions d'« immobilisations déterminées », et le détail demande de rattacher celle
	 * qu'aucun bien ne cite, sans la retirer du montant, que la présomption fixe. Une fiche que le registre refuse de
	 * rattacher (Asset::acceptAllocate()) n'est pas marquée : le détail ne demande pas un geste que la fiche n'offre pas.
	 * Une subvention attribuée sous le micro-BA n'a jamais été soumise à l'option et n'en est pas (isMicroGrant()), pas
	 * plus qu'une subvention attribuée après l'exercice, qui n'existait pas à sa clôture. Une fiche sans date de décision
	 * en est, ce qui ne sous-déclare jamais.
	 *
	 * Le déjà rapporté est ce que la fiche a repris jusqu'à la fin de l'exercice : le cumul repris à son entrée dans
	 * Ouvretaferme (`economicAmortization`, compté avec sa `resumeDate`, \asset\Asset::sumAmortizations()) et les
	 * reprises écrites par la clôture ou par la cession du bien financé, qui rapporte d'un coup ce qui restait
	 * (CGI, art. 42 septies ; AllocationLib::writeRecoveryOnDisposal()). Un cumul repris après le lendemain de
	 * l'exercice mêle des reprises du micro-BA, que rien ne sépare : il ne compte pas, ce qui ne sous-déclare jamais,
	 * et la ligne le signale (`isUnknown`).
	 */
	public static function getGrantsLeft(\financialYear\FinancialYear $eFinancialYear): ?array {

		if(self::isLastReal($eFinancialYear) === FALSE) {
			return NULL;
		}

		$resumeDateLast = date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 day'));

		$cAsset = \asset\Asset::model()
			->select([
				'id', 'description', 'accountLabel', 'acquisitionDate', 'value', 'economicAmortization', 'resumeDate', 'isGrant', 'status',
				'cAmortization' => \asset\Amortization::model()
					->select(['id', 'asset', 'amount'])
					->whereFinancialYear('IN', \financialYear\FinancialYearLib::getAll()->find(fn(\financialYear\FinancialYear $e) => $e['endDate'] <= $eFinancialYear['endDate']))
					->whereType(\asset\Amortization::ECONOMIC)
					->delegateCollection('asset'),
				'cAllocation' => \asset\Allocation::model()
					->select(['id'])
					->delegateCollection('grant'),
			])
			->whereIsGrant(TRUE)
			->whereAccountLabel('LIKE', \account\AccountSetting::GRANT_ASSET_CLASS.'%')
			->sort(['acquisitionDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$grants = [];
		$isUnknown = FALSE;

		foreach($cAsset as $eAsset) {

			if(
				$eAsset['acquisitionDate'] !== NULL and
				($eAsset['acquisitionDate'] > $eFinancialYear['endDate'] or self::isMicroGrant($eAsset['acquisitionDate']))
			) {
				continue;
			}

			$resumed = 0.0;

			if($eAsset['resumeDate'] !== NULL) {

				if($eAsset['resumeDate'] > $resumeDateLast) {
					$isUnknown = TRUE;
				} else {
					$resumed = (float)$eAsset['economicAmortization'];
				}

			}

			$grants[] = [
				'asset' => $eAsset['id'],
				'accountLabel' => $eAsset['accountLabel'],
				'description' => $eAsset['description'],
				'date' => $eAsset['acquisitionDate'],
				'value' => (float)$eAsset['value'],
				'reported' => round($resumed + $eAsset['cAmortization']->sum('amount'), 2),
				'toAllocate' => ($eAsset['cAllocation']->empty() and $eAsset->acceptAllocate()),
			];

		}

		$grantsLeft = self::computeGrantsLeft($grants, $isUnknown);
		$grantsLeft['hasToAllocate'] = in_array(TRUE, array_column($grants, 'toAllocate'), TRUE);

		return $grantsLeft;

	}

	/**
	 * @param array $grants Les subventions, chacune `value` et `reported`, ce qu'elle a déjà rapporté
	 */
	public static function computeGrantsLeft(array $grants, bool $isUnknown): array {

		foreach($grants as $key => $grant) {
			$grants[$key]['left'] = round(max(0.0, $grant['value'] - $grant['reported']), 2);
		}

		$total = round(array_sum(array_column($grants, 'left')), 2);

		return [
			'grants' => $grants,
			'total' => $total,
			'amount' => (int)round($total),
			'isUnknown' => $isUnknown,
		];

	}

	/**
	 * La première année au micro-BA, qui suit un dernier exercice au réel (isLastReal()) clos : ses créances sont celles
	 * de son bilan, comme au bilan d'entrée du premier exercice au réel (\financialYear\EntryBalanceLib::isFirstReal()).
	 */
	public static function isFirstMicro(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearPrevious): bool {

		return (
			$eFinancialYear['taxSystem'] === \financialYear\FinancialYear::MICRO_BA and
			$eFinancialYearPrevious->notEmpty() and
			$eFinancialYearPrevious->isClosed() and
			self::isLastReal($eFinancialYearPrevious)
		);

	}

	/**
	 * Les créances du bilan du dernier exercice au réel à retirer des recettes de la première année au micro-BA, NULL hors
	 * de cette année (isFirstMicro()). L'exercice précédent vient de l'appelant, qui l'a déjà lu pour sa page. Au titre de
	 * cette année, les recettes « sont diminuées, avant application de l'abattement [...], du montant hors taxes des
	 * créances figurant au bilan du dernier exercice imposé selon un régime réel d'imposition » (CGI, art. 64 bis, I,
	 * al. 4), ce qui ne change pas les seuils (BOI-BA-REG-40-20 § 120).
	 *
	 * Le 411 compte par client, pour son seul solde (groupReceivablesByClient()). Le 4181, le 416 et une aide
	 * d'exploitation à recevoir au 441 entrent aussi : leur encaissement serait une recette du micro-BA, la raison que
	 * donne le § 120 (lecture déduite, non vérifiée). Une dépréciation du 491 se retranche de la créance de son client
	 * (computeFirstMicroReceivables()).
	 *
	 * Ouvretaferme lit les recettes du micro-BA dans les comptes du livre-journal (\journal\IncomeBookLib), et non dans
	 * les encaissements : une créance soldée par un règlement qui ne passe pas en recettes n'y est jamais entrée, et le
	 * montant ne retient que l'écart (décidé le 2026-11-13). Seul le lettrage d'un à-nouveau du 411 dit ce sort. Sans
	 * lettrage, la créance compte entière et le montant se signale (`isUnknown`), comme le 4181, le 416 et le 441, dont
	 * aucune ligne ne suit le règlement. Au livre des recettes, il n'y a pas d'à-nouveau et toute recette encaissée est
	 * une recette : rien n'en est sorti, et rien n'est à signaler.
	 */
	public static function getFirstMicroReceivables(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearPrevious): ?array {

		if(self::isFirstMicro($eFinancialYear, $eFinancialYearPrevious) === FALSE) {
			return NULL;
		}

		$hasVat = \financialYear\FinancialYearLib::getHasVatByFinancialYear(\structure\Structure::getConnected(), $eFinancialYearPrevious);

		$cOperation = \financialYear\EntryBalanceLib::getProposal($eFinancialYearPrevious, $eFinancialYear);

		$isSettlementRead = ($eFinancialYear->isCashReceipts() === FALSE and $eFinancialYear->isAccrualEnabled());
		$isSettlementUnknown = ($isSettlementRead === FALSE and $eFinancialYear->isCashReceipts() === FALSE);

		$settlements = $isSettlementRead ? self::getFirstMicroSettlements($eFinancialYear) : [];

		$isUnknown = FALSE;
		$receivables = [];

		foreach(self::groupReceivablesByClient(self::readReceivables($eFinancialYearPrevious, $cOperation, $hasVat)) as $receivable) {

			if(\account\AccountLabelLib::isFromClass($receivable['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS) === FALSE) {
				$receivables[] = $receivable + [
					'kind' => \account\AccountLabelLib::isFromClass($receivable['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DOUBTFUL_CLASS) ? self::RECEIVABLE_DOUBTFUL : self::RECEIVABLE_OTHER,
					'out' => 0.0,
					'settledAt' => NULL,
					'isSettlementUnknown' => ($eFinancialYear->isCashReceipts() === FALSE),
				];
				continue;
			}

			$settlement = $settlements[$receivable['thirdPartyId'] ?? 0] ?? NULL;

			$out = 0.0;

			// Un règlement lettré à la fois à l'à-nouveau et à une facture de l'année s'impute d'abord sur la créance la plus
			// ancienne, l'à-nouveau, jusqu'à son montant : le surplus solde la facture de l'année, qui n'est pas à retirer
			if($settlement !== NULL) {
				$out = round(min($receivable['amount'], $settlement['out']) * $receivable['ht'] / $receivable['amount'], 2);
			}

			$receivables[] = $receivable + [
				'kind' => self::RECEIVABLE_CLIENT,
				'out' => $out,
				'settledAt' => $settlement['settledAt'] ?? NULL,
				'isSettlementUnknown' => ($isSettlementUnknown or ($isSettlementRead and ($settlement === NULL or $settlement['isUnknown']))),
			];

		}

		foreach(self::getFirstMicroGrants($eFinancialYearPrevious, $cOperation) as $grant) {
			$receivables[] = $grant + [
				'kind' => self::RECEIVABLE_GRANT,
				'out' => 0.0,
				'settledAt' => NULL,
				'isSettlementUnknown' => ($eFinancialYear->isCashReceipts() === FALSE),
			];
		}

		// L'ouverture à l'engagement reporte le 411 écriture par écriture : un total qui n'est plus celui du rejeu dit
		// qu'un lettrage de l'exercice clos a changé depuis
		if($isSettlementRead) {

			$cOperationReceivable = $cOperation->find(fn(\journal\Operation $eOperation) => \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS));

			if(round(self::getSignedTotal($cOperationReceivable) - self::getOpening($eFinancialYear)['receivable'], 2) !== 0.0) {
				$isUnknown = TRUE;
			}

		}

		// Une créance comptée TTC, un 441 de nature mêlée ou un règlement qui ne se lit pas rendent le montant incertain
		if(
			in_array(TRUE, array_column($receivables, 'isSettlementUnknown'), TRUE) or
			in_array(TRUE, array_column($receivables, 'isUnknown'), TRUE)
		) {
			$isUnknown = TRUE;
		}

		$depreciations = self::getFirstMicroDepreciations($eFinancialYearPrevious);

		$computed = self::computeFirstMicroReceivables($receivables, $depreciations, $isUnknown);
		$computed['yearLast'] = $eFinancialYearPrevious->getLabel();

		return $computed;

	}

	/**
	 * Les dépréciations du 491 au bilan de l'exercice clos, une par compte et par tiers, en positif au crédit, chacune
	 * marquée `isDoubtful` quand son tiers est débiteur au 416. Les à-nouveaux proposés ne détaillent par tiers ni le
	 * 491 ni le 416 (\financialYear\EntryBalanceLib::getProposal()), et une dépréciation se retranche de la créance de son
	 * seul client : les deux se relisent dans les écritures.
	 */
	private static function getFirstMicroDepreciations(\financialYear\FinancialYear $eFinancialYearPrevious): array {

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'thirdParty' => ['name'], 'type', 'amount'])
			->whereFinancialYear($eFinancialYearPrevious)
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEPRECIATION_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DOUBTFUL_CLASS.'%')
			)
			->getCollection();

		$doubtfuls = [];
		$depreciations = [];

		foreach($cOperation as $eOperation) {

			$thirdPartyId = $eOperation['thirdParty']->empty() ? NULL : $eOperation['thirdParty']['id'];

			if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DOUBTFUL_CLASS)) {
				$doubtfuls[$thirdPartyId ?? 0] = ($doubtfuls[$thirdPartyId ?? 0] ?? 0.0) + (($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount']);
				continue;
			}
			$key = $eOperation['accountLabel'].'-'.($thirdPartyId ?? 0);

			$depreciations[$key] ??= [
				'accountLabel' => $eOperation['accountLabel'],
				'thirdParty' => ($thirdPartyId === NULL) ? NULL : $eOperation['thirdParty']['name'],
				'thirdPartyId' => $thirdPartyId,
				'document' => NULL,
				'amount' => 0.0,
			];

			$depreciations[$key]['amount'] += ($eOperation['type'] === \journal\Operation::CREDIT) ? $eOperation['amount'] : -$eOperation['amount'];

		}

		$depreciations = array_map(fn(array $depreciation) => [
			'amount' => round($depreciation['amount'], 2),
			'isDoubtful' => round($doubtfuls[$depreciation['thirdPartyId'] ?? 0] ?? 0.0, 2) > 0.0,
		] + $depreciation, $depreciations);

		return array_values(array_filter($depreciations, fn(array $depreciation) => $depreciation['amount'] > 0.0));

	}

	/**
	 * Ce que les règlements de l'année ont sorti des recettes, par client (0 sans client) : le montant des règlements
	 * lettrés aux à-nouveaux du 411 dont la pièce ne porte aucune recette du livre-journal (un encaissement en banque
	 * ou en caisse), et sa dernière date. Un règlement lettré dans une pièce qui porte une recette, une extourne ou une
	 * saisie au 70, a fait repasser la créance en recettes, et ne sort rien. Un à-nouveau sans lettre ne dit pas son
	 * sort (`isUnknown`) ; une lettre partielle dit que le reste n'est pas encore réglé.
	 */
	private static function getFirstMicroSettlements(\financialYear\FinancialYear $eFinancialYear): array {

		$cOperationOpening = \journal\Operation::model()
			->select(['accountLabel', 'thirdParty', 'type', 'amount', 'lettering'])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(TRUE)
			->where(\journal\ThirdPartyBalanceLib::getClassesCondition([\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS]))
			->getCollection();

		$settlements = [];
		$groups = [];

		foreach($cOperationOpening as $eOperation) {

			if($eOperation['type'] !== \journal\Operation::DEBIT) {
				continue;
			}

			$key = $eOperation['thirdParty']->empty() ? 0 : $eOperation['thirdParty']['id'];

			$settlements[$key] ??= ['out' => 0.0, 'settledAt' => NULL, 'isUnknown' => FALSE];

			if($eOperation['lettering'] === NULL) {
				$settlements[$key]['isUnknown'] = TRUE;
				continue;
			}

			$groups[\journal\LetteringLib::getGroupKey($eFinancialYear['id'], $eOperation['lettering'], $eOperation['accountLabel'], $key ?: NULL)] = $key;

		}

		if($groups === []) {
			return $settlements;
		}

		$cOperationSettlement = \journal\Operation::model()
			->select(['hash', 'accountLabel', 'thirdParty', 'type', 'amount', 'lettering', 'date'])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(FALSE)
			->whereLettering('IN', array_values(array_unique($cOperationOpening->getColumn('lettering'))))
			->where(\journal\ThirdPartyBalanceLib::getClassesCondition([\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS]))
			->getCollection();

		$hashes = array_values(array_unique(array_filter($cOperationSettlement->getColumn('hash'))));

		$hashesIncome = ($hashes === []) ? [] : array_unique(\journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereHash('IN', $hashes)
			->where(\journal\ThirdPartyBalanceLib::getClassesCondition([\journal\IncomeBookLib::SALES_CLASS, ...\journal\IncomeBookLib::AGRICULTURAL_CLASSES]))
			->whereAccountLabel('NOT LIKE', \journal\IncomeBookLib::AGRICULTURAL_EXCLUDED_CLASS.'%')
			->getColumn('hash'));

		foreach($cOperationSettlement as $eOperation) {

			$thirdPartyId = $eOperation['thirdParty']->empty() ? NULL : $eOperation['thirdParty']['id'];
			$groupKey = \journal\LetteringLib::getGroupKey($eFinancialYear['id'], $eOperation['lettering'], $eOperation['accountLabel'], $thirdPartyId);

			if(
				array_key_exists($groupKey, $groups) === FALSE or
				$eOperation['type'] !== \journal\Operation::CREDIT or
				in_array($eOperation['hash'], $hashesIncome, TRUE)
			) {
				continue;
			}

			$key = $groups[$groupKey];

			$settlements[$key]['out'] += $eOperation['amount'];
			$settlements[$key]['settledAt'] = max($settlements[$key]['settledAt'] ?? '', $eOperation['date']);

		}

		return $settlements;

	}

	/**
	 * Les aides d'exploitation à recevoir au 441 du bilan, une par compte débiteur. Le plan agricole ne sépare pas les
	 * subventions d'exploitation des subventions d'équipement à recevoir, que leurs pièces de l'exercice clos départagent :
	 * entre la part du solde que composent les débits des pièces portant une recette du livre-journal
	 * (\journal\IncomeBookLib::isAgriculturalIncome(), hors 747 comme le livre), et non celle des pièces au 13, dont
	 * l'encaissement n'est pas une recette (CGI, art. 64 bis, I, al. 2). Un débit d'à-nouveau, ou d'une pièce qui ne dit
	 * ni l'un ni l'autre, entre aussi, faute de savoir. Le montant est sûr quand toutes les pièces portent une recette ;
	 * dès qu'une autre nature s'y mêle, aucune ligne ne dit quel encaissement a soldé quelle aide, et il se signale.
	 *
	 * L'ICHN est exclue des recettes par le même alinéa, et sa créance ne serait donc pas à retirer ; le livre-journal ne
	 * la sépare pas des autres aides au 74 (\journal\IncomeBookLib::AGRICULTURAL_CLASSES), et sa créance suit le livre :
	 * les deux écarts s'annulent sur l'année. C'est un défaut du livre, que ce calcul ne corrige pas.
	 */
	private static function getFirstMicroGrants(\financialYear\FinancialYear $eFinancialYearPrevious, \Collection $cOperation): array {

		$grants = [];

		foreach($cOperation as $eOperation) {

			if(
				\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_GRANT_TO_GET_CLASS) === FALSE or
				round($eOperation->getSignedAmount(), 2) <= 0.0
			) {
				continue;
			}

			$debits = self::getGrantToGetDebits($eFinancialYearPrevious, $eOperation['accountLabel']);

			$amount = round(min($eOperation->getSignedAmount(), $debits['income'] + $debits['unknown']), 2);

			if($amount <= 0.0) {
				continue;
			}

			$grants[] = [
				'accountLabel' => $eOperation['accountLabel'],
				'thirdParty' => NULL,
				'thirdPartyId' => NULL,
				'document' => NULL,
				'date' => NULL,
				'amount' => $amount,
				'ht' => $amount,
				'isUnknown' => ($debits['equipment'] > 0.0 or $debits['unknown'] > 0.0),
			];

		}

		return $grants;

	}

	/**
	 * Les débits d'un 441 dans l'exercice clos, par la nature de leur pièce : `income` pour une aide d'exploitation,
	 * `equipment` pour une subvention au 13, `unknown` pour un à-nouveau ou une pièce qui ne dit ni l'un ni l'autre.
	 */
	private static function getGrantToGetDebits(\financialYear\FinancialYear $eFinancialYearPrevious, string $accountLabel): array {

		$cOperationGrant = \journal\Operation::model()
			->select(['hash', 'isOpening', 'amount'])
			->whereFinancialYear($eFinancialYearPrevious)
			->whereAccountLabel($accountLabel)
			->whereType(\journal\Operation::DEBIT)
			->getCollection();

		$hashes = array_values(array_unique(array_filter($cOperationGrant->getColumn('hash'))));

		$kindsByHash = [];

		if($hashes !== []) {

			$cOperationPiece = \journal\Operation::model()
				->select(['hash', 'accountLabel'])
				->whereFinancialYear($eFinancialYearPrevious)
				->whereHash('IN', $hashes)
				->getCollection();

			foreach($cOperationPiece as $eOperation) {

				if(
					\journal\IncomeBookLib::isAgriculturalIncome($eOperation['accountLabel']) and
					\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \journal\IncomeBookLib::AGRICULTURAL_EXCLUDED_CLASS) === FALSE
				) {
					$kindsByHash[$eOperation['hash']]['income'] = 'income';
				} else if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::GRANT_ASSET_CLASS)) {
					$kindsByHash[$eOperation['hash']]['equipment'] = 'equipment';
				}

			}

		}

		$debits = ['income' => 0.0, 'equipment' => 0.0, 'unknown' => 0.0];

		foreach($cOperationGrant as $eOperation) {

			$kinds = ($eOperation['isOpening'] or $eOperation['hash'] === NULL) ? [] : ($kindsByHash[$eOperation['hash']] ?? []);

			$kind = (count($kinds) === 1) ? first($kinds) : 'unknown';

			$debits[$kind] += $eOperation['amount'];

		}

		return $debits;

	}

	/**
	 * La base et le montant.
	 *
	 * @param array $receivables Les créances, chacune `kind`, `thirdPartyId`, `ht` et `out`, la part déjà sortie des
	 *   recettes, hors taxes
	 * @param array $depreciations Les dépréciations du bilan, chacune `thirdPartyId`, `amount`, en positif au crédit du 491,
	 *   et `isDoubtful`
	 * @param bool $isUnknown Une créance au moins compte entière faute de lettrage, ou TTC faute de pièce lisible
	 *
	 * Une créance dépréciée n'a été imposée au réel que pour sa valeur nette, et la dépréciation ne vaut que pour la
	 * créance qu'elle déprécie : celle d'un client se retranche du 411 de ce client, celle sans tiers du 411 sans client,
	 * jamais sous zéro. Celle d'un tiers débiteur au 416 (`isDoubtful`) qui n'a plus rien au 411 vise sa créance douteuse,
	 * que le bilan porte en un seul solde : elle s'en retranche, jamais sous zéro. Toute autre ne réduit rien.
	 * Lecture déduite du CGI, art. 64 bis, I, al. 4, non vérifiée. La base s'arrondit au centime, le montant à l'euro.
	 */
	public static function computeFirstMicroReceivables(array $receivables, array $depreciations, bool $isUnknown): array {

		foreach($receivables as $key => $receivable) {
			$receivables[$key]['left'] = round(max(0.0, $receivable['ht'] - $receivable['out']), 2);
		}

		$lefts = array_column($receivables, 'left');

		foreach($depreciations as $key => $depreciation) {

			$index = array_find_key($receivables, fn(array $receivable) => (
				$receivable['kind'] === self::RECEIVABLE_CLIENT and
				$receivable['thirdPartyId'] === $depreciation['thirdPartyId']
			)) ?? ($depreciation['isDoubtful'] ? array_find_key($receivables, fn(array $receivable) => $receivable['kind'] === self::RECEIVABLE_DOUBTFUL) : NULL);

			$applied = ($index === NULL) ? 0.0 : round(min($lefts[$index], $depreciation['amount']), 2);

			if($index !== NULL) {
				$lefts[$index] = round($lefts[$index] - $applied, 2);
			}

			$depreciations[$key]['applied'] = $applied;

		}

		$ht = round(array_sum(array_column($receivables, 'ht')), 2);
		$out = round(array_sum(array_column($receivables, 'out')), 2);
		$depreciation = round(array_sum(array_column($depreciations, 'applied')), 2);
		$base = round(max(0.0, array_sum($lefts)), 2);

		return [
			'receivables' => $receivables,
			'depreciations' => $depreciations,
			'ht' => $ht,
			'out' => $out,
			'depreciation' => $depreciation,
			'base' => $base,
			'amount' => (int)round($base),
			'isUnknown' => $isUnknown,
		];

	}

}
?>
