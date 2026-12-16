<?php
namespace help;

/**
 * Empreinte de la base de la structure connectée : une ligne par enregistrement de chaque table,
 * réduite à son id et au md5 de ses valeurs.
 *
 * Elle se prend avant une reprise, et se compare au moment d'écrire : la structure travaille pendant
 * qu'on prépare le kit (trois structures), et une répétition juste sur une base qui a bougé ne prouve
 * plus rien. Un md5 calculé en PHP plutôt qu'un CHECKSUM TABLE, dont la valeur dépend du format de
 * ligne et de la version de MySQL, donc diffère entre la dev et la prod à données égales.
 *
 * Lue par le script de reprise `importFec step=status save=`.
 */
class FingerprintLib {

	/**
	 * Colonnes écartées, pour deux raisons.
	 *
	 * La copie de dev les réécrit en connaissance de cause : docker/mysql/import-backup-accountingAi.sh
	 * efface la session EnableBanking de prod (`enableBankingSessionId`, `enableBankingAccountId`,
	 * `enableBankingIban`), qu'une dev ne doit pas pouvoir rejouer.
	 *
	 * Les synchronisations les réécrivent sans rien ramener de neuf : le solde rafraîchi chaque matin
	 * par le connecteur bancaire, l'ordre et la date de comptabilisation
	 * des opérations relues sur sept jours (`bank/lib/Cashflow.l.php:511-518`), la connexion à la PA,
	 * synchronisée toutes les six heures et dont le jeton se renouvelle (`pdp/lib/SuperpdpSynchronizer.l.php:106-139`,
	 * `pdp/lib/SuperpdpConnection.l.php:418-429`, `pdp/lib/Superpdp.l.php:231-234` et `:316`), les factures
	 * électroniques incomplètes, resynchronisées toutes les cinq minutes (`pdp/lib/SuperpdpSynchronizer.l.php:432-445`,
	 * `:936-937`, `invoicing/lib/Notify.l.php:30-32`), et les nouvelles tentatives d'envoi à la PA
	 * (`invoicing/lib/OutgoingEvent.l.php:223-243`). Sans elles, deux empreintes prises le même jour
	 * ne concorderaient plus. Relevé dans le code
	 * le 03/10/2026, sans mesure : la dev ne joue pas ces synchronisations. Ce qu'elles ramènent de neuf
	 * (une opération, une transaction de caisse, une facture) reste compté.
	 */
	const EXCLUDED = [
		'bankBankAccount' => ['enableBankingSessionId', 'enableBankingAccountId', 'enableBankingIban', 'enableBankingBalance', 'enableBankingBalanceType', 'enableBankingBalanceLastChangeDate', 'enableBankingBalanceLastUpdate'],
		'bankCashflow' => ['apiOrder', 'bookingDate'],
		'invoicing' => ['synchronizedAt', 'raw', 'createdAt', 'pdpStatus', 'pdpStatusAt', 'pdpPendingStatus', 'pdpPendingStatusAt', 'pdpPaymentAmount', 'pdpPaymentStatus', 'pdpPaidAt', 'notificationStatus'],
		'invoicingOutgoingEvent' => ['status', 'attempts', 'lastError', 'lastTriedAt', 'nextTryAt'],
		'pdpPartner' => ['synchronization', 'synchronizedAt', 'accessToken', 'refreshToken', 'params', 'expiresAt', 'updatedAt', 'updatedBy', 'vatOnDebits', 'vatCheckedAt', 'status', 'notifiedAt'],
	];

	/**
	 * Tables écartées en entier, parce qu'une synchronisation y ajoute des lignes sans rien ramener de
	 * neuf : un import de caisse par cahier et par passage (`cash/lib/Transaction.l.php:49` et `:157`),
	 * un import bancaire par compte dès que la fenêtre de sept jours du connecteur bancaire porte un
	 * mouvement, leur journal (`cash/lib/Import.l.php:64-72` pour la caisse), l'avis d'accès bancaire échu (`bank/lib/Notification.l.php:90-93`),
	 * et les contenus PDF orphelins que le cron des documents supprime (`financialYear/lib/Document.l.php:191-219`).
	 * Ce qu'un import ramène vit ailleurs (`bankCashflow`, `cashTransaction`), qui reste compté.
	 *
	 * Et les notes de la structure (`note`, `noteNotebook`, `noteTarget`) et les réglages d'accueil de ses
	 * membres (`dashboardPreference`), qu'ils écrivent quand ils veulent, pendant qu'on prépare le kit comme
	 * ailleurs, et qui ne portent rien de sa comptabilité.
	 */
	const EXCLUDED_TABLES = ['bankImport', 'cashImport', 'dashboardPreference', 'website', 'financialYearPdfContent', 'note', 'noteNotebook', 'noteTarget', 'notification', 'plant', 'securingLog', 'sequence', 'series'];

