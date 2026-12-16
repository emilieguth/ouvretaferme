<?php
namespace taxReturn;

class SubsidiaryLib extends SubsidiaryCrud {

	/**
	 * Les comptes des titres qu'une structure détient dans d'autres sociétés : les titres de participation (261) et
	 * les autres formes de participation (266), que le 2033-G détaille société par société.
	 */
	const ACCOUNTS = [\account\AccountSetting::PARTICIPATING_INTERESTS_CLASS, '266'];

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return [
			'legalCategory', 'legalName', 'siren', 'share', 'shares',
			'street1', 'street2', 'postcode', 'city', 'country',
		];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return self::getPropertiesCreate($origin);
	}

	public static function getByFinancialYear(\financialYear\FinancialYear $eFinancialYear): \Collection {

		return Subsidiary::model()
			->select(Subsidiary::getSelection() + [
				'country' => ['name'],
			])
			->whereFinancialYear($eFinancialYear)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Les soldes des comptes de titres quand aucune filiale n'est saisie, indexés par compte. Un titre de participation
	 * ne dit pas à lui seul une filiale à déclarer, qui ne l'est qu'à partir de 10 % du capital (notice 2033 de 2026) :
	 * l'écart se signale, il ne bloque pas.
	 */
	public static function getMissingGap(array $balances, \Collection $cSubsidiary): array {

		if($cSubsidiary->notEmpty()) {
			return [];
		}

		$gap = [];

		foreach($balances as $accountLabel => $balance) {

			foreach(self::ACCOUNTS as $account) {
				if(str_starts_with((string)$accountLabel, $account)) {
					$gap[(string)$accountLabel] = $balance;
				}
			}

		}

		return $gap;

	}

	public static function update(Subsidiary $e, array $properties): void {

		$e['updatedAt'] = new \Sql('NOW()');
		$e['updatedBy'] = \user\ConnectionLib::getOnline();

		parent::update($e, array_merge($properties, ['updatedAt', 'updatedBy']));

	}

	public static function copyFromPrevious(\financialYear\FinancialYear $eFinancialYearSource, \financialYear\FinancialYear $eFinancialYear): void {

		$cSubsidiary = Subsidiary::model()
			->select(Subsidiary::getSelection())
			->whereFinancialYear($eFinancialYearSource)
			->sort(['id' => SORT_ASC])
			->getCollection();

		foreach($cSubsidiary as $eSubsidiarySource) {

			$eSubsidiary = new Subsidiary(array_diff_key($eSubsidiarySource->getArrayCopy(), array_flip(['id', 'financialYear', 'createdAt', 'createdBy', 'updatedAt', 'updatedBy'])));
			$eSubsidiary['financialYear'] = $eFinancialYear;

			self::create($eSubsidiary);

		}

	}

}
?>
