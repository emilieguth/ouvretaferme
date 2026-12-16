<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'Le réglage « Le contenu du panier » de chaque AMAP, l\'arrêt de cet e-mail choisi par un adhérent sur une souscription, et l\'heure d\'envoi du contenu de chaque producteur, sur la base commune et la démonstration';

	private const COLUMNS = [
		['amapConfiguration', 'remindContent'],
		['amapSubscription', 'remindContent'],
		['amapDistributionHolder', 'contentEmailedAt']
	];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(self::COLUMNS as [$table, $column]) {

				if(\data\SchemaLib::hasColumn($base, $table, $column)) {
					return FALSE;
				}

			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore une de ces colonnes l'écrit à chaque création.
		if(
			\amap\Configuration::model()->hasProperty('remindContent') or
			\amap\Subscription::model()->hasProperty('remindContent') or
			\amap\DistributionHolder::model()->hasProperty('contentEmailedAt')
		) {
			throw new \Exception('amap still declares remindContent or contentEmailedAt, nothing is dropped');
		}

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapConfiguration', 'remindContent')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`amapConfiguration` DROP COLUMN `remindContent`, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'amapSubscription', 'remindContent')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`amapSubscription` DROP COLUMN `remindContent`, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'amapDistributionHolder', 'contentEmailedAt')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`amapDistributionHolder` DROP COLUMN `contentEmailedAt`, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
