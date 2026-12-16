<?php
namespace aggregate;

/**
 * Les avis des structures sur leurs variétés, réunis dans la base commune : une ligne par variété
 * notée (`plant\Variety.ratingStatus = RATED`), qui recopie sa note globale, ses notes par critère et
 * sa variété de référence.
 *
 * La bibliothèque de cultures moyenne les avis de toutes les structures consentantes, et les
 * variétés vivent chacune dans la base de sa structure : sans cette table, chaque affichage
 * ouvrirait une base par structure qui consent (décidé le 2026-11-08). La ligne s'écrit à chaque
 * vote, depuis `plant\VarietyLib`, et le commentaire n'y entre jamais : il signe son auteur.
 */
class VarietyRatingLib extends VarietyRatingCrud {

	/**
	 * Aligne la ligne d'une variété sur son avis : la crée ou la remplace quand la variété est notée,
	 * la retire sinon. `$eVariety` porte `structure`, `reference`, `ratingStatus` et `ratingOverall`,
	 * `$criteria` ses notes par critère, `[id de critère => note]`.
	 */
	public static function synchronize(\plant\Variety $eVariety, array $criteria): void {

		$eVariety->expects(['id', 'structure', 'reference', 'ratingStatus', 'ratingOverall']);

		if($eVariety['ratingStatus'] !== \plant\Variety::RATED) {
			self::deleteByVariety($eVariety);
			return;
		}

		$eVarietyRating = new VarietyRating([
			'structure' => $eVariety['structure'],
			'variety' => $eVariety,
			'reference' => $eVariety['reference'],
			'overall' => $eVariety['ratingOverall'],
			'criteria' => $criteria,
		]);

		// REPLACE plutôt que lire puis écrire : deux enregistrements simultanés de la même variété
		// se rangent sur la contrainte (structure, variety) sans pouvoir se doubler.
		VarietyRating::model()
			->option('add-replace')
			->insert($eVarietyRating);

	}

	/**
	 * Retire la ligne d'une variété, qui n'est plus notée ou n'existe plus.
	 */
	public static function deleteByVariety(\plant\Variety $eVariety): void {

		$eVariety->expects(['structure']);

		$eVarietyRating = VarietyRating::model()
			->select(['id'])
			->whereStructure($eVariety['structure'])
			->whereVariety($eVariety)
			->get();

		if($eVarietyRating->notEmpty()) {
			self::delete($eVarietyRating);
		}

	}

	/**
	 * Les avis portés sur ces références, chez les structures dont la donnée peut se lire ailleurs :
	 * installées, ouvertes et consentantes, comme la projection de l'agrégé. Les seuils s'appliquent
	 * chez l'appelant (`plant\VarietyLib::getCommunityAverage()`).
	 */
	public static function getByReferences(array $references): \Collection {

		if($references === []) {
			return new \Collection();
		}

		$cStructure = \structure\Structure::model()
			->select(['id'])
			->whereStatus(\structure\Structure::ACTIVE)
			->whereConsentData(TRUE)
			->whereId('IN', \structure\StructureLib::getInstalledSql())
			->getCollection();

		// Une liste de références borne toujours moins de lignes que le parc des structures, par
		// lequel l'optimiseur commencerait sur l'index unique.
		return VarietyRating::model()
			->select(['structure', 'reference', 'overall', 'criteria'])
			->option('index-force', ['reference'])
			->whereReference('IN', $references)
			->whereStructure('IN', $cStructure)
			->getCollection();

	}

}
?>
