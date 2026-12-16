<?php
namespace dashboard;

/**
 * Ce qu'un membre a réglé de son accueil, et la seule porte d'écriture de `dashboardPreference`.
 *
 * Une ligne existe pour une pièce réglée, et pour elle seule : le défaut se calcule à la lecture
 * depuis la déclaration de chaque pièce, donc un membre qui n'a jamais rien touché n'a aucune ligne
 * et voit exactement ce que le produit lui montre aujourd'hui.
 *
 * Aucune mémoïsation de la carte : elle dépend du tenant **et** du membre, et un cache statique indexé
 * par la seule structure servirait à l'un ce que l'autre a réglé.
 *
 * Les deux lectures que fait un accueil sont donc assumées telles quelles. Ce qui les borne n'est pas
 * le nombre de lignes que la table porte aujourd'hui, qui changera dès qu'on ajoutera des univers :
 * c'est l'UNIQUE `(user, structure, name)`, dont elles attaquent le préfixe, et qui garantit que
 * chacune ne lise jamais que les lignes d'un seul membre dans une seule structure. Un cache devrait
 * être indexé sur ces deux mêmes clés pour être correct, c'est-à-dire refaire l'index qu'il
 * consulterait.
 *
 * La table vit dans la base de la structure, et chaque lecture l'ouvre, comme
 * `note\NoteLib::getByTargets()` : l'appelant n'a pas à savoir où vivent les réglages.
 */
class PreferenceLib extends PreferenceCrud {

	/**
	 * `user` et `structure` ne sont pas construits : ils ne viennent jamais du formulaire, c'est ce Lib
	 * qui les pose depuis la connexion en cours et la structure de la route. Ce qui n'est pas dans ces
	 * deux listes n'est jamais construit, donc `position`, `column`, `hidden` et `view` y sont tous,
	 * chacun écrit par son geste. `column` et `view` viennent après `name`, que leur vérification lit.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name', 'hidden', 'position', 'column', 'view'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['hidden', 'position', 'column', 'view'];
	}

	/**
	 * La carte du membre connecté dans cette structure.
	 *
	 * @return array [nom => ['hidden' => bool, 'position' => ?int, 'column' => ?string, 'view' => ?string]]
	 */
	public static function getByMember(\structure\Structure $eStructure): array {

		$eUser = \user\ConnectionLib::getOnline();

		if($eUser->empty()) {
			return [];
		}

		\structure\StructureLib::connectDatabase($eStructure);

		$cPreference = Preference::model()
			->select(['name', 'hidden', 'position', 'column', 'view'])
			->whereUser($eUser)
			->whereStructure($eStructure)
			->getCollection();

		$preferences = [];

		foreach($cPreference as $ePreference) {

			$preferences[$ePreference['name']] = [
				'hidden' => $ePreference['hidden'],
				'position' => $ePreference['position'],
				'column' => $ePreference['column'],
				'view' => $ePreference['view']
			];

		}

		return $preferences;

	}

	/** La ligne d'une pièce pour le membre connecté, ou un élément vide quand il n'a rien réglé. */
	public static function getByName(\structure\Structure $eStructure, string $name): Preference {

		$eUser = \user\ConnectionLib::getOnline();

		if($eUser->empty()) {
			return new Preference();
		}

		\structure\StructureLib::connectDatabase($eStructure);

		return Preference::model()
			->select(Preference::getSelection())
			->whereUser($eUser)
			->whereStructure($eStructure)
			->whereName($name)
			->get();

	}

	/**
	 * Un seul interrupteur, celui d'une pièce.
	 *
	 * L'upsert se fait en deux temps, sur la forme du seul `upsert()` du dépôt
	 * (`framework/queue/lib/Task.l.php`), qui lit avant d'insérer.
	 */
	public static function updateHidden(\structure\Structure $eStructure, string $name, bool $hidden): void {

		self::writeAll($eStructure, [$name => ['hidden' => $hidden]]);

	}

	/**
	 * La vue qu'un membre choisit dans le menu du titre d'un bloc (L151), qu'il retrouve à la visite
	 * suivante. Un bloc qui n'en déclare pas la refuse (`Preference::view.check`).
	 */
	public static function updateView(\structure\Structure $eStructure, string $name, string $view): void {

		self::writeAll($eStructure, [$name => ['view' => $view]]);

	}

	/**
	 * Le rangement d'une liste, après un glisser-déposer : la place de chaque nom est son rang dans
	 * `$names`, et `$names` est la liste entière de ce que l'étage porte, les blocs d'un univers ou
	 * les raccourcis.
	 *
	 * Le refus d'une liste périmée reprend celui de `BlockLib::updatePositions()` : un étage dont le
	 * contenu a changé sous les doigts (une pièce qu'un droit vient de retirer) écrirait des rangs qui
	 * ne désignent plus rien.
	 *
	 * `$hidden` dit l'état que garde chaque nom qu'il porte, `[nom => bool]`. Une ligne née d'un rang
	 * vaut sinon allumée, ce qui est juste pour un bloc, seuls les allumés se rangeant, mais pas pour un
	 * raccourci, que le réglage range éteint compris : sa ligne remplacerait le défaut qui l'éteignait.
	 *
	 * `$columns` dit la colonne où le geste a posé un bloc, `[nom => colonne]` (retours du 01/11/2026).
	 * Le rang et la colonne s'écrivent dans le même lot, parce que c'est un seul geste. Un bloc rendu à
	 * la colonne qu'il déclare n'en garde aucune : la ligne dit alors, comme si le membre n'y avait pas
	 * touché, que la déclaration décide.
	 */
	public static function updatePositions(\structure\Structure $eStructure, array $choices, array $names, array $hidden = [], array $columns = []): void {

		if(
			$names === []
			or count(array_unique($names)) !== count($names)
			or array_diff($names, $choices) !== []
			or array_diff($choices, $names) !== []
		) {
			Preference::fail('positionsIncomplete');
			return;
		}

		$values = [];

		foreach(array_values($names) as $position => $name) {

			$values[$name] = ['position' => $position];

			if(array_key_exists($name, $hidden)) {
				$values[$name]['hidden'] = $hidden[$name];
			}

			if(array_key_exists($name, $columns)) {
				$values[$name]['column'] = ($columns[$name] === DashboardLib::getBlocks()[$name]['column']) ? NULL : $columns[$name];
			}

		}

		self::writeAll($eStructure, $values);

	}

