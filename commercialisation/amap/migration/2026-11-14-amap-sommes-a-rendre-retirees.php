<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'La table des sommes que le producteur d\'une AMAP rend à un adhérent, sur la base commune et la démonstration';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'amapSubscriptionRefund')) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un code qui déclare encore l'entité lit et écrit encore la table : elle part après lui.
		if(class_exists('amap\SubscriptionRefundModel')) {
			throw new \Exception('amap still declares SubscriptionRefund, nothing is dropped');
		}

		// Aucun geste n'écrit plus dans cette table : une ligne serait une somme encore due, que rien ne
		// montrerait plus. Toutes les bases sont lues avant le premier DROP, qui ne se reprendrait pas.
		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasTable($base, 'amapSubscriptionRefund') and
				\data\SchemaLib::countRows($base, 'amapSubscriptionRefund') > 0
			) {
				throw new \Exception('amapSubscriptionRefund still has rows in '.$base.', nothing is dropped');
			}

		}

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'amapSubscriptionRefund')) {
				\data\SchemaLib::exec('DROP TABLE `'.$base.'`.`amapSubscriptionRefund`');
			}

		}

	}

};
?>
