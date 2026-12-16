<?php
namespace migration;

/**
 * Ce que le serveur constate de chaque migration qu'il joue, écrit dans sa propre base au moment du jeu :
 * l'étape jouée par `data/migration play=1` ou le script joué par `data/upgrade` (`PLAYED`), celle que son
 * contrôle relu dit déjà jouée (`ALREADY_PLAYED`), celle que sa condition rend sans objet (`SKIPPED`), et
 * celle qu'une personne ou un ordre de Mycelium déclare faite par `declare=1` (`DECLARED`). Un script de
 * `data/upgrade` s'écrit sous l'étape 0.
 *
 * La table ne décide d'aucun jeu : `MigrationPlayLib::attempt()` et `UpgradeLib::play()` relisent toujours
 * le contrôle et `check()`. Elle sert aux lectures, qui la consultent pour le seul serveur qui répond : une
 * copie de la base de production, en dev ou dans une base `anon_` d'un poste, emporte les lignes de la
 * production. La démo ne les reçoit pas, le module étant hors de sa copie (`DemoLib::COPY_MODULE_EXCLUDE`).
 *
 * Sur une base qui n'a pas encore la table, chaque lecture rend vide et aucune écriture ne se fait : le code
 * arrive sur un serveur avant que `data/upgrade` y joue le script qui la crée, et ce script doit pouvoir s'y
 * jouer. L'absence se lit une fois par base et par processus, donc le processus qui crée la table n'y
 * inscrit rien ; la passe suivante de `data/upgrade` inscrit son script `ALREADY_PLAYED`, hors dev.
 *
 * Une déclaration n'est pas un constat : elle ne vaut jamais jouée, n'écrase rien, et un constat qui la suit
 * la remplace. Le contrôle de l'étape, relu et répondant A JOUER, la dément (`DENIED`) : la ligne garde sa voie,
 * son compte et sa date, ne vaut pas plus jouée, et une déclaration ou un constat qui la suivent la remplacent.
 * Entre deux constats du même texte, la première ligne reste, et le constat d'un texte corrigé remplace celui de
 * l'ancien.
 */
class HistoryLib extends HistoryCrud {

	// Les serveurs qui portent une ligne, dans les mots de la clé « Serveurs ». La démo n'en porte aucune :
	// sa base se refait chaque nuit depuis le code.
	const SERVERS = [
		'production' => History::PROD,
		'bac à sable' => History::SANDBOX,
		'dev' => History::DEV,
	];

	// Les états que `data/migration play=1` rend et qui se constatent.
	const STATES_PLAYED = [
		\data\MigrationPlayLib::STATE_PLAYED => History::PLAYED,
		\data\MigrationPlayLib::STATE_DONE => History::ALREADY_PLAYED,
		\data\MigrationPlayLib::STATE_SKIPPED => History::SKIPPED,
	];

	// Les voies d'une déclaration, dans les mots de l'exécutant de Mycelium (`ExecutorLib::WAY_TERMINAL`, `WAY_ORDER`).
	const WAYS = [
		'terminal' => History::TERMINAL,
		'ordre' => History::ORDER,
	];

	// Le premier jour des fichiers que rendent le constat et la porte des agents, celui où la marque
	// « En production le » cesse d'être posée : les fichiers d'avant gardent leur marque.
	const SINCE = '2026-11-25';

	// Les lignes rendues au plus, les fichiers les plus récents d'abord : une ligne au nom de 80 caractères
	// pèse 210 octets en JSON, et ROWS_MAX lignes restent sous la moitié de la borne de `lire.py`.
	const ROWS_MAX = 2000;

	const BLOB = '/^[0-9a-f]{40}$/D';

	// Ce que prend la ligne que `writeConstat()` écrit : la place d'aucune, d'une déclaration ou du constat d'un
	// autre texte du fichier.
	const CONSTAT_NEW = 'nouvelle';
	const CONSTAT_OVER_DECLARATION = 'declaration';
	const CONSTAT_OVER_TEXT = 'autre-texte';

	// Présence de la table, par base : lue une fois par processus, sans donnée de structure.
	private static array $tables = [];

	/**
	 * L'empreinte que git donne au texte, celle que Mycelium calcule pour une version du fichier : le texte
	 * joué se retrouve dans l'historique du dépôt sans être recopié.
	 */
	public static function getBlob(string $content): string {
		return sha1('blob '.strlen($content)."\0".$content);
	}

