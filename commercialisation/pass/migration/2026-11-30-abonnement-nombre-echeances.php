<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le nombre d'échéances choisi à la souscription, que la résiliation ne réduit pas quand elle retire des échéances
	 * (`\pass\PaymentLib::truncate()`). Repris du nombre de lignes de `passPayment` : aucun abonnement n'est encore
	 * résilié par ce code, aucune échéance n'a donc été retirée, et le compte est celui de la souscription. Un abonnement
	 * sans échéance a été réglé en une fois, la valeur par défaut.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'pass', 'payments') === FALSE) {
				return FALSE;
			}

			if($this->countMissing($base) > 0) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'pass', 'payments') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`pass` ADD COLUMN `payments` tinyint unsigned NOT NULL DEFAULT 1 AFTER `deliveries`, ALGORITHM=INSTANT');
			}

			\data\SchemaLib::exec('UPDATE `'.$base.'`.`pass` p JOIN (SELECT `pass`, COUNT(*) AS n FROM `'.$base.'`.`passPayment` GROUP BY `pass`) c ON c.`pass` = p.`id` SET p.`payments` = c.n WHERE p.`payments` = 1 AND c.n > 1');

		}

	}

	// Les abonnements réglés en plusieurs fois dont le nombre d'échéances n'est pas encore repris
	private function countMissing(string $base): int {

		return (int)\structure\Structure::model()->pdo()->select('SELECT COUNT(*) FROM `'.$base.'`.`pass` p JOIN (SELECT `pass`, COUNT(*) AS n FROM `'.$base.'`.`passPayment` GROUP BY `pass`) c ON c.`pass` = p.`id` WHERE p.`payments` = 1 AND c.n > 1')->fetchColumn();

	}

};
?>
