<?php
namespace aggregate;

/**
 * Les variétés semées ou plantées dans les cultures de la communauté.
 *
 * Une ligne par part variétale, rattachée à la ligne de fait correspondante. Le
 * nom de la variété de référence y est recopié : sans lui il faudrait rejoindre
 * `plantVariety` puis `referencePlantVariety` à chaque affichage — mesuré à 64 ms — pour n'obtenir
 * qu'un libellé déjà arbitré et qui ne bouge pas.
 *
 * Une part dont la variété n'est rattachée à aucune référence n'entre pas dans la
 * table : le référentiel a été arbitré à la main, et ce qu'il n'a pas retenu n'est
 * pas une variété qui lui aurait échappé.
 */
class CultivationVarietyLib extends CultivationVarietyCrud {

	// Même découpage que CultivationLib, et pour la même raison.
	private const CHUNK = 2000;

	/**
	 * Les parts variétales d'une espèce de référence.
	 *
	 * Rendues en bloc pour l'espèce, sans filtre : la page s'en sert à la fois pour
	 * la liste des variétés et pour le classement par créneau, et l'espèce entière
	 * tient en quelques milliers de lignes.
	 */
	public static function getByPlant(\reference\Plant $ePlant): \Collection {

		return CultivationVariety::model()
			->select(['cultivation', 'structure', 'variety', 'name'])
			->wherePlant($ePlant)
			->whereOnline(TRUE)
			->getCollection();

	}

	/**
	 * Jette la version en préparation.
	 *
	 * Reliquat d'un passage interrompu : une version que personne n'a jamais servie.
	 */
	public static function deleteOffline(): void {

		CultivationVariety::model()
			->whereOnline(FALSE)
			->delete();

	}

	/**
	 * Jette la version en ligne, puis met la préparation à sa place.
	 *
	 * Les deux mouvements sont indissociables ; c'est l'appelant qui les enferme dans
	 * une transaction.
	 */
	public static function deleteOnline(): void {

		CultivationVariety::model()
			->whereOnline(TRUE)
			->delete();

	}

	public static function publish(): void {

		CultivationVariety::model()
			->whereOnline(FALSE)
			->update(['online' => TRUE]);

	}

	/**
	 * Dépose d'un bloc les lignes d'une espèce, hors ligne.
	 *
	 * Même parti que CultivationLib::createByPlant() : table de projection,
	 * écriture directe et par lot.
	 */
	public static function createByPlant(\Collection $cCultivationVariety): void {

		foreach(array_chunk($cCultivationVariety->getArrayCopy(), self::CHUNK) as $chunk) {

			$cChunk = new \Collection($chunk);

			CultivationVariety::model()->insert($cChunk);

		}

	}

}
?>
