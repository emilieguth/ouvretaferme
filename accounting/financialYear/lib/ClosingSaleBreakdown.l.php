<?php
namespace financialYear;

/**
 * Le point « sale701 » de la clôture : les ventes de produits finis passées en 701, ou sur une
 * subdivision de 701 hors de 7011 à 7014, que la liasse fiscale BA ne sait pas ranger (correctif 701
 * du 24/09/2026). Le point ne vaut qu'au plan agricole et
 * au réel, là où `account\SaleBreakdownLib::isRequired()` le dit.
 *
 * L'utilisateur répartit lui-même le solde de ces comptes entre 7011 et 7014 : rien dans une écriture
 * ne dit si une vente était végétale, animale ou transformée. L'écriture de reclassement débite
 * chaque compte non ventilé de son solde et crédite les comptes choisis, au journal des opérations
 * diverses, datée du dernier jour de l'exercice. Elle ne se passe que lorsque tout est réparti.
 *
 * Le groupe passé est la seule mémoire de la répartition, comme pour les FNP et FAE : les montants
 * saisis s'y relisent au crédit des comptes de destination, et ce qui était à ventiler se reconstitue
 * en rajoutant au solde du moment ce que le groupe a débité. Aucune table de choix, aucun schéma.
 *
 * Aucune requête ici : la balance, le groupe et le plan arrivent par `ClosingLib::getChecksData()`.
 */
class ClosingSaleBreakdownLib {

	/**
	 * Ce qui est à ventiler, compte par compte, tel que c'était avant le groupe passé.
	 *
	 * Le montant est signé comme une vente : positif pour un solde créditeur. Une subdivision de 7011
	 * à 7014 est déjà ventilée et sort de la liste, `isRefused()` étant la règle même que la saisie
	 * applique. Une ligne débitée par le groupe se retrouve à zéro dans la balance : c'est ce débit
	 * rajouté qui redonne le solde que la répartition a couvert, et c'est ce qui permet de reprendre
	 * une répartition sans avoir à la refaire.
	 */
	public static function getBalances(array $trialBalance, \Collection $cOperationWritten, \Collection $cAccount): array {

		$written = self::sumWritten($cOperationWritten, \journal\Operation::DEBIT);

		$balances = [];

		foreach($trialBalance as $accountLabel => $balance) {

			$accountLabel = (string)$accountLabel;

			if(\account\SaleBreakdownLib::isRefused($accountLabel) === FALSE) {
				continue;
			}

			$current = round($balance['credit'] - $balance['debit'], 2);

			$balances[$accountLabel] = [
				'eAccount' => \account\AccountLib::findByAccountNumber($cAccount, $accountLabel),
				'accountLabel' => $accountLabel,
				'description' => $balance['accountLabel'],
				'amount' => round($current + ($written[$accountLabel] ?? 0.0), 2),
				'current' => $current,
			];

		}

		return array_filter($balances, fn($balance) => $balance['amount'] !== 0.0 or $balance['current'] !== 0.0);

	}

	/**
	 * Les comptes qui reçoivent la répartition : 7011 à 7014 et les subdivisions que la structure a
	 * créées dessous, dans l'ordre du plan. Chaque compte s'écrit sur son numéro complet, comme le
	 * journal le porterait.
	 */
	public static function getTargets(\Collection $cAccount): array {

		$targets = [];

		foreach($cAccount as $eAccount) {

			if(\account\AccountLabelLib::isFromClasses($eAccount['class'], \account\AccountSetting::PRODUCT_FINISHED_BREAKDOWN_CLASSES) === FALSE) {
				continue;
			}

			$accountLabel = \account\AccountLabelLib::pad($eAccount['class']);

			$targets[$accountLabel] = [
				'eAccount' => $eAccount,
				'accountLabel' => $accountLabel,
				'description' => $eAccount['description'],
			];

		}

		ksort($targets, SORT_STRING);

		return $targets;

	}

