<?php
namespace structure;

/**
 * L'archive SQL de la copie publique : la base de démonstration mise au niveau du code exporté, avec le décor des
 * tests et ses bases de structure. `.claude/open-source/export.py archive` la refait à chaque export, dans une
 * installation jetable dont les bases portent les noms de la dev, et Docker la charge au premier démarrage.
 *
 * Elle part chez qui la demande, et pour toujours dans l'historique du dépôt public : une fuite trouvée après coup
 * ne se retire qu'en réécrivant ce dépôt. `check()` refuse donc sans option tout ce qui peut porter une donnée
 * réelle, un jeton ou un mot de passe autre que celui de la démonstration, et chaque écart nomme la base, la table,
 * la colonne ou la ligne, jamais la valeur qu'il a trouvée.
 */
class DemoArchiveLib {

	/**
	 * Les colonnes dont le nom évoque un secret et qui portent légitimement une valeur, avec la raison.
	 */
	const SECRET_NAMES_KEPT = [
		'userUserAuth.password' => 'le mot de passe de la démonstration, vérifié ligne à ligne par checkPasswords()',
		'referencePlantVarietyName.searchKey' => 'le nom d\'une variété réduit pour la recherche',
		'referencePlantVarietyName.sortKey' => 'le nom d\'une variété réduit pour le tri',
		'proofEmail.messageKey' => 'l\'empreinte sha1 de l\'identifiant d\'un e-mail, gardée par la copie de la démonstration comme son anonymisation la garde (accounting/proof/lib/Data.o.php)',
	];

	/**
	 * Les colonnes binaires qui portent légitimement une valeur, avec la raison.
	 */
	const BINARY_KEPT = [
		'mapRelief.altitudes' => 'les altitudes du relief, tirées d\'un service public de cartographie',
	];

	const BINARY_TYPES = ['tinyblob', 'blob', 'mediumblob', 'longblob', 'binary', 'varbinary'];

	/**
	 * Les tables qui restent vides : des journaux, des sessions, des jetons, des envois et des tâches, qu'aucune
	 * démonstration ne porte. Celles de l'API (codes, journal des appels, livraisons, demandes d'accès) et les liens
	 * de paiement portent des en-têtes, des réponses ou l'adresse de paiement d'un client : seule l'exclusion du
	 * package `api` de la copie les tient vides aujourd'hui (`DemoLib::COPY_PACKAGE_EXCLUDE`), et le contrôle ne
	 * repose pas sur elle.
	 */
	const EMPTY_TABLES = '/^(devError|devQuery|mail|security|queue)|^(session|utilCache|userLog|userAdminLog|userLoginAttempt|userLoginLink|userMailCode|userChallenge|userBan)$|^api.*Token$|^(apiAuthCode|apiLog|apiWebhookDelivery|paymentLink)$|^apiClientRequest/';

	/**
	 * Le nom d'une base que les contrôles lisent : une base de la dev, celle de l'installation jetable. Ailleurs, les
	 * noms désigneraient les bases d'une vraie installation ; et le nom part entre backticks dans les requêtes.
	 */
	const BASE = '/^dev_[a-z0-9_]+$/';

	/**
	 * Les bases de l'archive, la base commune en tête : celle de la démonstration, puis celles du décor.
	 *
	 * @return string[]
	 */
	public static function getBases(): array {

		$bases = [self::getCommonBase()];

		foreach(array_merge([Structure::DEMO], StructureSetting::FIXTURE_STRUCTURES) as $id) {
			$bases[] = self::getStructureBase($id);
		}

		array_walk($bases, self::assertBase(...));

		return $bases;

	}

	/**
	 * Les tables que l'archive emporte, par base : celles des modules du code exporté et présentes en base, rien
	 * d'autre. Une table qu'un package fermé a laissée ne part pas.
	 *
	 * @return array<string, string[]>
	 */
	public static function getTables(): array {

		$tables = [];

		foreach(self::getBases() as $base) {
			$real = self::readColumns($base);
			$tables[$base] = array_values(array_intersect(array_keys(self::getModels($base, $real)), array_keys($real)));
		}

		return $tables;

	}

	/**
	 * Ce qui interdit d'écrire l'archive, un écart par ligne. Un tableau vide l'autorise.
	 *
	 * @return string[]
	 */
	public static function check(): array {

		$gaps = [];
		$bases = self::getBases();

		if(DemoLib::isRebuilt(self::getCommonBase()) === FALSE) {
			$gaps[] = self::getCommonBase().' : la recopie de la démonstration n\'a pas rouvert sa structure';
		}

		foreach($bases as $base) {

			if(\data\SchemaLib::hasDatabase($base) === FALSE) {
				$gaps[] = $base.' : base absente';
				continue;
			}

			$real = self::readColumns($base);
			$models = self::getModels($base, $real);

			foreach(\data\SchemaLib::compareSchema($models, $real) as $missing) {
				$gaps[] = $base.' : '.$missing.' manque au regard du code';
			}

			foreach(\data\SchemaLib::compareExtra($models, $real) as $extra) {
				$gaps[] = $base.' : '.$extra.' est en trop au regard du code';
			}

			foreach(\structure\DemoLeakLib::getLeaks($base, self::isFabricated(...)) as $label => $count) {
				$gaps[] = $base.' : '.$label.' a la forme d\'une donnée réelle sur '.$count.' ligne(s)';
			}

			$gaps = array_merge(
				$gaps,
				self::checkSecretNames($base),
				self::checkBinaries($base),
				self::checkIps($base, $models),
				self::checkEmptyTables($base)
			);

		}

		return array_merge($gaps, self::checkPasswords(self::getCommonBase()));

	}

