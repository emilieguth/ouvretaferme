<?php
return new class extends \data\UpgradeLib {

	/*
	 * La table où un réseau éteint une cotation porte désormais aussi la saison qu'il donne à une cotation de la
	 * mercuriale générale : `quotationCommunityExclusion` prend deux colonnes, `excluded` et `seasonMonths`, puis
	 * le nom `quotationCommunityQuotation`, et ses deux index le nom neuf, chacun retrouvé par ses colonnes.
	 *
	 * Les colonnes s'ajoutent avant le renommage, sur l'ancienne table : une ligne existante éteint sa cotation, et
	 * le défaut de `excluded` (1, celui du `.yml`) le dit pour chacune, sans `UPDATE`. Un `RENAME TABLE` garde les
	 * lignes, leurs ids et l'auto-incrément.
	 */
	const IRREVERSIBLE = 'La table quotationCommunityExclusion prend le nom quotationCommunityQuotation : le code d\'avant le lot ne la trouve plus. Aucune ligne ne bouge, et le renommage inverse la rend, avec deux colonnes de plus que le code d\'avant ne lit pas.';

	private const FROM = 'quotationCommunityExclusion';

	private const TO = 'quotationCommunityQuotation';

	private const INDEXES = [
		'unique_0' => ['community', 'quotation'],
		'index_0' => ['quotation'],
	];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, self::FROM) or \data\SchemaLib::hasTable($base, self::TO) === FALSE) {
				return FALSE;
			}

			if(
				\data\SchemaLib::hasColumn($base, self::TO, 'excluded') === FALSE or
				\data\SchemaLib::hasColumn($base, self::TO, 'seasonMonths') === FALSE
			) {
				return FALSE;
			}

			foreach(array_keys(self::INDEXES) as $index) {
				if(\data\SchemaLib::hasIndex($base, self::TO, self::TO.'_'.$index) === FALSE) {
					return FALSE;
				}
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, self::FROM) and \data\SchemaLib::hasTable($base, self::TO)) {
				throw new \Exception('`'.$base.'`.`'.self::FROM.'` and `'.self::TO.'` both exist, nothing is renamed');
			}

		}

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, self::FROM)) {

				$columns = [];

				if(\data\SchemaLib::hasColumn($base, self::FROM, 'excluded') === FALSE) {
					$columns[] = 'ADD COLUMN excluded TINYINT(1) NOT NULL DEFAULT 1 AFTER quotation';
				}

				if(\data\SchemaLib::hasColumn($base, self::FROM, 'seasonMonths') === FALSE) {
					$columns[] = 'ADD COLUMN seasonMonths JSON NULL AFTER excluded';
				}

				if($columns !== []) {
					\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`'.self::FROM.'` '.implode(', ', $columns).', ALGORITHM=INSTANT');
				}

				\data\SchemaLib::exec('RENAME TABLE `'.$base.'`.`'.self::FROM.'` TO `'.$base.'`.`'.self::TO.'`');

			}

			if(\data\SchemaLib::hasTable($base, self::TO) === FALSE) {
				$this->createTable($base);
			}

			$this->renameIndexes($base);

		}

	}

	private function renameIndexes(string $base): void {

		foreach(self::INDEXES as $index => $columns) {

			$name = self::TO.'_'.$index;

			if(\data\SchemaLib::hasIndex($base, self::TO, $name)) {
				continue;
			}

			$found = array_find_key(\data\SchemaLib::getIndexes($base, self::TO), fn(array $indexColumns, string $indexName) => ($indexName !== 'PRIMARY' and $indexColumns === $columns));

			if($found === NULL) {
				throw new \Exception('`'.$base.'`.`'.self::TO.'` has no index on ('.implode(', ', $columns).')');
			}

			\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`'.self::TO.'` RENAME INDEX `'.$found.'` TO `'.$name.'`, ALGORITHM=INPLACE');

		}

	}

	// Une base qui n'a jamais porté la table la reçoit vide sous son nouveau nom.
	private function createTable(string $base): void {

		$redirected = \ModuleModel::getRedirectedModules();
		\ModuleModel::redirectModules(['quotation\\CommunityQuotation' => $base] + $redirected);

		try {
			new \ModuleAdministration('quotation\\CommunityQuotation')->init();
		} finally {
			\ModuleModel::redirectModules($redirected);
		}

	}

};
?>