	/**
	 * Constate une étape ou un script sur ce serveur, sous l'état que le jeu a rendu. Une déclaration qui
	 * précède est remplacée, démentie ou non, et le constat d'un autre texte du fichier aussi : Mycelium ne compte que les lignes
	 * de l'empreinte du fichier à la tête du serveur, donc une ligne de l'ancien texte d'un fichier corrigé ne
	 * vaut plus rien et l'étape ne se dirait jamais jouée. La ligne remplacée ne garde ni son état ni sa date : la
	 * ligne qui compte dit ce que le texte de la tête a constaté, et quand. Un constat du même texte ne se remplace
	 * jamais. Rend ce que la ligne écrite a pris, une ligne neuve ou celle qu'elle remplace, ou NULL quand rien
	 * n'est écrit.
	 */
	public static function writeConstat(?string $server, string $name, int $step, string $state, string $blob): ?string {

		$value = self::getKept($server);

		if($value === NULL) {
			return NULL;
		}

		$e = new History([
			'server' => $value,
			'name' => $name,
			'step' => $step,
			'state' => $state,
			'blob' => $blob,
			'way' => NULL,
			'account' => NULL,
		]);

		if(self::insertIgnore($e)) {
			return self::CONSTAT_NEW;
		}

		$values = [
			'state' => $state,
			'blob' => $blob,
			'way' => NULL,
			'account' => NULL,
			'createdAt' => new \Sql('NOW()'),
		];

		// Chaque condition tient dans la même requête que l'écriture : un constat du même texte posé entre les deux
		// ne se remplace pas, ce qu'une lecture suivie d'un update() par id ne garantirait pas. Écriture de masse
		// par un tableau, l'unicité de (server, name, step) la bornant à une ligne.
		if(History::model()
			->whereServer($value)
			->whereName($name)
			->whereStep($step)
			->whereState('IN', [History::DECLARED, History::DENIED])
			->update($values) > 0) {
			return self::CONSTAT_OVER_DECLARATION;
		}

		if(History::model()
			->whereServer($value)
			->whereName($name)
			->whereStep($step)
			->or(
				fn() => $this->whereBlob(NULL),
				fn() => $this->whereBlob('!=', $blob)
			)
			->update($values) > 0) {
			return self::CONSTAT_OVER_TEXT;
		}

		return NULL;

	}

	/**
	 * Inscrit qu'une étape est déclarée faite sur ce serveur. Elle ne remplace qu'une déclaration démentie : une
	 * ligne déjà là, constat ou déclaration, se garde. Rend vrai quand la ligne est écrite.
	 */
	public static function writeDeclaration(?string $server, string $name, int $step, string $blob, string $way, ?string $account): bool {

		$value = self::getKept($server);

		if($value === NULL) {
			return FALSE;
		}

		$e = new History([
			'server' => $value,
			'name' => $name,
			'step' => $step,
			'state' => History::DECLARED,
			'blob' => $blob,
			'way' => self::WAYS[$way],
			'account' => $account,
		]);

		if(self::insertIgnore($e)) {
			return TRUE;
		}

		// La condition tient dans la même requête que l'écriture, comme dans `writeConstat()`. Écriture de masse par un
		// tableau, l'unicité de (server, name, step) la bornant à une ligne
		return (History::model()
			->whereServer($value)
			->whereName($name)
			->whereStep($step)
			->whereState(History::DENIED)
			->update([
				'state' => History::DECLARED,
				'blob' => $blob,
				'way' => $e['way'],
				'account' => $account,
				'createdAt' => new \Sql('NOW()'),
			]) > 0);

	}

	/**
	 * Inscrit que le contrôle de l'étape, relu, dément sa déclaration sur ce serveur : la ligne `DECLARED` passe à
	 * `DENIED` et garde sa voie, son compte et sa date, qui disent qui l'avait déclarée et quand. Aucune autre ligne ne
	 * change, un constat surtout. Rend vrai quand une déclaration est démentie.
	 */
	public static function denyDeclaration(?string $server, string $name, int $step): bool {

		$value = self::getKept($server);

		if($value === NULL) {
			return FALSE;
		}

		// La condition tient dans la même requête que l'écriture, et seul l'état change. Écriture de masse par un
		// tableau, l'unicité de (server, name, step) la bornant à une ligne
		return (History::model()
			->whereServer($value)
			->whereName($name)
			->whereStep($step)
			->whereState(History::DECLARED)
			->update(['state' => History::DENIED]) > 0);

	}

	/**
	 * La valeur de `server` d'un serveur nommé comme `\data\MigrationPlayLib::getServer()` le nomme, ou NULL pour un
	 * serveur qui ne garde aucune ligne, et pour un environnement que le format ne connait pas.
	 */
	private static function getServer(?string $server): ?string {
		return ($server === NULL) ? NULL : (self::SERVERS[$server] ?? NULL);
	}

