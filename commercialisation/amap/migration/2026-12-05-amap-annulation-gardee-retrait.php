<?php
return new class extends \data\UpgradeLib {

	/**
	 * Le bureau ne règle plus une annulation que le producteur a refusée : le refus clôt la demande,
	 * et `amapSubscriptionRequest.settledAt` et `settledBy`, que seuls ses deux gestes écrivaient, ne
	 * sont plus déclarés par le modèle. Le script les retire.
	 *
	 * Rien ne se perd : le script refuse tant que le modèle déployé déclare une des deux colonnes, ou
	 * qu'une ligne porte encore `settledAt`, une annulation réglée par le bureau dont la trace partirait.
	 */
	const IRREVERSIBLE = 'les colonnes settledAt et settledBy de amapSubscriptionRequest, vides, que plus rien n\'écrit ni ne lit';

	const COLUMNS = ['settledAt', 'settledBy'];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(self::COLUMNS as $column) {

				if(\data\SchemaLib::hasColumn($base, 'amapSubscriptionRequest', $column)) {
					return FALSE;
				}

			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore une colonne la lit à chaque lecture d'une demande.
		foreach(self::COLUMNS as $column) {

			if(\amap\SubscriptionRequest::model()->hasProperty($column)) {
				throw new \Exception('amap\SubscriptionRequest still declares '.$column.', nothing is dropped');
			}

		}

		$database = \amap\SubscriptionRequest::model()->pdo();

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'amapSubscriptionRequest', 'settledAt') and
				(int)$database->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`amapSubscriptionRequest` WHERE `settledAt` IS NOT NULL') > 0
			) {
				throw new \Exception($base.'.amapSubscriptionRequest still has settled requests, nothing is dropped');
			}

		}

		foreach($this->getBases() as $base) {

			$drops = [];

			foreach(self::COLUMNS as $column) {

				if(\data\SchemaLib::hasColumn($base, 'amapSubscriptionRequest', $column)) {
					$drops[] = 'DROP COLUMN `'.$column.'`';
				}

			}

			if($drops !== []) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`amapSubscriptionRequest` '.implode(', ', $drops).', ALGORITHM=INSTANT');
			}

		}

	}

};
?>
