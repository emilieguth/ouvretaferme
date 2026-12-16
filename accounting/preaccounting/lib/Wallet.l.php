<?php
namespace preaccounting;

class WalletLib {

	public static function getForAccounting(\structure\Structure $eStructure, \Search $search, bool $forImport = FALSE) {

		return self::filterForAccounting($eStructure, $search, $forImport)
			->select(\payment\Wallet::getSelection() + [
				'cashflow' => \bank\Cashflow::getSelection(),
				'customer' => \selling\Customer::getSelection(),
				'payment' => \payment\Payment::getSelection(),
				'invoice' => \selling\InvoiceElement::getSelection() + [
					'customer' => ['legalName', 'name', 'type']
				],
				'sale' => ['document', 'deliveredAt', 'priceIncludingVat', 'customer' => ['legalName', 'name', 'type']],
				'reconciliation' => \bank\Reconciliation::model()
					->select(\bank\Reconciliation::getSelection())
					->delegateElement('wallet',)
			])
			->getCollection();

	}

	/**
	 * Les wallets importés sont :
	 * - IN_PAYMENT / OUT_PAYMENT uniquement s'ils viennent de la banque (Cashflow)
	 * - IN_GIFT_VOUCHER / IN_MANUAL / OUT_MANUAL sans restriction
	 * - aucun OUT_SALE ni OUT_INVOICE (import via l'entrée dans Payment)
	 * + la date de création est la date de référence.
	 */
	public static function filterForAccounting(\structure\Structure $eStructure, \Search $search, bool $forImport): \payment\WalletModel {

		if($forImport) {

			\payment\Wallet::model()->where(new \Sql('m1.accountingHash IS NULL'));

		}

		$walletIds = self::getIdsForPeriod($eStructure, $search->get('from'), $search->get('to'));
		$walletIdsReconciliated = self::getReconciliatedIds($walletIds);

		return \payment\Wallet::model()
			->whereStructure($eStructure)
			->where('m1.id', 'IN', $walletIds)
			->or(
				fn() => $this
					->where(new \Sql('m1.source IN ("'.join('", "', [\payment\Wallet::IN_PAYMENT, \payment\Wallet::OUT_PAYMENT]).'")'))
					->where('m1.id', 'IN', $walletIdsReconciliated),
				fn() => $this->where(new \Sql('m1.source IN ("'.join('", "', [\payment\Wallet::IN_GIFT_VOUCHER, \payment\Wallet::IN_MANUAL, \payment\Wallet::OUT_MANUAL]).'")'))
			)
		;

	}

	/**
	 * Identifiants des cagnottes d'une structure sur une période, datées comme getMonthsForPeriod().
	 */
	public static function getIdsForPeriod(\structure\Structure $eStructure, string $from, string $to): array {

		return array_keys(self::getMonthsForPeriod($eStructure, $from, $to));

	}

	/**
	 * Le mois de chaque cagnotte d'une structure sur une période, par identifiant : celui du rapprochement
	 * bancaire quand la cagnotte en a un, celui de sa création sinon. C'est le mois où l'écran et l'import
	 * la prennent, et où la synthèse la compte.
	 *
	 * Le rapprochement vit dans la base de la structure et la cagnotte dans la base commune : les
	 * deux ne se joignent jamais. Chaque liste se lit bornée par la période, jamais par
	 * l'historique : les rapprochements datés dedans, les cagnottes créées dedans, et parmi ces
	 * dernières celles qu'un rapprochement date ailleurs. La création est un horodatage : le dernier
	 * jour de la période se lit jusqu'à sa dernière seconde.
	 *
	 * @return array<int, string>
	 */
	public static function getMonthsForPeriod(\structure\Structure $eStructure, string $from, string $to): array {

		$mReconciliation = \bank\Reconciliation::model();

		$cReconciliation = $mReconciliation
			->select(['wallet', 'paidAt'])
			->where('wallet IS NOT NULL')
			->where('paidAt BETWEEN '.$mReconciliation->format($from).' AND '.$mReconciliation->format($to))
			->getCollection();

		$months = [];

		foreach($cReconciliation as $eReconciliation) {
			$months[$eReconciliation['wallet']['id']] = substr($eReconciliation['paidAt'], 0, 7);
		}

		$mWallet = new \payment\WalletModel();

		$cWalletCreated = $mWallet
			->select(['id', 'createdAt'])
			->whereStructure($eStructure)
			->where('createdAt BETWEEN '.$mWallet->format($from).' AND '.$mWallet->format($to.' 23:59:59'))
			->getCollection();

		$walletIdsReconciliated = self::getReconciliatedIds($cWalletCreated->getIds());

		foreach($cWalletCreated as $eWallet) {

			if(in_array($eWallet['id'], $walletIdsReconciliated, TRUE) === FALSE) {
				$months[$eWallet['id']] = substr($eWallet['createdAt'], 0, 7);
			}

		}

		return $months;

	}

	/**
	 * Parmi des cagnottes données, celles qu'un rapprochement bancaire porte, importé en comptabilité
	 * ou jamais importé si $imported le demande.
	 */
	public static function getReconciliatedIds(array $walletIds, ?bool $imported = NULL): array {

		if($walletIds === []) {
			return [];
		}

		return \bank\Reconciliation::model()
			->whereWallet('IN', $walletIds)
			->where('accountingHash IS NOT NULL', if: $imported === TRUE)
			->where('accountingHash IS NULL', if: $imported === FALSE)
			->getColumn('wallet')
			->getIds();

	}

	public static function setImported(\payment\Wallet $eWallet, string $hash) {

		if($eWallet->exists() === FALSE) {
			throw new \NotExpectedAction();
		}

		\payment\Wallet::model()->update($eWallet, ['accountingHash' => $hash]);

	}

}
