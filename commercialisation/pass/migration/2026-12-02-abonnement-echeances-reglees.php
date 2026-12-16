<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les échéances qu'une résiliation ou une livraison annulée a retirées ou réduites alors qu'elles étaient réglées :
	 * la troncature ramenait les échéances au dû sans regarder ce que la souscription avait reçu. Un abonnement réglé en
	 * plusieurs fois est abimé quand ses échéances font moins que le reçu de sa souscription, borné au prix, les
	 * règlements comptés dans la structure de l'abonnement. La reprise de chacun passe par `\pass\PaymentLib::restore()`,
	 * qui refait le test sous le verrou de l'abonnement.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if($this->getDamaged($base) !== []) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			foreach($this->getDamaged($base) as $id) {
				\pass\PaymentLib::restore(new \pass\Pass(['id' => $id]));
			}

		}

	}

	/**
	 * Les identifiants des abonnements abimés, la même sélection pour le contrôle et la reprise.
	 *
	 * @return int[]
	 */
	public function getDamaged(string $base): array {

		// Un script plus récent peut retirer une de ces colonnes : sans elle, il n'y a plus rien à reprendre
		$columns = [
			'pass' => ['sale', 'structure', 'payments', 'price'],
			'passPayment' => ['pass', 'amount'],
			'payment' => ['sale', 'structure', 'status', 'amountIncludingVat'],
		];

		foreach($columns as $table => $names) {
			foreach($names as $name) {
				if(\data\SchemaLib::hasColumn($base, $table, $name) === FALSE) {
					return [];
				}
			}
		}

		return array_map(intval(...), \structure\Structure::model()->pdo()->select('
			SELECT p.`id`
			FROM `'.$base.'`.`pass` p
			LEFT JOIN (SELECT `pass`, SUM(`amount`) AS total FROM `'.$base.'`.`passPayment` GROUP BY `pass`) e ON e.`pass` = p.`id`
			JOIN (SELECT `sale`, `structure`, SUM(`amountIncludingVat`) AS paid FROM `'.$base.'`.`payment` WHERE `status` = \'paid\' GROUP BY `sale`, `structure`) y ON y.`sale` = p.`sale` AND y.`structure` = p.`structure`
			WHERE p.`payments` > 1 AND COALESCE(e.total, 0) < LEAST(p.`price`, y.paid)
			ORDER BY p.`id`
		')->fetchAll(\PDO::FETCH_COLUMN));

	}

};
?>