	/**
	 * La colonne où le membre a posé la file (L161b). Elle n'a pas de rang : elle ouvre sa colonne
	 * (`DashboardLib::getQueue()`). Rendue à « À faire », elle n'en garde aucune, comme un bloc rendu
	 * à la colonne qu'il déclare.
	 */
	public static function updateQueueColumn(\structure\Structure $eStructure, string $column): void {

		self::writeAll($eStructure, [DashboardSetting::QUEUE => ['column' => ($column === DashboardSetting::TODO) ? NULL : $column]]);

	}

	/**
	 * Le rangement des raccourcis (L113) : `$names` porte tous ceux que le réglage offre au membre,
	 * éteints compris, et chacun garde l'état qu'il avait avant de prendre son rang.
	 */
	public static function updateShortcutPositions(\structure\Structure $eStructure, array $names): void {

		$shortcuts = DashboardLib::loadShortcuts($eStructure, self::getByMember($eStructure), setting: TRUE);

		self::updatePositions($eStructure, array_keys($shortcuts), $names, array_map(fn(array $entry) => ($entry['chosen'] === FALSE), $shortcuts));

	}

	/**
	 * La purge d'un membre qui quitte une structure, appelée par `MemberLib::deleteInternal()`, noms de
	 * ses colonnes compris : ils sont son réglage de l'accueil au même titre que ses lignes.
	 *
	 * Les éléments sont lus avant la boucle plutôt que supprimés par critère : c'est le `delete()` du
	 * module qui porte les règles d'écriture, et une suppression de masse les contournerait.
	 */
	public static function deleteByUserAndStructure(\user\User $eUser, \structure\Structure $eStructure): void {

		// Sans migration : le départ tient dans la transaction de l'adhésion, où `MigrateLib::live()` ne
		// joue rien, un DDL la validant.
		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		$cPreference = Preference::model()
			->select('id')
			->whereUser($eUser)
			->whereStructure($eStructure)
			->getCollection();

		foreach($cPreference as $ePreference) {
			self::delete($ePreference);
		}

		PreferenceColumnLib::deleteByUserAndStructure($eUser, $eStructure);

	}

	/**
	 * L'upsert d'un lot de lignes : tous les `build()` d'abord, la validation ensuite, les écritures
	 * en dernier, dans une transaction.
	 *
	 * ⚠️ **L'ordre est la correction, pas une élégance.** `build()` rend `void` et pose le fail sans
	 * lever (`framework/core/Data.php`) : écrire dans la foulée envoyait en `insert()` une ligne dont
	 * `name` n'avait pas été posé, qui échouait sur `Column 'name' cannot be null` au lieu de rendre le
	 * refus que l'écran sait dire (mesuré le 2026-10-01, `test/Preference.t.php`,
	 * `testUnknownNameIsRefused`).
	 *
	 * Le `FailWatch` se conclut par `validate()`, qui entre dans la chaîne d'erreur du cadriciel et la
	 * laisse rendre le message de `ui/Alert.u.php`. Il est donc **hors de la transaction** : la
	 * `FailAction` qu'il lève, posée entre `beginTransaction()` et `commit()`, laisserait le compteur à
	 * 1 et le COMMIT ne partirait jamais. C'est ce qui oblige à séparer les deux passes, et non une
	 * préférence de forme.
	 */
	private static function writeAll(\structure\Structure $eStructure, array $values): void {

		$fw = new \FailWatch();

		$cPreference = new \Collection();

		foreach($values as $name => $value) {

			$ePreference = self::getByName($eStructure, $name);

			if($ePreference->empty()) {

				$ePreference = new Preference([
					'user' => \user\ConnectionLib::getOnline(),
					'structure' => $eStructure
				]);

				$ePreference->build(self::getPropertiesCreate(), $value + ['name' => $name, 'hidden' => FALSE, 'position' => NULL, 'column' => NULL, 'view' => NULL]);

			} else {
				$ePreference->build(array_keys($value), $value);
			}

			$cPreference[] = $ePreference;

		}

		$fw->validate();

		Preference::model()->beginTransaction();

			foreach($cPreference as $position => $ePreference) {

				$properties = array_keys(array_values($values)[$position]);

				if($ePreference->offsetExists('id')) {

					// `updatedAt` est posé à l'insertion par le `SPECIAL(now)` du schéma, qui ne rejoue
					// pas sur un UPDATE : sans cette ligne, une préférence basculée dix fois garde l'heure
					// de sa création (mesuré le 2026-10-01, quatre lignes créées à 09:28:58 et réécrites
					// jusqu'à 09:52 la portaient encore). Une date qui ne bouge pas ne manque pas une
					// information, elle en affirme une fausse. Forme du dépôt : `quotation/lib/Suggestion.l.php`.
					$ePreference['updatedAt'] = new \Sql('NOW()');

					self::update($ePreference, [...$properties, 'updatedAt']);

				} else {
					self::create($ePreference);
				}

			}

		Preference::model()->commit();

	}

}
?>
