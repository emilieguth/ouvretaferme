<?php
return new class extends \data\UpgradeLib {

	/*
	 * Deux familles de comptes du plan générique association ne désignent plus de compte de TVA, comme dans les plans agricole
	 * et général, qui n'en désignent aucun :
	 * - les comptes de personnel (64), liés au 44566. Un salaire et une cotisation sociale ne paient ni une livraison ni une
	 *   prestation d'un assujetti (CGI, art. 256 A ; CGI, art. 256) : aucun compte de TVA ne leur revient. Le compte lié
	 *   donnait à la saisie le taux du 44566 sur 647 et 648, que la classe 6 range en TVA déductible ;
	 * - les produits de cession d'immobilisations (757), liés au 44571. La cession est exonérée ou taxable selon que le bien
	 *   a ouvert droit à déduction à son achat (article 261 du CGI, 3, 1° a), ce que seule la structure sait : le compte lié
	 *   donnait à la saisie le taux du 44571, que la règle du compte ne remet plus à zéro (`AccountUi::getAutocomplete()`).
	 *
	 * Seul le plan générique est repris, celui que copie un exercice neuf et que lit une structure sans exercice
	 * (`AccountLib::askAll()`). Le plan d'un exercice déjà ouvert vit dans la base de sa structure et ne change pas ici.
	 *
	 * Le script vit dans son package, que `data/upgrade` ne lit que là où il est installé (`UpgradeLib::getDirectories()`) ;
	 * la garde de `check()` le redit.
	 */

	public function check(): bool {

		if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
			return TRUE;
		}

		return $this->getRemaining()->empty();

	}

	public function run(): void {

		if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
			return;
		}

		$cGenericAccount = $this->getRemaining();

		foreach($cGenericAccount as $eGenericAccount) {

			$fw = new \FailWatch();

			$eGenericAccount->build(['vatClass'], ['vatClass' => NULL]);

			$fw->validate();

			\company\GenericAccountLib::update($eGenericAccount, ['vatClass']);

		}

		echo 'Plan générique association : '.$cGenericAccount->count().' compte(s) détaché(s) du compte de TVA'."\n";

	}

	private function getRemaining(): \Collection {

		return \company\GenericAccount::model()
			->select(['id', 'class', 'vatClass'])
			->whereType(\company\GenericAccount::ASSOCIATION)
			->or(
				fn() => $this->whereClass('LIKE', '64%'),
				fn() => $this->whereClass('LIKE', \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS.'%'),
			)
			->whereVatClass('!=', NULL)
			->getCollection();

	}

};
?>
