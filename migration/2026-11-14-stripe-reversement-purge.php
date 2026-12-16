<?php
return new class extends \data\UpgradeLib {

	/*
	 * Ce que le code ne sait plus traiter depuis le retrait du compte de reversement : les demandes en file des deux
	 * actions retirées de la crontab, et le réglage de notification du compte, que l'écran des réglages ne propose plus.
	 */
	private const ACTIONS = "'notification.payment-express', 'payment.stripe-reversal'";
	private const SETTING = '\'$."payment-express"\'';

	public function check(): bool {

		$database = \structure\Structure::model()->pdo();

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasTable($base, 'queueTask') and
				(int)$database->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`queueTask` WHERE action IN ('.self::ACTIONS.')') > 0
			) {
				return FALSE;
			}

			if(
				\data\SchemaLib::hasTable($base, 'structureMember') and
				(int)$database->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`structureMember` WHERE JSON_CONTAINS_PATH(notifications, \'one\', '.self::SETTING.')') > 0
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'queueTask')) {
				\data\SchemaLib::exec('DELETE FROM `'.$base.'`.`queueTask` WHERE action IN ('.self::ACTIONS.')');
			}

			if(\data\SchemaLib::hasTable($base, 'structureMember')) {
				\data\SchemaLib::exec('UPDATE `'.$base.'`.`structureMember` SET notifications = JSON_REMOVE(notifications, '.self::SETTING.') WHERE JSON_CONTAINS_PATH(notifications, \'one\', '.self::SETTING.')');
			}

		}

	}

};
?>
