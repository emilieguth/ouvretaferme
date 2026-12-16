<?php
namespace aggregate;

/**
 * Les seuils des cartes de la communauté, celle des plantations (`aggregate\Planting`) comme celle des récoltes
 * (`aggregate\Harvesting`) : les deux tables se lisent par la même règle de publication, `PlantingLib::getDiscs()`,
 * et donc sous les mêmes bornes.
 *
 * Ils s'appliquent à la lecture, jamais à la projection, qui dépose une ligne par ferme, espèce et jour : un seuil se
 * déplace sans rien reconstruire. Seul l'âge de la ferme borne la projection, parce qu'il décide qui y entre.
 */
class PlantingSetting extends \Settings {

	/**
	 * Une ferme n'entre dans les cartes qu'à ce nombre de jours de sa création : des fermes créées pour l'occasion ne
	 * font pas paraître un disque le soir même. Les alertes de la communauté lisent la même borne.
	 */
	const FARM_DAYS = 30;

	/**
	 * La date de création au-delà de laquelle une ferme n'entre pas encore : une ferme créée à cette date ou avant
	 * entre, comparée par `<=` partout où l'âge se lit.
	 */
	public static function getFarmCreatedBefore(): string {

		return date('Y-m-d H:i:s', \Clock::shift('-'.self::FARM_DAYS.' days'));

	}

	/**
	 * Une région ne se colore qu'à ce nombre de fermes distinctes dans la semaine ; en dessous, elle reste grise et
	 * sans compte.
	 */
	const MAP_REGION_FARMS = 10;

	/**
	 * Un département n'a son propre disque qu'à ce nombre de fermes distinctes, et le reste de sa région, les fermes
	 * hors des disques de département, aussi : sinon la région n'a qu'un disque, et aucune différence entre deux
	 * nombres publiés d'une même vue ne tombe sous ce seuil. D'une vue à l'autre, le total d'un département ou d'une
	 * région moins le nombre d'une espèce peut y tomber : ce complément est admis, il ne nomme aucune espèce sous le
	 * seuil (sécurité de L-carte-groupes).
	 */
	const MAP_DEPARTMENT_FARMS = 10;

	/**
	 * Un disque ne prend la couleur de son espèce de tête que si elle y réunit ce nombre de fermes distinctes.
	 */
	const MAP_SPECIES_FARMS = 10;

	/**
	 * Les départements de chaque région ouverte, le découpage des prix de la mercuriale et des centres de la carte.
	 * L'outre-mer en sort : cinq territoires trop éloignés pour former une région de la carte.
	 */
	public static function getDepartmentsByRegion(): array {

		return array_diff_key(\quotation\QuotationSetting::REGIONS, array_flip(\quotation\QuotationSetting::REGIONS_CLOSED));

	}

	public static function getRegionByDepartment(string $department): ?string {

		foreach(self::getDepartmentsByRegion() as $region => $departments) {
			if(in_array($department, $departments, TRUE)) {
				return $region;
			}
		}

		return NULL;

	}

}
?>