	/**
	 * Tables écartées en entier : celles de la demande d'aide (`help`), que le générateur nomme
	 * `<package><Module>` (`helpMessage`). Elles portent l'échange avec la structure, pas sa
	 * comptabilité : la structure y écrit pendant qu'on prépare le kit. Comptées, elles feraient
	 * échouer la comparaison de `importFec step=status expected=`.
	 *
	 * Et celles de l'équipe et du temps de travail (`hr`), que les membres écrivent chaque jour au
	 * planning, pendant qu'on prépare le kit comme ailleurs, et qui ne portent rien de la comptabilité.
	 *
	 * Et celles du site internet (`website`), dont les visiteurs écrivent les messages de contact et qui ne
	 * portent rien de la comptabilité non plus. Le motif ne prend pas la table `website` elle-même, d'où sa
	 * présence dans `EXCLUDED_TABLES`.
	 *
	 * Et celles des espèces, des variétés et du travail (`plant`, `work`), que les membres écrivent au
	 * planning comme l'équipe. La table `plant` est dans `EXCLUDED_TABLES`, pour la même raison que `website`.
	 *
	 * Et celles des itinéraires techniques (`sequence`), que les membres écrivent de même. La table `sequence`
	 * est dans `EXCLUDED_TABLES`, pour la même raison que `website`.
	 *
	 * Et celles du plan (`map`), que les membres dessinent et dont la configuration porte les saisons.
	 *
	 * Et celles de la boite à outils (`toolbox`), que les membres saisissent.
	 *
	 * Et celles des séries, des photos et du planning (`series`, `gallery`, `planning`), que les membres écrivent
	 * chaque jour. La table `series` est dans `EXCLUDED_TABLES`, pour la même raison que `website`.
	 */
	const EXCLUDED_PACKAGES = ['gallery', 'help', 'hr', 'map', 'planning', 'plant', 'sequence', 'series', 'toolbox', 'website', 'work'];

	// Ce qui a bougé dans une table, rendu par compareByTable()
	const APPEARED = 'appeared';
	const DISAPPEARED = 'disappeared';
	const COLUMNS = 'columns';
	const ROWS = 'rows';

