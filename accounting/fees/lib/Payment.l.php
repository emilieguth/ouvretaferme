<?php
namespace fees;

/**
 * La date du paiement d'une charge en comptabilité d'engagement, que la déclaration des honoraires retient : les
 * sommes « mises à la disposition du bénéficiaire au cours de l'année civile » (BOI-BIC-DECLA-30-70-20-20250212
 * § 160), donc l'année du règlement, quelle que soit celle de la facture.
 *
 * La lecture va de la facture vers son règlement, par le lettrage de son compte fournisseur, sans passer par
 * `\journal\LetteringLib::getSettledCounterparts()`, qui va dans l'autre sens et que la trésorerie lit.
 */
class PaymentLib {

	const string SUPPLIER_CLASS = '401';

	/**
	 * La part de chaque pièce réglée entre deux dates, de 0 à 1.
	 *
	 * - Une pièce sans ligne 401 est payée à sa date : elle est passée directement en banque ou en caisse.
	 * - Une pièce dont la ligne 401 est lettrée est payée à la date de chaque règlement de son groupe, au prorata de la
	 *   part de la pièce dans les factures du groupe, à-nouveaux compris : un règlement qui solde l'ancien solde et une
	 *   facture de l'année paie l'une et l'autre, la part de l'à-nouveau se lisant par `getPaidFromOpening()`.
	 * - Un avoir lettré réduit les factures de son groupe, et se lit réglé dans la même part qu'elles : sa charge
	 *   négative retire du payé ce qu'il a retiré de la dette.
	 * - Une pièce non lettrée est payée à sa date de règlement (`paymentDate` de sa ligne 401, sinon de sa ligne de
	 *   charge), et ne l'est pas sans elle.
	 *
	 * @param array $pieces [hash => ['date' => date de la pièce, 'paymentDate' => date de règlement d'une ligne de charge]]
	 * @param ?string $from première date comptée, NULL pour toutes celles d'avant `$to`
	 * @return array [hash => part réglée entre `$from` et `$to`]
	 */
	public static function getPaidByHash(\financialYear\FinancialYear $eFinancialYear, array $pieces, ?string $from, string $to): array {

		if($pieces === []) {
			return [];
		}

		$isWithin = fn(?string $date) => ($date !== NULL and ($from === NULL or $date >= $from) and $date <= $to);

		$cOperationSupplier = \journal\Operation::model()
			->select(['hash', 'lettering', 'accountLabel', 'thirdParty', 'type', 'amount', 'paymentDate'])
			->whereFinancialYear($eFinancialYear)
			->whereHash('IN', array_keys($pieces))
			->whereAccountLabel('LIKE', self::SUPPLIER_CLASS.'%')
			->whereIsOpening(FALSE)
			->getCollection();

		$invoices = [];
		$letterings = [];

		foreach($cOperationSupplier as $eOperation) {

			$hash = $eOperation['hash'];

			$invoices[$hash] ??= ['amount' => 0.0, 'groups' => [], 'paymentDate' => NULL];
			$invoices[$hash]['amount'] -= $eOperation->getSignedAmount();
			$invoices[$hash]['paymentDate'] ??= $eOperation['paymentDate'];

			if($eOperation['lettering'] !== NULL) {

				$key = \journal\LetteringLib::getGroupKey($eFinancialYear['id'], $eOperation['lettering'], $eOperation['accountLabel'], $eOperation['thirdParty']->empty() ? NULL : $eOperation['thirdParty']['id']);

				$invoices[$hash]['groups'][$key] = TRUE;
				$letterings[$eOperation['lettering']] = TRUE;

			}

		}

		$groups = self::getGroups($eFinancialYear, array_keys($letterings));

		$paid = [];

		foreach($pieces as $hash => $piece) {

			if(array_key_exists($hash, $invoices) === FALSE) {
				$paid[$hash] = $isWithin($piece['date']) ? 1.0 : 0.0;
				continue;
			}

			$invoice = $invoices[$hash];

			if(round($invoice['amount'], 2) === 0.0) {
				$paid[$hash] = 0.0;
				continue;
			}

			if($invoice['groups'] === []) {
				$paid[$hash] = $isWithin($invoice['paymentDate'] ?? $piece['paymentDate']) ? 1.0 : 0.0;
				continue;
			}

			$amountPaid = 0.0;

			foreach(array_keys($invoice['groups']) as $key) {

				$group = $groups[$key] ?? NULL;

				if($group === NULL or $group['invoices'] <= 0.0) {
					continue;
				}

				$settled = array_sum(array_map(
					fn(array $settlement) => $isWithin($settlement['date']) ? $settlement['amount'] : 0.0,
					$group['settlements']
				));

				// La part de la pièce dans les factures du groupe : un règlement qui solde deux factures se partage, et un
				// avoir, de montant négatif, prend la même part que les factures qu'il réduit
				$amountPaid += $settled * $invoice['amount'] / $group['invoices'];

			}

			$paid[$hash] = min(1.0, max(0.0, $amountPaid / $invoice['amount']));

		}

		return $paid;

	}

