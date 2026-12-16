<?php
namespace account;

class Account_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'entries';

	public function __construct() {

		$this->list(
			'accountList',
			[
				'financialYear' => Account::getValidator('financialYear'),
				'?status' => Account::getValidator('status'),
			]
		);

		$this->create('account');
		$this->read('account/{id}');
		$this->update('account/{id}');

		$this->delete('account/{id}');

		$this->element(
			'account\Account',
			fn() => array_merge(
				[
					'id',
					'class', 'description', 'visible', 'custom', 'journalCode', 'vatClass', 'vatRate', 'thirdParty', 'status', 'financialYear'
				],
				Account::isAncillaryWritable() ? ['incomeCategory'] : []
			)
		);

	}

	public function getList(\ApiData $data): AccountModel {

		return $this->getNewModel($data)
			->whereFinancialYear(fn() => $data->get('financialYear'))
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'));

	}

	public function getNewModel(\ApiData $data): AccountModel {
		return new AccountModel();
	}

	public function getNewElement(\ApiData $data): Account {
		return new Account();
	}

}
?>