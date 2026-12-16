<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'Un prix abonné qui ne suit pas la case « Gratuite avec un abonnement Pilotage » de sa formation, remplacé par 0 sur une case cochée et vidé sinon';

	/*
	 * La formation reçoit le prix d'une structure abonnée, et la case de gratuité y est reprise : cochée, le
	 * prix vaut 0, et vide, il n'est pas posé, comme une formation qui n'a jamais eu la case.
	 *
	 * Le script part avant le modèle qui déclare la colonne : tant que le code déployé déclare encore la case,
	 * il est le seul à l'écrire, et toute divergence entre les deux colonnes vient d'une case changée depuis
	 * le dernier jeu, que la reprise rattrape. Une fois la case retirée du modèle, un prix posé par un réseau
	 * diverge d'une case que plus rien ne lit : la reprise ne s'y joue plus, sauf sur la colonne qu'elle vient
	 * de poser, que personne n'a encore écrite.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'learningCourse', 'priceSubscribed') === FALSE) {
				return FALSE;
			}

			if(\learning\Course::model()->hasProperty('subscriptionFree') and $this->countDiverging($base) > 0) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			$added = FALSE;

			if(\data\SchemaLib::hasColumn($base, 'learningCourse', 'priceSubscribed') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`learningCourse` ADD COLUMN priceSubscribed DECIMAL(8, 2) NULL AFTER price, ALGORITHM=INSTANT');
				$added = TRUE;
			}

			if(
				\data\SchemaLib::hasColumn($base, 'learningCourse', 'subscriptionFree') and
				($added or \learning\Course::model()->hasProperty('subscriptionFree'))
			) {
				// En SQL et non par CourseLib : le script part avant le modèle qui déclare la colonne, et doit se jouer sans lui.
				\data\SchemaLib::exec('UPDATE `'.$base.'`.`learningCourse` SET priceSubscribed = IF(subscriptionFree = 1, 0, NULL) WHERE '.$this->getDiverging());
			}

		}

	}

	private function countDiverging(string $base): int {
		return (int)\learning\Course::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`learningCourse` WHERE '.$this->getDiverging());
	}

	private function getDiverging(): string {
		return '(subscriptionFree = 1 AND (priceSubscribed IS NULL OR priceSubscribed <> 0)) OR (subscriptionFree = 0 AND priceSubscribed IS NOT NULL)';
	}

};
?>
