<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les libellés des plans génériques association et agricole qui disaient autre chose que le règlement dont le compte
	 * vient : 461 et 466 de l'association étaient inversés. Les plans des exercices ouverts les reçoivent par la
	 * migration du même lot dans `MigrateLib`, qui porte elle-même ses libellés.
	 *
	 * Un libellé ne change que s'il est encore celui qui a été livré.
	 */

	private const array LABELS = [
		\company\Plan::AGRICULTURAL => [
			['131', 'Subventions d’investissement', 'Subventions d\'investissement octroyées'],
			['139', 'Amortissement des subventions d\'investissement inscrites au résultat', 'Subventions d\'investissement inscrites au compte de résultat'],
			['231', 'Constructions en cours', 'Immobilisations corporelles en cours'],
			['606', 'Fournitures non stockables - eau, énergie', 'Achats non stockés de fournitures'],
		],
		\company\Plan::ASSOCIATION => [
			['10', 'Capital et réserves', 'Fonds propres et réserves'],
			['131', 'Subventions d’équipement', 'Subventions d\'investissement octroyées'],
			['139', 'Subventions inscrites au compte de résultat', 'Subventions d\'investissement inscrites au compte de résultat'],
			['15', 'Provisions pour risques et charges', 'Provisions'],
			['41', 'Clients et comptes rattachés', 'Clients, adhérents, usagers et comptes rattachés'],
			['45', 'Groupe, communautés d\'exploitation et associés', 'Confédération, fédération, union, entités affiliées'],
			['461', 'Dettes des legs ou donations', 'Créances reçues par legs ou donations'],
			['466', 'Créances reçues par legs ou donations', 'Dettes des legs ou donations'],
			['468', 'Divers comptes créditeurs et charges à payer', 'Divers charges à payer et produits à recevoir'],
			['7542', 'Mécénat', 'Mécénats'],
			['7891', 'Utilisations des fonds reportés', 'Utilisations de fonds reportés'],
			['7894', 'Utilisations des fonds dédiés sur subventions', 'Utilisations des fonds dédiés sur subventions d\'exploitation'],
		],
	];

	public function check(): bool {

		return $this->getRemaining() === [];

	}

	public function run(): void {

		foreach($this->getRemaining() as [$eGenericAccount, $description]) {

			$fw = new \FailWatch();

			$eGenericAccount->build(['description'], ['description' => $description]);

			$fw->validate();

			\company\GenericAccountLib::update($eGenericAccount, ['description']);

			echo 'Plan générique '.$eGenericAccount['type'].' : '.$eGenericAccount['class'].' corrigé'."\n";

		}

	}

	private function getRemaining(): array {

		if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
			return [];
		}

		$remaining = [];

		foreach(self::LABELS as $type => $labels) {

			$ePlan = \company\PlanLib::getLastByType($type);

			if($ePlan->empty()) {
				continue;
			}

			$cGenericAccount = \company\GenericAccount::model()
				->select(\company\GenericAccount::getSelection())
				->wherePlan($ePlan)
				->whereClass('IN', array_column($labels, 0))
				->getCollection(index: 'class');

			foreach($labels as [$class, $descriptionDelivered, $description]) {

				if(
					$cGenericAccount->offsetExists($class) and
					$cGenericAccount[$class]['description'] === $descriptionDelivered
				) {
					$remaining[] = [$cGenericAccount[$class], $description];
				}

			}

		}

		return $remaining;

	}

};
?>
