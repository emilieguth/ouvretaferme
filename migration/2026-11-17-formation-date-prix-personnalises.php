<?php
return new class extends \data\UpgradeLib {

	/*
	 * Une date qui porte une valeur de prix ou de financement à elle devient personnalisée, et ses valeurs vides
	 * reçoivent celles de sa formation : la date personnalisée ne lit plus que les siennes, et aucun prix affiché ne
	 * change. Les colonnes de la formation et de la date ont les mêmes types, ensembles de financeurs compris.
	 *
	 * Le contrôle compte les dates qui portent une valeur sans être personnalisées. Le nouveau code n'en écrit
	 * aucune, une date qui suit sa formation repassant ses quatre valeurs à NULL ; l'ancien en écrit tant qu'il
	 * reste déployé, et le script redevient alors à jouer : c'est ce qui les rattrape.
	 */

	/**
	 * Une base de démonstration peut exister sans porter le schéma commun, tant qu'elle n'a pas été
	 * reconstruite : elle n'a alors aucune table learningDate à reprendre, et sa reconstruction la créera
	 * depuis le .yml, colonne comprise.
	 *
	 * @return string[]
	 */
	private function getBasesWithDate(): array {
		return array_values(array_filter($this->getBases(), fn(string $base) => \data\SchemaLib::hasTable($base, 'learningDate')));
	}

	public function check(): bool {

		foreach($this->getBasesWithDate() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'learningDate', 'priceCustom') === FALSE) {
				return FALSE;
			}

			$missing = (int)\learning\Date::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`learningDate` WHERE priceCustom = 0 AND (priceFunded IS NOT NULL OR price IS NOT NULL OR funding IS NOT NULL OR fundingNote IS NOT NULL)');

			if($missing > 0) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBasesWithDate() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'learningDate', 'priceCustom') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`learningDate` ADD COLUMN priceCustom TINYINT(1) NOT NULL DEFAULT 0 AFTER fundingNote, ALGORITHM=INSTANT');
			}

			// En SQL et non par DateLib : le script part avant le modèle qui déclare la colonne, et doit se jouer sans lui.
			// La jointure reste dans une seule base, celle de la date et de sa formation.
			\data\SchemaLib::exec('UPDATE `'.$base.'`.`learningDate` d JOIN `'.$base.'`.`learningCourse` c ON c.id = d.course SET d.priceCustom = 1, d.priceFunded = COALESCE(d.priceFunded, c.priceFunded), d.price = COALESCE(d.price, c.price), d.funding = COALESCE(d.funding, c.funding), d.fundingNote = COALESCE(d.fundingNote, c.fundingNote) WHERE d.priceCustom = 0 AND (d.priceFunded IS NOT NULL OR d.price IS NOT NULL OR d.funding IS NOT NULL OR d.fundingNote IS NOT NULL)');

		}

	}

};
?>