	/**
	 * Une valeur que la démonstration ou le décor fabrique et qui a la forme d'une donnée réelle.
	 */
	public static function isFabricated(string $table, string $column, string $value): bool {

		if($column === 'siret') {
			return in_array($value, self::getFabricatedSirets(), TRUE);
		}

		// Le nom d'un document d'exercice porte ses dates, que le motif du téléphone prend pour un numéro.
		if($table === \financialYear\Pdf::model()->getTable() and $column === 'name') {
			return (preg_match('/^[a-z-]+(-[0-9]{4}-[0-9]{2}-[0-9]{2}){2}$/', $value) === 1);
		}

		return FALSE;

	}

	/**
	 * @return string[]
	 */
	private static function getFabricatedSirets(): array {

		$sirets = [DemoLib::SIRET];

		foreach(FixtureLib::DECOR as $decor) {

			$siret = $decor['legal']['siret'] ?? NULL;

			if($siret !== NULL) {
				$sirets[] = $siret;
			}

		}

		return $sirets;

	}

	/**
	 * Chaque compte porte le mot de passe de la démonstration, et aucun compte du décor n'a de moyen de connexion.
	 *
	 * @return string[]
	 */
	public static function checkPasswords(string $base): array {

		self::assertBase($base);

		$pdo = \user\User::model()->pdo();
		$tableAuth = $pdo->api->field($base).'.'.$pdo->api->field(\user\UserAuth::model()->getTable());
		$tableUser = $pdo->api->field($base).'.'.$pdo->api->field(\user\User::model()->getTable());

		$gaps = [];

		$rs = $pdo->select('SELECT id, password, passwordHash FROM '.$tableAuth.' ORDER BY id');

		while($row = $rs->fetch(\PDO::FETCH_ASSOC)) {

			if(
				$row['password'] === NULL or
				password_verify(DemoLib::PASSWORD, $row['password']) === FALSE
			) {
				$gaps[] = $base.' : '.\user\UserAuth::model()->getTable().' #'.$row['id'].' porte un mot de passe autre que celui de la démonstration';
			}

			if(($row['passwordHash'] ?? '') !== '') {
				$gaps[] = $base.' : '.\user\UserAuth::model()->getTable().' #'.$row['id'].' porte une empreinte de lien de connexion';
			}

		}

		$emails = implode(', ', array_map($pdo->quote(...), array_keys(FixtureLib::USERS)));

		$rs = $pdo->select('SELECT a.id FROM '.$tableAuth.' a JOIN '.$tableUser.' u ON u.id = a.user WHERE u.email IN ('.$emails.') ORDER BY a.id');

		while($row = $rs->fetch(\PDO::FETCH_ASSOC)) {
			$gaps[] = $base.' : '.\user\UserAuth::model()->getTable().' #'.$row['id'].' donne un moyen de connexion à un compte du décor';
		}

		return $gaps;

	}

	/**
	 * Une colonne dont le nom évoque un jeton, un secret, une clé, un mot de passe, un cookie ou une session est vide.
	 *
	 * @return string[]
	 */
	public static function checkSecretNames(string $base): array {

		self::assertBase($base);

		$gaps = [];

		foreach(self::readTypedColumns($base, array_merge(DemoLeakLib::TYPES, self::BINARY_TYPES)) as [$table, $column]) {

			// « key » en fin de nom seulement : au milieu, il ne porte que des mots-clés (aid.keywords, learningFaq.keywords).
			if(
				preg_match('/token|secret|password|cookie|session|key$/i', $column) !== 1 or
				array_key_exists($table.'.'.$column, self::SECRET_NAMES_KEPT)
			) {
				continue;
			}

			$count = self::countFilled($base, $table, $column);

			if($count > 0) {
				$gaps[] = $base.' : '.$table.'.'.$column.' porte une valeur sur '.$count.' ligne(s), alors que son nom évoque un secret';
			}

		}

		return $gaps;

	}

	/**
	 * Une colonne binaire est vide : `DemoLeakLib` ne lit que le texte.
	 *
	 * @return string[]
	 */
	public static function checkBinaries(string $base): array {

		self::assertBase($base);

		$gaps = [];

		foreach(self::readTypedColumns($base, self::BINARY_TYPES) as [$table, $column]) {

			if(array_key_exists($table.'.'.$column, self::BINARY_KEPT)) {
				continue;
			}

			$count = self::countFilled($base, $table, $column);

			if($count > 0) {
				$gaps[] = $base.' : '.$table.'.'.$column.' porte une valeur binaire sur '.$count.' ligne(s)';
			}

		}

		return $gaps;

	}