	/**
	 * La base est lue par le modèle d'un package que toute structure porte (`help` est dans
	 * `StructureSetting::getStartPackages()`) : une structure sans comptabilité a aussi une empreinte.
	 *
	 * @return array<string, array{columns: string[], hasId: bool, rows: array}>
	 */
	public static function compute(): array {

		$database = File::model()->pdo();
		$base = File::model()->getDatabase();

		$tables = $database->select('
			SELECT TABLE_NAME FROM information_schema.TABLES
			WHERE TABLE_SCHEMA = '.$database->api->quote($base).' AND TABLE_TYPE = "BASE TABLE"
			ORDER BY TABLE_NAME
		')->fetchAll(\PDO::FETCH_COLUMN);

		$fingerprint = [];

		foreach($tables as $table) {

			if(self::isExcluded($table)) {
				continue;
			}

			$columns = array_column(
				$database->select('SHOW COLUMNS FROM '.$database->api->field($base).'.'.$database->api->field($table))->fetchAll(\PDO::FETCH_ASSOC),
				'Field'
			);

			$columns = array_values(array_diff($columns, self::EXCLUDED[$table] ?? []));

			$hasId = in_array('id', $columns, TRUE);

			$statement = $database->select('
				SELECT '.implode(', ', array_map(fn($column) => $database->api->field($column), $columns)).'
				FROM '.$database->api->field($base).'.'.$database->api->field($table).'
				'.($hasId ? 'ORDER BY id' : '')
			);

			// Une table sans id (table de liaison) se compare comme un multiensemble de lignes : les
			// empreintes triées, sans clé.
			$rows = [];

			while($row = $statement->fetch(\PDO::FETCH_ASSOC)) {

				$hash = md5(json_encode(array_values($row)));

				if($hasId) {
					$rows[(string)$row['id']] = $hash;
				} else {
					$rows[] = $hash;
				}

			}

			if($hasId === FALSE) {
				sort($rows);
			}

			$fingerprint[$table] = [
				'columns' => $columns,
				'hasId' => $hasId,
				'rows' => $rows,
			];

		}

		return $fingerprint;

	}

	/**
	 * Rend une ligne par table qui a bougé, vide si les deux empreintes concordent. Lue par le script de
	 * reprise et par le refus d'un import réel : les identifiants y sont cités, pour qu'on retrouve les
	 * lignes en cause.
	 */
	public static function compare(array $expected, array $current): array {

		$ids = function(array $ids): string {
			$shown = array_slice($ids, 0, 10);
			return '#'.implode(', #', $shown).(count($ids) > count($shown) ? ', …' : '');
		};

		$differences = [];

		foreach(self::compareByTable($expected, $current) as $table => $difference) {

			if($difference['state'] === self::APPEARED) {
				$differences[] = $table.' : table apparue ('.$difference['after'].' ligne(s))';
				continue;
			}

			if($difference['state'] === self::DISAPPEARED) {
				$differences[] = $table.' : table disparue';
				continue;
			}

			if($difference['state'] === self::COLUMNS) {
				$differences[] = $table.' : colonnes différentes (schéma de la copie différent de celui de la base)';
				continue;
			}

			if($difference['hasId'] === FALSE) {
				$differences[] = $table.' : '.$difference['before'].' → '.$difference['after'].' ligne(s), contenu différent';
				continue;
			}

			$details = [];

			if($difference['added']) {
				$details[] = count($difference['added']).' ajoutée(s) '.$ids($difference['added']);
			}

			if($difference['removed']) {
				$details[] = count($difference['removed']).' supprimée(s) '.$ids($difference['removed']);
			}

			if($difference['changed']) {
				$details[] = count($difference['changed']).' modifiée(s) '.$ids($difference['changed']);
			}

			$differences[] = $table.' : '.implode(' · ', $details);

		}

		return $differences;
	}

	/**
	 * La même comparaison, en données : par table qui a bougé, ce qui a bougé. `added`, `removed` et
	 * `changed` listent les identifiants des lignes, vides pour une table sans `id`, dont seul le nombre
	 * de lignes avant et après se compare. C'est à l'appelant de choisir ce qu'il cite : le verdict d'un
	 * import n'en garde que les comptes.
	 *
	 * @return array<string, array{state: string, hasId: bool, before: int, after: int, added: list<int>, removed: list<int>, changed: list<int>}>
	 */
	public static function compareByTable(array $expected, array $current): array {

		$differences = [];

		foreach(array_unique(array_merge(array_keys($expected), array_keys($current))) as $table) {

			$difference = [
				'hasId' => ($current[$table] ?? $expected[$table])['hasId'],
				'before' => isset($expected[$table]) ? count($expected[$table]['rows']) : 0,
				'after' => isset($current[$table]) ? count($current[$table]['rows']) : 0,
				'added' => [],
				'removed' => [],
				'changed' => [],
			];

			if(isset($expected[$table]) === FALSE) {
				$differences[$table] = ['state' => self::APPEARED] + $difference;
				continue;
			}

			if(isset($current[$table]) === FALSE) {
				$differences[$table] = ['state' => self::DISAPPEARED] + $difference;
				continue;
			}

			if($expected[$table]['columns'] !== $current[$table]['columns']) {
				$differences[$table] = ['state' => self::COLUMNS] + $difference;
				continue;
			}

			$rowsExpected = $expected[$table]['rows'];
			$rowsCurrent = $current[$table]['rows'];

			if($rowsExpected === $rowsCurrent) {
				continue;
			}

			if($difference['hasId']) {
				$difference['added'] = array_keys(array_diff_key($rowsCurrent, $rowsExpected));
				$difference['removed'] = array_keys(array_diff_key($rowsExpected, $rowsCurrent));
				$difference['changed'] = array_keys(array_diff_assoc(array_intersect_key($rowsCurrent, $rowsExpected), $rowsExpected));
			}

			$differences[$table] = ['state' => self::ROWS] + $difference;

		}

		return $differences;

	}

	private static function isExcluded(string $table): bool {

		if(in_array($table, self::EXCLUDED_TABLES, TRUE)) {
			return TRUE;
		}

		foreach(self::EXCLUDED_PACKAGES as $package) {
			if(preg_match('/^'.$package.'[A-Z]/', $table) === 1) {
				return TRUE;
			}
		}

		return FALSE;

	}

}
?>
