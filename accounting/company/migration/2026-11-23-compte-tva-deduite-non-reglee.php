<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le compte 44585 « TVA déduite sur facture non réglée », subdivision du 4458 (PCG art. 1131-1), entre au dernier plan
	 * générique agricole et au dernier plan général, ceux que lit un exercice neuf (`PlanLib::getLastByType()`). Le plan
	 * association ne porte aucun sous-compte du 4458 et reste tel quel. Les plans des exercices existants le reçoivent par
	 * `MigrateLib::do324`, qui porte lui-même libellé et attributs et ne dépend donc pas de l'ordre entre les deux.
	 *
	 * Le script vit dans son package, que `data/upgrade` ne lit que là où il est installé
	 * (`UpgradeLib::getDirectories()`) ; la garde de `check()` le redit.
	 */

	public function check(): bool {

		if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
			return TRUE;
		}

		foreach([\company\Plan::AGRICULTURAL, \company\Plan::GENERAL] as $type) {

			$ePlan = \company\PlanLib::getLastByType($type);

			if($ePlan->notEmpty() and $this->exists($ePlan) === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
			return;
		}

		foreach([\company\Plan::AGRICULTURAL, \company\Plan::GENERAL] as $type) {

			$ePlan = \company\PlanLib::getLastByType($type);

			if($ePlan->empty() or $this->exists($ePlan)) {
				continue;
			}

			$fw = new \FailWatch();

			$eGenericAccount = new \company\GenericAccount();
			$eGenericAccount->build(['class', 'description', 'type'], [
				'class' => \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS,
				'description' => 'TVA déduite sur facture non réglée',
				'type' => $type,
			]);
			$eGenericAccount['plan'] = $ePlan;

			$fw->validate();

			\company\GenericAccountLib::create($eGenericAccount);

			echo 'Plan générique '.$type.' : '.\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS.' créé'."\n";

		}

	}

	private function exists(\company\Plan $ePlan): bool {

		return \company\GenericAccount::model()
			->wherePlan($ePlan)
			->whereClass(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS)
			->exists();

	}

};
?>
