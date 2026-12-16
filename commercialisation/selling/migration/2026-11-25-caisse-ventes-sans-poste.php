<?php
return new class extends \data\UpgradeLib {

	private const TABLE = 'sellingMarketDeviceSetAside';
	private const KEY_UNIQUE = 'sellingMarketDeviceSetAside_unique_1';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::isNullable($base, self::TABLE, 'marketDevice') === FALSE or
				\data\SchemaLib::isNullable($base, self::TABLE, 'sequence') === FALSE or
				\data\SchemaLib::hasColumn($base, self::TABLE, 'key') === FALSE or
				\data\SchemaLib::hasIndex($base, self::TABLE, self::KEY_UNIQUE) === FALSE or
				str_contains(\data\SchemaLib::getColumnType($base, self::TABLE, 'reason'), "'unsealed-done'") === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::isNullable($base, self::TABLE, 'marketDevice') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingMarketDeviceSetAside MODIFY marketDevice int unsigned NULL');
			}

			if(\data\SchemaLib::isNullable($base, self::TABLE, 'sequence') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingMarketDeviceSetAside MODIFY sequence int unsigned NULL');
			}

			if(\data\SchemaLib::hasColumn($base, self::TABLE, 'key') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingMarketDeviceSetAside ADD COLUMN `key` char(32) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER reason');
			}

			if(\data\SchemaLib::hasIndex($base, self::TABLE, self::KEY_UNIQUE) === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingMarketDeviceSetAside ADD UNIQUE KEY sellingMarketDeviceSetAside_unique_1 (`key`), ALGORITHM=INPLACE, LOCK=NONE');
			}

			if(str_contains(\data\SchemaLib::getColumnType($base, self::TABLE, 'reason'), "'unsealed-done'") === FALSE) {
				// Le jeu de caractères est celui de la colonne : omis, elle prendrait celui de la table
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingMarketDeviceSetAside MODIFY reason ENUM(\'after-close\',\'service-returned\',\'seal-invalid\',\'sequence-reused\',\'mismatch\',\'item-unknown\',\'method-deleted\',\'refused\',\'card-unpaid\',\'correction-refused\',\'card-unreadable\',\'wallet-refused\',\'secret-missing\',\'service-unanswered\',\'unsealed-done\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL');
			}

		}

	}

};
?>