	/**
	 * Une adresse IP est vide ou locale.
	 *
	 * @param \ModuleModel[] $models
	 * @return string[]
	 */
	public static function checkIps(string $base, array $models): array {

		self::assertBase($base);

		$pdo = \user\User::model()->pdo();

		$gaps = [];

		foreach($models as $table => $model) {

			foreach($model->getProperties() as $property) {

				if($model->getPropertyType($property) !== 'ipv4') {
					continue;
				}

				$count = (int)$pdo->selectUnique('SELECT COUNT(*) FROM '.$pdo->api->field($base).'.'.$pdo->api->field($table).' WHERE '.$pdo->api->field($property).' IS NOT NULL AND '.$pdo->api->field($property).' <> '.ip2long('127.0.0.1'));

				if($count > 0) {
					$gaps[] = $base.' : '.$table.'.'.$property.' porte une adresse autre que locale sur '.$count.' ligne(s)';
				}

			}

		}

		return $gaps;

	}

	/**
	 * @return string[]
	 */
	public static function checkEmptyTables(string $base): array {

		self::assertBase($base);

		$pdo = \user\User::model()->pdo();

		$gaps = [];

		foreach(array_keys(self::readColumns($base)) as $table) {

			if(preg_match(self::EMPTY_TABLES, $table) !== 1) {
				continue;
			}

			$count = (int)$pdo->selectUnique('SELECT COUNT(*) FROM '.$pdo->api->field($base).'.'.$pdo->api->field($table));

			if($count > 0) {
				$gaps[] = $base.' : '.$table.' porte '.$count.' ligne(s), alors qu\'elle doit rester vide';
			}

		}

		return $gaps;

	}

	private static function countFilled(string $base, string $table, string $column): int {

		self::assertBase($base);

		$pdo = \user\User::model()->pdo();
		$field = $pdo->api->field($column);

		return (int)$pdo->selectUnique('SELECT COUNT(*) FROM '.$pdo->api->field($base).'.'.$pdo->api->field($table).' WHERE '.$field.' IS NOT NULL AND LENGTH('.$field.') > 0');

	}

	/**
	 * Les modèles d'une base de l'archive, indexés par table : ceux de la base commune pour elle, ceux des packages
	 * de structure pour une base de structure. Les tables de la comptabilité ne naissent qu'avec elle
	 * (`\company\CompanyLib::initializeAccounting()`) : une base de structure qui n'en porte aucune n'en attend aucune.
	 *
	 * @return array<string, \ModuleModel>
	 */
	private static function getModels(string $base, array $real): array {

		$isStructure = ($base !== self::getCommonBase());

		$models = [];

		foreach(DemoLib::getModules() as $m) {

			if(in_array($m->getPackage(), StructureSetting::getPackages()) !== $isStructure) {
				continue;
			}

			if($isStructure === FALSE and $m->getDatabase() !== $base) {
				continue;
			}

			$models[$m->getTable()] = $m;

		}

		if($isStructure) {

			$accounting = array_filter($models, fn(\ModuleModel $m) => in_array($m->getPackage(), StructureSetting::getAccountingPackages(), TRUE));

			if(array_intersect_key($accounting, $real) === []) {
				$models = array_diff_key($models, $accounting);
			}

		}

		return $models;

	}

	/**
	 * Le type de chaque colonne installée, par table et par nom, comme `SchemaLib::compareSchema()` le lit.
	 *
	 * @return array<string, array<string, string>>
	 */
	private static function readColumns(string $base): array {

		self::assertBase($base);

		$pdo = \user\User::model()->pdo();

		$real = [];

		foreach($pdo->query('SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE FROM information_schema.columns WHERE TABLE_SCHEMA = '.$pdo->quote($base)) as $row) {
			$real[$row['TABLE_NAME']][$row['COLUMN_NAME']] = $row['COLUMN_TYPE'];
		}

		return $real;

	}

	/**
	 * @return array<int, array{0: string, 1: string}> La table et la colonne
	 */
	private static function readTypedColumns(string $base, array $types): array {

		self::assertBase($base);

		$pdo = \user\User::model()->pdo();

		$columns = [];

		foreach($pdo->query('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.columns WHERE TABLE_SCHEMA = '.$pdo->quote($base).' AND DATA_TYPE IN ('.implode(', ', array_map($pdo->quote(...), $types)).') ORDER BY TABLE_NAME, ORDINAL_POSITION') as $row) {
			$columns[] = [$row['TABLE_NAME'], $row['COLUMN_NAME']];
		}

		return $columns;

	}

	/**
	 * Refuse, avant toute requête, une base dont le nom sort de BASE.
	 */
	public static function assertBase(string $base): void {

		if(preg_match(self::BASE, $base) !== 1) {
			throw new \Exception('Les contrôles de l\'archive ne lisent que des bases dev_*, pas '.$base.'.');
		}

	}

	private static function getCommonBase(): string {
		return \user\User::model()->getDatabase();
	}

	private static function getStructureBase(int $id): string {
		return StructureSetting::getDatabasePrefix().'structure_'.$id;
	}

}
?>
