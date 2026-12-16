<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le 601 du plan générique agricole désigne le 44566, comme ses voisins 6011, 6019, 602 et 604 à 609, et comme le 601
	 * des plans association et général. Sans lui, un sous-compte créé nu sous le 601 ne trouve aucun compte de TVA en
	 * remontant les classes (`AccountLib::getVatClassForClass()`) : l'import FEC laisse alors la TVA de ses achats sans
	 * contrepartie, et la déclaration ne la compte pas (`VatLib::getForCheck()`). Le 60 reste sans compte de TVA, il
	 * couvre aussi les 603 de variation de stock.
	 *
	 * Seul le dernier plan agricole est touché, celui que lit un exercice neuf (`PlanLib::getLastByType()`), et seulement
	 * si son 601 n'a encore aucun compte de TVA. Les plans des exercices ouverts et celui du dernier exercice de chaque
	 * base le reçoivent par la migration du même lot dans `MigrateLib`.
	 */

	public function check(): bool {

		return $this->getRemaining()->empty();

	}

	public function run(): void {

		$eGenericAccount = $this->getRemaining();

		if($eGenericAccount->empty()) {
			return;
		}

		$fw = new \FailWatch();

		$eGenericAccount->build(['vatClass'], ['vatClass' => '44566']);

		$fw->validate();

		\company\GenericAccountLib::update($eGenericAccount, ['vatClass']);

		echo 'Plan générique '.$eGenericAccount['type'].' : '.$eGenericAccount['class'].' rattaché au 44566'."\n";

	}

	private function getRemaining(): \company\GenericAccount {

		if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
			return new \company\GenericAccount();
		}

		$ePlan = \company\PlanLib::getLastByType(\company\Plan::AGRICULTURAL);

		if($ePlan->empty()) {
			return new \company\GenericAccount();
		}

		return \company\GenericAccount::model()
			->select(\company\GenericAccount::getSelection())
			->wherePlan($ePlan)
			->whereClass('601')
			->whereVatClass(NULL)
			->get();

	}

};
?>