	/**
	 * La répartition relue du groupe passé : ce qu'il a crédité sur chaque compte de destination.
	 */
	public static function getWrittenAmounts(array $targets, \Collection $cOperationWritten): array {

		$written = self::sumWritten($cOperationWritten, \journal\Operation::CREDIT);

		return array_intersect_key($written, $targets);

	}

	/**
	 * La répartition postée, bornée aux comptes de destination : un compte que le formulaire ne
	 * propose pas n'entre pas dans l'écriture, même glissé dans un POST fabriqué. Un champ vide vaut
	 * zéro, le montant se lit au centime.
	 */
	public static function getPostedAmounts(array $targets, array $input): array {

		$amounts = [];

		foreach($targets as $accountLabel => $target) {

			$value = $input[$accountLabel] ?? '';

			if(is_string($value) === FALSE) {
				continue;
			}

			$value = str_replace([' ', ','], ['', '.'], $value);

			if($value === '' or is_numeric($value) === FALSE) {
				continue;
			}

			$amounts[$accountLabel] = round((float)$value, 2);

		}

		return array_filter($amounts, fn($amount) => $amount !== 0.0);

	}

	/**
	 * Ce que le point porte au-delà de la liste : le total à ventiler, ce qui reste à répartir,
	 * l'écriture, et ce qui a bougé depuis le groupe passé.
	 *
	 * L'écriture reste vide tant que la répartition ne couvre pas exactement le total : une écriture
	 * déséquilibrée ne s'écrit pas, et une écriture équilibrée sur un total partiel laisserait en 701
	 * un reste que le point ne saurait plus distinguer d'une vente arrivée après. Le groupe diverge
	 * quand le solde du moment n'est plus nul, une vente ayant été passée en 701 depuis, ou quand la
	 * répartition affichée n'est plus celle du groupe.
	 */
	public static function getEntryData(array $balances, array $targets, array $amounts, \Collection $cOperationWritten): array {

		$total = round(array_sum(array_column($balances, 'amount')), 2);
		$distributed = round(array_sum($amounts), 2);
		$remaining = round($total - $distributed, 2);
		$isWritten = $cOperationWritten->notEmpty();

		$entry = ($remaining === 0.0 and $total !== 0.0)
			? self::getEntryLines($balances, $targets, $amounts)
			: [];

		$writtenAmounts = self::getWrittenAmounts($targets, $cOperationWritten);
		ksort($writtenAmounts, SORT_STRING);
		ksort($amounts, SORT_STRING);

		$current = round(array_sum(array_column($balances, 'current')), 2);

		return [
			'total' => $total,
			'amounts' => $amounts,
			'remaining' => $remaining,
			'entry' => $entry,
			'amount' => $total,
			'isDiverging' => ($isWritten and ($current !== 0.0 or $writtenAmounts !== $amounts)),
			'newCandidates' => 0,
		];

	}

	/**
	 * Les lignes de l'écriture : chaque compte non ventilé débité de son solde, chaque compte choisi
	 * crédité de sa part. Un solde débiteur, un retour qui dépasse les ventes, se lit dans l'autre
	 * sens, et une part négative de même.
	 */
	public static function getEntryLines(array $balances, array $targets, array $amounts): array {

		$lines = [];

		foreach($balances as $balance) {

			if($balance['amount'] === 0.0) {
				continue;
			}

			$lines[] = \financialYear\ReconciliationLib::line(
				$balance,
				($balance['amount'] > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
				abs($balance['amount'])
			);

		}

		foreach($amounts as $accountLabel => $amount) {

			$lines[] = \financialYear\ReconciliationLib::line(
				$targets[$accountLabel],
				($amount > 0) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
				abs($amount)
			);

		}

		return $lines;

	}

	/** Les montants du groupe passé, par compte, pour un sens donné. */
	private static function sumWritten(\Collection $cOperationWritten, string $type): array {

		$sums = [];

		foreach($cOperationWritten as $eOperation) {

			if($eOperation['type'] !== $type) {
				continue;
			}

			$sums[$eOperation['accountLabel']] = round(($sums[$eOperation['accountLabel']] ?? 0.0) + $eOperation['amount'], 2);

		}

		return $sums;

	}

}
?>