	/**
	 * Vrai quand ce serveur garde ses lignes : un serveur de SERVERS, dont la base porte la table.
	 */
	public static function isKept(?string $server): bool {
		return self::getKept($server) !== NULL;
	}

	/**
	 * La valeur de `server` sous laquelle ce serveur garde ses lignes, ou NULL quand il n'en garde aucune, hors
	 * de SERVERS ou faute de table dans la base du module, celle vers laquelle il est redirigé comprise.
	 */
	private static function getKept(?string $server): ?string {

		$value = self::getServer($server);

		if($value === NULL) {
			return NULL;
		}

		$base = History::model()->getDatabase();

		self::$tables[$base] ??= \data\SchemaLib::hasTable($base, History::model()->getTable());

		return self::$tables[$base] ? $value : NULL;

	}

	/**
	 * Une ligne déjà là pour (server, name, step), constat ou déclaration, se garde : `INSERT IGNORE` sur
	 * l'unicité, qui tient même quand deux jeux écrivent ensemble. Rend vrai quand la ligne est écrite.
	 */
	private static function insertIgnore(History $e): bool {

		return (History::model()
			->option('add-ignore')
			->insert($e) > 0);

	}

	/**
	 * Retire la ligne d'une étape que `back=1` vient de défaire sur ce serveur.
	 */
	public static function deleteStep(?string $server, string $name, int $step): void {

		$value = self::getKept($server);

		if($value === NULL) {
			return;
		}

		$e = new History();

		if(History::model()
			->select(['id'])
			->whereServer($value)
			->whereName($name)
			->whereStep($step)
			->get($e)) {
			self::delete($e);
		}

	}

	/**
	 * Les scripts de `data/upgrade` que ce serveur a constatés, joués ou déjà joués, avant `$before`, par nom.
	 * Une déclaration n'en fait jamais partie.
	 *
	 * @return array<string, true>
	 */
	public static function getScriptsPlayed(?string $server, ?string $before = NULL): array {

		$value = self::getKept($server);

		if($value === NULL) {
			return [];
		}

		$names = History::model()
			->whereServer($value)
			->whereStep(0)
			->whereState('IN', [History::PLAYED, History::ALREADY_PLAYED])
			->whereCreatedAt('<', $before, if: $before !== NULL)
			->getColumn('name');

		return array_fill_keys($names, TRUE);

	}

	/**
	 * Les lignes du serveur qui répond, celui de `LIME_ENV`, avec son nom : ce que lisent le constat de Mycelium
	 * et la lecture `migrations-jouees` de la porte des agents.
	 *
	 * @return array{server: ?string, rows: list<array{name: string, step: int, state: string, blob: ?string, createdAt: string}>, more: bool}
	 */
	public static function getConstatHere(): array {

		$server = \data\MigrationPlayLib::getServer(LIME_ENV);

		return ['server' => $server] + self::getConstat($server);

	}

	/**
	 * Les lignes de ce serveur pour les fichiers datés de SINCE ou après, les plus récents d'abord, ROWS_MAX au
	 * plus, sous des champs fermés : jamais le compte d'une déclaration. Une ligne dont le nom ou l'empreinte
	 * n'a pas la forme que le jeu écrit ne sort pas.
	 *
	 * @return array{rows: list<array{name: string, step: int, state: string, blob: ?string, createdAt: string}>, more: bool}
	 */
	public static function getConstat(?string $server): array {

		$value = self::getKept($server);

		if($value === NULL) {
			return ['rows' => [], 'more' => FALSE];
		}

		$cHistory = History::model()
			->select(['name', 'step', 'state', 'blob', 'createdAt'])
			->whereServer($value)
			->whereName('>=', self::SINCE)
			->sort(['name' => SORT_DESC, 'step' => SORT_ASC])
			->getCollection(0, self::ROWS_MAX + 1);

		$rows = [];

		foreach($cHistory as $eHistory) {

			if(
				preg_match(\data\MigrationPlayLib::NAME, $eHistory['name']) !== 1 or
				($eHistory['blob'] !== NULL and preg_match(self::BLOB, $eHistory['blob']) !== 1)
			) {
				continue;
			}

			$rows[] = [
				'name' => $eHistory['name'],
				'step' => $eHistory['step'],
				'state' => $eHistory['state'],
				'blob' => $eHistory['blob'],
				'createdAt' => $eHistory['createdAt'],
			];

		}

		return [
			'rows' => array_slice($rows, 0, self::ROWS_MAX),
			'more' => ($cHistory->count() > self::ROWS_MAX),
		];

	}

}
?>