	/**
	 * Ce que les règlements de l'exercice versent, entre deux dates, sur les dettes fournisseurs reprises en à-nouveaux,
	 * par tiers : chaque à-nouveau 401 lettré prend sa part des règlements de son groupe.
	 *
	 * @param array $thirdParties identifiants des tiers lus
	 * @param ?string $from première date comptée, NULL pour tous les règlements d'avant `$to`
	 * @return array [id du tiers => montant réglé]
	 */
	public static function getPaidFromOpening(\financialYear\FinancialYear $eFinancialYear, array $thirdParties, ?string $from, string $to): array {

		if($thirdParties === []) {
			return [];
		}

		$cOperationOpening = \journal\Operation::model()
			->select(['lettering', 'accountLabel', 'thirdParty', 'type', 'amount'])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', self::SUPPLIER_CLASS.'%')
			->whereIsOpening(TRUE)
			->whereThirdParty('IN', $thirdParties)
			->whereLettering('!=', NULL)
			->getCollection();

		if($cOperationOpening->empty()) {
			return [];
		}

		$groups = self::getGroups($eFinancialYear, array_values(array_unique($cOperationOpening->getColumn('lettering'))));

		$paid = [];

		foreach($cOperationOpening as $eOperation) {

			$key = \journal\LetteringLib::getGroupKey($eFinancialYear['id'], $eOperation['lettering'], $eOperation['accountLabel'], $eOperation['thirdParty']['id']);
			$group = $groups[$key] ?? NULL;

			if($group === NULL or $group['invoices'] <= 0.0) {
				continue;
			}

			$settled = array_sum(array_map(
				fn(array $settlement) => (($from === NULL or $settlement['date'] >= $from) and $settlement['date'] <= $to) ? $settlement['amount'] : 0.0,
				$group['settlements']
			));

			$thirdParty = $eOperation['thirdParty']['id'];
			$paid[$thirdParty] = ($paid[$thirdParty] ?? 0.0) + $settled * (-$eOperation->getSignedAmount()) / $group['invoices'];

		}

		return $paid;

	}

	/**
	 * Les groupes lettrés des comptes fournisseurs de l'exercice : le total de leurs factures et chacun de leurs
	 * règlements, avec sa date. Les lignes 401 se lisent par pièce : une pièce qui crédite le compte est une facture,
	 * à-nouveau compris ; une pièce qui le débite est un règlement, sauf quand elle crédite aussi une charge (classe 6),
	 * ce qui en fait un avoir, qui réduit les factures du groupe. Un à-nouveau débiteur n'est ni l'un ni l'autre.
	 *
	 * @return array [clé de `getGroupKey()` => ['invoices' => float, 'settlements' => [['date', 'amount']]]]
	 */
	private static function getGroups(\financialYear\FinancialYear $eFinancialYear, array $letterings): array {

		if($letterings === []) {
			return [];
		}

		// L'index [financialYear, lettering] porte la lecture, le compte se vérifie ensuite ligne à ligne
		$cOperationGroup = \journal\Operation::model()
			->select(['id', 'hash', 'lettering', 'accountLabel', 'thirdParty', 'type', 'amount', 'date', 'isOpening'])
			->whereFinancialYear($eFinancialYear)
			->whereLettering('IN', $letterings)
			->getCollection();

		$pieces = [];

		foreach($cOperationGroup as $eOperation) {

			if(str_starts_with($eOperation['accountLabel'], self::SUPPLIER_CLASS) === FALSE) {
				continue;
			}

			$key = \journal\LetteringLib::getGroupKey($eFinancialYear['id'], $eOperation['lettering'], $eOperation['accountLabel'], $eOperation['thirdParty']->empty() ? NULL : $eOperation['thirdParty']['id']);
			$piece = $key.'|'.($eOperation['hash'] ?? 'operation-'.$eOperation['id']);

			$pieces[$piece] ??= ['key' => $key, 'hash' => $eOperation['hash'], 'date' => $eOperation['date'], 'isOpening' => $eOperation['isOpening'], 'credit' => 0.0];
			$pieces[$piece]['credit'] -= $eOperation->getSignedAmount();

		}

		$hashesDebit = array_values(array_unique(array_filter(array_map(
			fn(array $piece) => ($piece['credit'] < 0.0 and $piece['isOpening'] === FALSE) ? $piece['hash'] : NULL,
			$pieces
		))));

		$creditNotes = [];

		if($hashesDebit !== []) {

			$creditNotes = \journal\Operation::model()
				->select(['hash'])
				->whereFinancialYear($eFinancialYear)
				->whereHash('IN', $hashesDebit)
				->whereType(\journal\Operation::CREDIT)
				->whereAccountLabel('LIKE', \account\AccountSetting::CHARGE_ACCOUNT_CLASS.'%')
				->getCollection()
				->getColumn('hash');

		}

		$groups = [];

		foreach($pieces as $piece) {

			$groups[$piece['key']] ??= ['invoices' => 0.0, 'settlements' => []];

			if($piece['credit'] > 0.0 or ($piece['credit'] < 0.0 and in_array($piece['hash'], $creditNotes, TRUE))) {
				$groups[$piece['key']]['invoices'] += $piece['credit'];
			} else if($piece['credit'] < 0.0 and $piece['isOpening'] === FALSE) {
				$groups[$piece['key']]['settlements'][] = ['date' => $piece['date'], 'amount' => -$piece['credit']];
			}

		}

		return $groups;

	}

}
?>
