<?php
namespace structure;

/**
 * Ce que la base de démonstration porte encore et qui a la forme d'une donnée réelle.
 *
 * La copie écarte par listes : une colonne qui n'est dans aucune part telle quelle, et le dump de la
 * démonstration est servi à qui le demande. Ce contrôle ne lit pas les listes mais les valeurs, une
 * fois la copie et l'anonymisation faites, et ne rend que des noms de colonnes et des comptes.
 *
 * Les motifs ne sont pas ceux de `\data\AnonymizeLib::RESIDUES`, qui jugent une colonne gardée d'une
 * copie privée et s'accompagnent, règle par règle, des motifs qu'elle accepte. Ici toutes les colonnes
 * sont lues, sans déclaration : un motif se borne donc lui-même (une empreinte, un décimal, un numéro
 * sans clé de Luhn ne comptent pas), et ce que la démonstration écrit elle-même est admis.
 */
class DemoLeakLib {

	/**
	 * Les domaines qu'une adresse de la démonstration a le droit de porter, en plus de celui du site.
	 */
	const EMAIL_DOMAINS = ['ouvretaferme.org', 'example.org', 'example.com'];

	/**
	 * Les packages dont les tables ne sont pas lues, et ce qui s'y trouve.
	 */
	const PACKAGES_PUBLIC = [
		'aid' => 'le catalogue des aides, commun à toutes les structures : les adresses et les téléphones sont ceux que les organismes publient pour déposer un dossier',
	];

	const TYPES = ['char', 'varchar', 'text', 'mediumtext', 'longtext', 'json'];

	/**
	 * Un motif borne ce qu'il cherche par ce qui l'entoure : un numéro pris au milieu d'une empreinte
	 * ou d'un décimal n'en est pas un.
	 */
	public static function getPatterns(): array {

		$domains = array_map(fn(string $domain) => preg_quote($domain, '/'), array_merge(self::EMAIL_DOMAINS, [\Lime::getDomain()]));

		return [
			'email' => '/(?<=[A-Za-z0-9._%+-])@(?!(?:'.implode('|', $domains).')(?![A-Za-z0-9.-]))[A-Za-z0-9-]+(?:\\.[A-Za-z0-9-]+)*\\.[A-Za-z]{2,}/',
			'phone' => '/(?<![A-Za-z0-9+])(?:\\+33 ?|0)[1-9](?:[ .-]?[0-9]{2}){4}(?![A-Za-z0-9])/',
			'iban' => '/(?<![A-Za-z0-9])[A-Z]{2}[0-9]{2}(?: ?[A-Z0-9]{4}){3,7}(?: ?[A-Z0-9]{1,3})?(?![A-Za-z0-9])/',
			'siret' => '/(?<![A-Za-z0-9.,])(?!0{8})[0-9]{14}(?![A-Za-z0-9])/',
			'stripe' => '/(?:sk|rk|pk)_(?:live|test)_[A-Za-z0-9]{16,}|whsec_[A-Za-z0-9]{16,}/',
		];

	}

	/**
	 * Les noms des motifs qu'une valeur porte.
	 */
	public static function getMatches(string $value): array {

		$matches = [];

		foreach(self::getPatterns() as $name => $pattern) {

			if($name === 'siret') {
				$found = self::hasSiret($pattern, $value);
			} else {
				$found = (preg_match($pattern, $value) === 1);
			}

			if($found) {
				$matches[] = $name;
			}

		}

		return $matches;

	}

	/**
	 * Quatorze chiffres ne font un SIRET que si leur clé de Luhn est juste, ce qu'un numéro quelconque
	 * n'a qu'une fois sur dix.
	 */
	private static function hasSiret(string $pattern, string $value): bool {

		preg_match_all($pattern, $value, $found);

		foreach($found[0] as $number) {

			$sum = 0;

			foreach(str_split(strrev($number)) as $position => $digit) {
				$digit = (int)$digit * ($position % 2 + 1);
				$sum += ($digit > 9) ? $digit - 9 : $digit;
			}

			if($sum % 10 === 0) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * `$accept` écarte une valeur que l'appelant a fabriquée lui-même et qui a la forme d'une donnée réelle (le
	 * SIRET d'une structure du décor), par sa table, sa colonne et sa valeur.
	 *
	 * @param ?\Closure(string, string, string): bool $accept
	 * @return array<string, int> Le nombre de lignes par `table.colonne (motif)`, sans les colonnes à zéro.
	 */
	public static function getLeaks(string $database, ?\Closure $accept = NULL): array {

		$pdo = \user\User::model()->pdo();

		$tablesPublic = [];

		foreach(DemoLib::getModules() as $m) {
			if(isset(self::PACKAGES_PUBLIC[$m->getPackage()])) {
				$tablesPublic[] = $m->getTable();
			}
		}

		// Le schéma est lu en base et non dans les modules : une table sans module part dans le dump comme les autres.
		$rs = $pdo->select('
			SELECT TABLE_NAME, COLUMN_NAME
			FROM information_schema.COLUMNS
			WHERE TABLE_SCHEMA = '.$pdo->quote($database).' AND DATA_TYPE IN ('.implode(', ', array_map($pdo->quote(...), self::TYPES)).')
			ORDER BY TABLE_NAME, ORDINAL_POSITION
		');

		$columns = [];

		while($row = $rs->fetch(\PDO::FETCH_ASSOC)) {

			if(in_array($row['TABLE_NAME'], $tablesPublic)) {
				continue;
			}

			$columns[$row['TABLE_NAME']][] = $row['COLUMN_NAME'];

		}

		$leaks = [];

		// Les motifs se jouent en PHP : en SQL, un texte long fait dépasser au moteur son délai d'expression régulière.
		foreach($columns as $table => $tableColumns) {

			$rs = $pdo->select('SELECT '.implode(', ', array_map($pdo->api->field(...), $tableColumns)).' FROM '.$pdo->api->field($database).'.'.$pdo->api->field($table));

			while($row = $rs->fetch(\PDO::FETCH_ASSOC)) {

				foreach($row as $column => $value) {

					if(
						$value === NULL or
						$value === '' or
						($accept !== NULL and $accept($table, $column, $value))
					) {
						continue;
					}

					foreach(self::getMatches($value) as $name) {
						$label = $table.'.'.$column.' ('.$name.')';
						$leaks[$label] = ($leaks[$label] ?? 0) + 1;
					}

				}

			}

		}

		return $leaks;

	}

}
?>
