<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les comptes 68725 et 78725 « Amortissements dérogatoires », subdivisions du 6872 et du 7872, où la clôture et la
	 * sortie d'une immobilisation écrivent la dotation et la reprise du dérogatoire (PCG, art. 1221-68 et 1222-78). Ils
	 * entrent au dernier plan générique de chaque type qui ne les a pas, celui que lit un exercice neuf
	 * (`PlanLib::getLastByType()`) et celui où l'écriture réelle va chercher un compte absent du plan de l'exercice
	 * (`AccountLib::getOrCreateFromGeneric()`). Les plans des exercices existants ne sont pas touchés : la première écriture
	 * du dérogatoire y crée le compte qui manque.
	 *
	 * Le script vit dans son package, que `data/upgrade` ne lit que là où il est installé
	 * (`UpgradeLib::getDirectories()`) ; la garde de `check()` le redit.
	 */

	const ACCOUNTS = [
		\account\AccountSetting::EXCESS_AMORTIZATION_CHARGE_CLASS => 'Amortissements dérogatoires',
		\account\AccountSetting::EXCESS_AMORTIZATION_RECOVERY_CLASS => 'Amortissements dérogatoires',
	];

	public function check(): bool {

		if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
			return TRUE;
		}

		foreach([\company\Plan::AGRICULTURAL, \company\Plan::ASSOCIATION, \company\Plan::GENERAL] as $type) {

			$ePlan = $this->getLastPlan($type);

			if($ePlan->empty()) {
				continue;
			}

			foreach(array_keys(self::ACCOUNTS) as $class) {
				if($this->exists($ePlan, $class) === FALSE) {
					return FALSE;
				}
			}

		}

		return TRUE;

	}

	public function run(): void {

		if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
			return;
		}

		foreach([\company\Plan::AGRICULTURAL, \company\Plan::ASSOCIATION, \company\Plan::GENERAL] as $type) {

			$ePlan = \company\PlanLib::getLastByType($type);

			if($ePlan->empty()) {
				continue;
			}

			foreach(self::ACCOUNTS as $class => $description) {

				if($this->exists($ePlan, $class)) {
					continue;
				}

				$fw = new \FailWatch();

				$eGenericAccount = new \company\GenericAccount();
				$eGenericAccount->build(['class', 'description', 'type'], [
					'class' => $class,
					'description' => $description,
					'type' => $type,
				]);
				$eGenericAccount['plan'] = $ePlan;

				$fw->validate();

				\company\GenericAccountLib::create($eGenericAccount);

				echo 'Plan générique '.$type.' : '.$class.' créé'."\n";

			}

		}

	}

	/**
	 * Le plan que rend `PlanLib::getLastByType()`, lu par les seules colonnes que `check()` nomme : `data/upgrade`
	 * rappelle `check()` avec le code du jour, et la sélection complète du module lèverait sur une base en retard
	 * d'une colonne posée plus tard. Une base sans ces colonnes n'a pas de plan à compléter.
	 */
	private function getLastPlan(string $type): \company\Plan {

		$base = \company\Plan::model()->getDatabase();

		foreach(['id', 'type', 'year'] as $column) {
			if(\data\SchemaLib::hasColumn($base, 'companyPlan', $column) === FALSE) {
				return new \company\Plan();
			}
		}

		return \company\Plan::model()
			->select(['id'])
			->whereType($type)
			->sort(['year' => SORT_DESC])
			->get();

	}

	private function exists(\company\Plan $ePlan, string $class): bool {

		return \company\GenericAccount::model()
			->wherePlan($ePlan)
			->whereClass($class)
			->exists();

	}

};
?>
