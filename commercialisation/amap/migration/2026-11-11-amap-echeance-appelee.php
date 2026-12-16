<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le montant d'appel d'une échéance existante est son montant : il est exact partout où aucune baisse
	 * n'a ramené une échéance passée sous le montant auquel elle a été appelée, et ce montant d'avant n'est
	 * écrit nulle part ailleurs.
	 *
	 * Entre ce script et le déploiement du code, l'ancien code pose des échéances sans montant d'appel et
	 * repartage les échéances à venir sans le récrire. Le nouveau code tient le montant d'appel d'une
	 * échéance à venir non réglée égal à son montant à chaque partage : la recopie reprend donc les lignes
	 * sans montant d'appel et les échéances à venir où il s'écarte, et rejouée après le déploiement elle
	 * rattrape l'intervalle sans rien réécrire d'autre.
	 */
	private const WHERE = 'amount IS NOT NULL AND (amountCalled IS NULL OR (paidAt IS NULL AND dueAt >= CURDATE() AND amountCalled <> amount))';
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapSubscriptionPayment', 'amountCalled') === FALSE) {
				return FALSE;
			}

			if((int)\structure\Structure::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`amapSubscriptionPayment` WHERE '.self::WHERE) > 0) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapSubscriptionPayment', 'amountCalled') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapSubscriptionPayment ADD COLUMN amountCalled DECIMAL(8,2) DEFAULT NULL AFTER amount, ALGORITHM=INSTANT');
			}

			\data\SchemaLib::exec('UPDATE '.$base.'.amapSubscriptionPayment SET amountCalled = amount WHERE '.self::WHERE);

		}

	}

};
?>
