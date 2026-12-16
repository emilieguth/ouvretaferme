<?php
namespace dashboard;

/**
 * Les noms qu'un membre donne aux colonnes de son accueil (retours du 01/11/2026), et la seule porte
 * d'écriture de `dashboardPreferenceColumn`.
 *
 * Une ligne existe pour une colonne renommée, et pour elle seule : effacer le nom efface la ligne, et
 * la colonne reprend celui que l'écran lui donne. Comme `PreferenceLib`, chaque lecture est bornée au
 * membre connecté dans une structure, et ouvre la base de la structure, où vit la table.
 */
class PreferenceColumnLib extends PreferenceColumnCrud {

	/**
	 * `user` et `structure` ne viennent jamais du formulaire, ce Lib les pose depuis la connexion en
	 * cours et la structure de la route.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['column', 'title'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['title'];
	}

	/**
	 * @return array [colonne => nom donné par le membre]
	 */
	public static function getByMember(\structure\Structure $eStructure): array {

		$eUser = \user\ConnectionLib::getOnline();

		if($eUser->empty()) {
			return [];
		}

		\structure\StructureLib::connectDatabase($eStructure);

		$cPreferenceColumn = PreferenceColumn::model()
			->select(['column', 'title'])
			->whereUser($eUser)
			->whereStructure($eStructure)
			->getCollection();

		$titles = [];

		foreach($cPreferenceColumn as $ePreferenceColumn) {
			$titles[$ePreferenceColumn['column']] = $ePreferenceColumn['title'];
		}

		return $titles;

	}

	/**
	 * Le nom d'une colonne, posé ou effacé. La colonne se construit dans les deux cas : c'est elle qui
	 * refuse une colonne que l'accueil n'a pas, avant toute écriture.
	 *
	 * L'upsert lit avant d'écrire, comme `PreferenceLib::writeAll()`, sur l'UNIQUE `(user, structure,
	 * column)`.
	 */
	public static function updateTitle(\structure\Structure $eStructure, string $column, string $title): void {

		$fw = new \FailWatch();

		$ePreferenceColumn = new PreferenceColumn([
			'user' => \user\ConnectionLib::getOnline(),
			'structure' => $eStructure
		]);

		$ePreferenceColumn->build(['column'], ['column' => $column]);

		$fw->validate();

		\structure\StructureLib::connectDatabase($eStructure);

		$ePreferenceColumnExisting = PreferenceColumn::model()
			->select(PreferenceColumn::getSelection())
			->whereUser($ePreferenceColumn['user'])
			->whereStructure($eStructure)
			->whereColumn($ePreferenceColumn['column'])
			->get();

		if($title === '') {

			if($ePreferenceColumnExisting->notEmpty()) {
				self::delete($ePreferenceColumnExisting);
			}

			return;

		}

		if($ePreferenceColumnExisting->empty()) {

			$ePreferenceColumn->build(['title'], ['title' => $title]);

			$fw->validate();

			self::create($ePreferenceColumn);

		} else {

			$ePreferenceColumnExisting->build(['title'], ['title' => $title]);

			$fw->validate();

			// `updatedAt` ne se rejoue pas sur un UPDATE (`PreferenceLib::writeAll()`).
			$ePreferenceColumnExisting['updatedAt'] = new \Sql('NOW()');

			self::update($ePreferenceColumnExisting, ['title', 'updatedAt']);

		}

	}

	/**
	 * La purge d'un membre qui quitte une structure (`PreferenceLib::deleteByUserAndStructure()`), qui a
	 * déjà ouvert la base sans la migrer.
	 */
	public static function deleteByUserAndStructure(\user\User $eUser, \structure\Structure $eStructure): void {

		$cPreferenceColumn = PreferenceColumn::model()
			->select('id')
			->whereUser($eUser)
			->whereStructure($eStructure)
			->getCollection();

		foreach($cPreferenceColumn as $ePreferenceColumn) {
			self::delete($ePreferenceColumn);
		}

	}

}
?>
