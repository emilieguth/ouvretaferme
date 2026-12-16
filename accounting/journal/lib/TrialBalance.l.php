<?php
namespace journal;

/**
 * Traitements relatifs à la Balance Comptable
 */
Class TrialBalanceLib {

	/**
	 * Les critères posés sur la balance, tels que la recherche les porte en jetons : un critère vide
	 * n'en est pas un, et la synthèse comme les justificatifs ne se posent que pour s'afficher, les
	 * cacher étant ce que fait déjà la balance sans critère.
	 */
	public static function getFilters(\Search $search): array {

		$filters = [];

		foreach(['accountLabel', 'startDate', 'endDate'] as $criterion) {

			if($search->get($criterion) !== '') {
				$filters[$criterion] = $search->get($criterion);
			}

		}

		// La pastille dit la précision bornée, pas celle de l'adresse : 9 regroupe à 10
		if($search->get('precision') !== '') {
			$filters['precision'] = (string)self::boundPrecision($search->get('precision'));
		}

		foreach(['summary', 'proof'] as $criterion) {

			if($search->get($criterion) === '1') {
				$filters[$criterion] = '1';
			}

		}

		return $filters;

	}

	/**
	 * La précision de la balance détaillée, la plus fine : celle du numéro propre d'un tiers, le plus long
	 * des comptes.
	 */
	public static function getPrecisionDetailed(): int {

		[, $precision] = \thirdParty\ThirdParty::model()->getPropertyRange('customerAccountNumber');

		return $precision;

	}

	/** La précision demandée, ramenée à celles que la balance sait regrouper. */
	private static function boundPrecision(int|string|null $precision): int {

		if($precision === '' or $precision === NULL) {
			return 3;
		} else if((int)$precision > \account\AccountLabelLib::ACCOUNT_LABEL_SIZE) {
			// Au-delà de 8, seule la détaillée a un sens : à 9, un numéro de tiers de 10 serait tronqué
			return self::getPrecisionDetailed();
		} else if((int)$precision < 3) {
			return 3;
		} else {
			return (int)$precision;
		}

	}

	/**
	 * La précision effectivement appliquée au regroupement des comptes.
	 *
	 * Le PDF de la balance la relit pour sortir le même document que l'écran : la borner
	 * ici et la recopier là-bas ferait diverger les deux au premier changement.
	 */
	public static function getPrecision(\Search $search): int {

		$precision = self::boundPrecision($search->get('precision'));

		// La taille de compte recherché est prioritaire sur la précision si plus précise
		if($search->get('accountLabel')) {
			$accountLabelSize = mb_strlen(trim($search->get('accountLabel'), '0'));
			if($accountLabelSize > $precision) {
				$precision = $accountLabelSize;
			}
		}

		return $precision;

	}

	/**
	 * Les écritures d'une balance, regroupées par compte à sa précision : une seule définition des bornes
	 * pour les montants et pour le non justifié, qui ne doit jamais dépasser le débit qu'il divise.
	 */
	private static function applyAccounts(OperationModel $mOperation, \Search $search, \financialYear\FinancialYear $eFinancialYear): OperationModel {

		return self::applyBounds($mOperation, $search, $eFinancialYear)
			->group('label')
			->sort(['label' => SORT_ASC]);

	}

	/**
	 * L'exercice borne par le rattachement des écritures, et une période demandée dans l'exercice par leur date : une
	 * écriture datée hors des bornes de son exercice reste dans sa balance tant que la recherche ne resserre pas.
	 */
	private static function applyBounds(OperationModel $mOperation, \Search $search, \financialYear\FinancialYear $eFinancialYear): OperationModel {

		$startDate = ($search->has('startDate') and $search->get('startDate') !== '' and $search->get('startDate') > $eFinancialYear['startDate']) ? $search->get('startDate') : NULL;
		$endDate = ($search->has('endDate') and $search->get('endDate') !== '' and $search->get('endDate') < $eFinancialYear['endDate']) ? $search->get('endDate') : NULL;

		return $mOperation
			->whereFinancialYear($eFinancialYear)
			->whereDate('>=', $startDate, if: $startDate !== NULL)
			->whereDate('<=', $endDate, if: $endDate !== NULL)
			->whereAccountLabel('LIKE', $search->get('accountLabel').'%', if: $search->get('accountLabel'));

	}

	private static function getLabelSql(\Search $search): \Sql {

		return new \Sql('SUBSTRING(m1.accountLabel, 1, '.self::getPrecision($search).')');

	}

	/**
	 * Le non justifié de chaque compte que l'on contrôle (R-76), sur ses débits (R-80), indexé comme
	 * les lignes d'`extractByAccounts()` : les écritures sans justificatif, et la part non couverte de
	 * celles qu'un justificatif ne couvre qu'en partie (G4-1).
	 */
	public static function extractWithoutProofByAccounts(\Search $search, \financialYear\FinancialYear $eFinancialYear): array {

		$mOperation = \proof\OperationLib::applyControlledWithoutProof(new OperationModel())
			->select([
				'label' => self::getLabelSql($search),
				'amount' => new \Sql('SUM(m1.amount)', 'float'),
			]);

		$amounts = self::applyAccounts($mOperation, $search, $eFinancialYear)
			->getCollection()
			->makeArray(function(Operation $eOperation, &$key) {
				$key = $eOperation['label'];
				return $eOperation['amount'];
			});

		$cOperationUncovered = \proof\CoverageLib::getUncoveredOperations(fn(OperationModel $mOperation) => self::applyBounds($mOperation, $search, $eFinancialYear));

		$precision = self::getPrecision($search);

		foreach($cOperationUncovered as $eOperation) {
			$label = mb_substr($eOperation['accountLabel'], 0, $precision);
			$amounts[$label] = round(($amounts[$label] ?? 0.0) + $eOperation['uncovered'], 2);
		}

		return $amounts;

	}

	/**
	 * Pose sur chaque ligne d'`extractByAccounts()` si le compte est contrôlé (R-76), ce qui se lit sur son
	 * numéro seul, sans requête.
	 */
	public static function fillControlled(array $trialBalance): array {

		foreach($trialBalance as $label => $line) {
			$trialBalance[$label]['isControlled'] = \proof\OperationLib::isControlledAccount((string)$label);
		}

		return $trialBalance;

	}

	/**
	 * Pose sur chaque ligne d'`extractByAccounts()` ce que la balance montre des justificatifs : si le
	 * compte est contrôlé (R-76), son non justifié, sa part dans les débits du compte, et s'il dépasse
	 * les deux seuils de la structure (R-68).
	 */
	public static function fillWithoutProof(array $trialBalance, \Search $search, \financialYear\FinancialYear $eFinancialYear, \account\Configuration $eConfiguration): array {

		$amounts = self::extractWithoutProofByAccounts($search, $eFinancialYear);

		foreach(self::fillControlled($trialBalance) as $label => $line) {

			$isControlled = $line['isControlled'];

			// Un compte contrôlé absent des montants n'a aucun débit sans justificatif.
			$nonJustified = $isControlled ? ($amounts[$label] ?? 0.0) : 0.0;
			$share = \proof\OperationLib::getShare($nonJustified, $line['debit']);

			$trialBalance[$label] = $line + [
				'nonJustified' => $nonJustified,
				'share' => $share,
				'isAboveThreshold' => ($isControlled and \proof\OperationLib::isAboveThreshold($eConfiguration, $nonJustified, $share)),
			];

		}

		return $trialBalance;

	}

	/**
	 * Les à-nouveaux de chaque compte, débit et crédit, indexés comme les lignes d'`extractByAccounts()`.
	 */
	public static function extractOpeningByAccounts(\Search $search, \financialYear\FinancialYear $eFinancialYear): array {

		$mOperation = OperationLib::applyOpening(new OperationModel(), $eFinancialYear)
			->select([
				'label' => self::getLabelSql($search),
				'debit' => new \Sql('SUM(IF(type = "'.Operation::DEBIT.'", amount, 0))', 'float'),
				'credit' => new \Sql('SUM(IF(type = "'.Operation::CREDIT.'", amount, 0))', 'float'),
			]);

		return self::applyAccounts($mOperation, $search, $eFinancialYear)
			->getCollection()
			->makeArray(function(Operation $eOperation, &$key) {
				$key = $eOperation['label'];
				return ['debit' => $eOperation['debit'], 'credit' => $eOperation['credit']];
			});

	}

	/**
	 * Pose sur chaque ligne d'`extractByAccounts()` son à-nouveau : `opening`, signé crédit moins débit
	 * comme un capital, et `openingDebit`, sa part au débit, qui n'est pas un mouvement de l'exercice.
	 * Un compte sans à-nouveau porte 0 : un solde nul ne se reporte pas.
	 */
	public static function fillOpening(array $trialBalance, \Search $search, \financialYear\FinancialYear $eFinancialYear): array {

		$amounts = self::extractOpeningByAccounts($search, $eFinancialYear);

		foreach($trialBalance as $label => $line) {

			$amount = $amounts[$label] ?? ['debit' => 0.0, 'credit' => 0.0];

			$trialBalance[$label] += [
				'opening' => round($amount['credit'] - $amount['debit'], 2),
				'openingDebit' => round($amount['debit'], 2),
			];

		}

		return $trialBalance;

	}

	public static function extractByAccounts(\Search $search, \financialYear\FinancialYear $eFinancialYear): array {

		$mOperation = \journal\Operation::model()
			->select([
				'label' => self::getLabelSql($search),
				'debit' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, 0))', 'float'),
				'credit' => new \Sql('SUM(IF(type = "'.\journal\Operation::CREDIT.'", amount, 0))', 'float'),
				'count' => new \Sql('COUNT(*)', 'int'),
			])
			->having('debit != 0 OR credit != 0');

		$precision = self::getPrecision($search);

		$cOperation = self::applyAccounts($mOperation, $search, $eFinancialYear)
			->getCollection();

		// Le plan de l'exercice d'abord : chaque exercice a son plan, où un même numéro peut porter un autre
		// libellé, et la balance d'un exercice clos doit se relire telle que sa clôture l'a archivée
		$cAccount = \account\AccountLib::deferred(\structure\Structure::getConnected(), $eFinancialYear);

		// Puis tous les plans, lus au premier compte qui manque à celui de l'exercice : un exercice repris ou
		// ancien peut porter une écriture sur un compte que son plan n'a pas, et la balance garde alors le
		// compte exact d'un autre exercice plutôt que de remonter à son parent
		$cAccountAll = NULL;

		$data = [];

		// Formattage en récupérant le compte qui correspond au mieux
		foreach($cOperation as $eOperation) {

			$account = NULL;
			// Réinitialisé à chaque tour comme $account : sans cela, un compte introuvable héritait
			// du libellé du compte précédent, et le premier levait une notice
			$label = NULL;
			$labelTmp = $eOperation['label'];

			$cAccountFound = $cAccount->find(fn($e) => trim($e['class'], '0') === trim($eOperation['label'], '0'));

			if($cAccountFound->empty()) {

				$cAccountAll ??= \account\Account::model()
					->select(\account\Account::getSelection())
					->getCollection(NULL, NULL, 'class');

				$cAccountFound = $cAccountAll->find(fn($e) => trim($e['class'], '0') === trim($eOperation['label'], '0'));

			}

			// On regarde si le compte exact existe
			if($cAccountFound->notEmpty()) {

				$label = $cAccountFound->first()['description'];
				$account = trim($eOperation['label'], '0');

			} else {

				// Sinon on remonte
				for($i = 0; $i < mb_strlen($eOperation['label']) - 1; $i++) {

					if($cAccount->offsetExists($labelTmp)) {
						$account = $labelTmp;
						$label = $cAccount[$account]['description'];
						break;
					}

					$labelTmp = mb_substr($labelTmp, 0, mb_strlen($labelTmp) - 1);

				}

			}

			$data[$eOperation['label']] = [
				'account' => $account,
				'accountDetail' => mb_strlen($account) < $precision ? $eOperation['label'] : '',
				'debit' => $eOperation['debit'],
				'credit' => $eOperation['credit'],
				'count' => $eOperation['count'],
				'accountLabel' => $label,
			];

		}

		ksort($data, SORT_STRING);

		return $data;
	}

	public static function isBalanced(\financialYear\FinancialYear $eFinancialYear): bool {

		$trialBalanceData = self::extractByAccounts(new \Search(), $eFinancialYear);
		$debit = array_reduce($trialBalanceData, fn($sum, $value) => $sum + $value['debit'], 0);
		$credit = array_reduce($trialBalanceData, fn($sum, $value) => $sum + $value['credit'], 0);

		return round($debit, 2) === round($credit, 2);

	}

}
