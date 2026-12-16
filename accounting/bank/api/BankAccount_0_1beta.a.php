<?php
namespace bank;

/**
 * Pas de suppression : BankAccountLib::delete() emporte avec le compte tous ses mouvements et tous
 * ses imports. Le produit ne l'ouvre que depuis l'écran du compte, derrière une confirmation, ce
 * qu'un appel HTTP n'a pas.
 */
class BankAccount_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'bank';

	public function __construct() {

		$this->list(
			'bankAccountList',
			[
				'?status' => BankAccount::getValidator('status'),
			]
		);

		$this->create('bankAccount');
		$this->read('bankAccount/{id}');
		$this->update('bankAccount/{id}');

		$this->element(
			'bank\BankAccount',
			fn() => [
				'id',
				'description', 'accountNumber', 'isDefault', 'status',
				'bankName', 'balance', 'balanceUpdate'
			],
			[
				'bankName' => fn(\ApiData $data, BankAccount $e) => $e['aspspName'],
				'balance' => fn(\ApiData $data, BankAccount $e) => $e['enableBankingBalance'],
				'balanceUpdate' => fn(\ApiData $data, BankAccount $e) => $e['enableBankingBalanceLastUpdate'],
			]
		);

	}

	public function getList(\ApiData $data): BankAccountModel {

		return $this->getNewModel($data)
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'));

	}

	public function getNewModel(\ApiData $data): BankAccountModel {
		return new BankAccountModel();
	}

	public function getNewElement(\ApiData $data): BankAccount {
		return new BankAccount();
	}

}
?>
